<?php
declare(strict_types=1);

function songDisplayNumber(array $song): string
{
    if ($song['source_song_id'] !== null) {
        return (string) ($song['song_number'] ?? $song['source_song_id']);
    }
    return 'C-' . ($song['id'] ?? $song['song_id']);
}

function cleanPreviewUrl(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if (strlen($url) > 1000 || !filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
        || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PORT) !== null
        || ($host !== 'audio-ssl.itunes.apple.com' && !str_ends_with($host, '.mzstatic.com'))) {
        return null;
    }
    return $url;
}

require_once __DIR__ . '/languages.php';

// Returns the cleaned link ('' when blank), or null when it is not an https/http link on the expected site.
function cleanMediaUrl(string $url, string $service): ?string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    $parts = parse_url($url);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $domains = $service === 'spotify' ? ['spotify.com', 'spotify.link'] : ['youtube.com', 'youtu.be'];
    $ok = false;
    foreach ($domains as $domain) {
        if ($host === $domain || str_ends_with($host, '.' . $domain)) {
            $ok = true;
        }
    }
    if (!$ok || !in_array($scheme, ['http', 'https'], true) || strlen($url) > 500 || preg_match('/\s/', $url)) {
        return null;
    }
    return $url;
}

function validKeys(): array
{
    return [
        'C', 'C#', 'Db', 'D', 'D#', 'Eb', 'E', 'F', 'F#', 'Gb', 'G', 'G#', 'Ab', 'A', 'A#', 'Bb', 'B',
        'Cm', 'C#m', 'Dbm', 'Dm', 'D#m', 'Ebm', 'Em', 'Fm', 'F#m', 'Gbm', 'Gm', 'G#m', 'Abm', 'Am', 'A#m', 'Bbm', 'Bm',
    ];
}

// Legacy [en, th] view of splitTitleByLanguage (lib/languages.php), for the import drafts that still carry title_en and title_th.
function splitTitle(string $title): array
{
    $titles = splitTitleByLanguage($title);
    return [$titles['en'] ?? '', $titles['th'] ?? ''];
}

function normalizeTitle(string $title): string
{
    return preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '', str_replace('&', 'and', mb_strtolower($title)));
}

// Finds a song that already has the same title in the same language (ignoring case, spaces and punctuation).
// $titles is language => title. Returns ['id' => int, 'title' => string] or null.
function findDuplicateSong(PDO $db, array $titles, ?int $excludeId = null): ?array
{
    $wanted = [];
    foreach ($titles as $lang => $title) {
        $normal = normalizeTitle((string) $title);
        if ($normal !== '') {
            $wanted[$lang] = $normal;
        }
    }
    if (!$wanted) {
        return null;
    }
    foreach ($db->query('SELECT song_id, lang, title FROM song_versions')->fetchAll() as $row) {
        if (($excludeId !== null && (int) $row['song_id'] === $excludeId) || !isset($wanted[$row['lang']])) {
            continue;
        }
        if ($wanted[$row['lang']] === normalizeTitle((string) $row['title'])) {
            $all = $db->prepare('SELECT title FROM song_versions WHERE song_id = ? AND title <> \'\' ORDER BY lang');
            $all->execute([$row['song_id']]);
            return ['id' => (int) $row['song_id'], 'title' => implode(' ', $all->fetchAll(PDO::FETCH_COLUMN))];
        }
    }
    return null;
}