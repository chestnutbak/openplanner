<?php
declare(strict_types=1);

// Client for opensongdatabase. The planner never reads that database directly: songs are fetched over HTTP
// from the configured base URL and stored as local copies in the songs/song_versions tables.

require_once __DIR__ . '/languages.php';
require_once __DIR__ . '/songs.php';
require_once __DIR__ . '/song_edit.php';

const OSD_MAX_RESPONSE_BYTES = 2000000;

// Server configuration can override the default source and provide an optional token.
function osdBaseUrl(): string
{
    $url = rtrim((string) (config()['osd']['base_url'] ?? (getenv('OSD_BASE_URL') ?: 'https://worshipdb.asia')), '/');
    $parts = parse_url($url);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    $scheme = (string) ($parts['scheme'] ?? '');
    if ($url === '' || !isset($parts['host']) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])
        || !($scheme === 'https' || ($scheme === 'http' && $local))) {
        throw new RuntimeException('opensongdatabase is not configured.');
    }
    return $url;
}

// Identifies the source so copies from different servers can never overwrite each other.
function osdOrigin(): string
{
    return hash('sha256', osdBaseUrl());
}

// GET {base}/api.php?query -> decoded JSON. Redirects are not followed and the response size is capped.
function osdGet(array $query): array
{
    $url = osdBaseUrl() . '/api.php?' . http_build_query($query);
    $headers = ['Accept: application/json'];
    $token = (string) (config()['osd']['token'] ?? (getenv('OSD_TOKEN') ?: ''));
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $curl = curl_init($url);
    $body = '';
    curl_setopt_array($curl, [
        CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
            $body .= $chunk;
            return strlen($body) > OSD_MAX_RESPONSE_BYTES ? 0 : strlen($chunk);
        },
    ]);
    $ok = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if ($status === 404) {
        throw new OutOfBoundsException('Song not found in opensongdatabase.');
    }
    $data = $ok ? json_decode($body, true) : null;
    if ($status !== 200 || !is_array($data)) {
        throw new RuntimeException('opensongdatabase could not be reached.');
    }
    return $data;
}

function osdSearch(string $query, int $limit = 20, array $langs = [], string $uiLang = ''): array
{
    $params = ['q' => $query, 'limit' => max(1, min(30, $limit))];
    // The source resolves display titles with the same language parameters as the local library API.
    if ($langs) {
        $params['langs'] = implode(',', $langs);
    }
    if ($uiLang !== '') {
        $params['ui'] = $uiLang;
    }
    $data = osdGet($params);
    $songs = [];
    foreach (array_slice((array) ($data['songs'] ?? []), 0, $limit) as $row) {
        $id = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            continue;
        }
        $songs[] = [
            'source_song_id' => $id,
            'display_number' => (string) ($row['song_number'] ?? $id),
            'title' => mb_substr((string) ($row['display_title'] ?? $row['title'] ?? ''), 0, 200),
            'artist' => mb_substr((string) ($row['artist'] ?? ''), 0, 200),
            'original_key' => (string) ($row['original_key'] ?? ''),
        ];
    }
    return $songs;
}

