<?php
declare(strict_types=1);
require_once __DIR__ . '/releases.php';
require_once __DIR__ . '/update_maintenance.php';

function updatePath(string $path): bool
{
    if ($path === '' || strlen($path) > 240 || !preg_match('#^[A-Za-z0-9._/-]+$#D', $path)
        || str_starts_with($path, '/') || str_ends_with($path, '/')) return false;
    foreach (explode('/', $path) as $part) if ($part === '' || $part === '.' || $part === '..') return false;
    return !in_array($path, ['config.local.php', 'release-manifest.json', '.openplanner-update.lock', '.openplanner-maintenance'], true)
        && !str_starts_with($path, 'storage/') && !str_starts_with($path, '.git/');
}

function updateManifest(array $manifest): array
{
    if (!is_string($manifest['version'] ?? null) || releaseVersion($manifest['version']) === null
        || !is_array($manifest['files'] ?? null) || !$manifest['files'] || count($manifest['files']) > 2000) {
        throw new RuntimeException('Invalid release manifest.');
    }
    $names = [];
    foreach ($manifest['files'] as $path => $hash) {
        if (!is_string($path) || !updatePath($path) || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) {
            throw new RuntimeException('Unsafe release manifest entry.');
        }
        $folded = strtolower($path);
        if (isset($names[$folded])) throw new RuntimeException('Release paths differ only by case.');
        $names[$folded] = true;
    }
    return $manifest;
}

function updateSafePath(string $root, string $relative): string
{
    if (!updatePath($relative)) throw new RuntimeException('Unsafe release path.');
    $current = $root;
    foreach (explode('/', $relative) as $part) {
        $current .= DIRECTORY_SEPARATOR . $part;
        if (is_link($current)) throw new RuntimeException('Release paths cannot contain symbolic links.');
    }
    return $current;
}

function updateDownload(array $release, string $destination): void
{
    $url = $release['url'];
    for ($hop = 0; $hop < 4; $hop++) {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['fragment']) || (isset($parts['port']) && $parts['port'] !== 443)
            || !in_array($host, ['github.com', 'release-assets.githubusercontent.com', 'objects.githubusercontent.com', 'github-releases.githubusercontent.com'], true)) {
            throw new RuntimeException('Untrusted release download redirect.');
        }
        $file = fopen($destination, 'wb');
        if ($file === false) throw new RuntimeException('Could not create the release download.');
        $curl = curl_init($url);
        if ($curl === false) { fclose($file); throw new RuntimeException('Could not initialize the release download.'); }
        $location = '';
        $bytes = 0;
        curl_setopt_array($curl, [
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 120, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => ['User-Agent: OpenPlanner-updater'],
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$location): int {
                if (stripos($line, 'Location:') === 0) $location = trim(substr($line, 9));
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($file, &$bytes, $release): int {
                $bytes += strlen($chunk);
                if ($bytes > $release['size']) return 0;
                $written = fwrite($file, $chunk);
                return $written === false ? 0 : $written;
            },
        ]);
        try {
            $ok = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($ok === false) throw new RuntimeException('Release download failed: ' . curl_error($curl));
        } finally {
            curl_close($curl);
            fclose($file);
        }
        if (in_array($status, [301, 302, 303, 307, 308], true) && $location !== '') {
            $url = $location;
            continue;
        }
        if ($status !== 200 || $bytes !== $release['size']
            || !hash_equals($release['digest'], (string) hash_file('sha256', $destination))) {
            throw new RuntimeException('The release download failed its size or SHA-256 verification.');
        }
        return;
    }
    throw new RuntimeException('Too many release download redirects.');
}

