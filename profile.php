<?php
declare(strict_types=1);

// Personal notification settings for the signed-in user (apply to every team they belong to).
require __DIR__ . '/lib/bootstrap.php';

try {
    $db = db();
    $user = requireUser();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string) ($_GET['action'] ?? '');

    if ($method === 'GET' && $action === 'settings') {
        $pref = $db->prepare('SELECT notify_pref FROM users WHERE id = ?');
        $pref->execute([$user['id']]);
        $people = $db->prepare('SELECT COUNT(*) FROM people WHERE user_id = ?');
        $people->execute([$user['id']]);
        respond(['pref' => (string) ($pref->fetchColumn() ?: 'auto'), 'has_person' => (int) $people->fetchColumn() > 0]);
    }

    if ($method !== 'POST') {
        fail('method', 'Method not allowed.', 405);
    }
    requireCsrf();
    $input = jsonBody();

    if ($action === 'set_pref') {
        $pref = (string) ($input['pref'] ?? '');
        if (!in_array($pref, ['auto', 'push', 'none'], true)) {
            fail('invalid', 'Invalid request.');
        }
        $db->prepare('UPDATE users SET notify_pref = ? WHERE id = ?')->execute([$pref, $user['id']]);
        respond(['ok' => true]);
    }

    fail('not_found', 'Unknown action.', 404);
} catch (Throwable $error) {
    error_log($error->__toString());
    fail('server', 'The database is unavailable.', 500);
}
