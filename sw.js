const CACHE = 'wl-shell-v22';
const SONGS = 'wl-songs-v9';
const PRIVATE = 'wl-offline-home-v1';
const SERVICES = 'wl-services-v1';
const SHELL = ['offline.html', 'assets/langs.js', 'assets/header.css', 'assets/header.js', 'assets/branding.js', 'assets/lucide.svg', 'assets/theme.css', 'assets/theme.js', 'assets/save-toast.js', 'assets/search-feedback.js', 'assets/song-layout.js', 'assets/captcha.js', 'assets/datepick.js', 'assets/session.js', 'assets/pwa.js', 'assets/media-player.js', 'assets/service-offline.js', 'assets/icons/icon-192.png'];
const appClients = new Set();
const offlineClients = new Set();
let privateQueue = Promise.resolve();
let privateGeneration = 0;
const at = (path) => new URL(path, self.registration.scope).href;
const privateTask = (task) => {
    const result = privateQueue.then(task);
    privateQueue = result.catch((error) => console.error('Offline snapshot operation failed', error));
    return result;
};
async function clearPrivate() {
    privateGeneration++;
    await caches.delete(PRIVATE);
    await caches.delete(SONGS);
    await caches.delete(SERVICES);
}
function serviceKey(input) {
    const url = new URL(typeof input === 'string' ? input : input.url, self.registration.scope);
    url.pathname = url.pathname.replace(/\/(plan|song)\.php$/, '/$1');
    url.searchParams.delete('source');
    if (url.pathname.endsWith('/listen.php')) { url.searchParams.delete('page'); url.searchParams.delete('stopped'); }
    url.searchParams.sort();
    return url.href;
}
async function offlinePage() {
    const cache = await caches.open(CACHE);
    const response = await cache.match(at('offline.html'));
    if (!response) throw new Error('Offline screen is not cached.');
    const stored = await cache.match(at('__site-branding'));
    if (!stored) return response;
    const brand = await stored.json();
    const safeName = brand.name.replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
    const html = (await response.text()).replaceAll('OpenPlanner', () => safeName)
        .replace('--offline-primary: #252b49', `--offline-primary: ${brand.primary}`)
        .replace('--offline-accent: #a91b30', `--offline-accent: ${brand.accent}`)
        .replace('content="#252B49"', `content="${brand.primary}"`);
    return new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}