function updateExtract(string $archive, string $destination, string $tag): array
{
    $zip = new ZipArchive();
    if ($zip->open($archive) !== true) throw new RuntimeException('Could not open the release package.');
    try {
        if ($zip->numFiles < 2 || $zip->numFiles > 2001) throw new RuntimeException('Invalid release package size.');
        $manifestStat = $zip->statName('release-manifest.json');
        if (!is_array($manifestStat) || ($manifestStat['size'] ?? -1) < 0 || $manifestStat['size'] > 1000000) {
            throw new RuntimeException('Release manifest is missing or too large.');
        }
        $raw = $zip->getFromName('release-manifest.json');
        if (!is_string($raw) || strlen($raw) > 1000000) throw new RuntimeException('Release manifest is missing or too large.');
        $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) throw new RuntimeException('Invalid release manifest.');
        $manifest = updateManifest($decoded);
        if ($manifest['version'] !== $tag) throw new RuntimeException('The package version does not match the release.');
        foreach (['lib/bootstrap.php', 'lib/update_maintenance.php', 'lib/update_installer.php',
            'lib/releases.php', 'lib/migrations.php', 'release_updates.php', 'maintenance.html'] as $required) {
            if (!isset($manifest['files'][$required])) throw new RuntimeException('The release package is missing updater components.');
        }
        $seen = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = $stat['name'] ?? '';
            if (!is_string($name) || isset($seen[$name]) || ($name !== 'release-manifest.json' && !isset($manifest['files'][$name]))) {
                throw new RuntimeException('Unexpected or duplicate archive entry.');
            }
            $seen[$name] = true;
            $size = (int) ($stat['size'] ?? -1);
            $total += $size;
            if ($size < 0 || $size > 20000000 || $total > 100000000) throw new RuntimeException('Release package is too large.');
            if (!$zip->getExternalAttributesIndex($i, $opsys, $attributes)) throw new RuntimeException('Could not inspect archive entry.');
            if ($opsys === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) {
                throw new RuntimeException('Release packages cannot contain symbolic links.');
            }
            if ($name === 'release-manifest.json') continue;
            $target = updateSafePath($destination, $name);
            $parent = dirname($target);
            if (!is_dir($parent) && !mkdir($parent, 0700, true)) throw new RuntimeException('Could not stage release files.');
            $input = $zip->getStream($name);
            $output = fopen($target, 'xb');
            if ($input === false || $output === false) throw new RuntimeException('Could not stage a release file.');
            try {
                if (stream_copy_to_stream($input, $output, $size + 1) !== $size) throw new RuntimeException('Incomplete release file.');
            } finally {
                fclose($input);
                fclose($output);
            }
            if (!hash_equals($manifest['files'][$name], (string) hash_file('sha256', $target))) {
                throw new RuntimeException('Release file checksum mismatch.');
            }
        }
        if (count($seen) !== count($manifest['files']) + 1) throw new RuntimeException('Release files are missing.');
        if (file_put_contents($destination . DIRECTORY_SEPARATOR . 'release-manifest.json', $raw, LOCK_EX) !== strlen($raw)) {
            throw new RuntimeException('Could not stage the release manifest.');
        }
        return $manifest;
    } finally {
        $zip->close();
    }
}

function updateVerifyInstallation(string $root, array $new): array
{
    $manifestPath = $root . DIRECTORY_SEPARATOR . 'release-manifest.json';
    if (!is_file($manifestPath) || is_link($manifestPath)) throw new RuntimeException('Install an official release package before using the updater.');
    $raw = file_get_contents($manifestPath);
    if ($raw === false) throw new RuntimeException('Install an official release package before using the updater.');
    $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) throw new RuntimeException('Invalid installed release manifest.');
    $old = updateManifest($decoded);
    if (compareReleases($new['version'], $old['version']) <= 0) {
        throw new RuntimeException('The selected release is not newer than the installed release.');
    }
    foreach ($old['files'] as $path => $hash) {
        $target = updateSafePath($root, $path);
        if (!is_file($target) || !hash_equals($hash, (string) hash_file('sha256', $target))) {
            throw new RuntimeException('An installed release file is missing or modified: ' . $path);
        }
        if (str_starts_with($path, 'migrations/') && (!isset($new['files'][$path]) || !hash_equals($hash, $new['files'][$path]))) {
            throw new RuntimeException('An applied migration cannot be removed or changed: ' . $path);
        }
    }
    if (!is_writable($root)) throw new RuntimeException('The application root is not writable.');
    foreach ($new['files'] as $path => $_) {
        $target = updateSafePath($root, $path);
        if (!isset($old['files'][$path]) && file_exists($target)) {
            throw new RuntimeException('A new release file would overwrite an existing file: ' . $path);
        }
        $parent = dirname($target);
        while (!is_dir($parent)) {
            if (file_exists($parent)) throw new RuntimeException('A release directory conflicts with an existing file.');
            $next = dirname($parent);
            if ($next === $parent) throw new RuntimeException('Could not inspect a release directory.');
            $parent = $next;
        }
        if (!is_writable($parent)) throw new RuntimeException('An application directory is not writable: ' . $path);
    }
    return $old;
}

