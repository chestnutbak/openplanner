<?php
declare(strict_types=1);

// Organization (tenant) access. Every query for teams, people and schedules must be scoped by an org id
// that has been through requireOrg(), which checks the signed-in user's level in that organization.

const ORG_LEVELS = ['viewer' => 0, 'member' => 1, 'song_plan' => 2, 'scheduler' => 3, 'admin' => 4, 'owner' => 5];

function activeOrgInvite(PDO $db, string $token, bool $lock = false): ?array
{
    if ($token === '') return null;
    $statement = $db->prepare('SELECT * FROM org_invites WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()' . ($lock ? ' FOR UPDATE' : ''));
    $statement->execute([hash('sha256', $token)]);
    return $statement->fetch() ?: null;
}

function songPlannersReady(PDO $db): bool
{
    static $ready;
    return $ready ??= str_contains((string) $db->query("SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'org_members_level_chk'")->fetchColumn(), 'song_plan');
}

function canEditSongPlan(string $level): bool
{
    return $level === 'song_plan' || orgLevelAtLeast($level, 'admin');
}

function runningOrderReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'service_items'")->fetchColumn() === 1;
}

function serviceOrderPositionsReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'positions' AND COLUMN_NAME IN ('order_sermon', 'order_announcement')")->fetchColumn() === 2;
}

function serviceOrderPeople(array $assignments): array
{
    $result = ['sermon' => [], 'announcement' => []];
    foreach ($assignments as $assignment) {
        if ($assignment['status'] === 'declined') continue;
        foreach (array_keys($result) as $type) {
            if (!empty($assignment['order_' . $type])) {
                $result[$type][] = [
                    'position' => $assignment['position'],
                    'person' => $assignment['person'],
                    'status' => $assignment['status'],
                ];
            }
        }
    }
    return $result;
}

function serviceOrderPeopleForService(PDO $db, int $orgId, int $serviceId, string $level, int $userId): array
{
    if (!serviceOrderPositionsReady($db)) return serviceOrderPeople([]);
    $visibility = orgLevelAtLeast($level, 'scheduler') ? '' : " AND (a.status = 'accepted' OR pe.user_id = ?)";
    $statement = $db->prepare(
        "SELECT a.status, pe.name AS person, po.name AS position, po.order_sermon, po.order_announcement
           FROM service_assignments a JOIN services s ON s.id = a.service_id
           JOIN people pe ON pe.id = a.person_id AND pe.org_id = s.org_id
           JOIN positions po ON po.id = a.position_id JOIN teams t ON t.id = po.team_id AND t.org_id = s.org_id
          WHERE s.org_id = ? AND s.id = ? $visibility
          ORDER BY t.position_order, t.name, t.id, po.name, po.id, pe.name, pe.id"
    );
    $args = [$orgId, $serviceId];
    if ($visibility !== '') $args[] = $userId;
    $statement->execute($args);
    return serviceOrderPeople($statement->fetchAll());
}

function organizationViewersReady(PDO $db): bool
{
    static $ready;
    return $ready ??= str_contains((string) $db->query("SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'org_members_level_chk'")->fetchColumn(), 'viewer');
}

function plannerTeamsReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planner_teams'")->fetchColumn() === 1;
}

function plannerTeamIds(PDO $db, array $user, int $orgId, string $level): array
{
    if (orgLevelAtLeast($level, 'admin')) {
        $statement = $db->prepare('SELECT id FROM teams WHERE org_id = ?');
        $statement->execute([$orgId]);
    } elseif ($level === 'scheduler' && plannerTeamsReady($db)) {
        $statement = $db->prepare('SELECT pt.team_id FROM planner_teams pt JOIN teams t ON t.id = pt.team_id AND t.org_id = pt.org_id WHERE pt.org_id = ? AND pt.user_id = ?');
        $statement->execute([$orgId, $user['id']]);
    } else {
        return [];
    }
    return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

function requirePlannerTeam(PDO $db, array $user, int $orgId, int $teamId): void
{
    $level = requireOrg($db, $user, $orgId, 'scheduler');
    if (!in_array($teamId, plannerTeamIds($db, $user, $orgId, $level), true)) {
        fail('forbidden', 'You may only schedule your assigned teams.', 403);
    }
}

function servingLimitsReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('person_serving_limits', 'person_team_serving_limits')")->fetchColumn() === 2;
}

