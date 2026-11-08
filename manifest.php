<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/bootstrap.php';
requireUser();
require_once __DIR__ . '/lib/branding.php';

$brand = siteBranding();
$manifest = json_decode((string) file_get_contents(__DIR__ . '/manifest.webmanifest'), true, 512, JSON_THROW_ON_ERROR);
$manifest['name'] = $brand['name'];
$manifest['short_name'] = $brand['name'];
$manifest['theme_color'] = $brand['primary'];
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: private, no-store');
echo json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
