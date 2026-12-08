<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/releases.php';

try {
    requireAdmin();
    $db = db();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST') {
        requireCsrf();
        $input = jsonBody();
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $seen = (string) ($input['last_seen'] ?? '');
        $occurrences = filter_var($input['occurrences'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || !$occurrences || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $seen)) {
            fail('invalid', 'Choose an alert to acknowledge.');
        }
        $update = $db->prepare('UPDATE operational_alerts SET acknowledged_at = NOW()
            WHERE id = ? AND last_seen = ? AND occurrences = ? AND acknowledged_at IS NULL');
        $update->execute([$id, $seen, $occurrences]);
        if ($update->rowCount() !== 1) {
            fail('conflict', 'This alert changed. Refresh before acknowledging.', 409);
        }
        respond(['ok' => true]);
    }
    if ($method !== 'GET') fail('method', 'Use GET or POST.', 405);
    session_write_close();
    $db->exec('DELETE FROM operational_alerts WHERE last_seen < NOW() - INTERVAL 30 DAY');
    $count = (int) $db->query('SELECT COUNT(*) FROM operational_alerts WHERE acknowledged_at IS NULL')->fetchColumn();
    if (($_GET['action'] ?? '') === 'count') {
        $update = null;
        if (releaseUpdatesReady($db)) {
            try {
                $update = checkReleaseUpdates($db, __DIR__, true)['available'];
            } catch (Throwable $error) {
                error_log('Release update check failed: ' . $error->__toString());
                recordOperationalAlert('updates', 'check_failed');
                $update = releaseStatus($db, __DIR__)['available'];
            }
        }
        respond(['pending' => $count, 'update_available' => $update]);
    }
    $rows = $db->query('SELECT id, source, code, reference_id, occurrences, first_seen, last_seen, acknowledged_at
        FROM operational_alerts ORDER BY acknowledged_at IS NOT NULL, last_seen DESC, id DESC LIMIT 50')->fetchAll();
    respond(['alerts' => $rows, 'pending' => $count]);
} catch (Throwable $error) {
    error_log($error->__toString());
    fail('server', 'Operational alerts are unavailable. Check the database, migrations and server logs.', 500);
}
