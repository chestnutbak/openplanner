<?php
declare(strict_types=1);

// Song languages and the per-language "versions" of a song (title, chart, links).
// General languages are fixed; site admins can register one phonetics variant per general language.
// 'script' is a regex class body for the characters unique to the language's writing system; it lets titles and charts
// be split by language. A language without it (English) is the default for anything not matched, so languages that share
// the Latin script cannot be told apart automatically.

const SONG_LANGUAGES = [
    'en' => ['name' => 'English', 'native' => 'English', 'short' => 'EN'],
    'th' => ['name' => 'Thai', 'native' => 'ไทย', 'short' => 'TH', 'script' => '\x{0E00}-\x{0E7F}'],
    'my' => ['name' => 'Burmese', 'native' => 'မြန်မာ', 'short' => 'MY', 'script' => '\x{1000}-\x{109F}\x{AA60}-\x{AA7F}\x{A9E0}-\x{A9FF}'],
];
const MAX_USER_LANGUAGES = 2;

function songLanguages(bool $allowUnavailable = false): array
{
    static $catalog;
    if ($catalog !== null) return $catalog;
    $languages = SONG_LANGUAGES;
    try {
        $statement = db()->query("SELECT value FROM app_settings WHERE name = 'phonetics_languages'");
        $value = $statement->fetchColumn();
        $variants = $value === false ? [] : json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($variants)) throw new UnexpectedValueException('Invalid phonetics catalog.');
        foreach ($variants as $base => $name) {
            if (!isset(SONG_LANGUAGES[$base]) || !is_string($name) || trim($name) === '' || mb_strlen($name) > 60) {
                throw new UnexpectedValueException('Invalid phonetics language.');
            }
            $languages[$base . '-phon'] = ['name' => $name, 'native' => $name, 'short' => SONG_LANGUAGES[$base]['short'] . '-P', 'base' => $base];
        }
    } catch (PDOException | JsonException | UnexpectedValueException $error) {
        if (!$allowUnavailable) throw $error;
        error_log('Song language catalog unavailable: ' . $error->__toString());
        return SONG_LANGUAGES;
    }
    return $catalog = $languages;
}

function validLang(string $code): bool
{
    return isset(songLanguages()[$code]);
}

// "th,en" or ['th','en'] -> unique valid codes, at most $max.
// Interface languages are defined client-side (assets/langs.js) and can be many; the server only checks the code's shape.
function validUiLang(string $code): bool
{
    return (bool) preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})?$/', $code);
}

