<?php
declare(strict_types=1);
if (getenv('OPENPLANNER_TEST_DISPOSABLE') !== '1') {
    throw new RuntimeException('Run only against an isolated disposable database.');
}
require __DIR__ . '/../lib/bootstrap.php';
$db = db();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'exchange_test'
    || (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() !== 0) {
    throw new RuntimeException('The fixture requires an empty disposable exchange_test database.');
}
$password = bin2hex(random_bytes(16));
$users = [];
foreach (['owner', 'requester', 'sub', 'swap1', 'swap2', 'viewer'] as $name) {
    $db->prepare("INSERT INTO users (username, display_name, password_hash, role, active) VALUES (?, ?, ?, 'user', 1)")
        ->execute(["exchange_test_$name", "Exchange test $name", password_hash($password, PASSWORD_DEFAULT)]);
    $users[$name] = (int) $db->lastInsertId();
}
$db->prepare("INSERT INTO organizations (name, created_by) VALUES ('Disposable exchange test', ?)")->execute([$users['owner']]);
$org = (int) $db->lastInsertId();
$people = [];
foreach ($users as $name => $id) {
    $db->prepare('INSERT INTO org_members (org_id, user_id, level) VALUES (?, ?, ?)')->execute([$org, $id, $name === 'owner' ? 'owner' : ($name === 'viewer' ? 'viewer' : 'member')]);
    $db->prepare('INSERT INTO people (org_id, user_id, name) VALUES (?, ?, ?)')->execute([$org, $id, "Exchange test $name"]);
    $people[$name] = (int) $db->lastInsertId();
}
$db->prepare("INSERT INTO people (org_id, name) VALUES (?, 'Exchange test unlinked')")->execute([$org]);
$people['unlinked'] = (int) $db->lastInsertId();
$db->prepare("INSERT INTO teams (org_id, name) VALUES (?, 'Exchange test team')")->execute([$org]);
$team = (int) $db->lastInsertId();
$db->prepare("INSERT INTO positions (team_id, name, slots) VALUES (?, 'Exchange test guitar', 3)")->execute([$team]);
$position = (int) $db->lastInsertId();
$db->prepare("INSERT INTO positions (team_id, name) VALUES (?, 'Exchange test other')")->execute([$team]);
$otherPosition = (int) $db->lastInsertId();
foreach ($people as $person) {
    $db->prepare('INSERT INTO person_positions (person_id, position_id) VALUES (?, ?)')->execute([$person, $position]);
}
foreach (['sub', 'swap1'] as $name) {
    $db->prepare('INSERT INTO person_positions (person_id, position_id) VALUES (?, ?)')->execute([$people[$name], $otherPosition]);
}
$dates = $db->query("SELECT DATE_FORMAT(CURDATE(), '%Y-%m-%d') AS this_date, DATE_FORMAT(DATE_ADD(LAST_DAY(CURDATE()), INTERVAL 1 DAY), '%Y-%m-%d') AS next_date")->fetch();
$services = [];
foreach (['one' => $dates['this_date'], 'two' => $dates['this_date'], 'three' => $dates['next_date']] as $name => $date) {
    $db->prepare('INSERT INTO services (org_id, title, service_date, service_time, owner_id) VALUES (?, ?, ?, ?, ?)')
        ->execute([$org, "Exchange test $name", $date, '09:00:00', $users['owner']]);
    $services[$name] = (int) $db->lastInsertId();
}
$insert = $db->prepare("INSERT INTO service_assignments (service_id, person_id, position_id, status) VALUES (?, ?, ?, 'accepted')");
$insert->execute([$services['one'], $people['requester'], $position]);
$insert->execute([$services['two'], $people['requester'], $position]);
$insert->execute([$services['two'], $people['sub'], $otherPosition]);
$insert->execute([$services['two'], $people['swap1'], $otherPosition]);
$insert->execute([$services['three'], $people['swap1'], $position]);
$insert->execute([$services['three'], $people['swap2'], $position]);
$db->prepare('INSERT INTO person_serving_limits (person_id, monthly_limit) VALUES (?, 0)')->execute([$people['sub']]);
$db->prepare('INSERT INTO blockouts (person_id, start_date, end_date) VALUES (?, ?, ?)')->execute([$people['sub'], $dates['this_date'], $dates['next_date']]);
echo json_encode(compact('org', 'password', 'users', 'people', 'services', 'position', 'dates'), JSON_THROW_ON_ERROR);
