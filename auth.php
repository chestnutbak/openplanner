<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/antispam.php';
require __DIR__ . '/lib/totp.php';
require __DIR__ . '/lib/migrations.php';
require_once __DIR__ . '/lib/languages.php';
require_once __DIR__ . '/lib/orgs.php';

const ISSUER = 'OpenPlanner';

function nashvilleNumbersReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'enable_nashville'")->fetchColumn() === 1;
}

function userRow(string $username): ?array
{
    $statement = db()->prepare('SELECT * FROM users WHERE username = ?');
    $statement->execute([$username]);
    return $statement->fetch() ?: null;
}

function completeLogin(array $row): array
{
    regenerateSessionId();
    unset($_SESSION['pending_uid'], $_SESSION['pending_at']);
    $_SESSION['uid'] = (int) $row['id'];
    $_SESSION['sv'] = (int) ($row['session_version'] ?? 0);
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$row['id']]);
    clearLoginFailures($row['username']);
    return publicUser($row);
}

function siteRoles(PDO $db): array
{
    $check = (string) $db->query("SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'users_role_chk'")->fetchColumn();
    return preg_match_all("/'(\w+)'/", $check, $m) ? $m[1] : ['admin', 'editor', 'planner', 'org_admin'];
}

function validPassword(string $password): bool
{
    $common = ['password', 'password1', 'password12', 'password123', '1234567890', '0123456789', '12345678910', 'qwertyuiop', 'qwerty12345', 'iloveyou12', 'worshipinth', 'letmein1234', 'welcome1234', 'admin12345', 'changeme123'];
    return strlen($password) >= 10 && strlen($password) <= 200 && !in_array(strtolower($password), $common, true) && count_chars($password, 3) !== substr(count_chars($password, 3), 0, 1);
}

function validUsername(string $username): bool
{
    return (bool) preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username);
}

function userById(int $id): ?array
{
    $statement = db()->prepare('SELECT * FROM users WHERE id = ?');
    $statement->execute([$id]);
    return $statement->fetch() ?: null;
}

function saveRecoveryCodes(int $userId): array
{
    $db = db();
    $db->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$userId]);
    $codes = newRecoveryCodes();
    $insert = $db->prepare('INSERT INTO recovery_codes (user_id, code_hash) VALUES (?, ?)');
    foreach ($codes as $code) {
        $insert->execute([$userId, hashRecoveryCode($code)]);
    }
    return $codes;
}

