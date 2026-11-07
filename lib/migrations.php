<?php
declare(strict_types=1);

// Splits a SQL script into statements. Handles quotes, backticks, -- # and /* */ comments.
function splitSqlStatements(string $sql): array
{
    $statements = [];
    $buffer = '';
    $length = strlen($sql);
    $quote = null;

    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = $sql[$i + 1] ?? '';

        if ($quote !== null) {
            $buffer .= $char;
            if ($char === '\\' && $quote !== '`') {
                $buffer .= $next;
                $i++;
            } elseif ($char === $quote) {
                if ($next === $quote) {
                    $buffer .= $next;
                    $i++;
                } else {
                    $quote = null;
                }
            }
            continue;
        }

        if ($char === "'" || $char === '"' || $char === '`') {
            $quote = $char;
            $buffer .= $char;
        } elseif ($char === '#' || ($char === '-' && $next === '-' && in_array($sql[$i + 2] ?? '', [' ', "\t", "\r", "\n", ''], true))) {
            while ($i < $length && $sql[$i] !== "\n") {
                $i++;
            }
            $buffer .= "\n";
        } elseif ($char === '/' && $next === '*') {
            $end = strpos($sql, '*/', $i + 2);
            $i = $end === false ? $length : $end + 1;
            $buffer .= ' ';
        } elseif ($char === ';') {
            if (trim($buffer) !== '') {
                $statements[] = trim($buffer);
            }
            $buffer = '';
        } else {
            $buffer .= $char;
        }
    }
    if (trim($buffer) !== '') {
        $statements[] = trim($buffer);
    }
    return $statements;
}

function migrationFiles(string $directory): array
{
    $base = rtrim($directory, '/\\');
    $files = [];
    foreach ([$base . '/legacy', $base] as $folder) {
        $files = array_merge($files, glob($folder . '/*.sql') ?: [], glob($folder . '/*.php') ?: []);
    }
    $files = array_filter($files, static fn ($f) => (bool) preg_match('/^\d+_[A-Za-z0-9_-]+\.(sql|php)$/', basename($f)));
    usort($files, static fn ($a, $b) => strcmp(basename($a), basename($b)));
    return array_values($files);
}

// Migrations in migrations/legacy are already contained in schema/baseline.sql.
function isLegacyMigration(string $path): bool
{
    return basename(dirname($path)) === 'legacy';
}

function baselineFile(string $directory): string
{
    return rtrim($directory, '/\\') . '/../schema/baseline.sql';
}

// A database with no applied migrations and no users table is a new install.
function isFreshDatabase(PDO $db): bool
{
    try {
        if ((int) $db->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn() > 0) {
            return false;
        }
    } catch (PDOException $error) {
        // No migrations table yet.
    }
    return (int) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'")->fetchColumn() === 0;
}

// File names of migrations that have not been applied yet (a new install reports only the migrations newer than the baseline).
function pendingMigrations(PDO $db, string $directory): array
{
    try {
        $applied = $db->query('SELECT filename FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $error) {
        $applied = [];
    }
    $fresh = isFreshDatabase($db);
    $names = [];
    foreach (migrationFiles($directory) as $path) {
        if (!$fresh || !isLegacyMigration($path)) {
            $names[] = basename($path);
        }
    }
    return array_values(array_diff($names, $applied));
}

// Applies pending migrations. Returns log lines; throws on failure after logging what ran.
function runMigrations(PDO $db, string $directory, callable $log): int
{
    if (!defined('SONGBOOK_MIGRATING')) {
        define('SONGBOOK_MIGRATING', true);
    }
    $lock = $db->query("SELECT GET_LOCK('worshipinth_migrate', 10)")->fetchColumn();
    if ((int) $lock !== 1) {
        throw new RuntimeException('Another migration is already running.');
    }

    try {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                filename VARCHAR(190) NOT NULL,
                checksum CHAR(64) NOT NULL,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (filename)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $ran = 0;
        $files = migrationFiles($directory);

        if (isFreshDatabase($db)) {
            $log('APPLY schema/baseline.sql (new install)');
            $baseline = (string) file_get_contents(baselineFile($directory));
            foreach (splitSqlStatements($baseline) as $statement) {
                $db->exec($statement);
            }
            $mark = $db->prepare('INSERT INTO schema_migrations (filename, checksum) VALUES (?, ?)');
            foreach ($files as $path) {
                if (isLegacyMigration($path)) {
                    $mark->execute([basename($path), hash('sha256', (string) file_get_contents($path))]);
                }
            }
            $ran++;
        }

        $applied = $db->query('SELECT filename, checksum FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);

        foreach ($files as $path) {
            $name = basename($path);
            $contents = (string) file_get_contents($path);
            $checksum = hash('sha256', $contents);

            if (isset($applied[$name])) {
                if ($applied[$name] !== $checksum && !isLegacyMigration($path)) {
                    $log("WARN  $name was changed after it was applied. Add a new migration instead of editing old ones.");
                }
                continue;
            }

            $log("APPLY $name");
            if (str_ends_with($name, '.php')) {
                // PHP migrations return a callable that receives the PDO connection (for data changes SQL can't express).
                (require $path)($db);
            } else {
                foreach (splitSqlStatements($contents) as $statement) {
                    $db->exec($statement);
                }
            }
            $db->prepare('INSERT INTO schema_migrations (filename, checksum) VALUES (?, ?)')->execute([$name, $checksum]);
            $ran++;
        }
        $log($ran === 0 ? 'Database is up to date.' : "Done. Applied $ran migration(s).");
        return $ran;
    } finally {
        $db->query("SELECT RELEASE_LOCK('worshipinth_migrate')")->fetchColumn();
    }
}
