const CACHE = 'wl-shell-v18';
const SONGS = 'wl-songs-v9';
const PRIVATE = 'wl-offline-home-v1';
const SHELL = ['offline.html', 'assets/langs.js', 'assets/header.css', 'assets/header.js', 'assets/branding.js', 'assets/theme.css', 'assets/theme.js', 'assets/search-feedback.js', 'assets/song-layout.js', 'assets/captcha.js', 'assets/datepick.js', 'assets/session.js', 'assets/pwa.js', 'assets/media-player.js', 'assets/icons/icon-192.png'];
const appClients = new Set();
const offlineClients = new Set();
let privateQueue = Promise.resolve();
const at = (path) => new URL(path, self.registration.scope).href;
const privateTask = (task) => {
    const result = privateQueue.then(task);
    privateQueue = result.catch((error) => console.error('Offline snapshot operation failed', error));
    return result;
};
async function clearPrivate() {
    await caches.delete(PRIVATE);
    await caches.delete(SONGS);
}
async function rememberAccount(data, savedAt = null) {
    const cache = await caches.open(PRIVATE);
    const previous = await cache.match(at('auth.php?action=me'));
    let previousSavedAt;
    if (previous) {
        const old = await previous.json();
        if (old.user.id !== data.user.id || old.can_access_songs !== data.can_access_songs) await clearPrivate();
        else previousSavedAt = old.saved_at;
    }
    // Offline identity is display-only: never persist CSRF tokens, CAPTCHA or setup state.
    const saved = { user: data.user, can_access_songs: data.can_access_songs, prefs: data.prefs, csrf: '', offline: true, saved_at: savedAt ?? previousSavedAt };
    await (await caches.open(PRIVATE)).put(at('auth.php?action=me'), Response.json(saved));
}
async function warmHome() {
    const response = await fetch(at('auth.php?action=me'), { credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(10000) });
    if (!response.ok) throw new Error(`Account snapshot failed (${response.status})`);
    const data = await response.json();
    if (!data.user) { await clearPrivate(); return; }
    await rememberAccount(data);
    const home = await fetch(at('./'), { credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(10000) });
    const upcoming = await fetch(at('services.php?action=upcoming'), { credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(10000) });
    if (home.redirected || [401, 403].includes(home.status) || [401, 403].includes(upcoming.status)) { await clearPrivate(); return; }
    if (!home.ok || !upcoming.ok) throw new Error('Upcoming service snapshot could not be refreshed');
    const cache = await caches.open(PRIVATE);
    await cache.put(at('./'), home);
    await cache.put(at('services.php?action=upcoming'), upcoming);
    await rememberAccount(data, new Date().toISOString());
}
self.addEventListener('message', (event) => {
    if (event.data?.type === 'app-version') {
        if (!event.source || new URL(event.source.url).origin !== self.location.origin || !/^[a-f0-9]{64}$/.test(event.data.version)) return;
        event.waitUntil(privateTask(async () => {
            const cache = await caches.open(CACHE);
            const key = at('__app-version');
            const previous = await cache.match(key);
            if (!previous || await previous.text() !== event.data.version) {
                await caches.delete(SONGS);
                await cache.put(key, new Response(event.data.version));
            }
            event.ports[0]?.postMessage({ ok: true });
        }).catch((error) => {
            console.error('App version cache update failed', error);
            event.ports[0]?.postMessage({ ok: false });
        }));
        return;
    }
    if (!['offline-home', 'offline-connection'].includes(event.data?.type)) return;
    const source = event.source;
    if (!source || new URL(source.url).origin !== self.location.origin) return;
    if (event.data.installed) appClients.add(source.id);
    else appClients.delete(source.id);
    if (event.data.online === false) offlineClients.add(source.id);
    else offlineClients.delete(source.id);
    if (event.data.type === 'offline-connection') return;
    event.waitUntil(privateTask(async () => {
        if (event.data.installed) await warmHome();
        event.ports[0]?.postMessage({ ok: true });
    }).catch((error) => {
        console.error('Offline preparation failed', error);
        event.ports[0]?.postMessage({ ok: false });
    }));
});

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE && k !== SONGS && k !== PRIVATE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

