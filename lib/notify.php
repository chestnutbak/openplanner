<?php
declare(strict_types=1);

require_once __DIR__ . '/webpush.php';

// Notifications for scheduling. Messages are queued in the `notifications` table and delivered by
// `php notify_worker.php` (run from cron every minute), so a slow or failing messaging API never blocks a request.
// Channel: web push to the installed app. (LINE and Messenger were removed for now.)

// Queues a message for a person. The channel is resolved when it is sent.
function queueNotification(PDO $db, int $orgId, int $personId, string $kind, array $payload): void
{
    $db->prepare('INSERT INTO notifications (org_id, person_id, kind, payload) VALUES (?, ?, ?, ?)')
        ->execute([$orgId, $personId, $kind, json_encode($payload, JSON_UNESCAPED_UNICODE)]);
}

function notifyText(string $kind, array $p, string $lang = 'th'): string
{
    $when = trim(preg_replace('/^(\d{4})-(\d{2})-(\d{2})$/', '$3/$2/$1', (string) ($p['date'] ?? '')) . ' ' . ($p['time'] ?? ''));
    $en = match ($kind) {
        'scheduled' => "You are scheduled: {$p['service']} ({$p['position']}) on $when. Please accept or decline: {$p['url']}",
        'reminder' => "Reminder: {$p['service']} ({$p['position']}) on $when. {$p['url']}",
        default => (string) ($p['text'] ?? ''),
    };
    $th = match ($kind) {
        'scheduled' => "คุณถูกจัดเข้าเวร: {$p['service']} ({$p['position']}) วันที่ $when กรุณาตอบรับหรือปฏิเสธ: {$p['url']}",
        'reminder' => "เตือนความจำ: {$p['service']} ({$p['position']}) วันที่ $when {$p['url']}",
        default => (string) ($p['text'] ?? ''),
    };
    return $lang === 'th' ? $th : $en;
}

// The inbox follows account memberships, never the organization currently open in the app.
function notificationInbox(PDO $db, int $userId, string $lang): array
{
    $rows = $db->prepare("SELECT n.id, n.org_id, n.kind, n.payload, o.name AS organization
        FROM notifications n
        JOIN people p ON p.id = n.person_id AND p.org_id = n.org_id
        JOIN org_members m ON m.org_id = n.org_id AND m.user_id = p.user_id
        JOIN organizations o ON o.id = n.org_id
        WHERE p.user_id = ? AND n.channel = 'push' AND n.status = 'sent' AND n.seen_at IS NULL
        ORDER BY n.id DESC LIMIT 10");
    $rows->execute([$userId]);
    $items = [];
    foreach ($rows->fetchAll() as $row) {
        $payload = json_decode($row['payload'], true) ?: [];
        $items[] = ['id' => (int) $row['id'], 'organization' => $row['organization'],
            'text' => notifyText($row['kind'], $payload, $lang), 'url' => 'schedule.php?org=' . (int) $row['org_id']];
        $db->prepare('UPDATE notifications SET seen_at = NOW() WHERE id = ?')->execute([$row['id']]);
    }
    return $items;
}

// Delivers queued notifications; returns how many were sent.
function deliverQueuedNotifications(PDO $db, int $limit = 50): int
{
    $rows = $db->query("SELECT n.id, n.kind, n.payload, n.attempts, p.user_id, IF(p.user_id IS NULL, p.notify_pref, u.notify_pref) AS notify_pref, (SELECT COUNT(*) FROM push_subscriptions ps WHERE ps.user_id = p.user_id) AS push_count, m.user_id AS member_id, u.active FROM notifications n JOIN people p ON p.id = n.person_id AND p.org_id = n.org_id LEFT JOIN users u ON u.id = p.user_id LEFT JOIN org_members m ON m.org_id = n.org_id AND m.user_id = p.user_id WHERE n.status = 'queued' ORDER BY n.id LIMIT " . (int) $limit)->fetchAll();
    $sent = 0;
    $done = $db->prepare("UPDATE notifications SET status = ?, channel = ?, error = ?, attempts = attempts + 1, sent_at = IF(? = 'sent', NOW(), NULL) WHERE id = ?");
    foreach ($rows as $row) {
        if ($row['user_id'] !== null && ($row['member_id'] === null || !(int) $row['active'])) {
            $done->execute(['skipped', 'none', 'Account inactive or no longer a member.', 'skipped', $row['id']]);
            continue;
        }
        $pref = $row['notify_pref'];
        $forced = (json_decode($row['payload'], true) ?: [])['force'] ?? '';
        $channel = match (true) {
            $forced === 'push' && (int) $row['push_count'] > 0 => 'push',
            $pref === 'none' => 'none',
            ($pref === 'push' || $pref === 'auto') && (int) $row['push_count'] > 0 => 'push',
            default => 'none',
        };
        if ($channel === 'none') {
            $done->execute(['skipped', 'none', 'No channel linked.', 'skipped', $row['id']]);
            continue;
        }
        try {
            if ($channel === 'push') {
                if (sendWebPush($db, (int) $row['user_id']) < 1) {
                    throw new RuntimeException('No push subscription accepted the message.');
                }
            }
            $done->execute(['sent', $channel, '', 'sent', $row['id']]);
            $sent++;
        } catch (Throwable $error) {
            $failed = (int) $row['attempts'] + 1 >= 3;
            $done->execute([$failed ? 'failed' : 'queued', $channel, substr($error->getMessage(), 0, 300), 'x', $row['id']]);
            if ($failed) recordOperationalAlert('notifications', 'delivery_failed', (int) $row['id']);
        }
    }
    return $sent;
}
