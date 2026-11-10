<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/songs.php';
require_once __DIR__ . '/lib/languages.php';
require_once __DIR__ . '/lib/song_search.php';
require_once __DIR__ . '/lib/song_edit.php';

// Titles and available languages for a set of list rows.
function attachVersionInfo(PDO $db, array $rows, array $langs, string $uiLang = ''): array
{
    if (!$rows) {
        return $rows;
    }
    $ids = implode(',', array_map('intval', array_column($rows, 'id')));
    $byId = [];
    $withLyrics = [];
    foreach ($db->query("SELECT song_id, lang, title, lyrics <> '' AS has_lyrics FROM song_versions WHERE song_id IN ($ids)")->fetchAll() as $v) {
        $byId[(int) $v['song_id']][$v['lang']] = $v['title'];
        if ((int) $v['has_lyrics']) {
            $withLyrics[(int) $v['song_id']][$v['lang']] = true;
        }
    }
    foreach ($rows as &$row) {
        $row['display_number'] = songDisplayNumber($row);
        $titles = $byId[(int) $row['id']] ?? [];
        $row['titles'] = (object) $titles;
        $row['langs'] = array_values(array_filter(array_keys(songLanguages()), static fn ($code) => isset($withLyrics[(int) $row['id']][$code])));
        // The title follows the interface language, then the chosen song languages, then any other.
        $row['display_title'] = displayTitle(array_map(static fn ($t) => ['title' => $t], $titles), array_merge($uiLang !== '' ? [$uiLang] : [], $langs)) ?: $row['display_title'];
        $row['alt_title'] = '';
        foreach ($langs as $code) {
            if (($titles[$code] ?? '') !== '' && $titles[$code] !== $row['display_title']) {
                $row['alt_title'] = $titles[$code];
                break;
            }
        }
    }
    unset($row);
    return $rows;
}

// Library reads require sign-in; responses are identical for every member, so browsers may privately cache them briefly and answer repeats with 304.
function respondCached(array $data, int $maxAge): never
{
    $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $etag = '"' . md5($body) . '"';
    header('Content-Type: application/json; charset=utf-8');
    header("Cache-Control: private, max-age=$maxAge, stale-while-revalidate=120");
    header('ETag: ' . $etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }
    echo $body;
    exit;
}

