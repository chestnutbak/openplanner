<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/monitoring.php';
require_once __DIR__ . '/version.php';

register_shutdown_function(static function (): void {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        recordOperationalAlert('php', 'fatal_error');
    }
});

const DUMMY_HASH = '$2y$10$VW5wUxQ9HzIUxFkmVROCj..fUs.EaNL7SwLeX1U.y9TM1f1gsOCQ.';
const LOGIN_WINDOW_SECONDS = 900;
const LOGIN_LIMIT_PER_USER = 5;
const LOGIN_LIMIT_PER_IP = 30;

function config(): array
{
    static $config;
    return $config ??= require __DIR__ . '/../config.php';
}

require_once __DIR__ . '/update_maintenance.php';
enterApplicationGate();

function publicRegistrationEnabled(): bool
{
    return (config()['public_registration'] ?? false) === true;
}

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $config = config();
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $config['host'], $config['port'], $config['database']);
    return $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $code, string $message, int $status = 422): never
{
    if ($status >= 500) {
        recordOperationalAlert('http', 'status_' . $status);
    }
    respond(['error' => $message, 'code' => $code], $status);
}

function jsonBody(): array
{
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        fail('bad_request', 'Invalid JSON request body.', 400);
    }
    return $input;
}

function teamSongAccessReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teams' AND COLUMN_NAME = 'song_access'")->fetchColumn() === 1;
}

function canAccessSongs(PDO $db, array $user, ?int $orgId = null): bool
{
    if (in_array($user['role'], ['admin', 'editor'], true)) return true;
    $args = [$user['id']];
    $scope = '';
    if ($orgId !== null) { $scope = ' AND m.org_id = ?'; $args[] = $orgId; }
    $members = $db->prepare("SELECT m.org_id, m.level FROM org_members m WHERE m.user_id = ? $scope");
    $members->execute($args);
    $members = $members->fetchAll();
    if (!$members) return $orgId === null;
    foreach ($members as $member) {
        if (in_array($member['level'], ['viewer', 'song_plan', 'admin', 'owner'], true)) return true;
    }
    if (!teamSongAccessReady($db)) return false;
    $statement = $db->prepare(
        "SELECT COUNT(*) FROM org_members m
         JOIN people p ON p.org_id = m.org_id AND p.user_id = m.user_id AND p.active = 1
         JOIN person_positions pp ON pp.person_id = p.id
         JOIN positions po ON po.id = pp.position_id
         JOIN teams t ON t.id = po.team_id AND t.org_id = m.org_id
         WHERE m.user_id = ? AND m.level <> 'viewer' AND t.song_access = 1 $scope"
    );
    $statement->execute($args);
    return (int) $statement->fetchColumn() > 0;
}

function requireSongAccess(array $user, ?int $orgId = null): void
{
    if (!canAccessSongs(db(), $user, $orgId)) fail('forbidden', 'Song access is limited to song-enabled teams.', 403);
}

function canAccessPlans(PDO $db, array $user, ?int $orgId = null): bool
{
    if (canAccessSongs($db, $user, $orgId)) return true;
    $statement = $db->prepare("SELECT COUNT(*) FROM org_members WHERE user_id = ? AND level = 'viewer'" . ($orgId === null ? '' : ' AND org_id = ?'));
    $statement->execute($orgId === null ? [$user['id']] : [$user['id'], $orgId]);
    return (int) $statement->fetchColumn() > 0;
}

function worshipModeReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teams' AND COLUMN_NAME = 'worship_mode_access'")->fetchColumn() === 1;
}

function canUseWorshipMode(PDO $db, array $user, ?int $orgId = null): bool
{
    if (!worshipModeReady($db)) return false;
    $args = [$user['id']];
    $scope = '';
    if ($orgId !== null) { $scope = ' AND m.org_id = ?'; $args[] = $orgId; }
    $statement = $db->prepare(
        "SELECT COUNT(*) FROM org_members m
         JOIN people p ON p.org_id = m.org_id AND p.user_id = m.user_id AND p.active = 1
         JOIN person_positions pp ON pp.person_id = p.id
         JOIN positions po ON po.id = pp.position_id
         JOIN teams t ON t.id = po.team_id AND t.org_id = m.org_id
         WHERE m.user_id = ? AND m.level <> 'viewer' AND t.worship_mode_access = 1 $scope"
    );
    $statement->execute($args);
    return (int) $statement->fetchColumn() > 0;
}

function canAccessSong(PDO $db, array $user, int $songId): bool
{
    if (canAccessSongs($db, $user)) return true;
    $statement = $db->prepare("SELECT COUNT(*) FROM service_songs ss JOIN services s ON s.id = ss.service_id JOIN org_members m ON m.org_id = s.org_id WHERE ss.song_id = ? AND m.user_id = ? AND m.level = 'viewer'");
    $statement->execute([$songId, $user['id']]);
    return (int) $statement->fetchColumn() > 0;
}

function requirePageSongAccess(?int $orgId = null): void
{
    $user = requirePageUser();
    if (!canAccessSongs(db(), $user, $orgId)) { header('Location: team', true, 302); exit; }
}

