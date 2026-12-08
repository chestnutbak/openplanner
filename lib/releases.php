<?php
declare(strict_types=1);

const RELEASE_API = 'https://api.github.com/repos/chestnutbak/openplanner/releases';
const RELEASE_MAX_METADATA = 10000000;

function releaseVersion(string $tag): ?string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:\.([2-9]|[1-9]\d{1,5}))?$/D', $tag, $parts)
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) return null;
    return $tag;
}

function compareReleases(string $left, string $right): int
{
    if (releaseVersion($left) === null || releaseVersion($right) === null) {
        throw new InvalidArgumentException('Cannot compare invalid release tags.');
    }
    $dates = strcmp(substr($left, 0, 10), substr($right, 0, 10));
    if ($dates !== 0) return $dates <=> 0;
    $leftNumber = strlen($left) > 10 ? (int) substr($left, 11) : 1;
    $rightNumber = strlen($right) > 10 ? (int) substr($right, 11) : 1;
    return $leftNumber <=> $rightNumber;
}

function installedRelease(string $root): ?string
{
    $path = $root . '/release-manifest.json';
    if (!is_file($path)) return null;
    $data = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($data) || !is_string($data['version'] ?? null) || releaseVersion($data['version']) === null) {
        throw new RuntimeException('The installed release manifest is invalid.');
    }
    return $data['version'];
}

function parseRelease(array $release): array
{
    $tag = $release['tag_name'] ?? null;
    if (!is_string($tag) || releaseVersion($tag) === null || ($release['draft'] ?? true) !== false
        || ($release['prerelease'] ?? true) !== false || !is_array($release['assets'] ?? null)) {
        throw new UnexpectedValueException('GitHub returned an invalid stable release.');
    }
    $expected = "openplanner-$tag.zip";
    $asset = null;
    foreach ($release['assets'] as $candidate) {
        if (is_array($candidate) && ($candidate['name'] ?? null) === $expected) {
            if ($asset !== null) throw new UnexpectedValueException('The release contains duplicate packages.');
            $asset = $candidate;
        }
    }
    if (!$asset || ($asset['state'] ?? null) !== 'uploaded'
        || !is_int($asset['size'] ?? null) || $asset['size'] < 1 || $asset['size'] > 50000000
        || !is_string($asset['digest'] ?? null) || !preg_match('/^sha256:[a-f0-9]{64}$/D', $asset['digest'])) {
        throw new UnexpectedValueException('The release package or its SHA-256 digest is unavailable.');
    }
    $url = 'https://github.com/chestnutbak/openplanner/releases/download/' . $tag . '/' . $expected;
    if (($asset['browser_download_url'] ?? null) !== $url) {
        throw new UnexpectedValueException('The release package URL is invalid.');
    }
    return ['tag' => $tag, 'url' => $url, 'digest' => substr($asset['digest'], 7), 'size' => $asset['size'],
        'release_url' => 'https://github.com/chestnutbak/openplanner/releases/tag/' . $tag];
}

function newestRelease(array $releases, ?array $current = null): ?array
{
    foreach ($releases as $release) {
        if (!is_array($release) || !is_string($release['tag_name'] ?? null)
            || !is_bool($release['draft'] ?? null) || !is_bool($release['prerelease'] ?? null)) {
            throw new UnexpectedValueException('GitHub returned an invalid release list.');
        }
        if ($release['draft'] || $release['prerelease'] || releaseVersion($release['tag_name']) === null) continue;
        if ($current === null || compareReleases($release['tag_name'], $current['tag_name']) > 0) $current = $release;
    }
    return $current;
}

function fetchLatestRelease(): ?array
{
    if (!extension_loaded('curl')) throw new RuntimeException('The cURL extension is required for release checks.');
    $current = null;
    for ($page = 1; $page <= 100; $page++) {
        $curl = curl_init(RELEASE_API . '?per_page=100&page=' . $page);
        if ($curl === false) throw new RuntimeException('Could not initialize the release check.');
        $body = '';
        curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json', 'User-Agent: OpenPlanner-update-check'],
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > RELEASE_MAX_METADATA) return 0;
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        try {
            $ok = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($ok === false) throw new RuntimeException('The GitHub release check failed: ' . curl_error($curl));
            if ($status !== 200) throw new RuntimeException("GitHub release check returned HTTP $status.");
            $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($data) || !array_is_list($data)) throw new UnexpectedValueException('The GitHub release response is invalid.');
            $current = newestRelease($data, $current);
            if (count($data) < 100) return $current === null ? null : parseRelease($current);
        } finally {
            curl_close($curl);
        }
    }
    throw new RuntimeException('The release list exceeds the supported limit.');
}