function normalizeLangList(mixed $value, int $max = MAX_USER_LANGUAGES): array
{
    $items = is_array($value) ? $value : preg_split('/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
    $out = [];
    foreach ($items as $item) {
        $code = strtolower(trim((string) $item));
        if (validLang($code) && !in_array($code, $out, true)) {
            $out[] = $code;
        }
    }
    return array_slice($out, 0, $max);
}

// The script a lyric line is written in. Chords and {comments} are ignored; chord-only lines count as English.
function lineLanguage(string $line): string
{
    $text = preg_replace('/\[[^\]]*\]|\{[^}]*\}/u', '', $line);
    return textLanguage($text);
}

// The language whose script appears in $text (first match in SONG_LANGUAGES order); 'en' when none does.
function textLanguage(string $text): string
{
    foreach (SONG_LANGUAGES as $code => $language) {
        if (isset($language['script']) && preg_match('/[' . $language['script'] . ']/u', $text)) {
            return $code;
        }
    }
    return 'en';
}

// Splits a multilingual title such as "ไทย » English » မြန်မာ" into language => title. Parts are separated by » « | / or " - ";
// without a separator the words are grouped by script. Words in the same language keep their order.
function splitTitleByLanguage(string $title): array
{
    $title = trim($title);
    $parts = preg_split('/\s*(?:[»«|\/]|\s[-–—]\s)\s*/u', $title, -1, PREG_SPLIT_NO_EMPTY);
    $out = [];
    $add = static function (string $lang, string $text) use (&$out): void {
        $text = trim($text);
        if ($text !== '') {
            $out[$lang] = isset($out[$lang]) ? $out[$lang] . ' ' . $text : $text;
        }
    };
    if (count($parts) > 1) {
        // Trust the separator only when every part is a single script and no two parts are in the same language.
        $byLang = [];
        $clean = true;
        foreach ($parts as $part) {
            $part = trim($part);
            $langs = [];
            foreach (preg_split('/\s+/u', $part, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $langs[textLanguage($word)] = true;
            }
            if (count($langs) !== 1) {
                $clean = false;
                break;
            }
            $lang = (string) array_key_first($langs);
            if (isset($byLang[$lang])) {
                $clean = false;
                break;
            }
            $byLang[$lang] = $part;
        }
        if ($clean) {
            return $byLang;
        }
    }
    $title = trim(preg_replace('/\s*[»«|]\s*/u', ' ', $title));
    foreach (preg_split('/\s+/u', $title, -1, PREG_SPLIT_NO_EMPTY) as $word) {
        $add(textLanguage($word), $word);
    }
    return $out;
}

function chartLineKind(string $line): array
{
    $trim = trim($line);
    if ($trim === '') {
        return ['blank', '', ''];
    }
    if (preg_match('/^\{\s*([^:}\s]*)\s*[: ]?\s*([^}]*)\}$/u', $trim, $m)) {
        $name = strtolower($m[1]);
        $hidden = ['title', 't', 'subtitle', 'st', 'artist', 'key', 'capo', 'tempo', 'time', 'duration', 'album', 'year', 'copyright', 'composer', 'lyricist', 'meta', 'define', 'chord', 'new_song', 'ns', 'columns', 'col', 'np', 'new_page', 'npp', 'ng', 'new_physical_page', 'column_break', 'cb_'];
        $ends = ['eoc', 'end_of_chorus', 'eov', 'end_of_verse', 'eob', 'end_of_bridge', 'eot', 'end_of_tab', 'eog', 'end_of_grid'];
        if (in_array($name, $hidden, true) || in_array($name, $ends, true)) {
            return ['meta', $trim, $name];
        }
        return ['section', $trim, $name];
    }
    return ['lyric', $line, ''];
}

// Parses a chart into a preamble plus sections; a section starts at each label/start-of-part directive.
function parseChartSections(string $chart): array
{
    $sections = [['head' => null, 'lines' => [], 'tail' => []]];
    foreach (preg_split('/\r\n?|\n/u', $chart) as $raw) {
        [$kind, $line] = chartLineKind($raw);
        $current = count($sections) - 1;
        if ($kind === 'section') {
            $sections[] = ['head' => $line, 'lines' => [], 'tail' => []];
        } elseif ($kind === 'meta') {
            $sections[$current]['tail'][] = $line;
        } elseif ($kind === 'lyric') {
            $sections[$current]['lines'][] = rtrim($line);
        }
    }
    return $sections;
}

// Splits a lyric line into its plain text and the chords with their character offsets.
function lineChords(string $line): array
{
    $text = '';
    $chords = [];
    foreach (preg_split('/(\[[^\]]*\])/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
        if (strlen($part) > 2 && $part[0] === '[' && substr($part, -1) === ']') {
            $chords[] = [count(preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY)), $part];
        } else {
            $text .= $part;
        }
    }
    return [$text, $chords];
}

function stripChords(string $line): string
{
    return rtrim(preg_replace('/\[[^\]]*\]/u', '', $line));
}

// Moves a chord position so it never lands inside a Thai or Burmese letter cluster.
function snapChordPosition(array $chars, int $pos): int
{
    $total = count($chars);
    $pos = max(0, min($total, $pos));
    $combining = '/[\x{0E31}\x{0E34}-\x{0E3A}\x{0E47}-\x{0E4E}\x{102B}-\x{103E}\x{1056}-\x{1059}]/u';
    while ($pos < $total && preg_match($combining, $chars[$pos])) {
        $pos++;
    }
    if ($pos > 0 && $pos <= $total && preg_match('/[\x{0E40}-\x{0E44}]/u', $chars[$pos - 1])) {
        $pos--;
    }
    return $pos;
}

// Re-times the chords of $source onto the text of $target at the same relative positions (snapped to word starts for spaced text).
function transferChords(string $source, string $target): string
{
    [$sourceText, $chords] = lineChords($source);
    if (!$chords) {
        return $target;
    }
    $targetText = stripChords($target);
    $chars = preg_split('//u', $targetText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $sourceLength = count(preg_split('//u', $sourceText, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    $targetLength = count($chars);
    $starts = [0];
    foreach ($chars as $index => $char) {
        if ($index > 0 && ctype_space($chars[$index - 1]) && !ctype_space($char)) {
            $starts[] = $index;
        }
    }
    $inserts = [];
    foreach ($chords as [$offset, $chord]) {
        $pos = $sourceLength > 0 ? (int) round($offset / $sourceLength * $targetLength) : 0;
        if (count($starts) > 2) {
            $best = $starts[0];
            foreach ($starts as $start) {
                if (abs($start - $pos) < abs($best - $pos)) {
                    $best = $start;
                }
            }
            $pos = $best;
        } else {
            $pos = snapChordPosition($chars, $pos);
        }
        $inserts[$pos][] = $chord;
    }
    $out = '';
    for ($i = 0; $i <= $targetLength; $i++) {
        $out .= implode('', $inserts[$i] ?? []);
        if ($i < $targetLength) {
            $out .= $chars[$i];
        }
    }
    return $out;
}
// Adds chords to a chart that has none, copied from another version of the same song (sections must have matching line counts).
function borrowChords(string $target, array $sources): string
{
    if (lineChordsInChart($target)) {
        return $target;
    }
    foreach ($sources as $source) {
        if (!lineChordsInChart($source)) {
            continue;
        }
        $from = parseChartSections($source);
        $section = 0;
        $index = 0;
        $out = [];
        $counts = array_map(static fn ($sec) => count($sec['lines']), parseChartSections($target));
        foreach (preg_split('/\r\n?|\n/u', $target) as $raw) {
            [$kind] = chartLineKind($raw);
            if ($kind === 'section') {
                $section++;
                $index = 0;
            } elseif ($kind === 'lyric') {
                $line = $from[$section]['lines'][$index] ?? null;
                if ($line !== null && count($from[$section]['lines']) === ($counts[$section] ?? -1)) {
                    $raw = transferChords($line, $raw);
                }
                $index++;
            }
            $out[] = $raw;
        }
        return implode("\n", $out);
    }
    return $target;
}

function lineChordsInChart(string $chart): bool
{
    return (bool) preg_match('/\[[A-G][^\]]*\]/u', $chart);
}
// Section names (verse, chorus...) in each song language. Burmese terms should be reviewed by a native speaker.
const SECTION_NAMES = [
    'verse' => ['en' => 'Verse', 'th' => 'ท่อน', 'my' => 'ပိုဒ်'],
    'chorus' => ['en' => 'Chorus', 'th' => 'ท่อนฮุก', 'my' => 'ကောရပ်စ်'],
    'prechorus' => ['en' => 'Pre-Chorus', 'th' => 'พรีฮุก', 'my' => 'ပရီကောရပ်စ်'],
    'bridge' => ['en' => 'Bridge', 'th' => 'บริดจ์', 'my' => 'ဘရစ်ဂျ်'],
    'intro' => ['en' => 'Intro', 'th' => 'อินโทร', 'my' => 'နိဒါန်း'],
    'outro' => ['en' => 'Outro', 'th' => 'เอาท์โทร', 'my' => 'အဆုံးသတ်'],
    'interlude' => ['en' => 'Interlude', 'th' => 'อินเตอร์ลูด', 'my' => 'အင်တာလုဒ်'],
    'instrumental' => ['en' => 'Instrumental', 'th' => 'ดนตรี', 'my' => 'တူရိယာ'],
    'tag' => ['en' => 'Tag', 'th' => 'แท็ก', 'my' => 'တက်ဂ်'],
    'ending' => ['en' => 'Ending', 'th' => 'จบ', 'my' => 'နိဂုံး'],
];

// Reads a label such as "Verse 1", "ท่อน 2" or "Pre-Chorus" into [key, number]; null when it is not a standard section name.
function parseSectionLabel(string $label): ?array
{
    if (!preg_match('/^\s*(.*?)\s*(\d+)?\s*$/u', $label, $m) || $m[1] === '') {
        return null;
    }
    $word = strtolower(preg_replace('/[\s\-_.:]+/u', '', $m[1]));
    $word = preg_replace('/^(ท่อนที่|ท่อน)$/u', 'ท่อน', $word);
    foreach (SECTION_NAMES as $key => $names) {
        foreach ($names as $name) {
            if ($word === strtolower(preg_replace('/[\s\-_.:]+/u', '', $name))) {
                return [$key, $m[2] ?? ''];
            }
        }
    }
    return null;
}

// Rewrites a section directive so its label appears in each of the given languages, e.g. "Verse 1 / ท่อน 1".
function localizeHead(string $head, array $langs): string
{
    if (!preg_match('/^\{\s*([^:}\s]*)\s*[: ]?\s*([^}]*)\}$/u', trim($head), $m)) {
        return $head;
    }
    $name = $m[1];
    $arg = trim($m[2]);
    $lower = strtolower($name);
    $startKinds = ['chorus' => 'chorus', 'soc' => 'chorus', 'verse' => 'verse', 'sov' => 'verse', 'bridge' => 'bridge', 'sob' => 'bridge'];
    $kind = null;
    if (preg_match('/^(?:start_of_|so)(chorus|verse|bridge|c|v|b)$/', $lower, $k)) {
        $kind = ['c' => 'chorus', 'v' => 'verse', 'b' => 'bridge'][$k[1]] ?? $k[1];
        $label = $arg !== '' ? $arg : SECTION_NAMES[$kind]['en'];
        $open = '{' . $name . ': ';
    } elseif (in_array($lower, ['comment', 'c', 'ci', 'comment_italic', 'cb', 'comment_box'], true)) {
        $label = $arg;
        $open = '{' . $name . ': ';
    } elseif (!preg_match('/^(?:start_of_|so|end_of_|eo)/', $lower)) {
        $label = trim($name . ' ' . $arg);
        $open = '{comment: ';
    } else {
        return $head;
    }
    $parsed = parseSectionLabel($label);
    if ($parsed === null) {
        return $head;
    }
    $texts = [];
    foreach ($langs as $lang) {
        $word = SECTION_NAMES[$parsed[0]][$lang] ?? SECTION_NAMES[$parsed[0]]['en'];
        $texts[] = trim($word . ' ' . $parsed[1]);
    }
    return $open . implode(' / ', array_unique($texts)) . '}';
}

// Applies localizeHead to every section line of a single chart.
function relabelChart(string $chart, array $langs): string
{
    $out = [];
    foreach (preg_split('/\r\n?|\n/u', $chart) as $raw) {
        $out[] = chartLineKind($raw)[0] === 'section' ? localizeHead($raw, $langs) : $raw;
    }
    return implode("\n", $out);
}
// Merges charts (language => chart, in display order) line by line: each line of the first language is followed by the matching line of the next.
// Chords are shown on the first language's lines, copied across from whichever version has them. A single chart is returned untouched.
function combineCharts(array $charts, ?array &$lineGroups = null): string
{
    $lineGroups = [];
    $charts = array_filter($charts, static fn ($chart) => trim((string) $chart) !== '');
    if (count($charts) === 0) {
        return '';
    }
    if (count($charts) === 1) {
        return relabelChart((string) reset($charts), [array_key_first($charts)]);
    }
    $parsed = array_map('parseChartSections', array_values($charts));
    $count = max(array_map('count', $parsed));
    $out = [];
    $groupMap = [];
    $nextGroup = 0;
    for ($i = 0; $i < $count; $i++) {
        $head = null;
        $tail = [];
        $groups = [];
        foreach ($parsed as $sections) {
            $section = $sections[$i] ?? null;
            if ($section === null) {
                continue;
            }
            $head ??= $section['head'];
            if (!$tail) {
                $tail = $section['tail'];
            }
            $groups[] = $section['lines'];
        }
        $lineCounts = array_unique(array_map('count', array_filter($groups, 'count')));
        $lines = [];
        $sectionGroups = [];
        if (count($lineCounts) <= 1) {
            // Chords always sit on the first language's line; the other languages are shown as plain text.
            for ($n = 0, $max = (int) max(array_map('count', $groups) ?: [0]); $n < $max; $n++) {
                $row = [];
                foreach ($groups as $group) {
                    if (isset($group[$n])) {
                        $row[] = $group[$n];
                    }
                }
                $source = null;
                foreach ($row as $candidate) {
                    if (lineChords($candidate)[1]) {
                        $source = $candidate;
                        break;
                    }
                }
                if (count($row) > 1 && $source !== null) {
                    $row[0] = lineChords($row[0])[1] ? $row[0] : transferChords($source, $row[0]);
                    for ($k = 1; $k < count($row); $k++) {
                        $row[$k] = stripChords($row[$k]);
                    }
                    // A chord-only line (intro, instrumental) present in every version is shown once.
                    $row = array_values(array_filter($row, static fn ($text, $k) => $k === 0 || trim($text) !== '', ARRAY_FILTER_USE_BOTH));
                }
                array_push($sectionGroups, ...array_fill(0, count($row), $nextGroup++));
                array_push($lines, ...$row);
            }
        } else {
            foreach ($groups as $group) {
                foreach ($group as $line) {
                    $lines[] = $line;
                    $sectionGroups[] = $nextGroup++;
                }
            }
        }
        if ($i > 0 && $out) {
            $out[] = '';
        }
        if ($i === 0) {
            array_push($out, ...$tail);
            if ($tail && $lines) {
                $out[] = '';
            }
        } elseif ($head !== null) {
            $out[] = localizeHead($head, array_keys($charts));
            $out[] = '';
        }
        foreach ($sectionGroups as $offset => $group) {
            $groupMap[count($out) + $offset] = $group;
        }
        array_push($out, ...$lines);
        if ($i > 0) {
            array_push($out, ...$tail);
        }
    }
    $lineGroups = array_replace(array_fill(0, count($out), null), $groupMap);
    return trim(implode("\n", $out), "\n") . "\n";
}

// Splits a chart that mixes languages line by line (e.g. English with chords, then Thai) into one chart per language.
// Chord-only lines (intros, instrumentals) belong to no language, so every language keeps them.
function splitChartByLanguage(string $chart): array
{
    $byLang = [];
    $lines = [];
    foreach (preg_split('/\r\n?|\n/u', $chart) as $raw) {
        [$kind, $line] = chartLineKind($raw);
        if ($kind === 'lyric' && trim(stripChords($line)) === '') {
            $lines[] = [null, $raw];
        } elseif ($kind === 'lyric') {
            $lang = lineLanguage($line);
            $byLang[$lang] = true;
            $lines[] = [$lang, $raw];
        } else {
            $lines[] = [null, $raw];
        }
    }
    $out = [];
    if (!$byLang && trim($chart) !== '') {
        $byLang['en'] = true;
    }
    foreach (array_keys($byLang) as $lang) {
        $keep = [];
        foreach ($lines as [$owner, $raw]) {
            if ($owner === null || $owner === $lang) {
                $keep[] = $raw;
            }
        }
        $out[$lang] = trim(implode("\n", $keep), "\n") . "\n";
    }
    return $out;
}

// ---------- Persistence ----------

function versionPreviewReady(PDO $db): bool
{
    return !defined('SONGBOOK_MIGRATING') || (bool) $db->query("SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'song_versions' AND column_name = 'preview_url'")->fetchColumn();
}

function loadVersions(PDO $db, int $songId): array
{
    $preview = versionPreviewReady($db) ? 'preview_url' : "'' AS preview_url";
    $statement = $db->prepare("SELECT lang, title, lyrics, spotify, youtube, $preview FROM song_versions WHERE song_id = ?");
    $statement->execute([$songId]);
    $versions = [];
    foreach ($statement->fetchAll() as $row) {
        $versions[$row['lang']] = ['title' => $row['title'], 'lyrics' => $row['lyrics'], 'spotify' => $row['spotify'], 'youtube' => $row['youtube'], 'preview_url' => $row['preview_url']];
    }
    return orderVersions($versions);
}

function orderVersions(array $versions): array
{
    $ordered = [];
    foreach (array_keys(songLanguages()) as $code) {
        if (isset($versions[$code])) {
            $ordered[$code] = $versions[$code];
        }
    }
    return $ordered;
}

// Replaces all versions of a song with the given set.
function saveVersions(PDO $db, int $songId, array $versions): void
{
    $keep = array_keys($versions);
    if ($keep) {
        $marks = implode(',', array_fill(0, count($keep), '?'));
        $db->prepare("DELETE FROM song_versions WHERE song_id = ? AND lang NOT IN ($marks)")->execute([$songId, ...$keep]);
    } else {
        $db->prepare('DELETE FROM song_versions WHERE song_id = ?')->execute([$songId]);
    }
    $previewReady = versionPreviewReady($db);
    $previewColumn = $previewReady ? ', preview_url' : '';
    $previewMark = $previewReady ? ', ?' : '';
    $previewUpdate = $previewReady ? ', preview_url = VALUES(preview_url)' : '';
    $upsert = $db->prepare("INSERT INTO song_versions (song_id, lang, title, lyrics, spotify, youtube$previewColumn) VALUES (?, ?, ?, ?, ?, ?$previewMark)
         ON DUPLICATE KEY UPDATE title = VALUES(title), lyrics = VALUES(lyrics), spotify = VALUES(spotify), youtube = VALUES(youtube)$previewUpdate");
    foreach ($versions as $lang => $v) {
        $values = [$songId, $lang, $v['title'], $v['lyrics'], $v['spotify'], $v['youtube']];
        if ($previewReady) {
            $values[] = $v['preview_url'] ?? '';
        }
        $upsert->execute($values);
    }
}

// Best single title for fallbacks: English, then the other languages in registry order.
function fallbackTitle(array $versions): string
{
    foreach (array_keys(songLanguages()) as $code) {
        if (trim((string) ($versions[$code]['title'] ?? '')) !== '') {
            return trim($versions[$code]['title']);
        }
    }
    return '';
}

// The pair of languages used when no preference is given: the first two versions in registry order.
function defaultLangs(array $versions): array
{
    return array_slice(array_keys(orderVersions($versions)), 0, MAX_USER_LANGUAGES);
}

// The languages to show: the wanted ones that exist, else whatever exists.
function resolveLangs(array $versions, array $wanted): array
{
    $present = array_values(array_filter($wanted, static fn ($code) => isset($versions[$code])));
    return $present ?: defaultLangs($versions);
}

// The key of a section ("verse1", "intro") from its directive, used to tell whether two charts have the same section.
function sectionKey(?string $head): string
{
    if ($head === null || !preg_match('/^\{\s*([^:}\s]*)\s*[: ]?\s*([^}]*)\}$/u', trim($head), $m)) {
        return '';
    }
    $name = strtolower($m[1]);
    $label = in_array($name, ['comment', 'c', 'ci', 'comment_italic', 'cb', 'comment_box'], true) || str_starts_with($name, 'start_of_') || str_starts_with($name, 'so') ? trim($m[2]) : trim($m[1] . ' ' . $m[2]);
    $parsed = parseSectionLabel($label);
    return $parsed ? $parsed[0] . $parsed[1] : strtolower($label);
}

function isInstrumentalSection(array $section): bool
{
    if (!$section['lines']) {
        return false;
    }
    foreach ($section['lines'] as $line) {
        if (trim($line) === '' || !lineChords($line)[1] || trim(lineChords($line)[0]) !== '') {
            return false;
        }
    }
    return true;
}

// Charts saved before chord-only lines were kept in every language can miss their Intro or Instrumental blocks;
// copy those sections from the other versions so a Thai-only view still shows them.
function borrowInstrumentals(string $target, array $sources): string
{
    $sections = parseChartSections($target);
    $have = array_flip(array_map(static fn ($s) => sectionKey($s['head']), $sections));
    $added = false;
    foreach ($sources as $source) {
        foreach (parseChartSections($source) as $i => $section) {
            $key = sectionKey($section['head']);
            if (!isInstrumentalSection($section) || isset($have[$key])) {
                continue;
            }
            array_splice($sections, min($i, count($sections)), 0, [$section]);
            $have[$key] = true;
            $added = true;
        }
    }
    if (!$added) {
        return $target;
    }
    $out = [];
    foreach ($sections as $i => $section) {
        if ($out) {
            $out[] = '';
        }
        if ($section['head'] !== null) {
            $out[] = $section['head'];
        }
        array_push($out, ...$section['lines'], ...$section['tail']);
    }
    return trim(implode("\n", $out), "\n") . "\n";
}
function combinedLyrics(array $versions, array $langs, ?array &$lineGroups = null): string
{
    $charts = [];
    $shown = resolveLangs($versions, $langs);
    foreach ($shown as $code) {
        $others = array_map(static fn ($v) => (string) $v['lyrics'], array_diff_key($versions, [$code => 1]));
        $charts[$code] = borrowInstrumentals((string) $versions[$code]['lyrics'], $others);
    }
    // A lone language still gets chords, borrowed from the other versions.
    if (count($charts) === 1) {
        $others = [];
        foreach (orderVersions($versions) as $code => $version) {
            if ($code !== $shown[0]) {
                $others[] = (string) $version['lyrics'];
            }
        }
        $charts[$shown[0]] = borrowChords($charts[$shown[0]], $others);
    }
    return combineCharts($charts, $lineGroups);
}

// Title in the first wanted language that has one, then any other.
function displayTitle(array $versions, array $langs): string
{
    foreach ($langs as $code) {
        if (trim((string) ($versions[$code]['title'] ?? '')) !== '') {
            return trim($versions[$code]['title']);
        }
    }
    return fallbackTitle($versions);
}
