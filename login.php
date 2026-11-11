<?php require_once __DIR__ . '/lib/security.php'; require_once __DIR__ . '/lib/header.php'; ?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#252B49">
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="robots" content="noindex">
    <title>OpenPlanner</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700&family=Open+Sans:wght@400;600&family=Roboto:wght@400;500;600;700&family=Varela+Round&display=swap">
    <link rel="stylesheet" href="assets/header.css">
    <style>
        :root { color-scheme: light; --white: #fff; --ink: #000; --text: #626262; --muted: #7a7a7a; --line: #d5d8dc; --navy: #252B49; --crimson: #A91B30; --link: #3D4459; --soft: #f4f4f6; --brand-gradient: linear-gradient(130deg, #252B49 0%, #A91B30 100%); --heading-font: "Roboto", "Noto Sans Thai", sans-serif; }
        * { box-sizing: border-box; }
        body { display: flex; min-width: 0; min-height: 100vh; flex-direction: column; margin: 0; color: var(--text); background: var(--white); font: 15px "Open Sans", "Noto Sans Thai", sans-serif; }
        button, input, select { font: inherit; }
        button { cursor: pointer; }
        a { color: var(--link); }
        .lang-switch { display: inline-flex; overflow: hidden; border: 1px solid rgb(255 255 255 / 55%); border-radius: 5px; }
        .lang-switch button { min-width: 40px; height: 36px; padding: 0 10px; border: 0; color: white; background: transparent; font-family: "Varela Round", "Noto Sans Thai", sans-serif; }
        .lang-switch button[aria-pressed="true"] { color: var(--navy); background: white; }
        main { width: 100%; max-width: 760px; flex: 1; margin: 0 auto; padding: 40px 20px 56px; }
        h1, h2, h3 { color: var(--ink); font-family: var(--heading-font); font-weight: 600; }
        h1 { margin: 0 0 22px; font-size: 30px; }
        h2 { margin: 0 0 14px; font-size: 20px; }
        .card { margin-bottom: 22px; padding: 22px; border: 1px solid var(--line); border-radius: 5px; }
        .stack { display: grid; gap: 14px; }
        .field { display: grid; gap: 6px; }
        .field label { color: var(--link); font-size: 13px; font-weight: 600; }
        .field input, .field select { width: 100%; height: 40px; padding: 0 10px; border: 1px solid var(--line); border-radius: 5px; background: white; }
        input:focus, select:focus { border-color: var(--navy); box-shadow: 0 0 0 3px rgb(37 43 73 / 14%); outline: 0; }
        .button { display: inline-flex; min-height: 40px; align-items: center; justify-content: center; gap: 8px; padding: 0 16px; border: 1px solid var(--line); border-radius: 5px; color: var(--link); background: white; font-family: var(--heading-font); font-weight: 500; }
        .button:hover { border-color: var(--navy); color: var(--navy); }
        .button-primary { border-color: var(--navy); color: white; background: var(--navy); }
        .button-primary:hover { border-color: var(--crimson); color: white; background: var(--crimson); }
        .button-danger { color: var(--crimson); }
        .row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
        .muted { color: var(--muted); font-size: 13px; }
        .message { min-height: 22px; margin: 0; font-size: 14px; }
        .message.error { color: var(--crimson); }
        .message.ok { color: #1f7a3d; }
        .badge { display: inline-block; padding: 2px 9px; border-radius: 99px; color: white; background: var(--navy); font-size: 12px; }
        .badge.off { background: var(--muted); }
        .qr { width: 200px; height: 200px; padding: 8px; border: 1px solid var(--line); border-radius: 5px; }
        .qr svg { display: block; width: 100%; height: 100%; }
        code.secret { padding: 4px 8px; border-radius: 4px; background: var(--soft); font-size: 14px; letter-spacing: 1px; word-break: break-all; }
        .codes { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px 18px; padding: 14px; border-radius: 5px; background: var(--soft); font: 600 15px Consolas, monospace; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 9px 8px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: middle; }
        th { color: var(--link); font-size: 12px; text-transform: uppercase; }
        .table-wrap { overflow-x: auto; }
        .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .hidden { display: none !important; }
        details > summary { display: list-item; padding: 10px 0; color: var(--link); cursor: pointer; font-weight: 600; }
        details > form, details > .stack { margin-top: 14px; }
        .security-group > .card { margin: 0; padding: 0; border: 0; }
        .security-group > .card + .card { padding-top: 12px; border-top: 1px solid var(--line); }
        @media (max-width: 560px) { .form-grid, .codes { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <?php renderHeader('account', ['content' => true]); ?>
    <main id="root"></main>
    <?php renderSharedScripts(); ?>
    <script src="assets/langs.js"></script>
    <script src="assets/captcha.js"></script>
    <script src="assets/qrcode.js"></script>
    <script>
        const messages = {
            en: {
                migrations: 'Database migrations', runMigrations: 'Run migrations', pendingMigrations: 'Pending:', dbUpToDate: 'The database is up to date.',
                fileStorage: 'File storage', storageDriver: 'Current driver:', moveFiles: 'Move files to current driver', filesMoved: 'Files moved:',
                storageHelp: 'New files go to the driver set in config.local.php. Use this to move older files (database or a previous driver) onto it.',
                plannerPrompt: 'Running a church or worship team?', plannerSignup: 'Register your church',
                invitePrompt: 'You have been invited to join a team. Sign in to accept, or', inviteSignup: 'Create an account to join',
                brand: 'OpenPlanner', navSongs: 'Songs', navPlans: 'Service plans', backToSongs: 'Songs', signIn: 'Sign in', username: 'Username', password: 'Password', code: 'Authentication code',
                codeHelp: 'Enter the 6-digit code from your authenticator app, or one of your recovery codes.', verify: 'Verify', cancel: 'Cancel',
                account: 'Account', signedInAs: 'Signed in as', role_admin: 'Administrator', role_editor: 'Editor', role_user: 'User', role_planner: 'User', role_org_admin: 'User', signOut: 'Sign out',
                twofa: 'Two-factor authentication', on: 'On', off: 'Off', twofaIntro: 'Add a second step to sign-in using an authenticator app such as Google Authenticator, Microsoft Authenticator or Authy.',
                enable2fa: 'Turn on 2FA', scanQr: 'Scan this QR code with your authenticator app, or enter the key manually:', confirmCode: 'Enter the 6-digit code to confirm', confirm: 'Confirm and turn on',
                recoveryTitle: 'Save your recovery codes', recoveryHelp: 'Each code works once if you lose your device. They will not be shown again.', done: 'I have saved them',
                disable2fa: 'Turn off 2FA', regenerate: 'New recovery codes', passwordConfirm: 'Confirm with your password', changePassword: 'Change password',
                currentPassword: 'Current password', newPassword: 'New password (10+ characters)', save: 'Save', saved: 'Saved.',
                songDisplay: 'Song display', enableNashville: 'Enable Nashville Numbers', nashvilleHelp: 'Show an optional Nashville Numbers switch on songs and in Play. Minor keys use the relative major (Am = 6m). Reload open song pages after changing this setting.', nashvilleMigration: 'Apply database migration 013 to enable this setting.',
                users: 'Users', addUser: 'Add user', displayName: 'Display name', role: 'Role', status: 'Status', actions: 'Actions', active: 'Active', disabled: 'Disabled',
                create: 'Create user', created: 'User created.', disable: 'Disable', enable: 'Enable', reset2fa: 'Reset 2FA', setPassword: 'Set password', makeAdmin: 'Make admin', makeEditor: 'Make editor',
                promptPassword: 'New password for', confirmReset: 'Turn off two-factor authentication for', never: 'Never', lastLogin: 'Last sign-in', you: '(you)',
                needsSetup: 'No accounts exist yet. Create the first administrator on the setup page.', openSetup: 'Open setup page', loading: 'Loading…',
                errors: {}, network: 'Could not reach the server.', failed: 'Request failed.',
            },
            th: {
                migrations: 'การอัปเดตฐานข้อมูล', runMigrations: 'รันการอัปเดตฐานข้อมูล', pendingMigrations: 'รอดำเนินการ:', dbUpToDate: 'ฐานข้อมูลเป็นปัจจุบันแล้ว',
                fileStorage: 'ที่เก็บไฟล์', storageDriver: 'ไดรเวอร์ปัจจุบัน:', moveFiles: 'ย้ายไฟล์ไปยังไดรเวอร์ปัจจุบัน', filesMoved: 'ย้ายไฟล์แล้ว:',
                storageHelp: 'ไฟล์ใหม่จะถูกเก็บตามที่ตั้งไว้ใน config.local.php ใช้ปุ่มนี้เพื่อย้ายไฟล์เก่า (ในฐานข้อมูลหรือไดรเวอร์เดิม)',
                plannerPrompt: 'ดูแลคริสตจักรหรือทีมนมัสการ?', plannerSignup: 'ลงทะเบียนคริสตจักร',
                invitePrompt: 'คุณได้รับเชิญเข้าร่วมทีม เข้าสู่ระบบเพื่อตอบรับ หรือ', inviteSignup: 'สร้างบัญชีเพื่อเข้าร่วม',
                brand: 'OpenPlanner', navSongs: 'เพลง', navPlans: 'แผนนมัสการ', backToSongs: 'เพลง', signIn: 'เข้าสู่ระบบ', username: 'ชื่อผู้ใช้', password: 'รหัสผ่าน', code: 'รหัสยืนยันตัวตน',
                codeHelp: 'กรอกรหัส 6 หลักจากแอปยืนยันตัวตน หรือรหัสกู้คืนอย่างใดอย่างหนึ่ง', verify: 'ยืนยัน', cancel: 'ยกเลิก',
                account: 'บัญชี', signedInAs: 'เข้าสู่ระบบเป็น', role_admin: 'ผู้ดูแลระบบ', role_editor: 'ผู้แก้ไข', role_user: 'ผู้ใช้', role_planner: 'ผู้ใช้', role_org_admin: 'ผู้ใช้', signOut: 'ออกจากระบบ',
                twofa: 'การยืนยันตัวตนสองขั้นตอน', on: 'เปิด', off: 'ปิด', twofaIntro: 'เพิ่มขั้นตอนที่สองในการเข้าสู่ระบบด้วยแอปยืนยันตัวตน เช่น Google Authenticator, Microsoft Authenticator หรือ Authy',
                enable2fa: 'เปิดใช้ 2FA', scanQr: 'สแกน QR code นี้ด้วยแอปยืนยันตัวตน หรือกรอกคีย์ด้วยตนเอง:', confirmCode: 'กรอกรหัส 6 หลักเพื่อยืนยัน', confirm: 'ยืนยันและเปิดใช้งาน',
                recoveryTitle: 'บันทึกรหัสกู้คืนของคุณ', recoveryHelp: 'แต่ละรหัสใช้ได้ครั้งเดียวหากอุปกรณ์สูญหาย และจะไม่แสดงอีก', done: 'บันทึกแล้ว',
                disable2fa: 'ปิด 2FA', regenerate: 'สร้างรหัสกู้คืนใหม่', passwordConfirm: 'ยืนยันด้วยรหัสผ่านของคุณ', changePassword: 'เปลี่ยนรหัสผ่าน',
                currentPassword: 'รหัสผ่านปัจจุบัน', newPassword: 'รหัสผ่านใหม่ (อย่างน้อย 10 ตัวอักษร)', save: 'บันทึก', saved: 'บันทึกแล้ว',
                songDisplay: 'การแสดงเพลง', enableNashville: 'เปิดใช้ Nashville Numbers', nashvilleHelp: 'แสดงสวิตช์ Nashville Numbers ในหน้าเพลงและโหมดเล่น คีย์ไมเนอร์ใช้เมเจอร์คู่สัมพันธ์ (Am = 6m) โหลดหน้าเพลงที่เปิดอยู่ใหม่หลังเปลี่ยนการตั้งค่า', nashvilleMigration: 'กรุณารันการอัปเดตฐานข้อมูล 013 เพื่อเปิดใช้การตั้งค่านี้',
                users: 'ผู้ใช้', addUser: 'เพิ่มผู้ใช้', displayName: 'ชื่อที่แสดง', role: 'สิทธิ์', status: 'สถานะ', actions: 'การทำงาน', active: 'ใช้งาน', disabled: 'ปิดใช้งาน',
                create: 'สร้างผู้ใช้', created: 'สร้างผู้ใช้แล้ว', disable: 'ปิดใช้งาน', enable: 'เปิดใช้งาน', reset2fa: 'รีเซ็ต 2FA', setPassword: 'ตั้งรหัสผ่าน', makeAdmin: 'ตั้งเป็นผู้ดูแล', makeEditor: 'ตั้งเป็นผู้แก้ไข',
                promptPassword: 'รหัสผ่านใหม่สำหรับ', confirmReset: 'ปิดการยืนยันตัวตนสองขั้นตอนของ', never: 'ไม่เคย', lastLogin: 'เข้าสู่ระบบล่าสุด', you: '(คุณ)',
                needsSetup: 'ยังไม่มีบัญชี กรุณาสร้างผู้ดูแลระบบคนแรกในหน้าตั้งค่า', openSetup: 'เปิดหน้าตั้งค่า', loading: 'กำลังโหลด…',
                errors: {}, network: 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้', failed: 'คำขอล้มเหลว',
            },
        };
        const errorMessages = {
            th: {
                invalid_credentials: 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง', rate_limited: 'ลองหลายครั้งเกินไป กรุณาลองใหม่ใน 15 นาที', expired: 'หมดเวลาเข้าสู่ระบบ กรุณาเริ่มใหม่',
                invalid_code: 'รหัสไม่ถูกต้อง', weak_password: 'ใช้รหัสผ่านอย่างน้อย 10 ตัวอักษร', exists: 'ชื่อผู้ใช้นี้ถูกใช้แล้ว',
                last_admin: 'ไม่สามารถลบสิทธิ์ผู้ดูแลระบบคนสุดท้าย หรือสิทธิ์ของตัวคุณเองได้', invalid: 'ข้อมูลไม่ถูกต้อง ใช้ชื่อผู้ใช้ 3-40 ตัวอักษร (ตัวอักษร ตัวเลข จุด ขีด)',
                csrf: 'เซสชันหมดอายุ กรุณารีโหลดหน้า', unauthorized: 'กรุณาเข้าสู่ระบบ', forbidden: 'คุณไม่มีสิทธิ์ทำรายการนี้',
                server: 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้', already_enabled: 'เปิดใช้ 2FA อยู่แล้ว', not_found: 'ไม่พบข้อมูล', bad_request: 'คำขอไม่ถูกต้อง', method: 'ไม่รองรับ',
            },
        };
        Object.assign(messages.en, { preferences: 'Preferences', security: 'Security', appInstallation: 'App installation', interfaceLanguage: 'Interface language', appearance: 'Appearance' });
        Object.assign(messages.th, { preferences: 'การตั้งค่า', security: 'ความปลอดภัย', appInstallation: 'ติดตั้งแอป', interfaceLanguage: 'ภาษาเมนู', appearance: 'รูปแบบหน้าจอ' });
        let lang = WL.ui;
        const t = (key) => (messages[lang] || messages.en)[key] ?? messages.en[key] ?? key;
        const root = document.getElementById('root');
        let me = null;
        let csrf = '';
        let songPrefs = {};
        let view = { step: 'login' };

        function signInDestination() {
            const params = new URLSearchParams(location.search);
            const requested = params.has('return_to') ? params.get('return_to') : document.referrer;
            if (!requested) return './';
            try {
                const url = new URL(requested, location.href);
                const pages = /^\/(?:|index(?:\.php)?|songs(?:\.php)?|song(?:\.php)?|plan(?:\.php)?|team(?:\.php)?|admin(?:\.php)?|policies\.php|signup(?:\.php)?)\/?$/;
                if (url.origin === location.origin && pages.test(url.pathname) && !url.username && !url.password) {
                    return url.pathname + url.search + (url.hash || (params.has('return_to') ? location.hash : ''));
                }
            } catch (error) {
                console.warn('Invalid sign-in return destination.', error);
            }
            return './';
        }

        function pendingInvite() {
            const destination = new URL(signInDestination(), location.href);
            return /^\/(?:team|signup)(?:\.php)?\/?$/.test(destination.pathname) ? destination.searchParams.get('invite') || '' : '';
        }

        function h(tag, attrs = {}, ...children) {
            const node = document.createElement(tag);
            for (const [key, value] of Object.entries(attrs)) {
                if (value === false || value == null) continue;
                if (key === 'class') node.className = value;
                else if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
                else if (key === 'text') node.textContent = value;
                else node.setAttribute(key, value === true ? '' : value);
            }
            for (const child of children.flat()) if (child != null) node.append(child);
            return node;
        }
        function field(id, labelKey, attrs = {}) {
            return h('div', { class: 'field' }, h('label', { for: id, text: t(labelKey) }), h('input', { id, name: id, ...attrs }));
        }
        function showMessage(box, text, kind = 'error') { box.textContent = text; box.className = `message ${kind}`; }

        async function call(action, body = null) {
            let response;
            try {
                response = await fetch(`auth.php?action=${action}`, body === null ? { credentials: 'same-origin' } : {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                    body: JSON.stringify(body),
                });
            } catch (error) { throw new Error(t('network')); }
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                const message = (lang === 'th' && errorMessages.th[result.code]) || result.error || t('failed');
                throw Object.assign(new Error(message), { code: result.code, captcha: result.captcha });
            }
            return result;
        }
        async function refresh() {
            const result = await WL.sessionInfo();
            me = result.user; csrf = result.csrf; songPrefs = result.prefs || {}; WL.init(result); lang = WL.ui;
            if (me && pendingInvite()) {
                location.replace(`team?invite=${encodeURIComponent(pendingInvite())}`);
                return;
            }
            window.dispatchEvent(new Event('wl-auth'));
            if (result.needs_setup) view = { step: 'setup' };
            else if (!me) view = view.step === 'totp' ? view : { step: 'login' };
            else if (view.step === 'login' || view.step === 'totp' || view.step === 'setup') view = { step: 'account' };
        }
        function applyStatic() {
            document.documentElement.lang = lang;
            document.querySelectorAll('[data-i18n]').forEach((n) => { n.textContent = t(n.dataset.i18n); });
            if (me) {
                const pill = document.getElementById('accountLink');
                pill.textContent = me.display_name || me.username;
                pill.dataset.initial = Array.from(pill.textContent)[0] || '';
            }
        }
        function submitHandler(box, task) {
            return async (event) => {
                event.preventDefault();
                const form = event.currentTarget;
                const button = form.querySelector('button[type="submit"]');
                button.disabled = true;
                try { await task(new FormData(form), form); } catch (error) { showMessage(box, error.message); if (error.code === 'csrf') await refresh().catch(() => {}); } finally { button.disabled = false; }
            };
        }

        function renderLogin() {
            const invite = pendingInvite();
            const signup = `signup?lang=${encodeURIComponent(lang)}${invite ? `&invite=${encodeURIComponent(invite)}` : ''}`;
            const box = h('p', { class: 'message', role: 'alert' });
            const captchaBox = h('div', {});
            const form = h('form', { class: 'stack', onsubmit: submitHandler(box, async (data) => {
                try {
                    const result = await call('login', { username: data.get('username'), password: data.get('password'), website: data.get('website'), captcha: Captcha.token(captchaBox) });
                    if (result.step === 'totp') { view = { step: 'totp' }; return render(); }
                    window.WLPwa?.afterSignIn();
                    location.replace(signInDestination());
                } catch (error) {
                    // After repeated failures the server asks for a captcha; show it and let the person try again.
                    if (error.captcha) await Captcha.mount(captchaBox, error.captcha);
                    Captcha.reset(captchaBox);
                    throw error;
                }
            }) },
                field('username', 'username', { autocomplete: 'username', required: true, autocapitalize: 'none' }),
                field('password', 'password', { type: 'password', autocomplete: 'current-password', required: true }),
                h('div', { 'aria-hidden': 'true', style: 'position:absolute;left:-5000px;height:0;overflow:hidden' }, h('input', { name: 'website', tabindex: '-1', autocomplete: 'off' })),
                captchaBox,
                box, h('button', { class: 'button button-primary', type: 'submit', text: t('signIn') }));
            return h('div', {}, h('h1', { text: t('signIn') }), h('div', { class: 'card' }, form),
                (invite || <?= publicRegistrationEnabled() ? 'true' : 'false' ?>) ? h('p', { class: 'muted' }, t(invite ? 'invitePrompt' : 'plannerPrompt') + ' ', h('a', { href: signup, text: t(invite ? 'inviteSignup' : 'plannerSignup') })) : null);
        }
        function renderTotp() {
            const box = h('p', { class: 'message', role: 'alert' });
            const form = h('form', { class: 'stack', onsubmit: submitHandler(box, async (data) => {
                await call('verify', { code: data.get('code') });
                window.WLPwa?.afterSignIn();
                location.replace(signInDestination());
            }) },
                h('p', { class: 'muted', text: t('codeHelp') }),
                field('code', 'code', { autocomplete: 'one-time-code', required: true, autocapitalize: 'none', inputmode: 'text' }),
                box, h('div', { class: 'row' },
                    h('button', { class: 'button button-primary', type: 'submit', text: t('verify') }),
                    h('button', { class: 'button', type: 'button', text: t('cancel'), onclick: async () => { await call('logout', {}).catch(() => {}); view = { step: 'login' }; await refresh(); render(); } })));
            return h('div', {}, h('h1', { text: t('signIn') }), h('div', { class: 'card' }, form));
        }
        function renderSetupNeeded() {
            return h('div', {}, h('h1', { text: t('signIn') }), h('div', { class: 'card stack' }, h('p', { text: t('needsSetup') }), h('a', { class: 'button button-primary', href: 'setup', text: t('openSetup') })));
        }
        function recoveryView(codes) {
            return h('div', { class: 'card stack' }, h('h2', { text: t('recoveryTitle') }), h('p', { class: 'muted', text: t('recoveryHelp') }),
                h('div', { class: 'codes' }, codes.map((c) => h('span', { text: c }))),
                h('button', { class: 'button button-primary', type: 'button', text: t('done'), onclick: () => { view = { step: 'account' }; render(); } }));
        }
        function qrSvg(text) {
            const qr = qrcode(0, 'M'); qr.addData(text); qr.make();
            const wrap = h('div', { class: 'qr' }); wrap.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true }); return wrap;
        }
        function twofaCard() {
            const box = h('p', { class: 'message', role: 'alert' });
            const card = h('details', { class: 'card', open: !!view.setup }, h('summary', {}, t('twofa') + ' ', h('span', { class: `badge${me.totp_enabled ? '' : ' off'}`, text: me.totp_enabled ? t('on') : t('off') })));
            if (view.setup) {
                card.append(h('p', { text: t('scanQr') }), qrSvg(view.setup.uri), h('code', { class: 'secret', text: view.setup.secret }),
                    h('form', { class: 'stack', onsubmit: submitHandler(box, async (data) => {
                        const result = await call('totp_enable', { code: data.get('code') });
                        await refresh(); view = { step: 'recovery', codes: result.recovery_codes }; render();
                    }) }, field('code', 'confirmCode', { inputmode: 'numeric', autocomplete: 'one-time-code', required: true, maxlength: 7 }), box,
                        h('div', { class: 'row' }, h('button', { class: 'button button-primary', type: 'submit', text: t('confirm') }),
                            h('button', { class: 'button', type: 'button', text: t('cancel'), onclick: () => { view = { step: 'account' }; render(); } }))));
            } else if (!me.totp_enabled) {
                card.append(h('p', { class: 'muted', text: t('twofaIntro') }), box, h('div', { class: 'row' }, h('button', { class: 'button button-primary', type: 'button', text: t('enable2fa'), onclick: async () => {
                    try { view = { step: 'account', setup: await call('totp_begin', {}) }; render(); } catch (error) { showMessage(box, error.message); }
                } })));
            } else {
                const form = h('form', { class: 'stack' }, field('twofaPassword', 'passwordConfirm', { type: 'password', autocomplete: 'current-password', required: true }), box,
                    h('div', { class: 'row' },
                        h('button', { class: 'button', type: 'submit', 'data-do': 'regenerate', text: t('regenerate') }),
                        h('button', { class: 'button button-danger', type: 'submit', 'data-do': 'disable', text: t('disable2fa') })));
                form.addEventListener('submit', (event) => event.preventDefault());
                form.querySelectorAll('button').forEach((button) => button.addEventListener('click', async () => {
                    const password = form.querySelector('input').value;
                    if (!password) { form.querySelector('input').focus(); return; }
                    try {
                        if (button.dataset.do === 'regenerate') { const result = await call('recovery_regenerate', { password }); view = { step: 'recovery', codes: result.recovery_codes }; }
                        else { await call('totp_disable', { password }); await refresh(); view = { step: 'account' }; }
                        render();
                    } catch (error) { showMessage(box, error.message); }
                }));
                card.append(form);
            }
            return card;
        }
        function passwordCard() {
            const box = h('p', { class: 'message', role: 'alert' });
            return h('details', { class: 'card' }, h('summary', { text: t('changePassword') }), h('form', { class: 'stack', onsubmit: submitHandler(box, async (data, form) => {
                await call('password', { current_password: data.get('current'), new_password: data.get('next') });
                form.reset(); showMessage(box, t('saved'), 'ok');
            }) }, field('current', 'currentPassword', { type: 'password', autocomplete: 'current-password', required: true }),
                field('next', 'newPassword', { type: 'password', autocomplete: 'new-password', required: true, minlength: 10 }), box,
                h('button', { class: 'button button-primary', type: 'submit', text: t('save') })));
        }
        const notifyText = {
            en: { title: 'Notifications', pref: 'Send my schedule notifications by', auto: 'Automatic', push: 'This device (app notification)', none: 'Off', installed: 'This app is installed.', installHelp: 'Install the app for the most reliable notifications.', installBtn: 'Install app', iosHint: 'On iPhone/iPad: tap Share, then "Add to Home Screen", and open the app from there to enable notifications.', unsupported: 'Notifications are not available in this browser.', denied: 'Notifications are blocked. Allow them in your browser settings.', on: 'Notifications are on for this device.', off: 'Turn on notifications', disable: 'Turn off', test: 'Send test', fail: 'Could not enable notifications.', sent: 'Test queued. It arrives within a minute.', none2: 'No device received the test.', saved: 'Saved.' },
            th: { title: 'การแจ้งเตือน', pref: 'ส่งการแจ้งเตือนตารางของฉันทาง', auto: 'อัตโนมัติ', push: 'อุปกรณ์นี้ (แจ้งเตือนจากแอป)', none: 'ปิด', installed: 'ติดตั้งแอปนี้แล้ว', installHelp: 'ติดตั้งแอปเพื่อรับการแจ้งเตือนได้เสถียรที่สุด', installBtn: 'ติดตั้งแอป', iosHint: 'บน iPhone/iPad: แตะแชร์ แล้วเลือก "เพิ่มลงในหน้าจอโฮม" และเปิดแอปจากที่นั่นเพื่อเปิดการแจ้งเตือน', unsupported: 'เบราว์เซอร์นี้ไม่รองรับการแจ้งเตือน', denied: 'การแจ้งเตือนถูกบล็อก กรุณาอนุญาตในการตั้งค่าเบราว์เซอร์', on: 'เปิดการแจ้งเตือนบนอุปกรณ์นี้แล้ว', off: 'เปิดการแจ้งเตือน', disable: 'ปิด', test: 'ส่งทดสอบ', fail: 'ไม่สามารถเปิดการแจ้งเตือนได้', sent: 'จัดคิวการทดสอบแล้ว จะได้รับภายในหนึ่งนาที', none2: 'ไม่มีอุปกรณ์ได้รับข้อความทดสอบ', saved: 'บันทึกแล้ว' },
        };
        const nt = (key) => (notifyText[lang] || notifyText.en)[key] ?? notifyText.en[key];
        async function profileCall(action, body = null) {
            const response = await fetch(`profile.php?action=${action}`, body === null ? { credentials: 'same-origin' } : { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(body) });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.error || t('failed'));
            return result;
        }
        function notificationsCard() {
            const card = h('div', { class: 'card stack' }, h('h2', { text: nt('title') }));
            const box = h('p', { class: 'message', role: 'status' });
            const say = (text, ok) => { box.textContent = text; box.className = `message ${ok ? 'ok' : 'error'}`; };
            const guard = (fn) => async (event) => { try { await fn(event); } catch (error) { say(error.message); } };
            (async () => {
                const settings = await profileCall('settings');
                const pref = h('select', { id: 'notifyPref', onchange: guard(async (event) => { await profileCall('set_pref', { pref: event.target.value }); say(nt('saved'), true); }) },
                    ['auto', 'push', 'none'].map((value) => h('option', { value, text: nt(value), selected: value === settings.pref })));
                card.append(h('div', { class: 'field' }, h('label', { for: 'notifyPref', text: nt('pref') }), pref));
                const P = window.WLPwa;
                if (P) {
                    if (!P.pushSupported()) { if (!P.needsIosHint()) card.append(h('p', { class: 'muted', text: nt('unsupported') })); }
                    else if (P.pushDenied()) card.append(h('p', { class: 'muted', text: nt('denied') }));
                    else if (await P.isSubscribed()) {
                        card.append(h('p', { class: 'muted', text: nt('on') }), h('div', { class: 'row' },
                            h('button', { class: 'button', type: 'button', text: nt('test'), onclick: guard(async () => { const r = await P.test(csrf); say(r.sent ? nt('sent') : (r.error || nt('none2')), !!r.sent); }) }),
                            h('button', { class: 'button', type: 'button', text: nt('disable'), onclick: guard(async () => { await P.disablePush(csrf); render(); }) })));
                    } else {
                        card.append(h('button', { class: 'button button-primary', type: 'button', text: nt('off'), onclick: guard(async () => { try { await P.enablePush(csrf); } catch (error) { say(`${nt('fail')} (${error.message || error.name})`); return; } render(); }) }));
                    }
                }
                card.append(box);
            })().catch((error) => card.append(h('p', { class: 'message error', text: error.message })));
            return card;
        }
        function installationCard() {
            const box = h('p', { class: 'message', role: 'status' });
            const P = window.WLPwa;
            const card = h('section', { class: 'card stack' }, h('h2', { text: t('appInstallation') }));
            if (P?.standalone() || window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) card.append(h('p', { class: 'muted', text: nt('installed') }));
            else {
                card.append(h('p', { class: 'muted', text: nt('installHelp') }), h('button', { class: 'button', type: 'button', text: nt('installBtn'), onclick: async () => {
                    try {
                        if (!window.WLPwa) throw new Error(t('network'));
                        await window.WLPwa.requestInstall();
                    }
                    catch (error) { showMessage(box, error.message); }
                } }));
            }
            card.append(box);
            return card;
        }
        function songDisplayCard() {
            const box = h('p', { class: 'message', role: 'status' });
            const toggle = h('input', { id: 'enableNashville', type: 'checkbox', checked: songPrefs.enable_nashville, disabled: !songPrefs.nashville_available });
            toggle.addEventListener('change', async () => {
                toggle.disabled = true;
                try {
                    await call('set_nashville', { enabled: toggle.checked });
                    songPrefs.enable_nashville = toggle.checked;
                    showMessage(box, t('saved'), 'ok');
                } catch (error) {
                    toggle.checked = !!songPrefs.enable_nashville;
                    showMessage(box, error.message);
                } finally { toggle.disabled = false; }
            });
            return h('section', { class: 'card stack' }, h('h2', { text: t('preferences') }),
                h('div', { class: 'field' }, h('span', { text: t('interfaceLanguage') }), h('span', { id: 'accountUiLanguage' })),
                h('div', { class: 'field' }, h('span', { text: t('appearance') }), h('button', { type: 'button', class: 'theme-toggle', 'data-wl-theme': '', 'aria-label': t('appearance'), 'aria-pressed': 'false' })),
                h('h3', { text: t('songDisplay') }),
                h('label', { class: 'row', for: 'enableNashville' }, toggle, t('enableNashville')),
                h('p', { class: 'muted', text: t('nashvilleHelp') }),
                !songPrefs.nashville_available ? h('p', { class: 'muted', text: t('nashvilleMigration') }) : null, box);
        }
        function renderAccount() {
            const header = h('div', { class: 'card row', style: 'justify-content:space-between' },
                h('div', {}, h('div', { class: 'muted', text: t('signedInAs') }), h('strong', { text: me.display_name || me.username }), ' ', h('span', { class: 'badge', text: t(`role_${me.role}`) })),
                h('button', { class: 'button', type: 'button', text: t('signOut'), onclick: async () => { await call('logout', {}); view = { step: 'login' }; await refresh(); render(); } }));
            return h('div', {}, h('h1', { text: t('account') }), header, songDisplayCard(), notificationsCard(),
                h('section', { class: 'card stack security-group' }, h('h2', { text: t('security') }), passwordCard(), twofaCard()), installationCard());
        }
        function render() {
            applyStatic();
            let node;
            if (view.step === 'setup') node = renderSetupNeeded();
            else if (view.step === 'totp') node = renderTotp();
            else if (view.step === 'recovery' && me) node = h('div', {}, h('h1', { text: t('account') }), recoveryView(view.codes));
            else if (me) node = renderAccount();
            else node = renderLogin();
            root.replaceChildren(node);
            const accountLanguage = document.getElementById('accountUiLanguage');
            if (accountLanguage) WL.mountUiPicker(accountLanguage, { inline: true });
            window.WLTheme?.refresh();
            if (view.setup) document.getElementById('code')?.focus();
        }

        WL.mountUiPicker(document.getElementById('uiLangPicker'));
        WL.mountContentPicker(document.getElementById('contentLangPicker'));
        WL.onChange(() => { lang = WL.ui; render(); });
        root.textContent = t('loading');
        refresh().then(render).catch((error) => { root.textContent = error.message; });
    </script>
<script src="assets/pwa.js" defer></script>
</body>
</html>
