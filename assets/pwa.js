// Installable web app support: service worker registration, install prompt and push notification opt-in.
(() => {
    const base = new URL('.', document.currentScript?.src || location.href).href.replace(/assets\/$/, '');
    let deferredPrompt = null;
    window.addEventListener('beforeinstallprompt', (event) => { event.preventDefault(); deferredPrompt = event; document.dispatchEvent(new Event('wl-pwa')); });
    window.addEventListener('appinstalled', () => { deferredPrompt = null; document.dispatchEvent(new Event('wl-pwa')); });

    const supported = 'serviceWorker' in navigator;
    const registration = supported ? navigator.serviceWorker.register(base + 'sw.js', { scope: base }).catch(() => null) : Promise.resolve(null);

    // Firefox refuses to subscribe until the worker is active, so wait for it rather than just for registration.
    const ready = async () => { await registration; return supported ? navigator.serviceWorker.ready : null; };
    const standalone = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    // Tells the server this is the installed app, which gets a 30-day session instead of the short browser one.
    document.cookie = `wl_app=${standalone() ? 1 : 0}; path=/; max-age=31536000; samesite=lax${location.protocol === 'https:' ? '; secure' : ''}`;
    const ios = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const toBytes = (b64) => Uint8Array.from(atob((b64 + '='.repeat((4 - b64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));

    async function currentSubscription() {
        const reg = await ready();
        return reg && 'pushManager' in reg ? reg.pushManager.getSubscription() : null;
    }

    window.WLPwa = {
        standalone,
        canInstall: () => !!deferredPrompt,
        needsIosHint: () => ios() && !standalone(),
        install: async () => { if (!deferredPrompt) return false; deferredPrompt.prompt(); const choice = await deferredPrompt.userChoice; deferredPrompt = null; return choice.outcome === 'accepted'; },
        // iOS only supports push for apps added to the home screen.
        pushSupported: () => supported && 'PushManager' in window && 'Notification' in window && (!ios() || standalone()),
        pushDenied: () => 'Notification' in window && Notification.permission === 'denied',
        isSubscribed: async () => !!(await currentSubscription()) && Notification.permission === 'granted',
        async enablePush(csrf) {
            if (await Notification.requestPermission() !== 'granted') throw new Error('permission');
            const reg = await ready();
            if (!reg || !('pushManager' in reg)) throw new Error('unsupported');
            const info = await (await fetch('push.php?action=key', { credentials: 'same-origin' })).json();
            const sub = (await reg.pushManager.getSubscription()) || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: toBytes(info.key) });
            const response = await fetch('push.php?action=subscribe', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ endpoint: sub.endpoint }) });
            if (!response.ok) throw new Error('subscribe');
        },
        async disablePush(csrf) {
            const sub = await currentSubscription();
            if (!sub) return;
            await fetch('push.php?action=unsubscribe', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ endpoint: sub.endpoint }) });
            await sub.unsubscribe();
        },
        test: (csrf) => fetch('push.php?action=test', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: '{}' }).then((r) => r.json()),
    };
})();
