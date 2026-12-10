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
    $statement = $db->prepare('SELECT s.id, s.org_id, s.title, s.service_date, s.service_time, s.notes, s.owner_id, s.plan_revision, u.display_name AS owner_name, u.username AS owner_username FROM services s LEFT JOIN users u ON u.id = s.owner_id WHERE s.id = ?');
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
    $runningOrderReady = runningOrderReady($db);
    $service['running_order_ready'] = $runningOrderReady;
    $service['items'] = [];
    $service['order_conflict'] = false;
    if ($runningOrderReady) {
        $items = $db->prepare(
            'SELECT si.id, si.item_type, si.position, si.title, si.title AS item_title, si.notes, si.duration_seconds, si.bpm, si.beats_per_bar,
                    si.responsible, si.song_id, si.song_key AS `key`, g.song_number, g.source_song_id,
                    g.title AS song_title, g.artist, g.original_key
               FROM service_items si LEFT JOIN songs g ON g.id = si.song_id
              WHERE si.service_id = ? ORDER BY si.position, si.id'
        );
        $items->execute([$id]);
        $itemRows = $items->fetchAll();
        $orderedSongs = [];
        foreach ($itemRows as &$item) {
            if ($item['item_type'] === 'song' && $item['song_id']) {
                $item['display_number'] = songDisplayNumber(array_replace($item, ['id' => $item['song_id']]));
                $versions = loadVersions($db, (int) $item['song_id']);
                $item['titles'] = (object) array_map(static fn ($v) => $v['title'], $versions);
                $item['title'] = $item['title'] ?: $item['song_title'];
                $media = [];
                foreach ($versions as $lang => $version) {
                    foreach (['spotify', 'youtube'] as $kind) {
                        if (($version[$kind] ?? '') !== '') {
                            $media[] = ['lang' => (string) $lang, 'kind' => $kind, 'url' => $version[$kind]];
                        }
                    }
                }
                $orderedSongs[] = [
                    'song_id' => $item['song_id'], 'key' => $item['key'], 'song_number' => $item['song_number'],
                    'source_song_id' => $item['source_song_id'], 'title' => $item['song_title'], 'artist' => $item['artist'],
                    'original_key' => $item['original_key'], 'display_number' => $item['display_number'],
                    'titles' => $item['titles'], 'media' => $media,
                ];
            }
            $item['duration_seconds'] = $item['duration_seconds'] === null ? null : (int) $item['duration_seconds'];
            $item['bpm'] = $item['bpm'] === null ? null : (int) $item['bpm'];
            $item['beats_per_bar'] = $item['beats_per_bar'] === null ? null : (int) $item['beats_per_bar'];
        }
        unset($item);
        $service['items'] = $itemRows;
        if ($itemRows) {
            $songKeys = static fn ($songs) => array_map(static fn ($song) => [(int) $song['song_id'], (string) $song['key']], $songs);
            $service['order_conflict'] = $songKeys($service['songs']) !== $songKeys($orderedSongs);
            $service['songs'] = $orderedSongs;
        }
    }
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

