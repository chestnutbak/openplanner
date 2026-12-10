<?php
declare(strict_types=1);

// Organizations (tenants), teams, people and scheduling. GET reads, POST changes (JSON body + X-CSRF-Token).
// Levels: viewer (read-only), member (own assignments), song_plan (set lists), scheduler (people scheduling),
// admin (teams, positions, members, invites), owner (everything).
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/orgs.php';
require __DIR__ . '/lib/notify.php';
require __DIR__ . '/lib/scheduler.php';
require_once __DIR__ . '/lib/antispam.php';
require_once __DIR__ . '/lib/songs.php';

function intParam(array $source, string $key): int
{
    return (int) filter_var($source[$key] ?? 0, FILTER_VALIDATE_INT);
}

function validDate(mixed $value): ?string
{
    $text = (string) $value;
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) && strtotime($text) !== false ? $text : null;
}

function serviceAttendanceReady(PDO $db): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $ready = false;
    try {
        $ready = (bool) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'service_attendance'")->fetchColumn();
    } catch (Throwable $error) {
        $ready = false;
    }
    return $ready;
}

function swapRequestsReady(PDO $db): bool
{
    try {
        return (bool) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'service_swap_requests'")->fetchColumn();
    } catch (Throwable $error) {
        return false;
    }
}

function personQualifiedForPosition(PDO $db, int $personId, int $positionId): bool
{
    $statement = $db->prepare('SELECT COUNT(*) FROM person_positions WHERE person_id = ? AND position_id = ?');
    $statement->execute([$personId, $positionId]);
    return (int) $statement->fetchColumn() > 0;
}

function personAssignedToService(PDO $db, int $personId, int $serviceId): bool
{
    $statement = $db->prepare("SELECT COUNT(*) FROM service_assignments WHERE person_id = ? AND service_id = ? AND status <> 'declined'");
    $statement->execute([$personId, $serviceId]);
    return (int) $statement->fetchColumn() > 0;
}