async function cacheService(data, sourceUrl) {
    if (!Number.isSafeInteger(data.service) || data.service < 1 || !['en', 'th', 'my'].includes(data.ui)
        || !Array.isArray(data.langs) || data.langs.length < 1 || data.langs.length > 2
        || !data.langs.every((lang) => typeof lang === 'string' && /^[a-z]{2}(?:-phon)?$/.test(lang))) throw new Error('Invalid offline service request.');
    const get = async (path) => {
        const response = await fetch(at(path), { credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(15000) });
        if ([401, 403].includes(response.status)) await privateTask(clearPrivate);
        if (!response.ok || response.redirected) throw new Error(`Service snapshot request failed (${response.status})`);
        return response;
    };
    const me = await (await get('auth.php?action=me')).json();
    if (!me.user) { await privateTask(clearPrivate); throw new Error('Sign in before saving a service.'); }
    await privateTask(() => rememberAccount(me));
    const generation = privateGeneration;
    const service = (await (await get(`services.php?id=${data.service}`)).json()).service;
    if (!service || Number(service.id) !== data.service || !Array.isArray(service.songs)) throw new Error('Invalid service snapshot.');
    service.can_edit = false;
    service.can_manage_service = false;
    const savedAt = new Date().toISOString();
    const entries = [
        [`services.php?id=${data.service}`, Response.json({ service, offline: true, saved_at: savedAt })],
        ['org.php?action=orgs', await get('org.php?action=orgs')],
    ];
    const pages = new Set([`plan?org=${service.org_id}&id=${service.id}`, `plan?org=${service.org_id}&id=${service.id}&mode=play`]);
    const source = new URL(sourceUrl);
    if (source.pathname.endsWith('/listen.php') && Number(source.searchParams.get('service')) === data.service) pages.add(source.href);
    for (const song of service.songs) {
        const key = song.key ? `&key=${encodeURIComponent(song.key)}` : '';
        pages.add(`song?embed=1&play=1&id=${song.song_id}&lang=${data.ui}&service=${service.id}${key}`);
        pages.add(`song?embed=1&id=${song.song_id}&lang=${data.ui}&service=${service.id}${key}`);
        for (const play of ['', '&play=1']) {
            const path = `api.php?id=${song.song_id}&langs=${data.langs.join(',')}&ui=${data.ui}${play}`;
            const chart = await (await get(path)).json();
            if (!chart.song) throw new Error('Invalid chart in service snapshot.');
            delete chart.song.edit_hash;
            entries.push([path, Response.json(chart)]);
        }
    }
    for (const path of pages) entries.push([path, await get(path)]);
    const confirmed = await (await get('auth.php?action=me')).json();
    if (confirmed.user?.id !== me.user.id || confirmed.can_access_songs !== me.can_access_songs) {
        await privateTask(clearPrivate);
        throw new Error('Account changed while saving the service.');
    }
    // All downloads must succeed before publishing the read-only snapshot.
    await privateTask(async () => {
        if (generation !== privateGeneration) throw new Error('Account changed while saving the service.');
        const cache = await caches.open(SERVICES);
        try {
            for (const [path, response] of entries) await cache.put(serviceKey(at(path)), response);
            const account = Response.json({
                user: me.user, can_access_songs: me.can_access_songs, prefs: { ...me.prefs, ui_lang: data.ui, content_langs: data.langs }, csrf: '', offline: true, service_snapshot: true, saved_at: savedAt,
            });
            await cache.put(serviceKey(at('auth.php?action=me')), account.clone());
            await cache.put(at(`__service-account/${data.service}`), account);
            await cache.put(at(`__service-ready/${data.service}`), Response.json({ saved_at: savedAt, ui: data.ui, langs: data.langs }));
        } catch (error) {
            await caches.delete(SERVICES);
            throw error;
        }
    });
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
    if (event.data?.type === 'site-branding') {
        if (!event.source || new URL(event.source.url).origin !== self.location.origin) return;
        const { name, primary, accent } = event.data;
        if (typeof name !== 'string' || name.length > 60 || !/^#[a-f0-9]{6}$/i.test(primary) || !/^#[a-f0-9]{6}$/i.test(accent)) return;
        event.waitUntil(caches.open(CACHE).then((cache) => cache.put(at('__site-branding'), Response.json({ name, primary, accent }))));
        return;
    }
    if (event.data?.type === 'cache-service') {
        if (!event.source || new URL(event.source.url).origin !== self.location.origin) return;
        event.waitUntil(cacheService(event.data, event.source.url).then(() => {
            event.ports[0]?.postMessage({ ok: true });
        }).catch((error) => {
            console.error('Complete service snapshot failed', error);
            event.ports[0]?.postMessage({ ok: false });
        }));
        return;
    }
    if (event.data?.type === 'service-status') {
        if (!event.source || new URL(event.source.url).origin !== self.location.origin
            || !Number.isSafeInteger(event.data.service) || event.data.service < 1) return;
        event.waitUntil(privateTask(async () => {
            const ready = await (await caches.open(SERVICES)).match(at(`__service-ready/${event.data.service}`));
            event.ports[0]?.postMessage({ ok: !!ready });
        }));
        return;
    }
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
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE && k !== SONGS && k !== PRIVATE && k !== SERVICES).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

// Prefer live per-user responses; explicitly prepared snapshots are the offline-only fallback.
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
                await privateQueue;
                const serviceCache = await caches.open(SERVICES);
                const client = await self.clients.get(event.clientId);
                const context = new URL(client?.url || request.referrer || self.registration.scope);
                const service = /\/plan(?:\.php)?$/.test(context.pathname) ? context.searchParams.get('id') : context.searchParams.get('service');
                const serviceAccount = (service && /^\d+$/.test(service) ? await serviceCache.match(at(`__service-account/${service}`)) : null)
                    || await serviceCache.match(serviceKey(at('auth.php?action=me')));
                if (serviceAccount) return action === 'me' ? serviceAccount : Response.json({ signed_in: null, offline: true });
                if (!installed) throw error;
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
    // Saved service pages and charts stay read-only offline; live denials never use cached data.
    if (url.pathname.endsWith('/services.php') || url.pathname.endsWith('/org.php')
        || url.pathname.endsWith('/api.php') || /\/(?:plan(?:\.php)?|song(?:\.php)?|listen\.php)$/.test(url.pathname)) {
        event.respondWith((async () => {
            let response;
            try {
                response = await network(request);
            } catch (error) {
                await privateQueue;
                const cache = await caches.open(SERVICES);
                const cached = await cache.match(serviceKey(request));
                if (cached) return cached;
                const chart = await (await caches.open(SONGS)).match(request);
                if (chart) return chart;
                if (request.mode === 'navigate') return offlinePage();
                return Response.json({ error: 'This service or chart has not been saved for offline use.', code: 'offline_unavailable' }, { status: 503 });
            }
            if ([401, 403].includes(response.status)) await privateTask(clearPrivate);
            if (response.status === 404) await privateTask(async () => {
                if (await (await caches.open(SERVICES)).match(serviceKey(request))) await caches.delete(SERVICES);
                await (await caches.open(SONGS)).delete(request);
            });
            if (response.ok && !response.redirected && url.searchParams.has('play')
                && (url.pathname.endsWith('/api.php') || url.pathname.endsWith('/song'))) {
                try { await (await caches.open(SONGS)).put(request, response.clone()); }
                catch (error) { console.error('Play chart cache update failed', error); }
            }
            return response;
        })());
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
            return offlinePage();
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
