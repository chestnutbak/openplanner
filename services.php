<?php
declare(strict_types=1);

// Song planners edit set lists; organization admins also manage service details and deletion.
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/songs.php';
require_once __DIR__ . '/lib/languages.php';
require __DIR__ . '/lib/orgs.php';

function readServiceInput(array $input): array
{
    $title = trim((string) ($input['title'] ?? ''));
    $date = trim((string) ($input['service_date'] ?? ''));
    $notes = trim((string) ($input['notes'] ?? ''));
    $songs = $input['songs'] ?? [];
    if ($title === '' || mb_strlen($title) > 200 || mb_strlen($notes) > 2000 || !is_array($songs) || count($songs) > 100) {
        fail('invalid', 'Enter a service name and a valid song list.');
    }
    if ($date !== '' && !(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false)) {
        fail('invalid', 'Enter a service name and a valid song list.');
    }
    $clean = [];
    foreach (array_values($songs) as $song) {
        $songId = filter_var($song['song_id'] ?? null, FILTER_VALIDATE_INT);
        $key = (string) ($song['key'] ?? '');
        if (!$songId || $songId < 1 || ($key !== '' && !in_array($key, validKeys(), true))) {
            fail('invalid', 'Enter a service name and a valid song list.');
        }
        $clean[] = [$songId, $key];
    }
    return [$title, $date === '' ? null : $date, $notes, $clean];
}

function loadService(PDO $db, int $id): ?array
{
    $statement = $db->prepare('SELECT s.id, s.org_id, s.title, s.service_date, s.service_time, s.notes, s.owner_id, u.display_name AS owner_name, u.username AS owner_username FROM services s LEFT JOIN users u ON u.id = s.owner_id WHERE s.id = ?');
    $statement->execute([$id]);
    $service = $statement->fetch();
    if (!$service) {
        return null;
    }
    $songs = $db->prepare(
        'SELECT ss.song_id, ss.song_key AS `key`, g.song_number, g.source_song_id, g.title, g.artist, g.original_key
           FROM service_songs ss JOIN songs g ON g.id = ss.song_id WHERE ss.service_id = ? ORDER BY ss.position, ss.id'
    );
    $songs->execute([$id]);
    $service['songs'] = $songs->fetchAll();
    foreach ($service['songs'] as &$row) {
        $row['display_number'] = songDisplayNumber($row);
        $versions = loadVersions($db, (int) $row['song_id']);
        $row['titles'] = (object) array_map(static fn ($v) => $v['title'], $versions);
        $row['media'] = [];
        foreach ($versions as $lang => $v) {
            foreach (['spotify', 'youtube'] as $kind) {
                if (($v[$kind] ?? '') !== '') {
                    $row['media'][] = ['lang' => (string) $lang, 'kind' => $kind, 'url' => $v[$kind]];
                }
            }
        }
    }
    unset($row);
    return $service;
}

function saveServiceSongs(PDO $db, int $serviceId, array $songs): void
{
    $db->prepare('DELETE FROM service_songs WHERE service_id = ?')->execute([$serviceId]);
    $insert = $db->prepare('INSERT INTO service_songs (service_id, song_id, position, song_key) VALUES (?, ?, ?, ?)');
    foreach ($songs as $position => [$songId, $key]) {
        $insert->execute([$serviceId, $songId, $position, $key]);
    }
}

