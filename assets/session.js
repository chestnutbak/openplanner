// Protected pages return to sign-in when the server confirms that their session is gone.
(() => {
    const fetchOriginal = window.fetch.bind(window);
    let checking = null;
    let redirecting = false;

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
                else if (result.signed_in !== true) throw new Error('Invalid session check response.');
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