function exchangeRecipientEligible(PDO $db, int $orgId, int $personId): bool
{
    $statement = $db->prepare("SELECT COUNT(*) FROM people p
        JOIN users u ON u.id = p.user_id AND u.active = 1
        JOIN org_members m ON m.org_id = p.org_id AND m.user_id = p.user_id AND m.level <> 'viewer'
        WHERE p.id = ? AND p.org_id = ? AND p.active = 1");
    $statement->execute([$personId, $orgId]);
    return (int) $statement->fetchColumn() > 0;
}

function volunteerSignupReady(PDO $db): bool
{
    try {
        return (bool) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'service_signup_settings'")->fetchColumn();
    } catch (Throwable $error) {
        return false;
    }
}

function serviceTemplatesReady(PDO $db): bool
{
    try {
        return (bool) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'service_templates'")->fetchColumn();
    } catch (Throwable $error) {
        return false;
    }
}

function personForUser(PDO $db, int $orgId, int $userId): ?array
{
    $statement = $db->prepare('SELECT * FROM people WHERE org_id = ? AND user_id = ?');
    $statement->execute([$orgId, $userId]);
    return $statement->fetch() ?: null;
}

function availabilityPerson(PDO $db, array $user, int $orgId, array $input): array
{
    if (isset($input['person_id'])) {
        requireOrg($db, $user, $orgId, 'admin');
        return orgRow($db, 'people', intParam($input, 'person_id'), $orgId);
    }
    $person = personForUser($db, $orgId, $user['id']);
    if (!$person) {
        fail('invalid', 'You are not on this organization’s roster.');
    }
    return $person;
}

function baseUrl(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\');
}

try {
    $db = db();
    $user = requireUser();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string) ($_GET['action'] ?? '');

    if ($method === 'GET') {
        if ($action === 'orgs') {
            respond(['orgs' => userOrgs($db, $user['id'])]);
        }
        if ($action === 'admin_orgs') {
            requireAdmin();
            $rows = $db->query("SELECT o.id, o.name, o.created_at, (SELECT COUNT(*) FROM org_members m WHERE m.org_id = o.id) AS members, (SELECT COUNT(*) FROM people p WHERE p.org_id = o.id) AS people, (SELECT u.username FROM org_members m JOIN users u ON u.id = m.user_id WHERE m.org_id = o.id AND m.level = 'owner' ORDER BY m.user_id LIMIT 1) AS owner FROM organizations o ORDER BY o.name")->fetchAll();
            respond(['orgs' => $rows]);
        }
        $orgId = intParam($_GET, 'org');
        $level = requireOrg($db, $user, $orgId);

        if ($action === 'service_availability') {
            $all = ($_GET['all'] ?? '') === '1';
            if ($all) requireOrg($db, $user, $orgId, 'admin');
            else $person = availabilityPerson($db, $user, $orgId, $_GET);
            if (!serviceAvailabilityReady($db)) respond(['ready' => false]);
            $window = serviceAvailabilityWindow($db);
            $services = $db->prepare('SELECT id, title, service_date, service_time FROM services WHERE org_id = ? AND service_date >= ? AND service_date < ? ORDER BY service_date, service_time, id');
            $services->execute([$orgId, $window['start_date'], $window['end_date']]);
            $unavailable = serviceUnavailability($db, $orgId);
            $byPerson = [];
            foreach ($unavailable as $serviceId => $people) {
                foreach ($people as $personId => $_) {
                    if ($all || $personId === (int) $person['id']) $byPerson[$personId][] = $serviceId;
                }
            }
            respond(['ready' => true, 'services' => $services->fetchAll(), 'unavailable' => (object) $byPerson]);
        }

        if ($action === 'serving_limits') {
            $all = ($_GET['all'] ?? '') === '1';
            if ($all) requireOrg($db, $user, $orgId, 'admin');
            else $person = availabilityPerson($db, $user, $orgId, $_GET);
            if (!servingLimitsReady($db)) {
                respond(['ready' => false]);
            }
            $limits = servingLimits($db, $orgId);
            if ($all) respond(['ready' => true, 'total' => (object) $limits['total'], 'teams' => (object) $limits['teams']]);
            respond(['ready' => true, 'total' => $limits['total'][(int) $person['id']] ?? null,
                'teams' => (object) ($limits['teams'][(int) $person['id']] ?? [])]);
        }

        if ($action === 'swap_exchange') {
            if (!swapRequestsReady($db)) respond(['ready' => false, 'options' => [], 'incoming' => [], 'outgoing' => []]);
            $person = personForUser($db, $orgId, $user['id']);
            $options = [];
            $substitutePeople = [];
            if ($person) {
                $optionRows = $db->prepare(
                    'SELECT s.id AS service_id, s.title, s.service_date, s.service_time,
                            po.id AS position_id, po.name AS position, pe.id AS person_id, pe.name AS person
                       FROM service_assignments a
                       JOIN services s ON s.id = a.service_id
                       JOIN people pe ON pe.id = a.person_id
                       JOIN users u ON u.id = pe.user_id AND u.active = 1
                       JOIN org_members m ON m.org_id = pe.org_id AND m.user_id = pe.user_id AND m.level <> \'viewer\'
                       JOIN positions po ON po.id = a.position_id
                      WHERE s.org_id = ? AND pe.org_id = s.org_id AND pe.active = 1 AND a.status = \'accepted\' AND pe.id <> ?
                        AND (s.service_date IS NULL OR s.service_date >= CURDATE())
                      ORDER BY s.service_date IS NULL, s.service_date, s.service_time, s.id, po.name'
                );
                $optionRows->execute([$orgId, $person['id']]);
                $ownAssignments = $db->prepare("SELECT a.service_id, a.position_id FROM service_assignments a
                    JOIN services s ON s.id = a.service_id
                    JOIN person_positions pp ON pp.person_id = a.person_id AND pp.position_id = a.position_id
                    WHERE a.person_id = ? AND s.org_id = ? AND a.status = 'accepted'
                      AND (s.service_date IS NULL OR s.service_date >= CURDATE())");
                $ownAssignments->execute([$person['id'], $orgId]);
                $own = $ownAssignments->fetchAll();
                foreach ($optionRows->fetchAll() as $option) {
                    $optionPositionId = (int) $option['position_id'];
                    $optionServiceId = (int) $option['service_id'];
                    $targetPersonId = (int) $option['person_id'];
                    if (!personQualifiedForPosition($db, $targetPersonId, $optionPositionId)) continue;
                    if (personAssignedToService($db, (int) $person['id'], $optionServiceId)) continue;
                    foreach ($own as $ownAssignment) {
                        $ownServiceId = (int) $ownAssignment['service_id'];
                        $ownPositionId = (int) $ownAssignment['position_id'];
                        if ($ownPositionId !== $optionPositionId || $ownServiceId === $optionServiceId) continue;
                        if (personAssignedToService($db, $targetPersonId, $ownServiceId)) continue;
                        $options[] = $option + ['requester_service_id' => $ownServiceId, 'requester_position_id' => $ownPositionId];
                    }
                }
                $substituteRows = $db->prepare(
                    'SELECT pe.id AS person_id, pe.name, pp.position_id
                       FROM people pe JOIN person_positions pp ON pp.person_id = pe.id
                       JOIN users u ON u.id = pe.user_id AND u.active = 1
                       JOIN org_members m ON m.org_id = pe.org_id AND m.user_id = pe.user_id AND m.level <> \'viewer\'
                      WHERE pe.org_id = ? AND pe.active = 1 AND pe.id <> ? ORDER BY pe.name, pp.position_id'
                );
                $substituteRows->execute([$orgId, $person['id']]);
                foreach ($substituteRows->fetchAll() as $substitutePerson) {
                    foreach ($own as $ownAssignment) {
                        if ((int) $substitutePerson['position_id'] !== (int) $ownAssignment['position_id']) continue;
                        if (personAssignedToService($db, (int) $substitutePerson['person_id'], (int) $ownAssignment['service_id'])) continue;
                        $substitutePeople[] = $substitutePerson + ['requester_service_id' => (int) $ownAssignment['service_id']];
                    }
                }
            }
            $incoming = [];
            $outgoing = [];
            if ($person) {
                $requests = $db->prepare(
                    'SELECT r.id, r.request_kind, r.requester_person_id, r.target_service_id,
                            r.target_position_id, r.target_person_id, r.requester_service_id,
                            r.requester_position_id, r.status, r.requested_at,
                            ts.title AS target_service, ts.service_date AS target_date, ts.service_time AS target_time, tp.name AS target_position, tt.name AS target_team,
                            rp.name AS requester_person,
                            targetp.name AS target_person,
                            rs.title AS requester_service, rs.service_date AS requester_date, rs.service_time AS requester_time, rpo.name AS requester_position, rt.name AS requester_team
                       FROM service_swap_requests r
                       JOIN services ts ON ts.id = r.target_service_id
                       JOIN positions tp ON tp.id = r.target_position_id
                       JOIN teams tt ON tt.id = tp.team_id
                       JOIN people rp ON rp.id = r.requester_person_id
                       JOIN people targetp ON targetp.id = r.target_person_id
                       LEFT JOIN services rs ON rs.id = r.requester_service_id
                       LEFT JOIN positions rpo ON rpo.id = r.requester_position_id
                       LEFT JOIN teams rt ON rt.id = rpo.team_id
                      WHERE r.org_id = ? AND (r.requester_person_id = ? OR r.target_person_id = ?)
                        AND r.status = \'pending\' ORDER BY r.requested_at DESC'
                );
                $requests->execute([$orgId, $person['id'], $person['id']]);
                foreach ($requests->fetchAll() as $request) {
                    if ((int) $request['target_person_id'] === (int) $person['id']) $incoming[] = $request;
                    if ((int) $request['requester_person_id'] === (int) $person['id']) $outgoing[] = $request;
                }
            }
            respond(['ready' => true, 'options' => $options, 'substitute_people' => $substitutePeople, 'incoming' => $incoming, 'outgoing' => $outgoing]);
        }

        if ($action === 'signup') {
            if (!volunteerSignupReady($db)) respond(['ready' => false, 'open_services' => [], 'requests' => []]);
            $person = personForUser($db, $orgId, $user['id']);
            $openServices = $db->prepare(
                'SELECT s.id, s.title, s.service_date, s.service_time
                   FROM service_signup_settings ss JOIN services s ON s.id = ss.service_id
                  WHERE s.org_id = ? AND ss.signup_open = 1
                    AND (s.service_date IS NULL OR s.service_date >= CURDATE())
                  ORDER BY s.service_date IS NULL, s.service_date, s.service_time, s.id'
            );
            $openServices->execute([$orgId]);
            $services = $openServices->fetchAll();
            $eligible = $person ? eligibleServicePeople($db, $orgId, $services) : [];
            $positions = array_column(schedulingPositions($db, $orgId), null, 'id');
            $qualified = [];
            if ($person) {
                $qualifiedRows = $db->prepare('SELECT position_id FROM person_positions WHERE person_id = ?');
                $qualifiedRows->execute([$person['id']]);
                $qualified = array_map('intval', $qualifiedRows->fetchAll(PDO::FETCH_COLUMN));
            }
            $requests = [];
            if ($person) {
                $requestRows = $db->prepare(
                    'SELECT r.id, r.service_id, r.position_id, r.status
                       FROM service_signup_requests r JOIN services s ON s.id = r.service_id
                      WHERE s.org_id = ? AND r.person_id = ? ORDER BY r.requested_at DESC'
                );
                $requestRows->execute([$orgId, $person['id']]);
                $requests = $requestRows->fetchAll();
            }
            foreach ($services as &$service) {
                $service['positions'] = [];
                if (!$person) continue;
                foreach ($positions as $position) {
                    $positionId = (int) $position['id'];
                    if (!in_array($positionId, $qualified, true)) continue;
                    if (!in_array((int) $person['id'], $eligible[(int) $service['id']][$positionId] ?? [], true)) continue;
                    $count = $db->prepare("SELECT COUNT(*) FROM service_assignments WHERE service_id = ? AND position_id = ? AND status <> 'declined'");
                    $count->execute([$service['id'], $positionId]);
                    $active = (int) $count->fetchColumn();
                    if ($active >= (int) $position['slots']) continue;
                    $request = null;
                    foreach ($requests as $row) {
                        if ((int) $row['service_id'] === (int) $service['id'] && (int) $row['position_id'] === $positionId) {
                            $request = $row;
                            break;
                        }
                    }
                    $service['positions'][] = ['id' => $positionId, 'name' => $position['name'], 'slots' => (int) $position['slots'], 'active' => $active, 'request' => $request];
                }
            }
            unset($service);
            respond(['ready' => true, 'open_services' => $services, 'requests' => $requests]);
        }

        if ($action === 'signup_review_list') {
            requireOrg($db, $user, $orgId, 'scheduler');
            if (!volunteerSignupReady($db)) respond(['ready' => false, 'requests' => []]);
            $rows = $db->prepare(
                'SELECT r.id, r.service_id, r.person_id, r.position_id, r.status, r.requested_at,
                        s.title, s.service_date, s.service_time, pe.name AS person, po.name AS position, po.team_id
                   FROM service_signup_requests r
                   JOIN services s ON s.id = r.service_id
                   JOIN people pe ON pe.id = r.person_id
                   JOIN positions po ON po.id = r.position_id
                  WHERE s.org_id = ? AND r.status = \'pending\' ORDER BY r.requested_at, r.id'
            );
            $rows->execute([$orgId]);
            $level = requireOrg($db, $user, $orgId);
            $teamIds = plannerTeamIds($db, $user, $orgId, $level);
            $requests = array_values(array_filter($rows->fetchAll(), static fn ($row) => in_array((int) $row['team_id'], $teamIds, true)));
            respond(['ready' => true, 'requests' => $requests]);
        }

        if ($action === 'templates') {
            requireOrg($db, $user, $orgId, 'admin');
            if (!serviceTemplatesReady($db)) respond(['ready' => false, 'templates' => []]);
            $templates = $db->prepare(
                'SELECT t.id, t.name, t.notes, t.updated_at,
                        COUNT(ti.id) AS item_count
                   FROM service_templates t LEFT JOIN service_template_items ti ON ti.template_id = t.id
                  WHERE t.org_id = ? GROUP BY t.id ORDER BY t.name, t.id'
            );
            $templates->execute([$orgId]);
            respond(['ready' => true, 'templates' => $templates->fetchAll()]);
        }

        if ($action === 'attendance') {
            requireOrg($db, $user, $orgId, 'admin');
            if (!serviceAttendanceReady($db)) respond(['ready' => false]);
            $serviceId = intParam($_GET, 'service');
            $service = orgRow($db, 'services', $serviceId, $orgId);
            $row = $db->prepare('SELECT attendee_count, revision FROM service_attendance WHERE service_id = ?');
            $row->execute([$serviceId]);
            $attendance = $row->fetch();
            $from = validDate($_GET['from'] ?? '');
            $to = validDate($_GET['to'] ?? '');
            $historySql = 'SELECT h.id, h.old_count, h.new_count, h.changed_at, u.display_name, u.username
                   FROM service_attendance_history h LEFT JOIN users u ON u.id = h.changed_by
                  WHERE h.service_id = ?';
            $historyArgs = [$serviceId];
            if ($from) {
                $historySql .= ' AND h.changed_at >= ?';
                $historyArgs[] = $from . ' 00:00:00';
            }
            if ($to) {
                $historySql .= ' AND h.changed_at < ?';
                $historyArgs[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
            }
            $historySql .= ' ORDER BY h.changed_at DESC, h.id DESC LIMIT 100';
            $history = $db->prepare($historySql);
            $history->execute($historyArgs);
            respond([
                'ready' => true,
                'attendance' => $attendance ? ['count' => (int) $attendance['attendee_count'], 'revision' => (int) $attendance['revision']] : null,
                'history' => $history->fetchAll()
            ]);
        }

        if ($action === 'availability') {
            requireOrg($db, $user, $orgId, 'admin');
            $blocks = $db->prepare(
                'SELECT b.id, b.person_id, b.start_date, b.end_date, b.reason
                   FROM blockouts b JOIN people pe ON pe.id = b.person_id
                  WHERE pe.org_id = ? AND b.end_date >= CURDATE()
                  ORDER BY b.start_date, b.end_date, b.id'
            );
            $blocks->execute([$orgId]);
            respond(['blockouts' => $blocks->fetchAll()]);
        }

        if ($action === 'overview') {
            $songPlannersReady = songPlannersReady($db);
            $leaderFields = teamLeadersReady($db) ? ', leader_position_id, allow_leader_double_booking' : ', NULL AS leader_position_id, 0 AS allow_leader_double_booking';
            $leaderFields .= optionalTeamLeadersReady($db) ? ', leader_enabled' : ', 1 AS leader_enabled';
            $leaderFields .= teamAutoScheduleReady($db) ? ', auto_schedule_enabled' : ', 1 AS auto_schedule_enabled';
            $leaderFields .= teamSongAccessReady($db) ? ', song_access' : ', 0 AS song_access';
            $leaderFields .= worshipModeReady($db) ? ', worship_mode_access' : ', 0 AS worship_mode_access';
            $teams = $db->prepare("SELECT id, name $leaderFields FROM teams WHERE org_id = ? ORDER BY position_order, name");
            $teams->execute([$orgId]);
            $teams = $teams->fetchAll();
            $leaderRestriction = positionLeaderRestrictionsReady($db) ? 'p.disallow_team_lead' : '0 AS disallow_team_lead';
            $leaderRestriction .= positionLeaderBookingReady($db) ? ', p.allow_team_lead' : ', 0 AS allow_team_lead';
            $leaderRestriction .= serviceOrderPositionsReady($db) ? ', p.order_sermon, p.order_announcement' : ', 0 AS order_sermon, 0 AS order_announcement';
            $positions = $db->prepare("SELECT p.id, p.team_id, p.name, p.slots, p.priority, $leaderRestriction FROM positions p JOIN teams t ON t.id = p.team_id WHERE t.org_id = ? ORDER BY p.name");
            $positions->execute([$orgId]);
            $people = $db->prepare('SELECT id, user_id, name, phone, email, notify_pref, active FROM people WHERE org_id = ? ORDER BY name');
            $people->execute([$orgId]);
            $people = $people->fetchAll();
            $skillField = positionSkillLevelsReady($db) ? 'pp.skill_level' : '2 AS skill_level';
            $links = $db->prepare("SELECT pp.person_id, pp.position_id, $skillField FROM person_positions pp JOIN people pe ON pe.id = pp.person_id WHERE pe.org_id = ?");
            $links->execute([$orgId]);
            $byPerson = [];
            $skillsByPerson = [];
            foreach ($links->fetchAll() as $l) {
                $byPerson[(int) $l['person_id']][] = (int) $l['position_id'];
                $skillsByPerson[(int) $l['person_id']][(int) $l['position_id']] = (int) $l['skill_level'];
            }
            foreach ($people as &$person) {
                $person['position_ids'] = $byPerson[(int) $person['id']] ?? [];
                $person['position_levels'] = (object) ($skillsByPerson[(int) $person['id']] ?? []);
                if (!orgLevelAtLeast($level, 'scheduler')) {
                    $person['phone'] = $person['email'] = '';
                }
            }
            unset($person);
            $members = [];
            if (orgLevelAtLeast($level, 'admin')) {
                $m = $db->prepare('SELECT u.id, u.username, u.display_name, m.level FROM org_members m JOIN users u ON u.id = m.user_id WHERE m.org_id = ? ORDER BY u.username');
                $m->execute([$orgId]);
                $members = $m->fetchAll();
                $byUser = [];
                if (plannerTeamsReady($db)) {
                    $scopes = $db->prepare('SELECT user_id, team_id FROM planner_teams WHERE org_id = ?');
                    $scopes->execute([$orgId]);
                    foreach ($scopes->fetchAll() as $scope) $byUser[(int) $scope['user_id']][] = (int) $scope['team_id'];
                }
                foreach ($members as &$member) $member['team_ids'] = $byUser[(int) $member['id']] ?? [];
                unset($member);
            }
            respond(['level' => $level, 'song_planners_ready' => $songPlannersReady, 'viewers_ready' => organizationViewersReady($db), 'can_view_songs' => canAccessPlans($db, $user, $orgId), 'team_song_access_ready' => teamSongAccessReady($db), 'worship_mode_ready' => worshipModeReady($db), 'team_auto_schedule_ready' => teamAutoScheduleReady($db), 'planner_teams_ready' => plannerTeamsReady($db), 'planner_team_ids' => plannerTeamIds($db, $user, $orgId, $level), 'five_level_priority_ready' => fiveLevelPriorityReady($db), 'team_leaders_ready' => teamLeadersReady($db), 'optional_team_leaders_ready' => optionalTeamLeadersReady($db), 'position_leader_restrictions_ready' => positionLeaderRestrictionsReady($db), 'position_leader_booking_ready' => positionLeaderBookingReady($db), 'service_order_positions_ready' => serviceOrderPositionsReady($db), 'position_skill_levels_ready' => positionSkillLevelsReady($db), 'position_pair_groups_ready' => positionPairGroupsReady($db), 'position_pair_groups' => positionPairGroups($db, $orgId), 'teams' => $teams, 'positions' => $positions->fetchAll(), 'people' => $people, 'members' => $members]);
        }

        if ($action === 'schedule') {
            $wholeMonth = ($_GET['scope'] ?? '') === 'month';
            $plannerMonth = ($_GET['scope'] ?? '') === 'planner';
            if ($plannerMonth) {
                requireOrg($db, $user, $orgId, 'scheduler');
                requirePlannerLease($db, $orgId, (int) $user['id'], true);
            }
            $monthInfo = [];
            $from = $wholeMonth
                ? (string) $db->query("SELECT DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn()
                : (validDate($_GET['from'] ?? '') ?? (string) $db->query('SELECT CURDATE()')->fetchColumn());
            $filter = '(s.service_date IS NULL OR s.service_date >= ?)';
            $args = [$orgId, $from];
            if ($plannerMonth) {
                $currentMonth = (string) $db->query("SELECT DATE_FORMAT(CURDATE(), '%Y-%m')")->fetchColumn();
                $month = $_GET['month'] ?? $currentMonth;
                if (!is_string($month) || !preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/', $month) || $month > '9999-11') {
                    fail('invalid', 'Choose the current month or a future month.');
                }
                $month = max($month, $currentMonth);
                $start = new DateTimeImmutable($month . '-01');
                $end = $start->modify('+1 month')->format('Y-m-d');
                $filter = 's.service_date >= ? AND s.service_date < ?';
                $args = [$orgId, $start->format('Y-m-d'), $end];
                $monthInfo = ['month' => $month, 'current_month' => $currentMonth, 'next_month' => substr($end, 0, 7),
                    'previous_month' => $month === $currentMonth ? null : $start->modify('-1 month')->format('Y-m')];
            }
            $limit = $wholeMonth || $plannerMonth ? '' : ' LIMIT 60';
            $services = $db->prepare("SELECT s.id, s.title, s.service_date, s.service_time FROM services s WHERE s.org_id = ? AND $filter ORDER BY s.service_date IS NULL, s.service_date, s.service_time, s.id" . $limit);
            $services->execute($args);
            $services = $services->fetchAll();
            $attendanceByService = [];
            if (serviceAttendanceReady($db)) {
                $attendanceRows = $db->prepare(
                    'SELECT sa.service_id, sa.attendee_count, sa.revision
                       FROM service_attendance sa JOIN services s ON s.id = sa.service_id
                      WHERE s.org_id = ?'
                );
                $attendanceRows->execute([$orgId]);
                foreach ($attendanceRows->fetchAll() as $attendance) {
                    $attendanceByService[(int) $attendance['service_id']] = [
                        'count' => (int) $attendance['attendee_count'],
                        'revision' => (int) $attendance['revision']
                    ];
                }
            }
            $leaderOrder = teamLeadersReady($db) ? '(po.id = COALESCE(t.leader_position_id, 0)) DESC, ' : '';
            $assignmentVisibility = '';
            $assignmentArgs = $args;
            if (!orgLevelAtLeast($level, 'scheduler')) {
                $assignmentVisibility = " AND (a.status = 'accepted' OR pe.user_id = ?)";
                $assignmentArgs[] = $user['id'];
            }
            $orderFields = serviceOrderPositionsReady($db) ? 'po.order_sermon, po.order_announcement' : '0 AS order_sermon, 0 AS order_announcement';
            $assignments = $db->prepare(
                "SELECT a.id, a.service_id, a.person_id, a.position_id, a.status, a.decline_note, pe.name AS person, po.name AS position, t.name AS team, $orderFields
                   FROM service_assignments a JOIN services s ON s.id = a.service_id JOIN people pe ON pe.id = a.person_id
                   JOIN positions po ON po.id = a.position_id JOIN teams t ON t.id = po.team_id
                  WHERE s.org_id = ? AND $filter $assignmentVisibility ORDER BY t.position_order, t.name, t.id, $leaderOrder po.name, po.id"
            );
            $assignments->execute($assignmentArgs);
            $byService = [];
            foreach ($assignments->fetchAll() as $a) {
                $byService[(int) $a['service_id']][] = $a;
            }
            $exchangesByAssignment = [];
            if ($plannerMonth && swapRequestsReady($db)) {
                $pendingExchanges = $db->prepare(
                    "SELECT r.id, r.request_kind, r.requester_person_id, r.requester_service_id, r.requester_position_id,
                            r.target_person_id, r.target_service_id, r.target_position_id,
                            requester.name AS requester_name, target.name AS target_name,
                            rs.title AS requester_title, rs.service_date AS requester_date, rs.service_time AS requester_time,
                            ts.title AS target_title, ts.service_date AS target_date, ts.service_time AS target_time
                       FROM service_swap_requests r
                       JOIN people requester ON requester.id = r.requester_person_id
                       JOIN people target ON target.id = r.target_person_id
                       JOIN services rs ON rs.id = r.requester_service_id
                       JOIN services ts ON ts.id = r.target_service_id
                      WHERE r.org_id = ? AND r.status = 'pending'
                        AND ((rs.service_date >= ? AND rs.service_date < ?) OR (ts.service_date >= ? AND ts.service_date < ?))"
                );
                $pendingExchanges->execute([$orgId, $args[1], $args[2], $args[1], $args[2]]);
                foreach ($pendingExchanges->fetchAll() as $exchange) {
                    $requesterKey = implode(':', [$exchange['requester_service_id'], $exchange['requester_position_id'], $exchange['requester_person_id']]);
                    $exchangesByAssignment[$requesterKey][] = [
                        'id' => (int) $exchange['id'], 'kind' => $exchange['request_kind'], 'person' => $exchange['target_name'],
                        'service' => $exchange['target_title'], 'date' => $exchange['target_date'], 'time' => $exchange['target_time'],
                    ];
                    if ($exchange['request_kind'] === 'swap') {
                        $targetKey = implode(':', [$exchange['target_service_id'], $exchange['target_position_id'], $exchange['target_person_id']]);
                        $exchangesByAssignment[$targetKey][] = [
                            'id' => (int) $exchange['id'], 'kind' => 'swap', 'person' => $exchange['requester_name'],
                            'service' => $exchange['requester_title'], 'date' => $exchange['requester_date'], 'time' => $exchange['requester_time'],
                        ];
                    }
                }
            }
            $eligible = orgLevelAtLeast($level, 'scheduler') ? eligibleServicePeople($db, $orgId, $services) : [];
            $schedulingPositions = orgLevelAtLeast($level, 'scheduler') ? array_column(schedulingPositions($db, $orgId), null, 'id') : [];
            $schedulingAssignments = orgLevelAtLeast($level, 'scheduler') ? schedulingAssignments($db, $orgId, $services) : [];
            $unavailable = orgLevelAtLeast($level, 'scheduler') ? serviceUnavailability($db, $orgId) : [];
            $plannerConflicts = $plannerMonth ? plannerAssignmentConflicts($db, $orgId, $services) : [];
            $songsByService = [];
            $itemsByService = [];
            if (runningOrderReady($db)) {
                $itemRows = $db->prepare("SELECT si.service_id, si.item_type, si.title, si.notes, si.duration_seconds, si.responsible, g.title AS song_title
                    FROM service_items si JOIN services s ON s.id = si.service_id LEFT JOIN songs g ON g.id = si.song_id
                    WHERE s.org_id = ? AND $filter ORDER BY si.position, si.id");
                $itemRows->execute($args);
                foreach ($itemRows->fetchAll() as $item) {
                    $itemServiceId = (int) $item['service_id'];
                    $item['title'] = $item['title'] ?: ($item['song_title'] ?? '');
                    unset($item['service_id'], $item['song_title']);
                    $itemsByService[$itemServiceId][] = $item;
                }
            }
            $canViewSongs = canAccessPlans($db, $user, $orgId);
            if ($canViewSongs) {
                $songRows = $db->prepare("SELECT ss.service_id, ss.song_id, ss.song_key, g.song_number, g.source_song_id, g.title, g.artist, g.original_key
                    FROM service_songs ss JOIN services s ON s.id = ss.service_id JOIN songs g ON g.id = ss.song_id
                    WHERE s.org_id = ? AND $filter ORDER BY ss.position, ss.id");
                $songRows->execute($args);
                require_once __DIR__ . '/lib/languages.php';
                foreach ($songRows->fetchAll() as $song) {
                    $song['display_number'] = songDisplayNumber($song);
                    $versions = loadVersions($db, (int) $song['song_id']);
                    $song['titles'] = (object) array_map(static fn ($v) => $v['title'], $versions);
                    $songsByService[(int) $song['service_id']][] = $song;
                }
            }
            foreach ($services as &$service) {
                $service['assignments'] = $byService[(int) $service['id']] ?? [];
                $service['order_people'] = serviceOrderPeople($service['assignments']);
                $service['items'] = $itemsByService[(int) $service['id']] ?? [];
                $service['attendance'] = $attendanceByService[(int) $service['id']] ?? null;
                if (orgLevelAtLeast($level, 'scheduler')) {
                    foreach ($service['assignments'] as &$assignment) {
                        $assignment['leader_conflict'] = false;
                        if ($plannerMonth) {
                            $key = implode(':', [$assignment['service_id'], $assignment['position_id'], $assignment['person_id']]);
                            $assignment['pending_exchanges'] = $assignment['status'] === 'accepted' ? ($exchangesByAssignment[$key] ?? []) : [];
                            $assignment = array_merge($assignment, $plannerConflicts[$key]);
                            continue;
                        }
                        if ($assignment['status'] === 'declined') continue;
                        foreach ($schedulingAssignments as $other) {
                            if ((int) $other['person_id'] !== (int) $assignment['person_id'] || $other['status'] === 'declined' || (int) $other['id'] === (int) $assignment['id']) continue;
                            $position = $schedulingPositions[(int) $assignment['position_id']];
                            if (leaderPositionConflict($service, $position, $other)) {
                                $assignment['leader_conflict'] = true;
                                break;
                            }
                        }
                    }
                    unset($assignment);
                }
                if ($canViewSongs) $service['songs'] = $songsByService[(int) $service['id']] ?? [];
                if (orgLevelAtLeast($level, 'scheduler')) $service['eligible_people_by_position'] = (object) $eligible[(int) $service['id']];
                if (orgLevelAtLeast($level, 'scheduler')) $service['unavailable_person_ids'] = array_keys($unavailable[(int) $service['id']] ?? []);
            }
            unset($service);
            $clock = $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
            respond(['services' => $services, 'can_view_songs' => $canViewSongs, 'database_now' => $clock] + $monthInfo);
        }

        if ($action === 'my') {
            $person = personForUser($db, $orgId, $user['id']);
            if (!$person) {
                respond(['person' => null, 'assignments' => [], 'blockouts' => []]);
            }
            $leaderOrder = teamLeadersReady($db) ? '(po.id = COALESCE(t.leader_position_id, 0)) DESC, ' : '';
            $mine = $db->prepare(
                "SELECT a.id, a.status, a.position_id, s.id AS service_id, s.title, s.service_date, s.service_time, po.name AS position, t.name AS team
                   FROM service_assignments a JOIN services s ON s.id = a.service_id JOIN positions po ON po.id = a.position_id JOIN teams t ON t.id = po.team_id
                  WHERE a.person_id = ? AND (s.service_date IS NULL OR s.service_date >= CURDATE()) ORDER BY s.service_date, s.service_time, s.id, t.position_order, t.name, t.id, $leaderOrder po.name, po.id"
            );
            $mine->execute([$person['id']]);
            $blocks = $db->prepare('SELECT id, start_date, end_date, reason FROM blockouts WHERE person_id = ? AND end_date >= CURDATE() ORDER BY start_date');
            $blocks->execute([$person['id']]);
            respond(['person' => ['id' => (int) $person['id'], 'name' => $person['name']], 'assignments' => $mine->fetchAll(), 'blockouts' => $blocks->fetchAll()]);
        }
        fail('not_found', 'Unknown action.', 404);
    }

    if ($method !== 'POST') {
        fail('method', 'Method not allowed.', 405);
    }
    requireCsrf();
    $input = jsonBody();

    // Self-service creation always makes the caller the owner; admin creation can choose an owner.
    if ($action === 'org_create' || $action === 'org_create_self') {
        $self = $action === 'org_create_self';
        if (!$self) requireAdmin();
        if ($self && !publicRegistrationEnabled()) {
            fail('registration_closed', 'Public church registration is disabled. Contact a site administrator.', 403);
        }
        $name = $input['name'] ?? '';
        if (!is_string($name) || !mb_check_encoding($name, 'UTF-8') || trim($name) === '' || mb_strlen($name) > 150 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            fail('invalid', 'Enter an organization name of 1-150 characters.');
        }
        $name = trim($name);
        if ($self) rejectSpam($name);
        $ownerId = $self ? $user['id'] : (int) ($input['owner_id'] ?? $user['id']);
        $owner = $db->prepare('SELECT id, username, display_name FROM users WHERE id = ? AND active = 1');
        $owner->execute([$ownerId]);
        $owner = $owner->fetch();
        if (!$owner) {
            fail('invalid', 'Choose an active user as owner.');
        }
        $db->beginTransaction();
        if ($self) {
            $lock = $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $lock->execute([$user['id']]);
            $recent = $db->prepare('SELECT COUNT(*) FROM organizations WHERE created_by = ? AND created_at >= NOW() - INTERVAL 1 DAY');
            $recent->execute([$user['id']]);
            if ((int) $recent->fetchColumn() >= 3) {
                $db->rollBack();
                fail('rate_limited', 'You can create up to three organizations in 24 hours. Please try again later.', 429);
            }
        }
        $orgId = createOrganization($db, $name, $user['id'], $owner);
        $db->commit();
        respond(['id' => $orgId], 201);
    }

    if ($action === 'org_update' || $action === 'org_delete') {
        requireAdmin();
        $targetId = intParam($input, 'id');
        $exists = $db->prepare('SELECT id FROM organizations WHERE id = ?');
        $exists->execute([$targetId]);
        if (!$exists->fetchColumn()) {
            fail('not_found', 'Not found.', 404);
        }
        if ($action === 'org_update') {
            $name = cleanText($input['name'] ?? '', 150);
            if ($name === '') {
                fail('invalid', 'Enter a name.');
            }
            $db->prepare('UPDATE organizations SET name = ? WHERE id = ?')->execute([$name, $targetId]);
            respond(['ok' => true]);
        }
        // Services have no foreign key to the organization, so they are removed here (their songs and assignments cascade).
        $db->beginTransaction();
        $db->prepare('DELETE FROM services WHERE org_id = ?')->execute([$targetId]);
        $db->prepare('DELETE FROM organizations WHERE id = ?')->execute([$targetId]);
        $db->commit();
        respond(['ok' => true]);
    }

    if ($action === 'invite_accept') {
        $token = (string) ($input['token'] ?? '');
        $invite = activeOrgInvite($db, $token);
        if (!$invite) {
            fail('invite', 'This invitation is invalid or has expired.', 404);
        }
        $db->beginTransaction();
        lockOrgSchedule($db, (int) $invite['org_id']);
        // Recheck under lock: only one request can claim an unused invitation.
        $invite = activeOrgInvite($db, $token, true);
        if (!$invite) {
            $db->rollBack();
            fail('invite', 'This invitation is invalid or has expired.', 404);
        }
        $existingPerson = personForUser($db, (int) $invite['org_id'], $user['id']);
        if ($invite['person_id']) {
            $target = $db->prepare('SELECT id, user_id FROM people WHERE id = ? AND org_id = ? FOR UPDATE');
            $target->execute([$invite['person_id'], $invite['org_id']]);
            $person = $target->fetch();
            if (!$person) {
                $db->rollBack();
                fail('invite_person', 'The person on this invitation no longer exists. Ask an organization admin for a new invitation.', 409);
            }
            if ($person['user_id'] !== null && (int) $person['user_id'] !== $user['id']) {
                $db->rollBack();
                fail('invite_linked', 'This person is already linked to another account. Sign in with the correct account or contact an organization admin.', 409);
            }
            if ($existingPerson && (int) $existingPerson['id'] !== (int) $person['id']) {
                $db->rollBack();
                fail('invite_roster', 'Your account is already linked to a different person in this organization. Ask an organization admin to review the roster before accepting this invitation.', 409);
            }
            $db->prepare('UPDATE people SET user_id = ? WHERE id = ? AND org_id = ? AND user_id IS NULL')->execute([$user['id'], $invite['person_id'], $invite['org_id']]);
        } elseif (!$existingPerson && $invite['level'] !== 'viewer') {
            $db->prepare('INSERT INTO people (org_id, user_id, name) VALUES (?, ?, ?)')->execute([$invite['org_id'], $user['id'], $user['display_name'] ?: $user['username']]);
        }
        $membership = $db->prepare('SELECT level FROM org_members WHERE org_id = ? AND user_id = ?');
        $membership->execute([$invite['org_id'], $user['id']]);
        if (!$membership->fetchColumn()) {
            $db->prepare('INSERT INTO org_members (org_id, user_id, level) VALUES (?, ?, ?)')->execute([$invite['org_id'], $user['id'], $invite['level']]);
        }
        $db->prepare('UPDATE org_invites SET used_at = NOW() WHERE id = ?')->execute([$invite['id']]);
        $db->commit();
        respond(['org_id' => (int) $invite['org_id']]);
    }

    $orgId = intParam($input, 'org');
    $level = requireOrg($db, $user, $orgId);
    if ($level === 'viewer') fail('forbidden', 'Viewers have read-only access to this organization.', 403);
    // Only these actions support member self-service; target-person access is checked separately.
    $selfServiceActions = ['respond', 'signup_request', 'signup_withdraw', 'swap_request', 'swap_withdraw', 'swap_review', 'serving_limits_save', 'service_availability_save', 'blockout_add', 'blockout_save', 'blockout_delete'];
    if (!in_array($action, $selfServiceActions, true)) {
        requireOrg($db, $user, $orgId, 'scheduler');
    }

    switch ($action) {
        case 'planner_lease':
            if (!plannerLeaseReady($db)) fail('migration_required', 'Run migration 020_planner_leases before using the master planner.', 409);
            $token = $input['token'] ?? null;
            $release = $input['release'] ?? false;
            if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token) || !is_bool($release)) fail('invalid', 'Invalid planner session.');
            $hash = hash('sha256', $token);
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            if ($release) {
                $db->prepare('DELETE FROM planner_leases WHERE org_id = ? AND user_id = ? AND token_hash = ?')->execute([$orgId, $user['id'], $hash]);
            } else {
                $query = $db->prepare('SELECT user_id, token_hash FROM planner_leases WHERE org_id = ? AND expires_at > NOW()');
                $query->execute([$orgId]);
                $lease = $query->fetch();
                if ($lease && ((int) $lease['user_id'] !== (int) $user['id'] || !hash_equals($lease['token_hash'], $hash))) {
                    $db->rollBack();
                    fail('planner_locked', 'The master planner is already open in another session.', 409);
                }
                $db->prepare('INSERT INTO planner_leases (org_id, user_id, token_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 2 MINUTE)) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), token_hash = VALUES(token_hash), expires_at = VALUES(expires_at)')
                    ->execute([$orgId, $user['id'], $hash]);
            }
            $db->commit();
            respond(['ok' => true]);

        case 'serving_limits_save':
            $person = availabilityPerson($db, $user, $orgId, $input);
            if (!servingLimitsReady($db)) {
                fail('migration_required', 'Run database migration 002_serving_limits before setting monthly serving limits.', 409);
            }
            $cleanLimit = static function (mixed $value): ?int {
                if ($value === null || $value === '') return null;
                $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
                if ($number === false) fail('invalid', 'Choose a monthly serving limit from 0 to 100, or leave it blank.');
                return $number;
            };
            $total = $cleanLimit($input['total'] ?? null);
            if (!is_array($input['teams'] ?? null)) fail('invalid', 'Choose valid team serving limits.');
            $teams = [];
            foreach ($input['teams'] as $teamId => $value) {
                orgRow($db, 'teams', (int) $teamId, $orgId);
                $teams[(int) $teamId] = $cleanLimit($value);
            }
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            $db->prepare('DELETE FROM person_serving_limits WHERE person_id = ?')->execute([$person['id']]);
            if ($total !== null) $db->prepare('INSERT INTO person_serving_limits (person_id, monthly_limit) VALUES (?, ?)')->execute([$person['id'], $total]);
            $db->prepare('DELETE FROM person_team_serving_limits WHERE person_id = ?')->execute([$person['id']]);
            $insert = $db->prepare('INSERT INTO person_team_serving_limits (person_id, team_id, monthly_limit) VALUES (?, ?, ?)');
            foreach ($teams as $teamId => $limit) {
                if ($limit !== null) $insert->execute([$person['id'], $teamId, $limit]);
            }
            $db->commit();
            respond(['ok' => true]);

        case 'team_save':
            requireOrg($db, $user, $orgId, 'admin');
            $name = cleanText($input['name'] ?? '', 100);
            if ($name === '') {
                fail('invalid', 'Enter a name.');
            }
            if (!empty($input['id'])) {
                orgRow($db, 'teams', (int) $input['id'], $orgId);
                $db->prepare('UPDATE teams SET name = ? WHERE id = ?')->execute([$name, (int) $input['id']]);
                respond(['id' => (int) $input['id']]);
            }
            if (!teamLeadersReady($db)) fail('migration_required', 'Run migration 003_team_leaders before creating teams.', 409);
            $db->beginTransaction();
            $db->prepare('INSERT INTO teams (org_id, name) VALUES (?, ?)')->execute([$orgId, $name]);
            $teamId = (int) $db->lastInsertId();
            $db->prepare('INSERT INTO positions (team_id, name) VALUES (?, ?)')->execute([$teamId, 'Team leader']);
            $db->prepare('UPDATE teams SET leader_position_id = ? WHERE id = ?')->execute([(int) $db->lastInsertId(), $teamId]);
            $db->commit();
            respond(['id' => $teamId], 201);

        case 'team_leader_name':
            requireOrg($db, $user, $orgId, 'admin');
            if (!teamLeadersReady($db)) fail('migration_required', 'Run migration 003_team_leaders first.', 409);
            $name = $input['name'] ?? null;
            if (!is_string($name) || !mb_check_encoding($name, 'UTF-8') || trim($name) === '' || mb_strlen(trim($name)) > 100 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
                fail('invalid', 'Enter a leader position name of 1-100 characters.');
            }
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            $team = orgRow($db, 'teams', intParam($input, 'id'), $orgId);
            if (empty($team['leader_position_id'])) fail('invalid', 'This team has no designated leader position.');
            $update = $db->prepare('UPDATE positions SET name = ? WHERE id = ? AND team_id = ?');
            $update->execute([trim($name), (int) $team['leader_position_id'], (int) $team['id']]);
            $db->commit();
            respond(['ok' => true]);

        case 'team_auto_schedule':
            requireOrg($db, $user, $orgId, 'admin');
            if (!teamAutoScheduleReady($db)) fail('migration_required', 'Run migration 019_team_auto_schedule first.', 409);
            if (!is_bool($input['enabled'] ?? null)) fail('invalid', 'Choose whether auto-scheduling is enabled for this team.');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            $team = orgRow($db, 'teams', intParam($input, 'id'), $orgId);
            $db->prepare('UPDATE teams SET auto_schedule_enabled = ? WHERE id = ?')->execute([(int) $input['enabled'], (int) $team['id']]);
            $db->commit();
            respond(['ok' => true]);

        case 'team_leader_enabled':
            requireOrg($db, $user, $orgId, 'admin');
            if (!optionalTeamLeadersReady($db)) fail('migration_required', 'Run migration 018_optional_team_leaders first.', 409);
            if (!is_bool($input['enabled'] ?? null)) fail('invalid', 'Choose whether the team leader position is enabled.');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            $team = orgRow($db, 'teams', intParam($input, 'id'), $orgId);
            if (empty($team['leader_position_id'])) fail('invalid', 'This team has no designated leader position.');
            if (!$input['enabled']) {
                foreach (positionPairGroups($db, $orgId) as $group) {
                    if ((int) $group['team_id'] === (int) $team['id'] && in_array((int) $team['leader_position_id'], array_merge(...$group['pairs']), true)) {
                        fail('invalid', 'Remove the leader position from the alternative pair group before disabling it.', 409);
                    }
                }
            }
            $db->prepare('UPDATE teams SET leader_enabled = ? WHERE id = ?')->execute([(int) $input['enabled'], (int) $team['id']]);
            $db->commit();
            respond(['ok' => true]);

        case 'team_leader_double_booking':
            requireOrg($db, $user, $orgId, 'admin');
            if (positionLeaderBookingReady($db)) fail('invalid', 'Set leader permission on each position in Teams instead.', 409);
            if (!teamLeadersReady($db)) fail('migration_required', 'Run migration 003_team_leaders before changing leader scheduling.', 409);
            orgRow($db, 'teams', intParam($input, 'id'), $orgId);
            if (!is_bool($input['enabled'] ?? null)) fail('invalid', 'Choose whether leader double booking is enabled.');
            $db->prepare('UPDATE teams SET allow_leader_double_booking = ? WHERE id = ?')->execute([(int) $input['enabled'], intParam($input, 'id')]);
            respond(['ok' => true]);

        case 'team_song_access':
            requireOrg($db, $user, $orgId, 'admin');
            if (!teamSongAccessReady($db)) fail('migration_required', 'Run migration 007_team_song_access first.', 409);
            orgRow($db, 'teams', intParam($input, 'id'), $orgId);
            if (!is_bool($input['enabled'] ?? null)) fail('invalid', 'Choose whether song access is enabled.');
            $db->prepare('UPDATE teams SET song_access = ? WHERE id = ?')->execute([(int) $input['enabled'], intParam($input, 'id')]);
            respond(['ok' => true]);

        case 'team_worship_mode_access':
            requireOrg($db, $user, $orgId, 'admin');
            if (!worshipModeReady($db)) fail('migration_required', 'Run migration 029_worship_mode_access first.', 409);
            $team = orgRow($db, 'teams', intParam($input, 'id'), $orgId);
            if (!is_bool($input['enabled'] ?? null)) fail('invalid', 'Choose whether Stage Mode is enabled.');
            $db->prepare('UPDATE teams SET worship_mode_access = ? WHERE id = ?')->execute([(int) $input['enabled'], (int) $team['id']]);
            respond(['ok' => true]);

        case 'team_delete':
            requireOrg($db, $user, $orgId, 'admin');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            orgRow($db, 'teams', intParam($input, 'id'), $orgId);
            $db->prepare('DELETE FROM teams WHERE id = ?')->execute([intParam($input, 'id')]);
            $db->commit();
            respond(['ok' => true]);

        case 'position_save':
            requireOrg($db, $user, $orgId, 'admin');
            orgRow($db, 'teams', intParam($input, 'team_id'), $orgId);
            $name = cleanText($input['name'] ?? '', 100);
            if ($name === '') {
                fail('invalid', 'Enter a name.');
            }
            $db->prepare('INSERT INTO positions (team_id, name) VALUES (?, ?)')->execute([intParam($input, 'team_id'), $name]);
            respond(['id' => (int) $db->lastInsertId()], 201);

        case 'position_priority':
            requireOrg($db, $user, $orgId, 'admin');
            positionInOrg($db, intParam($input, 'id'), $orgId);
            $priority = $input['priority'] ?? null;
            $allowed = fiveLevelPriorityReady($db) ? [0, 1, 2, 3, 4] : [0, 1, 2];
            if (!is_int($priority) || !in_array($priority, $allowed, true)) {
                fail('invalid', 'Choose a valid position priority.');
            }
            $db->prepare('UPDATE positions SET priority = ? WHERE id = ?')->execute([$priority, intParam($input, 'id')]);
            respond(['ok' => true]);

        case 'position_service_order':
            requireOrg($db, $user, $orgId, 'admin');
            if (!serviceOrderPositionsReady($db)) fail('migration_required', 'Run migration 030_service_order_positions first.', 409);
            $position = positionInOrg($db, intParam($input, 'id'), $orgId);
            $type = $input['item_type'] ?? null;
            if (!in_array($type, ['sermon', 'announcement'], true) || !is_bool($input['enabled'] ?? null)) {
                fail('invalid', 'Choose a service item type and whether to show this position.');
            }
            $column = $type === 'sermon' ? 'order_sermon' : 'order_announcement';
            $db->prepare("UPDATE positions SET $column = ? WHERE id = ?")->execute([(int) $input['enabled'], (int) $position['id']]);
            respond(['ok' => true]);

        case 'position_pair_group':
            requireOrg($db, $user, $orgId, 'admin');
            if (!positionPairGroupsReady($db)) fail('migration_required', 'Run migration 017_position_pair_groups first.', 409);
            $teamId = intParam($input, 'team_id');
            $ids = $input['positions'] ?? null;
            if (!is_array($ids) || !array_is_list($ids) || (count($ids) !== 0 && count($ids) !== 4)) fail('invalid', 'Choose four positions or remove the pairing group.');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            orgRow($db, 'teams', $teamId, $orgId);
            if ($ids) {
                if (count(array_unique($ids, SORT_REGULAR)) !== 4) fail('invalid', 'Choose four different positions.');
                foreach ($ids as $id) {
                    if (!is_int($id) || $id <= 0) fail('invalid', 'Choose valid positions.');
                    $position = positionInOrg($db, $id, $orgId);
                    if ((int) $position['team_id'] !== $teamId || (int) $position['slots'] !== 1) fail('invalid', 'Each position must belong to this team and require exactly one person.');
                    $team = orgRow($db, 'teams', $teamId, $orgId);
                    if ((int) ($team['leader_position_id'] ?? 0) === $id && optionalTeamLeadersReady($db) && !(int) $team['leader_enabled']) fail('invalid', 'Enable the team leader before adding it to a pair.');
                }
            }
            $db->prepare('DELETE FROM position_pair_groups WHERE team_id = ?')->execute([$teamId]);
            if ($ids) $db->prepare('INSERT INTO position_pair_groups (team_id, first_a, first_b, second_a, second_b) VALUES (?, ?, ?, ?, ?)')->execute([$teamId, ...$ids]);
            $db->commit();
            respond(['ok' => true]);

        case 'position_slots':
            requireOrg($db, $user, $orgId, 'admin');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            $position = positionInOrg($db, intParam($input, 'id'), $orgId);
            $slots = max(0, min(20, intParam($input, 'slots')));
            foreach (positionPairGroups($db, $orgId) as $group) {
                if ($slots !== 1 && in_array((int) $position['id'], array_merge(...$group['pairs']), true)) fail('invalid', 'Paired positions must require exactly one person. Remove the pairing group first.');
            }
            $db->prepare('UPDATE positions SET slots = ? WHERE id = ?')->execute([$slots, intParam($input, 'id')]);
            $db->commit();
            respond(['ok' => true]);

        case 'position_leader_booking':
        case 'position_leader_restriction':
            requireOrg($db, $user, $orgId, 'admin');
            if ($action === 'position_leader_booking' && !positionLeaderBookingReady($db)) fail('migration_required', 'Run migration 012_position_leader_booking first.', 409);
            if (!positionLeaderRestrictionsReady($db)) fail('migration_required', 'Run migration 010_position_leader_restrictions first.', 409);
            if (!is_bool($input['enabled'] ?? null)) fail('invalid', 'Choose whether this position can also lead.');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            $position = positionInOrg($db, intParam($input, 'id'), $orgId);
            $team = orgRow($db, 'teams', (int) $position['team_id'], $orgId);
            if ((int) $position['id'] === (int) ($team['leader_position_id'] ?? 0)) {
                $db->rollBack();
                fail('invalid', 'The team leader position cannot be restricted.');
            }
            $allowed = $action === 'position_leader_booking' ? $input['enabled'] : !$input['enabled'];
            if (positionLeaderBookingReady($db)) {
                $db->prepare('UPDATE positions SET allow_team_lead = ?, disallow_team_lead = ? WHERE id = ?')->execute([(int) $allowed, (int) !$allowed, (int) $position['id']]);
            } else {
                $db->prepare('UPDATE positions SET disallow_team_lead = ? WHERE id = ?')->execute([(int) !$allowed, (int) $position['id']]);
            }
            $db->commit();
            respond(['ok' => true]);

        case 'schedule_draft':
            requireOrg($db, $user, $orgId, 'scheduler');
            $month = $input['month'] ?? null;
            $currentMonth = (string) $db->query("SELECT DATE_FORMAT(CURDATE(), '%Y-%m')")->fetchColumn();
            if (!is_string($month) || !preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/', $month) || $month < $currentMonth || $month > '9999-11') {
                fail('invalid', 'Choose the current or a future planner month.');
            }
            $adds = $input['additions'] ?? null;
            $removes = $input['removals'] ?? null;
            if (!is_array($adds) || !array_is_list($adds) || !is_array($removes) || !array_is_list($removes) || !is_bool($input['commit'] ?? null)) {
                fail('invalid', 'Invalid planner draft.');
            }
            $start = new DateTimeImmutable($month . '-01');
            $statement = $db->prepare('SELECT id, title, service_date, service_time FROM services WHERE org_id = ? AND service_date >= ? AND service_date < ? AND service_date >= CURDATE() ORDER BY service_date, service_time, id');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            requirePlannerLease($db, $orgId, (int) $user['id'], true);
            $statement->execute([$orgId, $start->format('Y-m-d'), $start->modify('+1 month')->format('Y-m-d')]);
            $services = $statement->fetchAll();
            $servicesById = array_column($services, null, 'id');
            $positions = array_column(schedulingPositions($db, $orgId), null, 'id');
            $find = $db->prepare('SELECT a.id, a.service_id, a.person_id, a.position_id, a.status FROM service_assignments a JOIN services s ON s.id = a.service_id WHERE a.id = ? AND s.org_id = ?');
            $seen = [];
            foreach ($removes as $remove) {
                if (!is_array($remove) || !is_int($remove['id'] ?? null) || !is_string($remove['status'] ?? null) || isset($seen[$remove['id']])) fail('invalid', 'Invalid draft removal.');
                $seen[$remove['id']] = true;
                $find->execute([$remove['id'], $orgId]);
                $row = $find->fetch();
                if (!$row || !isset($servicesById[(int) $row['service_id']]) || $row['status'] !== $remove['status']) fail('draft_stale', 'An assignment changed. Reload the planner and review your draft.', 409);
                requirePlannerTeam($db, $user, $orgId, (int) $positions[(int) $row['position_id']]['team_id']);
                $db->prepare('DELETE FROM service_assignments WHERE id = ?')->execute([$row['id']]);
            }
            $groups = positionPairGroups($db, $orgId);
            $skill = $db->prepare('SELECT COUNT(*) FROM person_positions WHERE person_id = ? AND position_id = ?');
            $existingQuery = $db->prepare("SELECT position_id, person_id FROM service_assignments WHERE service_id = ? AND status <> 'declined'");
            $insert = $db->prepare('INSERT INTO service_assignments (service_id, person_id, position_id) VALUES (?, ?, ?)');
            $created = [];
            foreach ($adds as $add) {
                if (!is_array($add) || !is_int($add['service_id'] ?? null) || !is_int($add['position_id'] ?? null) || !is_int($add['person_id'] ?? null)) fail('invalid', 'Invalid draft assignment.');
                $sid = $add['service_id']; $pid = $add['position_id']; $personId = $add['person_id'];
                if (!isset($servicesById[$sid], $positions[$pid])) fail('draft_stale', 'A service or position changed. Reload the planner and review your draft.', 409);
                $position = $positions[$pid];
                requirePlannerTeam($db, $user, $orgId, (int) $position['team_id']);
                if (disabledLeaderPosition($position)) fail('leader_disabled', 'The team leader position is disabled.', 409);
                $skill->execute([$personId, $pid]);
                if (!(int) $skill->fetchColumn()) fail('draft_stale', 'A person is no longer qualified for this position.', 409);
                $existingQuery->execute([$sid]);
                $existing = $existingQuery->fetchAll();
                if (count(array_filter($existing, static fn ($row) => (int) $row['position_id'] === $pid)) >= (int) $position['slots']
                    || pairPositionConflict($groups, $pid, array_map('intval', array_column($existing, 'position_id')))
                    || pairPersonConflict($groups, $pid, $personId, $existing)) fail('draft_stale', 'A position is full or conflicts with its paired position.', 409);
                $eligible = eligibleServicePeople($db, $orgId, [$servicesById[$sid]], $pid);
                if (!in_array($personId, $eligible[$sid][$pid], true)) fail('draft_stale', 'A person is unavailable, has a scheduling conflict, or has reached a serving limit.', 409);
                $insert->execute([$sid, $personId, $pid]);
                $created[] = ['id' => (int) $db->lastInsertId(), 'service' => $servicesById[$sid], 'position' => $position, 'person_id' => $personId];
            }
            $eligible = eligibleServicePeople($db, $orgId, $services);
            $conflicts = plannerAssignmentConflicts($db, $orgId, $services);
            if ($input['commit']) {
                foreach ($created as $createdAssignment) {
                    $service = $createdAssignment['service']; $position = $createdAssignment['position'];
                    queueNotification($db, $orgId, $createdAssignment['person_id'], 'scheduled', [
                        'assignment_id' => $createdAssignment['id'], 'service' => $service['title'], 'position' => $position['name'],
                        'date' => $service['service_date'], 'time' => $service['service_time'] ? substr((string) $service['service_time'], 0, 5) : '',
                        'url' => baseUrl() . '/team?org=' . $orgId,
                    ]);
                }
                $db->commit();
            } else {
                $db->rollBack();
            }
            respond(['ok' => true, 'eligible' => $eligible, 'conflicts' => (object) $conflicts, 'committed' => $input['commit']]);

        case 'autoschedule':
            requireOrg($db, $user, $orgId, 'scheduler');
            requirePlannerLease($db, $orgId, (int) $user['id'], true);
            $month = $input['month'] ?? null;
            $currentMonth = (string) $db->query("SELECT DATE_FORMAT(CURDATE(), '%Y-%m')")->fetchColumn();
            if (!is_string($month) || !preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/', $month) || $month < $currentMonth || $month > '9999-11') {
                fail('invalid', 'Choose the current or a future planner month.');
            }
            if (!empty($input['commit'])) fail('invalid', 'Load the preview into the planner and confirm the draft instead.', 409);
            $serviceIds = array_values(array_filter(array_map('intval', (array) ($input['service_ids'] ?? []))));
            $teamIds = plannerTeamIds($db, $user, $orgId, $level);
            if (!$teamIds && $level === 'scheduler') {
                fail('forbidden', 'Ask an organization admin to assign your planner teams.', 403);
            }
            $result = autoSchedule($db, $orgId, $serviceIds, $teamIds, $month);
            respond($result + ['committed' => false]);

        case 'position_delete':
            requireOrg($db, $user, $orgId, 'admin');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            positionInOrg($db, intParam($input, 'id'), $orgId);
            $db->prepare('DELETE FROM positions WHERE id = ?')->execute([intParam($input, 'id')]);
            $db->commit();
            respond(['ok' => true]);

        case 'person_save':
            requireOrg($db, $user, $orgId, 'admin');
            if (array_key_exists('position_ids', $input)) {
                if (!is_array($input['position_ids']) || !array_is_list($input['position_ids'])) fail('invalid', 'Choose a list of positions.');
                foreach ($input['position_ids'] as $positionId) {
                    if (!is_int($positionId) || $positionId < 1) fail('invalid', 'Choose valid positions.');
                    positionInOrg($db, $positionId, $orgId);
                }
            }
            if (array_key_exists('position_levels', $input)) {
                if (!positionSkillLevelsReady($db)) fail('migration_required', 'Run migration 011_position_skill_levels first.', 409);
                if (!isset($input['position_ids']) || !is_array($input['position_levels'])) fail('invalid', 'Provide selected positions and their skill levels.');
                foreach ($input['position_levels'] as $positionId => $skillLevel) {
                    if (!in_array((int) $positionId, $input['position_ids'], true)
                        || (string) (int) $positionId !== (string) $positionId
                        || !is_int($skillLevel) || !in_array($skillLevel, [1, 2, 3], true)) {
                        fail('invalid', 'Choose Beginner, Intermediate or Advanced for a selected position.');
                    }
                }
            }
            $name = cleanText($input['name'] ?? '', 120);
            if ($name === '') {
                fail('invalid', 'Enter a name.');
            }
            $pref = in_array($input['notify_pref'] ?? '', ['auto', 'push', 'email', 'none'], true) ? $input['notify_pref'] : null;
            $fields = [$name, cleanText($input['phone'] ?? '', 40), cleanText($input['email'] ?? '', 190), !empty($input['active']) || !isset($input['active']) ? 1 : 0];
            $db->beginTransaction();
            if (!empty($input['id'])) {
                $personId = (int) $input['id'];
                orgRow($db, 'people', $personId, $orgId);
                $db->prepare('UPDATE people SET name = ?, phone = ?, email = ?, active = ?, notify_pref = COALESCE(?, notify_pref) WHERE id = ?')->execute([...$fields, $pref, $personId]);
            } else {
                $db->prepare('INSERT INTO people (org_id, name, phone, email, active, notify_pref) VALUES (?, ?, ?, ?, ?, ?)')->execute([$orgId, ...$fields, $pref ?? 'auto']);
                $personId = (int) $db->lastInsertId();
            }
            if (isset($input['position_ids']) && is_array($input['position_ids'])) {
                $existingLevels = [];
                if (positionSkillLevelsReady($db)) {
                    $existing = $db->prepare('SELECT position_id, skill_level FROM person_positions WHERE person_id = ?');
                    $existing->execute([$personId]);
                    $existingLevels = $existing->fetchAll(PDO::FETCH_KEY_PAIR);
                }
                $db->prepare('DELETE FROM person_positions WHERE person_id = ?')->execute([$personId]);
                $link = $db->prepare(positionSkillLevelsReady($db)
                    ? 'INSERT INTO person_positions (person_id, position_id, skill_level) VALUES (?, ?, ?)'
                    : 'INSERT INTO person_positions (person_id, position_id) VALUES (?, ?)');
                foreach (array_unique(array_map('intval', $input['position_ids'])) as $positionId) {
                    $values = [$personId, $positionId];
                    if (positionSkillLevelsReady($db)) $values[] = $input['position_levels'][$positionId] ?? $existingLevels[$positionId] ?? 2;
                    $link->execute($values);
                }
            }
            $db->commit();
            respond(['id' => $personId]);

        case 'person_delete':
            requireOrg($db, $user, $orgId, 'admin');
            orgRow($db, 'people', intParam($input, 'id'), $orgId);
            $db->prepare('DELETE FROM people WHERE id = ?')->execute([intParam($input, 'id')]);
            respond(['ok' => true]);

        case 'member_set':
            requireOrg($db, $user, $orgId, 'admin');
            $target = intParam($input, 'user_id');
            $newLevel = (string) ($input['level'] ?? '');
            if ($newLevel === 'viewer' && !organizationViewersReady($db)) fail('migration_required', 'Run migration 014_organization_viewers first.', 409);
            if ($newLevel === 'song_plan' && !songPlannersReady($db)) fail('migration_required', 'Run migration 015_song_planners first.', 409);
            $current = $db->prepare('SELECT level FROM org_members WHERE org_id = ? AND user_id = ?');
            $current->execute([$orgId, $target]);
            $currentLevel = $current->fetchColumn();
            if ($currentLevel === false) {
                fail('not_found', 'Not found.', 404);
            }
            // Only an owner may touch owners or grant ownership, and the last owner cannot be removed.
            if (($currentLevel === 'owner' || $newLevel === 'owner') && $level !== 'owner') {
                fail('forbidden', 'Only an owner can do that.', 403);
            }
            $owners = $db->prepare("SELECT COUNT(*) FROM org_members WHERE org_id = ? AND level = 'owner'");
            $owners->execute([$orgId]);
            if ($currentLevel === 'owner' && $newLevel !== 'owner' && (int) $owners->fetchColumn() <= 1) {
                fail('last_owner', 'An organization needs at least one owner.');
            }
            $teamIds = [];
            if ($newLevel === 'scheduler') {
                if (!plannerTeamsReady($db)) fail('migration_required', 'Run migration 006_planner_teams before assigning planner teams.', 409);
                if (!is_array($input['team_ids'] ?? null) || !$input['team_ids']) fail('invalid', 'Select at least one team for the planner.');
                foreach ($input['team_ids'] as $teamId) {
                    if (!is_int($teamId) || $teamId <= 0) fail('invalid', 'Select valid planner teams.');
                    orgRow($db, 'teams', $teamId, $orgId);
                    $teamIds[] = $teamId;
                }
                $teamIds = array_unique($teamIds);
            }
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            if ($newLevel === 'remove') {
                $db->prepare('DELETE FROM org_members WHERE org_id = ? AND user_id = ?')->execute([$orgId, $target]);
            } elseif (isset(ORG_LEVELS[$newLevel])) {
                $db->prepare('UPDATE org_members SET level = ? WHERE org_id = ? AND user_id = ?')->execute([$newLevel, $orgId, $target]);
            } else {
                $db->rollBack();
                fail('invalid', 'Unknown level.');
            }
            if (plannerTeamsReady($db)) {
                $db->prepare('DELETE FROM planner_teams WHERE org_id = ? AND user_id = ?')->execute([$orgId, $target]);
                $insert = $db->prepare('INSERT INTO planner_teams (org_id, user_id, team_id) VALUES (?, ?, ?)');
                foreach ($teamIds as $teamId) $insert->execute([$orgId, $target, $teamId]);
            }
            $db->commit();
            respond(['ok' => true]);

        case 'invite_create':
            requireOrg($db, $user, $orgId, 'admin');
            $inviteLevel = (string) ($input['level'] ?? 'member');
            if ($inviteLevel === 'viewer' && !organizationViewersReady($db)) fail('migration_required', 'Run migration 014_organization_viewers first.', 409);
            if ($inviteLevel === 'song_plan' && !songPlannersReady($db)) fail('migration_required', 'Run migration 015_song_planners first.', 409);
            if ($inviteLevel === 'scheduler') fail('invalid', 'Invite as a member first, then assign the planner role and teams after joining.');
            if (!isset(ORG_LEVELS[$inviteLevel]) || ($inviteLevel === 'owner' && $level !== 'owner')) {
                fail('invalid', 'Unknown level.');
            }
            $personId = !empty($input['person_id']) ? intParam($input, 'person_id') : null;
            if ($personId) {
                $person = orgRow($db, 'people', $personId, $orgId);
                if ($person['user_id'] !== null) fail('invite_linked', 'This person already has a linked account and does not need an invitation.', 409);
            }
            $token = bin2hex(random_bytes(24));
            $db->prepare('INSERT INTO org_invites (org_id, token_hash, level, person_id, created_by, expires_at) VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))')
                ->execute([$orgId, hash('sha256', $token), $inviteLevel, $personId, $user['id']]);
            respond(['url' => baseUrl() . '/signup?invite=' . $token], 201);

        case 'assign':
            requireOrg($db, $user, $orgId, 'scheduler');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            requirePlannerLease($db, $orgId, (int) $user['id'], false);
            $service = orgRow($db, 'services', intParam($input, 'service_id'), $orgId);
            $person = orgRow($db, 'people', intParam($input, 'person_id'), $orgId);
            $position = positionInOrg($db, intParam($input, 'position_id'), $orgId);
            $position = array_column(schedulingPositions($db, $orgId), null, 'id')[(int) $position['id']];
            requirePlannerTeam($db, $user, $orgId, (int) $position['team_id']);
            if (disabledLeaderPosition($position)) {
                $db->rollBack();
                fail('leader_disabled', 'The team leader position is disabled for this team.', 409);
            }
            $assigned = $db->prepare("SELECT position_id, person_id FROM service_assignments WHERE service_id = ? AND status <> 'declined'");
            $assigned->execute([$service['id']]);
            $existing = $assigned->fetchAll();
            $groups = positionPairGroups($db, $orgId);
            if (pairPositionConflict($groups, (int) $position['id'], array_map('intval', array_column($existing, 'position_id')))) {
                $db->rollBack();
                fail('pair_conflict', 'This position is filled or another position pair is scheduled. Remove conflicting assignments first.', 409);
            }
            if (pairPersonConflict($groups, (int) $position['id'], (int) $person['id'], $existing)) {
                $db->rollBack();
                fail('pair_conflict', 'Choose a different person for the paired position.', 409);
            }
            if (!(int) $person['active']) {
                $db->rollBack();
                fail('inactive', 'This person is not active on the roster.', 409);
            }
            if (!in_array((int) $person['id'], array_map('intval', array_column(schedulablePeople($db, $orgId), 'id')), true)) {
                $db->rollBack();
                fail('viewer', 'View-only accounts cannot be scheduled.', 409);
            }
            foreach (schedulingAssignments($db, $orgId, [$service]) as $assignment) {
                if ((int) $assignment['person_id'] !== (int) $person['id']) continue;
                if ($assignment['status'] === 'declined') {
                    if ((int) $assignment['service_id'] !== (int) $service['id']) continue;
                    $db->rollBack();
                    fail('declined', 'This person declined this service. Remove the declined assignment before scheduling them again.', 409);
                }
                if (leaderPositionConflict($service, $position, $assignment)) {
                    $db->rollBack();
                    fail('leader_position_conflict', 'This position cannot be combined with team leader at the same service.', 409);
                }
                if (assignmentConflicts($service, $position, $assignment)) {
                    $db->rollBack();
                    fail('schedule_conflict', 'This person is already scheduled in a position at this service time.', 409);
                }
            }
            $blocked = $db->prepare('SELECT COUNT(*) FROM blockouts WHERE person_id = ? AND ? BETWEEN start_date AND end_date');
            $blocked->execute([$person['id'], $service['service_date']]);
            $dateBlocked = $service['service_date'] && (int) $blocked->fetchColumn() > 0;
            $serviceBlocked = isset(serviceUnavailability($db, $orgId)[(int) $service['id']][(int) $person['id']]);
            if ($dateBlocked || $serviceBlocked) {
                $db->rollBack();
                fail('blocked', 'This person is unavailable for this service or date.', 409);
            }
            $skill = $db->prepare('SELECT COUNT(*) FROM person_positions WHERE person_id = ? AND position_id = ?');
            $skill->execute([$person['id'], $position['id']]);
            if (!(int) $skill->fetchColumn()) {
                $db->rollBack();
                fail('unqualified', 'This person is not qualified for this position.', 409);
            }
            if (servingLimitsReady($db)) {
                $limits = servingLimits($db, $orgId);
                $usage = ($limits['total'] || $limits['teams']) ? servingLimitUsage($db, $orgId, [$service]) : ['total' => [], 'teams' => []];
                $limitConflicts = servingLimitConflicts($limits, $usage, (int) $person['id'], (int) $position['team_id'], $service['service_date'], (int) $service['id']);
                if ($limitConflicts) {
                    $db->rollBack();
                    fail('serving_limit', $service['service_date'] === null
                        ? 'A dated service is required for a person with a monthly serving limit.'
                        : (isset($limitConflicts['total']) ? 'This person has reached their monthly serving limit.' : 'This person has reached their monthly team serving limit.'), 409);
                }
            }
            $insert = $db->prepare('INSERT IGNORE INTO service_assignments (service_id, person_id, position_id) VALUES (?, ?, ?)');
            $insert->execute([$service['id'], $person['id'], $position['id']]);
            $assignmentId = $insert->rowCount() ? (int) $db->lastInsertId() : 0;
            if ($assignmentId) {
                queueNotification($db, $orgId, (int) $person['id'], 'scheduled', [
                    'assignment_id' => $assignmentId,
                    'service' => $service['title'], 'position' => $position['name'], 'date' => $service['service_date'] ?? '', 'time' => $service['service_time'] ? substr((string) $service['service_time'], 0, 5) : '',
                    'url' => baseUrl() . '/team?org=' . $orgId,
                ]);
            }
            $db->commit();
            respond(['ok' => true], 201);

        case 'unassign':
            requireOrg($db, $user, $orgId, 'scheduler');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            requirePlannerLease($db, $orgId, (int) $user['id'], false);
            $find = $db->prepare('SELECT p.team_id FROM service_assignments a JOIN services s ON s.id = a.service_id JOIN positions p ON p.id = a.position_id WHERE a.id = ? AND s.org_id = ?');
            $find->execute([intParam($input, 'id'), $orgId]);
            $teamId = $find->fetchColumn();
            if ($teamId === false) fail('not_found', 'Assignment not found.', 404);
            requirePlannerTeam($db, $user, $orgId, (int) $teamId);
            $db->prepare('DELETE a FROM service_assignments a JOIN services s ON s.id = a.service_id WHERE a.id = ? AND s.org_id = ?')->execute([intParam($input, 'id'), $orgId]);
            $db->commit();
            respond(['ok' => true]);

        case 'respond':
            $person = personForUser($db, $orgId, $user['id']);
            $status = (string) ($input['status'] ?? '');
            if (!$person || !in_array($status, ['accepted', 'declined'], true)) {
                fail('invalid', 'Invalid request.');
            }
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            if ($status === 'accepted') {
                $lookup = $db->prepare('SELECT a.service_id, a.position_id FROM service_assignments a JOIN services s ON s.id = a.service_id WHERE a.id = ? AND a.person_id = ? AND s.org_id = ?');
                $lookup->execute([intParam($input, 'id'), $person['id'], $orgId]);
                $assignment = $lookup->fetch();
                if ($assignment) {
                    $others = $db->prepare("SELECT position_id, person_id FROM service_assignments WHERE service_id = ? AND id <> ? AND status <> 'declined'");
                    $others->execute([$assignment['service_id'], intParam($input, 'id')]);
                    $existing = $others->fetchAll();
                    $groups = positionPairGroups($db, $orgId);
                    if (pairPositionConflict($groups, (int) $assignment['position_id'], array_map('intval', array_column($existing, 'position_id')))
                        || pairPersonConflict($groups, (int) $assignment['position_id'], (int) $person['id'], $existing)) {
                        $db->rollBack();
                        fail('pair_conflict', 'This assignment conflicts with the selected position pair. Contact your planner.', 409);
                    }
                }
            }
            $statement = $db->prepare('UPDATE service_assignments a JOIN services s ON s.id = a.service_id SET a.status = ?, a.responded_at = NOW(), a.decline_note = ? WHERE a.id = ? AND a.person_id = ? AND s.org_id = ?');
            $statement->execute([$status, $status === 'declined' ? cleanText($input['note'] ?? '', 300) : '', intParam($input, 'id'), $person['id'], $orgId]);
            $db->commit();
            respond(['ok' => true]);

        case 'service_availability_save':
            $person = availabilityPerson($db, $user, $orgId, $input);
            if (!serviceAvailabilityReady($db)) fail('migration_required', 'Run migration 005_service_availability before setting service availability.', 409);
            $service = orgRow($db, 'services', intParam($input, 'service_id'), $orgId);
            if (!is_bool($input['available'] ?? null)) fail('invalid', 'Choose whether you are available for the service.');
            $window = serviceAvailabilityWindow($db);
            if ($service['service_date'] === null || $service['service_date'] < $window['start_date'] || $service['service_date'] >= $window['end_date']) {
                fail('invalid', 'Choose a service in the current availability month window.');
            }
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            if ($input['available']) {
                $db->prepare('DELETE FROM service_unavailability WHERE person_id = ? AND service_id = ?')->execute([$person['id'], $service['id']]);
            } else {
                $db->prepare('INSERT IGNORE INTO service_unavailability (person_id, service_id) VALUES (?, ?)')->execute([$person['id'], $service['id']]);
            }
            $db->commit();
            respond(['ok' => true]);

        case 'blockout_add':
        case 'blockout_save':
            $person = availabilityPerson($db, $user, $orgId, $input);
            $start = validDate($input['start_date'] ?? '');
            $end = empty($input['end_date']) ? $start : validDate($input['end_date']);
            if (!$start || !$end || date('Y-m-d', strtotime($start)) !== $start
                || date('Y-m-d', strtotime($end)) !== $end || $end < $start) {
                fail('invalid', 'Choose valid dates.');
            }
            $reason = array_key_exists('reason', $input) ? cleanText($input['reason'], 200) : null;
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            if (isset($input['id'])) {
                $find = $db->prepare('SELECT id FROM blockouts WHERE id = ? AND person_id = ?');
                $find->execute([intParam($input, 'id'), $person['id']]);
                if (!$find->fetchColumn()) {
                    fail('not_found', 'Unavailable date range not found.', 404);
                }
                $db->prepare('UPDATE blockouts SET start_date = ?, end_date = ?, reason = COALESCE(?, reason) WHERE id = ? AND person_id = ?')
                    ->execute([$start, $end, $reason, intParam($input, 'id'), $person['id']]);
                $db->commit();
                respond(['id' => intParam($input, 'id')]);
            }
            $db->prepare('INSERT INTO blockouts (person_id, start_date, end_date, reason) VALUES (?, ?, ?, ?)')->execute([$person['id'], $start, $end, $reason ?? '']);
            $blockId = (int) $db->lastInsertId();
            $db->commit();
            respond(['id' => $blockId], 201);

        case 'blockout_delete':
            $person = availabilityPerson($db, $user, $orgId, $input);
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            $delete = $db->prepare('DELETE FROM blockouts WHERE id = ? AND person_id = ?');
            $delete->execute([intParam($input, 'id'), $person['id']]);
            if (!$delete->rowCount()) {
                fail('not_found', 'Unavailable date range not found.', 404);
            }
            $db->commit();
            respond(['ok' => true]);

        case 'swap_request':
            if (!swapRequestsReady($db)) fail('migration_required', 'Run migration 028_service_swap_substitute first.', 409);
            $person = personForUser($db, $orgId, $user['id']);
            if (!$person || !$person['active']) fail('invalid', 'You are not an active organization roster member.');
            $kind = (string) ($input['kind'] ?? '');
            if (!in_array($kind, ['swap', 'substitute'], true)) fail('invalid', 'Choose swap or substitute.');
            $requesterServiceId = intParam($input, 'requester_service_id');
            $requesterPositionId = intParam($input, 'requester_position_id');
            orgRow($db, 'services', $requesterServiceId, $orgId);
            positionInOrg($db, $requesterPositionId, $orgId);
            $requesterAssignment = $db->prepare("SELECT id FROM service_assignments WHERE service_id = ? AND position_id = ? AND person_id = ? AND status = 'accepted'");
            $requesterAssignment->execute([$requesterServiceId, $requesterPositionId, $person['id']]);
            if (!$requesterAssignment->fetchColumn()) fail('not_found', 'You do not have an accepted assignment at the selected position.', 404);

            if ($kind === 'substitute') {
                $targetPersonId = intParam($input, 'target_person_id');
                $targetPerson = orgRow($db, 'people', $targetPersonId, $orgId);
                if (!(int) $targetPerson['active']) fail('invalid', 'The substitute must be active.');
                if ($targetPersonId === (int) $person['id']) fail('invalid', 'You cannot request yourself as a substitute.');
                if (!exchangeRecipientEligible($db, $orgId, $targetPersonId)) fail('invalid', 'The substitute must have an active organization account.');
                if (!personQualifiedForPosition($db, (int) $person['id'], $requesterPositionId)
                    || !personQualifiedForPosition($db, $targetPersonId, $requesterPositionId)) {
                    fail('invalid', 'Both people must be qualified for this position.');
                }
                if (personAssignedToService($db, $targetPersonId, $requesterServiceId)) {
                    fail('invalid', 'The substitute is already assigned at this service.');
                }
                $targetServiceId = $requesterServiceId;
                $targetPositionId = $requesterPositionId;
            } else {
                $targetServiceId = intParam($input, 'target_service_id');
                $targetPositionId = intParam($input, 'target_position_id');
                $targetService = orgRow($db, 'services', $targetServiceId, $orgId);
                $targetPosition = positionInOrg($db, $targetPositionId, $orgId);
                if ($requesterPositionId !== $targetPositionId) fail('invalid', 'Swaps must use the same position at two different services.');
                if ($requesterServiceId === $targetServiceId) fail('invalid', 'Swaps must use two different services.');
                $targetPersonId = intParam($input, 'target_person_id');
                $targetAssignment = $db->prepare("SELECT person_id FROM service_assignments WHERE service_id = ? AND position_id = ? AND status = 'accepted' AND (? = 0 OR person_id = ?) LIMIT 2");
                $targetAssignment->execute([$targetServiceId, $targetPositionId, $targetPersonId, $targetPersonId]);
                $targets = $targetAssignment->fetchAll();
                if (!$targets) fail('not_found', 'No accepted assignment found for this person and position.', 404);
                if (count($targets) !== 1) fail('invalid', 'Choose the person whose assignment you want to swap.');
                $targetPersonId = (int) $targets[0]['person_id'];
                if ($targetPersonId === (int) $person['id']) fail('invalid', 'You cannot swap for your own assignment.');
                if (!exchangeRecipientEligible($db, $orgId, $targetPersonId)) fail('invalid', 'The other person must have an active organization account.');
                if (!personQualifiedForPosition($db, (int) $person['id'], $targetPositionId)
                    || !personQualifiedForPosition($db, $targetPersonId, $targetPositionId)) {
                    fail('invalid', 'Both people must be qualified for this position.');
                }
                if (personAssignedToService($db, (int) $person['id'], $targetServiceId)
                    || personAssignedToService($db, $targetPersonId, $requesterServiceId)) {
                    fail('invalid', 'One of these people is already rostered at the other service.');
                }
            }
            $existing = $db->prepare("SELECT id FROM service_swap_requests WHERE org_id = ? AND request_kind = ? AND requester_person_id = ? AND target_service_id = ? AND target_position_id = ? AND status = 'pending'");
            $existing->execute([$orgId, $kind, $person['id'], $targetServiceId, $targetPositionId]);
            if ($existing->fetchColumn()) {
                fail('invalid', 'You already have a pending exchange request for this assignment.');
            }
            $now = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
            $db->prepare(
                'INSERT INTO service_swap_requests
                 (org_id, request_kind, requester_person_id, target_service_id, target_position_id, target_person_id, requester_service_id, requester_position_id, status, requested_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'pending\', ?)'
            )->execute([$orgId, $kind, $person['id'], $targetServiceId, $targetPositionId, $targetPersonId, $requesterServiceId, $requesterPositionId, $now]);
            respond(['ok' => true], 201);

        case 'swap_withdraw':
            if (!swapRequestsReady($db)) fail('migration_required', 'Run migration 028_service_swap_substitute first.', 409);
            $person = personForUser($db, $orgId, $user['id']);
            if (!$person) fail('invalid', 'You are not on this organization’s roster.');
            $now = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
            $update = $db->prepare("UPDATE service_swap_requests SET status = 'withdrawn', reviewed_at = ?, reviewed_by = NULL WHERE id = ? AND org_id = ? AND requester_person_id = ? AND status = 'pending'");
            $update->execute([$now, intParam($input, 'request_id'), $orgId, $person['id']]);
            if (!$update->rowCount()) fail('not_found', 'Pending exchange request not found.', 404);
            respond(['ok' => true]);

        case 'swap_review':
            if (!swapRequestsReady($db)) fail('migration_required', 'Run migration 028_service_swap_substitute first.', 409);
            $person = personForUser($db, $orgId, $user['id']);
            if (!$person) fail('invalid', 'You are not on this organization’s roster.');
            $decision = (string) ($input['decision'] ?? '');
            if (!in_array($decision, ['accepted', 'rejected'], true)) fail('invalid', 'Choose accept or reject.');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            requirePlannerLease($db, $orgId, (int) $user['id'], false);
            $requestRow = $db->prepare('SELECT * FROM service_swap_requests WHERE id = ? AND org_id = ? AND target_person_id = ? AND status = \'pending\' FOR UPDATE');
            $requestRow->execute([intParam($input, 'request_id'), $orgId, $person['id']]);
            $request = $requestRow->fetch();
            if (!$request) {
                $db->rollBack();
                fail('not_found', 'Pending exchange request not found.', 404);
            }
            $now = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
            if ($decision === 'rejected') {
                $db->prepare("UPDATE service_swap_requests SET status = 'rejected', reviewed_at = ?, reviewed_by = ? WHERE id = ?")->execute([$now, $user['id'], $request['id']]);
                $db->commit();
                respond(['ok' => true]);
            }
            if (!exchangeRecipientEligible($db, $orgId, (int) $request['requester_person_id'])
                || !exchangeRecipientEligible($db, $orgId, (int) $request['target_person_id'])) {
                $db->rollBack();
                fail('conflict', 'A person is no longer an active organization member.', 409);
            }
            if (!personQualifiedForPosition($db, (int) $request['requester_person_id'], (int) $request['target_position_id'])
                || !personQualifiedForPosition($db, (int) $request['target_person_id'], (int) $request['target_position_id'])) {
                $db->rollBack();
                fail('conflict', 'A person is no longer qualified for this position.', 409);
            }
            if ($request['request_kind'] === 'substitute') {
                if (personAssignedToService($db, (int) $request['target_person_id'], (int) $request['target_service_id'])) {
                    $db->rollBack();
                    fail('conflict', 'The substitute is already rostered on this service.', 409);
                }
            } else if (personAssignedToService($db, (int) $request['requester_person_id'], (int) $request['target_service_id'])) {
                $db->rollBack();
                fail('conflict', 'The requester is already rostered on the target service.', 409);
            }
            $targetPersonForAssignment = $request['request_kind'] === 'substitute'
                ? (int) $request['requester_person_id']
                : (int) $request['target_person_id'];
            $target = $db->prepare("SELECT id FROM service_assignments WHERE service_id = ? AND position_id = ? AND person_id = ? AND status = 'accepted'");
            $target->execute([$request['target_service_id'], $request['target_position_id'], $targetPersonForAssignment]);
            $targetAssignment = $target->fetch();
            if (!$targetAssignment) {
                $db->rollBack();
                fail('conflict', 'The target assignment changed. Refresh and try again.', 409);
            }
            if ($request['request_kind'] === 'substitute') {
                if ((int) $request['requester_position_id'] !== (int) $request['target_position_id']) {
                    $db->rollBack();
                    fail('conflict', 'Substitutes must use the same position.', 409);
                }
                if (personAssignedToService($db, (int) $request['target_person_id'], (int) $request['requester_service_id'])) {
                    $db->rollBack();
                    fail('conflict', 'The target person is already rostered on the requester service.', 409);
                }
                $db->prepare("UPDATE service_assignments SET person_id = ?, responded_at = NOW() WHERE id = ?")->execute([$request['target_person_id'], $targetAssignment['id']]);
            } else {
                if ((int) $request['requester_position_id'] !== (int) $request['target_position_id']) {
                    $db->rollBack();
                    fail('conflict', 'Swaps must use the same position.', 409);
                }
                if ((int) $request['requester_service_id'] === (int) $request['target_service_id']) {
                    $db->rollBack();
                    fail('conflict', 'Swaps must use two different services.', 409);
                }
                if (personAssignedToService($db, (int) $request['target_person_id'], (int) $request['requester_service_id'])) {
                    $db->rollBack();
                    fail('conflict', 'The target person is already rostered on the requester service.', 409);
                }
                $requester = $db->prepare("SELECT id FROM service_assignments WHERE service_id = ? AND position_id = ? AND person_id = ? AND status = 'accepted'");
                $requester->execute([$request['requester_service_id'], $request['requester_position_id'], $request['requester_person_id']]);
                $requesterAssignment = $requester->fetch();
                if (!$requesterAssignment) {
                    $db->rollBack();
                    fail('conflict', 'The requester assignment changed. Refresh and try again.', 409);
                }
                $db->prepare('DELETE FROM service_assignments WHERE id IN (?, ?)')->execute([$targetAssignment['id'], $requesterAssignment['id']]);
                $insert = $db->prepare("INSERT INTO service_assignments (service_id, person_id, position_id, status, responded_at) VALUES (?, ?, ?, 'accepted', NOW())");
                $insert->execute([$request['target_service_id'], $request['requester_person_id'], $request['target_position_id']]);
                $insert->execute([$request['requester_service_id'], $request['target_person_id'], $request['requester_position_id']]);
            }
            $db->prepare("UPDATE service_swap_requests SET status = 'accepted', reviewed_at = ?, reviewed_by = ? WHERE id = ?")->execute([$now, $user['id'], $request['id']]);
            $db->commit();
            respond(['ok' => true]);

        case 'signup_open_save':
            requireOrg($db, $user, $orgId, 'admin');
            if (!volunteerSignupReady($db)) fail('migration_required', 'Run migration 025_volunteer_signup first.', 409);
            $service = orgRow($db, 'services', intParam($input, 'service_id'), $orgId);
            $open = ($input['open'] ?? false) === true;
            $now = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
            $db->prepare(
                'INSERT INTO service_signup_settings (service_id, signup_open, opened_by, updated_at)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE signup_open = VALUES(signup_open), opened_by = VALUES(opened_by), updated_at = VALUES(updated_at)'
            )->execute([$service['id'], $open ? 1 : 0, $user['id'], $now]);
            if (!$open) $db->prepare("UPDATE service_signup_requests SET status = 'cancelled', reviewed_at = ?, reviewed_by = ? WHERE service_id = ? AND status = 'pending'")->execute([$now, $user['id'], $service['id']]);
            respond(['ok' => true]);

        case 'signup_request':
            if (!volunteerSignupReady($db)) fail('migration_required', 'Run migration 025_volunteer_signup first.', 409);
            $person = personForUser($db, $orgId, $user['id']);
            if (!$person || !$person['active']) fail('invalid', 'You are not an active organization roster member.');
            $service = orgRow($db, 'services', intParam($input, 'service_id'), $orgId);
            $position = positionInOrg($db, intParam($input, 'position_id'), $orgId);
            $open = $db->prepare('SELECT signup_open FROM service_signup_settings WHERE service_id = ?');
            $open->execute([$service['id']]);
            if (!(int) $open->fetchColumn()) fail('invalid', 'Signup is not open for this service.');
            $qualified = $db->prepare('SELECT COUNT(*) FROM person_positions WHERE person_id = ? AND position_id = ?');
            $qualified->execute([$person['id'], $position['id']]);
            if (!(int) $qualified->fetchColumn()) fail('invalid', 'You are not qualified for this position.');
            $eligible = eligibleServicePeople($db, $orgId, [$service], (int) $position['id']);
            if (!in_array((int) $person['id'], $eligible[$service['id']][(int) $position['id']] ?? [], true)) fail('invalid', 'This position is not eligible for you.');
            $schedulingPosition = array_column(schedulingPositions($db, $orgId), null, 'id')[(int) $position['id']];
            $count = $db->prepare("SELECT COUNT(*) FROM service_assignments WHERE service_id = ? AND position_id = ? AND status <> 'declined'");
            $count->execute([$service['id'], $position['id']]);
            if ((int) $count->fetchColumn() >= (int) $schedulingPosition['slots']) fail('invalid', 'This position is already full.');
            $now = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
            $existing = $db->prepare('SELECT id, status FROM service_signup_requests WHERE service_id = ? AND person_id = ? AND position_id = ?');
            $existing->execute([$service['id'], $person['id'], $position['id']]);
            $request = $existing->fetch();
            if ($request && in_array($request['status'], ['approved', 'pending'], true)) fail('invalid', $request['status'] === 'approved' ? 'You already have an approved signup.' : 'You already have a pending request.');
            if ($request) {
                $db->prepare("UPDATE service_signup_requests SET status = 'pending', requested_at = ?, reviewed_at = NULL, reviewed_by = NULL WHERE id = ?")->execute([$now, $request['id']]);
            } else {
                $db->prepare('INSERT INTO service_signup_requests (service_id, person_id, position_id, status, requested_at) VALUES (?, ?, ?, \'pending\', ?)')->execute([$service['id'], $person['id'], $position['id'], $now]);
            }
            respond(['ok' => true]);

        case 'signup_withdraw':
            if (!volunteerSignupReady($db)) fail('migration_required', 'Run migration 025_volunteer_signup first.', 409);
            $person = personForUser($db, $orgId, $user['id']);
            if (!$person) fail('invalid', 'You are not on this organization’s roster.');
            $now = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
            $update = $db->prepare("UPDATE service_signup_requests r JOIN services s ON s.id = r.service_id SET r.status = 'withdrawn', r.reviewed_at = ?, r.reviewed_by = NULL WHERE r.id = ? AND r.person_id = ? AND s.org_id = ? AND r.status = 'pending'");
            $update->execute([$now, intParam($input, 'request_id'), $person['id'], $orgId]);
            if (!$update->rowCount()) fail('not_found', 'Pending signup request not found.', 404);
            respond(['ok' => true]);

        case 'signup_review':
            requireOrg($db, $user, $orgId, 'scheduler');
            if (!volunteerSignupReady($db)) fail('migration_required', 'Run migration 025_volunteer_signup first.', 409);
            $requestId = intParam($input, 'request_id');
            $decision = (string) ($input['decision'] ?? '');
            if (!in_array($decision, ['approved', 'rejected'], true)) fail('invalid', 'Choose approve or reject.');
            $db->beginTransaction();
            lockOrgSchedule($db, $orgId);
            requirePlannerLease($db, $orgId, (int) $user['id'], false);
            $requestRow = $db->prepare(
                'SELECT r.*, s.title, s.service_date, s.service_time, po.team_id
                   FROM service_signup_requests r JOIN services s ON s.id = r.service_id JOIN positions po ON po.id = r.position_id
                  WHERE r.id = ? AND s.org_id = ? FOR UPDATE'
            );
            $requestRow->execute([$requestId, $orgId]);
            $request = $requestRow->fetch();
            if (!$request || $request['status'] !== 'pending') {
                $db->rollBack();
                fail('not_found', 'Pending signup request not found.', 404);
            }
            requirePlannerTeam($db, $user, $orgId, (int) $request['team_id']);
            $now = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
            if ($decision === 'rejected') {
                $db->prepare("UPDATE service_signup_requests SET status = 'rejected', reviewed_at = ?, reviewed_by = ? WHERE id = ?")->execute([$now, $user['id'], $requestId]);
                $db->commit();
                respond(['ok' => true]);
            }
            $service = ['id' => (int) $request['service_id'], 'service_date' => $request['service_date'], 'service_time' => $request['service_time']];
            $position = array_column(schedulingPositions($db, $orgId), null, 'id')[(int) $request['position_id']];
            $eligible = eligibleServicePeople($db, $orgId, [$service], (int) $request['position_id']);
            $personId = (int) $request['person_id'];
            if (!in_array($personId, $eligible[(int) $request['service_id']][(int) $request['position_id']] ?? [], true)) {
                $db->rollBack();
                fail('conflict', 'The person is no longer eligible for this position.', 409);
            }
            $count = $db->prepare("SELECT COUNT(*) FROM service_assignments WHERE service_id = ? AND position_id = ? AND status <> 'declined'");
            $count->execute([$request['service_id'], $request['position_id']]);
            if ((int) $count->fetchColumn() >= (int) $position['slots']) {
                $db->rollBack();
                fail('conflict', 'This position is already full.', 409);
            }
            $assignment = $db->prepare('SELECT id FROM service_assignments WHERE service_id = ? AND person_id = ? AND position_id = ?');
            $assignment->execute([$request['service_id'], $personId, $request['position_id']]);
            $assignmentRow = $assignment->fetch();
            if ($assignmentRow) {
                $db->prepare("UPDATE service_assignments SET status = 'accepted', decline_note = '', responded_at = NOW() WHERE id = ?")->execute([$assignmentRow['id']]);
            } else {
                $db->prepare("INSERT INTO service_assignments (service_id, person_id, position_id, status, responded_at) VALUES (?, ?, ?, 'accepted', NOW())")->execute([$request['service_id'], $personId, $request['position_id']]);
            }
            $db->prepare("UPDATE service_signup_requests SET status = 'approved', reviewed_at = ?, reviewed_by = ? WHERE id = ?")->execute([$now, $user['id'], $requestId]);
            $db->commit();
            respond(['ok' => true]);

        case 'template_save':
            requireOrg($db, $user, $orgId, 'admin');
            if (!serviceTemplatesReady($db)) fail('migration_required', 'Run migration 024_service_templates first.', 409);
            $name = cleanText($input['name'] ?? '', 200);
            if ($name === '') fail('invalid', 'Enter a template name.');
            $service = orgRow($db, 'services', intParam($input, 'service_id'), $orgId);
            $db->beginTransaction();
            $now = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
            $insertTemplate = $db->prepare('INSERT INTO service_templates (org_id, name, notes, owner_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)');
            $insertTemplate->execute([$orgId, $name, $service['notes'] ?? '', $user['id'], $now, $now]);
            $templateId = (int) $db->lastInsertId();
            $items = [];
            try {
                $itemRows = $db->prepare('SELECT item_type, position, title, notes, duration_seconds, bpm, beats_per_bar, responsible, song_id, song_key FROM service_items WHERE service_id = ? ORDER BY position, id');
                $itemRows->execute([$service['id']]);
                $items = $itemRows->fetchAll();
            } catch (Throwable $error) {
                $items = [];
            }
            if (!$items) {
                $songRows = $db->prepare('SELECT song_id, position, song_key FROM service_songs WHERE service_id = ? ORDER BY position, id');
                $songRows->execute([$service['id']]);
                foreach ($songRows->fetchAll() as $song) {
                    $items[] = ['item_type' => 'song', 'position' => (int) $song['position'], 'title' => '', 'notes' => '', 'duration_seconds' => null, 'responsible' => '', 'song_id' => (int) $song['song_id'], 'song_key' => $song['song_key']];
                }
            }
            $insertItem = $db->prepare(
                'INSERT INTO service_template_items (template_id, item_type, position, title, notes, duration_seconds, bpm, beats_per_bar, responsible, song_id, song_key)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($items as $position => $item) {
                $insertItem->execute([
                    $templateId, $item['item_type'], $item['position'] ?? $position,
                    $item['title'] ?? '', $item['notes'] ?? '', $item['duration_seconds'] ?? null,
                    $item['bpm'] ?? null, $item['beats_per_bar'] ?? null,
                    $item['responsible'] ?? '', $item['song_id'] ?: null, $item['song_key'] ?? ''
                ]);
            }
            $db->commit();
            respond(['id' => $templateId], 201);

        case 'template_create':
            requireOrg($db, $user, $orgId, 'admin');
            if (!serviceTemplatesReady($db)) fail('migration_required', 'Run migration 024_service_templates first.', 409);
            $template = orgRow($db, 'service_templates', intParam($input, 'template_id'), $orgId);
            $title = cleanText($input['title'] ?? '', 200);
            $date = validDate($input['service_date'] ?? '');
            $time = preg_match('/^\d{2}:\d{2}$/', (string) ($input['service_time'] ?? '')) ? $input['service_time'] . ':00' : null;
            if ($title === '') fail('invalid', 'Enter a title.');
            $db->beginTransaction();
            $insert = $db->prepare('INSERT INTO services (org_id, title, service_date, service_time, notes, owner_id) VALUES (?, ?, ?, ?, ?, ?)');
            $insert->execute([$orgId, $title, $date, $time, $template['notes'] ?? '', $user['id']]);
            $serviceId = (int) $db->lastInsertId();
            $items = $db->prepare('SELECT item_type, position, title, notes, duration_seconds, bpm, beats_per_bar, responsible, song_id, song_key FROM service_template_items WHERE template_id = ? ORDER BY position, id');
            $items->execute([$template['id']]);
            $serviceItems = $db->prepare(
                'INSERT INTO service_items (service_id, item_type, position, title, notes, duration_seconds, bpm, beats_per_bar, responsible, song_id, song_key)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $serviceSongs = $db->prepare('INSERT INTO service_songs (service_id, song_id, position, song_key) VALUES (?, ?, ?, ?)');
            $songPosition = 0;
            foreach ($items->fetchAll() as $item) {
                $serviceItems->execute([
                    $serviceId, $item['item_type'], $item['position'], $item['title'], $item['notes'],
                    $item['duration_seconds'], $item['bpm'] ?? null, $item['beats_per_bar'] ?? null,
                    $item['responsible'], $item['song_id'] ?: null, $item['song_key']
                ]);
                if ($item['item_type'] === 'song' && $item['song_id']) {
                    $serviceSongs->execute([$serviceId, $item['song_id'], $songPosition++, $item['song_key']]);
                }
            }
            $db->commit();
            respond(['id' => $serviceId], 201);

        case 'template_delete':
            requireOrg($db, $user, $orgId, 'admin');
            if (!serviceTemplatesReady($db)) fail('migration_required', 'Run migration 024_service_templates first.', 409);
            $template = orgRow($db, 'service_templates', intParam($input, 'template_id'), $orgId);
            $db->prepare('DELETE FROM service_templates WHERE id = ?')->execute([$template['id']]);
            respond(['ok' => true]);

        case 'attendance_save':
            requireOrg($db, $user, $orgId, 'admin');
            if (!serviceAttendanceReady($db)) fail('migration_required', 'Run migration 022_service_attendance first.', 409);
            $service = orgRow($db, 'services', intParam($input, 'service_id'), $orgId);
            $countText = (string) ($input['count'] ?? '');
            if (!preg_match('/^\d{1,7}$/', $countText)) fail('invalid', 'Enter a non-negative attendance count.');
            $count = (int) $countText;
            if ($count > 10000000) fail('invalid', 'Enter a valid attendance count.');
            $expected = filter_var($input['revision'] ?? 0, FILTER_VALIDATE_INT);
            if ($expected === false || $expected < 0) fail('invalid', 'Refresh the attendance count and try again.');

            $db->beginTransaction();
            $lock = $db->prepare('SELECT id FROM services WHERE id = ? AND org_id = ? FOR UPDATE');
            $lock->execute([$service['id'], $orgId]);
            $current = $db->prepare('SELECT attendee_count, revision FROM service_attendance WHERE service_id = ? FOR UPDATE');
            $current->execute([$service['id']]);
            $attendance = $current->fetch();
            $currentRevision = $attendance ? (int) $attendance['revision'] : 0;
            if ((int) $expected !== $currentRevision) {
                $db->rollBack();
                fail('conflict', 'Attendance changed in another tab. Refresh before saving.', 409);
            }
            $oldCount = $attendance ? (int) $attendance['attendee_count'] : null;
            if ($oldCount !== $count) {
                $clock = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
                $nextRevision = $currentRevision + 1;
                $db->prepare(
                    'INSERT INTO service_attendance (service_id, attendee_count, revision, updated_by, updated_at)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE attendee_count = VALUES(attendee_count), revision = VALUES(revision),
                                           updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)'
                )->execute([$service['id'], $count, $nextRevision, $user['id'], $clock]);
                $db->prepare(
                    'INSERT INTO service_attendance_history (service_id, old_count, new_count, changed_by, changed_at)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([$service['id'], $oldCount, $count, $user['id'], $clock]);
                $db->commit();
                respond(['attendance' => ['count' => $count, 'revision' => $nextRevision]]);
            }
            $db->commit();
            respond(['attendance' => ['count' => $count, 'revision' => $currentRevision]]);

        case 'service_delete':
            requireOrg($db, $user, $orgId, 'admin');
            $service = orgRow($db, 'services', intParam($input, 'id'), $orgId);
            $db->prepare('DELETE FROM services WHERE id = ?')->execute([$service['id']]);
            respond(['ok' => true]);

        case 'service_save':
            requireOrg($db, $user, $orgId, 'admin');
            $title = cleanText($input['title'] ?? '', 200);
            $date = validDate($input['service_date'] ?? '');
            $time = preg_match('/^\d{2}:\d{2}$/', (string) ($input['service_time'] ?? '')) ? $input['service_time'] . ':00' : null;
            if ($title === '') {
                fail('invalid', 'Enter a title.');
            }
            if (!empty($input['id'])) {
                orgRow($db, 'services', intParam($input, 'id'), $orgId);
                $db->prepare('UPDATE services SET title = ?, service_date = ?, service_time = ? WHERE id = ?')->execute([$title, $date, $time, intParam($input, 'id')]);
                respond(['id' => intParam($input, 'id')]);
            }
            $db->prepare('INSERT INTO services (org_id, title, service_date, service_time, owner_id) VALUES (?, ?, ?, ?, ?)')->execute([$orgId, $title, $date, $time, $user['id']]);
            respond(['id' => (int) $db->lastInsertId()], 201);
    }
    fail('not_found', 'Unknown action.', 404);
} catch (Throwable $error) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log($error->__toString());
    fail('server', 'Something went wrong. Please try again.', 500);
}
