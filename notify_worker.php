<?php
declare(strict_types=1);

// Delivers queued scheduling notifications. Run from cron, e.g.  * * * * * php /path/to/notify_worker.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/notify.php';
// A named lock stops overlapping cron runs from delivering the same rows twice.
$db = db();
if (!(int) $db->query("SELECT GET_LOCK('wl_notify_worker', 0)")->fetchColumn()) {
    exit("busy\n");
}
echo deliverQueuedNotifications($db, 200), " sent\n";
$db->query("SELECT RELEASE_LOCK('wl_notify_worker')");
