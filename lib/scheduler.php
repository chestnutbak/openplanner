<?php
declare(strict_types=1);

// Auto scheduler: fills each position's open slots on upcoming services with people who hold that position,
// are active, have not blocked out the date, are not already serving at that service time, and have not declined it.
// Balance service workload first, then rotate team positions; stable shuffled ties keep preview and save consistent.

function autoSchedule(PDO $db, int $orgId, array $serviceIds, ?array $teamIds, string $month): array
{
    $sql = 'SELECT id, title, service_date, service_time FROM services WHERE org_id = ? AND (service_date IS NULL OR service_date >= CURDATE())';
    $args = [$orgId];
    $start = new DateTimeImmutable($month . '-01');
    $sql .= ' AND service_date >= ? AND service_date < ?';
    array_push($args, $start->format('Y-m-d'), $start->modify('+1 month')->format('Y-m-d'));
    if ($serviceIds) {
        $sql .= ' AND id IN (' . implode(',', array_fill(0, count($serviceIds), '?')) . ')';
        array_push($args, ...array_map('intval', $serviceIds));
    }
    $statement = $db->prepare($sql . ' ORDER BY service_date, service_time, id');
    $statement->execute($args);
    $services = $statement->fetchAll();
    if (!$services) {
        return ['assignments' => [], 'unfilled' => []];
    }

    $positions = array_values(array_filter(schedulingPositions($db, $orgId), static fn ($p) => (int) $p['slots'] > 0 && !disabledLeaderPosition($p) && (int) $p['auto_schedule_enabled'] === 1
        && ($teamIds === null || in_array((int) $p['team_id'], $teamIds, true))));
    $positionsById = array_column($positions, null, 'id');
    $groupByPosition = [];
    foreach (positionPairGroups($db, $orgId) as $group) {
        foreach (array_merge(...$group['pairs']) as $id) $groupByPosition[$id] = $group;
    }

    $people = array_column(schedulablePeople($db, $orgId), 'name', 'id');

    $limits = servingLimitsReady($db) ? servingLimits($db, $orgId) : ['total' => [], 'teams' => []];
    $unavailable = serviceUnavailability($db, $orgId);
    $monthly = [];
    $teamMonthly = [];
    // Count distinct services, including completed and already-planned services in each month.
    $usage = $db->prepare(
        "SELECT DISTINCT a.person_id, s.id AS service_id, s.service_date, p.team_id
           FROM service_assignments a JOIN services s ON s.id = a.service_id
           JOIN positions p ON p.id = a.position_id
          WHERE s.org_id = ? AND s.service_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND a.status <> 'declined'"
    );
    $usage->execute([$orgId]);
    foreach ($usage->fetchAll() as $row) {
        $month = substr($row['service_date'], 0, 7);
        $monthly[(int) $row['person_id']][$month][(int) $row['service_id']] = true;
        $teamMonthly[(int) $row['person_id']][(int) $row['team_id']][$month][(int) $row['service_id']] = true;
    }
    $withinLimit = static function (int $personId, int $teamId, ?string $date, int $serviceId) use ($limits, &$monthly, &$teamMonthly): bool {
        $total = $limits['total'][$personId] ?? null;
        $team = $limits['teams'][$personId][$teamId] ?? null;
        if ($date === null) return $total === null && $team === null;
        $month = substr($date, 0, 7);
        return ($total === null || ($total > 0 && isset($monthly[$personId][$month][$serviceId])) || count($monthly[$personId][$month] ?? []) < $total)
            && ($team === null || ($team > 0 && isset($teamMonthly[$personId][$teamId][$month][$serviceId])) || count($teamMonthly[$personId][$teamId][$month] ?? []) < $team);
    };

    $skills = [];
    $skillField = positionSkillLevelsReady($db) ? 'pp.skill_level' : '2 AS skill_level';
    $links = $db->prepare("SELECT pp.person_id, pp.position_id, $skillField FROM person_positions pp JOIN people pe ON pe.id = pp.person_id WHERE pe.org_id = ?");
    $links->execute([$orgId]);
    foreach ($links->fetchAll() as $l) {
        $skills[(int) $l['position_id']][(int) $l['person_id']] = (int) $l['skill_level'];
    }

    $blocks = [];
    $rows = $db->prepare('SELECT b.person_id, b.start_date, b.end_date FROM blockouts b JOIN people pe ON pe.id = b.person_id WHERE pe.org_id = ? AND b.end_date >= CURDATE()');
    $rows->execute([$orgId]);
    foreach ($rows->fetchAll() as $b) {
        $blocks[(int) $b['person_id']][] = [$b['start_date'], $b['end_date']];
    }
    $isBlocked = static function (int $personId, ?string $date) use ($blocks): bool {
        foreach ($blocks[$personId] ?? [] as [$from, $to]) {
            if ($date !== null && $date >= $from && $date <= $to) {
                return true;
            }
        }
        return false;
    };

    // Include the last 90 days and all planned work, counting a multi-position service only once.
    $load = array_fill_keys(array_keys($people), 0);
    $served = [];
    $positionLoad = [];
    $rotationHistory = [];
    $history = $db->prepare(
        "SELECT a.person_id, a.position_id, p.team_id, s.id AS service_id, s.service_date, s.service_time
           FROM service_assignments a JOIN services s ON s.id = a.service_id
           JOIN positions p ON p.id = a.position_id
          WHERE s.org_id = ? AND a.status <> 'declined' AND (s.service_date IS NULL OR s.service_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY))"
    );
    $history->execute([$orgId]);
    foreach ($history->fetchAll() as $h) {
        $pid = (int) $h['person_id'];
        if (isset($load[$pid])) {
            $served[$pid][(int) $h['service_id']] = true;
            $positionId = (int) $h['position_id'];
            $positionLoad[$pid][$positionId] = ($positionLoad[$pid][$positionId] ?? 0) + 1;
            if ($h['service_date'] !== null) $rotationHistory[] = $h;
        }
    }
    foreach ($served as $pid => $serviceSet) $load[$pid] = count($serviceSet);

    $filled = [];
    $filledPeople = [];
    $declined = [];
    $busy = [];
    $dateOf = array_column($services, 'service_date', 'id');
    foreach (schedulingAssignments($db, $orgId, $services) as $e) {
        $sid = (int) $e['service_id'];
        $pid = (int) $e['person_id'];
        if ($e['status'] === 'declined') {
            $declined[$sid][$pid] = true;
            continue;
        }
        $busy[$pid][] = $e;
        if (!array_key_exists($sid, $dateOf)) continue;
        $filled[$sid][(int) $e['position_id']] = ($filled[$sid][(int) $e['position_id']] ?? 0) + 1;
        $filledPeople[$sid][(int) $e['position_id']][] = $pid;
    }

    // Priority first; within a priority, preserve rare skills for scarce positions.
    $positionTie = [];
    foreach ($positions as $position) {
        $positionTie[(int) $position['id']] = hash('sha256', "$orgId:{$start->format('Y-m')}:{$position['id']}");
    }
    usort($positions, static fn ($a, $b) => ((int) $b['priority'] <=> (int) $a['priority'])
        ?: (count($skills[(int) $a['id']] ?? []) <=> count($skills[(int) $b['id']] ?? []))
        ?: strcmp($positionTie[(int) $a['id']], $positionTie[(int) $b['id']]));

    $assignments = [];
    $unfilled = [];
    foreach ($services as $service) {
        $sid = (int) $service['id'];
        $date = $service['service_date'];
        $previousRoles = [];
        $previousService = [];
        $serviceOrder = [$date, $service['service_time'] ?? '', $sid];
        foreach ($rotationHistory as $past) {
            $pastOrder = [$past['service_date'], $past['service_time'] ?? '', (int) $past['service_id']];
            if ($pastOrder >= $serviceOrder) continue;
            $personId = (int) $past['person_id'];
            $teamId = (int) $past['team_id'];
            $lastOrder = $previousService[$personId][$teamId] ?? null;
            if ($lastOrder === null || $pastOrder > $lastOrder) {
                $previousService[$personId][$teamId] = $pastOrder;
                $previousRoles[$personId][$teamId] = [];
            }
            if ($pastOrder === $previousService[$personId][$teamId]) {
                $previousRoles[$personId][$teamId][(int) $past['position_id']] = true;
            }
        }
        $candidatesFor = static function (array $position) use (&$busy, $service, $skills, $people, $declined, $sid, $unavailable, $isBlocked, $date, $withinLimit, &$load, $previousRoles, &$positionLoad, $orgId): array {
            $positionId = (int) $position['id'];
            $teamId = (int) $position['team_id'];
            $candidates = [];
            foreach (array_keys($skills[$positionId] ?? []) as $pid) {
                foreach ($busy[$pid] ?? [] as $other) {
                    if (assignmentConflicts($service, $position, $other)) continue 2;
                }
                if (isset($people[$pid]) && !isset($declined[$sid][$pid]) && !isset($unavailable[$sid][$pid])
                    && !$isBlocked($pid, $date) && $withinLimit($pid, $teamId, $date, $sid)) $candidates[] = $pid;
            }
            $ranks = [];
            foreach ($candidates as $candidate) {
                $ranks[$candidate] = [$load[$candidate], -$skills[$positionId][$candidate],
                    (int) isset($previousRoles[$candidate][$teamId][$positionId]), $positionLoad[$candidate][$positionId] ?? 0,
                    hash('sha256', "$orgId:$sid:$positionId:$candidate")];
            }
            usort($candidates, static fn ($a, $b) => $ranks[$a] <=> $ranks[$b]);
            return $candidates;
        };
        $addAssignment = static function (array $position, int $pid) use (&$load, &$served, &$positionLoad, &$rotationHistory, &$busy, &$monthly, &$teamMonthly, &$assignments, &$filled, $sid, $date, $service, $people): void {
                $positionId = (int) $position['id'];
                $teamId = (int) $position['team_id'];
                if (!isset($served[$pid][$sid])) $load[$pid]++;
                $served[$pid][$sid] = true;
                $positionLoad[$pid][$positionId] = ($positionLoad[$pid][$positionId] ?? 0) + 1;
                $rotationHistory[] = ['person_id' => $pid, 'team_id' => $teamId, 'position_id' => $positionId,
                    'service_id' => $sid, 'service_date' => $date, 'service_time' => $service['service_time']];
                $busyAssignment = ['service_id' => $sid, 'service_date' => $date, 'service_time' => $service['service_time'], 'position_id' => $positionId, 'team_id' => $position['team_id'], 'disallow_team_lead' => $position['disallow_team_lead'] ?? 0];
                if (array_key_exists('allow_team_lead', $position)) $busyAssignment['allow_team_lead'] = $position['allow_team_lead'];
                $busy[$pid][] = $busyAssignment;
                if ($date) {
                    $month = substr($date, 0, 7);
                    $monthly[$pid][$month][$sid] = true;
                    $teamMonthly[$pid][(int) $position['team_id']][$month][$sid] = true;
                }
                $assignments[] = [
                    'service_id' => $sid, 'service' => $service['title'], 'date' => $date, 'time' => $service['service_time'] ? substr((string) $service['service_time'], 0, 5) : '',
                    'position_id' => $positionId, 'position' => $position['name'], 'team' => $position['team'], 'person_id' => $pid, 'person' => $people[$pid],
                ];
                $filled[$sid][$positionId] = ($filled[$sid][$positionId] ?? 0) + 1;
        };
        $processedGroups = [];
        foreach ($positions as $position) {
            $positionId = (int) $position['id'];
            if (isset($groupByPosition[$positionId])) {
                $group = $groupByPosition[$positionId];
                $groupId = $group['team_id'];
                if (isset($processedGroups[$groupId])) continue;
                $processedGroups[$groupId] = true;
                $active = pairGroupState($group, array_keys($filled[$sid] ?? []));
                $activePair = count($active) === 1 ? $group['pairs'][$active[0]] : [];
                $invalidPair = $activePair && (($filled[$sid][$activePair[0]] ?? 0) > 1 || ($filled[$sid][$activePair[1]] ?? 0) > 1
                    || array_intersect($filledPeople[$sid][$activePair[0]] ?? [], $filledPeople[$sid][$activePair[1]] ?? []));
                if (count($active) > 1 || $invalidPair) {
                    $unfilled[] = ['service_id' => $sid, 'service' => $service['title'], 'date' => $date, 'position' => $position['name'], 'team' => $position['team'], 'missing' => 1, 'reason' => 'pair_conflict'];
                    continue;
                }
                $alternatives = $active ? [$group['pairs'][$active[0]]] : $group['pairs'];
                if (!$active) {
                    usort($alternatives, static function ($a, $b) use ($positionsById, $orgId, $sid): int {
                        $priorityA = max((int) ($positionsById[$a[0]]['priority'] ?? 0), (int) ($positionsById[$a[1]]['priority'] ?? 0));
                        $priorityB = max((int) ($positionsById[$b[0]]['priority'] ?? 0), (int) ($positionsById[$b[1]]['priority'] ?? 0));
                        return ($priorityB <=> $priorityA) ?: strcmp(hash('sha256', "$orgId:$sid:{$a[0]}"), hash('sha256', "$orgId:$sid:{$b[0]}"));
                    });
                }
                $selected = null;
                foreach ($alternatives as $pair) {
                    if (!isset($positionsById[$pair[0]], $positionsById[$pair[1]])) continue;
                    $needed = array_values(array_filter($pair, static fn ($id) => empty($filled[$sid][$id])));
                    if (!$needed) { $selected = []; break; }
                    $first = $candidatesFor($positionsById[$needed[0]]);
                    if (count($needed) === 1) {
                        $partner = $pair[0] === $needed[0] ? $pair[1] : $pair[0];
                        $first = array_values(array_diff($first, $filledPeople[$sid][$partner] ?? []));
                    }
                    if (count($needed) === 1 && $first) { $selected = [[$positionsById[$needed[0]], $first[0]]]; break; }
                    if (count($needed) === 2) {
                        $second = $candidatesFor($positionsById[$needed[1]]);
                        foreach ($first as $a) {
                            foreach ($second as $b) {
                                if ($a === $b) continue;
                                $selected = [[$positionsById[$needed[0]], $a], [$positionsById[$needed[1]], $b]];
                                break 2;
                            }
                        }
                        if ($selected !== null) break;
                    }
                }
                if ($selected !== null) {
                    foreach ($selected as [$pairPosition, $pid]) $addAssignment($pairPosition, $pid);
                } else {
                    $unfilled[] = ['service_id' => $sid, 'service' => $service['title'], 'date' => $date, 'position' => $position['name'], 'team' => $position['team'], 'missing' => 1, 'reason' => 'pair_unavailable'];
                }
                continue;
            }
            $missing = (int) $position['slots'] - ($filled[$sid][$positionId] ?? 0);
            while ($missing > 0) {
                $candidates = $candidatesFor($position);
                if (!$candidates) break;
                $addAssignment($position, $candidates[0]);
                $missing--;
            }
            if ($missing > 0) {
                $unfilled[] = ['service_id' => $sid, 'service' => $service['title'], 'date' => $date, 'position' => $position['name'], 'team' => $position['team'], 'missing' => $missing];
            }
        }
    }
    usort($assignments, static fn ($a, $b) => [$a['date'] ?? '9999', $a['time'], $a['team'], $a['position']] <=> [$b['date'] ?? '9999', $b['time'], $b['team'], $b['position']]);
    return ['assignments' => $assignments, 'unfilled' => $unfilled];
}
