<?php
declare(strict_types=1);

// Web push subscription management and the inbox the service worker reads when a push arrives.
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/notify.php';
require_once __DIR__ . '/lib/releases.php';

try {
    $db = db();
    $user = requireUser();
    $action = (string) ($_GET['action'] ?? '');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET' && $action === 'key') {
        respond(['key' => vapidKeys($db)['public'], 'subscribed' => (int) $db->query('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ' . (int) $user['id'])->fetchColumn()]);
    }

    if ($method === 'GET' && $action === 'inbox') {
        require_once __DIR__ . '/lib/branding.php';
        $lang = $db->prepare('SELECT ui_lang FROM users WHERE id = ?');
        $lang->execute([$user['id']]);
        $lang = $lang->fetchColumn() === 'th' ? 'th' : 'en';
        $items = notificationInbox($db, $user['id'], $lang);
        $items = array_merge($items, releaseNoticeInbox($db, (int) $user['id'], $lang, __DIR__));
        respond(['items' => $items, 'brand_name' => siteBranding()['name']]);
    }

    if ($method !== 'POST') {
        fail('method', 'Method not allowed.', 405);
    }
    requireCsrf();
    $input = jsonBody();

    if ($action === 'subscribe') {
        $endpoint = $input['endpoint'] ?? null;
        if (!is_string($endpoint) || !validPushEndpoint($endpoint)) {
            fail('invalid', 'Invalid subscription.');
        }
        $db->prepare('INSERT INTO push_subscriptions (user_id, endpoint_hash, endpoint, user_agent) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), endpoint = VALUES(endpoint)')
            ->execute([$user['id'], hash('sha256', $endpoint), $endpoint, substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)]);
        respond(['ok' => true], 201);
    }

    if ($action === 'unsubscribe') {
        $db->prepare('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint_hash = ?')->execute([$user['id'], hash('sha256', (string) ($input['endpoint'] ?? ''))]);
        respond(['ok' => true]);
    }

    if ($action === 'test') {
        $person = $db->prepare('SELECT p.id, p.org_id FROM people p JOIN org_members m ON m.org_id = p.org_id AND m.user_id = p.user_id WHERE p.user_id = ? ORDER BY p.id LIMIT 1');
        $person->execute([$user['id']]);
        $person = $person->fetch();
        if (!$person) {
            fail('invalid', 'You are not on any organization roster.');
        }
        $db->prepare("INSERT INTO notifications (org_id, person_id, kind, status, payload) VALUES (?, ?, 'text', 'queued', ?)")
            ->execute([$person['org_id'], $person['id'], json_encode(['text' => 'Test notification ✓ / ทดสอบการแจ้งเตือน ✓', 'force' => 'push'], JSON_UNESCAPED_UNICODE)]);
        // Delivery happens in notify_worker.php (cron), never in the web request.
        respond(['sent' => 1, 'queued' => true]);
    }
    fail('not_found', 'Unknown action.', 404);
} catch (Throwable $error) {
    error_log($error->__toString());
    fail('server', 'Something went wrong. Please try again.', 500);
}
