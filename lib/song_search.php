<?php
declare(strict_types=1);

function songSearchNormalize(string $text): string
{
    return trim((string) preg_replace('/[^\p{L}\p{N}\p{M}]+/u', ' ', mb_strtolower($text)));
}

// PHP's built-in levenshtein counts bytes, which makes Thai and Burmese spelling corrections unreliable.
function songSearchDistance(string $a, string $b): int
{
    $a = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY);
    $b = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY);
    $previous = range(0, count($b));
    foreach ($a as $i => $letter) {
        $row = [$i + 1];
        foreach ($b as $j => $other) {
            $row[] = min($row[$j] + 1, $previous[$j + 1] + 1, $previous[$j] + ($letter === $other ? 0 : 1));
        }
        $previous = $row;
    }
    return $previous[count($b)];
}

function songSearchClose(string $query, string $title): bool
{
    $query = songSearchNormalize($query);
    $title = songSearchNormalize($title);
    $length = mb_strlen($query);
    if ($length < 3 || $length > 60 || mb_strlen($title) > 200) {
        return false;
    }
    $allowed = min(3, max(1, (int) floor($length / 5)));
    $pieces = [$title];
    $words = explode(' ', $title);
    $queryWords = count(explode(' ', $query));
    for ($i = 0; $i < count($words); $i++) {
        $pieces[] = implode(' ', array_slice($words, $i, $queryWords));
    }
    foreach (array_unique($pieces) as $piece) {
        if (abs(mb_strlen($piece) - $length) <= $allowed && songSearchDistance($query, $piece) <= $allowed) {
            return true;
        }
    }
    return false;
}

function songSearchSimilarIds(PDO $db, string $query, string $key, string $has): array
{
    $conditions = [];
    $params = [];
    if ($key !== '' && preg_match('/^[A-G][#b]?m?$/', $key)) {
        $conditions[] = 's.original_key = ?';
        $params[] = $key;
    }
    if (validLang($has)) {
        $conditions[] = "EXISTS (SELECT 1 FROM song_versions h WHERE h.song_id = s.id AND h.lang = ? AND h.lyrics <> '')";
        $params[] = $has;
    }
    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $rows = $db->prepare("SELECT s.id, t.title FROM songs s JOIN
        (SELECT song_id, title FROM song_versions UNION ALL SELECT song_id, title FROM song_aliases) t ON t.song_id = s.id
        $where ORDER BY s.id LIMIT 3000");
    $rows->execute($params);
    $ids = [];
    foreach ($rows->fetchAll() as $row) {
        if (songSearchClose($query, $row['title'])) {
            $ids[(int) $row['id']] = (int) $row['id'];
        }
    }
    return array_values($ids);
}

function songSearchFeedback(PDO $db, array $songs, string $query, array $scopes, bool $fuzzy): array
{
    if (!$songs || $query === '') return $songs;
    $ids = implode(',', array_map('intval', array_column($songs, 'id')));
    $versions = $db->prepare("SELECT song_id, lang, title,
        CASE WHEN LOCATE(:queryCheck, clean_lyrics) > 0 THEN
            SUBSTRING(clean_lyrics, GREATEST(1, LOCATE(:queryStart, clean_lyrics) - 60), :snippetLength) ELSE '' END AS snippet
        FROM (SELECT song_id, lang, title, REGEXP_REPLACE(lyrics, :markup, '') AS clean_lyrics
            FROM song_versions WHERE song_id IN ($ids)) v");
    $versions->execute(['queryCheck' => $query, 'queryStart' => $query, 'snippetLength' => max(220, mb_strlen($query) + 120), 'markup' => '\\[[^\\]]*\\]|\\{[^}]*\\}']);
    $bySong = [];
    foreach ($versions->fetchAll() as $row) $bySong[(int) $row['song_id']][] = $row;
    $aliases = [];
    foreach ($db->query("SELECT song_id, title FROM song_aliases WHERE song_id IN ($ids) ORDER BY title")->fetchAll() as $row) {
        $aliases[(int) $row['song_id']][] = $row['title'];
    }
    $credits = [];
    foreach ($db->query("SELECT id, writers, translator FROM songs WHERE id IN ($ids)")->fetchAll() as $row) {
        $credits[(int) $row['id']] = $row;
    }
    foreach ($songs as &$song) {
        $id = (int) $song['id'];
        $candidates = [];
        if (in_array('title', $scopes, true)) {
            $candidates[] = ['kind' => 'title', 'text' => $song['title'], 'lang' => ''];
            foreach ($bySong[$id] ?? [] as $version) {
                $candidates[] = ['kind' => 'title', 'text' => $version['title'], 'lang' => $version['lang']];
            }
            foreach ($aliases[$id] ?? [] as $alias) $candidates[] = ['kind' => 'alternative', 'text' => $alias, 'lang' => ''];
            if (!$fuzzy) $candidates[] = ['kind' => 'artist', 'text' => $song['artist'], 'lang' => ''];
        }
        if (!$fuzzy && in_array('credits', $scopes, true)) {
            foreach (['writers', 'translator'] as $field) $candidates[] = ['kind' => 'credits', 'text' => $credits[$id][$field] ?? '', 'lang' => ''];
        }
        if (!$fuzzy && in_array('lyrics', $scopes, true) && mb_strlen($query) >= 2) {
            foreach ($bySong[$id] ?? [] as $version) {
                if ($version['snippet'] !== '') $candidates[] = ['kind' => 'lyrics', 'text' => $version['snippet'], 'lang' => $version['lang']];
            }
        }
        $song['match'] = ['kind' => $fuzzy ? 'similar' : 'exact', 'text' => '', 'lang' => ''];
        foreach ($candidates as $candidate) {
            if ($fuzzy ? songSearchClose($query, $candidate['text']) : mb_stripos($candidate['text'], $query) !== false) {
                $song['match'] = $candidate;
                if ($fuzzy) $song['match']['kind'] = 'similar';
                break;
            }
        }
    }
    unset($song);
    return $songs;
}
