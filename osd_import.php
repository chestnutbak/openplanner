<?php
declare(strict_types=1);

// Search opensongdatabase and import (or refresh) read-only copies of its songs. Schedulers and above of any team may import.
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/orgs.php';
require __DIR__ . '/lib/osd_client.php';

try {
    $db = db();
    $user = requireUser();
    requireSongAccess($user);
    session_write_close();
    // Site admins and editors manage the shared library; organization schedulers and above may also import.
    $allowed = in_array($user['role'], ['admin', 'editor'], true);
    if (!$allowed) {
        $member = $db->prepare("SELECT COUNT(*) FROM org_members WHERE user_id = ? AND level IN ('scheduler', 'admin', 'owner')");
        $member->execute([$user['id']]);
        $allowed = (int) $member->fetchColumn() > 0;
    }
    if (!$allowed) {
        fail('forbidden', 'You do not have permission to do that.', 403);
    }

    $action = (string) ($_GET['action'] ?? '');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    // Titles and preview charts follow the planner's selected song/interface languages, like the local library API.
    $wantedLangs = normalizeLangList((string) ($_GET['langs'] ?? ''));
    $uiLang = validLang((string) ($_GET['ui'] ?? '')) ? (string) $_GET['ui'] : '';
    try {
        if ($method === 'GET' && $action === 'search') {
            $query = trim((string) ($_GET['q'] ?? ''));
            if ($query === '' || mb_strlen($query) > 100) {
                respond(['songs' => []]);
            }
            $songs = osdSearch($query, 20, $wantedLangs, $uiLang);
            $local = $db->prepare('SELECT source_song_id, id FROM songs WHERE source_origin = ? AND source_song_id = ?');
            foreach ($songs as &$song) {
                $local->execute([osdOrigin(), $song['source_song_id']]);
                $song['local_id'] = ($id = $local->fetchColumn()) === false ? null : (int) $id;
            }
            unset($song);
            respond(['songs' => $songs]);
        }
        if ($method === 'GET' && $action === 'preview') {
            if (!$wantedLangs) {
                fail('invalid', 'Choose one or two song languages.', 422);
            }
            $sourceId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$sourceId) {
                fail('invalid', 'Choose a song to preview.', 422);
            }
            $data = osdGet(['id' => $sourceId]);
            if (!is_array($data['song'] ?? null) || (int) ($data['song']['id'] ?? 0) !== $sourceId) {
                throw new UnexpectedValueException('Unexpected response from opensongdatabase.');
            }
            // Read-only look at the cleaned source song; nothing is stored until the import action runs.
            // Charts are shown in the planner's selected song languages, like the local song pages.
            $clean = osdCleanSong($data['song'], $wantedLangs);
            $versions = $clean['versions'];
            respond(['song' => [
                'source_song_id' => $sourceId,
                'title' => displayTitle($versions, $wantedLangs) ?: $clean['title'],
                'artist' => $clean['artist'], 'original_key' => $clean['original_key'],
                'versions' => array_map(static fn ($v) => ['title' => $v['title'], 'lyrics' => $v['lyrics']], $versions),
            ]]);
        }
        if ($method === 'POST' && in_array($action, ['import', 'refresh'], true)) {
            requireCsrf();
            $input = jsonBody();
            $importLangs = normalizeLangList($input['langs'] ?? []);
            if (!$importLangs) {
                fail('invalid', 'Choose one or two song languages.', 422);
            }
            $sourceId = filter_var($input['source_song_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$sourceId) {
                fail('invalid', 'Choose a song to import.');
            }
            respond(['song' => osdImportSong($db, $sourceId, (int) $user['id'], $importLangs)]);
        }
    } catch (PDOException $error) {
        throw $error;
    } catch (OutOfBoundsException | UnexpectedValueException $error) {
        fail('source', $error->getMessage(), 422);
    } catch (RuntimeException $error) {
        error_log($error->getMessage());
        fail('source_unavailable', 'opensongdatabase is not available right now. Try again later.', 502);
    }
    fail('not_found', 'Unknown action.', 404);
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log($error->__toString());
    fail('server', 'The database is unavailable. Check the MySQL service, schema, credentials, and PDO MySQL extension.', 500);
}
