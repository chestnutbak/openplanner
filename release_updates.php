<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/releases.php';

function updateEnvironment(array $status): array
{
    try {
        updateTempDirectory(__DIR__);
        $temporaryReady = true;
    } catch (RuntimeException $error) {
        error_log('Update temporary storage unavailable: ' . $error->getMessage());
        $temporaryReady = false;
    }
    $status['install_ready'] = extension_loaded('zip') && extension_loaded('curl')
        && $temporaryReady && is_writable(__DIR__) && is_resource($GLOBALS['openplanner_update_lock'] ?? null);
    return $status;
}

try {
    $action = (string) ($_GET['action'] ?? 'status');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($action === 'scheduled') {
        if ($method !== 'POST') fail('method', 'Use POST.', 405);
        $token = (string) (config()['updates']['check_token'] ?? (getenv('UPDATE_CHECK_TOKEN') ?: ''));
        $provided = (string) ($_SERVER['HTTP_X_OPENPLANNER_UPDATE_TOKEN'] ?? '');
        if (strlen($token) < 32 || !hash_equals($token, $provided)) fail('forbidden', 'Forbidden.', 403);
        $db = db();
        if (!releaseUpdatesReady($db)) fail('migration_required', 'Apply migration 021 first.', 409);
        respond(checkReleaseUpdates($db, __DIR__, true));
    }
    requireAdmin();
    $db = db();
    if (!releaseUpdatesReady($db)) fail('migration_required', 'Apply migration 021 first.', 409);
    if ($method === 'GET' && $action === 'status') respond(updateEnvironment(releaseStatus($db, __DIR__)));
    if ($method === 'POST' && $action === 'check') {
        requireCsrf();
        session_write_close();
        respond(updateEnvironment(checkReleaseUpdates($db, __DIR__)));
    }
    if ($method === 'POST' && $action === 'install') {
        requireCsrf();
        $input = jsonBody();
        $tag = $input['tag'] ?? null;
        $skip = $input['skip_backup'] ?? null;
        if (!is_string($tag) || releaseVersion($tag) === null || !is_bool($skip)) {
            fail('invalid', 'Select a release and backup option.', 422);
        }
        require_once __DIR__ . '/lib/update_installer.php';
        session_write_close();
        ignore_user_abort(true);
        set_time_limit(300);
        try {
            respond(installRelease($db, __DIR__, $tag, $skip));
        } catch (UpdateBackupException $error) {
            fail('backup_failed', $error->getMessage(), 409);
        } catch (Throwable $error) {
            error_log('Release installation failed: ' . $error->__toString());
            if (is_file(__DIR__ . DIRECTORY_SEPARATOR . '.openplanner-maintenance')) {
                fail('recovery_required', 'Update interrupted after changes began. Restore the database and application files before clearing maintenance; check private server logs.', 500);
            }
            fail('install_failed', 'Update could not be installed. Check the private server logs.', 500);
        }
    }
    fail('method', 'Unknown action or method.', 405);
} catch (Throwable $error) {
    error_log('Release update check failed: ' . $error->__toString());
    recordOperationalAlert('updates', 'check_failed');
    fail('server', 'Could not check for updates. Check server logs and try again.', 500);
}
