<?php
declare(strict_types=1);

// Web Push (VAPID) to installed web app users. Pushes carry no payload: the service worker wakes up and fetches
// the user's pending messages from push.php?action=inbox, so no payload encryption is required.

function validPushEndpoint(string $endpoint): bool
{
    if (strlen($endpoint) > 1008 || preg_match('/[\x00-\x20\x7f]/', $endpoint) || !filter_var($endpoint, FILTER_VALIDATE_URL)) {
        return false;
    }
    $parts = parse_url($endpoint);
    if (!$parts || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['fragment']) || (isset($parts['port']) && $parts['port'] !== 443)
        || empty($parts['path']) || $parts['path'] === '/') {
        return false;
    }
    $host = strtolower($parts['host'] ?? '');
    return in_array($host, ['fcm.googleapis.com', 'android.googleapis.com', 'updates.push.services.mozilla.com'], true)
        || preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+(?:push\.apple\.com|notify\.windows\.com)$/', $host) === 1;
}

function b64url(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function vapidKeys(PDO $db): array
{
    $rows = $db->query("SELECT name, value FROM app_settings WHERE name IN ('vapid_private', 'vapid_public')")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!empty($rows['vapid_private']) && !empty($rows['vapid_public'])) {
        return ['private' => $rows['vapid_private'], 'public' => $rows['vapid_public']];
    }
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if (!$key) {
        throw new RuntimeException('OpenSSL could not create a VAPID key.');
    }
    openssl_pkey_export($key, $pem);
    $ec = openssl_pkey_get_details($key)['ec'];
    $public = b64url("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT));
    $insert = $db->prepare('INSERT IGNORE INTO app_settings (name, value) VALUES (?, ?)');
    $insert->execute(['vapid_private', $pem]);
    $insert->execute(['vapid_public', $public]);
    // Re-read so concurrent first requests agree on one key pair.
    return vapidKeys($db);
}

function derToRawSignature(string $der): string
{
    $offset = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7f : 0);
    $parts = [];
    for ($i = 0; $i < 2; $i++) {
        $length = ord($der[$offset + 1]);
        $parts[] = str_pad(ltrim(substr($der, $offset + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
        $offset += 2 + $length;
    }
    return $parts[0] . $parts[1];
}

function vapidHeader(PDO $db, string $endpoint): string
{
    $keys = vapidKeys($db);
    $parts = parse_url($endpoint);
    $audience = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
    $subject = (string) (config()['notify']['vapid_subject'] ?? 'mailto:admin@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $input = b64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . b64url(json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => $subject]));
    if (!openssl_sign($input, $der, $keys['private'], OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Could not sign the VAPID token.');
    }
    return 'vapid t=' . $input . '.' . b64url(derToRawSignature($der)) . ', k=' . $keys['public'];
}

// Sends a wake-up push to every device of a user. Returns the number of accepted pushes; dead subscriptions are removed.
function sendWebPush(PDO $db, int $userId): int
{
    $subs = $db->prepare('SELECT id, endpoint FROM push_subscriptions WHERE user_id = ?');
    $subs->execute([$userId]);
    $ok = 0;
    foreach ($subs->fetchAll() as $sub) {
        if (!validPushEndpoint($sub['endpoint'])) {
            error_log('Rejected untrusted Web Push subscription ' . (int) $sub['id'] . '.');
            $db->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([$sub['id']]);
            continue;
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST', 'timeout' => 10, 'ignore_errors' => true, 'content' => '', 'follow_location' => 0,
            'header' => implode("\r\n", ['Authorization: ' . vapidHeader($db, $sub['endpoint']), 'TTL: 86400', 'Urgency: high', 'Content-Length: 0']),
        ]]);
        unset($http_response_header);
        @file_get_contents($sub['endpoint'], false, $context);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            }
        }
        if ($status >= 200 && $status < 300) {
            $ok++;
        } elseif ($status === 404 || $status === 410) {
            $db->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([$sub['id']]);
        }
    }
    return $ok;
}
