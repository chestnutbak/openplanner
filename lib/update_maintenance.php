<?php
declare(strict_types=1);

function updatePrivateDirectory(): ?string
{
    $configured = (string) (config()['updates']['private_dir'] ?? (getenv('UPDATE_PRIVATE_DIR') ?: ''));
    if ($configured === '') return null;
    $path = realpath($configured);
    $root = realpath(dirname(__DIR__));
    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($path === false || $root === false || !is_dir($path) || !is_writable($path)) {
        throw new RuntimeException('The update private directory is unavailable.');
    }
    foreach (array_filter([$root, $documentRoot]) as $publicPath) {
        $candidate = PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
        $publicPath = PHP_OS_FAMILY === 'Windows' ? strtolower($publicPath) : $publicPath;
        if ($candidate === $publicPath || str_starts_with($candidate . DIRECTORY_SEPARATOR, $publicPath . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('The update private directory must be outside the web and application roots.');
        }
    }
    return $path;
}

function updateMaintenanceResponse(): never
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "OpenPlanner is in update maintenance mode.\n");
        exit(1);
    }
    http_response_code(503);
    header('Cache-Control: no-store');
    header('Retry-After: 60');
    $api = ['api.php', 'auth.php', 'monitoring.php', 'org.php', 'osd_import.php', 'push.php', 'release_updates.php', 'services.php'];
    if (in_array(basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')), $api, true)) {
        header('Content-Type: application/json; charset=utf-8');
        echo '{"code":"maintenance","error":"OpenPlanner is temporarily unavailable for an update."}';
    } else {
        header('Content-Type: text/html; charset=utf-8');
        readfile(dirname(__DIR__) . '/maintenance.html');
    }
    exit;
}

function enterApplicationGate(): void
{
    try {
        $directory = updatePrivateDirectory();
        if ($directory === null) return;
        $lock = fopen($directory . DIRECTORY_SEPARATOR . 'openplanner-update.lock', 'c+');
        if ($lock === false || !flock($lock, LOCK_SH | LOCK_NB)) {
            if (is_resource($lock)) fclose($lock);
            updateMaintenanceResponse();
        }
        if (is_file($directory . DIRECTORY_SEPARATOR . 'openplanner-maintenance')) {
            flock($lock, LOCK_UN);
            fclose($lock);
            updateMaintenanceResponse();
        }
        $GLOBALS['openplanner_update_lock'] = $lock;
    } catch (Throwable $error) {
        error_log('Update maintenance gate failed: ' . $error->getMessage());
        updateMaintenanceResponse();
    }
}

function beginUpdateMaintenance(string $directory): void
{
    $marker = $directory . DIRECTORY_SEPARATOR . 'openplanner-maintenance';
    $handle = @fopen($marker, 'x');
    if ($handle === false) throw new RuntimeException('An update or recovery is already in progress.');
    $written = fwrite($handle, "Update in progress. Restore the backup before removing this marker after a failure.\n");
    $closed = fclose($handle);
    if ($written === false || !$closed) {
        if (!unlink($marker)) error_log('Could not clear the incomplete maintenance marker.');
        throw new RuntimeException('Could not write the maintenance marker.');
    }
    $lock = $GLOBALS['openplanner_update_lock'] ?? null;
    if (!is_resource($lock)) {
        if (!unlink($marker)) error_log('Could not clear the maintenance marker.');
        throw new RuntimeException('The application update lock is unavailable.');
    }
    flock($lock, LOCK_UN);
    $deadline = microtime(true) + 30;
    do {
        if (flock($lock, LOCK_EX | LOCK_NB)) return;
        usleep(100000);
    } while (microtime(true) < $deadline);
    if (!unlink($marker)) throw new RuntimeException('Could not clear the maintenance marker after a lock timeout.');
    throw new RuntimeException('Existing requests did not finish in time. Try again.');
}

function finishUpdateMaintenance(string $directory): void
{
    $marker = $directory . DIRECTORY_SEPARATOR . 'openplanner-maintenance';
    if (!unlink($marker)) throw new RuntimeException('Could not clear the maintenance marker.');
    $lock = $GLOBALS['openplanner_update_lock'] ?? null;
    if (is_resource($lock)) flock($lock, LOCK_UN);
}