function readRunningOrder(array $input): ?array
{
    if (!array_key_exists('items', $input)) return null;
    $items = $input['items'];
    if (!is_array($items) || count($items) > 100) fail('invalid', 'Enter a valid running order.');
    $clean = [];
    foreach (array_values($items) as $item) {
        if (!is_array($item)) fail('invalid', 'Enter a valid running order.');
        $type = (string) ($item['item_type'] ?? '');
        if (!in_array($type, ['song', 'sermon', 'announcement', 'prayer', 'other'], true)) fail('invalid', 'Enter a valid running order.');
        $title = trim((string) ($item['title'] ?? ''));
        $notes = trim((string) ($item['notes'] ?? ''));
        $responsible = trim((string) ($item['responsible'] ?? ''));
        if (mb_strlen($title) > 200 || mb_strlen($notes) > 2000 || mb_strlen($responsible) > 200) fail('invalid', 'Enter a valid running order.');
        $duration = $item['duration_seconds'] ?? null;
        if ($duration !== null && (!is_int($duration) && !ctype_digit((string) $duration))) fail('invalid', 'Enter a valid duration.');
        $duration = $duration === null ? null : min((int) $duration, 86400);
        $bpm = $item['bpm'] ?? null;
        $beats = $item['beats_per_bar'] ?? null;
        if ($bpm !== null && (!is_int($bpm) && !ctype_digit((string) $bpm))) fail('invalid', 'Enter a valid tempo.');
        if ($beats !== null && (!is_int($beats) && !ctype_digit((string) $beats))) fail('invalid', 'Enter a valid beat count.');
        $bpm = $bpm === null ? null : min((int) $bpm, 300);
        $beats = $beats === null ? null : min((int) $beats, 12);
        $songId = null;
        $key = '';
        if ($type === 'song') {
            $songId = filter_var($item['song_id'] ?? null, FILTER_VALIDATE_INT);
            $key = (string) ($item['key'] ?? '');
            if (!$songId || $songId < 1 || ($key !== '' && !in_array($key, validKeys(), true))) fail('invalid', 'Enter a valid song item.');
        }
        $id = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT);
        $clean[] = [
            'id' => ($id && $id > 0) ? (int) $id : null,
            'item_type' => $type,
            'title' => $title,
            'notes' => $notes,
            'duration_seconds' => $duration,
            'bpm' => $bpm,
            'beats_per_bar' => $beats,
            'responsible' => $responsible,
            'song_id' => $songId,
            'key' => $key,
        ];
    }
    return $clean;
}

function annotationsReady(PDO $db): bool
{
    try {
        return (bool) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'personal_chart_annotations'")->fetchColumn();
    } catch (Throwable $error) {
        return false;
    }
}

function mergeLegacySongs(array $existingItems, array $songs): array
{
    $merged = [];
    $songIndex = 0;
    $available = array_values(array_filter($existingItems, static fn ($item) => $item['item_type'] === 'song'));
    $makeSong = static function (array $song) use (&$available): array {
        [$songId, $key] = $song;
        $found = null;
        foreach ([true, false] as $matchKey) {
            foreach ($available as $index => $item) {
                if ((int) $item['song_id'] === $songId && (!$matchKey || $item['key'] === $key)) {
                    $found = $item;
                    unset($available[$index]);
                    break 2;
                }
            }
        }
        return [
            'id' => $found ? (int) $found['id'] : null, 'item_type' => 'song',
            'title' => $found['item_title'] ?? '', 'notes' => $found['notes'] ?? '',
            'duration_seconds' => $found['duration_seconds'] ?? null, 'bpm' => $found['bpm'] ?? null,
            'beats_per_bar' => $found['beats_per_bar'] ?? null, 'responsible' => $found['responsible'] ?? '',
            'song_id' => $songId, 'key' => $key,
        ];
    };
    foreach ($existingItems as $item) {
        if ($item['item_type'] !== 'song') {
            $merged[] = [
                'id' => (int) $item['id'], 'item_type' => $item['item_type'], 'title' => $item['title'] ?? '',
                'notes' => $item['notes'] ?? '', 'duration_seconds' => $item['duration_seconds'] === null ? null : (int) $item['duration_seconds'],
                'bpm' => $item['bpm'] === null ? null : (int) $item['bpm'], 'beats_per_bar' => $item['beats_per_bar'] === null ? null : (int) $item['beats_per_bar'],
                'responsible' => $item['responsible'] ?? '', 'song_id' => null, 'key' => ''
            ];
            continue;
        }
        if ($songIndex < count($songs)) {
            $merged[] = $makeSong($songs[$songIndex++]);
        }
    }
    while ($songIndex < count($songs)) {
        $merged[] = $makeSong($songs[$songIndex++]);
    }
    return $merged;
}

