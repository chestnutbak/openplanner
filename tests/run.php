<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/languages.php';
require __DIR__ . '/../lib/songs.php';
require __DIR__ . '/../lib/song_search.php';
require __DIR__ . '/../lib/migrations.php';
require __DIR__ . '/../lib/osd_client.php';

function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
check(songSearchClose('amzing grace', 'Amazing Grace'), 'English typo matching');
check(songSearchClose('พระคุน', 'พระคุณ'), 'Thai character edit matching');
check(!songSearchClose('unrelated', 'Amazing Grace'), 'Unrelated search excluded');
check(!songSearchClose('ab', 'abc'), 'Short fuzzy queries excluded');
check(songSearchDistance('พระคุณ', 'พระคุน') === 1, 'Unicode edit distance');
check(songSearchNormalize('  Grace & MERCY  ') === 'grace mercy', 'Search normalization');
$charts = ['en' => "{Verse}\n[G]Hello\n[D]Again", 'th' => "{Verse}\nสวัสดี\nอีกครั้ง"];
$lineGroups = [];
$combined = combineCharts($charts, $lineGroups);
$combinedLines = explode("\n", rtrim($combined, "\n"));
check($combined === combineCharts($charts), 'Line grouping does not alter exported chart text');
check(count($lineGroups) === count($combinedLines), 'Line grouping follows combined chart indexes');
$hello = array_search('[G]Hello', $combinedLines, true);
$translation = array_search('สวัสดี', $combinedLines, true);
$again = array_search('[D]Again', $combinedLines, true);
check($hello !== false && $translation !== false && $lineGroups[$hello] === $lineGroups[$translation], 'Translations share a logical line group');
check($again !== false && $lineGroups[$hello] !== $lineGroups[$again], 'Successive lyric lines have separate groups');
combineCharts(['en' => "[G]Hello\n[D]Again", 'th' => 'สวัสดี'], $lineGroups);
check(count(array_unique($lineGroups)) === 3, 'Unaligned language sections keep separate line groups');
combineCharts(['en' => '[G]Hello'], $lineGroups);
check($lineGroups === [], 'Single-language charts need no translation grouping');
check(cleanPreviewUrl('https://audio-ssl.itunes.apple.com/preview.m4a') !== null, 'Trusted preview accepted');
check(cleanPreviewUrl('https://attacker.example/preview.mp3') === null, 'Untrusted preview rejected');
$source = ['title' => 'Grace', 'artist' => 'A', 'original_key' => 'G', 'versions' => [
    'en' => ['title' => 'Grace', 'lyrics' => '[G]Grace', 'spotify' => 'javascript:alert(1)', 'youtube' => '', 'preview_url' => 'https://attacker.example/x.mp3'],
    'xx' => ['title' => 'Unknown language', 'lyrics' => 'ignored'],
]];
$clean = osdCleanSong($source);
check(array_keys($clean['versions']) === ['en'], 'Import keeps only supported languages');
check($clean['versions']['en']['spotify'] === '' && $clean['versions']['en']['preview_url'] === '', 'Import drops unsafe media links');
foreach ([['original_key' => 'H'], ['versions' => []], ['versions' => ['en' => ['lyrics' => str_repeat('a', 200001)]]]] as $change) {
    try { osdCleanSong(array_replace($source, $change)); throw new RuntimeException('Invalid source song accepted'); }
    catch (UnexpectedValueException $error) { check(true, 'Import rejects invalid source songs'); }
}
putenv('OSD_BASE_URL=');
foreach (['', 'http://songs.example.org', 'https://user@songs.example.org', 'https://songs.example.org/?x=1', 'ftp://songs.example.org'] as $url) {
    putenv('OSD_BASE_URL=' . $url);
    try { osdBaseUrl(); throw new RuntimeException('Unsafe source URL accepted'); }
    catch (RuntimeException $error) { check($error->getMessage() === 'opensongdatabase is not configured.', 'Unsafe source URL rejected'); }
}
putenv('OSD_BASE_URL=https://songs.example.org/');
check(osdBaseUrl() === 'https://songs.example.org', 'Source URL normalized');
check(osdCleanBaseUrl('https://songs.example.org/') === 'https://songs.example.org', 'Admin source URL normalized');
check(osdCleanBaseUrl('') === '', 'Empty admin source URL turns importing off');
foreach (['http://songs.example.org', 'https://user@songs.example.org', 'https://songs.example.org/?x=1', "https://songs.example.org/\nbad", ['bad'], str_repeat('a', 1001)] as $url) {
    try { osdCleanBaseUrl($url); throw new RuntimeException('Invalid admin source URL accepted'); }
    catch (InvalidArgumentException $error) { check(true, 'Invalid admin source URL rejected'); }
}
check(count(splitSqlStatements('SELECT 1; SELECT 2;')) === 2, 'Migration statements split');
echo "PHP regression checks passed\n";