// Pages and API calls always go to the network (they are per-user); only static assets and the offline page are cached.
self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (url.origin !== location.origin) return;
    const action = url.searchParams.get('action');
    const auth = url.pathname.endsWith('/auth.php');
    const installed = appClients.has(event.clientId) || (request.mode === 'navigate' && url.searchParams.get('source') === 'pwa');
    if (installed && event.resultingClientId) appClients.add(event.resultingClientId);
    const offline = !self.navigator.onLine || offlineClients.has(event.clientId);
    if (offline && event.resultingClientId) offlineClients.add(event.resultingClientId);
    const network = (input, options = {}) => offline
        ? Promise.reject(new TypeError('Device is offline'))
        : fetch(input, { ...options, signal: AbortSignal.timeout(10000) });
    if (request.method !== 'GET') {
        if (auth && ['login', 'verify', 'logout', 'signup'].includes(action)) {
            event.respondWith(privateTask(async () => { await clearPrivate(); return network(request); }));
        }
        return;
    }
    if (auth && ['me', 'session'].includes(action)) {
        event.respondWith((async () => {
            let response;
            try { response = await network(request); }
            catch (error) {
                if (!installed) throw error;
                await privateQueue;
                const cached = await (await caches.open(PRIVATE)).match(at('auth.php?action=me'));
                if (!cached) throw error;
                return action === 'me' ? cached : Response.json({ signed_in: null, offline: true });
            }
            if (response.ok) {
                const data = await response.clone().json();
                await privateTask(async () => {
                    if ((action === 'me' && !data.user) || data.signed_in === false) await clearPrivate();
                    else if (action === 'me' && installed) await rememberAccount(data);
                    else if (action === 'me') {
                        const old = await (await caches.open(PRIVATE)).match(at('auth.php?action=me'));
                        if (old) {
                            const saved = await old.json();
                            if (saved.user.id !== data.user.id || saved.can_access_songs !== data.can_access_songs) await clearPrivate();
                        }
                    }
                });
            } else if ([401, 403].includes(response.status)) await privateTask(clearPrivate);
            return response;
        })());
        return;
    }
    if (installed && url.pathname.endsWith('/services.php') && action === 'upcoming') {
        event.respondWith((async () => {
            let response;
            try { response = await network(request); }
            catch (error) {
                await privateQueue;
                const cached = await (await caches.open(PRIVATE)).match(at('services.php?action=upcoming'));
                if (cached) return cached;
                throw error;
            }
            if ([401, 403].includes(response.status)) await privateTask(clearPrivate);
            // Warm-up stores the matching account, HTML and service together.
            return response;
        })());
        return;
    }
    // Play mode (play=1) songs: answer from the cache at once and refresh it in the background, so they also open offline.
    if (url.searchParams.has('play') && (url.pathname.endsWith('/api.php') || url.pathname.endsWith('/song'))) {
        event.respondWith(caches.open(SONGS).then(async (cache) => {
            const cached = await cache.match(request);
            const refresh = network(request).then((response) => { if (response.ok) cache.put(request, response.clone()); return response; });
            if (cached) { refresh.catch(() => {}); return cached; }
            return refresh;
        }));
        return;
    }
    if (request.mode === 'navigate') {
        event.respondWith(network(request).catch(async () => {
            if (installed) {
                await privateQueue;
                const home = await (await caches.open(PRIVATE)).match(at('./'));
                if (home) {
                    const headers = new Headers(home.headers);
                    headers.set('X-OpenPlanner-Offline', '1');
                    return new Response(await home.text(), { headers });
                }
            }
            return caches.match('offline.html');
        }));
        return;
    }
    if (url.pathname.includes('/assets/')) {
        event.respondWith(caches.open(CACHE).then(async (cache) => {
            // Network first so edits show up immediately; the cache is only the offline fallback.
            const response = network(request, { cache: 'no-cache' }).then((response) => { if (response.ok) cache.put(request, response.clone()); return response; });
            return response.catch(() => cache.match(request, { ignoreSearch: true }));
        }));
    }
});

// Pushes carry no payload: ask the server what is waiting, then show it.
self.addEventListener('push', (event) => {
    event.waitUntil((async () => {
        let items = [];
        let brandName = 'OpenPlanner';
        try {
            const response = await fetch('push.php?action=inbox', { credentials: 'same-origin' });
            if (response.ok) {
                const data = await response.json();
                items = data.items || [];
                if (typeof data.brand_name === 'string' && data.brand_name) brandName = data.brand_name;
            }
        } catch (error) { /* offline: fall through to the generic notice */ }
        if (!items.length) items = [{ id: 0, text: brandName, url: 'schedule.php' }];
        await Promise.all(items.map((item) => self.registration.showNotification(item.organization ? `${item.organization} · ${brandName}` : brandName, {
            body: item.text, icon: 'assets/icons/icon-192.png', badge: 'assets/icons/icon-192.png', tag: item.id ? 'n' + item.id : 'wl', data: { url: item.url },
        })));
    })());
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || 'schedule.php', self.registration.scope).href;
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
        for (const client of windows) if ('focus' in client) { client.navigate(target); return client.focus(); }
        return self.clients.openWindow(target);
    }));
});
