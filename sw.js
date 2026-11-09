const CACHE = 'wl-shell-v9';
const SONGS = 'wl-songs-v3';
const SHELL = ['offline.html', 'assets/langs.js', 'assets/header.css', 'assets/header.js', 'assets/branding.js', 'assets/theme.css', 'assets/theme.js', 'assets/search-feedback.js', 'assets/pwa.js', 'assets/icons/icon-192.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE && k !== SONGS).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

// Pages and API calls always go to the network (they are per-user); only static assets and the offline page are cached.
self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== location.origin) return;
    // Play mode (play=1) songs: answer from the cache at once and refresh it in the background, so they also open offline.
    if (url.searchParams.has('play') && (url.pathname.endsWith('/api.php') || url.pathname.endsWith('/song'))) {
        event.respondWith(caches.open(SONGS).then(async (cache) => {
            const cached = await cache.match(request);
            const refresh = fetch(request).then((response) => { if (response.ok) cache.put(request, response.clone()); return response; });
            if (cached) { refresh.catch(() => {}); return cached; }
            return refresh;
        }));
        return;
    }
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('offline.html')));
        return;
    }
    if (url.pathname.includes('/assets/')) {
        event.respondWith(caches.open(CACHE).then(async (cache) => {
            // Network first so edits show up immediately; the cache is only the offline fallback.
            const network = fetch(request, { cache: 'no-cache' }).then((response) => { if (response.ok) cache.put(request, response.clone()); return response; });
            return network.catch(() => cache.match(request));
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
        if (!items.length) items = [{ id: 0, text: brandName, url: 'team' }];
        await Promise.all(items.map((item) => self.registration.showNotification(item.organization ? `${item.organization} · ${brandName}` : brandName, {
            body: item.text, icon: 'assets/icons/icon-192.png', badge: 'assets/icons/icon-192.png', tag: item.id ? 'n' + item.id : 'wl', data: { url: item.url },
        })));
    })());
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || 'team', self.registration.scope).href;
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
        for (const client of windows) if ('focus' in client) { client.navigate(target); return client.focus(); }
        return self.clients.openWindow(target);
    }));
});
