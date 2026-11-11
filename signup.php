<?php
require_once __DIR__ . '/lib/header.php';
header('Cache-Control: no-store');
$inviteToken = is_string($_GET['invite'] ?? null) ? $_GET['invite'] : '';
if (currentUser()) {
    header('Location: ' . ($inviteToken !== '' ? 'team?invite=' . rawurlencode($inviteToken) : './'), true, 302);
    exit;
}
if ($inviteToken === '' && !publicRegistrationEnabled()) {
    header('Location: login', true, 302);
    exit;
}
$invalidInvite = $inviteToken !== '' && !activeOrgInvite(db(), $inviteToken);
if ($invalidInvite) http_response_code(404);
?>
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
    <title>OpenPlanner</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700&family=Open+Sans:wght@400;600&family=Roboto:wght@400;500;600;700&family=Varela+Round&display=swap">
    <link rel="stylesheet" href="assets/header.css">
    <style>
        :root { color-scheme: light; --white: #fff; --ink: #000; --text: #626262; --muted: #7a7a7a; --line: #d5d8dc; --navy: #252B49; --crimson: #A91B30; --link: #3D4459; --brand-gradient: linear-gradient(130deg, #252B49 0%, #A91B30 100%); --heading-font: "Roboto", "Noto Sans Thai", sans-serif; }
        * { box-sizing: border-box; }
        body { display: flex; min-width: 0; min-height: 100vh; flex-direction: column; margin: 0; color: var(--text); background: var(--white); font: 15px "Open Sans", "Noto Sans Thai", sans-serif; }
        button, input { font: inherit; }
        button { cursor: pointer; }
        a { color: var(--link); }
        .account-pill[data-initial]:hover::before { color: var(--navy); background: white; }        .hidden { display: none !important; }
        .lang-switch { display: inline-flex; overflow: hidden; border: 1px solid rgb(255 255 255 / 55%); border-radius: 5px; }
        .lang-switch button { min-width: 40px; height: 36px; padding: 0 10px; border: 0; color: white; background: transparent; font-family: "Varela Round", "Noto Sans Thai", sans-serif; }
        .lang-switch button[aria-pressed="true"] { color: var(--navy); background: white; }
        main { width: 100%; max-width: 520px; flex: 1; margin: 0 auto; padding: 40px 20px 56px; }
        h1 { margin: 0 0 10px; color: var(--ink); font-family: var(--heading-font); font-size: 30px; font-weight: 600; }
        .card { margin: 18px 0; padding: 22px; border: 1px solid var(--line); border-radius: 5px; }
        .stack { display: grid; gap: 14px; }
        .field { display: grid; gap: 6px; }
        .field label { color: var(--link); font-size: 13px; font-weight: 600; }
        .field input { width: 100%; height: 40px; padding: 0 10px; border: 1px solid var(--line); border-radius: 5px; }
        input:focus { border-color: var(--navy); box-shadow: 0 0 0 3px rgb(37 43 73 / 14%); outline: 0; }
        .trap { position: absolute; left: -9999px; }
        .button { display: inline-flex; min-height: 40px; align-items: center; justify-content: center; padding: 0 16px; border: 1px solid var(--navy); border-radius: 5px; color: white; background: var(--navy); font-family: var(--heading-font); font-weight: 500; }
        .button:hover { border-color: var(--crimson); background: var(--crimson); }
        .muted { color: var(--muted); font-size: 13px; }
        .message { min-height: 22px; margin: 0; color: var(--crimson); font-size: 14px; }
    </style>
</head>
<body>
    <?php renderHeader('account'); ?>
    <main>
        <?php if ($invalidInvite): ?>
        <h1>Invitation unavailable / ไม่พบคำเชิญ</h1>
        <p class="message" role="alert">This invitation is invalid, expired or already used. Ask your church for a new invitation link.<br>คำเชิญนี้ไม่ถูกต้อง หมดอายุ หรือถูกใช้แล้ว กรุณาขอลิงก์เชิญใหม่จากคริสตจักรของคุณ</p>
        <p><a href="login">Sign in / เข้าสู่ระบบ</a></p>
        <?php else: ?>
        <h1 data-i18n="title"><?= $inviteToken !== '' ? 'Create your account' : 'Register your church' ?></h1>
        <p class="muted" data-i18n="intro"><?= $inviteToken !== '' ? 'Create an account, then you will join the team you were invited to.' : 'Create your organization to schedule teams and volunteers, and build service plans from the song library. You become its owner and can invite others.' ?></p>
        <form class="card stack" id="form">
            <div class="field<?= $inviteToken !== '' ? ' hidden' : '' ?>" id="orgField"><label for="org_name" data-i18n="orgName">Church / organization name</label><input id="org_name" name="org_name" required maxlength="150" autocomplete="organization"<?= $inviteToken !== '' ? ' disabled' : '' ?>></div>
            <div class="field"><label for="display_name" data-i18n="displayName">Your name</label><input id="display_name" name="display_name" maxlength="100" autocomplete="name"></div>
            <div class="field"><label for="username" data-i18n="username">Username</label><input id="username" name="username" required minlength="3" maxlength="40" pattern="[A-Za-z0-9._\-]{3,40}" autocomplete="username" autocapitalize="none"><span class="muted" data-i18n="usernameHelp"></span></div>
            <div class="field"><label for="password" data-i18n="password">Password</label><input id="password" name="password" type="password" required minlength="10" maxlength="200" autocomplete="new-password"><span class="muted" data-i18n="passwordHelp"></span></div>
            <div class="field trap" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
            <div id="captchaBox"></div>
            <p class="message" id="message" role="alert"></p>
            <button class="button" type="submit" data-i18n="create">Create account</button>
        </form>
        <p class="muted"><span data-i18n="have">Already have an account?</span> <a href="login" data-i18n="signIn">Sign in</a></p>
        <?php endif; ?>
    </main>
    <?php renderSharedScripts(); ?>
<script src="assets/langs.js"></script>
<?php if (!$invalidInvite): ?>
<script src="assets/captcha.js"></script>
<script>
(() => {
    const messages = {
        en: {
            brand: 'OpenPlanner', title: 'Register your church', intro: 'Create your organization to schedule teams and volunteers, and build service plans from the song library. You become its owner and can invite others.',
            inviteTitle: 'Create your account', inviteIntro: 'Create an account, then you will join the team you were invited to.', orgName: 'Church / organization name',
            displayName: 'Your name', username: 'Username', usernameHelp: '3-40 letters, numbers, dots, dashes or underscores.', password: 'Password', passwordHelp: 'At least 10 characters.',
            create: 'Register', have: 'Already have an account?', navSongs: 'Songs', navPlans: 'Service plans', signIn: 'Sign in', network: 'Could not reach the server.', failed: 'Request failed.',
        },
        th: {
            brand: 'OpenPlanner', title: 'ลงทะเบียนคริสตจักรของคุณ', intro: 'สร้างองค์กรเพื่อจัดตารางทีมและอาสาสมัคร และสร้างแผนนมัสการจากคลังเพลง คุณจะเป็นเจ้าขององค์กรและเชิญผู้อื่นเข้าร่วมได้',
            inviteTitle: 'สร้างบัญชีของคุณ', inviteIntro: 'สร้างบัญชี แล้วคุณจะเข้าร่วมทีมที่ได้รับเชิญ', orgName: 'ชื่อคริสตจักร / องค์กร',
            displayName: 'ชื่อของคุณ', username: 'ชื่อผู้ใช้', usernameHelp: 'ตัวอักษร ตัวเลข จุด ขีด หรือขีดล่าง 3-40 ตัว', password: 'รหัสผ่าน', passwordHelp: 'อย่างน้อย 10 ตัวอักษร',
            create: 'ลงทะเบียน', have: 'มีบัญชีอยู่แล้ว?', navSongs: 'เพลง', navPlans: 'แผนนมัสการ', signIn: 'เข้าสู่ระบบ', network: 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้', failed: 'คำขอล้มเหลว',
        },
    };
    const errors = {
        th: {
            invalid: 'ใช้ชื่อผู้ใช้ 3-40 ตัว (ตัวอักษร ตัวเลข จุด ขีด หรือขีดล่าง)', weak_password: 'ใช้รหัสผ่านอย่างน้อย 10 ตัวอักษร', exists: 'ชื่อผู้ใช้นี้ถูกใช้แล้ว',
            rate_limited: 'ลองหลายครั้งเกินไป กรุณาลองใหม่ภายหลัง', csrf: 'เซสชันหมดอายุ กรุณารีโหลดหน้า', server: 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้',
            captcha_required: 'กรุณายืนยันว่าคุณไม่ใช่บอทแล้วลองอีกครั้ง', too_fast: 'เร็วเกินไป กรุณารอสักครู่แล้วลองอีกครั้ง', spam: 'ข้อความนี้ดูเหมือนสแปม กรุณาลบลิงก์หรือข้อความโฆษณา',
        },
    };
    let lang = WL.ui;
    const t = (key) => (messages[lang] || messages.en)[key] ?? messages.en[key] ?? key;
    let csrf = '';
    const message = document.getElementById('message');

    const invite = <?= json_encode($inviteToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
    const teamUrl = invite ? `team?invite=${encodeURIComponent(invite)}` : 'team';
    function render() {
        document.documentElement.lang = lang;
        document.title = `${t(invite ? 'inviteTitle' : 'title')} – ${t('brand')}`;
        for (const node of document.querySelectorAll('[data-i18n]')) node.textContent = t(invite && ['title', 'intro'].includes(node.dataset.i18n) ? (node.dataset.i18n === 'title' ? 'inviteTitle' : 'inviteIntro') : node.dataset.i18n);
        document.getElementById('orgField').classList.toggle('hidden', !!invite);
        document.getElementById('org_name').disabled = !!invite;
        const signInUrl = invite
            ? `login?return_to=${encodeURIComponent('/' + teamUrl)}`
            : 'login';
        document.querySelector('a[data-i18n="signIn"]').href = signInUrl;
        document.getElementById('accountLink').href = signInUrl;
    }
    WL.mountUiPicker(document.getElementById('uiLangPicker'));
    WL.mountContentPicker(document.getElementById('contentLangPicker'));
    WL.onChange(() => { lang = WL.ui; render(); });
    const captchaBox = document.getElementById('captchaBox');
    async function loadCsrf() {
        const me = await WL.sessionInfo();
        csrf = me.csrf || '';
        if (me.captcha) Captcha.mount(captchaBox, me.captcha);
        return me;
    }
    document.getElementById('form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const button = form.querySelector('button[type="submit"]');
        message.textContent = '';
        button.disabled = true;
        try {
            let response;
            try {
                response = await fetch('auth.php?action=signup', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                    body: JSON.stringify({ ...Object.fromEntries(new FormData(form)), invite, captcha: Captcha.token(captchaBox) }),
                });
            } catch (error) { throw new Error(t('network')); }
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                Captcha.reset(captchaBox);
                if (result.code === 'csrf') await loadCsrf();
                throw new Error((lang === 'th' && errors.th[result.code]) || result.error || t('failed'));
            }
            location.href = teamUrl;
        } catch (error) {
            message.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });
    render();
    loadCsrf().then((me) => { if (me.user) location.href = teamUrl; }).catch(() => { message.textContent = t('network'); });
})();
</script>
<?php endif; ?>
<script src="assets/pwa.js" defer></script>
</body>
</html>
