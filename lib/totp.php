<?php
declare(strict_types=1);

const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function base32Encode(string $binary): string
{
    $bits = '';
    foreach (str_split($binary) as $char) {
        $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= BASE32_ALPHABET[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function base32Decode(string $text): string
{
    $bits = '';
    foreach (str_split(strtoupper(rtrim($text, '='))) as $char) {
        $position = strpos(BASE32_ALPHABET, $char);
        if ($position === false) {
            return '';
        }
        $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totpNewSecret(): string
{
    return base32Encode(random_bytes(20));
}

function totpCode(string $secret, int $step): string
{
    $hash = hash_hmac('sha1', pack('J', $step), base32Decode($secret), true);
    $offset = ord($hash[19]) & 15;
    $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
    return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
}

// Returns the matched time step, or null. Steps at or before $lastStep are rejected so a code works only once.
function totpVerify(string $secret, string $code, int $lastStep = 0, ?int $now = null): ?int
{
    $code = preg_replace('/\s+/', '', $code) ?? '';
    if (!preg_match('/^\d{6}$/', $code)) {
        return null;
    }
    $current = intdiv($now ?? time(), 30);
    for ($drift = -1; $drift <= 1; $drift++) {
        $step = $current + $drift;
        if ($step > $lastStep && hash_equals(totpCode($secret, $step), $code)) {
            return $step;
        }
    }
    return null;
}

function totpUri(string $secret, string $account, string $issuer): string
{
    return sprintf(
        'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
        rawurlencode($issuer),
        rawurlencode($account),
        $secret,
        rawurlencode($issuer)
    );
}

function normalizeRecoveryCode(string $code): string
{
    return strtolower((string) preg_replace('/[^a-z0-9]/i', '', $code));
}

function hashRecoveryCode(string $code): string
{
    return hash('sha256', normalizeRecoveryCode($code));
}

function newRecoveryCodes(int $count = 10): array
{
    $codes = [];
    for ($i = 0; $i < $count; $i++) {
        $raw = bin2hex(random_bytes(5));
        $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
    }
    return $codes;
}