function servingLimits(PDO $db, int $orgId): array
{
    $totals = $db->prepare('SELECT l.person_id, l.monthly_limit FROM person_serving_limits l JOIN people p ON p.id = l.person_id WHERE p.org_id = ?');
    $totals->execute([$orgId]);
    $teams = $db->prepare('SELECT l.person_id, l.team_id, l.monthly_limit FROM person_team_serving_limits l JOIN people p ON p.id = l.person_id JOIN teams t ON t.id = l.team_id WHERE p.org_id = ? AND t.org_id = ?');
    $teams->execute([$orgId, $orgId]);
    $result = ['total' => [], 'teams' => []];
    foreach ($totals->fetchAll() as $row) $result['total'][(int) $row['person_id']] = (int) $row['monthly_limit'];
    foreach ($teams->fetchAll() as $row) $result['teams'][(int) $row['person_id']][(int) $row['team_id']] = (int) $row['monthly_limit'];
    return $result;
}

function servingLimitUsage(PDO $db, int $orgId, array $services): array
{
    $dates = array_values(array_filter(array_column($services, 'service_date')));
    $usage = ['total' => [], 'teams' => []];
    if (!$dates) return $usage;
    sort($dates);
    $start = substr($dates[0], 0, 7) . '-01';
    $end = (new DateTimeImmutable(substr(end($dates), 0, 7) . '-01'))->modify('last day of this month')->format('Y-m-d');
    $query = $db->prepare("SELECT DISTINCT a.person_id, a.service_id, s.service_date, p.team_id
        FROM service_assignments a JOIN services s ON s.id = a.service_id JOIN positions p ON p.id = a.position_id
        WHERE s.org_id = ? AND s.service_date BETWEEN ? AND ? AND a.status <> 'declined'");
    $query->execute([$orgId, $start, $end]);
    foreach ($query->fetchAll() as $row) {
        $person = (int) $row['person_id']; $team = (int) $row['team_id'];
        $month = substr($row['service_date'], 0, 7); $service = (int) $row['service_id'];
        $usage['total'][$person][$month][$service] = true;
        $usage['teams'][$person][$team][$month][$service] = true;
    }
    return $usage;
}

function servingLimitConflicts(array $limits, array $usage, int $person, int $team, ?string $date, int $service, bool $existing = false): array
{
    $result = [];
    foreach (['total' => $limits['total'][$person] ?? null, 'team' => $limits['teams'][$person][$team] ?? null] as $kind => $limit) {
        if ($limit === null) continue;
        if ($date === null) {
            if (!$existing) $result[$kind] = ['count' => null, 'limit' => $limit];
            continue;
        }
        $month = substr($date, 0, 7);
        $services = $kind === 'total' ? ($usage['total'][$person][$month] ?? []) : ($usage['teams'][$person][$team][$month] ?? []);
        $count = count($services);
        $projected = $count + (isset($services[$service]) ? 0 : 1);
        if (($existing && $count > $limit) || (!$existing && ($limit === 0 || $projected > $limit))) {
            $result[$kind] = ['count' => $existing ? $count : $projected, 'limit' => $limit];
        }
    }
    return $result;
}

function teamLeadersReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teams' AND COLUMN_NAME IN ('leader_position_id', 'allow_leader_double_booking')")->fetchColumn() === 2;
}

function optionalTeamLeadersReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teams' AND COLUMN_NAME = 'leader_enabled'")->fetchColumn() === 1;
}

function teamAutoScheduleReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teams' AND COLUMN_NAME = 'auto_schedule_enabled'")->fetchColumn() === 1;
}

function disabledLeaderPosition(array $position): bool
{
    return (int) ($position['leader_position_id'] ?? 0) === (int) $position['id']
        && empty($position['leader_enabled']);
}

function fiveLevelPriorityReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (string) $db->query("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'positions' AND COLUMN_NAME = 'priority'")->fetchColumn() === '2';
}

function positionLeaderRestrictionsReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'positions' AND COLUMN_NAME = 'disallow_team_lead'")->fetchColumn() === 1;
}

function positionSkillLevelsReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'person_positions' AND COLUMN_NAME = 'skill_level'")->fetchColumn() === 1;
}

function positionLeaderBookingReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'positions' AND COLUMN_NAME = 'allow_team_lead'")->fetchColumn() === 1;
}

function positionPairGroupsReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'position_pair_groups'")->fetchColumn() === 1;
}

function positionPairGroups(PDO $db, int $orgId): array
{
    if (!positionPairGroupsReady($db)) return [];
    $statement = $db->prepare('SELECT g.* FROM position_pair_groups g JOIN teams t ON t.id = g.team_id WHERE t.org_id = ?');
    $statement->execute([$orgId]);
    $groups = [];
    foreach ($statement->fetchAll() as $row) {
        $groups[] = ['team_id' => (int) $row['team_id'], 'pairs' => [
            [(int) $row['first_a'], (int) $row['first_b']],
            [(int) $row['second_a'], (int) $row['second_b']],
        ]];
    }
    return $groups;
}

function pairGroupState(array $group, array $assignedPositions): array
{
    $active = [];
    foreach ($group['pairs'] as $index => $pair) {
        if (array_intersect($pair, $assignedPositions)) $active[] = $index;
    }
    return $active;
}

function pairPositionConflict(array $groups, int $positionId, array $assignedPositions): bool
{
    foreach ($groups as $group) {
        foreach ($group['pairs'] as $index => $pair) {
            if (!in_array($positionId, $pair, true)) continue;
            $active = pairGroupState($group, $assignedPositions);
            return in_array($positionId, $assignedPositions, true) || ($active && $active !== [$index]);
        }
    }
    return false;
}

function pairPersonConflict(array $groups, int $positionId, int $personId, array $assignments): bool
{
    foreach ($groups as $group) {
        foreach ($group['pairs'] as $pair) {
            if (!in_array($positionId, $pair, true)) continue;
            $partner = $pair[0] === $positionId ? $pair[1] : $pair[0];
            foreach ($assignments as $assignment) {
                if ((int) $assignment['position_id'] === $partner && (int) $assignment['person_id'] === $personId) return true;
            }
        }
    }
    return false;
}

function serviceAvailabilityReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'service_unavailability'")->fetchColumn() === 1;
}

function serviceAvailabilityWindow(PDO $db): array
{
    return $db->query(
        "SELECT DATE_FORMAT(CURDATE(), '%Y-%m-01') AS start_date,
                DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL
                    IF(CURDATE() >= DATE_SUB(LAST_DAY(CURDATE()), INTERVAL 6 DAY), 2, 1) MONTH), '%Y-%m-01') AS end_date"
    )->fetch();
}

function serviceUnavailability(PDO $db, int $orgId): array
{
    if (!serviceAvailabilityReady($db)) return [];
    $statement = $db->prepare('SELECT u.person_id, u.service_id FROM service_unavailability u JOIN people p ON p.id = u.person_id JOIN services s ON s.id = u.service_id WHERE p.org_id = ? AND s.org_id = ?');
    $statement->execute([$orgId, $orgId]);
    $result = [];
    foreach ($statement->fetchAll() as $row) $result[(int) $row['service_id']][(int) $row['person_id']] = true;
    return $result;
}

function schedulingPositions(PDO $db, int $orgId): array
{
    $leaderFields = teamLeadersReady($db) ? 't.leader_position_id, t.allow_leader_double_booking' : 'NULL AS leader_position_id, 0 AS allow_leader_double_booking';
    $leaderFields .= optionalTeamLeadersReady($db) ? ', t.leader_enabled' : ', 1 AS leader_enabled';
    $leaderFields .= teamAutoScheduleReady($db) ? ', t.auto_schedule_enabled' : ', 1 AS auto_schedule_enabled';
    $statement = $db->prepare("SELECT p.*, t.name AS team, $leaderFields FROM positions p JOIN teams t ON t.id = p.team_id WHERE t.org_id = ? ORDER BY t.position_order, p.name, p.id");
    $statement->execute([$orgId]);
    return $statement->fetchAll();
}

