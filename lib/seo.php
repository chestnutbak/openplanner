<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/languages.php';

function seoEscape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function seoBaseUrl(): string
{
    $configured = rtrim((string) (config()['site_url'] ?? ''), '/');
    if ($configured !== '') {
        if (!filter_var($configured, FILTER_VALIDATE_URL) || !in_array(parse_url($configured, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new RuntimeException('site_url must be an absolute HTTP or HTTPS URL.');
        }
        return $configured;
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.-]+(?::[0-9]+)?$/iD', $host)) {
        throw new RuntimeException('Invalid site host; configure site_url.');
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    return ($https ? 'https://' : 'http://') . $host . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/.');
}

function seoIndexable(): bool
{
    if (isset(config()['search_indexing'])) {
        return (bool) config()['search_indexing'];
    }
    $host = (string) parse_url(seoBaseUrl(), PHP_URL_HOST);
    return !preg_match('/^(localhost|127\.0\.0\.1|(?:stg|staging|dev|test)(?:[.-]|$))/i', $host);
}

function seoPlainLyrics(string $chart): string
{
    return trim((string) preg_replace('/\[[^\]]*\]|\{[^}]*\}/u', '', str_replace(["\r\n", "\r"], "\n", $chart)));
}

function seoSong(PDO $db, int $id): ?array
{
    $statement = $db->prepare('SELECT id, title, artist, writers, translator, original_key FROM songs WHERE id = ?');
    $statement->execute([$id]);
    $song = $statement->fetch();
    if (!$song) {
        return null;
    }
    $song['versions'] = loadVersions($db, $id);
    return $song;
}

function seoSongTitle(array $song): string
{
    $titles = array_values(array_unique(array_filter(array_column($song['versions'], 'title'))));
    return $titles ? implode(' / ', $titles) : (string) $song['title'];
}

function seoRenderSong(array $song): void
{
    echo '<article id="serverSong"><h1>' . seoEscape(seoSongTitle($song)) . '</h1>';
    foreach (['artist' => 'Artist', 'writers' => 'Writers', 'translator' => 'Translator', 'original_key' => 'Key'] as $key => $label) {
        if ($song[$key] !== '') {
            echo '<p>' . $label . ': ' . seoEscape((string) $song[$key]) . '</p>';
        }
    }
    foreach ($song['versions'] as $lang => $version) {
        echo '<section lang="' . seoEscape($lang) . '"><h2>' . seoEscape($version['title'] ?: (songLanguages()[$lang]['name'] ?? $lang)) . '</h2>';
        echo '<pre style="white-space:pre-wrap;overflow-wrap:anywhere">' . seoEscape(seoPlainLyrics($version['lyrics'])) . '</pre></section>';
    }
    echo '</article>';
}

function seoRenderDirectory(PDO $db, int $page): void
{
    $offset = ($page - 1) * 100;
    $rows = $db->query('SELECT s.id, s.title, v.title AS version_title FROM
        (SELECT id, title FROM songs ORDER BY id LIMIT 101 OFFSET ' . $offset . ') s
        LEFT JOIN song_versions v ON v.song_id = s.id ORDER BY s.id, v.lang')->fetchAll();
    $songs = [];
    foreach ($rows as $row) {
        $songs[(int) $row['id']][] = $row['version_title'] ?: $row['title'];
    }
    $hasNext = count($songs) > 100;
    foreach (array_slice($songs, 0, 100, true) as $id => $titles) {
        echo '<p><a href="song?id=' . $id . '">' . seoEscape(implode(' / ', array_unique($titles))) . '</a></p>';
    }
    if ($page > 1) {
        echo '<a href="songs?page=' . ($page - 1) . '">Previous page</a> ';
    }
    if ($hasNext) {
        echo '<a href="songs?page=' . ($page + 1) . '">Next page</a>';
    }
}
