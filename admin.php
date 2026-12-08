<?php require_once __DIR__ . '/lib/bootstrap.php'; requirePageUser(); require_once __DIR__ . '/lib/header.php'; ?>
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
        main { width: 100%; max-width: 900px; flex: 1; margin: 0 auto; padding: 40px 20px 56px; }
        h1, h2, h3 { color: var(--ink); font-family: var(--heading-font); font-weight: 600; }
        h1 { margin: 0 0 22px; font-size: 30px; }
        h3 { margin: 6px 0 0; font-size: 17px; }
        .card { margin-bottom: 22px; padding: 22px; border: 1px solid var(--line); border-radius: 5px; }
        .stack { display: grid; gap: 14px; }
        .support-report p { margin: 0; }
        .field { display: grid; gap: 6px; }
        .field label { color: var(--link); font-size: 13px; font-weight: 600; }
        .field input, .field select { width: 100%; height: 40px; padding: 0 10px; border: 1px solid var(--line); border-radius: 5px; background: white; }
        input:focus, select:focus { border-color: var(--navy); box-shadow: 0 0 0 3px rgb(37 43 73 / 14%); outline: 0; }
        .row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
        .muted { color: var(--muted); font-size: 13px; }
        .message { min-height: 22px; margin: 0; font-size: 14px; }
        .message.error { color: var(--crimson); }
        .message.ok { color: #1f7a3d; }
        .badge { display: inline-block; padding: 2px 9px; border-radius: 99px; color: white; background: var(--navy); font-size: 12px; }
        .badge.off { background: var(--muted); }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 9px 8px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: middle; }
        th { color: var(--link); font-size: 12px; text-transform: uppercase; }
        .table-wrap { overflow-x: auto; }
        .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .hidden { display: none !important; }
        .tabs { margin: 0 0 20px; }
        .user-filters { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; }
        .user-filters .field:first-child { flex: 1 1 240px; }
        .row-actions summary { display: list-item; padding: 10px 0; color: var(--link); cursor: pointer; white-space: nowrap; }
        .row-actions .stack { min-width: 180px; margin: 8px 0; }
        .row-actions button { width: 100%; }
        dialog { width: min(580px, calc(100% - 32px)); max-height: calc(100dvh - 40px); overflow-y: auto; padding: 24px; border: 1px solid var(--line); border-radius: 8px; color: var(--text); background: var(--white); }
        dialog::backdrop { background: rgb(0 0 0 / 45%); }
        dialog .button { min-height: 44px; padding: 10px 16px; border: 1px solid var(--line); border-radius: 5px; color: var(--link); background: var(--white); }
        dialog .button-primary { color: white; background: var(--navy); border-color: var(--navy); }
        .system-group > h2 { margin-top: 0; }
        .system-group summary { display: list-item; padding: 12px 0; color: var(--link); font-weight: 600; cursor: pointer; }
        @media (max-width: 560px) { .form-grid { grid-template-columns: 1fr; } input[type=search], input[type=text] { min-height: 40px; } }
    </style>
    <link rel="stylesheet" href="assets/admin-buttons.css">
