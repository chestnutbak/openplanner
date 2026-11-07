<?php
declare(strict_types=1);

// One-time creation of the first administrator. Requires 'migrate_token' in config.local.php
// and only works while the users table is empty.

require __DIR__ . '/lib/bootstrap.php';

function setupPage(string $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Setup</title>',
        '<body style="font:15px/1.5 system-ui,sans-serif;max-width:480px;margin:40px auto;padding:0 16px">', $body;
    exit;
}

$expected = (string) (config()['migrate_token'] ?? '');
if (strlen($expected) < 24) {
    setupPage('<h1>Not enabled</h1><p>Set <code>migrate_token</code> (24+ characters) in <code>config.local.php</code> first.</p>', 404);
}

try {
    $count = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
} catch (Throwable $error) {
    error_log($error->__toString());
    setupPage('<h1>Run migrations first</h1><p>The users table is missing. Open <a href="migrate.php">migrate.php</a> and run the migrations.</p>', 500);
}
if ($count > 0) {
    setupPage('<h1>Already set up</h1><p>An account already exists. <a href="login">Sign in</a>.</p>', 403);
}

$form = static fn (string $message = '') => '<h1>Create the first administrator</h1>'
    . ($message !== '' ? '<p style="color:#A91B30">' . htmlspecialchars($message, ENT_QUOTES) . '</p>' : '')
    . '<form method="post" style="display:grid;gap:12px">'
    . '<label>Setup token<input type="password" name="token" autocomplete="off" required style="width:100%;padding:8px"></label>'
    . '<label>Username<input name="username" autocomplete="username" required minlength="3" maxlength="40" style="width:100%;padding:8px"></label>'
    . '<label>Display name<input name="display_name" maxlength="100" style="width:100%;padding:8px"></label>'
    . '<label>Password (10+ characters)<input type="password" name="password" autocomplete="new-password" required minlength="10" style="width:100%;padding:8px"></label>'
    . '<button style="padding:10px 16px">Create administrator</button></form>';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    setupPage($form());
}

usleep(300000);
if (!hash_equals($expected, (string) ($_POST['token'] ?? ''))) {
    setupPage($form('The setup token is incorrect.'), 403);
}
$username = trim((string) ($_POST['username'] ?? ''));
$display = trim((string) ($_POST['display_name'] ?? ''));
$password = (string) ($_POST['password'] ?? '');
if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username) || mb_strlen($display) > 100) {
    setupPage($form('Use a username of 3-40 letters, numbers, dots, dashes or underscores.'), 422);
}
if (strlen($password) < 10 || strlen($password) > 200) {
    setupPage($form('Use a password of at least 10 characters.'), 422);
}

// The INSERT ... SELECT makes the "no users yet" check atomic.
$statement = db()->prepare(
    "INSERT INTO users (username, display_name, password_hash, role)
     SELECT ?, ?, ?, 'admin' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM users)"
);
$statement->execute([$username, $display, password_hash($password, PASSWORD_DEFAULT)]);
if ($statement->rowCount() !== 1) {
    setupPage('<h1>Already set up</h1><p>An account already exists. <a href="login">Sign in</a>.</p>', 403);
}
setupPage('<h1>Administrator created</h1><p><a href="login">Sign in</a>, then turn on two-factor authentication from the account page.</p>');