// Validates a song payload from the source and returns clean values; stops on anything the local schema would not accept.
function osdCleanSong(array $song, array $wantedLangs): array
{
    $key = (string) ($song['original_key'] ?? '');
    if (!in_array($key, validKeys(), true)) {
        throw new UnexpectedValueException('The source song has an invalid key.');
    }
    $versions = [];
    $sourceVersions = (array) ($song['versions'] ?? []);
    foreach (normalizeLangList($wantedLangs) as $lang) {
        $v = $sourceVersions[$lang] ?? null;
        if (!is_string($lang) || !validLang($lang) || !is_array($v)) {
            continue;
        }
        $lyrics = (string) ($v['lyrics'] ?? '');
        if (strlen($lyrics) > 200000) {
            throw new UnexpectedValueException('The source song is too large.');
        }
        $versions[$lang] = [
            'title' => mb_substr(trim((string) ($v['title'] ?? '')), 0, 200),
            'lyrics' => $lyrics,
            'spotify' => cleanMediaUrl((string) ($v['spotify'] ?? ''), 'spotify') ?? '',
            'youtube' => cleanMediaUrl((string) ($v['youtube'] ?? ''), 'youtube') ?? '',
            'preview_url' => cleanPreviewUrl((string) ($v['preview_url'] ?? '')) ?? '',
        ];
    }
    if (!$versions) {
        throw new UnexpectedValueException('The source song has no chart in the selected languages.');
    }
    return [
        'title' => mb_substr(fallbackTitle($versions) ?: trim((string) ($song['title'] ?? '')), 0, 200),
        'artist' => mb_substr(trim((string) ($song['artist'] ?? '')), 0, 200),
        'release_date' => mb_substr(trim((string) ($song['release_date'] ?? '')), 0, 50),
        'writers' => mb_substr(trim((string) ($song['writers'] ?? '')), 0, 500),
        'translator' => mb_substr(trim((string) ($song['translator'] ?? '')), 0, 200),
        'original_key' => $key,
        'versions' => $versions,
    ];
}

function osdImportSong(PDO $db, int $sourceId, ?int $userId, array $wantedLangs): array
{
    $data = osdGet(['id' => $sourceId]);
    if (!is_array($data['song'] ?? null) || (int) ($data['song']['id'] ?? 0) !== $sourceId) {
        throw new UnexpectedValueException('Unexpected response from opensongdatabase.');
    }
    return osdStoreSong($db, $sourceId, $data['song'], $userId, osdOrigin(), $wantedLangs);
}

// Creates or refreshes the local copy of a source song and returns the local row.
function osdStoreSong(PDO $db, int $sourceId, array $song, ?int $userId, string $origin, array $wantedLangs): array
{
    $clean = osdCleanSong($song, $wantedLangs);
    $number = filter_var($song['song_number'] ?? $sourceId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$number || $number > 4294967295) throw new UnexpectedValueException('The source song has an invalid number.');
    // Join a caller-managed transaction when one is open (for example test fixtures).
    $ownsTransaction = !$db->inTransaction();
    if ($ownsTransaction) {
        $db->beginTransaction();
    }
    try {
        $localEdited = localSongEditsReady($db) ? 'local_edited_at' : 'NULL AS local_edited_at';
        $find = $db->prepare("SELECT id, $localEdited FROM songs WHERE source_origin = ? AND source_song_id = ? FOR UPDATE");
        $find->execute([$origin, $sourceId]);
        $existing = $find->fetch();
        $localId = (int) ($existing['id'] ?? 0);
        if ($existing && $existing['local_edited_at'] !== null) {
            throw new OutOfBoundsException('This song has local edits. Re-import is blocked to preserve your changes.');
        }
        if ($localId) {
            $db->prepare('UPDATE songs SET song_number = ?, title = ?, artist = ?, release_date = ?, writers = ?, translator = ?, original_key = ?, refreshed_at = NOW(), source_missing = 0 WHERE id = ?')
                ->execute([$number, $clean['title'], $clean['artist'], $clean['release_date'], $clean['writers'], $clean['translator'], $clean['original_key'], $localId]);
        } else {
            $db->prepare('INSERT INTO songs (song_number, title, artist, release_date, writers, translator, original_key, source_origin, source_song_id, imported_by, imported_at, refreshed_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())')
                ->execute([$number, $clean['title'], $clean['artist'], $clean['release_date'], $clean['writers'], $clean['translator'], $clean['original_key'], $origin, $sourceId, $userId]);
            $localId = (int) $db->lastInsertId();
        }
        saveVersions($db, $localId, $clean['versions']);
        if ($ownsTransaction) {
            $db->commit();
        }
    } catch (Throwable $error) {
        if ($ownsTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
    return [
        'id' => $localId, 'source_song_id' => $sourceId, 'song_number' => $number, 'display_number' => (string) $number, 'title' => $clean['title'], 'artist' => $clean['artist'], 'original_key' => $clean['original_key'],
        'titles' => (object) array_filter(array_map(static fn ($v) => $v['title'], $clean['versions'])),
    ];
}