function updateWrite($handle, string $text): void
{
    $length = strlen($text);
    for ($offset = 0; $offset < $length;) {
        $written = fwrite($handle, substr($text, $offset));
        if ($written === false || $written === 0) throw new RuntimeException('Could not write the database backup.');
        $offset += $written;
    }
}

function updateDatabaseBackup(PDO $db, string $path): void
{
    foreach (['TRIGGERS', 'ROUTINES', 'EVENTS'] as $type) {
        $column = $type === 'TRIGGERS' ? 'TRIGGER_SCHEMA' : ($type === 'ROUTINES' ? 'ROUTINE_SCHEMA' : 'EVENT_SCHEMA');
        if ((int) $db->query("SELECT COUNT(*) FROM information_schema.$type WHERE $column = DATABASE()")->fetchColumn() !== 0) {
            throw new RuntimeException('The built-in backup cannot capture database routines, triggers or events.');
        }
    }
    $tables = $db->query("SELECT TABLE_NAME, TABLE_TYPE, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME")->fetchAll();
    foreach ($tables as $table) {
        if ($table['TABLE_TYPE'] !== 'BASE TABLE' || strtoupper((string) $table['ENGINE']) !== 'INNODB') {
            throw new RuntimeException('The built-in backup requires InnoDB tables and no views.');
        }
    }
    $file = fopen($path, 'xb');
    if ($file === false) throw new RuntimeException('Could not create the database backup.');
    $timezone = (string) $db->query('SELECT @@SESSION.time_zone')->fetchColumn();
    try {
        $db->exec("SET time_zone = '+00:00'");
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->beginTransaction();
        updateWrite($file, "SET NAMES utf8mb4;\nSET @op_sql_mode=@@SQL_MODE;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET time_zone='+00:00';\nSET FOREIGN_KEY_CHECKS=0;\n");
        foreach ($tables as $table) {
            $name = '`' . str_replace('`', '``', $table['TABLE_NAME']) . '`';
            $create = $db->query("SHOW CREATE TABLE $name")->fetch(PDO::FETCH_NUM);
            updateWrite($file, "DROP TABLE IF EXISTS $name;\n" . $create[1] . ";\n");
            $columns = $db->query("SHOW FULL COLUMNS FROM $name")->fetchAll();
            $names = [];
            $textColumns = [];
            foreach ($columns as $column) {
                if (!preg_match('/\b(?:VIRTUAL|STORED) GENERATED\b/i', $column['Extra'])) {
                    $names[] = '`' . str_replace('`', '``', $column['Field']) . '`';
                    $textColumns[] = (bool) preg_match('/^(?:.*char|.*text|json|enum|set)(?:\(|$)/i', $column['Type']);
                }
            }
            if (!$names) continue;
            $list = implode(',', $names);
            $rows = $db->query("SELECT $list FROM $name");
            while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
                $values = [];
                foreach ($row as $index => $value) {
                    $literal = $value === null ? 'NULL' : "X'" . bin2hex((string) $value) . "'";
                    $values[] = $value !== null && $textColumns[$index] ? "CONVERT($literal USING utf8mb4)" : $literal;
                }
                updateWrite($file, "INSERT INTO $name ($list) VALUES (" . implode(',', $values) . ");\n");
            }
            $rows->closeCursor();
        }
        updateWrite($file, "SET FOREIGN_KEY_CHECKS=1;\nSET SQL_MODE=@op_sql_mode;\n");
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    } finally {
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        $db->prepare('SET time_zone = ?')->execute([$timezone]);
        if (!fclose($file)) throw new RuntimeException('Could not finish the database backup.');
    }
}

function updateFilesBackup(string $root, string $path): void
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException('Could not create the files backup.');
    try {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $entry) {
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($entry->getPathname(), strlen($root) + 1));
            if ($relative === '.git' || str_starts_with($relative, '.git/')) continue;
            if (in_array($relative, ['.openplanner-update.lock', '.openplanner-maintenance'], true)) continue;
            if ($entry->isLink()) throw new RuntimeException('The built-in files backup does not support symbolic links.');
            if ($entry->isDir()) {
                if (!$zip->addEmptyDir($relative)) throw new RuntimeException('Could not back up a directory.');
            } elseif ($entry->isFile()) {
                if (!$zip->addFile($entry->getPathname(), $relative)) throw new RuntimeException('Could not back up a file.');
            } else {
                throw new RuntimeException('The built-in files backup encountered an unsupported file.');
            }
        }
    } catch (Throwable $error) {
        $zip->close();
        throw $error;
    }
    if (!$zip->close()) throw new RuntimeException('Could not finish the files backup.');
}