function serviceTimesConflict(array $service, array $other): bool
{
    if ((int) $service['id'] === (int) $other['service_id']) return true;
    return $service['service_date'] !== null && $service['service_date'] === $other['service_date']
        && ($service['service_time'] === null || $other['service_time'] === null
            || $service['service_time'] === $other['service_time']);
}

function assignmentConflicts(array $service, array $position, array $other): bool
{
    if (!serviceTimesConflict($service, $other)) return false;
    if (leaderPositionConflict($service, $position, $other)) return true;
    return !((int) $service['id'] === (int) $other['service_id']
        && (int) $position['team_id'] === (int) $other['team_id']
        && (array_key_exists('allow_team_lead', $position) || !empty($position['allow_leader_double_booking']))
        && (((int) $position['id'] === (int) $position['leader_position_id'])
            !== ((int) $other['position_id'] === (int) $position['leader_position_id'])));
}

function leaderPositionConflict(array $service, array $position, array $other): bool
{
    if ((int) $service['id'] !== (int) $other['service_id']
        || (int) $position['team_id'] !== (int) $other['team_id']) return false;
    $leaderId = (int) $position['leader_position_id'];
    if ((int) $position['id'] === $leaderId && (int) $other['position_id'] !== $leaderId) {
        return array_key_exists('allow_team_lead', $position)
            ? empty($other['allow_team_lead']) : !empty($other['disallow_team_lead']);
    }
    return (int) $other['position_id'] === $leaderId && (int) $position['id'] !== $leaderId
        && (array_key_exists('allow_team_lead', $position)
            ? empty($position['allow_team_lead']) : !empty($position['disallow_team_lead']));
}

function schedulingAssignments(PDO $db, int $orgId, array $services): array
{
    if (!$services) return [];
    $ids = array_column($services, 'id');
    $dates = array_values(array_unique(array_filter(array_column($services, 'service_date'))));
    $filter = 's.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
    if ($dates) $filter .= ' OR s.service_date IN (' . implode(',', array_fill(0, count($dates), '?')) . ')';
    $leaderRestriction = positionLeaderRestrictionsReady($db) ? 'p.disallow_team_lead' : '0 AS disallow_team_lead';
    if (positionLeaderBookingReady($db)) $leaderRestriction .= ', p.allow_team_lead';
    $statement = $db->prepare(
        "SELECT a.id, a.service_id, a.person_id, a.position_id, a.status, p.team_id, p.name AS position, t.name AS team, s.title AS service, $leaderRestriction, s.service_date, s.service_time
           FROM service_assignments a JOIN services s ON s.id = a.service_id
           JOIN positions p ON p.id = a.position_id JOIN teams t ON t.id = p.team_id
          WHERE s.org_id = ? AND ($filter)"
    );
    $statement->execute([$orgId, ...$ids, ...$dates]);
    return $statement->fetchAll();
}

function plannerAssignmentConflicts(PDO $db, int $orgId, array $services): array
{
    $byService = array_column($services, null, 'id');
    $positions = array_column(schedulingPositions($db, $orgId), null, 'id');
    $assignments = schedulingAssignments($db, $orgId, $services);
    $busy = [];
    foreach ($assignments as $assignment) $busy[(int) $assignment['person_id']][] = $assignment;
    $blocks = $db->prepare('SELECT b.person_id, b.start_date, b.end_date FROM blockouts b JOIN people p ON p.id = b.person_id WHERE p.org_id = ?');
    $blocks->execute([$orgId]);
    $byPerson = [];
    foreach ($blocks->fetchAll() as $block) $byPerson[(int) $block['person_id']][] = $block;
    $limits = servingLimitsReady($db) ? servingLimits($db, $orgId) : ['total' => [], 'teams' => []];
    $usage = ($limits['total'] || $limits['teams']) ? servingLimitUsage($db, $orgId, $services) : ['total' => [], 'teams' => []];
    $result = [];
    foreach ($assignments as $assignment) {
        $service = $byService[(int) $assignment['service_id']] ?? null;
        if (!$service) continue;
        $person = (int) $assignment['person_id'];
        $position = $positions[(int) $assignment['position_id']];
        $key = implode(':', [$assignment['service_id'], $assignment['position_id'], $person]);
        $conflicts = ['leader_conflict' => false, 'date_conflict' => false, 'schedule_conflicts' => [], 'limit_conflicts' => []];
        if ($assignment['status'] !== 'declined') {
            foreach ($byPerson[$person] ?? [] as $block) {
                if ($service['service_date'] !== null && $block['start_date'] <= $service['service_date'] && $block['end_date'] >= $service['service_date']) {
                    $conflicts['date_conflict'] = true;
                    break;
                }
            }
            $conflicts['limit_conflicts'] = servingLimitConflicts($limits, $usage, $person, (int) $position['team_id'], $service['service_date'], (int) $service['id'], true);
            foreach ($busy[$person] ?? [] as $other) {
                if ($other['status'] === 'declined' || (int) $other['id'] === (int) $assignment['id']) continue;
                if (leaderPositionConflict($service, $position, $other)) {
                    $conflicts['leader_conflict'] = true;
                } elseif (assignmentConflicts($service, $position, $other)) {
                    $conflicts['schedule_conflicts'][] = [
                        'service' => $other['service'], 'date' => $other['service_date'], 'time' => $other['service_time'],
                        'team' => $other['team'], 'position' => $other['position'],
                    ];
                }
            }
        }
        $result[$key] = $conflicts;
    }
    return $result;
}

