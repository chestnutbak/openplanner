<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (getenv('TEST_DATABASE') !== '1') {
    fwrite(STDERR, "Run only against a disposable migrated database with TEST_DATABASE=1.\n");
    exit(1);
}
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/languages.php';
require __DIR__ . '/../lib/song_search.php';
require __DIR__ . '/../lib/osd_client.php';
require_once __DIR__ . '/../lib/orgs.php';
require_once __DIR__ . '/../lib/notify.php';
require_once __DIR__ . '/../lib/scheduler.php';
$db = db();
$db->beginTransaction();
try {
    $assert = static function (bool $ok, string $message): void {
        if (!$ok) throw new RuntimeException($message);
        echo "PASS $message\n";
    };
    $db->exec("INSERT INTO users (username, display_name, password_hash, role) VALUES ('multi_org_notifications', 'Notification fixture', 'not-a-login-hash', 'user')");
    $recipientId = (int) $db->lastInsertId();
    $owner = ['id' => $recipientId, 'display_name' => 'Notification fixture', 'username' => 'multi_org_notifications'];
    $notificationOrgs = [];
    foreach (['First notification organization', 'Second notification organization', 'Removed notification organization'] as $name) {
        $org = createOrganization($db, $name, $recipientId, $owner);
        $notificationOrgs[] = $org;
        $person = $db->prepare('SELECT id FROM people WHERE org_id = ? AND user_id = ?');
        $person->execute([$org, $recipientId]);
        $personId = (int) $person->fetchColumn();
        queueNotification($db, $org, $personId, 'text', ['text' => $name]);
        $db->prepare("UPDATE notifications SET status = 'sent', channel = 'push' WHERE org_id = ?")->execute([$org]);
    }
    $db->prepare('DELETE FROM org_members WHERE org_id = ? AND user_id = ?')->execute([$notificationOrgs[2], $recipientId]);
    $inbox = notificationInbox($db, $recipientId, 'en');
    $assert(count($inbox) === 2, 'One account receives notifications across all current organizations, not removed memberships');
    $assert($inbox[0]['organization'] === 'Second notification organization' && $inbox[0]['url'] === 'team?org=' . $notificationOrgs[1], 'Notification identifies and deep-links to its originating organization');
    $assert($inbox[1]['url'] === 'team?org=' . $notificationOrgs[0], 'Other organization remains independently reachable');
    $assert(notificationInbox($db, $recipientId, 'en') === [], 'Delivered inbox entries are marked seen');
    $db->prepare("UPDATE notifications SET status = 'queued' WHERE org_id = ?")->execute([$notificationOrgs[2]]);
    deliverQueuedNotifications($db);
    $retired = $db->query('SELECT status, error FROM notifications WHERE org_id = ' . $notificationOrgs[2])->fetch();
    $assert($retired['status'] === 'skipped' && $retired['error'] === 'Account inactive or no longer a member.', 'Worker does not push notifications for revoked memberships');
    $scheduleOrg = $notificationOrgs[0];
    $db->prepare('INSERT INTO teams (org_id, name) VALUES (?, ?)')->execute([$scheduleOrg, 'Priority fixtures']);
    $teamId = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO positions (team_id, name) VALUES (?, ?)')->execute([$teamId, 'A low position']);
    $lowId = (int) $db->lastInsertId();
    $assert((int) $db->query("SELECT priority FROM positions WHERE id = $lowId")->fetchColumn() === 1, 'Existing and new positions default to Normal priority');
    $db->exec("UPDATE positions SET priority = 0 WHERE id = $lowId");
    $db->prepare('INSERT INTO positions (team_id, name, priority) VALUES (?, ?, 2)')->execute([$teamId, 'Z high position']);
    $highId = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO people (org_id, name) VALUES (?, ?)')->execute([$scheduleOrg, 'Priority volunteer']);
    $volunteer = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO person_positions (person_id, position_id) VALUES (?, ?), (?, ?)')->execute([$volunteer, $lowId, $volunteer, $highId]);
    $db->prepare('INSERT INTO services (org_id, title, service_date) VALUES (?, ?, CURDATE())')->execute([$scheduleOrg, 'Priority service']);
    $serviceId = (int) $db->lastInsertId();
    $scheduled = autoSchedule($db, $scheduleOrg, [$serviceId]);
    $assert(count($scheduled['assignments']) === 1 && $scheduled['assignments'][0]['position_id'] === $highId, 'Higher priority wins when one volunteer can fill either position');
    $assert(count($scheduled['unfilled']) === 1 && $scheduled['unfilled'][0]['position'] === 'A low position', 'Lower priority remains unfilled rather than double-booking the volunteer');
    $db->exec("UPDATE positions SET priority = 1 WHERE team_id = $teamId");
    $scheduled = autoSchedule($db, $scheduleOrg, [$serviceId]);
    $assert($scheduled['assignments'][0]['position_id'] === $lowId, 'Equal priorities preserve previous position ordering');
    $db->prepare('INSERT INTO service_assignments (service_id, person_id, position_id) VALUES (?, ?, ?)')->execute([$serviceId, $volunteer, $lowId]);
    $db->exec("UPDATE positions SET priority = 2 WHERE id = $highId");
    $assert(autoSchedule($db, $scheduleOrg, [$serviceId])['assignments'] === [], 'Changing priority never replaces an existing assignment');
    $db->exec("INSERT INTO users (username, display_name, password_hash, role) VALUES ('osd_import_fixture', 'Import fixture', 'not-a-login-hash', 'user')");
    $importer = (int) $db->lastInsertId();
    $source = ['id' => 77, 'title' => 'Imported fixture', 'artist' => 'Test', 'original_key' => 'G',
        'versions' => ['en' => ['title' => 'Imported fixture', 'lyrics' => '[G]Grace and [D]mercy', 'spotify' => '', 'youtube' => '']]];
    $first = osdStoreSong($db, 77, $source, $importer, str_repeat('a', 64));
    $source['versions']['en']['lyrics'] = '[G]Changed chart';
    $again = osdStoreSong($db, 77, $source, $importer, str_repeat('a', 64));
    $assert($first['id'] === $again['id'], 'Refreshing an imported song updates its local copy');
    $assert($db->query("SELECT lyrics FROM song_versions WHERE song_id = {$first['id']}")->fetchColumn() === '[G]Changed chart', 'Refresh replaces the imported chart');
    $other = osdStoreSong($db, 77, $source, $importer, str_repeat('b', 64));
    $assert($other['id'] !== $first['id'], 'Songs from different sources never overwrite each other');
    $db->prepare('INSERT INTO song_aliases (song_id, title) VALUES (?, ?)')->execute([$first['id'], 'Mercy fixture']);
    $assert(in_array($first['id'], songSearchSimilarIds($db, 'Imported fixtur', 'G', ''), true), 'Imported songs are searchable');
    $db->prepare('DELETE FROM songs WHERE id = ?')->execute([$first['id']]);
    $assert((int) $db->query("SELECT COUNT(*) FROM song_versions WHERE song_id = {$first['id']}")->fetchColumn() === 0, 'Song cleanup cascades versions');
} finally {
    $db->rollBack();
}
try {
    recordOperationalAlert('regression', 'fixture_failure', 123);
    recordOperationalAlert('regression', 'fixture_failure', 456);
    $alert = $db->query("SELECT * FROM operational_alerts WHERE source = 'regression' AND code = 'fixture_failure'")->fetch();
    $assert((int) $alert['occurrences'] === 2 && (int) $alert['reference_id'] === 456, 'Repeated alerts aggregate without raw payloads');
    $db->exec("UPDATE operational_alerts SET acknowledged_at = NOW() WHERE source = 'regression'");
    recordOperationalAlert('regression', 'fixture_failure', 789);
    $alert = $db->query("SELECT * FROM operational_alerts WHERE source = 'regression' AND code = 'fixture_failure'")->fetch();
    $assert($alert['acknowledged_at'] === null && (int) $alert['occurrences'] === 3, 'Recurring failure reopens acknowledged alert');
    $db->exec("UPDATE operational_alerts SET last_seen = NOW() - INTERVAL 31 DAY WHERE source = 'regression'");
    recordOperationalAlert('regression', 'fixture_failure', 1);
    $assert((int) $db->query("SELECT occurrences FROM operational_alerts WHERE source = 'regression'")->fetchColumn() === 1, 'Expired alerts are removed after 30 days');
} finally {
    $db->exec("DELETE FROM operational_alerts WHERE source = 'regression'");
}
echo "Database regression checks passed\n";
