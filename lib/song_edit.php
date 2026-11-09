<?php
declare(strict_types=1);
require_once __DIR__ . '/songs.php';

function localSongEditsReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'songs' AND COLUMN_NAME = 'local_edited_at'")->fetchColumn() === 1;
}

function localSongHash(array $song, array $versions): string
{
    $snapshot = [];
    foreach (['title', 'artist', 'release_date', 'writers', 'translator', 'original_key', 'local_edited_at'] as $key) {
        $snapshot[$key] = $song[$key] ?? null;
    }
    ksort($versions);
    $snapshot['versions'] = $versions;
    return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}

function localSongInput(array $input): array
{
    $text = static function (array $source, string $key, int $max): string {
        $value = $source[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max || str_contains($value, "\0")) {
            fail('invalid', 'Invalid or oversized song field: ' . $key);
        }
        return trim($value);
    };
    $clean = [];
    foreach (['artist' => 200, 'release_date' => 50, 'writers' => 500, 'translator' => 200, 'original_key' => 4] as $key => $max) {
        $clean[$key] = $text($input, $key, $max);
    }
    if (!in_array($clean['original_key'], validKeys(), true)) fail('invalid', 'Choose a valid original key.');
    if ($clean['release_date'] !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $clean['release_date']);
        if (!$date || $date->format('Y-m-d') !== $clean['release_date']) fail('invalid', 'Use a valid release date (YYYY-MM-DD).');
    }
    $versions = $input['versions'] ?? null;
    if (!is_array($versions) || !$versions || count($versions) > count(songLanguages())) {
        fail('invalid', 'Provide at least one supported language version.');
    }
    $clean['versions'] = [];
    foreach ($versions as $lang => $version) {
        if (!is_string($lang) || !validLang($lang) || !is_array($version)) fail('invalid', 'Unsupported song language.');
        $v = [];
        foreach (['title' => 200, 'lyrics' => 200000, 'spotify' => 500, 'youtube' => 500, 'preview_url' => 1000] as $key => $max) {
            $v[$key] = $text($version, $key, $max);
        }
        if (strlen($v['lyrics']) > 200000) fail('invalid', 'The chart is too large.');
        foreach (['spotify', 'youtube'] as $service) {
            $url = cleanMediaUrl($v[$service], $service);
            if ($url === null) fail('invalid', 'Invalid ' . $service . ' link.');
            $v[$service] = $url;
        }
        $preview = cleanPreviewUrl($v['preview_url']);
        if ($preview === null) fail('invalid', 'Invalid Apple audio preview URL.');
        $v['preview_url'] = $preview;
        $clean['versions'][$lang] = $v;
    }
    $clean['title'] = fallbackTitle($clean['versions']);
    if ($clean['title'] === '') fail('invalid', 'Enter a song title in at least one language.');
    return $clean;
}