function activeAdminCount(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1")->fetchColumn();
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string) ($_GET['action'] ?? '');

    if ($method === 'GET' && $action === 'session') {
        // Background checks must not keep an otherwise idle session alive.
        startSession(false);
        respond(['signed_in' => currentUser() !== null, 'version' => applicationVersion()]);
    }

    if ($method === 'GET' && $action === 'me') {
        $needsSetup = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
        $user = currentUser();
        $prefs = null;
        if ($user) {
            try {
                $nashvilleReady = nashvilleNumbersReady(db());
                $nashvilleField = $nashvilleReady ? 'enable_nashville' : '0 AS enable_nashville';
                $q = db()->prepare("SELECT ui_lang, content_langs, $nashvilleField FROM users WHERE id = ?");
                $q->execute([$user['id']]);
                $r = $q->fetch();
                $prefs = ['ui_lang' => validUiLang((string) ($r['ui_lang'] ?? '')) ? $r['ui_lang'] : null, 'content_langs' => normalizeLangList((string) ($r['content_langs'] ?? '')), 'enable_nashville' => (bool) ($r['enable_nashville'] ?? false), 'nashville_available' => $nashvilleReady];
            } catch (Throwable) {
                $prefs = null;
            }
        }
        markFormSeen();
        respond(['user' => $user, 'can_access_songs' => $user ? canAccessSongs(db(), $user) : false, 'prefs' => $prefs, 'csrf' => csrfToken(), 'needs_setup' => $needsSetup, 'captcha' => captchaPublic()]);
    }
    if ($method !== 'POST') {
        fail('method', 'Method not allowed.', 405);
    }
    requireCsrf();
    $input = jsonBody();

    switch ($action) {
        case 'login':
            $username = trim((string) ($input['username'] ?? ''));
            $password = (string) ($input['password'] ?? '');
            if (loginBlocked($username)) {
                fail('rate_limited', 'Too many attempts. Try again in 15 minutes.', 429);
            }
            if (honeypotTripped($input)) {
                fail('invalid_credentials', 'Incorrect username or password.', 401);
            }
            if (loginNeedsCaptcha()) {
                requireCaptcha($input);
            }
            $row = userRow($username);
            $ok = password_verify($password, $row['password_hash'] ?? DUMMY_HASH) && $row && (int) $row['active'];
            if (!$ok) {
                recordLoginFailure($username);
                fail('invalid_credentials', 'Incorrect username or password.', 401);
            }
            if ((int) $row['totp_enabled']) {
                regenerateSessionId();
                $_SESSION['pending_uid'] = (int) $row['id'];
                $_SESSION['pending_at'] = time();
                respond(['step' => 'totp']);
            }
            respond(['step' => 'done', 'user' => completeLogin($row)]);

        case 'verify':
            $pending = (int) ($_SESSION['pending_uid'] ?? 0);
            if (!$pending || time() - (int) ($_SESSION['pending_at'] ?? 0) > 300) {
                unset($_SESSION['pending_uid'], $_SESSION['pending_at']);
                fail('expired', 'Sign-in expired. Start again.', 401);
            }
            $row = userById($pending);
            if (!$row || !(int) $row['active'] || !(int) $row['totp_enabled']) {
                fail('expired', 'Sign-in expired. Start again.', 401);
            }
            if (loginBlocked($row['username'])) {
                fail('rate_limited', 'Too many attempts. Try again in 15 minutes.', 429);
            }
            $code = trim((string) ($input['code'] ?? ''));
            $step = totpVerify((string) $row['totp_secret'], $code, (int) $row['totp_last_step']);
            $accepted = false;
            if ($step !== null) {
                $claim = db()->prepare('UPDATE users SET totp_last_step = ? WHERE id = ? AND totp_last_step < ?');
                $claim->execute([$step, $row['id'], $step]);
                $accepted = $claim->rowCount() === 1;
            } elseif (normalizeRecoveryCode($code) !== '') {
                $use = db()->prepare('UPDATE recovery_codes SET used_at = NOW() WHERE user_id = ? AND code_hash = ? AND used_at IS NULL');
                $use->execute([$row['id'], hashRecoveryCode($code)]);
                $accepted = $use->rowCount() === 1;
            }
            if (!$accepted) {
                recordLoginFailure($row['username']);
                fail('invalid_code', 'That code is not valid.', 401);
            }
            respond(['step' => 'done', 'user' => completeLogin($row)]);

        case 'set_nashville':
            $user = requireUser();
            if (!nashvilleNumbersReady(db())) fail('migration_required', 'Apply migration 013 to enable Nashville numbers.', 409);
            if (!isset($input['enabled']) || !is_bool($input['enabled'])) fail('invalid', 'Choose whether to enable Nashville numbers.', 422);
            db()->prepare('UPDATE users SET enable_nashville = ? WHERE id = ?')->execute([(int) $input['enabled'], $user['id']]);
            respond(['ok' => true]);

        case 'save_prefs':
            $user = requireUser();
            $ui = (string) ($input['ui_lang'] ?? '');
            $langs = normalizeLangList($input['content_langs'] ?? []);
            db()->prepare('UPDATE users SET ui_lang = ?, content_langs = ? WHERE id = ?')
                ->execute([validUiLang($ui) ? $ui : null, implode(',', $langs), $user['id']]);
            respond(['ok' => true]);

        case 'logout':
            $_SESSION = [];
            session_destroy();
            respond(['ok' => true]);

        case 'password':
            $user = requireUser();
            $row = userById($user['id']);
            $new = (string) ($input['new_password'] ?? '');
            if (!password_verify((string) ($input['current_password'] ?? ''), $row['password_hash'])) {
                fail('invalid_credentials', 'Your current password is incorrect.', 403);
            }
            if (!validPassword($new)) {
                fail('weak_password', 'Use a password of at least 10 characters.');
            }
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            endOtherSessions($user['id']);
            respond(['ok' => true]);

        case 'totp_begin':
            $user = requireUser();
            if ($user['totp_enabled']) {
                fail('already_enabled', 'Two-factor authentication is already on.');
            }
            $secret = totpNewSecret();
            $_SESSION['totp_setup'] = $secret;
            respond(['secret' => $secret, 'uri' => totpUri($secret, $user['username'], ISSUER)]);

        case 'totp_enable':
            $user = requireUser();
            $secret = (string) ($_SESSION['totp_setup'] ?? '');
            $step = $secret === '' ? null : totpVerify($secret, (string) ($input['code'] ?? ''));
            if ($step === null) {
                fail('invalid_code', 'That code is not valid.');
            }
            db()->prepare('UPDATE users SET totp_secret = ?, totp_enabled = 1, totp_last_step = ? WHERE id = ?')->execute([$secret, $step, $user['id']]);
            unset($_SESSION['totp_setup']);
            respond(['recovery_codes' => saveRecoveryCodes($user['id'])]);

        case 'totp_disable':
            $user = requireUser();
            $row = userById($user['id']);
            if (!password_verify((string) ($input['password'] ?? ''), $row['password_hash'])) {
                fail('invalid_credentials', 'Your current password is incorrect.', 403);
            }
            db()->prepare('UPDATE users SET totp_secret = NULL, totp_enabled = 0, totp_last_step = 0 WHERE id = ?')->execute([$user['id']]);
            db()->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$user['id']]);
            endOtherSessions($user['id']);
            respond(['ok' => true]);

        case 'recovery_regenerate':
            $user = requireUser();
            $row = userById($user['id']);
            if (!$user['totp_enabled'] || !password_verify((string) ($input['password'] ?? ''), $row['password_hash'])) {
                fail('invalid_credentials', 'Your current password is incorrect.', 403);
            }
            respond(['recovery_codes' => saveRecoveryCodes($user['id'])]);

        case 'users_list':
            requireAdmin();
            $rows = db()->query('SELECT id, username, display_name, role, active, totp_enabled, last_login_at FROM users ORDER BY username')->fetchAll();
            $orgs = [];
            foreach (db()->query('SELECT m.user_id, o.name, m.level FROM org_members m JOIN organizations o ON o.id = m.org_id ORDER BY o.name')->fetchAll() as $m) {
                $orgs[(int) $m['user_id']][] = ['name' => $m['name'], 'level' => $m['level']];
            }
            respond(['users' => array_map(static fn ($r) => publicUser($r) + ['active' => (bool) $r['active'], 'last_login_at' => $r['last_login_at'], 'orgs' => $orgs[(int) $r['id']] ?? []], $rows)]);

        case 'migrate_status':
            requireAdmin();
            respond(['pending' => pendingMigrations(db(), __DIR__ . '/migrations')]);

        case 'migrate_run':
            requireAdmin();
            $lines = [];
            try {
                runMigrations(db(), __DIR__ . '/migrations', static function (string $line) use (&$lines): void {
                    $lines[] = $line;
                });
            } catch (Throwable $error) {
                error_log($error->__toString());
                $lines[] = 'FAILED: ' . $error->getMessage();
                respond(['ok' => false, 'log' => $lines], 500);
            }
            respond(['ok' => true, 'log' => $lines, 'pending' => pendingMigrations(db(), __DIR__ . '/migrations')]);

        case 'signup':
            $db = db();
            $inviteToken = $input['invite'] ?? '';
            if (!is_string($inviteToken)) fail('invite', 'This invitation is invalid or has expired.', 404);
            if ($inviteToken !== '') {
                if (!activeOrgInvite($db, $inviteToken)) fail('invite', 'This invitation is invalid or has expired.', 404);
                if (trim((string) ($input['org_name'] ?? '')) !== '') {
                    fail('invalid', 'Invited accounts cannot create a new organization during signup.');
                }
            } elseif (!publicRegistrationEnabled()) {
                fail('registration_closed', 'Registration is by invitation only. Ask your church for an invitation link.', 403);
            }
            $db->exec('DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)');
            $recent = $db->prepare("SELECT COUNT(*) FROM login_attempts WHERE scope = 'signup' AND ip = ? AND created_at >= ?");
            $recent->execute([clientIp(), date('Y-m-d H:i:s', time() - 3600)]);
            if ((int) $recent->fetchColumn() >= 5) {
                fail('rate_limited', 'Too many attempts. Try again in 15 minutes.', 429);
            }
            $db->prepare("INSERT INTO login_attempts (scope, ip) VALUES ('signup', ?)")->execute([clientIp()]);
            if (honeypotTripped($input)) {
                respond(['ok' => true], 201);
            }
            requireHumanSpeed();
            requireCaptcha($input);
            $username = trim((string) ($input['username'] ?? ''));
            $display = trim((string) ($input['display_name'] ?? ''));
            rejectSpam($display);
            rejectSpam((string) ($input['org_name'] ?? ''));
            $password = (string) ($input['password'] ?? '');
            if (!validUsername($username) || mb_strlen($display) > 100) {
                fail('invalid', 'Use a username of 3-40 letters, numbers, dots, dashes or underscores.');
            }
            if (!validPassword($password)) {
                fail('weak_password', 'Use a password of at least 10 characters.');
            }
            if (userRow($username)) {
                fail('exists', 'That username is already taken.', 409);
            }
            $orgName = mb_substr(trim((string) ($input['org_name'] ?? '')), 0, 150);
            $db->beginTransaction();
            if ($inviteToken !== '' && !activeOrgInvite($db, $inviteToken, true)) {
                $db->rollBack();
                fail('invite', 'This invitation is invalid or has expired.', 404);
            }
            // Until migration 018 has run the database only accepts the old plain-user role name.
            $plainRole = in_array('user', siteRoles($db), true) ? 'user' : 'planner';
            $db->prepare('INSERT INTO users (username, display_name, password_hash, role) VALUES (?, ?, ?, ?)')
                ->execute([$username, $display, password_hash($password, PASSWORD_DEFAULT), $plainRole]);
            // Church signup: the new account owns a new organization. Without org_name it is a plain account (e.g. someone accepting an invitation).
            if ($orgName !== '') {
                $userId = (int) $db->lastInsertId();
                createOrganization($db, $orgName, $userId, ['id' => $userId, 'display_name' => $display, 'username' => $username]);
            }
            $db->commit();
            respond(['step' => 'done', 'user' => completeLogin(userRow($username))], 201);

        case 'user_create':
            requireAdmin();
            $username = trim((string) ($input['username'] ?? ''));
            $display = trim((string) ($input['display_name'] ?? ''));
            $password = (string) ($input['password'] ?? '');
            $role = (string) ($input['role'] ?? 'user');
            if (!validUsername($username) || mb_strlen($display) > 100 || !in_array($role, ['admin', 'editor', 'user'], true)) {
                fail('invalid', 'Use a username of 3-40 letters, numbers, dots, dashes or underscores.');
            }
            if (!validPassword($password)) {
                fail('weak_password', 'Use a password of at least 10 characters.');
            }
            if (userRow($username)) {
                fail('exists', 'That username is already taken.', 409);
            }
            db()->prepare('INSERT INTO users (username, display_name, password_hash, role) VALUES (?, ?, ?, ?)')
                ->execute([$username, $display, password_hash($password, PASSWORD_DEFAULT), $role]);
            respond(['ok' => true], 201);

        case 'branding_status':
            requireAdmin();
            require_once __DIR__ . '/lib/branding.php';
            respond(['branding' => siteBranding(true), 'colors' => BRAND_COLORS]);

        case 'phonetics_status':
            requireAdmin();
            respond(['languages' => songLanguages()]);

        case 'phonetics_create':
            requireAdmin();
            $base = $input['base'] ?? null;
            $name = $input['name'] ?? null;
            if (!is_string($base) || !isset(SONG_LANGUAGES[$base]) || !is_string($name)
                || trim($name) === '' || mb_strlen(trim($name)) > 60 || preg_match('/[\x00-\x1f\x7f<>]/', $name)) {
                fail('invalid', 'Choose a general language and a display name of 1-60 characters.');
            }
            $db = db();
            $db->beginTransaction();
            $db->exec("INSERT IGNORE INTO app_settings (name, value) VALUES ('phonetics_languages', '{}')");
            $stored = $db->query("SELECT value FROM app_settings WHERE name = 'phonetics_languages' FOR UPDATE")->fetchColumn();
            $variants = json_decode((string) $stored, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($variants)) throw new UnexpectedValueException('Invalid phonetics catalog.');
            if (isset($variants[$base])) {
                $db->rollBack();
                fail('exists', 'This general language already has a phonetics variant.', 409);
            }
            $variants[$base] = trim($name);
            $db->prepare("UPDATE app_settings SET value = ? WHERE name = 'phonetics_languages'")
                ->execute([json_encode($variants, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            $db->commit();
            respond(['ok' => true, 'code' => $base . '-phon'], 201);

        case 'branding_save':
            requireAdmin();
            require_once __DIR__ . '/lib/branding.php';
            $branding = !empty($input['reset']) ? DEFAULT_BRANDING : validateBranding($input);
            $db = db();
            $db->beginTransaction();
            $save = $db->prepare('INSERT INTO app_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
            foreach ($branding as $key => $value) $save->execute(['brand_' . $key, $value]);
            $db->commit();
            respond(['ok' => true]);

        case 'user_update':
            $admin = requireAdmin();
            $target = userById((int) ($input['id'] ?? 0));
            if (!$target) {
                fail('not_found', 'User not found.', 404);
            }
            $role = (string) ($input['role'] ?? $target['role']);
            $active = array_key_exists('active', $input) ? (int) (bool) $input['active'] : (int) $target['active'];
            if (!in_array($role, ['admin', 'editor', 'user'], true)) {
                fail('invalid', 'Invalid role.');
            }
            $losesAdmin = $target['role'] === 'admin' && (int) $target['active'] === 1 && ($role !== 'admin' || $active === 0);
            if ($losesAdmin && ($target['id'] == $admin['id'] || activeAdminCount() <= 1)) {
                fail('last_admin', 'You cannot remove the last active administrator, or your own admin access.', 409);
            }
            db()->prepare('UPDATE users SET role = ?, active = ? WHERE id = ?')->execute([$role, $active, $target['id']]);
            if (isset($input['password']) && $input['password'] !== '') {
                if (!validPassword((string) $input['password'])) {
                    fail('weak_password', 'Use a password of at least 10 characters.');
                }
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash((string) $input['password'], PASSWORD_DEFAULT), $target['id']]);
            }
            if (!empty($input['reset_2fa'])) {
                db()->prepare('UPDATE users SET totp_secret = NULL, totp_enabled = 0, totp_last_step = 0 WHERE id = ?')->execute([$target['id']]);
                db()->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$target['id']]);
            }
            if ((isset($input['password']) && $input['password'] !== '') || !empty($input['reset_2fa']) || $active === 0) {
                endOtherSessions((int) $target['id']);
            }
            respond(['ok' => true]);

        case 'user_delete':
            $admin = requireAdmin();
            $target = userById((int) ($input['id'] ?? 0));
            if (!$target) {
                fail('not_found', 'User not found.', 404);
            }
            if ($target['id'] == $admin['id']) {
                fail('last_admin', 'You cannot delete your own account.', 409);
            }
            if ((int) $target['active'] === 1) {
                fail('still_active', 'Disable the user before deleting.', 409);
            }
            $sole = db()->prepare("SELECT COUNT(*) FROM org_members m WHERE m.user_id = ? AND m.level = 'owner' AND NOT EXISTS (SELECT 1 FROM org_members o WHERE o.org_id = m.org_id AND o.level = 'owner' AND o.user_id <> m.user_id)");
            $sole->execute([$target['id']]);
            if ((int) $sole->fetchColumn() > 0) {
                fail('sole_owner', 'This user is the only owner of an organization. Make someone else the owner or delete the organization first.', 409);
            }
            endOtherSessions((int) $target['id']);
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$target['id']]);
            respond(['ok' => true]);

        default:
            fail('not_found', 'Unknown action.', 404);
    }
} catch (Throwable $error) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
    error_log($error->__toString());
    fail('server', 'The database is unavailable. Check the MySQL service, schema, credentials, and PDO MySQL extension.', 500);
}