function schedulablePeople(PDO $db, int $orgId): array
{
    $statement = $db->prepare("SELECT p.id, p.name FROM people p
        LEFT JOIN org_members m ON m.org_id = p.org_id AND m.user_id = p.user_id
        WHERE p.org_id = ? AND p.active = 1 AND (m.level IS NULL OR m.level <> 'viewer')");
    $statement->execute([$orgId]);
    return $statement->fetchAll();
}

function eligibleServicePeople(PDO $db, int $orgId, array $services, ?int $positionId = null): array
{
    $unavailable = serviceUnavailability($db, $orgId);
    $positions = schedulingPositions($db, $orgId);
    if ($positionId !== null) $positions = array_values(array_filter($positions, static fn ($position) => (int) $position['id'] === $positionId));
    $people = array_map('intval', array_column(schedulablePeople($db, $orgId), 'id'));
    $limits = servingLimitsReady($db) ? servingLimits($db, $orgId) : ['total' => [], 'teams' => []];
    $usage = ($limits['total'] || $limits['teams']) ? servingLimitUsage($db, $orgId, $services) : ['total' => [], 'teams' => []];
    $busy = [];
    foreach (schedulingAssignments($db, $orgId, $services) as $assignment) {
        $busy[(int) $assignment['person_id']][] = $assignment;
    }
    $blocks = $db->prepare('SELECT b.person_id, b.start_date, b.end_date FROM blockouts b JOIN people p ON p.id = b.person_id WHERE p.org_id = ?');
    $blocks->execute([$orgId]);
    $byPerson = [];
    foreach ($blocks->fetchAll() as $block) $byPerson[(int) $block['person_id']][] = $block;
    $result = [];
    foreach ($services as $service) {
        $result[(int) $service['id']] = [];
        foreach ($positions as $position) {
            $result[(int) $service['id']][(int) $position['id']] = [];
            if (disabledLeaderPosition($position)) continue;
            foreach ($people as $personId) {
                if (servingLimitConflicts($limits, $usage, $personId, (int) $position['team_id'], $service['service_date'], (int) $service['id'])) continue;
                if (isset($unavailable[(int) $service['id']][$personId])) continue;
                foreach ($busy[$personId] ?? [] as $assignment) {
                    if ($assignment['status'] === 'declined') {
                        if ((int) $assignment['service_id'] === (int) $service['id']) continue 2;
                    } elseif (assignmentConflicts($service, $position, $assignment)) continue 2;
                }
                foreach ($byPerson[$personId] ?? [] as $block) {
                    if ($service['service_date'] !== null && $service['service_date'] >= $block['start_date']
                        && $service['service_date'] <= $block['end_date']) continue 2;
                }
                $result[(int) $service['id']][(int) $position['id']][] = $personId;
            }
        }
    }
    return $result;
}

// Serialize manual and automatic assignment writes; caller owns the transaction.
function lockOrgSchedule(PDO $db, int $orgId): void
{
    $db->prepare('SELECT id FROM organizations WHERE id = ? FOR UPDATE')->execute([$orgId]);
}

function plannerLeaseReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planner_leases'")->fetchColumn() === 1;
}

