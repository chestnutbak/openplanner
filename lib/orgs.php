<?php
declare(strict_types=1);

// Organization (tenant) access. Every query for teams, people and schedules must be scoped by an org id
// that has been through requireOrg(), which checks the signed-in user's level in that organization.

const ORG_LEVELS = ['member' => 1, 'scheduler' => 2, 'admin' => 3, 'owner' => 4];

function servingLimitsReady(PDO $db): bool
{
    static $ready;
    return $ready ??= (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('person_serving_limits', 'person_team_serving_limits')")->fetchColumn() === 2;
}

function servingLimits(PDO $db, int $orgId): array
{
    $totals = $db->prepare('SELECT l.person_id, l.monthly_limit FROM person_serving_limits l JOIN people p ON p.id = l.person_id WHERE p.org_id = ?');
    $totals->execute([$orgId]);
    $teams = $db->prepare('SELECT l.person_id, l.team_id, l.monthly_limit FROM person_team_serving_limits l JOIN people p ON p.id = l.person_id JOIN teams t ON t.id = l.team_id WHERE p.org_id = ? AND t.org_id = ?');
    $teams->execute([$orgId, $orgId]);
    $result = ['total' => [], 'teams' => []];
    foreach ($totals->fetchAll() as $row) $result['total'][(int) $row['person_id']] = (int) $row['monthly_limit'];
    foreach ($teams->fetchAll() as $row) $result['teams'][(int) $row['person_id']][(int) $row['team_id']] = (int) $row['monthly_limit'];
    return $result;
}

// Caller owns the transaction so organization, membership and roster creation stay atomic.
function createOrganization(PDO $db, string $name, int $creatorId, array $owner): int
{
    $db->prepare('INSERT INTO organizations (name, created_by) VALUES (?, ?)')->execute([$name, $creatorId]);
    $id = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO org_members (org_id, user_id, level) VALUES (?, ?, 'owner')")->execute([$id, $owner['id']]);
    $db->prepare('INSERT INTO people (org_id, user_id, name) VALUES (?, ?, ?)')->execute([$id, $owner['id'], $owner['display_name'] ?: $owner['username']]);
    return $id;
}

function orgLevelAtLeast(string $have, string $need): bool
{
    return (ORG_LEVELS[$have] ?? 0) >= (ORG_LEVELS[$need] ?? 99);
}

// Organizations the user belongs to, with their level.
function userOrgs(PDO $db, int $userId): array
{
    $statement = $db->prepare('SELECT o.id, o.name, m.level FROM org_members m JOIN organizations o ON o.id = m.org_id WHERE m.user_id = ? ORDER BY o.name');
    $statement->execute([$userId]);
    return $statement->fetchAll();
}

// Returns the user's level in the organization or stops with 403. Site admins are not automatically members: tenants stay separate.
function requireOrg(PDO $db, array $user, int $orgId, string $minLevel = 'member'): string
{
    $statement = $db->prepare('SELECT level FROM org_members WHERE org_id = ? AND user_id = ?');
    $statement->execute([$orgId, $user['id']]);
    $level = $statement->fetchColumn();
    if ($level === false || !orgLevelAtLeast((string) $level, $minLevel)) {
        fail('forbidden', 'You do not have permission to do that.', 403);
    }
    return (string) $level;
}

// Loads a row that must belong to the organization (teams, people, services...) or stops with 404.
function orgRow(PDO $db, string $table, int $id, int $orgId): array
{
    $allowed = ['teams' => 'org_id', 'people' => 'org_id', 'services' => 'org_id'];
    if (!isset($allowed[$table])) {
        throw new InvalidArgumentException('Unknown table.');
    }
    $statement = $db->prepare("SELECT * FROM $table WHERE id = ? AND org_id = ?");
    $statement->execute([$id, $orgId]);
    $row = $statement->fetch();
    if (!$row) {
        fail('not_found', 'Not found.', 404);
    }
    return $row;
}

function positionInOrg(PDO $db, int $positionId, int $orgId): array
{
    $statement = $db->prepare('SELECT p.* FROM positions p JOIN teams t ON t.id = p.team_id WHERE p.id = ? AND t.org_id = ?');
    $statement->execute([$positionId, $orgId]);
    $row = $statement->fetch();
    if (!$row) {
        fail('not_found', 'Not found.', 404);
    }
    return $row;
}

function cleanText(mixed $value, int $max): string
{
    $text = trim((string) $value);
    return strlen($text) > $max ? substr($text, 0, $max) : $text;
}
