<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/orgs.php';
require_once __DIR__ . '/lib/songs.php';
require_once __DIR__ . '/lib/branding.php';

$user = requirePageUser();
$serviceId = filter_var($_GET['service'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$songId = filter_var($_GET['song'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$kind = (string) ($_GET['kind'] ?? '');
$language = (string) ($_GET['lang'] ?? '');
if (!$serviceId || !$songId || !in_array($kind, ['youtube', 'spotify'], true) || !validLang($language)) {
    fail('invalid', 'Choose a service recording.', 422);
}
$database = db();
$find = $database->prepare('SELECT s.org_id FROM services s JOIN service_songs ss ON ss.service_id = s.id WHERE s.id = ? AND ss.song_id = ? LIMIT 1');
$find->execute([$serviceId, $songId]);
$orgId = $find->fetchColumn();
if (!$orgId) fail('not_found', 'Service recording not found.', 404);
requireOrg($database, $user, (int) $orgId);
if (!canAccessPlans($database, $user, (int) $orgId)) fail('forbidden', 'You do not have permission to view this song plan.', 403);
$versions = loadVersions($database, $songId);
$mediaUrl = $versions[$language][$kind] ?? '';
if ($mediaUrl === '' || cleanMediaUrl($mediaUrl, $kind) === null) fail('not_found', 'Service recording not found.', 404);
$pref = $database->prepare('SELECT ui_lang FROM users WHERE id = ?');
$pref->execute([$user['id']]);
$thai = $pref->fetchColumn() === 'th';
$brand = siteBranding();
$initialPage = 'plan?org=' . (int) $orgId . '&id=' . $serviceId;
$initial = ['page' => $initialPage, 'service' => $serviceId, 'song' => ['song_id' => $songId, 'title' => $versions[$language]['title']], 'media' => ['kind' => $kind, 'lang' => $language, 'url' => $mediaUrl]];
session_write_close();
?>
<!doctype html>
<html lang="<?= $thai ? 'th' : 'en' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="app-version" content="<?= applicationVersion() ?>">
    <title><?= htmlspecialchars($brand['name'], ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="manifest" href="manifest.php">
    <link rel="stylesheet" href="assets/theme.css">
    <script src="assets/theme.js"></script>
    <script src="assets/media-player.js"></script>
    <script src="assets/service-offline.js"></script>
    <script src="assets/session.js"></script>
    <style>
        :root { --white: #fff; --ink: <?= $brand['primary'] ?>; --navy: <?= $brand['primary'] ?>; --crimson: <?= $brand['accent'] ?>; --line: #d5d8dc; }
        * { box-sizing: border-box; }
        body { margin: 0; height: 100dvh; color: var(--ink); background: var(--white); font: 14px system-ui, sans-serif; }
        #appFrame { display: block; width: 100%; height: 100%; min-width: 0; min-height: 0; border: 0; }
        #listeningPanel { position: fixed; right: max(12px, env(safe-area-inset-right)); bottom: max(12px, env(safe-area-inset-bottom)); z-index: 100; width: min(360px, calc(100% - 24px)); max-height: 65dvh; padding: 8px; border: 1px solid var(--line); border-radius: 8px; box-shadow: 0 8px 28px rgb(0 0 0 / 28%); background: var(--white); overflow-y: auto; }
        .player-head { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; }
        #recordingTitle { flex: 1; min-width: 0; margin: 0; font-size: 14px; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
        #providerIcon svg { display: block; width: 24px; height: 24px; }
        button, a { color: inherit; }
        button { flex: none; min-width: 44px; min-height: 44px; background: var(--white); border: 1px solid var(--line); border-radius: 6px; cursor: pointer; font: inherit; }
        button:focus-visible, a:focus-visible { outline: 3px solid var(--crimson); outline-offset: 2px; }
        #providerFrame { display: block; width: 100%; border: 0; border-radius: 6px; height: 200px; }
        #providerFrame.spotify { height: 152px; }
        .player-links { display: flex; gap: 12px; align-items: center; margin-top: 6px; }
        .player-links a { display: inline-flex; min-height: 32px; align-items: center; }
        #playerError { color: #b51c34; }
        [hidden] { display: none !important; }
        @media (max-width: 1250px) {
            #listeningPanel { bottom: calc(86px + env(safe-area-inset-bottom)); }
        }
    </style>
</head>
<body>
    <iframe id="appFrame" title="<?= $thai ? 'OpenPlanner — หน้าปัจจุบัน' : 'OpenPlanner — current page' ?>" allow="fullscreen"></iframe>
    <aside id="listeningPanel" aria-label="<?= $thai ? 'เครื่องเล่นเพลง' : 'Listening player' ?>">
        <div class="player-head">
            <span id="providerIcon"></span>
            <h1 id="recordingTitle"></h1>
            <button type="button" id="stopListening" aria-label="<?= $thai ? 'ปิดเครื่องเล่นและหยุดเล่น' : 'Close player and stop playback' ?>"><?= $thai ? 'ปิด' : 'Close' ?></button>
        </div>
        <div id="providerSlot"></div>
        <p id="playerError" role="alert" hidden></p>
        <div class="player-links">
            <a id="openProvider" target="_blank" rel="noopener noreferrer"></a>
            <span><?= $thai ? 'อาจเล่นได้เฉพาะตัวอย่าง' : 'Previews may apply' ?></span>
        </div>
    </aside>
    <script type="application/json" id="initialRecording"><?= json_encode($initial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script>
    (() => {
        const app = document.getElementById('appFrame');
        const panel = document.getElementById('listeningPanel');
        let preparedService = false;
        const initial = JSON.parse(document.getElementById('initialRecording').textContent);
        const thai = document.documentElement.lang === 'th';
        const pages = new Set(['', 'index', 'index.php', 'songs', 'songs.php', 'song', 'song.php', 'plan', 'plan.php', 'team', 'team.php', 'schedule.php', 'organization_services.php', 'planner.php', 'people.php', 'teams.php', 'access.php', 'login', 'login.php', 'admin', 'admin.php', 'profile.php', 'policies.php']);
        const base = new URL('.', location.href);
        function safePage(value) {
            const url = new URL(value, base);
            return url.origin === base.origin && url.pathname.startsWith(base.pathname)
                && pages.has(url.pathname.slice(base.pathname.length)) ? url : null;
        }
        function updateRoute(song, media, service) {
            const url = new URL(location.href);
            url.searchParams.set('service', service);
            url.searchParams.set('song', song.song_id);
            url.searchParams.set('kind', media.kind);
            url.searchParams.set('lang', media.lang);
            history.replaceState(null, '', url);
        }
        function open(song, media, service) {
            const src = WLMedia.source(media);
            const provider = media.kind === 'spotify' ? 'Spotify' : 'YouTube';
            const title = song.display_title || song.titles?.[media.lang] || song.title;
            panel.hidden = false;
            document.body.classList.remove('player-closed');
            document.getElementById('recordingTitle').textContent = `${provider} · ${title}`;
            document.getElementById('providerIcon').replaceChildren(WLMedia.icon(media.kind));
            const external = document.getElementById('openProvider');
            external.href = media.url;
            external.textContent = thai ? `เปิดใน ${provider}` : `Open in ${provider}`;
            if (!src) throw new Error('This recording cannot be embedded.');
            const slot = document.getElementById('providerSlot');
            if (slot.firstElementChild?.getAttribute('src') !== src) {
                const frame = document.createElement('iframe');
                frame.id = 'providerFrame';
                frame.className = media.kind;
                frame.src = src;
                frame.title = `${provider}: ${title}`;
                frame.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
                frame.allowFullscreen = true;
                frame.referrerPolicy = 'strict-origin-when-cross-origin';
                slot.replaceChildren(frame);
            }
            updateRoute(song, media, service);
            const route = new URL(location.href);
            route.searchParams.delete('stopped');
            history.replaceState(null, '', route);
            if (app.contentWindow.WL) WLServiceOffline.prepare(service, app.contentWindow.WL.ui, app.contentWindow.WL.content, panel);
        }
        window.WLListening = Object.freeze({ open });
        document.getElementById('stopListening').addEventListener('click', () => {
            document.getElementById('providerSlot').replaceChildren();
            panel.hidden = true;
            document.body.classList.add('player-closed');
            const route = new URL(location.href);
            route.searchParams.set('stopped', '1');
            history.replaceState(null, '', route);
            app.focus();
        });
        window.addEventListener('wl-before-update', (event) => {
            if (document.getElementById('providerFrame')
                || app.contentDocument?.querySelector('dialog[open]')
                || app.contentDocument?.body.matches('.playing,.single-song-playing')
                || !app.contentWindow.dispatchEvent(new Event('wl-before-update', { cancelable: true }))) event.preventDefault();
        });
        window.addEventListener('beforeunload', (event) => {
            if (app.contentWindow && !app.contentWindow.dispatchEvent(new Event('wl-before-update', { cancelable: true }))) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
        function syncRoute() {
            const current = safePage(app.contentWindow.location.href);
            if (!current) return;
            document.title = app.contentDocument.title;
            const url = new URL(location.href);
            url.searchParams.set('page', current.pathname.slice(base.pathname.length) + current.search + current.hash);
            history.replaceState(null, '', url);
            return true;
        }
        window.addEventListener('popstate', () => { setTimeout(syncRoute, 0); });
        app.addEventListener('load', () => {
            if (!syncRoute()) return;
            if (!preparedService) {
                preparedService = true;
                WLServiceOffline.prepare(Number(new URL(location.href).searchParams.get('service')), app.contentWindow.WL?.ui || (thai ? 'th' : 'en'), app.contentWindow.WL?.content || [initial.media.lang], panel);
            }
            app.contentWindow.addEventListener('pageshow', syncRoute);
            app.contentWindow.addEventListener('wl-auth', async () => {
                try {
                    const response = await fetch('auth.php?action=session', { cache: 'no-store', credentials: 'same-origin' });
                    if (!response.ok) throw new Error(`Account check failed (${response.status})`);
                    if ((await response.json()).signed_in === false) {
                        document.getElementById('providerSlot').replaceChildren();
                        location.replace('login');
                    }
                } catch (error) { console.error('Listening account check unavailable:', error); }
            });
        });
        try {
            if (new URL(location.href).searchParams.get('stopped') === '1') {
                panel.hidden = true;
                document.body.classList.add('player-closed');
            } else open(initial.song, initial.media, initial.service);
        } catch (error) {
            console.error('Listening player unavailable:', error);
            const message = document.getElementById('playerError');
            message.textContent = thai ? 'ไม่สามารถเปิดเครื่องเล่น กรุณาใช้ลิงก์บริการภายนอก' : 'Player unavailable. Use the external provider link.';
            message.hidden = false;
        }
        const target = safePage(new URL(location.href).searchParams.get('page') ?? initial.page);
        app.src = (target || new URL(initial.page, base)).href;
    })();
    </script>
</body>
</html>