</head>
<body>
    <?php renderHeader('admin', ['content' => true]); ?>
    <main id="root"></main>
    <?php renderSharedScripts(); ?>
    <script src="assets/langs.js"></script>
    <script>
        const messages = {
            en: {
                admin: 'Administration', bulkImport: 'Bulk song import', rename: 'Rename', newName: 'New organization name', delete: 'Delete', confirmDeleteOrg: 'Delete this organization? Its teams, people, services, song plans and schedules are removed permanently. User accounts are kept.', users: 'Users', orgs: 'Organizations', system: 'System', orgName: 'Organization name', owner: 'Owner', members: 'Members', people: 'People', created2: 'Created', noOrgs: 'No organizations yet.', newOrg: 'New organization', createOrg: 'Create organization', orgCreated: 'Organization created.', ownerHelp: 'The owner manages the organization and can invite others.', migrations: 'Database migrations', runMigrations: 'Run migrations', pendingMigrations: 'Pending:', dbUpToDate: 'The database is up to date.', fileStorage: 'File storage', storageDriver: 'Current driver:', moveFiles: 'Move files to current driver', filesMoved: 'Files moved:', storageHelp: 'New files go to the driver set in config.local.php. Use this to move older files (database or a previous driver) onto it.', addUser: 'Add user', username: 'Username', displayName: 'Display name', password: 'Password (10+ characters)', role: 'Role', status: 'Status', actions: 'Actions',
                orgs: 'Organizations', lastLogin: 'Last sign-in', never: 'Never', you: '(you)', active: 'Active', disabled: 'Disabled', disable: 'Disable', enable: 'Enable', setPassword: 'Set password', reset2fa: 'Reset 2FA',
                promptPassword: 'New password for', searchUsers: 'Search users (name, role, organization…)', usersShown: 'Showing {n} of {total} users', confirmDeleteUser: 'Permanently delete this user? Their sign-in, memberships and push subscriptions are removed. Cannot be undone:', confirmReset: 'Turn off two-factor authentication for', create: 'Create user', created: 'User created.',
                role_admin: 'Administrator', role_editor: 'Editor', role_user: 'User', role_planner: 'User', role_org_admin: 'User', roleHelp: 'Administrator: whole system. Editor: can edit the song library. User: no site-wide rights; what they can do in an organization depends on their level there.', lvl_member: 'Member', lvl_scheduler: 'Scheduler', lvl_admin: 'Org admin', lvl_owner: 'Owner', noOrgMember: 'No organization', adminOnly: 'Only administrators can open this page.', back: 'Back to account',
                loading: 'Loading…', network: 'Could not reach the server.', failed: 'Request failed.',
            },
            th: {
                admin: 'การดูแลระบบ', bulkImport: 'นำเข้าเพลงจำนวนมาก', rename: 'เปลี่ยนชื่อ', newName: 'ชื่อองค์กรใหม่', delete: 'ลบ', confirmDeleteOrg: 'ลบองค์กรนี้หรือไม่? ทีม บุคลากร การนมัสการ แผนเพลง และตารางจะถูกลบถาวร บัญชีผู้ใช้จะยังคงอยู่', users: 'ผู้ใช้', orgs: 'องค์กร', system: 'ระบบ', orgName: 'ชื่อองค์กร', owner: 'เจ้าของ', members: 'สมาชิก', people: 'บุคลากร', created2: 'สร้างเมื่อ', noOrgs: 'ยังไม่มีองค์กร', newOrg: 'องค์กรใหม่', createOrg: 'สร้างองค์กร', orgCreated: 'สร้างองค์กรแล้ว', ownerHelp: 'เจ้าของจัดการองค์กรและเชิญผู้อื่นได้', migrations: 'การอัปเดตฐานข้อมูล', runMigrations: 'รันการอัปเดตฐานข้อมูล', pendingMigrations: 'รอดำเนินการ:', dbUpToDate: 'ฐานข้อมูลเป็นปัจจุบันแล้ว', fileStorage: 'ที่เก็บไฟล์', storageDriver: 'ไดรเวอร์ปัจจุบัน:', moveFiles: 'ย้ายไฟล์ไปยังไดรเวอร์ปัจจุบัน', filesMoved: 'ย้ายไฟล์แล้ว:', storageHelp: 'ไฟล์ใหม่จะถูกเก็บตามที่ตั้งไว้ใน config.local.php ใช้ปุ่มนี้เพื่อย้ายไฟล์เก่า (ในฐานข้อมูลหรือไดรเวอร์เดิม)', addUser: 'เพิ่มผู้ใช้', username: 'ชื่อผู้ใช้', displayName: 'ชื่อที่แสดง', password: 'รหัสผ่าน (อย่างน้อย 10 ตัวอักษร)', role: 'สิทธิ์', status: 'สถานะ', actions: 'การทำงาน',
                orgs: 'องค์กร', lastLogin: 'เข้าสู่ระบบล่าสุด', never: 'ไม่เคย', you: '(คุณ)', active: 'ใช้งาน', disabled: 'ปิดใช้งาน', disable: 'ปิดใช้งาน', enable: 'เปิดใช้งาน', setPassword: 'ตั้งรหัสผ่าน', reset2fa: 'รีเซ็ต 2FA',
                promptPassword: 'รหัสผ่านใหม่สำหรับ', searchUsers: 'ค้นหาผู้ใช้ (ชื่อ สิทธิ์ องค์กร…)', usersShown: 'แสดง {n} จาก {total} ผู้ใช้', confirmDeleteUser: 'ลบผู้ใช้นี้ถาวรหรือไม่? การเข้าสู่ระบบ สมาชิกภาพ และการแจ้งเตือนจะถูกลบ ย้อนกลับไม่ได้:', confirmReset: 'ปิดการยืนยันตัวตนสองขั้นตอนของ', create: 'สร้างผู้ใช้', created: 'สร้างผู้ใช้แล้ว',
                role_admin: 'ผู้ดูแลระบบ', role_editor: 'ผู้แก้ไข', role_user: 'ผู้ใช้', role_planner: 'ผู้ใช้', role_org_admin: 'ผู้ใช้', roleHelp: 'ผู้ดูแลระบบ: ทั้งระบบ ผู้แก้ไข: แก้ไขคลังเพลงได้ ผู้ใช้: ไม่มีสิทธิ์ระดับระบบ สิ่งที่ทำได้ในองค์กรขึ้นกับระดับของตนในองค์กรนั้น', lvl_member: 'สมาชิก', lvl_scheduler: 'ผู้จัดตาราง', lvl_admin: 'ผู้ดูแลองค์กร', lvl_owner: 'เจ้าของ', noOrgMember: 'ไม่มีองค์กร', adminOnly: 'เฉพาะผู้ดูแลระบบเท่านั้นที่เปิดหน้านี้ได้', back: 'กลับไปที่บัญชี',
                loading: 'กำลังโหลด…', network: 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้', failed: 'คำขอล้มเหลว',
            },
        };
        Object.assign(messages.en, { lvl_viewer: 'Viewer (read-only)', lvl_song_plan: 'Song planner' });
        Object.assign(messages.th, { lvl_viewer: 'ผู้ชม (ดูอย่างเดียว)', lvl_song_plan: 'ผู้วางแผนเพลง' });
        Object.assign(messages.en, { allRoles: 'All roles', allStatuses: 'All statuses', cancel: 'Cancel', noUsers: 'No matching users.', appearanceLanguages: 'Appearance and languages', operationsMaintenance: 'Operations and maintenance' });
        Object.assign(messages.th, { allRoles: 'ทุกสิทธิ์', allStatuses: 'ทุกสถานะ', cancel: 'ยกเลิก', noUsers: 'ไม่พบผู้ใช้ที่ตรงกัน', appearanceLanguages: 'รูปแบบหน้าจอและภาษา', operationsMaintenance: 'การทำงานและบำรุงรักษาระบบ' });
        Object.assign(messages.en, { softwareUpdates: 'Software updates', checkUpdates: 'Check for updates', updateInstalled: 'Installed release',
            updateAvailable: 'Update available', updateNone: 'No newer release detected.', updateUnversioned: 'This installation has no release version. Install an official release package to enable update detection.',
            updateFailed: 'The last automatic check failed. Check server logs.', updateRelease: 'View release', updateInstall: 'Install update',
            updateSkip: 'Skip the built-in backup for this update', updateConfirm: 'Install this release? Users will be locked out during maintenance.',
            updateConfirmSkip: 'The built-in backup will be skipped. Confirm that you have a verified external database and files backup, or accept the risk of data loss.',
            updateHelp: 'A temporary database and files backup is created unless skipped, then deleted after verification. Failed migrations may require restoring both backups before maintenance can be cleared.',
            updateNeedsConfig: 'To install updates, enable PHP ZIP and cURL and allow access to writable application files and a private system temporary directory outside the web root.',
            updateSuccess: 'Update installed and verified. Reload this page.', updateCleanupFailed: 'The update succeeded, but temporary files could not be removed. Check the private server logs.' });
        Object.assign(messages.th, { softwareUpdates: 'อัปเดตซอฟต์แวร์', checkUpdates: 'ตรวจสอบอัปเดต', updateInstalled: 'เวอร์ชันที่ติดตั้ง',
            updateAvailable: 'มีเวอร์ชันใหม่', updateNone: 'ไม่พบเวอร์ชันใหม่', updateUnversioned: 'การติดตั้งนี้ไม่มีหมายเลขรุ่น ติดตั้งแพ็กเกจทางการเพื่อเปิดการตรวจสอบอัปเดต',
            updateFailed: 'การตรวจสอบอัตโนมัติล่าสุดล้มเหลว โปรดดูบันทึกเซิร์ฟเวอร์', updateRelease: 'ดูรุ่นที่เผยแพร่', updateInstall: 'ติดตั้งอัปเดต',
            updateSkip: 'ข้ามการสำรองข้อมูลในตัวสำหรับอัปเดตนี้', updateConfirm: 'ติดตั้งรุ่นนี้หรือไม่? ผู้ใช้จะเข้าใช้งานไม่ได้ระหว่างบำรุงรักษา',
            updateConfirmSkip: 'จะข้ามการสำรองข้อมูลในตัว ยืนยันว่ามีข้อมูลสำรองฐานข้อมูลและไฟล์ภายนอกที่ตรวจสอบแล้ว หรือยอมรับความเสี่ยงข้อมูลสูญหาย',
            updateHelp: 'ระบบสำรองฐานข้อมูลและไฟล์ชั่วคราวเว้นแต่เลือกข้าม และลบหลังตรวจสอบสำเร็จ หากการอัปเดตล้มเหลวอาจต้องกู้คืนทั้งสองส่วนก่อนปิดโหมดบำรุงรักษา',
            updateNeedsConfig: 'เปิดส่วนขยาย PHP ZIP และ cURL และอนุญาตให้เขียนไฟล์แอปและโฟลเดอร์ชั่วคราวส่วนตัวนอกเว็บรูท',
            updateSuccess: 'ติดตั้งและตรวจสอบอัปเดตแล้ว กรุณาโหลดหน้านี้ใหม่', updateCleanupFailed: 'อัปเดตสำเร็จแต่ลบไฟล์ชั่วคราวไม่ได้ โปรดดูบันทึกเซิร์ฟเวอร์ส่วนตัว' });
        let lang = WL.ui;
        let me = null;
        let csrf = '';
        const root = document.getElementById('root');
        const fmtStamp = (v) => String(v || '').replace(/^(\d{4})-(\d{2})-(\d{2})/, '$3/$2/$1');
    const t = (key) => (messages[lang] || messages.en)[key] ?? messages.en[key] ?? key;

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
        const field = (id, label, attrs = {}) => h('div', { class: 'field' }, h('label', { for: id, text: t(label) }), h('input', { id, name: id, ...attrs }));
        const showMessage = (box, text, kind = 'error') => { box.textContent = text; box.className = `message ${kind}`; };

        async function call(action, body = null) {
            let response;
            const url = action.includes('.php') ? action : `auth.php?action=${action}`;
            try {
                response = await fetch(url, body === null ? { credentials: 'same-origin' } : {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(body),
                });
            } catch (error) { throw new Error(t('network')); }
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.error || t('failed'));
            return result;
        }

        Object.assign(messages.en, {
            color_navy: 'Navy', color_blue: 'Deep blue', color_ocean: 'Ocean blue', color_teal: 'Teal', color_forest: 'Forest green',
            color_purple: 'Purple', color_plum: 'Plum', color_crimson: 'Crimson', color_rust: 'Rust', color_slate: 'Slate', color_current: 'Current color',
            phonetics: 'Phonetics languages', phoneticsHelp: 'Create one additional phonetics version per general song language. Admins and editors can then add its text to imported songs using Edit > Add language. Text is entered manually, not generated or sent back to the source. Reload other open pages after adding a language.',
            phoneticsBase: 'General language', phoneticsName: 'Phonetics display name', phoneticsCreate: 'Create phonetics language', phoneticsFull: 'Every general language already has a phonetics variant.',
            branding: 'Site branding', brandName: 'System display name', brandPrimary: 'Primary color', brandAccent: 'Accent color',
            brandingHelp: 'Applies to all organizations: header, page titles, buttons and install name. Every preset meets at least 4.5:1 contrast against white. Dark mode retains its readable content colors.',
            brandingSave: 'Save branding', brandingReset: 'Restore OpenPlanner defaults', brandingConfirm: 'Restore the default name and colors for everyone?',
            cdn: 'CDN delivery', cdnUrl: 'Public CDN base URL', cdnHelp: 'For S3-stored downloads and MP3s only. Use your HTTPS pull-zone/custom domain (optionally with a path prefix). The CDN origin must expose the same bucket keys. Leave empty and save to proxy files through this site. This does not configure storage, upload files or add direct Bunny Storage support. Storage credentials stay on the server. Cached redirects may take up to 5 minutes to change.',
            cdnSave: 'Save CDN settings', cdnReset: 'Use server settings', cdnSaved: 'CDN settings saved.', cdnConfig: 'Using server configuration', cdnAdmin: 'Using administrator override', cdnInactive: 'No CDN URL: downloads are proxied through this site.', cdnS3: 'Current upload driver is not S3; CDN delivery only applies to files already stored in S3.',
            support: 'Support inbox',
            library: 'Song library', maintenance: 'Library maintenance',
            importHelp: 'Import songs from links or files, review duplicates and drafts, then publish when ready.',
            maintenanceHelp: 'Review media links and source-page changes without overwriting songs.',
            openImport: 'Open bulk importer', openMaintenance: 'Open library maintenance',
            alerts: 'Operational alerts', alertsHelp: 'Failures from imports, background jobs, exports and server requests. Repeated failures reopen acknowledged alerts. Only safe codes and numeric references are shown; check private server logs for details. Records expire after 30 days.',
            acknowledge: 'Acknowledge', refreshAlerts: 'Refresh alerts', noAlerts: 'No recent operational failures.',
            occurrences: 'Occurrences', lastSeen: 'Last seen (server time)', reference: 'Reference', acknowledged: 'Acknowledged',
        });
        Object.assign(messages.th, {
            color_navy: 'กรมท่า', color_blue: 'น้ำเงินเข้ม', color_ocean: 'น้ำเงินมหาสมุทร', color_teal: 'เขียวอมฟ้า', color_forest: 'เขียวป่า',
            color_purple: 'ม่วง', color_plum: 'ม่วงพลัม', color_crimson: 'แดงเข้ม', color_rust: 'ส้มอิฐ', color_slate: 'เทาเข้ม', color_current: 'สีปัจจุบัน',
            phonetics: 'ภาษาคำอ่าน', phoneticsHelp: 'เพิ่มภาษาคำอ่านได้หนึ่งแบบต่อภาษาเพลงหลัก ผู้ดูแลและผู้แก้ไขเพิ่มข้อความในเพลงที่นำเข้าได้จาก แก้ไข > เพิ่มภาษา ต้องกรอกคำอ่านเอง ระบบไม่สร้างคำอ่านหรือส่งกลับฐานข้อมูลต้นทาง โหลดหน้าอื่นใหม่หลังเพิ่มภาษา',
            phoneticsBase: 'ภาษาเพลงหลัก', phoneticsName: 'ชื่อภาษาคำอ่านที่แสดง', phoneticsCreate: 'สร้างภาษาคำอ่าน', phoneticsFull: 'ทุกภาษาเพลงหลักมีภาษาคำอ่านแล้ว',
            branding: 'ชื่อและสีของระบบ', brandName: 'ชื่อระบบที่แสดง', brandPrimary: 'สีหลัก', brandAccent: 'สีเน้น',
            brandingHelp: 'ใช้กับทุกองค์กร: ส่วนหัว ชื่อหน้า ปุ่ม และชื่อแอปที่ติดตั้ง สีที่มีให้เลือกทุกสีมีความต่างจากสีขาวอย่างน้อย 4.5:1 โหมดมืดยังคงสีเนื้อหาที่อ่านง่าย',
            brandingSave: 'บันทึกชื่อและสี', brandingReset: 'คืนค่าเริ่มต้น OpenPlanner', brandingConfirm: 'คืนค่าชื่อและสีเริ่มต้นสำหรับทุกคนหรือไม่?',
            cdn: 'การส่งไฟล์ผ่าน CDN', cdnUrl: 'URL หลักสาธารณะของ CDN', cdnHelp: 'ใช้เฉพาะไฟล์ดาวน์โหลดและ MP3 ที่เก็บบน S3 ใส่ HTTPS ของ pull zone หรือโดเมน CDN (เพิ่มเส้นทางนำหน้าได้) ต้นทาง CDN ต้องเข้าถึงไฟล์ด้วยคีย์เดียวกับ bucket เว้นว่างแล้วบันทึกเพื่อส่งไฟล์ผ่านเว็บไซต์ ไม่ได้ตั้งค่าที่เก็บไฟล์ ย้ายไฟล์ หรือเชื่อม Bunny Storage โดยตรง ข้อมูลลับยังอยู่บนเซิร์ฟเวอร์ แคชการเปลี่ยนเส้นทางอาจใช้เวลาถึง 5 นาที',
            cdnSave: 'บันทึกการตั้งค่า CDN', cdnReset: 'ใช้การตั้งค่าเซิร์ฟเวอร์', cdnSaved: 'บันทึกการตั้งค่า CDN แล้ว', cdnConfig: 'ใช้การตั้งค่าเซิร์ฟเวอร์', cdnAdmin: 'ใช้ค่าที่ผู้ดูแลกำหนด', cdnInactive: 'ไม่มี URL ของ CDN: ส่งไฟล์ผ่านเว็บไซต์', cdnS3: 'ไดรเวอร์อัปโหลดปัจจุบันไม่ใช่ S3 การใช้ CDN มีผลเฉพาะไฟล์ที่เก็บใน S3 แล้ว',
            support: 'กล่องรายงานปัญหา',
            library: 'คลังเพลง', maintenance: 'บำรุงรักษาคลังเพลง',
            importHelp: 'นำเข้าเพลงจากลิงก์หรือไฟล์ ตรวจเพลงซ้ำและฉบับร่าง แล้วเผยแพร่เมื่อพร้อม',
            maintenanceHelp: 'ตรวจลิงก์สื่อและการเปลี่ยนแปลงหน้าแหล่งที่มาโดยไม่เขียนทับเพลง',
            openImport: 'เปิดเครื่องมือนำเข้า', openMaintenance: 'เปิดการบำรุงรักษาคลังเพลง',
            alerts: 'การแจ้งเตือนระบบ', alertsHelp: 'ข้อผิดพลาดการนำเข้า งานเบื้องหลัง การส่งออก และคำขอเซิร์ฟเวอร์ ข้อผิดพลาดใหม่จะเปิดรายการที่รับทราบแล้วอีกครั้ง แสดงเฉพาะรหัสและหมายเลขอ้างอิง ดูรายละเอียดในบันทึกเซิร์ฟเวอร์ส่วนตัว เก็บข้อมูล 30 วัน',
            acknowledge: 'รับทราบ', refreshAlerts: 'รีเฟรชการแจ้งเตือน', noAlerts: 'ไม่มีข้อผิดพลาดระบบล่าสุด',
            occurrences: 'จำนวนครั้ง', lastSeen: 'พบล่าสุด (เวลาเซิร์ฟเวอร์)', reference: 'อ้างอิง', acknowledged: 'รับทราบแล้ว',
        });
        const adminTabs = ['users', 'orgs', 'system'];
        let tab = adminTabs.includes(location.hash.slice(1)) ? location.hash.slice(1) : 'users';
        window.addEventListener('hashchange', () => {
            const next = location.hash.slice(1);
            if (adminTabs.includes(next) && next !== tab) { tab = next; render(); }
        });
        function render() {
            document.documentElement.lang = lang;
            document.title = `${t('admin')} – OpenPlanner`;
            if (!me || me.role !== 'admin') { root.replaceChildren(h('h1', { text: t('admin') }), h('p', { class: 'muted', text: t('adminOnly') })); return; }
            const tabs = h('div', { class: 'tabs', role: 'tablist', 'aria-label': t('admin') }, adminTabs.map((key) => [key, t(key)]).map(([key, label]) =>
                h('button', { id: `admin-tab-${key}`, type: 'button', role: 'tab', tabindex: key === tab ? '0' : '-1', 'aria-controls': 'adminPanel', 'aria-selected': String(key === tab), text: label, onclick: () => { tab = key; location.hash = key; render(); document.getElementById(`admin-tab-${key}`)?.focus(); } })));
            const view = { users: usersView, orgs: orgsView, system: systemView }[tab]();
            view.id = 'adminPanel'; view.setAttribute('role', 'tabpanel'); view.setAttribute('aria-labelledby', `admin-tab-${tab}`);
            root.replaceChildren(h('h1', { text: t('admin') }), tabs, view);
        }


        function usersView() {
            const box = h('p', { class: 'message', role: 'alert' });
            const body = h('tbody');
            const search = h('input', { id: 'userSearch', type: 'search', placeholder: t('searchUsers'), oninput: () => draw() });
            const roleFilter = h('select', { id: 'userRoleFilter', onchange: () => draw() },
                h('option', { value: '', text: t('allRoles') }),
                ['admin', 'editor', 'user'].map((role) => h('option', { value: role, text: t(`role_${role}`) })));
            const statusFilter = h('select', { id: 'userStatusFilter', onchange: () => draw() },
                h('option', { value: '', text: t('allStatuses') }), h('option', { value: 'active', text: t('active') }), h('option', { value: 'disabled', text: t('disabled') }));
            const filterField = (control, label) => h('div', { class: 'field' }, h('label', { for: control.id, text: t(label) }), control);
            const count = h('p', { class: 'muted', role: 'status' });
            const addButton = h('button', { type: 'button', class: 'button button-primary', text: t('addUser'), onclick: () => dialog.showModal() });
            const list = h('div', { class: 'card stack' }, h('div', { class: 'user-filters' },
                filterField(search, 'searchUsers'), filterField(roleFilter, 'role'), filterField(statusFilter, 'status'), addButton), count, h('div', { class: 'table-wrap' }, h('table', {},
                h('thead', {}, h('tr', {}, ['username', 'role', 'orgs', 'status', 'lastLogin', 'actions'].map((k) => h('th', { text: t(k) })))), body)), box);
            const update = async (payload) => {
                try {
                    await call('user_update', payload); await load();
                    (body.querySelector(`[data-user-id="${payload.id}"] summary`) || search).focus();
                } catch (error) { showMessage(box, error.message); }
            };
            let all = [];
            const matches = (u, q) => [u.username, u.display_name, t(`role_${u.role}`), u.active ? t('active') : t('disabled'), ...u.orgs.map((o) => o.name)].join(' ').toLowerCase().includes(q);
            async function load() {
                ({ users: all } = await call('users_list', {}));
                draw();
            }
            function draw() {
                const q = search.value.trim().toLowerCase();
                const users = all.filter((u) => (!q || matches(u, q)) && (!roleFilter.value || u.role === roleFilter.value)
                    && (!statusFilter.value || (u.active ? 'active' : 'disabled') === statusFilter.value));
                count.textContent = t('usersShown').replace('{n}', users.length).replace('{total}', all.length);
                body.replaceChildren(...(users.length ? users.map((u) => {
                    const self = u.id === me.id;
                    const act = (label, fn, danger) => h('button', { class: `button small${danger ? ' button-danger' : ''}`, type: 'button', text: label, onclick: fn });
                    return h('tr', {},
                        h('td', { text: `${u.username}${u.display_name ? ` — ${u.display_name}` : ''}${self ? ` ${t('you')}` : ''}` }),
                        h('td', { text: t(`role_${u.role}`) }),
                        h('td', { class: 'muted', text: u.orgs.length ? u.orgs.map((o) => `${o.name} (${t(`lvl_${o.level}`)})`).join(', ') : t('noOrgMember') }),
                        h('td', {}, h('span', { class: `badge${u.active ? '' : ' off'}`, text: u.active ? t('active') : t('disabled') }), u.totp_enabled ? h('span', { class: 'badge', style: 'margin-left:6px', text: '2FA' }) : null),
                        h('td', { class: 'muted', text: fmtStamp(u.last_login_at) || t('never') }),
                        h('td', {}, h('details', { class: 'row-actions', name: 'user-actions', 'data-user-id': u.id, onkeydown: (event) => {
                            if (event.key === 'Escape') { event.currentTarget.open = false; event.currentTarget.querySelector('summary').focus(); }
                        } }, h('summary', { text: t('actions'), 'aria-label': `${t('actions')}: ${u.username}` }), h('div', { class: 'stack' },
                            act(u.active ? t('disable') : t('enable'), () => update({ id: u.id, active: !u.active }), u.active),
                            h('select', { 'aria-label': `${t('role')}: ${u.username}`, onchange: (event) => update({ id: u.id, role: event.target.value }) },
                                ['admin', 'editor', 'user'].map((r) => h('option', { value: r, text: t(`role_${r}`), selected: r === u.role }))),
                            act(t('setPassword'), () => { const p = window.prompt(`${t('promptPassword')} ${u.username}`); if (p) update({ id: u.id, password: p }); }),
                            u.totp_enabled ? act(t('reset2fa'), () => { if (window.confirm(`${t('confirmReset')} ${u.username}?`)) update({ id: u.id, reset_2fa: true }); }, true) : null,
                            !u.active && !self ? act(t('delete'), async () => { if (!window.confirm(`${t('confirmDeleteUser')} ${u.username}`)) return; try { await call('user_delete', { id: u.id }); await load(); search.focus(); } catch (error) { showMessage(box, error.message); } }, true) : null))));
                }) : [h('tr', {}, h('td', { colspan: 6, class: 'muted', text: t('noUsers') }))]));
            }
            load().catch((error) => showMessage(box, error.message));
            const addBox = h('p', { class: 'message', role: 'alert' });
            const add = h('form', { class: 'stack', onsubmit: async (event) => {
                event.preventDefault();
                const form = event.currentTarget;
                const data = new FormData(form);
                const submit = form.querySelector('button[type="submit"]');
                submit.disabled = true;
                try {
                    await call('user_create', { username: data.get('nu'), display_name: data.get('nd'), password: data.get('np'), role: data.get('nr') });
                    dialog.close(); showMessage(box, t('created'), 'ok');
                    await load().catch((error) => showMessage(box, error.message));
                } catch (error) { showMessage(addBox, error.message); }
                finally { submit.disabled = false; }
            } }, h('h2', { id: 'addUserTitle', text: t('addUser') }), h('div', { class: 'form-grid' },
                field('nu', 'username', { required: true, autocapitalize: 'none', autocomplete: 'off' }), field('nd', 'displayName', { autocomplete: 'off' }),
                field('np', 'password', { type: 'password', required: true, minlength: 10, autocomplete: 'new-password' }),
                h('div', { class: 'field' }, h('label', { for: 'nr', text: t('role') }), h('select', { id: 'nr', name: 'nr' }, ['user', 'editor', 'admin'].map((r) => h('option', { value: r, text: t(`role_${r}`) }))))),
                h('p', { class: 'muted', text: t('roleHelp') }), addBox, h('button', { class: 'button button-primary', type: 'submit', text: t('create') }));
            add.append(h('button', { class: 'button', type: 'button', text: t('cancel'), onclick: () => dialog.close() }));
            const dialog = h('dialog', { 'aria-labelledby': 'addUserTitle', onkeydown: (event) => {
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); dialog.close(); }
            }, onclose: () => { add.reset(); addBox.textContent = ''; addButton.focus(); } }, add);
            return h('div', {}, list, dialog);
        }

        function orgsView() {
            const box = h('p', { class: 'message', role: 'alert' });
            const body = h('tbody');
            const owner = h('select', { id: 'oo', name: 'oo' });
            const load = async () => {
                const [{ orgs }, { users }] = await Promise.all([call('org.php?action=admin_orgs'), call('users_list', {})]);
                body.replaceChildren(...(orgs.length ? orgs.map((o) => h('tr', {}, h('td', { text: o.name }), h('td', { text: o.owner || '—' }), h('td', { text: String(o.members) }), h('td', { text: String(o.people) }), h('td', { class: 'muted', text: fmtStamp(o.created_at) }),
                    h('td', {}, h('div', { class: 'row' },
                        h('button', { class: 'button small', type: 'button', text: t('rename'), onclick: async () => { const name = window.prompt(t('newName'), o.name); if (name && name.trim() && name.trim() !== o.name) { try { await call('org.php?action=org_update', { id: o.id, name: name.trim() }); await load(); } catch (error) { showMessage(box, error.message); } } } }),
                        h('button', { class: 'button small button-danger', type: 'button', text: t('delete'), onclick: async () => { if (window.confirm(`${t('confirmDeleteOrg')}\n\n${o.name}`)) { try { await call('org.php?action=org_delete', { id: o.id }); await load(); } catch (error) { showMessage(box, error.message); } } } })))))
                    : [h('tr', {}, h('td', { colspan: 6, class: 'muted', text: t('noOrgs') }))]));
                owner.replaceChildren(...users.filter((u) => u.active).map((u) => h('option', { value: u.id, text: u.display_name ? `${u.display_name} (${u.username})` : u.username, selected: u.id === me.id })));
            };
            load().catch((error) => showMessage(box, error.message));
            const addBox = h('p', { class: 'message', role: 'alert' });
            const add = h('form', { class: 'card stack', onsubmit: async (event) => {
                event.preventDefault();
                const form = event.currentTarget;
                const data = new FormData(form);
                try {
                    await call('org.php?action=org_create', { name: data.get('on'), owner_id: Number(data.get('oo')) });
                    form.querySelector('#on').value = ''; showMessage(addBox, t('orgCreated'), 'ok'); await load();
                } catch (error) { showMessage(addBox, error.message); }
            } }, h('h3', { text: t('newOrg') }), h('div', { class: 'form-grid' },
                field('on', 'orgName', { required: true, maxlength: 150, autocomplete: 'off' }),
                h('div', { class: 'field' }, h('label', { for: 'oo', text: t('owner') }), owner)),
                h('p', { class: 'muted', text: t('ownerHelp') }), addBox, h('button', { class: 'button button-primary', type: 'submit', text: t('createOrg') }));
            const list = h('div', { class: 'card stack' }, h('div', { class: 'table-wrap' }, h('table', {},
                h('thead', {}, h('tr', {}, ['orgName', 'owner', 'members', 'people', 'created2', 'actions'].map((k) => h('th', { text: t(k) })))), body)), box);
            return h('div', {}, list, add);
        }

        function toolCard(title, help, href, action) {
            return h('section', { class: 'card stack' }, h('h2', { text: t(title) }),
                h('p', { class: 'muted', text: t(help) }),
                h('div', { class: 'row' }, h('a', { class: 'button', href, text: t(action) })));
        }


        function systemView() {
            const group = (title, ...cards) => {
                for (const card of cards) {
                    for (const heading of card.querySelectorAll('h2')) heading.replaceWith(h('h3', { text: heading.textContent }));
                }
                return h('section', { class: 'system-group' }, h('h2', { text: t(title) }), cards);
            };
            return h('div', {},
                group('appearanceLanguages', brandingCard(), phoneticsCard()),
                group('operationsMaintenance', updatesCard(), alertsCard(), h('details', { class: 'card' }, h('summary', { text: t('migrations') }), migrationsCard())));
        }

        function updatesCard() {
            const content = h('div', { class: 'stack', 'aria-live': 'polite' });
            const box = h('p', { class: 'message', role: 'alert' });
            const skip = h('input', { type: 'checkbox', id: 'updateSkipBackup' });
            const button = h('button', { type: 'button', class: 'button', text: t('checkUpdates'), onclick: async () => {
                button.disabled = true;
                try { show(await call('release_updates.php?action=check', {})); window.dispatchEvent(new Event('wl-alerts')); }
                catch (error) { showMessage(box, error.message); }
                finally { button.disabled = false; }
            } });
            function show(status) {
                box.textContent = '';
                const parts = [h('p', { text: `${t('updateInstalled')}: ${status.installed || '—'}` })];
                if (!status.installed) parts.push(h('p', { text: t('updateUnversioned') }));
                else if (status.available) {
                    parts.push(h('p', { text: `${t('updateAvailable')}: ${status.available}` }));
                    parts.push(h('a', { class: 'button', href: `https://github.com/chestnutbak/openplanner/releases/tag/${encodeURIComponent(status.available)}`, target: '_blank', rel: 'noopener noreferrer', text: t('updateRelease') }));
                    const install = h('button', { class: 'button button-primary', type: 'button', text: t('updateInstall'), onclick: async () => {
                        if (!window.confirm(t('updateConfirm')) || (skip.checked && !window.confirm(t('updateConfirmSkip')))) return;
                        install.disabled = true; button.disabled = true; box.textContent = '';
                        try {
                            const result = await call('release_updates.php?action=install', { tag: status.available, skip_backup: skip.checked });
                            content.replaceChildren(h('p', { text: t('updateSuccess') }));
                            showMessage(box, result.cleanup_warning ? t('updateCleanupFailed') : t('updateSuccess'), result.cleanup_warning ? 'error' : 'ok');
                        } catch (error) {
                            showMessage(box, error.message);
                            install.disabled = false;
                        } finally { button.disabled = false; }
                    } });
                    if (status.install_ready) parts.push(h('label', {}, skip, document.createTextNode(` ${t('updateSkip')}`)), install);
                } else parts.push(h('p', { text: t('updateNone') }));
                if (status.error) parts.push(h('p', { class: 'message error', text: t('updateFailed') }));
                if (!status.install_ready) parts.push(h('p', { class: 'message error', text: t('updateNeedsConfig') }));
                parts.push(h('p', { class: 'muted', text: t('updateHelp') }));
                content.replaceChildren(...parts);
            }
            call('release_updates.php?action=status').then(show).catch((error) => showMessage(box, error.message));
            return h('section', { class: 'card stack' }, h('h2', { text: t('softwareUpdates') }), content, button, box);
        }

        function phoneticsCard() {
            const box = h('p', { class: 'message', role: 'alert' });
            const list = h('ul', { class: 'stack' });
            const base = h('select', { id: 'phoneticsBase', required: true });
            const name = h('input', { id: 'phoneticsName', required: true, maxlength: 60 });
            const create = h('button', { type: 'submit', class: 'button button-primary', text: t('phoneticsCreate'), disabled: true });
            const form = h('form', { class: 'stack', onsubmit: async (event) => {
                event.preventDefault(); create.disabled = true; box.textContent = '';
                try {
                    await call('phonetics_create', { base: base.value, name: name.value });
                    location.reload();
                } catch (error) { showMessage(box, error.message); create.disabled = false; }
            } },
            h('div', { class: 'field' }, h('label', { for: base.id, text: t('phoneticsBase') }), base),
            h('div', { class: 'field' }, h('label', { for: name.id, text: t('phoneticsName') }), name),
            h('div', { class: 'row' }, create));
            call('phonetics_status', {}).then(({ languages }) => {
                list.replaceChildren(...Object.entries(languages).filter(([, meta]) => meta.base).map(([code, meta]) =>
                    h('li', { text: `${languages[meta.base].name}: ${meta.name} (${code})` })));
                const available = Object.entries(languages).filter(([code, meta]) => !meta.base && !languages[`${code}-phon`]);
                base.replaceChildren(...available.map(([code, meta]) => h('option', { value: code, text: meta.name })));
                const suggestName = () => { name.value = `${languages[base.value].name} phonetics`; };
                if (available.length) { suggestName(); base.addEventListener('change', suggestName); create.disabled = false; }
                else { form.classList.add('hidden'); showMessage(box, t('phoneticsFull'), 'ok'); }
            }).catch((error) => showMessage(box, error.message));
            return h('section', { class: 'card stack' }, h('h2', { text: t('phonetics') }), h('p', { class: 'muted', text: t('phoneticsHelp') }), list, form, box);
        }

        function brandingCard() {
            const box = h('p', { class: 'message', role: 'alert' });
            const nameField = field('brandName', 'brandName', { required: true, maxlength: 60 });
            const colorField = (id) => h('div', { class: 'field' }, h('label', { for: id, text: t(id) }), h('select', { id, required: true }));
            const primaryField = colorField('brandPrimary');
            const accentField = colorField('brandAccent');
            const name = nameField.querySelector('input');
            const primary = primaryField.querySelector('select');
            const accent = accentField.querySelector('select');
            const preview = h('div', { style: 'padding:20px;border-radius:5px;color:white;font-size:24px;font-weight:700;overflow-wrap:anywhere', 'aria-hidden': 'true' });
            const updatePreview = () => {
                preview.textContent = name.value;
                preview.style.background = `linear-gradient(130deg, ${primary.value}, ${accent.value})`;
            };
            [name, primary, accent].forEach((input) => input.addEventListener('input', updatePreview));
            const save = h('button', { class: 'button button-primary', type: 'submit', text: t('brandingSave'), disabled: true });
            const reset = h('button', { class: 'button', type: 'button', text: t('brandingReset'), disabled: true, onclick: async () => {
                if (!confirm(t('brandingConfirm'))) return;
                await persist({ reset: true });
            } });
            const persist = async (values) => {
                save.disabled = reset.disabled = true; box.textContent = '';
                try {
                    await call('branding_save', values);
                    location.reload();
                } catch (error) {
                    showMessage(box, error.message);
                    save.disabled = reset.disabled = false;
                }
            };
            const form = h('form', { class: 'stack', onsubmit: (event) => {
                event.preventDefault();
                persist({ name: name.value, primary: primary.value, accent: accent.value });
            } }, nameField, h('div', { class: 'row' }, primaryField, accentField), preview, h('div', { class: 'row' }, save, reset), box);
            call('branding_status', {}).then(({ branding, colors }) => {
                for (const [select, current] of [[primary, branding.primary], [accent, branding.accent]]) {
                    const colorOption = (value, label) => h('option', { value, text: `${label} (${value})`, style: `background-color:${value};color:#fff` });
                    select.replaceChildren(...Object.entries(colors).map(([key, value]) => colorOption(value, t('color_' + key))));
                    if (!Object.values(colors).includes(current)) select.append(colorOption(current, t('color_current')));
                }
                name.value = branding.name; primary.value = branding.primary; accent.value = branding.accent;
                updatePreview(); save.disabled = reset.disabled = false;
            }).catch((error) => showMessage(box, error.message));
            return h('section', { class: 'card stack' }, h('h2', { text: t('branding') }), h('p', { class: 'muted', text: t('brandingHelp') }), form);
        }

        function alertsCard() {
            const box = h('p', { class: 'message', role: 'alert' });
            const list = h('div', { class: 'stack', 'aria-live': 'polite' });
            const refresh = h('button', { type: 'button', class: 'button', text: t('refreshAlerts'), onclick: () => load() });
            const load = async () => {
                refresh.disabled = true; box.textContent = '';
                try {
                    const data = await call('monitoring.php');
                    list.replaceChildren(...(data.alerts.length ? data.alerts.map((alert) => {
                        const action = alert.acknowledged_at ? h('span', { class: 'muted', text: t('acknowledged') }) :
                            h('button', { type: 'button', class: 'button small', text: t('acknowledge'), onclick: async (event) => {
                                event.currentTarget.disabled = true;
                                try {
                                    await call('monitoring.php', { id: Number(alert.id), last_seen: alert.last_seen, occurrences: Number(alert.occurrences) });
                                    window.dispatchEvent(new Event('wl-alerts')); await load();
                                } catch (error) { showMessage(box, error.message); event.target.disabled = false; }
                            } });
                        return h('div', { class: 'stack', style: 'border-bottom:1px solid var(--line);padding-bottom:14px;overflow-wrap:anywhere' },
                            h('strong', { text: `${alert.source} / ${alert.code}` }),
                            h('span', { class: 'muted', text: `${t('occurrences')}: ${alert.occurrences} · ${t('lastSeen')}: ${alert.last_seen}` }),
                            alert.reference_id ? h('span', { class: 'muted', text: `${t('reference')}: ${alert.reference_id}` }) : null,
                            h('div', { class: 'row' }, action));
                    }) : [h('p', { text: t('noAlerts') })]));
                } catch (error) { showMessage(box, error.message); }
                finally { refresh.disabled = false; }
            };
            load();
            return h('section', { class: 'card stack' }, h('h2', { text: t('alerts') }), h('p', { class: 'muted', text: t('alertsHelp') }), h('div', { class: 'row' }, refresh), list, box);
        }

        function migrationsCard() {
            const box = h('p', { class: 'message', role: 'alert' });
            const log = h('pre', { class: 'hidden', style: 'padding:12px;border-radius:5px;background:var(--soft);white-space:pre-wrap;font-size:13px' });
            const status = h('p', { class: 'muted', text: t('loading') });
            const run = h('button', { class: 'button button-primary', type: 'button', text: t('runMigrations'), onclick: async () => {
                run.disabled = true; box.textContent = '';
                try {
                    const result = await call('migrate_run', {});
                    log.textContent = result.log.join('\n'); log.classList.remove('hidden');
                    show(result.pending);
                } catch (error) { showMessage(box, error.message); } finally { run.disabled = false; }
            } });
            const show = (pending) => { status.textContent = pending.length ? `${t('pendingMigrations')} ${pending.join(', ')}` : t('dbUpToDate'); };
            call('migrate_status', {}).then((result) => show(result.pending)).catch((error) => showMessage(box, error.message));
            return h('div', { class: 'card stack' }, h('h2', { text: t('migrations') }), status, h('div', { class: 'row' }, run), log, box);
        }



        WL.mountUiPicker(document.getElementById('uiLangPicker'));
        WL.mountContentPicker(document.getElementById('contentLangPicker'));
        WL.onChange(() => { lang = WL.ui; render(); });
        root.textContent = t('loading');
        call('me').then((result) => {
            if (!result.user) { location.href = `login?return_to=${encodeURIComponent(location.pathname + location.search + location.hash)}`; return; }
            me = result.user; csrf = result.csrf; WL.init(result); lang = WL.ui;
            render();
        }).catch((error) => { root.textContent = error.message; });
    </script>
<script src="assets/pwa.js" defer></script>
</body>
</html>
