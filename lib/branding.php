<?php
declare(strict_types=1);

const DEFAULT_BRANDING = ['name' => 'OpenPlanner', 'primary' => '#252b49', 'accent' => '#a91b30'];
const BRAND_COLORS = [
    'navy' => '#252b49',
    'blue' => '#00096f',
    'ocean' => '#004080',
    'teal' => '#115e59',
    'forest' => '#166534',
    'purple' => '#6b21a8',
    'plum' => '#86198f',
    'crimson' => '#a91b30',
    'rust' => '#9a3412',
    'slate' => '#334155',
];

function siteBranding(bool $strict = false): array
{
    static $branding;
    if ($branding !== null) return $branding;
    $branding = DEFAULT_BRANDING;
    try {
        $connection = db();
        if (!(int) $connection->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_settings'")->fetchColumn()) return $branding;
        $rows = $connection->query("SELECT name, value FROM app_settings WHERE name IN ('brand_name', 'brand_primary', 'brand_accent')")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $error) {
        if ($strict) throw $error;
        error_log('Site branding could not be loaded: ' . $error->__toString());
        return $branding;
    }
    foreach ($branding as $key => $_) {
        if (!isset($rows['brand_' . $key])) continue;
        $value = $rows['brand_' . $key];
        if ($key !== 'name' && (!preg_match('/^#[0-9a-fA-F]{6}$/', $value) || brandContrast($value) < 4.5)) {
            error_log('Invalid stored site branding color: ' . $key);
            continue;
        }
        $branding[$key] = $value;
    }
    return $branding;
}

function brandContrast(string $color): float
{
    $channels = [];
    foreach ([1, 3, 5] as $offset) {
        $value = hexdec(substr($color, $offset, 2)) / 255;
        $channels[] = $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    }
    return 1.05 / ($channels[0] * 0.2126 + $channels[1] * 0.7152 + $channels[2] * 0.0722 + 0.05);
}

function validateBranding(array $input): array
{
    $name = $input['name'] ?? null;
    if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 60 || preg_match('/[\x00-\x1f\x7f<>]/', $name)) {
        fail('invalid', 'Enter a display name of 1-60 characters without markup or control characters.');
    }
    $result = ['name' => trim($name)];
    foreach (['primary', 'accent'] as $key) {
        $value = $input[$key] ?? null;
        if (!is_string($value) || !preg_match('/^#[0-9a-fA-F]{6}$/', $value)) fail('invalid', 'Choose valid six-digit hex colors.');
        if (brandContrast($value) < 4.5) fail('contrast', 'Both colors must have at least 4.5:1 contrast against white. Choose a darker color.');
        $result[$key] = strtolower($value);
    }
    return $result;
}