try {
    $db = db();
    $user = requireUser();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET' && isset($_GET['id'])) {
        if (!canAccessSong($db, $user, (int) $_GET['id'])) fail('forbidden', 'Song access is limited to song-enabled teams or songs in your organization plans.', 403);
    } else {
        requireSongAccess($user);
    }
    $wantedLangs = normalizeLangList($_GET['langs'] ?? ($_GET['lang'] ?? ''));
    $uiLang = validLang((string) ($_GET['ui'] ?? '')) ? (string) $_GET['ui'] : '';

    if ($method === 'GET') {
        session_write_close();
        if (isset($_GET['id'])) {
            $songId = filter_var($_GET['id'], FILTER_VALIDATE_INT);
            $localEdited = localSongEditsReady($db) ? 'local_edited_at' : 'NULL AS local_edited_at';
            $statement = $db->prepare("SELECT id, source_song_id, song_number, title, artist, release_date, writers, translator, original_key, $localEdited FROM songs WHERE id = ?");
            $statement->execute([$songId ?: 0]);
            $song = $statement->fetch();
            if (!$song) {
                fail('not_found', 'Song not found.', 404);
            }
            $versions = loadVersions($db, (int) $song['id']);
            $song['display_number'] = songDisplayNumber($song);
            $song['is_custom'] = $song['source_song_id'] === null;
            $song['edit_hash'] = localSongHash($song, $versions);
            $shown = resolveLangs($versions, $wantedLangs);
            $song['versions'] = $versions;
            $song['langs'] = array_keys($versions);
            $song['shown_langs'] = $shown;
            $song['display_title'] = displayTitle($versions, array_merge($uiLang !== '' ? [$uiLang] : [], $shown));
            $lineGroups = [];
            $song['lyrics'] = combinedLyrics($versions, $shown, $lineGroups);
            $song['lyric_line_groups'] = $lineGroups;
            $song['files'] = [];
            $song['audio'] = [];
            respondCached(['song' => $song], 10);
        }

        // Lists never include lyrics; a song is fetched by id when opened. Titles sort in the user's first language.
        $total = (int) $db->query('SELECT COUNT(*) FROM songs')->fetchColumn();
        $first = $wantedLangs[0] ?? '';
        $second = $wantedLangs[1] ?? '';
        $numberColumns = 's.song_number, s.source_song_id, ';
        $columns = "s.id, $numberColumns s.title, s.artist, s.original_key, COALESCE(NULLIF(v1.title, ''), NULLIF(v2.title, ''), NULLIF(s.title, '')) AS display_title";
        $from = 'FROM songs s LEFT JOIN song_versions v1 ON v1.song_id = s.id AND v1.lang = :first LEFT JOIN song_versions v2 ON v2.song_id = s.id AND v2.lang = :second';
        if (isset($_GET['recent'])) {
            $limit = max(1, min(50, (int) $_GET['recent']));
            $statement = $db->prepare("SELECT $columns $from ORDER BY s.created_at DESC, s.id DESC LIMIT $limit");
            $statement->execute(['first' => $first, 'second' => $second]);
            respondCached(['songs' => attachVersionInfo($db, $statement->fetchAll(), $wantedLangs, $uiLang), 'total' => $total], 20);
        }

        $query = trim((string) ($_GET['q'] ?? ''));
        // Paged: the browser loads `limit` rows at a time (infinite scroll). Without `limit`, the first 2000 matches are returned.
        $limit = isset($_GET['limit']) ? max(1, min(100, (int) $_GET['limit'])) : 2000;
        $offset = max(0, min(100000, (int) ($_GET['offset'] ?? 0)));
        $uiJoin = '';
        $params = ['first' => $first, 'second' => $second];
        $sortTitle = 'display_title';
        if ($uiLang !== '' && $uiLang !== $first && $uiLang !== $second) {
            $uiJoin = ' LEFT JOIN song_versions vu ON vu.song_id = s.id AND vu.lang = :ui';
            $params['ui'] = $uiLang;
        }
        if ($uiJoin !== '') {
            $columns = "s.id, $numberColumns s.title, s.artist, s.original_key, COALESCE(NULLIF(vu.title, ''), NULLIF(v1.title, ''), NULLIF(v2.title, ''), NULLIF(s.title, '')) AS display_title";
        } elseif ($uiLang !== '' && $uiLang === $second) {
            $columns = "s.id, $numberColumns s.title, s.artist, s.original_key, COALESCE(NULLIF(v2.title, ''), NULLIF(v1.title, ''), NULLIF(s.title, '')) AS display_title";
        }
        // Advanced search: `in` picks where the text is looked for (title = titles and artist, credits = writers and translator, lyrics = chart text without chords);
        // `key` and `has` (a song language that has a chart) narrow the result further.
        $scopes = array_intersect(array_filter(explode(',', (string) ($_GET['in'] ?? 'title,credits,lyrics'))), ['title', 'credits', 'lyrics']) ?: ['title', 'credits'];
        $conditions = [];
        $likeParams = [];
        if ($query !== '') {
            $like = '%' . addcslashes($query, '\\%_') . '%';
            $parts = [];
            if (in_array('title', $scopes, true)) {
                $parts[] = 's.title LIKE :q1 OR s.artist LIKE :q2 OR EXISTS (SELECT 1 FROM song_versions x WHERE x.song_id = s.id AND x.title LIKE :q5)
                    OR EXISTS (SELECT 1 FROM song_aliases a WHERE a.song_id = s.id AND a.title LIKE :q7)';
                $likeParams += ['q1' => $like, 'q2' => $like, 'q5' => $like, 'q7' => $like];
            }
            if (in_array('credits', $scopes, true)) {
                $parts[] = 's.writers LIKE :q3 OR s.translator LIKE :q4';
                $likeParams += ['q3' => $like, 'q4' => $like];
            }
            if (in_array('lyrics', $scopes, true) && mb_strlen($query) >= 2) {
                $parts[] = "EXISTS (SELECT 1 FROM song_versions y WHERE y.song_id = s.id AND REGEXP_REPLACE(y.lyrics, :q6Pattern, '') LIKE :q6)";
                $likeParams['q6'] = $like;
                $likeParams['q6Pattern'] = '\\[[^\\]]*\\]|\\{[^}]*\\}';
            }
            $conditions[] = '(' . implode(' OR ', $parts ?: ['0 = 1']) . ')';
        }
        $keyFilter = trim((string) ($_GET['key'] ?? ''));
        if ($keyFilter !== '' && preg_match('/^[A-G][#b]?m?$/', $keyFilter)) {
            $conditions[] = 's.original_key = :key';
            $likeParams['key'] = $keyFilter;
        }
        $has = (string) ($_GET['has'] ?? '');
        if ($has !== '' && validLang($has)) {
            $conditions[] = "EXISTS (SELECT 1 FROM song_versions h WHERE h.song_id = s.id AND h.lang = :has AND h.lyrics <> '')";
            $likeParams['has'] = $has;
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $inner = "SELECT $columns $from$uiJoin$where";
        $fuzzy = false;
        if ($query !== '' && mb_strlen($query) >= 3 && mb_strlen($query) <= 60 && in_array('title', $scopes, true)) {
            $exact = $db->prepare("SELECT COUNT(*) FROM ($inner) exact_matches");
            $exact->execute($params + $likeParams);
            if ((int) $exact->fetchColumn() === 0) {
                $similar = songSearchSimilarIds($db, $query, $keyFilter, $has);
                if ($similar) {
                    $fuzzy = true;
                    $conditions[0] = 's.id IN (' . implode(',', $similar) . ')';
                    $likeParams = array_filter($likeParams, static fn ($key) => !str_starts_with($key, 'q'), ARRAY_FILTER_USE_KEY);
                    $inner = "SELECT $columns $from$uiJoin WHERE " . implode(' AND ', $conditions);
                }
            }
        }
        // Thai leading vowels (เ แ โ ใ ไ), quotes and brackets are ignored so a title files under its first real letter.
        $clean = 'REGEXP_REPLACE(TRIM(display_title), \'^[เ-ไ "\'\'()\\\\[\\\\].,!?/>»«-]+\', \'\')';
        $initial = "UPPER(LEFT($clean, 1))";
        $letter = mb_substr(trim((string) ($_GET['letter'] ?? '')), 0, 1);
        $filter = '';
        $filterParams = [];
        if ($letter !== '') {
            $filter = " WHERE $initial = :letter";
            $filterParams = ['letter' => $letter === '#' ? '' : mb_strtoupper($letter)];
        }
        $letters = null;
        if ($offset === 0) {
            // First letters come from the whole matching set in the database, not just the rows loaded so far.
            $lettersStatement = $db->prepare("SELECT $initial AS l, COUNT(*) AS n FROM ($inner) x GROUP BY l ORDER BY l");
            $lettersStatement->execute($params + $likeParams);
            $letters = array_map(static fn ($r) => ['letter' => (string) $r['l'], 'count' => (int) $r['n']], $lettersStatement->fetchAll());
        }
        $count = $db->prepare("SELECT COUNT(*) FROM ($inner) x$filter");
        $count->execute($params + $likeParams + $filterParams);
        $matched = (int) $count->fetchColumn();
        $statement = $db->prepare("SELECT x.*, $initial AS initial FROM ($inner) x$filter ORDER BY $clean ASC, id ASC LIMIT $limit OFFSET $offset");
        $statement->execute($params + $likeParams + $filterParams);
        $songs = attachVersionInfo($db, $statement->fetchAll(), $wantedLangs, $uiLang);
        $songs = songSearchFeedback($db, $songs, $query, $scopes, $fuzzy);
        $out = ['songs' => $songs, 'total' => $total, 'matched' => $matched, 'fuzzy' => $fuzzy, 'has_more' => $offset + count($songs) < $matched];
        if ($letters !== null) {
            $out['letters'] = $letters;
        }
        respondCached($out, 20);
    }

    if ($method === 'POST' || $method === 'PUT') {
        requireEditor();
        requireCsrf();
        $input = jsonBody();
        session_write_close();
        if (!localSongEditsReady($db)) fail('migration_required', 'Apply migration 008_local_song_edits in Admin > System before editing songs.', 409);
        $clean = localSongInput($input);
        if ($method === 'POST') {
            $db->beginTransaction();
            $db->prepare('INSERT INTO songs (title, artist, release_date, writers, translator, original_key, local_edited_at) VALUES (?, ?, ?, ?, ?, ?, NOW())')
                ->execute([$clean['title'], $clean['artist'], $clean['release_date'], $clean['writers'], $clean['translator'], $clean['original_key']]);
            $id = (int) $db->lastInsertId();
            saveVersions($db, $id, $clean['versions']);
            $db->commit();
            respond(['ok' => true, 'id' => $id, 'display_number' => 'C-' . $id], 201);
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) fail('invalid', 'Choose a song to edit.');
        $expected = $input['expected_hash'] ?? null;
        if (!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/', $expected)) fail('invalid', 'Reload the song before editing.');
        $db->beginTransaction();
        $find = $db->prepare('SELECT * FROM songs WHERE id = ? FOR UPDATE');
        $find->execute([$id]);
        $song = $find->fetch();
        if (!$song) {
            $db->rollBack();
            fail('not_found', 'Song not found.', 404);
        }
        if (!hash_equals(localSongHash($song, loadVersions($db, (int) $id)), $expected)) {
            $db->rollBack();
            fail('conflict', 'This song changed while you were editing. Reload it before saving again.', 409);
        }
        $db->prepare('UPDATE songs SET title = ?, artist = ?, release_date = ?, writers = ?, translator = ?, original_key = ?, local_edited_at = NOW() WHERE id = ?')
            ->execute([$clean['title'], $clean['artist'], $clean['release_date'], $clean['writers'], $clean['translator'], $clean['original_key'], $id]);
        saveVersions($db, (int) $id, $clean['versions']);
        $db->commit();
        respond(['ok' => true, 'id' => (int) $id]);
    }
    if ($method === 'DELETE') {
        requireEditor();
        requireCsrf();
        $input = jsonBody();
        session_write_close();
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) fail('invalid', 'Choose a custom song.');
        $db->beginTransaction();
        $find = $db->prepare('SELECT source_song_id FROM songs WHERE id = ? FOR UPDATE');
        $find->execute([$id]);
        $song = $find->fetch();
        if (!$song) {
            $db->rollBack();
            fail('not_found', 'Song not found.', 404);
        }
        if ($song['source_song_id'] !== null) {
            $db->rollBack();
            fail('forbidden', 'Only custom songs can be deleted here.', 403);
        }
        $used = $db->prepare('SELECT COUNT(*) FROM service_songs WHERE song_id = ?');
        $used->execute([$id]);
        if ((int) $used->fetchColumn() > 0) {
            $db->rollBack();
            fail('in_use', 'Remove this custom song from service plans before deleting it.', 409);
        }
        $db->prepare('DELETE FROM songs WHERE id = ?')->execute([$id]);
        $db->commit();
        respond(['ok' => true]);
    }
    header('Allow: GET, POST, PUT, DELETE');
    fail('method', 'Method not allowed.', 405);
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log($error->__toString());
    fail('server', 'The database is unavailable. Check the MySQL service, schema, credentials, and PDO MySQL extension.', 500);
}
