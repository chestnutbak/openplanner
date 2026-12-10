<?php
declare(strict_types=1);
if (getenv('OPENPLANNER_TEST_DISPOSABLE') !== '1') throw new RuntimeException('Run only against an isolated disposable database.');
require __DIR__ . '/../lib/bootstrap.php';
$db = db();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'planner_eligibility_test'
    || (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() !== 0) {
    throw new RuntimeException('The fixture requires an empty disposable planner_eligibility_test database.');
}
$password = bin2hex(random_bytes(16));
$db->prepare("INSERT INTO users (username, display_name, password_hash, role, active) VALUES ('planner_fixture_owner', 'Disposable owner', ?, 'user', 1)")
    ->execute([password_hash($password, PASSWORD_DEFAULT)]);
$owner = (int) $db->lastInsertId();
$db->prepare("INSERT INTO organizations (name, created_by) VALUES ('Disposable planner eligibility', ?)")->execute([$owner]);
$org = (int) $db->lastInsertId();
$db->prepare("INSERT INTO org_members (org_id, user_id, level) VALUES (?, ?, 'owner')")->execute([$org, $owner]);
$db->prepare("INSERT INTO teams (org_id, name) VALUES (?, 'Disposable team')")->execute([$org]);
$team = (int) $db->lastInsertId();
$db->prepare("INSERT INTO positions (team_id, name, slots, allow_team_lead) VALUES (?, 'Guitar', 20, 1)")->execute([$team]);
$position = (int) $db->lastInsertId();
$db->prepare("INSERT INTO positions (team_id, name, slots) VALUES (?, 'Team leader', 20)")->execute([$team]);
$leader = (int) $db->lastInsertId();
$db->prepare('UPDATE teams SET leader_position_id = ? WHERE id = ?')->execute([$leader, $team]);
$date = $db->query("SELECT DATE_FORMAT(CURDATE(), '%Y-%m-%d')")->fetchColumn();
$services = [];
foreach (['one' => '09:00:00', 'two' => '09:00:00', 'three' => '14:00:00'] as $name => $time) {
    $db->prepare('INSERT INTO services (org_id, title, service_date, service_time, owner_id) VALUES (?, ?, ?, ?, ?)')
        ->execute([$org, "Disposable $name", $date, $time, $owner]);
    $services[$name] = (int) $db->lastInsertId();
}
$people = [];
foreach (['available', 'date_blocked', 'service_blocked', 'time_conflict', 'total_limit', 'team_limit', 'zero_limit', 'at_limit', 'over_limit', 'declined'] as $name) {
    $db->prepare('INSERT INTO people (org_id, name) VALUES (?, ?)')->execute([$org, "Disposable $name"]);
    $people[$name] = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO person_positions (person_id, position_id) VALUES (?, ?)')->execute([$people[$name], $position]);
}
$assign = $db->prepare('INSERT INTO service_assignments (service_id, person_id, position_id, status) VALUES (?, ?, ?, ?)');
foreach ([['one', 'time_conflict', $position, 'accepted'], ['two', 'time_conflict', $position, 'accepted'],
          ['three', 'total_limit', $position, 'accepted'], ['three', 'team_limit', $position, 'accepted'],
          ['one', 'at_limit', $leader, 'accepted'], ['one', 'over_limit', $position, 'accepted'],
          ['three', 'over_limit', $position, 'accepted'], ['one', 'declined', $position, 'declined']] as [$service, $person, $pos, $status]) {
    $assign->execute([$services[$service], $people[$person], $pos, $status]);
}
$db->prepare('INSERT INTO blockouts (person_id, start_date, end_date) VALUES (?, ?, ?)')->execute([$people['date_blocked'], $date, $date]);
$db->prepare('INSERT INTO service_unavailability (person_id, service_id) VALUES (?, ?)')->execute([$people['service_blocked'], $services['one']]);
foreach (['total_limit' => 1, 'zero_limit' => 0, 'at_limit' => 1, 'over_limit' => 1] as $person => $limit) {
    $db->prepare('INSERT INTO person_serving_limits (person_id, monthly_limit) VALUES (?, ?)')->execute([$people[$person], $limit]);
}
$db->prepare('INSERT INTO person_team_serving_limits (person_id, team_id, monthly_limit) VALUES (?, ?, 1)')->execute([$people['team_limit'], $team]);
echo json_encode(compact('org', 'password', 'people', 'services', 'position', 'date'), JSON_THROW_ON_ERROR);
