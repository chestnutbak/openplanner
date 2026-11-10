<?php
declare(strict_types=1);

// Browser-side hardening headers, sent once per request by every page and API entry point.
function sendSecurityHeaders(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    // Captcha providers are listed so an optional hCaptcha / reCAPTCHA / Turnstile widget can load when configured.
    $captchaScripts = 'https://js.hcaptcha.com https://hcaptcha.com https://*.hcaptcha.com https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/ https://challenges.cloudflare.com';
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' $captchaScripts; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://hcaptcha.com https://*.hcaptcha.com; "
        . "font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob:; connect-src 'self' https://hcaptcha.com https://*.hcaptcha.com https://challenges.cloudflare.com; "
        . "frame-src 'self' https://www.youtube-nocookie.com https://open.spotify.com https://hcaptcha.com https://*.hcaptcha.com https://www.google.com/recaptcha/ https://recaptcha.google.com https://challenges.cloudflare.com; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    if ($https) {
        header('Strict-Transport-Security: max-age=15552000');
    }
}

sendSecurityHeaders();
