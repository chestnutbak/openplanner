// Installable web app support: service worker registration, install prompt and push notification opt-in.
(() => {
    if (window.WLPwa) return;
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
        install: async () => {
            if (!deferredPrompt) return false;
            const prompt = deferredPrompt;
            deferredPrompt = null;
            await prompt.prompt();
            const choice = await prompt.userChoice;
            document.dispatchEvent(new Event('wl-pwa'));
            return choice.outcome === 'accepted';
        },
        afterSignIn() {
            try { sessionStorage.setItem('wl_install_after_signin', '1'); }
            catch (error) { console.warn('Could not remember install invitation', error); }
        },
        requestInstall: async () => {
            if (standalone()) return;
            if (deferredPrompt) return window.WLPwa.install();
            showInstallInvitation(false);
        },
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

    function showInstallInvitation(invitation) {
        if (standalone() || document.getElementById('installInvitation')) return;
        const th = window.WL?.ui === 'th';
        const dialog = document.createElement('dialog');
        dialog.id = 'installInvitation';
        dialog.setAttribute('aria-labelledby', 'installInvitationTitle');
        dialog.style.cssText = 'max-width:420px;width:calc(100% - 48px);padding:24px;border:1px solid #ccc;border-radius:12px';
        const title = document.createElement('h2');
        title.id = 'installInvitationTitle';
        title.textContent = th ? 'ติดตั้งแอป' : 'Install app';
        const help = document.createElement('p');
        help.textContent = invitation
            ? (th ? 'ติดตั้งแอปเพื่อเปิดตารางรับใช้ได้สะดวก คุณติดตั้งภายหลังได้จากหน้าบัญชี' : 'Install the app for quick access to your schedule. You can also install later from your profile.')
            : '';
        const instructions = document.createElement('p');
        instructions.textContent = ios()
            ? (th ? 'ใน Safari แตะแชร์ แล้วเลือก “เพิ่มลงในหน้าจอโฮม” จากนั้นเปิดแอปจากหน้าจอโฮม' : 'In Safari, tap Share, then “Add to Home Screen”, and open the app from your home screen.')
            : (th ? 'เปิดเมนูเบราว์เซอร์แล้วเลือกติดตั้งแอปหรือเพิ่มลงในหน้าจอโฮม หากไม่มีตัวเลือก ให้ลองเปิดใน Chrome หรือ Edge แอปอาจติดตั้งอยู่แล้ว' : 'Use your browser menu to Install app or Add to Home Screen. If unavailable, try Chrome or Edge. The app may already be installed.');
        const install = document.createElement('button');
        install.type = 'button';
        install.className = 'button button-primary';
        install.textContent = title.textContent;
        const errorBox = document.createElement('p');
        errorBox.setAttribute('role', 'alert');
        const refresh = () => { install.hidden = !deferredPrompt; instructions.hidden = !!deferredPrompt; };
        install.addEventListener('click', async () => {
            install.disabled = true;
            try { await window.WLPwa.install(); dialog.close(); }
            catch (error) {
                console.error('App installation failed', error);
                errorBox.textContent = th ? 'ติดตั้งไม่สำเร็จ โปรดลองอีกครั้งจากเมนูเบราว์เซอร์' : 'Installation failed. Please try again from your browser menu.';
                refresh();
            } finally { install.disabled = false; }
        });
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'button';
        close.textContent = th ? 'ปิด' : (invitation ? 'Not now' : 'Close');
        close.addEventListener('click', () => dialog.close());
        dialog.append(title, help, instructions, install, close, errorBox);
        dialog.addEventListener('close', () => {
            document.removeEventListener('wl-pwa', refresh);
            dialog.remove();
        }, { once: true });
        document.addEventListener('wl-pwa', refresh);
        refresh();
        document.body.append(dialog);
        dialog.showModal();
    }

    async function inviteAfterSignIn() {
        try {
            if (sessionStorage.getItem('wl_install_after_signin') !== '1') return;
            if (!window.WL) return;
            const session = await window.WL.sessionInfo();
            if (!session.user) return;
            sessionStorage.removeItem('wl_install_after_signin');
            const key = `wl_install_invited_${session.user.id}`;
            if (standalone() || localStorage.getItem(key)) return;
            showInstallInvitation(true);
            localStorage.setItem(key, '1');
        } catch (error) { console.warn('Could not show install invitation', error); }
    }
    inviteAfterSignIn();
})();
