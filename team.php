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
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Myanmar:wght@400;700&family=Noto+Sans+Thai:wght@400;500;600;700&family=Open+Sans:wght@400;600&family=Roboto:wght@400;500;600;700&family=Varela+Round&display=swap">
    <link rel="stylesheet" href="assets/header.css">
    <style>
        :root { color-scheme: light; --ink: #000; --text: #626262; --muted: #7a7a7a; --line: #d5d8dc; --navy: #252B49; --crimson: #A91B30; --link: #3D4459; --soft: #f4f4f6; --brand-gradient: linear-gradient(130deg, #252B49 0%, #A91B30 100%); --heading-font: "Roboto", "Noto Sans Thai", "Noto Sans Myanmar", sans-serif; }
        * { box-sizing: border-box; }
        body { display: flex; min-width: 0; min-height: 100vh; flex-direction: column; margin: 0; color: var(--text); background: #fff; font: 15px "Open Sans", "Noto Sans Thai", "Noto Sans Myanmar", sans-serif; }
        button, input, select, textarea { font: inherit; }
        button { cursor: pointer; }
        a { color: var(--link); }
        .lang-switch { display: inline-flex; overflow: hidden; border: 2px solid white; border-radius: 999px; }
        .lang-switch button { min-width: 40px; height: 32px; padding: 0 10px; border: 0; color: white; background: transparent; }
        .lang-switch button[aria-pressed="true"] { color: var(--navy); background: white; }
        main { width: 100%; max-width: 860px; flex: 1; margin: 0 auto; padding: 16px 14px 90px; }
        h1, h2, h3 { color: var(--ink); font-family: var(--heading-font); font-weight: 600; }
        h1 { margin: 0 0 14px; font-size: 24px; }
        h2 { margin: 0 0 10px; font-size: 18px; }
        .card { margin-bottom: 14px; padding: 14px; border: 1px solid var(--line); border-radius: 8px; }
        .stack { display: grid; gap: 12px; }
        .field { display: grid; gap: 6px; }
        .field[hidden] { display: none; }
        .field label { color: var(--link); font-size: 13px; font-weight: 600; }
        .field input, .field select { width: 100%; height: 44px; padding: 0 10px; border: 1px solid var(--line); border-radius: 6px; background: white; }
        input:focus, select:focus { border-color: var(--navy); box-shadow: 0 0 0 3px rgb(37 43 73 / 14%); outline: 0; }
        .button { display: inline-flex; min-height: 44px; align-items: center; justify-content: center; padding: 0 16px; border: 1px solid var(--line); border-radius: 6px; color: var(--link); background: white; font-family: var(--heading-font); font-weight: 500; text-decoration: none; }
        .button.small { min-height: 38px; padding: 0 12px; font-size: 13px; }
        .button-primary { border-color: var(--navy); color: white; background: var(--navy); }
        .button-danger { color: var(--crimson); }
        .row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .row.between { justify-content: space-between; }
        .grow { flex: 1; min-width: 0; }
        .muted { color: var(--muted); font-size: 13px; }
        .message { min-height: 22px; margin: 0; font-size: 14px; }
        .message.error { color: var(--crimson); }
        .message.ok { color: #1f7a3d; }
        summary { cursor: pointer; }
        .section-details > summary { padding: 8px 0; font-weight: 600; color: var(--link); }
        .section-details[open] > summary { margin-bottom: 12px; }
        .compact-summary .muted { display: block; margin-top: 4px; font-weight: 400; }
        .filterbar { margin-bottom: 14px; align-items: end; }
        .filterbar .field { flex: 1; min-width: min(100%, 180px); }
        .empty-results[hidden], .card[hidden], .stack[hidden] { display: none; }
        .ui-dialog { width: min(560px, calc(100% - 24px)); max-height: 85vh; padding: 20px; border: 1px solid var(--line); border-radius: 8px; color: var(--text); background: white; }
        .ui-dialog::backdrop { background: rgb(0 0 0 / 45%); }
        .ui-dialog h2 { margin: 0; }
        .ui-dialog .dialog-heading { margin-bottom: 18px; }
        .ui-dialog .field input, .ui-dialog .field select { min-width: 0; }
        .planner-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; }
        .planner-toolbar > strong { margin-right: auto; }
        .planner-help { margin: 0; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; background: var(--soft); font-size: 12px; font-weight: 600; }
        .badge.accepted { color: #1f7a3d; background: #e3f4e8; }
        .badge.declined { color: var(--crimson); background: #fbe5e8; }
        .item { padding: 10px 0; border-bottom: 1px solid var(--line); }
        .item:last-child { border-bottom: 0; }
        .name { color: var(--ink); font-family: var(--heading-font); font-weight: 600; }
        .tabbar { position: fixed; right: 0; bottom: 0; left: 0; z-index: 5; display: flex; border-top: 1px solid var(--line); background: white; padding-bottom: env(safe-area-inset-bottom); }
        .tabbar button { flex: 1; min-height: 56px; padding: 4px; border: 0; color: var(--muted); background: transparent; font-family: var(--heading-font); font-size: 12px; font-weight: 600; }
        .tabbar button[aria-selected="true"] { color: var(--crimson); box-shadow: inset 0 3px 0 var(--crimson); }
        .settings-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 18px; }
        .settings-tabs button[aria-selected="true"] { font-weight: 700; box-shadow: inset 0 -3px 0 var(--crimson); }
        .chips { display: flex; flex-wrap: wrap; gap: 6px; }
        .chips label { display: inline-flex; align-items: center; gap: 4px; padding: 6px 10px; border: 1px solid var(--line); border-radius: 999px; font-size: 13px; }
        main.master-planner { max-width: 1380px; }
        .planner-scroll { min-width: 0; max-height: 70vh; overflow: auto; border: 1px solid var(--line); border-radius: 8px; }
        .planner-table { table-layout: fixed; border-collapse: separate; border-spacing: 0; width: 100%; }
        .planner-table th, .planner-table td { min-width: 0; padding: 6px 0; border-right: 1px solid var(--line); border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; overflow: hidden; overflow-wrap: anywhere; }
        .planner-table tr > th:first-child { width: 130px; }
        .planner-table th > *, .planner-table td > * { min-width: 0; max-width: 100%; }
        .planner-table select { width: 100%; min-width: 0; max-width: 100%; padding-inline: 0; appearance: none; }
        .planner-table .badge { max-width: 100%; padding-inline: 0; white-space: normal; }
        .planner-table thead th { position: sticky; top: 0; z-index: 2; background: var(--soft); }
        .planner-table tbody th { position: sticky; left: 0; z-index: 1; background: var(--soft); }
        .planner-table thead th:first-child { left: 0; z-index: 3; }
        .planner-table .item:first-child { padding-top: 0; }
        .planner-table .item { padding: 4px 0; }
        .planner-table .stack { min-width: 0; grid-template-columns: minmax(0, 1fr); gap: 4px; }
        .planner-table p { margin: 4px 0; }
        .planner-table .message:empty { display: none; }
        .planner-table .item .badge { margin-top: 2px; background: transparent; font-weight: 400; }
        .planner-table .item .badge.declined { font-weight: 600; }
        @media (max-width: 1199px) {
            .planner-table { table-layout: auto; }
            .planner-table th, .planner-table td { min-width: 180px; padding: 6px 10px; overflow: visible; }
            .planner-table tr > th:first-child { min-width: 130px; max-width: 130px; }
            .planner-table select { padding-inline: 8px; appearance: auto; }
            .planner-table .badge { padding-inline: 8px; }
        }
        .availability-editor { margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--line); }
        .card > .availability-editor:first-child { margin-top: 0; padding-top: 0; border-top: 0; }
        .person-settings { margin-top: 12px; border: 1px solid var(--line); border-radius: 6px; overflow: hidden; }
        .person-settings > summary { padding: 10px 12px; background: var(--soft); cursor: pointer; }
        .person-settings > summary .muted { display: block; margin: 4px 0 0 18px; font-weight: 400; }
        .person-settings > .availability-editor { margin: 0; padding: 12px; border-top: 1px solid var(--line); }
        .person-settings > .availability-editor > h2 { display: none; }
        .person-settings > .message { padding: 12px; }
        .service-team-list, .service-song-list { margin: 0; padding-left: 22px; }
        .service-team-list li, .service-song-list li { padding: 5px 0; }
        .service-team-list .badge { margin-left: 8px; }
        .service-card { padding: 16px; gap: 10px; }
        .service-card-header { align-items: baseline; gap: 8px 20px; }
        .service-card-header h2 { margin: 0; font-size: 21px; line-height: 1.25; overflow-wrap: anywhere; }
        .service-card-header .muted { flex-shrink: 0; }
        .service-card .service-section { gap: 8px; }
        .service-card .service-section h3 { margin: 0; font-size: 16px; line-height: 1.4; }
        .service-card p { margin: 0; }
        .service-card-actions { padding-top: 12px; border-top: 1px solid var(--line); }
        .service-availability-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr)); gap: 12px; align-items: start; }
        .service-availability-grid > div { min-width: 0; }
        .service-availability-grid .field label { overflow-wrap: anywhere; }
        .service-availability-grid .message:empty { display: none; }
        .team-positions-scroll { overflow-x: auto; }
        .team-positions { width: 100%; min-width: 480px; table-layout: fixed; border-collapse: collapse; }
        .team-positions th, .team-positions td { padding: 8px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: middle; overflow-wrap: anywhere; }
        .team-positions col:nth-child(1) { width: 40%; }
        .team-positions col:nth-child(2) { width: 25%; }
        .team-positions col:nth-child(3) { width: 35%; }
        .team-positions thead th { color: var(--link); font-size: 13px; }
        .team-positions tbody th { font-weight: 400; }
        .team-positions select { width: 100%; min-width: 0; }
        @media (min-width: 700px) { main { padding-top: 28px; } }
    </style>
</head>
<body>
    <?php renderHeader('team'); ?>
    <main id="root"></main>
    <nav class="tabbar" id="tabs" role="tablist"></nav>
