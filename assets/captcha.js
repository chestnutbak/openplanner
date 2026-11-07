// Optional captcha widget (hCaptcha, reCAPTCHA v2 or Cloudflare Turnstile). Does nothing when the server has no captcha configured.
// Captcha.mount(container, cfg) draws it, Captcha.token() reads the answer, Captcha.reset() clears it after a failed attempt.
window.Captcha = (function () {
    const SCRIPTS = {
        hcaptcha: ['https://js.hcaptcha.com/1/api.js?render=explicit', () => window.hcaptcha],
        recaptcha: ['https://www.google.com/recaptcha/api.js?render=explicit', () => window.grecaptcha],
        turnstile: ['https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', () => window.turnstile],
    };
    const loaded = {};
    const widgets = new WeakMap();

    function load(provider) {
        if (loaded[provider]) {
            return loaded[provider];
        }
        const [src, api] = SCRIPTS[provider];
        loaded[provider] = new Promise((resolve, reject) => {
            const ready = () => {
                const lib = api();
                if (lib && typeof lib.render === 'function') {
                    resolve(lib);
                    return true;
                }
                return false;
            };
            const script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onerror = () => reject(new Error('captcha'));
            script.onload = () => {
                // reCAPTCHA needs a moment after load before render exists.
                let tries = 0;
                const timer = setInterval(() => {
                    if (ready() || ++tries > 50) {
                        clearInterval(timer);
                    }
                }, 100);
            };
            document.head.appendChild(script);
        });
        return loaded[provider];
    }

    function mount(container, cfg) {
        if (!container || !cfg || !SCRIPTS[cfg.provider] || widgets.has(container)) {
            return Promise.resolve();
        }
        container.classList.add('captcha-box');
        return load(cfg.provider).then((lib) => {
            if (widgets.has(container)) {
                return;
            }
            const holder = document.createElement('div');
            container.appendChild(holder);
            widgets.set(container, { lib, id: lib.render(holder, { sitekey: cfg.site_key }), holder });
        }).catch(() => {
            container.textContent = 'Verification could not load. Please reload the page.';
        });
    }

    function token(container) {
        const w = container && widgets.get(container);
        return w ? (w.lib.getResponse(w.id) || '') : '';
    }

    function reset(container) {
        const w = container && widgets.get(container);
        if (w) {
            w.lib.reset(w.id);
        }
    }

    return { mount, token, reset };
})();
