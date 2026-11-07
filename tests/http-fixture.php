<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (getenv('TEST_DATABASE') !== '1' || !getenv('TEST_AUTH_PASSWORD')) {
    fwrite(STDERR, "Use only a disposable database with TEST_DATABASE=1 and TEST_AUTH_PASSWORD set.\n");
    exit(1);
}
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/languages.php';
$db = db();
foreach (['regression_admin' => 'admin', 'regression_viewer' => 'user'] as $name => $role) {
    $db->prepare('INSERT INTO users (username, display_name, password_hash, role) VALUES (?, ?, ?, ?)')
        ->execute([$name, 'HTTP regression fixture', password_hash(getenv('TEST_AUTH_PASSWORD'), PASSWORD_DEFAULT), $role]);
}
$userId = (int) $db->lastInsertId();
$db->prepare('INSERT INTO organizations (name, created_by) VALUES (?, ?)')
    ->execute(['Regression usage organization', $userId]);
$orgId = (int) $db->lastInsertId();
$db->prepare("INSERT INTO org_members (org_id, user_id, level) VALUES (?, ?, 'owner')")
    ->execute([$orgId, $userId]);
$db->exec("INSERT INTO songs (title, original_key) VALUES ('Regression usage fixture', 'G')");
$songId = (int) $db->lastInsertId();
saveVersions($db, $songId, ['en' => ['title' => 'Regression usage fixture', 'lyrics' => '[G]Usage fixture', 'spotify' => '', 'youtube' => '']]);
foreach ([-1, 1] as $days) {
    $db->prepare("INSERT INTO services (org_id, title, service_date) VALUES (?, ?, DATE_ADD(CURRENT_DATE, INTERVAL $days DAY))")
        ->execute([$orgId, 'Regression usage service']);
    $db->prepare('INSERT INTO service_songs (service_id, song_id) VALUES (?, ?)')
        ->execute([(int) $db->lastInsertId(), $songId]);
}
echo "Disposable HTTP test accounts created\n";
recordOperationalAlert('regression', 'fixture_failure', 123);