<?php renderFooter(false); ?>
<script src="assets/langs.js"></script>
<script src="assets/datepick.js"></script>
<script>
(() => {
    const messages = {
        en: {
            songs: 'Songs', plans: 'Service plans', team: 'Team', my: 'My schedule', services: 'Services', people: 'People', teams: 'Teams', members: 'Access', settings: 'Settings', openSettingsConfirm: 'Open Settings and discard any unsaved changes?',
            org: 'Organization', newOrg: 'New organization', orgName: 'Organization name', create: 'Create', noOrg: 'You are not in an organization yet. Open an invitation link from your church, or register a new church with a separate account.', landTitle: 'Plan your church’s worship team', landIntro: 'Team helps your church organize everyone who serves, and share the song library with them.', landF1: 'Teams and positions, such as vocals, band, sound and slides', landF2: 'Schedule people for each service, with accept or decline replies', landF3: 'Automatic scheduling that shares the work fairly and respects unavailable dates', landF4: 'Notifications to the installed app, with reminders before each service', landF5: 'Invite volunteers and give leaders the access they need', landCta: 'Register your church', landCtaInvite: 'Create an account to join', landSignIn: 'Sign in', landHave: 'Already have an account?', landInvite: 'You have been invited to join a team. Sign in, or create an account, to accept.', createInAdmin: 'Create an organization in Admin',
            accept: 'Accept', decline: 'Decline', declineNote: 'Reason (optional)', nothing: 'Nothing scheduled.', confirmDeleteService: 'Delete this service, its song plan and all its team assignments?', blockouts: 'Dates I am unavailable', from: 'From', to: 'To', reason: 'Reason', add: 'Add', remove: 'Remove', save: 'Save', saved: 'Saved.',
            noPerson: 'You are not on this organization’s roster.', title: 'Title', date: 'Date', time: 'Time', newService: 'New service', playMode: 'Play mode', editSchedule: 'Edit schedule', nobodyScheduled: 'Nobody is scheduled yet.', noServices: 'No services yet.', backToServices: 'Back to services', serviceDetails: 'Service details', whoServes: 'Who is serving', addPerson: 'Add someone', pickPosition: 'Choose a position…', pickPerson: 'Choose a person…', pickBoth: 'Choose a position and a person.', assignBtn: 'Add to schedule', assign: 'Assign…', unassign: 'Remove',
            name: 'Name', phone: 'Phone', email: 'Email', notify: 'Notify via', positions: 'Positions', addPerson: 'Add person', team1: 'Team name', addTeam: 'Add team', position1: 'New position', confirm: 'Are you sure?',
            invite: 'Create invitation link', level: 'Level', copy: 'Link (valid 7 days):', member: 'Member', scheduler: 'Scheduler', admin: 'Admin', owner: 'Owner', auto: 'Automatic', push: 'App', none: 'None',
            pending: 'Pending', accepted: 'Accepted', declined: 'Declined', joined: 'You joined the organization.', blocked: 'This person is unavailable on that date. Assign anyway?', edit: 'Edit', del: 'Delete', linked: 'linked',
            app: 'App and notifications', installBtn: 'Install app', installHelp: 'Install this site as an app on your device for quick access and notifications.', iosHint: 'On iPhone/iPad: tap Share, then "Add to Home Screen", then open the app from your home screen to enable notifications.', installed: 'Installed as an app.',
            notifySettings: 'Notification settings', notifyHelp: 'Notifications are set in your profile.', planSongs: 'Song plan', autoSchedule: 'Auto-schedule', autoHelp: 'Fill open positions on upcoming services using each person\'s positions and unavailable dates.', autoNone: 'Nothing to fill. Check that people have positions and positions have slots.', autoConfirm: 'Assign and notify', autoUnfilled: 'Could not fill', autoDone: 'Scheduled and notified.', slots: 'People needed per service', pushOn: 'Notifications are on for this device.', pushOff: 'Turn on notifications', pushDisable: 'Turn off', pushTest: 'Send test', pushUnsupported: 'Notifications are not available in this browser.', pushDenied: 'Notifications are blocked. Allow them in your browser settings.', pushFail: 'Could not enable notifications.', pushSent: 'Test sent.', pushNone: 'No device received the test.',
            requestFailed: 'Request failed.', networkError: 'Could not reach the server.', linkCode: 'Link LINE / Messenger', linkHelp: 'Send this code to the organization’s LINE or Messenger account to receive notifications:',
        },
        th: {
            songs: 'เพลง', plans: 'แผนนมัสการ', team: 'ทีม', my: 'ตารางของฉัน', services: 'การนมัสการ', people: 'บุคคล', teams: 'ทีม', members: 'สิทธิ์', settings: 'การตั้งค่า', openSettingsConfirm: 'เปิดการตั้งค่าและละทิ้งการแก้ไขที่ยังไม่บันทึกหรือไม่?',
            org: 'องค์กร', newOrg: 'องค์กรใหม่', orgName: 'ชื่อองค์กร', create: 'สร้าง', noOrg: 'คุณยังไม่ได้อยู่ในองค์กร เปิดลิงก์เชิญจากคริสตจักรของคุณ หรือลงทะเบียนคริสตจักรใหม่ด้วยบัญชีอื่น', landTitle: 'จัดทีมนมัสการของคริสตจักรคุณ', landIntro: 'ทีมช่วยให้คริสตจักรจัดระเบียบผู้ที่รับใช้ทั้งหมด และใช้คลังเพลงร่วมกัน', landF1: 'ทีมและตำแหน่ง เช่น นักร้อง วงดนตรี เสียง และสไลด์', landF2: 'จัดคนเข้าเวรแต่ละนมัสการ พร้อมตอบรับหรือปฏิเสธ', landF3: 'จัดตารางอัตโนมัติอย่างเป็นธรรม โดยเคารพวันที่ไม่สะดวก', landF4: 'แจ้งเตือนไปยังแอปที่ติดตั้ง พร้อมเตือนก่อนนมัสการ', landF5: 'เชิญอาสาสมัคร และให้สิทธิ์ที่จำเป็นแก่ผู้นำ', landCta: 'ลงทะเบียนคริสตจักรของคุณ', landCtaInvite: 'สร้างบัญชีเพื่อเข้าร่วม', landSignIn: 'เข้าสู่ระบบ', landHave: 'มีบัญชีอยู่แล้ว?', landInvite: 'คุณได้รับเชิญเข้าร่วมทีม เข้าสู่ระบบหรือสร้างบัญชีเพื่อตอบรับ', createInAdmin: 'สร้างองค์กรในหน้าผู้ดูแล',
            accept: 'ตอบรับ', decline: 'ปฏิเสธ', declineNote: 'เหตุผล (ไม่บังคับ)', nothing: 'ยังไม่มีตาราง', confirmDeleteService: 'ลบการนมัสการนี้ รวมถึงแผนเพลงและการมอบหมายทีมทั้งหมดหรือไม่?', blockouts: 'วันที่ฉันไม่ว่าง', from: 'ตั้งแต่', to: 'ถึง', reason: 'เหตุผล', add: 'เพิ่ม', remove: 'เอาออก', save: 'บันทึก', saved: 'บันทึกแล้ว',
            noPerson: 'คุณไม่ได้อยู่ในรายชื่อขององค์กรนี้', title: 'ชื่อ', date: 'วันที่', time: 'เวลา', newService: 'การนมัสการใหม่', playMode: 'โหมดนมัสการ', editSchedule: 'แก้ไขตาราง', nobodyScheduled: 'ยังไม่มีใครถูกจัดตาราง', noServices: 'ยังไม่มีการนมัสการ', backToServices: 'กลับไปที่รายการ', serviceDetails: 'รายละเอียด', whoServes: 'ผู้ที่รับใช้', addPerson: 'เพิ่มบุคลากร', pickPosition: 'เลือกตำแหน่ง…', pickPerson: 'เลือกบุคคล…', pickBoth: 'กรุณาเลือกตำแหน่งและบุคคล', assignBtn: 'เพิ่มในตาราง', assign: 'มอบหมาย…', unassign: 'เอาออก',
            name: 'ชื่อ', phone: 'โทรศัพท์', email: 'อีเมล', notify: 'แจ้งเตือนทาง', positions: 'ตำแหน่ง', addPerson: 'เพิ่มบุคคล', team1: 'ชื่อทีม', addTeam: 'เพิ่มทีม', position1: 'ตำแหน่งใหม่', confirm: 'แน่ใจหรือไม่?',
            invite: 'สร้างลิงก์เชิญ', level: 'ระดับ', copy: 'ลิงก์ (ใช้ได้ 7 วัน):', member: 'สมาชิก', scheduler: 'ผู้จัดตาราง', admin: 'ผู้ดูแล', owner: 'เจ้าของ', auto: 'อัตโนมัติ', push: 'แอป', none: 'ไม่แจ้ง',
            pending: 'รอตอบ', accepted: 'ตอบรับแล้ว', declined: 'ปฏิเสธแล้ว', joined: 'เข้าร่วมองค์กรแล้ว', blocked: 'บุคคลนี้ไม่ว่างในวันนั้น ต้องการมอบหมายต่อหรือไม่?', edit: 'แก้ไข', del: 'ลบ', linked: 'เชื่อมแล้ว',
            app: 'แอปและการแจ้งเตือน', installBtn: 'ติดตั้งแอป', installHelp: 'ติดตั้งเว็บไซต์นี้เป็นแอปบนอุปกรณ์เพื่อเข้าถึงได้เร็วและรับการแจ้งเตือน', iosHint: 'บน iPhone/iPad: แตะแชร์ แล้วเลือก "เพิ่มไปยังหน้าจอโฮม" จากนั้นเปิดแอปจากหน้าจอโฮมเพื่อเปิดการแจ้งเตือน', installed: 'ติดตั้งเป็นแอปแล้ว',
            notifySettings: 'ตั้งค่าการแจ้งเตือน', notifyHelp: 'ตั้งค่าการแจ้งเตือนได้ในโปรไฟล์ของคุณ', planSongs: 'แผนเพลง', autoSchedule: 'จัดตารางอัตโนมัติ', autoHelp: 'เติมตำแหน่งว่างในบริการที่จะมาถึง โดยดูตำแหน่งของแต่ละคนและวันที่ไม่ว่าง', autoNone: 'ไม่มีอะไรให้เติม ตรวจสอบว่าบุคลากรมีตำแหน่งและตำแหน่งมีจำนวนคนที่ต้องการ', autoConfirm: 'มอบหมายและแจ้งเตือน', autoUnfilled: 'ไม่สามารถเติมได้', autoDone: 'จัดตารางและแจ้งเตือนแล้ว', slots: 'จำนวนคนต่อบริการ', pushOn: 'เปิดการแจ้งเตือนบนอุปกรณ์นี้แล้ว', pushOff: 'เปิดการแจ้งเตือน', pushDisable: 'ปิด', pushTest: 'ส่งทดสอบ', pushUnsupported: 'เบราว์เซอร์นี้ไม่รองรับการแจ้งเตือน', pushDenied: 'การแจ้งเตือนถูกบล็อก กรุณาอนุญาตในการตั้งค่าเบราว์เซอร์', pushFail: 'ไม่สามารถเปิดการแจ้งเตือนได้', pushSent: 'ส่งทดสอบแล้ว', pushNone: 'ไม่มีอุปกรณ์ได้รับข้อความทดสอบ',
            requestFailed: 'คำขอล้มเหลว', networkError: 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้', linkCode: 'เชื่อม LINE / Messenger', linkHelp: 'ส่งรหัสนี้ไปที่บัญชี LINE หรือ Messenger ขององค์กรเพื่อรับการแจ้งเตือน:',
        },
    };
    const auth = { user: null, csrf: '' };
    messages.en.autoHelp = 'Fill positions from Highest to Lowest priority for each upcoming service. Balance service workloads first, then prefer higher skill levels, rotate positions and balance position usage. Equally suitable choices are shuffled consistently so an unchanged preview matches confirmation. Availability, conflicts and monthly limits still apply.';
    messages.th.autoHelp = 'จัดตำแหน่งตามความสำคัญจากสูงสุดไปต่ำสุดในแต่ละการนมัสการ แบ่งจำนวนครั้งรับใช้ให้สมดุลก่อน แล้วเลือกระดับทักษะที่สูงกว่า สลับตำแหน่งและกระจายงาน ตัวเลือกที่เหมาะสมเท่ากันจะสลับลำดับแบบคงที่เพื่อให้ตัวอย่างตรงกับการยืนยันเมื่อข้อมูลไม่เปลี่ยนแปลง ยังคำนึงถึงวันว่าง เวลาซ้ำ และจำนวนครั้งรับใช้ต่อเดือน';
    Object.assign(messages.en, { skillLevel: 'Skill level', skillBeginner: 'Beginner', skillIntermediate: 'Intermediate', skillAdvanced: 'Advanced', skillHelp: 'Choose a skill level for each selected position. With equal service workloads, auto-scheduling prefers Advanced, then Intermediate, then Beginner, before position rotation.', skillMigration: 'Run migration 011_position_skill_levels in Admin → System to enable position skill levels.' });
    Object.assign(messages.th, { skillLevel: 'ระดับทักษะ', skillBeginner: 'เริ่มต้น', skillIntermediate: 'ปานกลาง', skillAdvanced: 'ชำนาญ', skillHelp: 'เลือกระดับทักษะสำหรับแต่ละตำแหน่ง เมื่อจำนวนครั้งรับใช้เท่ากัน ระบบจะเลือกชำนาญ ตามด้วยปานกลาง และเริ่มต้น ก่อนพิจารณาสลับตำแหน่ง', skillMigration: 'รัน migration 011_position_skill_levels ใน ผู้ดูแล → ระบบ เพื่อเปิดใช้ระดับทักษะรายตำแหน่ง' });
    Object.assign(messages.en, { accountLinked: 'Account linked', inviteInvalid: 'This invitation is invalid, expired or already used. Ask an organization admin for a new link.', invitePerson: 'The person on this invitation no longer exists. Ask an organization admin for a new invitation.', inviteLinked: 'This person is already linked to another account. Sign in with the correct account or contact an organization admin.', inviteRoster: 'Your account is already linked to a different person in this organization. Ask an organization admin to review the roster before accepting this invitation.' });
    Object.assign(messages.en, { viewer: 'Viewer (read-only)', viewerHelp: 'Viewers can read services, song plans and Play, including songs used in this organization’s plans. They cannot edit, schedule, respond or change availability. General Viewer invitations do not add a roster person.', viewerMigration: 'Run migration 014_organization_viewers in Admin → System to enable the Viewer role.' });
    Object.assign(messages.th, { viewer: 'ผู้ชม (ดูอย่างเดียว)', viewerHelp: 'ผู้ชมดูการนมัสการ แผนเพลง และโหมดเล่น รวมถึงเพลงในแผนขององค์กรนี้ได้ แต่แก้ไข จัดตาราง ตอบรับ หรือเปลี่ยนวันว่างไม่ได้ คำเชิญผู้ชมทั่วไปไม่เพิ่มบุคคลในรายชื่อ', viewerMigration: 'รัน migration 014_organization_viewers ใน ผู้ดูแล → ระบบ เพื่อเปิดใช้สิทธิ์ผู้ชม' });
    Object.assign(messages.th, { accountLinked: 'เชื่อมบัญชีแล้ว', inviteInvalid: 'คำเชิญนี้ไม่ถูกต้อง หมดอายุ หรือใช้แล้ว กรุณาขอลิงก์ใหม่จากผู้ดูแลองค์กร', invitePerson: 'ไม่พบบุคคลในคำเชิญนี้แล้ว กรุณาขอคำเชิญใหม่จากผู้ดูแลองค์กร', inviteLinked: 'บุคคลนี้เชื่อมกับบัญชีอื่นแล้ว กรุณาเข้าสู่ระบบด้วยบัญชีที่ถูกต้องหรือติดต่อผู้ดูแลองค์กร', inviteRoster: 'บัญชีของคุณเชื่อมกับบุคคลอื่นในองค์กรนี้แล้ว กรุณาให้ผู้ดูแลองค์กรตรวจสอบรายชื่อก่อนรับคำเชิญ' });
    const root = document.getElementById('root');
    const tabs = document.getElementById('tabs');
    let lang = WL.ui, orgs = [], orgId = 0, data = null, tab = 'my', editId = null, landed = false;
    let plannerMonth = null;
    let peopleQuery = '', peopleTeam = '';

    Object.assign(messages.en, { song_plan: 'Song planner', songPlannerHelp: 'Song planners can add, remove and reorder library songs and change planned keys in this organization. They cannot change service details, schedule people, import/edit library songs or manage the organization.', songPlannerMigration: 'Run migration 015_song_planners in Admin → System to enable Song planners.' });
    Object.assign(messages.th, { song_plan: 'ผู้วางแผนเพลง', songPlannerHelp: 'ผู้วางแผนเพลงเพิ่ม ลบ และเรียงเพลงจากคลัง รวมถึงเปลี่ยนคีย์ในแผนขององค์กรนี้ได้ แต่แก้ไขรายละเอียดการนมัสการ จัดเวรบุคคล นำเข้าหรือแก้ไขเพลงในคลัง หรือจัดการองค์กรไม่ได้', songPlannerMigration: 'รัน migration 015_song_planners ใน ผู้ดูแล → ระบบ เพื่อเปิดใช้ผู้วางแผนเพลง' });
    Object.assign(messages.en, { help: 'Help', close: 'Close', details: 'Details', positionsSkills: 'Positions & skills', serviceDetails: 'Assignments & songs', songCount: 'songs', yourPositions: 'Your positions', noOwnPosition: 'You are not scheduled', searchPeople: 'Search people', allTeams: 'All teams', noPeopleMatch: 'No matching people.', positionsCount: 'positions', positionOptions: 'Position settings', moreActions: 'More actions', editAccess: 'Edit access', aboutAccess: 'About access levels', invitationReady: 'Invitation link ready. Copy it below.', accessHelp: 'Members manage their own responses and availability. Admins manage the roster, services and organization. Owners also manage ownership.' });
    Object.assign(messages.th, { help: 'วิธีใช้', close: 'ปิด', details: 'รายละเอียด', positionsSkills: 'ตำแหน่งและทักษะ', serviceDetails: 'ผู้รับใช้และเพลง', songCount: 'เพลง', yourPositions: 'ตำแหน่งของคุณ', noOwnPosition: 'คุณยังไม่ได้รับมอบหมาย', searchPeople: 'ค้นหาบุคคล', allTeams: 'ทุกทีม', noPeopleMatch: 'ไม่พบบุคคลที่ตรงกัน', positionsCount: 'ตำแหน่ง', positionOptions: 'ตั้งค่าตำแหน่ง', moreActions: 'การดำเนินการอื่น', editAccess: 'แก้ไขสิทธิ์', aboutAccess: 'เกี่ยวกับระดับสิทธิ์', invitationReady: 'สร้างลิงก์เชิญแล้ว คัดลอกได้ด้านล่าง', accessHelp: 'สมาชิกจัดการการตอบรับและวันว่างของตน ผู้ดูแลจัดการรายชื่อ การนมัสการ และองค์กร เจ้าของจัดการสิทธิ์เจ้าของได้ด้วย' });
    const t = (key) => (messages[lang] || messages.en)[key] ?? messages.en[key] ?? key;
    function h(tag, attrs = {}, ...children) {
        const node = document.createElement(tag);
        for (const [key, value] of Object.entries(attrs)) {
            if (value === false || value == null) continue;
            if (key === 'class') node.className = value;
            else if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
            else if (key === 'text') node.textContent = value;
            else if (key === 'value') node.value = value;
            else node.setAttribute(key, value === true ? '' : value);
        }
        for (const child of children.flat()) if (child != null) node.append(child);
        return node;
    }
    async function call(path, options = {}) {
        let response;
        try { response = await fetch(path, { credentials: 'same-origin', ...options, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': auth.csrf } }); }
        catch (error) { throw new Error(t('networkError')); }
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            const inviteError = { invite: 'inviteInvalid', invite_person: 'invitePerson', invite_linked: 'inviteLinked', invite_roster: 'inviteRoster' }[result.code];
            const e = new Error(inviteError ? t(inviteError) : result.error || t('requestFailed')); e.status = response.status; e.code = result.code; throw e;
        }
        return result;
    }
    const get = (action, extra = '') => call(`org.php?action=${action}&org=${orgId}${extra}`);
    const post = (action, body = {}) => call(`org.php?action=${action}`, { method: 'POST', body: JSON.stringify({ org: orgId, ...body }) });
    const atLeast = (need) => ['viewer', 'member', 'song_plan', 'scheduler', 'admin', 'owner'].indexOf(data?.level) >= ['viewer', 'member', 'song_plan', 'scheduler', 'admin', 'owner'].indexOf(need);
    const canPlanTeam = (teamId) => atLeast('admin') || (data?.planner_team_ids || []).includes(teamId);
    function teamPositions(team, byPriority = false) {
        return data.positions.filter((position) => position.team_id === team.id).sort((a, b) =>
            Number(b.id === team.leader_position_id) - Number(a.id === team.leader_position_id)
            || (byPriority ? b.priority - a.priority : 0)
            || a.name.localeCompare(b.name, lang) || a.id - b.id);
    }
    const field = (label, input) => h('div', { class: 'field' }, h('label', { text: label }), input);
    const dmyToIso = (v) => { const m = String(v || '').trim().match(/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/); if (!m) return ''; const iso = `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}`; const d = new Date(iso + 'T00:00:00Z'); return d.getUTCDate() === Number(m[1]) && d.getUTCMonth() + 1 === Number(m[2]) ? iso : ''; };
    const dateInput = (props = {}) => h('input', { type: 'text', inputmode: 'numeric', placeholder: 'dd/mm/yyyy', maxlength: 10, ...props });
    const fmtDate = (d, tm) => [String(d || '').replace(/^(\d{4})-(\d{2})-(\d{2})$/, '$3/$2/$1'), String(tm || '').slice(0, 5)].filter(Boolean).join(' ');
    const msg = h('p', { class: 'message', role: 'status' });
    const say = (text, ok) => { msg.textContent = text; msg.className = 'message ' + (ok ? 'ok' : 'error'); };
    const act = (fn) => async (event) => { try { await fn(event); } catch (error) { say(error.message); } };
    function showDialog(title, content) {
        const previousFocus = document.activeElement;
        const dialog = h('dialog', { class: 'ui-dialog', 'aria-labelledby': 'teamDialogTitle' },
            h('div', { class: 'row between dialog-heading' }, h('h2', { id: 'teamDialogTitle', text: title }),
                h('button', { class: 'button small', type: 'button', text: t('close'), onclick: () => dialog.close() })), content);
        dialog.addEventListener('close', () => { dialog.remove(); if (previousFocus?.isConnected) previousFocus.focus(); });
        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') { event.preventDefault(); dialog.close(); }
        });
        root.append(dialog);
        dialog.showModal();
        return dialog;
    }

    Object.assign(messages.en, { noOrg: 'You are not in an organization yet. Join using an invitation link, or create an organization with this account.', createHelp: 'Use this account in multiple organizations. You own organizations you create; each organization has its own members, roles and schedules.', switchOrg: 'Switch organization', discardOrg: 'Switch organization and discard any unsaved changes?', createdOrg: 'Organization created.' });
    Object.assign(messages.th, { noOrg: 'คุณยังไม่ได้อยู่ในองค์กร เข้าร่วมผ่านลิงก์เชิญหรือสร้างองค์กรด้วยบัญชีนี้', createHelp: 'ใช้บัญชีเดียวกับหลายองค์กรได้ คุณเป็นเจ้าขององค์กรที่สร้าง แต่ละองค์กรมีสมาชิก สิทธิ์ และตารางแยกกัน', switchOrg: 'เปลี่ยนองค์กร', discardOrg: 'เปลี่ยนองค์กรและละทิ้งการแก้ไขที่ยังไม่บันทึกหรือไม่?', createdOrg: 'สร้างองค์กรแล้ว' });
    Object.assign(messages.en, { priority: 'Priority', priorityHighest: 'Highest', priorityHigh: 'High', priorityNormal: 'Normal', priorityLow: 'Low', priorityLowest: 'Lowest', priorityHelp: 'Auto-scheduling fills higher priority positions first. Within each priority, scarce skills and fair workload still apply.', priorityMigration: 'Run migration 004_five_level_priority in Admin → System to enable five priority levels.' });
    Object.assign(messages.th, { priority: 'ความสำคัญ', priorityHighest: 'สูงสุด', priorityHigh: 'สูง', priorityNormal: 'ปกติ', priorityLow: 'ต่ำ', priorityLowest: 'ต่ำสุด', priorityHelp: 'จัดเวรอัตโนมัติให้ตำแหน่งความสำคัญสูงกว่าก่อน ในแต่ละระดับยังคำนึงถึงทักษะที่หายากและการแบ่งงานอย่างเป็นธรรม', priorityMigration: 'รัน migration 004_five_level_priority ใน ผู้ดูแล → ระบบ เพื่อเปิดใช้ความสำคัญห้าระดับ' });
    Object.assign(messages.en, { positionHeader: 'Position', peopleNeeded: 'People needed', actions: 'Actions' });
    Object.assign(messages.th, { positionHeader: 'ตำแหน่ง', peopleNeeded: 'จำนวนคนที่ต้องการ', actions: 'การดำเนินการ' });
    Object.assign(messages.en, { previousMonth: 'Previous month', nextMonth: 'Next month', currentMonth: 'Current month' });
    Object.assign(messages.th, { previousMonth: 'เดือนก่อนหน้า', nextMonth: 'เดือนถัดไป', currentMonth: 'เดือนปัจจุบัน' });
    Object.assign(messages.en, { servingLimits: 'Monthly serving limits', totalServing: 'Total services per month', noLimit: 'No limit', servingLimitsHelp: 'Count each service once overall and once per team, even with multiple positions. Blank means no limit; 0 means do not auto-schedule. Limits apply within this organization and do not remove existing assignments. Manual scheduling remains available. A person with limits is not auto-scheduled for undated services.', limitsMigration: 'Monthly serving limits require migration 002_serving_limits. Ask a site admin to run migrations in Admin → System.' });
    Object.assign(messages.th, { servingLimits: 'จำนวนครั้งรับใช้ต่อเดือน', totalServing: 'จำนวนการนมัสการรวมต่อเดือน', noLimit: 'ไม่จำกัด', servingLimitsHelp: 'นับแต่ละการนมัสการครั้งเดียวโดยรวมและครั้งเดียวต่อทีม แม้รับใช้หลายตำแหน่ง เว้นว่างคือไม่จำกัด 0 คือไม่จัดเวรอัตโนมัติ ใช้เฉพาะองค์กรนี้และไม่ลบเวรที่มีอยู่ ยังจัดเวรด้วยตนเองได้ ผู้ที่กำหนดจำนวนครั้งจะไม่ถูกจัดเวรอัตโนมัติในการนมัสการที่ไม่ระบุวันที่', limitsMigration: 'ต้องใช้ migration 002_serving_limits เพื่อกำหนดจำนวนครั้งรับใช้ ขอให้ผู้ดูแลเว็บไซต์รัน migration ใน ผู้ดูแล → ระบบ' });
    Object.assign(messages.en, { scheduleConflict: 'This person is already scheduled in a position at this service time. Assign another position anyway?', noAvailablePeople: 'None available', schedulingHelp: 'Choose active people who hold this position, are available, and are not already scheduled at this service time. Services without a time reserve the whole date.' });
    Object.assign(messages.th, { scheduleConflict: 'บุคคลนี้มีตำแหน่งรับใช้ในเวลานี้แล้ว ต้องการมอบหมายอีกตำแหน่งหรือไม่?', noAvailablePeople: 'ไม่มีคนว่าง', schedulingHelp: 'เลือกบุคคลที่ยังรับใช้ มีตำแหน่งนี้ ว่าง และยังไม่ได้รับมอบหมายในเวลานี้ การนมัสการที่ไม่ระบุเวลาถือว่าจองทั้งวัน' });
    Object.assign(messages.en, { leaderDoubleBooking: 'Allow team leader to serve in another position in this team', leaderHelp: 'Allows the leader position plus one other position in the same team and service. Other time conflicts and unavailable dates still apply.', leaderMigration: 'Run migration 003_team_leaders in Admin → System to enable default team leaders and leader scheduling settings.', teamLeader: 'Team leader' });
    Object.assign(messages.en, { noTeamLead: 'Cannot also be team leader', noTeamLeadHelp: 'Checked positions cannot be combined with team leader at the same service, even when leader double booking is enabled. Existing assignments are kept and flagged in Master planner.', leaderPositionConflict: 'Position cannot also be team leader', leaderRestrictionMigration: 'Run migration 010_position_leader_restrictions in Admin → System to enable per-position leader restrictions.' });
    Object.assign(messages.en, { allowTeamLead: 'Allow team leader in this position', allowTeamLeadHelp: 'Check a position to allow its qualified person to also be team leader at the same service. No team-wide switch is required. At most one other position is allowed; availability, conflicts and serving limits still apply.', leaderBookingMigration: 'Run migration 012_position_leader_booking in Admin → System to use a single per-position leader permission.' });
    Object.assign(messages.th, { allowTeamLead: 'อนุญาตหัวหน้าทีมรับใช้ตำแหน่งนี้พร้อมกัน', allowTeamLeadHelp: 'เลือกตำแหน่งเพื่ออนุญาตให้ผู้ที่มีทักษะรับใช้เป็นหัวหน้าทีมพร้อมกันในการนมัสการเดียวกัน ไม่ต้องเปิดสวิตช์ระดับทีม รับใช้เพิ่มได้หนึ่งตำแหน่งเท่านั้น ยังคงตรวจสอบวันว่าง เวลาซ้ำ และจำนวนครั้งรับใช้', leaderBookingMigration: 'รัน migration 012_position_leader_booking ใน ผู้ดูแล → ระบบ เพื่อใช้สิทธิ์หัวหน้าทีมรายตำแหน่ง' });
    Object.assign(messages.th, { noTeamLead: 'ไม่สามารถเป็นหัวหน้าทีมพร้อมกัน', noTeamLeadHelp: 'ตำแหน่งที่เลือกไม่สามารถเป็นหัวหน้าทีมในการนมัสการเดียวกันได้ แม้เปิดให้หัวหน้าทีมรับใช้อีกตำแหน่ง งานที่จัดไว้แล้วจะยังคงอยู่และแสดงคำเตือนในตารางหลัก', leaderPositionConflict: 'ตำแหน่งนี้ไม่สามารถเป็นหัวหน้าทีมพร้อมกัน', leaderRestrictionMigration: 'รัน migration 010_position_leader_restrictions ใน ผู้ดูแล → ระบบ เพื่อเปิดใช้ข้อจำกัดหัวหน้าทีมรายตำแหน่ง' });
    Object.assign(messages.th, { leaderDoubleBooking: 'อนุญาตให้หัวหน้าทีมรับใช้อีกตำแหน่งในทีมนี้', leaderHelp: 'อนุญาตตำแหน่งหัวหน้าทีมพร้อมอีกหนึ่งตำแหน่งในทีมและการนมัสการเดียวกัน ยังตรวจสอบเวลาที่ซ้ำกันและวันที่ไม่ว่าง', leaderMigration: 'รัน migration 003_team_leaders ใน ผู้ดูแล → ระบบ เพื่อเปิดใช้ตำแหน่งหัวหน้าทีมเริ่มต้นและการตั้งค่าตาราง', teamLeader: 'หัวหน้าทีม' });
    Object.assign(messages.en, { serviceAvailability: 'Availability by service', available: 'Available', unavailable: 'Unavailable', serviceAvailabilityHelp: 'Selections save automatically. Available does not override an unavailable date range. Existing assignments stay in place; contact your planner if you cannot serve.', serviceAvailabilityMigration: 'Run migration 005_service_availability in Admin → System to select availability per service.', dateUnavailable: 'Unavailable date range applies.', blocked: 'This person is unavailable for this service or date. Assign anyway?' });
    Object.assign(messages.th, { serviceAvailability: 'ความพร้อมแต่ละการนมัสการ', available: 'ว่าง', unavailable: 'ไม่ว่าง', serviceAvailabilityHelp: 'บันทึกอัตโนมัติ การเลือกว่างไม่ยกเลิกช่วงวันที่ไม่ว่าง เวรเดิมยังอยู่ กรุณาติดต่อผู้จัดตารางหากรับใช้ไม่ได้', serviceAvailabilityMigration: 'รัน migration 005_service_availability ใน ผู้ดูแล → ระบบ เพื่อเลือกความพร้อมแต่ละการนมัสการ', dateUnavailable: 'อยู่ในช่วงวันที่ไม่ว่าง', blocked: 'บุคคลนี้ไม่ว่างสำหรับการนมัสการหรือวันนี้ ต้องการมอบหมายต่อหรือไม่?' });
    Object.assign(messages.en, { masterPlanner: 'Master planner', plannerHelp: 'All dated services in the selected month, including completed services. Desktop columns fit the page width; on tablet and mobile, scroll across to see more services.', noPositions: 'No positions yet. Add positions in Teams to build the planner.', unassigned: 'Unassigned', undated: 'No date', availability: 'Availability', availabilityHelp: 'Available unless an unavailable date range is listed below. These dates apply to every position and are used by auto-scheduling.', noBlockouts: 'No unavailable dates recorded.', invalidDates: 'Choose valid dates (dd/mm/yyyy), with the end on or after the start.', editBlockout: 'Edit unavailable dates', availabilityConflict: 'Unavailable on this date', availabilityConflictHelp: 'Changing availability does not remove existing assignments. Review any scheduling conflicts in the master planner.', cancel: 'Cancel' });
    Object.assign(messages.th, { masterPlanner: 'ตารางวางแผนรวม', plannerHelp: 'การนมัสการที่ระบุวันที่ทั้งหมดในเดือนที่เลือก รวมรายการที่ผ่านมาแล้ว บนเดสก์ท็อปคอลัมน์พอดีกับความกว้างหน้า บนแท็บเล็ตและมือถือให้เลื่อนในแนวนอนเพื่อดูเพิ่มเติม', noPositions: 'ยังไม่มีตำแหน่ง เพิ่มตำแหน่งในหน้าทีมเพื่อสร้างตาราง', unassigned: 'ยังไม่ได้มอบหมาย', undated: 'ไม่ระบุวันที่', availability: 'วันว่าง', availabilityHelp: 'ถือว่าว่างยกเว้นช่วงวันที่ไม่ว่างที่ระบุด้านล่าง ใช้กับทุกตำแหน่งและการจัดเวรอัตโนมัติ', noBlockouts: 'ยังไม่ได้ระบุวันที่ไม่ว่าง', invalidDates: 'เลือกวันที่ที่ถูกต้อง (dd/mm/yyyy) โดยวันสิ้นสุดต้องไม่ก่อนวันเริ่มต้น', editBlockout: 'แก้ไขวันที่ไม่ว่าง', availabilityConflict: 'ไม่ว่างในวันนี้', availabilityConflictHelp: 'การเปลี่ยนวันว่างไม่ลบการมอบหมายที่มีอยู่ ตรวจสอบวันที่ขัดแย้งในตารางวางแผนรวม', cancel: 'ยกเลิก' });
    Object.assign(messages.en, { availabilityHelp: 'Choose availability per service or add unavailable date ranges. Both apply to every position and auto-scheduling.', availabilityConflict: 'Unavailable for this service', serviceAvailabilityWindowHelp: 'All dated services this month are shown, including completed services. Next month appears during the final seven days of this month.' });
    Object.assign(messages.th, { availabilityHelp: 'เลือกความพร้อมแต่ละการนมัสการหรือเพิ่มช่วงวันที่ไม่ว่าง ใช้กับทุกตำแหน่งและการจัดเวรอัตโนมัติ', availabilityConflict: 'ไม่ว่างสำหรับการนมัสการนี้', serviceAvailabilityWindowHelp: 'แสดงการนมัสการที่ระบุวันที่ทั้งหมดในเดือนนี้ รวมรายการที่ผ่านมาแล้ว เดือนถัดไปจะแสดงในช่วงเจ็ดวันสุดท้ายของเดือนนี้' });
    Object.assign(messages.en, { plannerTeams: 'Planner teams', plannerTeamsHelp: 'Select one or more teams for a planner. Planners can assign and auto-schedule only these teams; shared services, song plans and roster edits require an admin.', plannerTeamsMigration: 'Run migration 006_planner_teams in Admin → System to configure planner teams.', noPlannerTeams: 'Ask an organization admin to select your planner teams.', plannerInviteHelp: 'Invite new planners as members, then select their planner role and teams after they join.', scheduler: 'Planner' });
    Object.assign(messages.th, { plannerTeams: 'ทีมที่วางแผนได้', plannerTeamsHelp: 'เลือกหนึ่งทีมหรือหลายทีมสำหรับผู้วางแผน สามารถมอบหมายและจัดเวรอัตโนมัติได้เฉพาะทีมเหล่านี้ การแก้ไขการนมัสการ แผนเพลง และรายชื่อบุคลากรต้องเป็นผู้ดูแล', plannerTeamsMigration: 'รัน migration 006_planner_teams ใน ผู้ดูแล → ระบบ เพื่อกำหนดทีมผู้วางแผน', noPlannerTeams: 'ขอให้ผู้ดูแลองค์กรเลือกทีมที่คุณวางแผนได้', plannerInviteHelp: 'เชิญผู้วางแผนใหม่เป็นสมาชิกก่อน แล้วเลือกบทบาทผู้วางแผนและทีมหลังเข้าร่วม', scheduler: 'ผู้วางแผน' });
    Object.assign(messages.en, { songAccess: 'Allow this team to view songs and service song plans', songAccessMigration: 'Run migration 007_team_song_access in Admin → System to configure song-enabled teams.', noServiceSongs: 'No songs scheduled.', songKey: 'Key' });
    Object.assign(messages.th, { songAccess: 'อนุญาตทีมนี้ดูเพลงและแผนเพลงการนมัสการ', songAccessMigration: 'รัน migration 007_team_song_access ใน ผู้ดูแล → ระบบ เพื่อกำหนดทีมที่เข้าถึงเพลงได้', noServiceSongs: 'ยังไม่มีเพลงในแผน', songKey: 'คีย์' });
    let renderVersion = 0;
    function createOrgForm() {
        const name = h('input', { id: 'newOrgName', required: true, maxlength: 150, autocomplete: 'organization' });
        const submit = h('button', { type: 'submit', class: 'button button-primary', text: t('create') });
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const form = h('form', { class: 'stack', onsubmit: async event => {
            event.preventDefault();
            if (editId !== null && !confirm(t('discardOrg'))) return;
            submit.disabled = true; errorBox.textContent = '';
            try {
                const result = await post('org_create_self', { name: name.value });
                editId = null; tab = 'my'; landed = false;
                history.replaceState(null, '', location.pathname + location.search);
                await loadOrgs(result.id);
                say(t('createdOrg'), true);
            } catch (error) { errorBox.textContent = error.message; }
            finally { submit.disabled = false; }
        } }, h('p', { class: 'muted', text: t('createHelp') }), h('div', { class: 'field' }, h('label', { for: 'newOrgName', text: t('orgName') }), name), submit, errorBox);
        return h('details', { class: 'card' }, h('summary', { text: t('newOrg') }), form);
    }
    function rememberOrg() {
        try { localStorage.setItem('wl_org', String(orgId)); }
        catch (error) { console.warn('Organization selection cannot be saved.', error); }
        const url = new URL(location.href);
        url.searchParams.set('org', orgId);
        url.searchParams.delete('invite');
        history.replaceState(null, '', url.pathname + url.search + url.hash);
    }
    async function render() {
        const version = ++renderVersion;
        const openTeams = [...root.querySelectorAll('details[data-team-id][open]')].map((node) => node.dataset.teamId);
        if (!auth.user) { tabs.replaceChildren(); renderLanding(); return; }
        document.querySelectorAll('[data-i18n]').forEach((n) => { n.textContent = t(n.dataset.i18n); });
        document.getElementById('accountLink').textContent = auth.user ? (auth.user.display_name || auth.user.username) : '';
        document.title = `${t('team')} – OpenPlanner`;
        if (!orgs.length) {
            root.replaceChildren(h('h1', { text: t('team') }), h('p', { text: t('noOrg') }),
                createOrgForm(), msg);
            return;
        }
        const overview = await get('overview');
        if (version !== renderVersion) return;
        data = overview;
        if (['#services', '#planner'].includes(location.hash) && !landed) { tab = location.hash === '#planner' ? 'planner' : 'services'; landed = true; }
        const hm = location.hash.match(/^#service-(\d+|new)$/);
        if (hm && editId === null && atLeast('scheduler')) { editId = hm[1] === 'new' ? 'new' : +hm[1]; tab = 'services'; }
        const list = [...(data.level === 'viewer' ? [] : [['my', t('my')]]), ['services', t('services')]];
        if (atLeast('scheduler')) list.push(['planner', t('masterPlanner')]);
        const settingsTabs = [['people', t('people')], ['teams', t('teams')], ['members', t('members')]];
        const inSettings = atLeast('admin') && settingsTabs.some(([key]) => key === tab);
        if (!inSettings && !list.some(([k]) => k === tab)) tab = list[0][0], editId = null, landed = false;
        const primaryTab = inSettings ? 'settings' : tab;
        // Keep the tab bar in place between renders and only update it when the set of tabs or their labels change.
        const signature = list.map(([k, l]) => k + l).join('|');
        if (tabs.dataset.sig !== signature) {
            tabs.dataset.sig = signature;
            tabs.replaceChildren(...list.map(([key, label]) => h('button', { role: 'tab', 'data-key': key, text: label, onclick: act(async () => { tab = key; editId = null; if (location.hash) history.pushState(null, '', location.pathname + location.search); msg.textContent = ''; await render(); }) })));
        }
        for (const button of tabs.children) button.setAttribute('aria-selected', String(button.dataset.key === primaryTab));
        const picker = h('select', { id: 'organizationPicker', 'aria-label': t('switchOrg'), onchange: act(async (e) => {
            if (editId !== null && !confirm(t('discardOrg'))) { e.target.value = String(orgId); return; }
            orgId = +e.target.value; editId = null; landed = false; msg.textContent = '';
            const url = new URL(location.href); url.hash = '';
            history.replaceState(null, '', url.pathname + url.search);
            rememberOrg(); await render();
        }) },
            orgs.map((o) => h('option', { value: o.id, text: o.name, selected: o.id === orgId })));
        const body = await ({ my: viewMy, services: viewServices, planner: viewPlanner, people: viewPeople, teams: viewTeams, members: viewMembers })[tab]();
        if (version !== renderVersion) return;
        root.classList.toggle('master-planner', tab === 'planner');
        const orgName = h('p', { class: 'muted', style: 'margin:0;font-weight:600', text: orgs.find((o) => o.id === orgId)?.name || '' });
        root.replaceChildren(...[h('div', { class: 'row between' }, h('div', {}, orgName, h('h1', { text: inSettings ? t('settings') : list.find(([k]) => k === primaryTab)[1] })),
            h('div', { class: 'row' }, orgs.length > 1 ? field(t('switchOrg'), picker) : null,
                atLeast('admin') ? h('button', { class: 'button' + (inSettings ? ' button-primary' : ''), text: t('settings'), 'aria-pressed': String(inSettings), onclick: act(async () => {
                    if (inSettings) return;
                    if (editId !== null && !confirm(t('openSettingsConfirm'))) return;
                    tab = 'people'; editId = null;
                    if (location.hash) history.pushState(null, '', location.pathname + location.search);
                    msg.textContent = ''; await render();
                }) }) : null)),
            inSettings ? h('nav', { class: 'settings-tabs', role: 'tablist', 'aria-label': t('settings') },
                settingsTabs.map(([key, label]) => h('button', { class: 'button' + (tab === key ? ' button-primary' : ''), role: 'tab', 'aria-selected': String(tab === key), text: label, onclick: act(async () => { tab = key; msg.textContent = ''; await render(); }) }))) : null,
            inSettings ? h('h2', { text: t(tab) }) : null,
            data.level === 'scheduler' && !data.planner_team_ids.length ? h('p', { class: 'message error', text: data.planner_teams_ready ? t('noPlannerTeams') : t('plannerTeamsMigration') }) : null,
            body, msg].filter((node) => node !== null));
        for (const id of openTeams) {
            const team = root.querySelector(`details[data-team-id="${id}"]`);
            if (team) team.open = true;
        }
    }

    const statusBadge = (s) => h('span', { class: 'badge ' + s, text: t(s) });

    async function viewMy() {
        const me = await get('my');
        if (!me.person) return h('div', {}, h('p', { text: t('noPerson') }));
        const limits = await get('serving_limits');
        const serviceAvailability = await get('service_availability');
        const items = me.assignments.map((a) => h('div', { class: 'item' },
            h('div', { class: 'row between' }, h('span', { class: 'name', text: a.title }), statusBadge(a.status)),
            h('div', { class: 'muted', text: `${fmtDate(a.service_date, a.service_time)} · ${a.team} – ${a.position}` }),
            a.status === 'pending' ? h('div', { class: 'row', style: 'margin-top:8px' },
                h('button', { class: 'button small button-primary', text: t('accept'), onclick: act(async () => { await post('respond', { id: a.id, status: 'accepted' }); render(); }) }),
                h('button', { class: 'button small button-danger', text: t('decline'), onclick: act(async () => { const note = prompt(t('declineNote')) ?? ''; await post('respond', { id: a.id, status: 'declined', note }); render(); }) })) : null));
        return h('div', {},
            h('div', { class: 'card' }, items.length ? items : h('p', { class: 'muted', text: t('nothing') })),
            schedulingSettings('servingLimits', servingLimitsEditor(limits)),
            schedulingSettings('availability', availabilityEditor(me.blockouts, undefined, { ...serviceAvailability, unavailable: serviceAvailability.unavailable?.[me.person.id] || [] })));
    }

    function schedulingSettings(key, editor, personId) {
        const description = key === 'servingLimits'
            ? (lang === 'th' ? 'จำนวนครั้งรับใช้รวมและต่อทีมในแต่ละเดือน' : 'Monthly totals and limits for each team')
            : (lang === 'th' ? 'ความพร้อมแต่ละการนมัสการและช่วงวันที่ไม่ว่าง' : 'Service availability and unavailable date ranges');
        return h('details', { class: personId === undefined ? 'card' : 'person-settings', 'data-settings': `${key}-${personId ?? 'self'}` },
            h('summary', { class: 'name' }, t(key), personId === undefined ? null : h('span', { class: 'muted', text: description })), editor);
    }

    function servingLimitsEditor(limits, personId) {
        if (!limits.ready) return h('p', { class: 'message error', text: t('limitsMigration') });
        const makeInput = (value, label) => h('input', { type: 'number', min: 0, max: 100, step: 1, value: value ?? '', placeholder: t('noLimit'), 'aria-label': label });
        const total = makeInput(limits.total, t('totalServing'));
        const teams = data.teams.map((team) => ({ team, input: makeInput(limits.teams?.[team.id], team.name) }));
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const save = h('button', { class: 'button button-primary', type: 'submit', text: t('save') });
        return h('form', { class: 'stack availability-editor', onsubmit: async (event) => {
            event.preventDefault(); save.disabled = true; errorBox.textContent = '';
            try {
                await post('serving_limits_save', { ...(personId === undefined ? {} : { person_id: personId }),
                    total: total.value === '' ? null : Number(total.value),
                    teams: Object.fromEntries(teams.map(({ team, input }) => [team.id, input.value === '' ? null : Number(input.value)])) });
                say(t('saved'), true);
            } catch (error) { errorBox.textContent = error.message; }
            finally { save.disabled = false; }
        } }, h('h2', { text: t('servingLimits') }), h('p', { class: 'muted', text: t('servingLimitsHelp') }),
            field(t('totalServing'), total), teams.map(({ team, input }) => field(team.name, input)), save, errorBox);
    }

    function serviceAvailabilityEditor(availability, blockouts, personId) {
        if (!availability.ready) return h('p', { class: 'message error', text: t('serviceAvailabilityMigration') });
        const unavailable = new Set(availability.unavailable);
        return h('div', { class: 'stack' }, h('h3', { text: t('serviceAvailability') }), h('p', { class: 'muted', text: t('serviceAvailabilityHelp') }),
            h('p', { class: 'muted', text: t('serviceAvailabilityWindowHelp') }),
            availability.services.length ? h('div', { class: 'service-availability-grid' }, availability.services.map((service) => {
                let saved = unavailable.has(service.id) ? '0' : '1';
                const errorBox = h('p', { class: 'message error', role: 'alert' });
                const label = `${service.title} · ${fmtDate(service.service_date, service.service_time) || t('undated')}`;
                const select = h('select', { 'aria-label': label, onchange: async () => {
                    select.disabled = true; errorBox.textContent = '';
                    try {
                        await post('service_availability_save', { ...(personId === undefined ? {} : { person_id: personId }), service_id: service.id, available: select.value === '1' });
                        saved = select.value; say(t('saved'), true);
                    } catch (error) { select.value = saved; errorBox.textContent = error.message; }
                    finally { select.disabled = false; }
                } }, h('option', { value: '1', text: t('available'), selected: saved === '1' }), h('option', { value: '0', text: t('unavailable'), selected: saved === '0' }));
                const blocked = blockouts.some((block) => service.service_date && block.start_date <= service.service_date && block.end_date >= service.service_date);
                return h('div', { class: 'stack' }, field(label, select), blocked ? h('p', { class: 'muted', text: t('dateUnavailable') }) : null, errorBox);
            })) : h('p', { class: 'muted', text: t('noServices') }));
    }

    function availabilityEditor(blockouts, personId, serviceAvailability) {
        const scope = personId === undefined ? {} : { person_id: personId };
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const start = dateInput({ required: true, 'aria-label': t('from') }), end = dateInput({ 'aria-label': t('to') });
        const refreshAvailability = async () => {
            await render();
            if (personId !== undefined) {
                const card = root.querySelector(`details[data-person-id="${personId}"]`);
                if (card) card.open = true;
            }
            const settings = root.querySelector(`details[data-settings="availability-${personId ?? 'self'}"]`);
            if (settings) settings.open = true;
            say(t('saved'), true);
        };
        let editingId = null;
        const save = h('button', { class: 'button button-primary', type: 'submit', text: t('add') });
        const cancel = h('button', { class: 'button', type: 'button', text: t('cancel'), hidden: true, onclick: () => {
            editingId = null; start.value = ''; end.value = ''; save.textContent = t('add'); cancel.hidden = true; errorBox.textContent = '';
        } });
        const form = h('form', { class: 'stack', onsubmit: async (event) => {
            event.preventDefault();
            const from = dmyToIso(start.value), to = end.value.trim() ? dmyToIso(end.value) : from;
            errorBox.textContent = '';
            if (!from || !to || to < from) { errorBox.textContent = t('invalidDates'); return; }
            save.disabled = true;
            try {
                await post('blockout_save', { ...scope, ...(editingId === null ? {} : { id: editingId }), start_date: from, end_date: to });
                await refreshAvailability();
            } catch (error) { errorBox.textContent = error.message; }
            finally { save.disabled = false; }
        } }, field(t('from'), start), field(t('to'), end), h('div', { class: 'row' }, save, cancel), errorBox);
        return h('section', { class: 'stack availability-editor' }, h('h2', { text: t('availability') }), h('p', { class: 'muted', text: t('availabilityHelp') }),
            personId === undefined ? null : h('p', { class: 'muted', text: t('availabilityConflictHelp') }),
            serviceAvailabilityEditor(serviceAvailability, blockouts, personId),
            h('h3', { text: t('blockouts') }),
            blockouts.length ? blockouts.map((block) => h('div', { class: 'row between item' }, h('span', { class: 'grow', text: `${fmtDate(block.start_date)} – ${fmtDate(block.end_date)}` }),
                h('button', { class: 'button small', type: 'button', text: t('edit'), 'aria-label': `${t('editBlockout')}: ${fmtDate(block.start_date)} – ${fmtDate(block.end_date)}`, onclick: () => {
                    editingId = block.id; start.value = fmtDate(block.start_date); end.value = fmtDate(block.end_date); save.textContent = t('save'); cancel.hidden = false; errorBox.textContent = ''; start.focus();
                } }),
                h('button', { class: 'button small button-danger', type: 'button', text: t('remove'), onclick: async (event) => {
                    const button = event.currentTarget;
                    button.disabled = true; errorBox.textContent = '';
                    try { await post('blockout_delete', { ...scope, id: block.id }); await refreshAvailability(); }
                    catch (error) { errorBox.textContent = error.message; }
                    finally { button.disabled = false; }
                } }))) : h('p', { class: 'muted', text: t('noBlockouts') }), form);
    }

    function autoScheduler(month) {
        const out = h('div', { class: 'stack' });
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const perform = (commit) => async (event) => {
            const button = event.currentTarget;
            button.disabled = true; errorBox.textContent = '';
            try { await run(commit); }
            catch (error) { errorBox.textContent = error.message; }
            finally { button.disabled = false; }
        };
        const run = async (commit) => {
            const r = await post('autoschedule', { commit, month });
            out.replaceChildren();
            if (commit) { say(t('autoDone'), true); await render(); return; }
            if (!r.assignments.length && !r.unfilled.length) { out.append(h('p', { class: 'muted', text: t('autoNone') })); return; }
            out.append(...r.assignments.map((a) => h('div', { class: 'item' }, h('span', { class: 'name', text: `${a.person} → ${a.team} – ${a.position}` }), h('div', { class: 'muted', text: `${a.service} · ${fmtDate(a.date, a.time)}` }))));
            if (r.unfilled.length) out.append(h('p', { class: 'muted', text: `${t('autoUnfilled')}: ` + r.unfilled.map((u) => `${u.service} (${u.team} – ${u.position} ×${u.missing})`).join('; ') }));
            if (r.assignments.length) out.append(h('button', { class: 'button button-primary', type: 'button', text: t('autoConfirm'), onclick: perform(true) }));
        };
        return h('div', { class: 'stack' }, h('p', { class: 'muted', text: t('autoHelp') }), h('button', { class: 'button button-primary', type: 'button', text: t('autoSchedule'), onclick: perform(false) }), errorBox, out);
    }

    async function viewPlanner() {
        const { services, month, previous_month, next_month } = await get('schedule', `&scope=planner${plannerMonth ? `&month=${encodeURIComponent(plannerMonth)}` : ''}`);
        const monthLabel = new Date(`${month}-01T00:00:00Z`).toLocaleDateString(lang === 'th' ? 'th-TH-u-ca-gregory' : 'en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' });
        const changeMonth = (value) => act(async () => { plannerMonth = value; await render(); });
        const navigation = h('div', { class: 'planner-toolbar' },
            h('strong', { text: monthLabel }),
            h('div', { class: 'row' },
                h('button', { class: 'button', type: 'button', text: t('previousMonth'), disabled: !previous_month, onclick: changeMonth(previous_month) }),
                h('button', { class: 'button', type: 'button', text: t('currentMonth'), onclick: changeMonth(null) }),
                h('button', { class: 'button', type: 'button', text: t('nextMonth'), onclick: changeMonth(next_month) })),
            h('button', { class: 'button', type: 'button', text: t('autoSchedule'), onclick: () => showDialog(t('autoSchedule'), autoScheduler(month)) }),
            h('details', { class: 'section-details planner-help' }, h('summary', { text: t('help') }),
                h('p', { class: 'muted', text: t('plannerHelp') }), h('p', { class: 'muted', text: t('schedulingHelp') })));
        const { blockouts } = atLeast('admin') ? await get('availability') : { blockouts: [] };
        if (!services.length) return h('div', { class: 'stack' }, navigation, h('p', { class: 'muted', text: t('noServices') }));
        if (!data.positions.length) return h('div', { class: 'stack' }, navigation, h('p', { class: 'muted', text: t('noPositions') }));
        const rows = data.teams.flatMap((team) => teamPositions(team, true).map((position) => h('tr', {},
            h('th', { scope: 'row' }, h('div', { class: 'name', text: position.name }), h('div', { class: 'muted', text: team.name })),
            services.map((service) => {
                const assignments = service.assignments.filter((assignment) => assignment.position_id === position.id);
                const filledSlots = assignments.filter((assignment) => assignment.status !== 'declined').length;
                return h('td', {}, assignments.length ? assignments.map((assignment) => h('div', { class: 'item' },
                    h('div', { class: 'name', text: assignment.person }), statusBadge(assignment.status),
                    assignment.leader_conflict ? h('div', { class: 'message error', text: t('leaderPositionConflict') }) : null,
                    (service.unavailable_person_ids?.includes(assignment.person_id) || blockouts.some((block) => block.person_id === assignment.person_id && service.service_date && block.start_date <= service.service_date && block.end_date >= service.service_date))
                        ? h('div', { class: 'message error', text: t('availabilityConflict') }) : null)) : h('p', { class: 'muted', text: t('unassigned') }),
                    filledSlots < position.slots && canPlanTeam(position.team_id) ? assignmentPicker(service, position) : null);
            }))));
        const table = h('table', { class: 'planner-table', 'aria-label': t('masterPlanner') },
            h('thead', {}, h('tr', {}, h('th', { scope: 'col', text: t('positions') }), services.map((service) => h('th', { scope: 'col' },
                h('div', { class: 'name', text: service.title }), h('div', { class: 'muted', text: fmtDate(service.service_date, service.service_time) || t('undated') }))))),
            h('tbody', {}, rows));
        return h('div', { class: 'stack' }, navigation,
            h('div', { class: 'planner-scroll', tabindex: '0', role: 'region', 'aria-label': t('masterPlanner') }, table));
    }

    async function viewServices() {
        if (editId !== null) return viewServiceEdit();
        const { services } = await get('schedule', '&scope=month');
        const nodes = services.map((s) => {
            const card = h('div', { class: 'card stack service-card' }, h('div', { class: 'row between service-card-header' }, h('h2', { text: s.title }), h('span', { class: 'muted', text: fmtDate(s.service_date, s.service_time) || t('undated') })));
            const ownAssignments = s.assignments.filter((a) => data.people.some((person) => person.id === a.person_id && person.user_id === auth.user.id));
            card.append(h('div', { class: 'row' },
                ownAssignments.length ? ownAssignments.map((a) => h('span', {}, h('span', { text: `${t('yourPositions')}: ${a.position} ` }), statusBadge(a.status))) : h('span', { class: 'muted', text: t('noOwnPosition') }),
                data.can_view_songs ? h('span', { class: 'muted', text: `${s.songs.length} ${t('songCount')}` }) : null));
            const details = h('details', { class: 'section-details' }, h('summary', { text: t('serviceDetails') }));
            const expanded = h('div', { class: 'stack' });
            details.append(expanded);
            if (!s.assignments.length) expanded.append(h('p', { class: 'muted', text: t('nobodyScheduled') }));
            for (const team of data.teams) {
                const positionIds = new Set(teamPositions(team).map((position) => position.id));
                const assignments = s.assignments.filter((assignment) => positionIds.has(assignment.position_id));
                if (!assignments.length) continue;
                expanded.append(h('section', { class: 'stack service-section' }, h('h3', { text: team.name }),
                    h('ul', { class: 'service-team-list' }, assignments.map((a) => h('li', {},
                        h('span', { text: `${a.position}: ${a.person}` }), statusBadge(a.status),
                        a.decline_note ? h('div', { class: 'muted', text: a.decline_note }) : null)))));
            }
            if (data.can_view_songs) {
                expanded.append(h('section', { class: 'stack service-section' }, h('h3', { text: t('planSongs') }),
                    s.songs.length ? h('ol', { class: 'service-song-list' }, s.songs.map((song) => h('li', {},
                        h('div', { class: 'row between' },
                            h('a', { href: `song?id=${song.song_id}`, text: `#${song.display_number} ${[lang, ...WL.content].map((code) => song.titles?.[code]).find(Boolean) || song.title}` }),
                            h('span', { class: 'name', text: `${t('songKey')}: ${song.song_key || song.original_key}` })),
                        song.artist ? h('div', { class: 'muted', text: song.artist }) : null))) : h('p', { class: 'muted', text: t('noServiceSongs') })));
            }
            card.append(details, h('div', { class: 'row service-card-actions' },
                data.can_view_songs ? h('a', { class: 'button button-primary', href: `plan?org=${orgId}&id=${s.id}`, text: `♪ ${t('planSongs')}` }) : null,
                atLeast('scheduler') ? h('button', { class: 'button', type: 'button', text: t('editSchedule'), onclick: () => openEdit(s.id) }) : null));
            return card;
        });
        if (!nodes.length) nodes.push(h('p', { class: 'muted', text: t('noServices') }));
        if (atLeast('admin')) {
            nodes.unshift(h('div', {}, h('button', { class: 'button button-primary', type: 'button', text: `+ ${t('newService')}`, onclick: () => openEdit('new') })));
        }
        return h('div', {}, nodes);
    }

    function openEdit(id) { editId = id; history.pushState(null, '', `#service-${id}`); render(); }
    function closeEdit() { editId = null; history.pushState(null, '', location.pathname + location.search); render(); }
    window.addEventListener('popstate', () => { const m = location.hash.match(/^#service-(\d+|new)$/); editId = m ? (m[1] === 'new' ? 'new' : +m[1]) : null; if (auth.user) { tab = 'services'; render(); } });

    function assignmentPicker(service, position) {
        const pos = position ? null : h('select', { 'aria-label': t('positions') }, h('option', { value: '', text: t('pickPosition') }),
            data.teams.filter((team) => canPlanTeam(team.id)).map((team) => {
                const positions = teamPositions(team);
                return positions.length ? h('optgroup', { label: team.name }, positions.map((p) => h('option', { value: p.id, text: p.name }))) : null;
            }));
        const who = h('select', { 'aria-label': position ? `${service.title} – ${position.name}: ${t('people')}` : t('people') });
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        who.addEventListener('change', async () => {
            if (!who.value) return;
            const positionId = position?.id || +pos.value;
            if (!positionId) { errorBox.textContent = t('pickBoth'); who.value = ''; return; }
            errorBox.textContent = '';
            who.disabled = true;
            if (pos) pos.disabled = true;
            try {
                const body = { service_id: service.id, person_id: +who.value, position_id: positionId };
                for (;;) {
                    try { await post('assign', body); break; }
                    catch (error) {
                        if (error.code === 'blocked' && !body.force) {
                            if (!confirm(t('blocked'))) return;
                            body.force = true;
                        } else if (error.code === 'schedule_conflict' && !body.force_conflict) {
                            if (!confirm(t('scheduleConflict'))) return;
                            body.force_conflict = true;
                        } else { throw error; }
                    }
                }
                say(t('saved'), true);
                await render();
            } catch (error) { errorBox.textContent = error.message; }
            finally { who.value = ''; who.disabled = false; if (pos) pos.disabled = false; }
        });
        const fill = () => {
            const positionId = position?.id || +pos.value;
            const eligible = new Set(service.eligible_people_by_position?.[positionId] || []);
            const people = data.people.filter((p) => p.active && eligible.has(p.id) && (!positionId || p.position_ids.includes(positionId)));
            who.replaceChildren(h('option', { value: '', text: people.length ? t('pickPerson') : t('noAvailablePeople') }),
                ...people.map((p) => h('option', { value: p.id, text: data.position_skill_levels_ready
                    ? `${p.name} (${t({ 1: 'skillBeginner', 2: 'skillIntermediate', 3: 'skillAdvanced' }[p.position_levels?.[positionId] ?? 2])})` : p.name })));
            who.disabled = !people.length || !positionId;
        };
        pos?.addEventListener('change', fill); fill();
        return h('div', { class: 'stack item' }, pos, who, errorBox);
    }

    async function viewServiceEdit() {
        if (!atLeast('scheduler')) { editId = null; return viewServices(); }
        const isNew = editId === 'new';
        if (isNew && !atLeast('admin')) { editId = null; return viewServices(); }
        const { services } = await get('schedule', '&scope=month');
        const s = isNew ? { title: '', service_date: '', service_time: '', assignments: [] } : services.find((x) => x.id === editId);
        if (!s) { editId = null; return viewServices(); }
        const title = h('input', { maxlength: 200, required: true, value: s.title }), date = dateInput({ value: fmtDate(s.service_date) }), time = h('input', { type: 'time', value: String(s.service_time || '').slice(0, 5) });
        const details = h('form', { class: 'card stack', onsubmit: act(async (e) => {
            e.preventDefault();
            if (date.value.trim() && !dmyToIso(date.value)) { say('dd/mm/yyyy'); return; }
            const r = await post('service_save', { id: isNew ? undefined : s.id, title: title.value, service_date: date.value.trim() ? dmyToIso(date.value) : '', service_time: time.value });
            if (isNew) { editId = r.id; history.replaceState(null, '', `#service-${r.id}`); }
            say(t('saved'), true); render();
        }) }, h('h2', { text: t('serviceDetails') }), field(t('title'), title), h('div', { class: 'row' }, field(t('date'), date), field(t('time'), time)), h('div', { class: 'row' }, h('button', { class: 'button button-primary', text: t('save') })));
        const nodes = [h('div', {}, h('button', { class: 'button', type: 'button', text: `← ${t('backToServices')}`, onclick: closeEdit })),
            atLeast('admin') ? details : h('div', { class: 'card' }, h('h2', { text: s.title }), h('p', { class: 'muted', text: fmtDate(s.service_date, s.service_time) }))];
        if (!isNew) {
            const card = h('div', { class: 'card stack' }, h('h2', { text: t('whoServes') }));
            if (!s.assignments.length) card.append(h('p', { class: 'muted', text: t('nobodyScheduled') }));
            for (const a of s.assignments) {
                card.append(h('div', { class: 'row item' }, h('span', { class: 'grow', text: `${a.team} – ${a.position}: ${a.person}` }), statusBadge(a.status),
                    a.decline_note ? h('span', { class: 'muted', text: a.decline_note }) : null,
                    canPlanTeam(data.positions.find((position) => position.id === a.position_id)?.team_id) ? h('button', { class: 'button small', type: 'button', text: t('unassign'), onclick: act(async () => { await post('unassign', { id: a.id }); render(); }) }) : null));
            }
            card.append(h('strong', { text: t('addPerson') }), h('p', { class: 'muted', text: t('schedulingHelp') }), assignmentPicker(s));
            nodes.push(card);
            nodes.push(h('div', { class: 'row' }, data.can_view_songs ? h('a', { class: 'button', href: `plan?org=${orgId}&id=${s.id}`, text: `♪ ${t('planSongs')}` }) : null,
                atLeast('admin') ? h('button', { class: 'button button-danger', type: 'button', text: t('del'), onclick: act(async () => { if (!confirm(`${t('confirmDeleteService')}\n\n${s.title}`)) return; await post('service_delete', { id: s.id }); closeEdit(); }) }) : null));
        }
        return h('div', { class: 'stack' }, nodes);
    }

    async function viewPeople() {
        if (peopleTeam && !data.teams.some((team) => String(team.id) === peopleTeam)) peopleTeam = '';
        const { blockouts } = atLeast('admin') ? await get('availability') : { blockouts: [] };
        const limits = atLeast('admin') ? await get('serving_limits', '&all=1') : null;
        const serviceAvailability = atLeast('admin') ? await get('service_availability', '&all=1') : null;
        const sortedPositions = [...data.teams].sort((a, b) => a.name.localeCompare(b.name, lang) || a.id - b.id)
            .flatMap((team) => teamPositions(team));
        const nodes = data.people.map((p) => {
            const name = h('input', { value: p.name, maxlength: 120 }), phone = h('input', { value: p.phone, maxlength: 40, inputmode: 'tel' }), email = h('input', { value: p.email, maxlength: 190, type: 'email' });
            const checks = sortedPositions.map((pos) => {
                const label = `${data.teams.find((x) => x.id === pos.team_id)?.name || ''} – ${pos.name}`;
                const selected = p.position_ids.includes(pos.id);
                const level = h('select', { 'aria-label': `${label}: ${t('skillLevel')}`, disabled: !selected },
                    [[1, 'skillBeginner'], [2, 'skillIntermediate'], [3, 'skillAdvanced']].map(([value, key]) => h('option', { value, text: t(key), selected: value === (p.position_levels?.[pos.id] ?? 2) })));
                const levelField = field(t('skillLevel'), level);
                levelField.hidden = !selected;
                const checkbox = h('input', { type: 'checkbox', value: pos.id, checked: selected, onchange: () => { level.disabled = !checkbox.checked; levelField.hidden = !checkbox.checked; } });
                return { id: pos.id, checkbox, level, node: h('div', { class: 'stack' }, h('label', { class: 'check' }, checkbox, label), data.position_skill_levels_ready ? levelField : null) };
            });
            const teams = data.teams.filter((team) => data.positions.some((pos) => pos.team_id === team.id && p.position_ids.includes(pos.id))).map((team) => team.name);
            return h('details', { class: 'card', 'data-person-id': p.id }, h('summary', { class: 'compact-summary' }, h('span', { class: 'name', text: p.name }),
                h('span', { class: 'muted', text: [...teams, p.user_id ? t('accountLinked') : t('invite')].join(' · ') })),
                h('form', { class: 'stack', style: 'margin-top:10px', onsubmit: act(async (e) => {
                    e.preventDefault();
                    const selected = checks.filter((control) => control.checkbox.checked);
                    await post('person_save', { id: p.id, name: name.value, phone: phone.value, email: email.value, position_ids: selected.map((control) => control.id),
                        ...(data.position_skill_levels_ready ? { position_levels: Object.fromEntries(selected.map((control) => [control.id, +control.level.value])) } : {}) });
                    render();
                }) }, h('details', { class: 'section-details', open: true }, h('summary', { text: t('details') }), h('div', { class: 'stack' }, field(t('name'), name), field(t('phone'), phone), field(t('email'), email))),
                    h('details', { class: 'section-details' }, h('summary', { text: t('positionsSkills') }),
                        h('p', { class: 'muted', text: t(data.position_skill_levels_ready ? 'skillHelp' : 'skillMigration') }),
                        h('div', { class: 'stack' }, checks.map((control) => control.node))),
                    h('div', { class: 'row' }, h('button', { class: 'button button-primary', text: t('save') }),
                        atLeast('admin') ? p.user_id ? h('span', { class: 'muted', text: t('accountLinked') }) : h('button', { type: 'button', class: 'button', text: t('invite'), onclick: act(async () => { const r = await post('invite_create', { level: 'member', person_id: p.id }); prompt(t('copy'), r.url); }) }) : null,
                        h('details', { class: 'section-details' }, h('summary', { text: t('moreActions') }),
                            h('button', { type: 'button', class: 'button button-danger', text: t('del'), onclick: act(async () => { if (confirm(t('confirm'))) { await post('person_delete', { id: p.id }); render(); } }) })))),
                atLeast('admin') ? schedulingSettings('servingLimits', servingLimitsEditor({ ready: limits.ready, total: limits.total?.[p.id], teams: limits.teams?.[p.id] || {} }, p.id), p.id) : null,
                atLeast('admin') ? schedulingSettings('availability', availabilityEditor(blockouts.filter((block) => block.person_id === p.id), p.id, { ...serviceAvailability, unavailable: serviceAvailability.unavailable?.[p.id] || [] }), p.id) : null);
        });
        const search = h('input', { type: 'search', value: peopleQuery, 'aria-label': t('searchPeople'), oninput: () => { peopleQuery = search.value; filter(); } });
        const teamFilter = h('select', { 'aria-label': t('teams'), onchange: () => { peopleTeam = teamFilter.value; filter(); } },
            h('option', { value: '', text: t('allTeams') }),
            data.teams.map((team) => h('option', { value: team.id, text: team.name, selected: String(team.id) === peopleTeam })));
        const empty = h('p', { class: 'muted empty-results', text: t('noPeopleMatch'), role: 'status' });
        function filter() {
            let visible = 0;
            nodes.forEach((node, index) => {
                const person = data.people[index];
                const matchesTeam = !peopleTeam || data.positions.some((pos) => pos.team_id === +peopleTeam && person.position_ids.includes(pos.id));
                node.hidden = !person.name.toLocaleLowerCase(lang).includes(peopleQuery.trim().toLocaleLowerCase(lang)) || !matchesTeam;
                if (!node.hidden) visible++;
            });
            empty.hidden = visible > 0;
        }
        filter();
        const name = h('input', { maxlength: 120, required: true });
        const add = h('details', { class: 'card section-details' }, h('summary', { text: t('addPerson') }),
            h('form', { class: 'stack', onsubmit: act(async (e) => { e.preventDefault(); await post('person_save', { name: name.value }); render(); }) }, field(t('name'), name), h('button', { class: 'button button-primary', text: t('add') })));
        return h('div', {}, h('div', { class: 'row filterbar' }, field(t('searchPeople'), search), field(t('teams'), teamFilter)), nodes, empty, add);
    }

    async function viewTeams() {
        const priorities = data.five_level_priority_ready
            ? [[4, 'priorityHighest'], [3, 'priorityHigh'], [2, 'priorityNormal'], [1, 'priorityLow'], [0, 'priorityLowest']]
            : [[2, 'priorityHigh'], [1, 'priorityNormal'], [0, 'priorityLow']];
        const nodes = data.teams.map((team) => {
            const pos = h('input', { id: `new-position-${team.id}`, maxlength: 100, placeholder: t('position1'), required: true });
            const addPosition = h('button', { class: 'button small button-primary', text: t('add') });
            return h('details', { class: 'card section-details', 'data-team-id': team.id },
                h('summary', { class: 'compact-summary' }, h('span', { class: 'name', text: team.name }),
                    h('span', { class: 'muted', text: `${teamPositions(team).length} ${t('positionsCount')}` })),
                data.team_song_access_ready ? h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!team.song_access, onchange: act(async (event) => {
                    const toggle = event.currentTarget; toggle.disabled = true;
                    try { await post('team_song_access', { id: team.id, enabled: toggle.checked }); team.song_access = toggle.checked ? 1 : 0; }
                    catch (error) { toggle.checked = !!team.song_access; throw error; }
                    finally { toggle.disabled = false; }
                }) }), t('songAccess')) : null,
                !data.position_leader_booking_ready && data.team_leaders_ready && team.leader_position_id ? h('div', { class: 'stack' },
                    h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!team.allow_leader_double_booking, onchange: act(async (event) => {
                        const toggle = event.currentTarget;
                        toggle.disabled = true;
                        try { await post('team_leader_double_booking', { id: team.id, enabled: toggle.checked }); team.allow_leader_double_booking = toggle.checked ? 1 : 0; }
                        catch (error) { toggle.checked = !!team.allow_leader_double_booking; throw error; }
                        finally { toggle.disabled = false; }
                    }) }), t('leaderDoubleBooking')), h('p', { class: 'muted', text: t('leaderHelp') })) : null,
                h('details', { class: 'section-details' }, h('summary', { text: t('help') }),
                    h('p', { class: 'muted', text: t('priorityHelp') }),
                    data.position_leader_restrictions_ready && team.leader_position_id ? h('p', { class: 'muted', text: t(data.position_leader_booking_ready ? 'allowTeamLeadHelp' : 'noTeamLeadHelp') }) : null),
                h('div', { class: 'team-positions-scroll', tabindex: '0', role: 'region', 'aria-label': `${team.name}: ${t('positions')}` },
                    h('table', { class: 'team-positions' },
                        h('colgroup', {}, h('col'), h('col'), h('col')),
                        h('thead', {}, h('tr', {}, ['positionHeader', 'peopleNeeded', 'settings'].map((key) => h('th', { scope: 'col', text: t(key) })))),
                        h('tbody', {}, teamPositions(team).map((p) => h('tr', {}, h('th', { scope: 'row' },
                    h('div', { text: p.id === team.leader_position_id ? t('teamLeader') : p.name })),
                    h('td', {}, h('input', { type: 'number', min: 0, max: 20, value: p.slots, 'aria-label': `${p.name}: ${t('slots')}`, title: t('slots'), style: 'width:80px', onchange: act(async (e) => {
                        const input = e.target; input.disabled = true;
                        try { await post('position_slots', { id: p.id, slots: +input.value }); p.slots = +input.value; }
                        catch (error) { input.value = p.slots; throw error; }
                        finally { input.disabled = false; }
                    }) })),
                    h('td', {}, h('details', { class: 'section-details' }, h('summary', { text: t('positionOptions'), 'aria-label': `${p.name}: ${t('positionOptions')}` }),
                    h('div', { class: 'stack' },
                    data.position_leader_restrictions_ready && team.leader_position_id && p.id !== team.leader_position_id
                        ? h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!(data.position_leader_booking_ready ? p.allow_team_lead : p.disallow_team_lead), 'aria-label': `${p.name}: ${t(data.position_leader_booking_ready ? 'allowTeamLead' : 'noTeamLead')}`, onchange: act(async (event) => {
                            const toggle = event.currentTarget; toggle.disabled = true;
                            const key = data.position_leader_booking_ready ? 'allow_team_lead' : 'disallow_team_lead';
                            try { await post(data.position_leader_booking_ready ? 'position_leader_booking' : 'position_leader_restriction', { id: p.id, enabled: toggle.checked }); p[key] = toggle.checked ? 1 : 0; }
                            catch (error) { toggle.checked = !!p[key]; throw error; }
                            finally { toggle.disabled = false; }
                        }) }), t(data.position_leader_booking_ready ? 'allowTeamLead' : 'noTeamLead')) : null,
                    field(t('priority'), h('select', { 'aria-label': `${p.name}: ${t('priority')}`, onchange: act(async (e) => {
                        const select = e.target;
                        select.disabled = true;
                        try { await post('position_priority', { id: p.id, priority: +select.value }); p.priority = +select.value; }
                        catch (error) { select.value = String(p.priority); throw error; }
                        finally { select.disabled = false; }
                    }) }, priorities.map(([value, label]) => h('option', { value, text: t(label), selected: +p.priority === value })))),
                    h('button', { class: 'button small button-danger', text: t('remove'), 'aria-label': `${t('remove')}: ${p.name}`, onclick: act(async () => {
                        if (!confirm(t('confirm'))) return;
                        await post('position_delete', { id: p.id }); render();
                    }) }))))))))),
                h('form', { class: 'row', style: 'margin-top:10px', onsubmit: act(async (e) => {
                    e.preventDefault();
                    if (addPosition.disabled) return;
                    const savedOrg = orgId;
                    addPosition.disabled = true; pos.disabled = true;
                    try {
                        await post('position_save', { team_id: team.id, name: pos.value });
                        await render();
                        if (orgId === savedOrg && tab === 'teams') {
                            const card = root.querySelector(`details[data-team-id="${team.id}"]`);
                            if (card) card.open = true;
                            root.querySelector(`#new-position-${team.id}`)?.focus();
                        }
                    } finally { addPosition.disabled = false; pos.disabled = false; }
                }) }, h('div', { class: 'grow' }, pos), addPosition),
                h('details', { class: 'section-details' }, h('summary', { text: t('moreActions') }),
                    h('button', { class: 'button small button-danger', text: t('del'), onclick: act(async () => { if (confirm(t('confirm'))) { await post('team_delete', { id: team.id }); render(); } }) })));
        });
        const name = h('input', { maxlength: 100, required: true });
        nodes.push(h('details', { class: 'card section-details' }, h('summary', { text: t('addTeam') }), h('form', { class: 'stack', onsubmit: act(async (e) => { e.preventDefault(); await post('team_save', { name: name.value }); render(); }) },
            !data.team_leaders_ready ? h('p', { class: 'message error', text: t('leaderMigration') }) : null,
            field(t('team1'), name), h('button', { class: 'button button-primary', text: t('addTeam'), disabled: !data.team_leaders_ready }))));
        return h('div', {}, !data.five_level_priority_ready ? h('p', { class: 'message error', text: t('priorityMigration') }) : null,
            !data.position_leader_booking_ready ? h('p', { class: 'message error', text: t('leaderBookingMigration') }) : null,
            !data.position_leader_restrictions_ready ? h('p', { class: 'message error', text: t('leaderRestrictionMigration') }) : null,
            !data.team_song_access_ready ? h('p', { class: 'message error', text: t('songAccessMigration') }) : null, nodes);
    }

    async function viewMembers() {
        const levels = [...(data.viewers_ready ? ['viewer'] : []), 'member', ...(data.song_planners_ready ? ['song_plan'] : []), 'scheduler', 'admin', 'owner'];
        const nodes = data.members.map((m) => {
            const editable = m.level !== 'owner' || data.level === 'owner';
            const checks = data.teams.map((team) => h('label', {}, h('input', { type: 'checkbox', value: team.id, checked: m.team_ids.includes(team.id), disabled: !data.planner_teams_ready }), team.name));
            const scope = h('fieldset', { hidden: m.level !== 'scheduler' }, h('legend', { text: t('plannerTeams') }), h('div', { class: 'chips' }, checks));
            const role = h('select', { 'aria-label': `${m.display_name || m.username}: ${t('level')}`, disabled: !editable, onchange: () => { scope.hidden = role.value !== 'scheduler'; } },
                levels.filter((l) => l !== 'owner' || data.level === 'owner' || m.level === 'owner').map((l) => h('option', { value: l, text: t(l), selected: l === m.level })),
                h('option', { value: 'remove', text: t('remove') }));
            const errorBox = h('p', { class: 'message error', role: 'alert' });
            const save = h('button', { class: 'button button-primary', text: t('save'), disabled: !editable });
            let dialog;
            const form = h('form', { class: 'stack', onsubmit: async (event) => {
                event.preventDefault(); save.disabled = true; errorBox.textContent = '';
                try {
                    if (role.value === 'remove' && !confirm(t('confirm'))) return;
                    await post('member_set', { user_id: m.id, level: role.value, team_ids: checks.filter((check) => check.firstChild.checked).map((check) => +check.firstChild.value) });
                    dialog.close();
                    await render(); say(t('saved'), true);
                    root.querySelector(`button[data-member-id="${m.id}"]`)?.focus();
                } catch (error) { errorBox.textContent = error.message; }
                finally { save.disabled = !editable; }
            } }, field(t('level'), role), scope, save, errorBox);
            return h('div', { class: 'row between item' }, h('div', { class: 'grow' },
                h('span', { class: 'name', text: m.display_name || m.username }), h('div', { class: 'muted', text: m.username })),
                h('span', { class: 'badge', text: t(m.level) }),
                h('button', { class: 'button small', text: t('editAccess'), disabled: !editable, 'data-member-id': m.id, 'aria-label': `${m.display_name || m.username}: ${t('editAccess')}`, onclick: () => {
                    role.value = m.level; scope.hidden = m.level !== 'scheduler'; errorBox.textContent = '';
                    checks.forEach((check) => { check.firstChild.checked = m.team_ids.includes(+check.firstChild.value); });
                    dialog = showDialog(`${t('editAccess')}: ${m.display_name || m.username}`, form);
                } }));
        });
        const level = h('select', {}, levels.filter((l) => l !== 'scheduler' && (l !== 'owner' || data.level === 'owner')).map((l) => h('option', { value: l, text: t(l), selected: l === 'member' })));
        const inviteError = h('p', { class: 'message error', role: 'alert' });
        const link = h('input', { readonly: true, 'aria-label': t('copy'), onclick: (event) => event.target.select() });
        const result = h('div', { class: 'stack', hidden: true }, h('p', { text: t('invitationReady') }), field(t('copy'), link));
        const inviteForm = h('form', { class: 'stack', onsubmit: async (event) => {
            event.preventDefault();
            const button = event.submitter;
            button.disabled = true; inviteError.textContent = ''; result.hidden = true;
            try {
                const r = await post('invite_create', { level: level.value });
                link.value = r.url; result.hidden = false; link.focus(); link.select();
            } catch (error) { inviteError.textContent = error.message; }
            finally { button.disabled = false; }
        } }, field(t('level'), level), h('p', { class: 'muted', text: t('plannerInviteHelp') }),
            h('button', { class: 'button button-primary', text: t('invite') }), inviteError, result);
        return h('div', {},
            h('div', { class: 'row', style: 'margin-bottom:14px' }, h('button', { class: 'button button-primary', text: t('invite'), onclick: () => {
                inviteError.textContent = ''; result.hidden = true; level.value = 'member'; showDialog(t('invite'), inviteForm);
            } })),
            h('div', { class: 'card' }, nodes),
            h('details', { class: 'section-details' }, h('summary', { text: t('aboutAccess') }),
            h('p', { class: 'muted', text: t('accessHelp') }),
            h('p', { class: 'muted', text: t(data.viewers_ready ? 'viewerHelp' : 'viewerMigration') }),
            h('p', { class: 'muted', text: t(data.song_planners_ready ? 'songPlannerHelp' : 'songPlannerMigration') }),
            h('p', { class: 'muted', text: t('plannerTeamsHelp') }),
            !data.planner_teams_ready ? h('p', { class: 'message error', text: t('plannerTeamsMigration') }) : null,
            h('p', { class: 'muted', text: t('plannerInviteHelp') })));
    }

    async function loadOrgs(select) {
        orgs = (await call('org.php?action=orgs')).orgs.map((o) => ({ ...o, id: +o.id }));
        let stored = 0;
        try { stored = +(localStorage.getItem('wl_org') || 0); }
        catch (error) { console.warn('Organization selection cannot be read.', error); }
        const saved = +(select || stored);
        orgId = orgs.some((o) => o.id === saved) ? saved : (orgs[0]?.id || 0);
        if (orgId) rememberOrg();
        await render();
    }

    function renderLanding() {
        const invite = new URLSearchParams(location.search).get('invite');
        document.title = ` – OpenPlanner`;
        const signup = invite ? `signup?invite=${encodeURIComponent(invite)}` : 'signup';
        root.replaceChildren(...[h('h1', { text: t('landTitle') }), h('p', { class: 'muted', text: t('landIntro') }),
            invite ? h('p', { class: 'message ok', text: t('landInvite') }) : null,
            h('ul', { class: 'card stack', style: 'padding-left:38px' }, ['landF1', 'landF2', 'landF3', 'landF4', 'landF5'].map((k) => h('li', { text: t(k) }))),
            h('div', { class: 'row' }, h('a', { class: 'button button-primary', href: signup, text: t(invite ? 'landCtaInvite' : 'landCta') })),
            h('p', { class: 'muted' }, t('landHave') + ' ', h('a', { href: invite ? `login?return_to=${encodeURIComponent('/team?invite=' + encodeURIComponent(invite))}` : 'login', text: t('landSignIn') }))].filter(Boolean));
    }

    async function boot() {
        const invite = new URLSearchParams(location.search).get('invite');
        if (invite) {
            try { const r = await call('org.php?action=invite_accept', { method: 'POST', body: JSON.stringify({ token: invite }) }); history.replaceState(null, '', 'team'); await loadOrgs(r.org_id); say(t('joined'), true); return; }
            catch (error) { await loadOrgs(); say(error.message); return; }
        }
        const org = +(new URLSearchParams(location.search).get('org') || 0);
        await loadOrgs(org);
    }

    WL.mountUiPicker(document.getElementById('uiLangPicker'));
    WL.mountContentPicker(document.getElementById('contentLangPicker'));
    WL.onChange(() => { lang = WL.ui; render().catch(() => {}); });
    document.addEventListener('wl-pwa', () => { if (auth.user && tab === 'my') render().catch(() => {}); });
    WL.sessionInfo().then((me) => {
        if (!me.user) { WL.init(me); lang = WL.ui; renderLanding(); return; }
        auth.user = me.user; auth.csrf = me.csrf || '';
        WL.init(me); lang = WL.ui;
        return boot();
    }).catch((error) => { root.textContent = error.message || t('networkError'); });
})();
</script>
<script src="assets/pwa.js" defer></script>
</body>
</html>