function requirePlannerLease(PDO $db, int $orgId, int $userId, bool $required): void
{
    if (!plannerLeaseReady($db)) {
        if ($required) fail('migration_required', 'Run migration 020_planner_leases before using the master planner.', 409);
        return;
    }
    $query = $db->prepare('SELECT user_id, token_hash FROM planner_leases WHERE org_id = ? AND expires_at > NOW()');
    $query->execute([$orgId]);
    $lease = $query->fetch();
    $token = (string) ($_SERVER['HTTP_X_PLANNER_TOKEN'] ?? '');
    if (!$lease && !$required && $token === '') return;
    if (!$lease || (int) $lease['user_id'] !== $userId || !preg_match('/^[a-f0-9]{64}$/', $token)
        || !hash_equals($lease['token_hash'], hash('sha256', $token))) {
        fail('planner_locked', 'The master planner is in use or your planner session has expired.', 409);
    }
}

// Caller owns the transaction so organization, membership and roster creation stay atomic.
function createOrganization(PDO $db, string $name, int $creatorId, array $owner): int
{
    $db->prepare('INSERT INTO organizations (name, created_by) VALUES (?, ?)')->execute([$name, $creatorId]);
    $id = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO org_members (org_id, user_id, level) VALUES (?, ?, 'owner')")->execute([$id, $owner['id']]);
    $db->prepare('INSERT INTO people (org_id, user_id, name) VALUES (?, ?, ?)')->execute([$id, $owner['id'], $owner['display_name'] ?: $owner['username']]);
    return $id;
}

function orgLevelAtLeast(string $have, string $need): bool
{
    return (ORG_LEVELS[$have] ?? -1) >= (ORG_LEVELS[$need] ?? 99);
}

// Organizations the user belongs to, with their level.
function userOrgs(PDO $db, int $userId): array
{
    $statement = $db->prepare('SELECT o.id, o.name, m.level FROM org_members m JOIN organizations o ON o.id = m.org_id WHERE m.user_id = ? ORDER BY o.name');
    $statement->execute([$userId]);
    return $statement->fetchAll();
}

// Returns the user's level in the organization or stops with 403. Site admins are not automatically members: tenants stay separate.
function requireOrg(PDO $db, array $user, int $orgId, string $minLevel = 'viewer'): string
{
    $statement = $db->prepare('SELECT level FROM org_members WHERE org_id = ? AND user_id = ?');
    $statement->execute([$orgId, $user['id']]);
    $level = $statement->fetchColumn();
    if ($level === false || !orgLevelAtLeast((string) $level, $minLevel)) {
        fail('forbidden', 'You do not have permission to do that.', 403);
    }
    return (string) $level;
}

// Loads a row that must belong to the organization (teams, people, services...) or stops with 404.
function orgRow(PDO $db, string $table, int $id, int $orgId): array
{
    $allowed = ['teams' => 'org_id', 'people' => 'org_id', 'services' => 'org_id'];
    if (!isset($allowed[$table])) {
        throw new InvalidArgumentException('Unknown table.');
    }
    $statement = $db->prepare("SELECT * FROM $table WHERE id = ? AND org_id = ?");
    $statement->execute([$id, $orgId]);
    $row = $statement->fetch();
    if (!$row) {
        fail('not_found', 'Not found.', 404);
    }
    return $row;
}

function positionInOrg(PDO $db, int $positionId, int $orgId): array
{
    $statement = $db->prepare('SELECT p.* FROM positions p JOIN teams t ON t.id = p.team_id WHERE p.id = ? AND t.org_id = ?');
    $statement->execute([$positionId, $orgId]);
    $row = $statement->fetch();
    if (!$row) {
        fail('not_found', 'Not found.', 404);
    }
    return $row;
}

function cleanText(mixed $value, int $max): string
{
    $text = trim((string) $value);
    return strlen($text) > $max ? substr($text, 0, $max) : $text;
}