// Prefer configured Redis; otherwise migration 016 keeps sessions outside deployment files.
function configureSessionStore(): void
{
    $dsn = (string) (config()['session']['redis'] ?? '');
    if ($dsn !== '' && extension_loaded('redis')) {
        $parts = parse_url($dsn);
        if (!$parts || empty($parts['host'])) {
            throw new RuntimeException('Invalid Redis session configuration.');
        }
        $socket = @fsockopen($parts['host'], (int) ($parts['port'] ?? 6379), $errno, $errstr, 0.25);
        if ($socket) {
            fclose($socket);
            ini_set('session.save_handler', 'redis');
            ini_set('session.save_path', $dsn);
            return;
        }
        error_log('Redis session store unreachable: ' . $errstr);
    }
    $database = db();
    $ready = (int) $database->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_sessions'")->fetchColumn() === 1;
    if ($ready) {
        require_once __DIR__ . '/sessions.php';
        session_set_save_handler(new DatabaseSessionHandler($database, SESSION_APP_SECONDS), true);
    } else {
        error_log('Apply migration 016 for deployment-persistent sessions; using the existing PHP session store.');
    }
}

const SESSION_APP_SECONDS = 30 * 86400;
const SESSION_BROWSER_SECONDS = 4 * 3600;

function renewAppSessionCookie(): void
{
    if (empty($_SESSION['app_session'])) return;
    $params = session_get_cookie_params();
    unset($params['lifetime']);
    setcookie(session_name(), session_id(), ['expires' => time() + SESSION_APP_SECONDS] + $params);
}

function regenerateSessionId(): void
{
    session_regenerate_id(true);
    renewAppSessionCookie();
}

function startSession(bool $touch = true): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    // The store keeps sessions for the longest lifetime; the shorter browser idle limit is enforced below.
    $isApp = ($_COOKIE['wl_app'] ?? '') === '1' || ($_GET['source'] ?? '') === 'pwa';
    ini_set('session.gc_maxlifetime', (string) SESSION_APP_SECONDS);
    ini_set('session.use_strict_mode', '1');
    configureSessionStore();
    session_name('wsid');
    session_set_cookie_params(['lifetime' => $isApp ? SESSION_APP_SECONDS : 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    $now = time();
    $isApp = $isApp || !empty($_SESSION['app_session']);
    $limit = $isApp ? SESSION_APP_SECONDS : SESSION_BROWSER_SECONDS;
    if (isset($_SESSION['last_seen']) && $now - (int) $_SESSION['last_seen'] > $limit) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    if ($touch) {
        $_SESSION['last_seen'] = $now;
    }
    if ($isApp) {
        $_SESSION['app_session'] = true;
        if ($touch) renewAppSessionCookie();
    }
}

function csrfToken(): string
{
    startSession();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function requireCsrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($sent) || $sent === '' || !hash_equals(csrfToken(), $sent)) {
        fail('csrf', 'Your session expired. Reload the page and try again.', 403);
    }
}

function currentUser(): ?array
{
    static $loaded = false, $user = null;
    if ($loaded) {
        return $user;
    }
    $loaded = true;
    startSession();
    $id = $_SESSION['uid'] ?? null;
    if (!$id) {
        return null;
    }
    $statement = db()->prepare('SELECT * FROM users WHERE id = ?');
    $statement->execute([$id]);
    $row = $statement->fetch();
    if (!$row || !(int) $row['active'] || (int) ($row['session_version'] ?? 0) !== (int) ($_SESSION['sv'] ?? 0)) {
        unset($_SESSION['uid']);
        return null;
    }
    return $user = publicUser($row);
}

// Signs the user out on other devices after a password or 2FA change; the current session stays valid.
function endOtherSessions(int $userId): void
{
    try {
        db()->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')->execute([$userId]);
        if ((int) ($_SESSION['uid'] ?? 0) === $userId) {
            $version = db()->prepare('SELECT session_version FROM users WHERE id = ?');
            $version->execute([$userId]);
            $_SESSION['sv'] = (int) $version->fetchColumn();
        }
    } catch (Throwable $error) {
        error_log($error->__toString()); // column missing until migration 019 has run
    }
}

function publicUser(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'username' => $row['username'],
        'display_name' => $row['display_name'],
        'role' => $row['role'],
        'totp_enabled' => (bool) $row['totp_enabled'],
    ];
}

function requireUser(): array
{
    $user = currentUser();
    if (!$user) {
        fail('unauthorized', 'Please sign in to continue.', 401);
    }
    return $user;
}

// HTML pages are for signed-in members only; retain the requested page for after sign-in.
function requirePageUser(): array
{
    header('Cache-Control: no-store');
    $user = currentUser();
    if (!$user) {
        header('Cache-Control: no-store');
        $requested = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        header('Location: login?return_to=' . rawurlencode($requested), true, 302);
        exit;
    }
    return $user;
}

function requireEditor(): array
{
    $user = requireUser();
    if (!in_array($user['role'], ['admin', 'editor'], true)) {
        fail('forbidden', 'You do not have permission to do that.', 403);
    }
    return $user;
}

function requireAdmin(): array
{
    $user = requireUser();
    if ($user['role'] !== 'admin') {
        fail('forbidden', 'You do not have permission to do that.', 403);
    }
    return $user;
}

function clientIp(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function loginBlocked(string $username): bool
{
    $db = db();
    $db->exec('DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)');
    $since = date('Y-m-d H:i:s', time() - LOGIN_WINDOW_SECONDS);
    $byUser = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE scope = ? AND created_at >= ?');
    $byUser->execute(['u:' . $username, $since]);
    $byIp = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at >= ?');
    $byIp->execute([clientIp(), $since]);
    return (int) $byUser->fetchColumn() >= LOGIN_LIMIT_PER_USER || (int) $byIp->fetchColumn() >= LOGIN_LIMIT_PER_IP;
}

function recordLoginFailure(string $username): void
{
    db()->prepare('INSERT INTO login_attempts (scope, ip) VALUES (?, ?)')->execute(['u:' . $username, clientIp()]);
}

function clearLoginFailures(string $username): void
{
    db()->prepare('DELETE FROM login_attempts WHERE scope = ?')->execute(['u:' . $username]);
}