try {
    $db = db();
    $user = requireUser();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        if (($_GET['action'] ?? '') === 'upcoming') {
            $next = $db->prepare(
                'SELECT s.id, s.service_time, o.name AS organization
                   FROM services s JOIN org_members m ON m.org_id = s.org_id
                   JOIN organizations o ON o.id = s.org_id
                  WHERE m.user_id = ?
                    AND (s.service_date > CURDATE() OR
                         (s.service_date = CURDATE() AND (s.service_time IS NULL OR s.service_time >= CURTIME())))
                  ORDER BY s.service_date, s.service_time IS NULL, s.service_time, s.id LIMIT 1'
            );
            $next->execute([$user['id']]);
            $row = $next->fetch();
            if (!$row) {
                respond(['service' => null]);
            }
            $service = loadService($db, (int) $row['id']);
            if (!$service) {
                fail('not_found', 'Service not found.', 404);
            }
            requireOrg($db, $user, (int) $service['org_id']);
            $service['can_view_songs'] = canAccessPlans($db, $user, (int) $service['org_id']);
            if (!$service['can_view_songs']) $service['songs'] = [];
            $service['service_time'] = $row['service_time'];
            $service['organization'] = $row['organization'];
            $assignments = $db->prepare(
                'SELECT po.name AS position, t.name AS team, a.status
                   FROM service_assignments a JOIN people pe ON pe.id = a.person_id
                   JOIN positions po ON po.id = a.position_id JOIN teams t ON t.id = po.team_id
                  WHERE a.service_id = ? AND pe.org_id = ? AND pe.user_id = ?
                  ORDER BY t.position_order, po.name, a.id'
            );
            $assignments->execute([$service['id'], $service['org_id'], $user['id']]);
            $service['assignments'] = $assignments->fetchAll();
            respond(['service' => $service]);
        }
        if (isset($_GET['id'])) {
            $service = loadService($db, (int) $_GET['id']);
            if (!$service || !$service['org_id']) {
                fail('not_found', 'Service not found.', 404);
            }
            $level = requireOrg($db, $user, (int) $service['org_id']);
            if (!canAccessPlans($db, $user, (int) $service['org_id'])) fail('forbidden', 'You do not have permission to view this song plan.', 403);
            $service['can_edit'] = canEditSongPlan($level);
            $service['can_manage_service'] = orgLevelAtLeast($level, 'admin');
            respond(['service' => $service]);
        }
        $orgId = (int) filter_var($_GET['org'] ?? 0, FILTER_VALIDATE_INT);
        $level = requireOrg($db, $user, $orgId);
        if (!canAccessPlans($db, $user, $orgId)) fail('forbidden', 'You do not have permission to view this song plan.', 403);
        $statement = $db->prepare(
            'SELECT s.id, s.title, s.service_date, s.service_time, s.owner_id, COUNT(ss.id) AS song_count
               FROM services s LEFT JOIN service_songs ss ON ss.service_id = s.id
              WHERE s.org_id = ?
              GROUP BY s.id ORDER BY s.service_date IS NULL, s.service_date DESC, s.id DESC LIMIT 200'
        );
        $statement->execute([$orgId]);
        respond(['services' => $statement->fetchAll(), 'can_edit' => orgLevelAtLeast($level, 'admin')]);
    }

    if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
        header('Allow: GET, POST, PUT, DELETE');
        fail('method', 'Method not allowed.', 405);
    }
    requireCsrf();
    $input = jsonBody();

    if ($method === 'POST') {
        $orgId = (int) filter_var($input['org'] ?? 0, FILTER_VALIDATE_INT);
        requireOrg($db, $user, $orgId, 'admin');
        [$title, $date, $notes, $songs] = readServiceInput($input);
        $db->beginTransaction();
        $db->prepare('INSERT INTO services (org_id, title, service_date, notes, owner_id) VALUES (?, ?, ?, ?, ?)')->execute([$orgId, $title, $date, $notes, $user['id']]);
        $id = (int) $db->lastInsertId();
        saveServiceSongs($db, $id, $songs);
        $db->commit();
        respond(['id' => $id], 201);
    }

    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
    $service = $id ? loadService($db, (int) $id) : null;
    if (!$service) {
        fail('not_found', 'Service not found.', 404);
    }
    $level = requireOrg($db, $user, (int) $service['org_id']);
    if (!canEditSongPlan($level)) fail('forbidden', 'You do not have permission to edit this song plan.', 403);

    if ($method === 'PUT') {
        $manageService = orgLevelAtLeast($level, 'admin');
        if (!$manageService) {
            foreach (['title', 'service_date', 'notes'] as $field) {
                if (array_key_exists($field, $input) && $input[$field] !== $service[$field]) {
                    fail('forbidden', 'Song planners can change songs and planned keys only.', 403);
                }
            }
        }
        [$title, $date, $notes, $songs] = readServiceInput($manageService ? $input : array_replace($service, $input));
        $db->beginTransaction();
        if ($manageService) $db->prepare('UPDATE services SET title = ?, service_date = ?, notes = ? WHERE id = ?')->execute([$title, $date, $notes, $id]);
        saveServiceSongs($db, (int) $id, $songs);
        $db->commit();
        respond(['ok' => true]);
    }

    requireOrg($db, $user, (int) $service['org_id'], 'admin');
    $db->prepare('DELETE FROM services WHERE id = ?')->execute([$id]);
    respond(['ok' => true]);
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log($error->__toString());
    fail('server', 'The database is unavailable. Check the MySQL service, schema, credentials, and PDO MySQL extension.', 500);
}