function saveRunningOrder(PDO $db, int $serviceId, array $items): array
{
    $existingIds = $db->prepare('SELECT id FROM service_items WHERE service_id = ?');
    $existingIds->execute([$serviceId]);
    $validIds = array_map('intval', $existingIds->fetchAll(PDO::FETCH_COLUMN));
    $keepIds = [];
    $update = $db->prepare(
        'UPDATE service_items SET item_type = ?, position = ?, title = ?, notes = ?, duration_seconds = ?, bpm = ?, beats_per_bar = ?, responsible = ?, song_id = ?, song_key = ? WHERE id = ? AND service_id = ?'
    );
    $insert = $db->prepare(
        'INSERT INTO service_items (service_id, item_type, position, title, notes, duration_seconds, bpm, beats_per_bar, responsible, song_id, song_key)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (array_values($items) as $position => $item) {
        $id = $item['id'];
        if ($id) {
            if (!in_array($id, $validIds, true) || in_array($id, $keepIds, true)) {
                $db->rollBack();
                fail('invalid', 'Invalid or duplicate running-order item.');
            }
            $update->execute([$item['item_type'], $position, $item['title'], $item['notes'], $item['duration_seconds'], $item['bpm'] ?? null, $item['beats_per_bar'] ?? null, $item['responsible'], $item['song_id'], $item['key'], $id, $serviceId]);
        } else {
            $insert->execute([$serviceId, $item['item_type'], $position, $item['title'], $item['notes'], $item['duration_seconds'], $item['bpm'] ?? null, $item['beats_per_bar'] ?? null, $item['responsible'], $item['song_id'], $item['key']]);
            $id = (int) $db->lastInsertId();
        }
        $keepIds[] = $id;
    }
    if ($keepIds) {
        $placeholders = implode(',', array_fill(0, count($keepIds), '?'));
        $delete = $db->prepare("DELETE FROM service_items WHERE service_id = ? AND id NOT IN ($placeholders)");
        $delete->execute(array_merge([$serviceId], $keepIds));
    } else {
        $db->prepare('DELETE FROM service_items WHERE service_id = ?')->execute([$serviceId]);
    }
    $db->prepare('DELETE FROM service_songs WHERE service_id = ?')->execute([$serviceId]);
    $songInsert = $db->prepare('INSERT INTO service_songs (service_id, song_id, position, song_key) VALUES (?, ?, ?, ?)');
    $songPosition = 0;
    foreach (array_values($items) as $item) {
        if ($item['item_type'] === 'song' && $item['song_id']) {
            $songInsert->execute([$serviceId, $item['song_id'], $songPosition++, $item['key']]);
        }
    }
    return $keepIds;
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
            if (!$service['can_view_songs']) {
                $service['songs'] = [];
                $service['items'] = array_map(static fn ($item) => [
                    'item_type' => $item['item_type'], 'title' => $item['title'], 'notes' => $item['notes'],
                    'duration_seconds' => $item['duration_seconds'], 'responsible' => $item['responsible'],
                ], $service['items']);
            }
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
        if (($_GET['action'] ?? '') === 'annotations') {
            if (!annotationsReady($db)) respond(['ready' => false, 'annotations' => []]);
            $serviceId = filter_var($_GET['service'] ?? null, FILTER_VALIDATE_INT);
            $service = $serviceId ? loadService($db, (int) $serviceId) : null;
            if (!$service) fail('not_found', 'Service not found.', 404);
            $level = requireOrg($db, $user, (int) $service['org_id']);
            if (!canAccessPlans($db, $user, (int) $service['org_id'])) fail('forbidden', 'You do not have permission to view this plan.', 403);
            $rows = $db->prepare(
                'SELECT id, service_item_id, chart_revision, section_key, note, created_at, updated_at
                   FROM personal_chart_annotations
                  WHERE user_id = ? AND service_id = ? ORDER BY service_item_id, updated_at DESC'
            );
            $rows->execute([$user['id'], $service['id']]);
            respond(['annotations' => $rows->fetchAll()]);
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
            $service['can_use_worship_mode'] = canUseWorshipMode($db, $user, (int) $service['org_id']);
            $service['order_people'] = serviceOrderPeopleForService($db, (int) $service['org_id'], (int) $service['id'], $level, (int) $user['id']);
            $service['annotations'] = [];
            if (annotationsReady($db)) {
                $annotations = $db->prepare('SELECT id, service_item_id, chart_revision, section_key, note, updated_at FROM personal_chart_annotations WHERE user_id = ? AND service_id = ?');
                $annotations->execute([$user['id'], $service['id']]);
                $service['annotations'] = $annotations->fetchAll();
            }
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

    if (($input['action'] ?? '') === 'annotation_save') {
        if (!annotationsReady($db)) fail('migration_required', 'Run migration 027_personal_chart_annotations first.', 409);
        $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT);
        $itemId = filter_var($input['service_item_id'] ?? null, FILTER_VALIDATE_INT);
        $service = $serviceId ? loadService($db, (int) $serviceId) : null;
        if (!$service || !$itemId) fail('not_found', 'Song item not found.', 404);
        requireOrg($db, $user, (int) $service['org_id']);
        $item = $db->prepare('SELECT id, item_type, song_id FROM service_items WHERE id = ? AND service_id = ?');
        $item->execute([$itemId, $service['id']]);
        $itemRow = $item->fetch();
        if (!$itemRow || $itemRow['item_type'] !== 'song') fail('not_found', 'Song item not found.', 404);
        $note = trim((string) ($input['note'] ?? ''));
        if (mb_strlen($note) > 4000) fail('invalid', 'Keep the note under 4000 characters.');
        $section = trim((string) ($input['section_key'] ?? ''));
        if (mb_strlen($section) > 200) fail('invalid', 'Invalid section.');
        $chartRevision = trim((string) ($input['chart_revision'] ?? ''));
        if ($chartRevision === '') $chartRevision = (string) $service['plan_revision'] . ':' . $itemRow['song_id'];
        $now = (string) $db->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
        $db->prepare(
            'INSERT INTO personal_chart_annotations (user_id, service_id, service_item_id, chart_revision, section_key, note, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE chart_revision = VALUES(chart_revision), section_key = VALUES(section_key), note = VALUES(note), updated_at = VALUES(updated_at)'
        )->execute([$user['id'], $service['id'], $itemId, $chartRevision, $section, $note, $now, $now]);
        respond(['ok' => true]);
    }
    if (($input['action'] ?? '') === 'annotation_delete') {
        if (!annotationsReady($db)) fail('migration_required', 'Run migration 027_personal_chart_annotations first.', 409);
        $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT);
        $itemId = filter_var($input['service_item_id'] ?? null, FILTER_VALIDATE_INT);
        $delete = $db->prepare('DELETE FROM personal_chart_annotations WHERE user_id = ? AND service_id = ? AND service_item_id = ?');
        $delete->execute([$user['id'], $serviceId, $itemId]);
        respond(['ok' => true]);
    }

    if ($method === 'POST') {
        $orgId = (int) filter_var($input['org'] ?? 0, FILTER_VALIDATE_INT);
        requireOrg($db, $user, $orgId, 'admin');
        [$title, $date, $notes, $songs] = readServiceInput($input);
        $db->beginTransaction();
        $db->prepare('INSERT INTO services (org_id, title, service_date, notes, owner_id) VALUES (?, ?, ?, ?, ?)')->execute([$orgId, $title, $date, $notes, $user['id']]);
        $id = (int) $db->lastInsertId();
        saveServiceSongs($db, $id, $songs);
        if (runningOrderReady($db)) {
            $items = readRunningOrder($input);
            if ($items === null) {
                $items = [];
                foreach ($songs as $position => [$songId, $key]) {
                    $items[] = ['id' => null, 'item_type' => 'song', 'title' => '', 'notes' => '', 'duration_seconds' => null, 'responsible' => '', 'song_id' => $songId, 'key' => $key];
                }
            }
            saveRunningOrder($db, $id, $items);
        }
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
        $db->beginTransaction();
        $db->prepare('SELECT id FROM services WHERE id = ? FOR UPDATE')->execute([$id]);
        $service = loadService($db, (int) $id);
        if (!$service) {
            $db->rollBack();
            fail('not_found', 'Service not found.', 404);
        }
        if ($service['order_conflict']) {
            $db->rollBack();
            fail('order_conflict', 'This service has inconsistent song and order records. Repair the records before saving.', 409);
        }
        $manageService = orgLevelAtLeast($level, 'admin');
        if (!$manageService) {
            foreach (['title', 'service_date', 'notes'] as $field) {
                if (array_key_exists($field, $input) && $input[$field] !== $service[$field]) {
                    $db->rollBack();
                    fail('forbidden', 'Song planners can change songs and planned keys only.', 403);
                }
            }
        }
        [$title, $date, $notes, $songs] = readServiceInput($manageService ? $input : array_replace($service, $input));
        if (runningOrderReady($db) && array_key_exists('plan_revision', $input)) {
            $expected = filter_var($input['plan_revision'], FILTER_VALIDATE_INT);
            $currentRevision = (int) $db->query("SELECT plan_revision FROM services WHERE id = " . (int) $id)->fetchColumn();
            if ($expected === false || (int) $expected !== $currentRevision) {
                $db->rollBack();
                fail('conflict', 'This plan changed in another tab. Refresh before saving.', 409);
            }
        }
        if ($manageService) $db->prepare('UPDATE services SET title = ?, service_date = ?, notes = ? WHERE id = ?')->execute([$title, $date, $notes, $id]);
        if (runningOrderReady($db)) {
            $items = readRunningOrder($input);
            if ($items === null) {
                $items = mergeLegacySongs($service['items'], $songs);
            } elseif (!$manageService) {
                $protected = array_values(array_filter($service['items'], static fn ($item) => $item['item_type'] !== 'song'));
                $incomingProtected = array_values(array_filter($items, static fn ($item) => $item['item_type'] !== 'song'));
                if (count($protected) !== count($incomingProtected)) {
                    $db->rollBack();
                    fail('forbidden', 'Song planners cannot change or remove running-order items.', 403);
                }
                foreach ($protected as $index => $item) {
                    $incoming = $incomingProtected[$index];
                    if ($incoming['id'] !== (int) $item['id'] || $incoming['item_type'] !== $item['item_type']
                        || $incoming['title'] !== $item['title'] || $incoming['notes'] !== $item['notes']
                        || (int) ($incoming['duration_seconds'] ?? 0) !== (int) ($item['duration_seconds'] ?? 0)
                        || (int) ($incoming['bpm'] ?? 0) !== (int) ($item['bpm'] ?? 0)
                        || (int) ($incoming['beats_per_bar'] ?? 0) !== (int) ($item['beats_per_bar'] ?? 0)
                        || $incoming['responsible'] !== $item['responsible']) {
                        $db->rollBack();
                        fail('forbidden', 'Song planners cannot change or remove running-order items.', 403);
                    }
                }
            }
            $itemIds = saveRunningOrder($db, (int) $id, $items);
        } else {
            saveServiceSongs($db, (int) $id, $songs);
        }
        if (runningOrderReady($db)) {
            $db->prepare('UPDATE services SET plan_revision = plan_revision + 1 WHERE id = ?')->execute([$id]);
        }
        $revision = runningOrderReady($db) ? (int) $db->query("SELECT plan_revision FROM services WHERE id = " . (int) $id)->fetchColumn() : null;
        $db->commit();
        respond(['ok' => true, 'plan_revision' => $revision, 'item_ids' => $itemIds ?? null]);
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
