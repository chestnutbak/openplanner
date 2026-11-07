<?php
declare(strict_types=1);

// Run from the command line:   php migrate.php
// Or from a browser:           https://your-site/migrate.php  (requires 'migrate_token' in config.local.php)

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/migrations.php';

$isCli = PHP_SAPI === 'cli';
$lines = [];
$log = static function (string $line) use (&$lines, $isCli): void {
    $lines[] = $line;
    if ($isCli) {
        echo $line, PHP_EOL;
    }
};

function page(string $body): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Migrate</title>',
        '<body style="font:15px/1.5 system-ui,sans-serif;max-width:640px;margin:40px auto;padding:0 16px">', $body;
    exit;
}

if (!$isCli) {
    $expected = (string) (config()['migrate_token'] ?? '');
    if (strlen($expected) < 24) {
        http_response_code(404);
        page('<h1>Not enabled</h1><p>Set <code>migrate_token</code> (24+ characters) in <code>config.local.php</code> to enable web migrations.</p>');
    }
    $sent = (string) ($_POST['token'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        page('<h1>Database migrations</h1><form method="post"><label>Token <input type="password" name="token" autocomplete="off" required style="width:100%;padding:8px;margin:6px 0 12px"></label><button style="padding:8px 16px">Run migrations</button></form>');
    }
    usleep(300000);
    try {
        $tries = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE scope = 'migrate' AND ip = ? AND created_at >= ?");
        $tries->execute([clientIp(), date('Y-m-d H:i:s', time() - 3600)]);
        if ((int) $tries->fetchColumn() >= 5) {
            http_response_code(429);
            page('<h1>Too many attempts</h1><p>Try again in an hour.</p>');
        }
    } catch (Throwable $error) {
        // The attempts table does not exist before the first migration.
    }
    if ($sent === '' || !hash_equals($expected, $sent)) {
        try {
            db()->prepare("INSERT INTO login_attempts (scope, ip) VALUES ('migrate', ?)")->execute([clientIp()]);
        } catch (Throwable $error) {
        }
        http_response_code(403);
        page('<h1>Forbidden</h1><p>The token is incorrect.</p>');
    }
}

$exit = 0;
try {
    runMigrations(db(), __DIR__ . '/migrations', $log);
} catch (Throwable $error) {
    error_log($error->__toString());
    $log('FAILED: ' . $error->getMessage());
    $exit = 1;
}

if ($isCli) {
    exit($exit);
}
http_response_code($exit === 0 ? 200 : 500);
page('<h1>Database migrations</h1><pre style="background:#f4f4f6;padding:14px;white-space:pre-wrap">' . htmlspecialchars(implode("\n", $lines), ENT_QUOTES) . '</pre>');
