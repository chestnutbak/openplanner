<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/update_installer.php';

function assertUpdate(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function rejectUpdate(callable $operation): void
{
    try {
        $operation();
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException('An unsafe update was accepted.');
}

function config(): array
{
    return ['updates' => ['private_dir' => getenv('OP_UPDATE_TEST_LEGACY') ?: '']];
}

function assertMaintenanceBlocksRequest(): void
{
    $code = 'function config(): array { return ["updates" => ["private_dir" => getenv("OP_UPDATE_TEST_LEGACY") ?: ""]]; }'
        . 'require getenv("OP_UPDATE_TEST_HELPER"); enterApplicationGate(getenv("OP_UPDATE_TEST_ROOT")); echo "unexpected access";';
    $process = proc_open([PHP_BINARY, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start maintenance test.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    assertUpdate(proc_close($process) !== 0 && $output === '' && str_contains($error, 'maintenance'), 'Maintenance did not block a request.');
}

$base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'openplanner-update-test-' . bin2hex(random_bytes(12));
if (!mkdir($base, 0700)) throw new RuntimeException('Could not create the test directory.');
try {
    $files = [];
    foreach (['lib/bootstrap.php', 'lib/update_maintenance.php', 'lib/update_installer.php',
        'lib/releases.php', 'lib/migrations.php', 'release_updates.php', 'maintenance.html'] as $name) {
        $files[$name] = hash('sha256', $name);
    }
    $manifest = ['version' => '2026-12-08.2', 'files' => $files];
    $archive = $base . '/valid.zip';
    $zip = new ZipArchive();
    assertUpdate($zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) === true, 'Could not create fixture archive.');
    foreach ($files as $name => $_) $zip->addFromString($name, $name);
    $zip->addFromString('release-manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    assertUpdate($zip->close(), 'Could not finish fixture archive.');
    mkdir($base . '/stage', 0700);
    assertUpdate(updateExtract($archive, $base . '/stage', '2026-12-08.2') === $manifest, 'Valid release did not extract.');
    rejectUpdate(static fn () => updateExtract($archive, $base . '/stage', '2026-12-09'));
    $unsafe = $base . '/unsafe.zip';
    assertUpdate($zip->open($unsafe, ZipArchive::CREATE | ZipArchive::EXCL) === true, 'Could not create unsafe fixture.');
    foreach ($files as $name => $_) $zip->addFromString($name, $name);
    $zip->addFromString('release-manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $zip->addFromString('../escape.php', 'unsafe');
    assertUpdate($zip->close(), 'Could not finish unsafe fixture.');
    mkdir($base . '/unsafe-stage', 0700);
    rejectUpdate(static fn () => updateExtract($unsafe, $base . '/unsafe-stage', '2026-12-08.2'));
    assertUpdate(!file_exists($base . '/escape.php'), 'An archive entry escaped the staging directory.');
    foreach (['../config.local.php', 'storage/file', '/absolute', 'folder/../file', 'config.local.php',
        '.openplanner-maintenance', '.openplanner-update.lock'] as $path) {
        assertUpdate(!updatePath($path), 'Unsafe package path was accepted.');
    }
    rejectUpdate(static fn () => updateManifest(['version' => '2026-12-08', 'files' => ['a' => str_repeat('a', 64), 'A' => str_repeat('a', 64)]]));
    $applied = ['022_test.sql' => hash('sha256', 'applied')];
    updateVerifyReleaseMigrations($applied, ['migrations/022_test.sql' => $applied['022_test.sql']]);
    rejectUpdate(static fn () => updateVerifyReleaseMigrations($applied, ['migrations/022_test.sql' => hash('sha256', 'different')]));

    mkdir($base . '/installed', 0700);
    file_put_contents($base . '/installed/app.php', 'original');
    $old = ['version' => '2026-12-08', 'files' => ['app.php' => hash('sha256', 'original')]];
    file_put_contents($base . '/installed/release-manifest.json', json_encode($old, JSON_THROW_ON_ERROR));
    updateVerifyInstallation($base . '/installed', ['version' => '2026-12-08.2', 'files' => ['app.php' => hash('sha256', 'new')]]);
    file_put_contents($base . '/installed/app.php', 'modified locally');
    rejectUpdate(static fn () => updateVerifyInstallation($base . '/installed', ['version' => '2026-12-08.2', 'files' => ['app.php' => hash('sha256', 'new')]]));
    $new = ['version' => '2026-12-08.2', 'files' => ['app.php' => hash('sha256', 'new')]];
    file_put_contents($base . '/installed/app.php', 'new');
    file_put_contents($base . '/installed/release-manifest.json', json_encode($new, JSON_THROW_ON_ERROR));
    file_put_contents($base . '/stage/release-manifest.json', json_encode($new, JSON_THROW_ON_ERROR));
    updateVerifyInstalledFiles($base . '/installed', $base . '/stage', $old, $new);
    file_put_contents($base . '/installed/app.php', 'corrupted');
    rejectUpdate(static fn () => updateVerifyInstalledFiles($base . '/installed', $base . '/stage', $old, $new));
    file_put_contents($base . '/installed/app.php', 'new');
    file_put_contents($base . '/installed/release-manifest.json', '{}');
    rejectUpdate(static fn () => updateVerifyInstalledFiles($base . '/installed', $base . '/stage', $old, $new));
    $originalDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    $_SERVER['DOCUMENT_ROOT'] = sys_get_temp_dir();
    rejectUpdate(static fn () => updateTempDirectory($base . '/installed'));
    if ($originalDocumentRoot === null) unset($_SERVER['DOCUMENT_ROOT']);
    else $_SERVER['DOCUMENT_ROOT'] = $originalDocumentRoot;
    assertUpdate(updateTempDirectory($base . '/installed') === realpath(sys_get_temp_dir()), 'System temporary storage was not selected.');
    mkdir($base . '/private', 0700);
    putenv('OP_UPDATE_TEST_LEGACY=' . $base . '/private');
    putenv('OP_UPDATE_TEST_ROOT=' . $base . '/installed');
    putenv('OP_UPDATE_TEST_HELPER=' . dirname(__DIR__) . '/lib/update_maintenance.php');
    enterApplicationGate($base . '/installed');
    beginUpdateMaintenance($base . '/installed');
    assertMaintenanceBlocksRequest();
    updateFilesBackup($base . '/installed', $base . '/files.zip');
    assertUpdate($zip->open($base . '/files.zip') === true, 'Could not open backup fixture.');
    assertUpdate($zip->locateName('.openplanner-maintenance') === false && $zip->locateName('.openplanner-update.lock') === false,
        'Maintenance artifacts must not be backed up.');
    $zip->close();
    finishUpdateMaintenance($base . '/installed');
    putenv('OP_UPDATE_TEST_LEGACY=');
    file_put_contents($base . '/installed/.openplanner-maintenance', 'interrupted');
    assertMaintenanceBlocksRequest();
    unlink($base . '/installed/.openplanner-maintenance');
    putenv('OP_UPDATE_TEST_LEGACY=' . $base . '/private');
    file_put_contents($base . '/private/openplanner-maintenance', 'interrupted');
    assertMaintenanceBlocksRequest();
    unlink($base . '/private/openplanner-maintenance');
    flock($GLOBALS['openplanner_legacy_update_lock'], LOCK_UN);
    assertUpdate(flock($GLOBALS['openplanner_legacy_update_lock'], LOCK_EX | LOCK_NB), 'Could not acquire legacy update lock.');
    assertMaintenanceBlocksRequest();
    flock($GLOBALS['openplanner_legacy_update_lock'], LOCK_UN);
    echo "Update package safety tests passed.\n";
} finally {
    if (isset($GLOBALS['openplanner_update_lock']) && is_resource($GLOBALS['openplanner_update_lock'])) {
        fclose($GLOBALS['openplanner_update_lock']);
    }
    if (isset($GLOBALS['openplanner_legacy_update_lock']) && is_resource($GLOBALS['openplanner_legacy_update_lock'])) {
        fclose($GLOBALS['openplanner_legacy_update_lock']);
    }
    updateRemoveWork($base);
}