function releaseStatus(PDO $db, string $root): array
{
    $row = $db->query('SELECT checked_at, available_tag, last_error FROM release_update_state WHERE id = 1')->fetch();
    if (!$row) throw new RuntimeException('Release update state is missing.');
    $installed = installedRelease($root);
    $available = $row['available_tag'];
    if ($installed === null || releaseVersion($available) === null
        || compareReleases($available, $installed) <= 0) {
        $available = '';
    }
    return [
        'installed' => $installed,
        'available' => $available ?: null,
        'checked_at' => $row['checked_at'],
        'error' => $row['last_error'] ?: null,
    ];
}

function releaseUpdatesReady(PDO $db): bool
{
    return (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('release_update_state', 'release_update_notices')")->fetchColumn() === 2;
}

function releaseNoticeInbox(PDO $db, int $userId, string $lang, string $root): array
{
    if (!releaseUpdatesReady($db)) return [];
    $status = releaseStatus($db, $root);
    if ($status['available'] === null) return [];
    $select = $db->prepare("SELECT n.id, n.tag FROM release_update_notices n
        JOIN users u ON u.id = n.user_id AND u.active = 1 AND u.role = 'admin'
        WHERE n.user_id = ? AND n.tag = ? AND n.seen_at IS NULL ORDER BY n.id DESC LIMIT 10");
    $select->execute([$userId, $status['available']]);
    $seen = $db->prepare('UPDATE release_update_notices SET seen_at = NOW() WHERE id = ? AND user_id = ?');
    $items = [];
    foreach ($select->fetchAll() as $row) {
        $items[] = ['id' => 'update-' . $row['id'], 'organization' => '',
            'text' => $lang === 'th' ? 'มี OpenPlanner เวอร์ชันใหม่: ' . $row['tag'] : 'OpenPlanner update available: ' . $row['tag'],
            'url' => 'admin#system'];
        $seen->execute([$row['id'], $userId]);
    }
    return $items;
}

function checkReleaseUpdates(PDO $db, string $root, bool $scheduled = false): array
{
    $lock = $db->query("SELECT GET_LOCK('op_release_check', 0)")->fetchColumn();
    if ((int) $lock !== 1) {
        if ($scheduled) return releaseStatus($db, $root);
        throw new RuntimeException('A release check is already running.');
    }
    try {
        if ($scheduled) {
            $due = (int) $db->query("SELECT checked_at IS NULL OR checked_at <= NOW() - INTERVAL 6 HOUR
                OR (last_error <> '' AND checked_at <= NOW() - INTERVAL 15 MINUTE)
                FROM release_update_state WHERE id = 1")->fetchColumn();
            if (!$due) {
                $status = releaseStatus($db, $root);
                if ($status['available'] !== null) deliverReleaseNotices($db, $status['available']);
                return $status;
            }
        }
        $latest = fetchLatestRelease();
        $installed = installedRelease($root);
        $available = $latest !== null && $installed !== null
            && compareReleases($latest['tag'], $installed) > 0 ? $latest['tag'] : '';
        $db->prepare("UPDATE release_update_state SET checked_at = NOW(), available_tag = ?, last_error = '' WHERE id = 1")
            ->execute([$available]);
        if ($available !== '') {
            $db->prepare("INSERT IGNORE INTO release_update_notices (user_id, tag)
                SELECT u.id, ? FROM users u WHERE u.role = 'admin' AND u.active = 1
                AND EXISTS (SELECT 1 FROM push_subscriptions p WHERE p.user_id = u.id)")
                ->execute([$available]);
            deliverReleaseNotices($db, $available);
        }
        return releaseStatus($db, $root);
    } catch (Throwable $error) {
        $db->exec("UPDATE release_update_state SET checked_at = NOW(), last_error = 'check_failed' WHERE id = 1");
        throw $error;
    } finally {
        $db->query("SELECT RELEASE_LOCK('op_release_check')");
    }
}

function deliverReleaseNotices(PDO $db, string $tag): void
{
    require_once __DIR__ . '/webpush.php';
    $pending = $db->prepare("SELECT n.id, n.user_id FROM release_update_notices n
        JOIN users u ON u.id = n.user_id AND u.active = 1 AND u.role = 'admin'
        WHERE n.tag = ? AND n.pushed_at IS NULL AND n.seen_at IS NULL
        AND (n.attempted_at IS NULL OR n.attempted_at <= NOW() - INTERVAL 15 MINUTE)
        AND EXISTS (SELECT 1 FROM push_subscriptions p WHERE p.user_id = n.user_id)
        ORDER BY n.id LIMIT 20");
    $pending->execute([$tag]);
    $sent = $db->prepare('UPDATE release_update_notices SET pushed_at = NOW() WHERE id = ?');
    $attempt = $db->prepare('UPDATE release_update_notices SET attempted_at = NOW() WHERE id = ?');
    foreach ($pending->fetchAll() as $notice) {
        $attempt->execute([$notice['id']]);
        if (sendWebPush($db, (int) $notice['user_id']) > 0) {
            $sent->execute([$notice['id']]);
        } else {
            error_log('Release notification delivery failed for notice ' . (int) $notice['id'] . '.');
        }
    }
}