final class UpdateBackupException extends RuntimeException {}

function updateVerifySchema(PDO $db, string $root, array $new): void
{
    $applied = $db->query('SELECT filename, checksum FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (glob($root . '/migrations/*') ?: [] as $path) {
        $name = basename($path);
        if (!preg_match('/^\d+_[A-Za-z0-9_-]+\.(sql|php)$/D', $name)) continue;
        if (!isset($applied[$name]) || !hash_equals($applied[$name], (string) hash_file('sha256', $path))) {
            throw new RuntimeException('Apply existing migrations and resolve checksum warnings before updating: ' . $name);
        }
    }
    updateVerifyReleaseMigrations($applied, $new['files']);
}

function updateVerifyReleaseMigrations(array $applied, array $files): void
{
    foreach ($files as $path => $hash) {
        if (preg_match('#^migrations/(\d+_[A-Za-z0-9_-]+\.(?:sql|php))$#D', $path, $matches)
            && isset($applied[$matches[1]]) && !hash_equals($applied[$matches[1]], $hash)) {
            throw new RuntimeException('A release migration conflicts with an applied migration: ' . $matches[1]);
        }
    }
}

function updateVerifyInstalledFiles(string $root, string $stage, array $old, array $new): void
{
    foreach ($new['files'] as $path => $hash) {
        $target = updateSafePath($root, $path);
        if (!is_file($target) || !hash_equals($hash, (string) hash_file('sha256', $target))) {
            throw new RuntimeException('Installed release file verification failed: ' . $path);
        }
    }
    foreach (array_diff_key($old['files'], $new['files']) as $path => $_) {
        if (file_exists(updateSafePath($root, $path))) throw new RuntimeException('An obsolete release file remains: ' . $path);
    }
    $installed = $root . DIRECTORY_SEPARATOR . 'release-manifest.json';
    $expected = $stage . DIRECTORY_SEPARATOR . 'release-manifest.json';
    if (is_link($installed) || !is_file($installed) || !is_file($expected)) {
        throw new RuntimeException('Installed release manifest verification failed.');
    }
    $expectedHash = hash_file('sha256', $expected);
    $installedHash = hash_file('sha256', $installed);
    if (!is_string($expectedHash) || !is_string($installedHash) || !hash_equals($expectedHash, $installedHash)) {
        throw new RuntimeException('Installed release manifest verification failed.');
    }
}

function updateRemoveWork(string $directory): void
{
    if (!is_dir($directory) || is_link($directory)) throw new RuntimeException('Invalid update work directory.');
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $ok = $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        if (!$ok) throw new RuntimeException('Could not remove a temporary update file.');
    }
    if (!rmdir($directory)) throw new RuntimeException('Could not remove the temporary update directory.');
}

function updateReplaceFile(string $source, string $target): void
{
    $parent = dirname($target);
    if (!is_dir($parent) && !mkdir($parent, 0755, true)) throw new RuntimeException('Could not create an application directory.');
    $temporary = $parent . DIRECTORY_SEPARATOR . '.openplanner-' . bin2hex(random_bytes(12)) . '.tmp';
    try {
        if (!copy($source, $temporary)) throw new RuntimeException('Could not stage an application file.');
        $mode = is_file($target) ? (fileperms($target) & 0777) : 0644;
        if (!chmod($temporary, $mode) || !rename($temporary, $target)) throw new RuntimeException('Could not replace an application file.');
        if (function_exists('opcache_invalidate')) opcache_invalidate($target, true);
    } finally {
        if (is_file($temporary) && !unlink($temporary)) error_log('Could not remove a temporary update file.');
    }
}

function installRelease(PDO $db, string $root, string $requestedTag, bool $skipBackup): array
{
    if (!extension_loaded('zip') || !extension_loaded('curl')) throw new RuntimeException('The ZIP and cURL extensions are required.');
    $temporary = updateTempDirectory($root);
    $latest = fetchLatestRelease();
    if ($latest === null || $latest['tag'] !== $requestedTag) throw new RuntimeException('The requested release is no longer the latest stable release.');
    $work = $temporary . DIRECTORY_SEPARATOR . 'openplanner-update-' . bin2hex(random_bytes(16));
    $oldUmask = umask(0077);
    try {
        if (!mkdir($work, 0700)) throw new RuntimeException('Could not create a private temporary update directory.');
    } finally {
        umask($oldUmask);
    }
    $permissions = fileperms($work);
    if ($permissions === false || (PHP_OS_FAMILY !== 'Windows' && (($permissions & 0077) !== 0))) {
        if (!rmdir($work)) error_log('Could not remove an unsafe temporary update directory.');
        throw new RuntimeException('The temporary update directory is not private.');
    }
    $stage = $work . DIRECTORY_SEPARATOR . 'stage';
    try {
        if (!mkdir($stage, 0700)) throw new RuntimeException('Could not create a release staging directory.');
        updateDownload($latest, $work . DIRECTORY_SEPARATOR . 'release.zip');
        $new = updateExtract($work . DIRECTORY_SEPARATOR . 'release.zip', $stage, $requestedTag);
    } catch (Throwable $error) {
        try { updateRemoveWork($work); } catch (Throwable $cleanup) { error_log($cleanup->__toString()); }
        throw $error;
    }
    return applyStagedRelease($db, $root, $work, $new, $skipBackup);
}

function applyStagedRelease(PDO $db, string $root, string $work, array $new, bool $skipBackup): array
{
    $stage = $work . DIRECTORY_SEPARATOR . 'stage';
    $maintenance = false;
    $mutating = false;
    $oldUmask = umask(0077);
    try {
        updateVerifyInstallation($root, $new);
        updateVerifySchema($db, $root, $new);
        beginUpdateMaintenance($root, basename($work));
        $maintenance = true;
        $old = updateVerifyInstallation($root, $new);
        updateVerifySchema($db, $root, $new);
        if (!$skipBackup) {
            try {
                updateDatabaseBackup($db, $work . DIRECTORY_SEPARATOR . 'database.sql');
                updateFilesBackup($root, $work . DIRECTORY_SEPARATOR . 'files.zip');
            } catch (Throwable $error) {
                error_log('Pre-update backup failed: ' . $error->__toString());
                throw new UpdateBackupException('The built-in backup failed. Create a verified external backup before retrying or explicitly skip it.', 0, $error);
            }
        }
        $mutating = true;
        foreach ($new['files'] as $path => $_) {
            updateReplaceFile(updateSafePath($stage, $path), updateSafePath($root, $path));
        }
        foreach (array_diff_key($old['files'], $new['files']) as $path => $_) {
            $target = updateSafePath($root, $path);
            if (!unlink($target)) throw new RuntimeException('Could not remove an obsolete application file.');
        }
        $migrations = $root . '/lib/migrations.php';
        if (function_exists('opcache_invalidate')) opcache_invalidate($migrations, true);
        require_once $migrations;
        $log = [];
        runMigrations($db, $root . '/migrations', static function (string $line) use (&$log): void { $log[] = $line; });
        updateReplaceFile($stage . DIRECTORY_SEPARATOR . 'release-manifest.json', $root . DIRECTORY_SEPARATOR . 'release-manifest.json');
        $db->exec("UPDATE release_update_state SET available_tag = '', last_error = '', checked_at = NULL WHERE id = 1");
        updateVerifyInstalledFiles($root, $stage, $old, $new);
        updateVerifySchema($db, $root, $new);
        if ((int) $db->query('SELECT COUNT(*) FROM release_update_state WHERE id = 1')->fetchColumn() !== 1) {
            throw new RuntimeException('Database verification failed.');
        }
        finishUpdateMaintenance($root);
        $maintenance = false;
        $cleanupWarning = false;
        try {
            updateRemoveWork($work);
        } catch (Throwable $cleanup) {
            $cleanupWarning = true;
            error_log('Could not remove temporary update files from ' . $work . ': ' . $cleanup->getMessage());
        }
        return ['version' => $new['version'], 'cleanup_warning' => $cleanupWarning, 'migrations' => $log];
    } catch (Throwable $error) {
        if ($maintenance && !$mutating) {
            try {
                finishUpdateMaintenance($root);
                $maintenance = false;
            } catch (Throwable $cleanup) {
                error_log($cleanup->__toString());
            }
        }
        if (!$mutating) {
            try { updateRemoveWork($work); } catch (Throwable $cleanup) { error_log($cleanup->__toString()); }
        } else {
            error_log('Update failed after changes began. Restore the database and application files before clearing maintenance. Work directory: ' . $work);
        }
        if ($maintenance && !$mutating) throw new RuntimeException('Could not leave update maintenance mode.', 0, $error);
        throw $error;
    } finally {
        umask($oldUmask);
    }
}
