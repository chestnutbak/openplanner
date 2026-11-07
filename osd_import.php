<?php
declare(strict_types=1);

// Search opensongdatabase and import (or refresh) read-only copies of its songs. Schedulers and above of any team may import.
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/orgs.php';
require __DIR__ . '/lib/osd_client.php';

try {
    $db = db();
    $user = requireUser();
    session_write_close();
    $allowed = $db->prepare("SELECT COUNT(*) FROM org_members WHERE user_id = ? AND level IN ('scheduler', 'admin', 'owner')");
    $allowed->execute([$user['id']]);
    if ((int) $allowed->fetchColumn() === 0) {
        fail('forbidden', 'You do not have permission to do that.', 403);
    }

    $action = (string) ($_GET['action'] ?? '');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    try {
        if ($method === 'GET' && $action === 'search') {
            $query = trim((string) ($_GET['q'] ?? ''));
            if ($query === '' || mb_strlen($query) > 100) {
                respond(['songs' => []]);
            }
            $songs = osdSearch($query);
            $local = $db->prepare('SELECT source_song_id, id FROM songs WHERE source_origin = ? AND source_song_id = ?');
            foreach ($songs as &$song) {
                $local->execute([osdOrigin(), $song['source_song_id']]);
                $song['local_id'] = ($id = $local->fetchColumn()) === false ? null : (int) $id;
            }
            unset($song);
            respond(['songs' => $songs]);
        }
        if ($method === 'POST' && in_array($action, ['import', 'refresh'], true)) {
            requireCsrf();
            $input = jsonBody();
            $sourceId = filter_var($input['source_song_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$sourceId) {
                fail('invalid', 'Choose a song to import.');
            }
            respond(['song' => osdImportSong($db, $sourceId, (int) $user['id'])]);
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
