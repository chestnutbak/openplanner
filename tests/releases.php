<?php
declare(strict_types=1);
require __DIR__ . '/../lib/releases.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$tag = '2026-12-08.2';
$asset = [
    'name' => "openplanner-$tag.zip",
    'state' => 'uploaded',
    'size' => 100,
    'digest' => 'sha256:' . str_repeat('a', 64),
    'browser_download_url' => "https://github.com/chestnutbak/openplanner/releases/download/$tag/openplanner-$tag.zip",
];
$release = ['tag_name' => $tag, 'draft' => false, 'prerelease' => false, 'assets' => [$asset]];
expect(parseRelease($release)['tag'] === $tag, 'A valid stable release should be accepted.');
foreach (['2026-02-29', '2026-12-08.1', '2026-12-08.02', 'v2026-12-08', '2026-12-08/../../x'] as $invalid) {
    expect(releaseVersion($invalid) === null, 'Invalid tags must be rejected.');
}
expect(compareReleases('2026-12-08.10', '2026-12-08.2') > 0, 'Same-day release numbers must sort numerically.');
expect(compareReleases('2026-12-09', '2026-12-08.999') > 0, 'Later dates must sort after earlier releases.');
expect(releaseVersion('2028-02-29') !== null, 'Leap-day releases must be valid.');
$newer = array_merge($release, ['tag_name' => '2026-12-08.10']);
$prerelease = array_merge($release, ['tag_name' => '2026-12-09', 'prerelease' => true]);
expect(newestRelease([$prerelease, $release, $newer])['tag_name'] === '2026-12-08.10', 'Select the newest stable dated tag from the release list.');
foreach ([
    ['prerelease' => true],
    ['assets' => [array_merge($asset, ['digest' => null])]],
    ['assets' => [array_merge($asset, ['browser_download_url' => 'https://example.com/archive.zip'])]],
    ['assets' => [$asset, $asset]],
] as $change) {
    try {
        parseRelease(array_merge($release, $change));
        throw new RuntimeException('An invalid release was accepted.');
    } catch (UnexpectedValueException) {
    }
}
echo "Release metadata tests passed.\n";
