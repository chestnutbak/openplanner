<?php
declare(strict_types=1);

function applicationVersion(): string
{
    static $version;
    if ($version !== null) return $version;
    $root = dirname(__DIR__);
    $files = [];
    foreach (['php', 'js', 'html', 'webmanifest'] as $extension) {
        foreach (glob($root . '/*.' . $extension) as $path) {
            if (!in_array(basename($path), ['config.php', 'config.local.php'], true)) $files[] = $path;
        }
    }
    foreach (['lib', 'assets'] as $folder) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) $files[] = $file->getPathname();
        }
    }
    sort($files, SORT_STRING);
    $hash = hash_init('sha256');
    foreach ($files as $path) {
        $contents = hash_file('sha256', $path);
        if ($contents === false) throw new RuntimeException('Could not read the application version.');
        hash_update($hash, substr($path, strlen($root)) . ':' . $contents . "\n");
    }
    return $version = hash_final($hash);
}
