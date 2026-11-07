<?php
declare(strict_types=1);

// Protection for public forms (sign in, registration, suggested edits, support): a hidden honeypot field, a minimum fill time,
// a spam text filter and an optional hCaptcha / reCAPTCHA v2 / Cloudflare Turnstile check. The captcha stays off until
// 'captcha' => ['provider' => 'hcaptcha' | 'recaptcha' | 'turnstile', 'site_key' => '...', 'secret' => '...'] is set in config.local.php.

const CAPTCHA_PROVIDERS = [
    'hcaptcha' => 'https://api.hcaptcha.com/siteverify',
    'recaptcha' => 'https://www.google.com/recaptcha/api/siteverify',
    'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
];
const ANTISPAM_MIN_SECONDS = 3;
const LOGIN_CAPTCHA_AFTER = 3;

function captchaConfig(): ?array
{
    $c = config()['captcha'] ?? null;
    if (!is_array($c) || !isset(CAPTCHA_PROVIDERS[(string) ($c['provider'] ?? '')]) || ($c['site_key'] ?? '') === '' || ($c['secret'] ?? '') === '') {
        return null;
    }
    return ['provider' => (string) $c['provider'], 'site_key' => (string) $c['site_key'], 'secret' => (string) $c['secret']];
}

// What the browser needs to draw the widget; never includes the secret.
function captchaPublic(): ?array
{
    $c = captchaConfig();
    return $c ? ['provider' => $c['provider'], 'site_key' => $c['site_key']] : null;
}

function captchaVerify(string $token): bool
{
    $c = captchaConfig();
    if (!$c) {
        return true;
    }
    if ($token === '' || strlen($token) > 4096) {
        return false;
    }
    $body = http_build_query(['secret' => $c['secret'], 'response' => $token, 'remoteip' => clientIp()]);
    $raw = false;
    if (function_exists('curl_init')) {
        $curl = curl_init(CAPTCHA_PROVIDERS[$c['provider']]);
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5]);
        $raw = curl_exec($curl);
        curl_close($curl);
    } else {
        $raw = @file_get_contents(CAPTCHA_PROVIDERS[$c['provider']], false, stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => $body, 'timeout' => 8,
        ]]));
    }
    $result = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($result) && ($result['success'] ?? false) === true;
}

// Fails the request unless the captcha was solved. Does nothing while no captcha is configured.
function requireCaptcha(array $input): void
{
    if (!captchaConfig()) {
        return;
    }
    if (!captchaVerify((string) ($input['captcha'] ?? ''))) {
        respond(['error' => 'Please complete the verification and try again.', 'code' => 'captcha_required', 'captcha' => captchaPublic()], 400);
    }
}

// Sign-in asks for the captcha only after repeated failures from the same address, so normal logins are not slowed down.
function loginNeedsCaptcha(): bool
{
    if (!captchaConfig()) {
        return false;
    }
    $count = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE scope LIKE \'u:%\' AND ip = ? AND created_at >= ?');
    $count->execute([clientIp(), date('Y-m-d H:i:s', time() - LOGIN_WINDOW_SECONDS)]);
    return (int) $count->fetchColumn() >= LOGIN_CAPTCHA_AFTER;
}

// A real person takes a few seconds to fill a form; the session clock starts when the page first asks who is signed in.
function markFormSeen(): void
{
    startSession();
    $_SESSION['seen_at'] ??= time();
}

function requireHumanSpeed(): void
{
    startSession();
    $seen = (int) ($_SESSION['seen_at'] ?? 0);
    if ($seen > 0 && time() - $seen < ANTISPAM_MIN_SECONDS) {
        fail('too_fast', 'That was very quick. Please wait a moment and try again.', 429);
    }
}

// The honeypot field is hidden from people; bots fill it in.
function honeypotTripped(array $input): bool
{
    return trim((string) ($input['website'] ?? '')) !== '';
}

function countLinks(string $text): int
{
    return (int) preg_match_all('~(?:https?://|www\.)\S+|\b[a-z0-9-]+\.(?:com|net|org|ru|cn|xyz|top|info|biz|site|online|click|link)\b~iu', $text);
}

function hasSpamWords(string $text): bool
{
    return (bool) preg_match('/\b(casino|viagra|cialis|porn|xxx|bitcoin|crypto|forex|backlinks?|payday loan|escort|togel|slot gacor|judi online|seo (?:service|expert)|telegram|whatsapp)\b/iu', $text);
}

// Returns why a short free-text field (name, note) looks like spam, or null. $maxLinks is how many links are tolerated.
function spamReason(string $text, int $maxLinks = 0): ?string
{
    if (countLinks($text) > $maxLinks) {
        return 'links';
    }
    if (hasSpamWords($text) || preg_match('/(.)\1{9,}/su', $text)) {
        return 'spam';
    }
    return null;
}

function rejectSpam(string $text, int $maxLinks = 0): void
{
    if (spamReason($text, $maxLinks) !== null) {
        fail('spam', 'That looks like spam. Please remove links and promotional wording and try again.', 422);
    }
}
