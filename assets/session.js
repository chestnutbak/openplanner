// Protected pages return to sign-in when the server confirms that their session is gone.
(() => {
    const fetchOriginal = window.fetch.bind(window);
    const version = document.currentScript?.dataset.appVersion || document.querySelector('meta[name="app-version"]')?.content;
    let checking = null;
    let redirecting = false;
    let updating = false;

    async function refreshVersion(nextVersion) {
        if (!version || nextVersion === version || !/^[a-f0-9]{64}$/.test(nextVersion)
            || updating || redirecting || document.hidden || window.top !== window) return;
        if (document.body?.matches('.playing,.single-song-playing') || document.querySelector('dialog[open]')) return;
        if (!window.dispatchEvent(new Event('wl-before-update', { cancelable: true }))) return;
        updating = true;
        try {
            const registration = await navigator.serviceWorker?.getRegistration();
            if (registration) await registration.update();
            const worker = navigator.serviceWorker?.controller;
            if (worker) {
                await new Promise((resolve) => {
                    const channel = new MessageChannel();
                    const timer = setTimeout(() => {
                        channel.port1.close();
                        console.warn('App update cache confirmation timed out.');
                        resolve();
                    }, 3000);
                    channel.port1.onmessage = ({ data }) => {
                        clearTimeout(timer);
                        channel.port1.close();
                        if (!data.ok) console.error('App update cache could not be refreshed.');
                        resolve();
                    };
                    worker.postMessage({ type: 'app-version', version: nextVersion }, [channel.port2]);
                });
            }
        } catch (error) {
            console.error('App update preparation failed:', error);
        }
        location.reload();
    }

    function redirect() {
        if (redirecting) return;
        redirecting = true;
        let target = window;
        try {
            if (window.top.location.origin === location.origin) target = window.top;
        } catch (error) {
            console.warn('Cannot redirect the parent page after session loss.', error);
        }
        const returnTo = target.location.pathname + target.location.search + target.location.hash;
        target.location.replace(new URL(`login?return_to=${encodeURIComponent(returnTo)}`, location.href).href);
    }

    function checkSession() {
        if (redirecting || !navigator.onLine) return Promise.resolve();
        if (checking) return checking;
        checking = fetchOriginal('auth.php?action=session', { credentials: 'same-origin', cache: 'no-store' })
            .then(async (response) => {
                if (!response.ok) throw new Error(`Session check failed (HTTP ${response.status})`);
                const result = await response.json();
                if (result.offline === true) return;
                if (result.signed_in === false) redirect();
                else if (result.signed_in === true) await refreshVersion(result.version);
                else throw new Error('Invalid session check response.');
            })
            .catch((error) => { console.error('Session check unavailable:', error); })
            .finally(() => { checking = null; });
        return checking;
    }

    window.fetch = async (...args) => {
        const response = await fetchOriginal(...args);
        if (response.status === 401 && new URL(response.url, location.href).origin === location.origin) {
            void checkSession();
        }
        return response;
    };
    window.addEventListener('focus', checkSession);
    window.addEventListener('pageshow', checkSession);
    window.addEventListener('online', checkSession);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) void checkSession(); });
    setInterval(() => { if (!document.hidden) void checkSession(); }, 60000);
    void checkSession();
})();
