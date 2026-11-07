<?php
declare(strict_types=1);

// Only fixed codes and numeric references belong here, never exception messages or request data.
function recordOperationalAlert(string $source, string $code, ?int $referenceId = null): void
{
    static $recording = false;
    if ($recording) return;
    if (!preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D', $source) || !preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D', $code)) {
        error_log('Operational alert rejected: invalid source or code.');
        return;
    }
    $recording = true;
    try {
        $db = db();
        if ($db->inTransaction()) {
            error_log("Operational alert deferred to server log: $source/$code");
            return;
        }
        $db->exec('DELETE FROM operational_alerts WHERE last_seen < NOW() - INTERVAL 30 DAY');
        $db->prepare('INSERT INTO operational_alerts (source, code, reference_id) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE reference_id = VALUES(reference_id), occurrences = occurrences + 1,
                last_seen = CURRENT_TIMESTAMP, acknowledged_at = NULL')
            ->execute([$source, $code, $referenceId]);
    } catch (Throwable $error) {
        error_log("Operational alert persistence failed: $source/$code (" . get_class($error) . '). Check database/migrations.');
    } finally {
        $recording = false;
    }
}
