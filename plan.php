<?php require_once __DIR__ . '/lib/bootstrap.php'; $planUser = requirePageUser(); if (!canAccessPlans(db(), $planUser)) { header('Location: team', true, 302); exit; } require_once __DIR__ . '/lib/header.php'; ?>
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
    <link rel="stylesheet" href="assets/header.css?v=<?= applicationVersion() ?>">
    <style>
        :root { color-scheme: light; --white: #fff; --ink: #000; --text: #626262; --muted: #7a7a7a; --line: #d5d8dc; --navy: #252B49; --crimson: #A91B30; --link: #3D4459; --soft: #f4f4f6; --brand-gradient: linear-gradient(130deg, #252B49 0%, #A91B30 100%); --heading-font: "Roboto", "Noto Sans Thai", sans-serif; }
        * { box-sizing: border-box; }
        body { display: flex; min-width: 0; min-height: 100vh; flex-direction: column; margin: 0; color: var(--text); background: var(--white); font: 15px "Open Sans", "Noto Sans Thai", sans-serif; }
        button, input, select, textarea { font: inherit; }
        button { cursor: pointer; }
        a { color: var(--link); }
        .lang-switch { display: inline-flex; overflow: hidden; border: 1px solid rgb(255 255 255 / 55%); border-radius: 5px; }
        .lang-switch button { min-width: 40px; height: 36px; padding: 0 10px; border: 0; color: white; background: transparent; font-family: "Varela Round", "Noto Sans Thai", sans-serif; }
        .lang-switch button[aria-pressed="true"] { color: var(--navy); background: white; }
        main { width: 100%; max-width: 860px; flex: 1; margin: 0 auto; padding: 40px 20px 56px; }
        h1, h2, h3 { color: var(--ink); font-family: var(--heading-font); font-weight: 600; }
        h1 { margin: 0 0 22px; font-size: 30px; }
        h2 { margin: 0 0 14px; font-size: 20px; }
        .card { margin-bottom: 22px; padding: 22px; border: 1px solid var(--line); border-radius: 5px; }
        .stack { display: grid; gap: 14px; }
        .field { display: grid; gap: 6px; }
        .field label { color: var(--link); font-size: 13px; font-weight: 600; }
        .field input, .field select, .field textarea { width: 100%; padding: 0 10px; border: 1px solid var(--line); border-radius: 5px; background: white; }
        .field input, .field select { height: 40px; }
        .field textarea { min-height: 70px; padding: 8px 10px; resize: vertical; }
        input:focus, select:focus, textarea:focus { border-color: var(--navy); box-shadow: 0 0 0 3px rgb(37 43 73 / 14%); outline: 0; }
        .button { display: inline-flex; min-height: 40px; align-items: center; justify-content: center; gap: 8px; padding: 0 16px; border: 1px solid var(--line); border-radius: 5px; color: var(--link); background: white; font-family: var(--heading-font); font-weight: 500; text-decoration: none; }
        .button:hover { border-color: var(--navy); color: var(--navy); }
        .button.small { min-height: 32px; padding: 0 10px; font-size: 13px; }
        .button-primary { border-color: var(--navy); color: white; background: var(--navy); }
        .button-primary:hover { border-color: var(--crimson); color: white; background: var(--crimson); }
        .button-danger { color: var(--crimson); }
        .row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
        .row.between { justify-content: space-between; }
        .muted { color: var(--muted); font-size: 13px; }
        .message { min-height: 22px; margin: 0; font-size: 14px; }
        .message.error { color: var(--crimson); }
        .message.ok { color: #1f7a3d; }
        .form-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 12px; }
        .plan-row { display: flex; align-items: center; gap: 10px; padding: 12px 0; border-bottom: 1px solid var(--line); }
        .plan-row .grow { flex: 1; min-width: 0; }
        .plan-row .name { display: block; color: var(--ink); font-family: var(--heading-font); font-weight: 600; text-decoration: none; }
        button.name { width: 100%; padding: 4px 0; border: 0; background: transparent; text-align: left; }
        button:focus-visible, a:focus-visible { outline: 3px solid var(--crimson); outline-offset: 2px; }
        button:disabled { cursor: default; opacity: .6; }
        .save-status { font-size: 13px; }
        .plan-actions .message { width: 100%; min-height: 0; }
        .playlist .dp-open { min-width: 44px; min-height: 44px; }
        .plan-row .num { width: 26px; color: var(--muted); font-family: var(--heading-font); font-weight: 600; text-align: right; }
        .plan-row select { height: 34px; border: 1px solid var(--line); border-radius: 5px; background: white; }
        .results { margin-top: 8px; border: 1px solid var(--line); border-radius: 5px; }
        .results .plan-row { padding: 8px 12px; }
        .results .plan-row:last-child { border-bottom: 0; }
        .setlist-toolbar { margin: 14px 0 4px; }
        .setlist-toolbar h2 { margin: 0; }
        .setlist-actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .plan-actions { margin: 12px 0 18px; }
        .plan-actions:not(:has(.save-status:not(:empty), button:not(.hidden), .message:not(:empty))) { display: none; }
        .plan-actions .button { min-height: 44px; }
        .add-songs-dialog { width: min(680px, calc(100% - 26px)); max-height: 90vh; overflow: visible; padding: 0; border: 1px solid var(--line); border-radius: 5px; box-shadow: 0 24px 80px rgb(37 43 73 / 28%); }
        .add-songs-dialog::backdrop { background: rgb(37 43 73 / 50%); }
        .dialog-head { display: flex; align-items: center; justify-content: space-between; padding: 16px 18px; color: white; background: var(--brand-gradient); }
        .dialog-head h2 { margin: 0; color: white; font-size: 18px; }
        .dialog-body { display: grid; max-height: calc(90vh - 76px); overflow-y: auto; gap: 10px; padding: 18px; }
        .dialog-body input { width: 100%; height: 44px; padding: 0 10px; border: 1px solid var(--line); border-radius: 5px; }
        .dialog-results { max-height: min(55vh, 500px); overflow-y: auto; }
        .dialog-results .plan-row { flex-wrap: wrap; }
        .dialog-results .plan-row .grow { min-width: 180px; }
        .dialog-message { margin: 0; }
        .hidden { display: none !important; }
        main.wide { max-width: 1380px; padding-top: 24px; }
        .playlist { margin: 0; padding: 16px; }
        .playlist h1 { margin: 0 48px 4px 0; font-size: 22px; overflow-wrap: anywhere; }
        .playlist h2 { margin: 6px 0 0; font-size: 16px; }
        .playlist .plan-row { flex-wrap: wrap; }
        .playlist .plan-row .grow { min-width: 120px; }
        .plan-settings { padding: 8px 0; }
        .service-details { position: relative; }
        .service-details .service-organization { margin: 0 48px 0 0; font-weight: 600; overflow-wrap: anywhere; }
        .service-details #planOrganizationPicker { max-width: calc(100% - 48px); }
        .service-date { margin: 0 0 12px; }
        .service-edit { position: absolute; top: 0; right: 0; width: 40px; padding: 0; }
        .service-information { margin: 0; display: grid; gap: 6px; }
        .service-information dt { color: var(--muted); font-size: 13px; font-weight: 600; }
        .service-information dd { margin: 0 0 8px; white-space: pre-wrap; overflow-wrap: anywhere; }
        .planned-key { flex: none; font-weight: 600; color: var(--ink); }
        .listen { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
        .listen .button { min-height: 32px; padding: 0 10px; font-size: 13px; }
        .provider-icon, .play-mode-icon { flex: none; width: 22px; height: 22px; display: block; }
        .media-dialog { width: min(680px, calc(100% - 26px)); max-height: 90dvh; padding: 18px; border: 1px solid var(--line); border-radius: 6px; background: var(--white); color: var(--ink); }
        .media-dialog::backdrop { background: rgb(0 0 0 / 55%); }
        .media-dialog h2 { margin: 0; font-size: 18px; overflow-wrap: anywhere; }
        .media-dialog .media-frame { display: block; width: 100%; border: 0; border-radius: 6px; margin: 14px 0; }
        .media-frame.youtube { aspect-ratio: 16 / 9; min-height: 200px; }
        .media-frame.spotify { height: 352px; }
        .media-dialog .muted { font-size: 13px; }
        .plan-settings summary { margin-bottom: 10px; color: var(--link); font-weight: 600; cursor: pointer; }
        .order-heading { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; }
        .order-total, .duration-pill { padding: 3px 8px; border-radius: 999px; background: var(--soft); color: var(--text); font-size: 12px; white-space: nowrap; }
        .order-list { display: grid; gap: 8px; margin: 12px 0 20px; }
        .order-slot { position: relative; overflow: hidden; border-radius: 7px; }
        .order-delete-swipe { position: absolute; inset: 0 0 0 auto; visibility: hidden; width: 88px; border: 0; border-radius: 7px; color: #fff; background: #b91c1c; font-weight: 600; }
        .order-slot:has(.swiped) .order-delete-swipe { visibility: visible; }
        .pl-item { position: relative; display: grid; grid-template-columns: auto auto minmax(0, 1fr) auto; align-items: start; gap: 8px; padding: 10px; border: 1px solid var(--line); border-radius: 7px; background: var(--white); transition: transform .18s ease; }
        .pl-item.swiped { transform: translateX(-88px); }
        .pl-item.dragging { opacity: .55; }
        .order-slot.drop-before::before, .order-slot.drop-after::after { position: absolute; z-index: 3; right: 0; left: 0; height: 4px; background: var(--navy); content: ''; }
        .order-slot.drop-before::before { top: 0; }
        .order-slot.drop-after::after { bottom: 0; }
        .pl-item .num { width: auto; padding-top: 8px; }
        .pl-item .grow { min-width: 0; }
        .pl-item .name { display: block; padding: 4px 0; color: var(--ink); font-family: var(--heading-font); font-weight: 600; overflow-wrap: anywhere; }
        .pl-item .grow > .muted { display: block; }
        .pl-item select { max-width: 130px; }
        .order-handle, .order-remove { min-width: 32px; min-height: 32px; padding: 0; border: 0; border-radius: 5px; color: var(--muted); background: transparent; }
        .order-handle { cursor: grab; touch-action: none; font-size: 20px; line-height: 1; }
        .order-handle:active { cursor: grabbing; }
        .order-remove:hover { color: #dc2626; background: #fef2f2; }
        .order-controls { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
        .order-panel { grid-column: 1 / -1; display: grid; gap: 12px; padding: 8px 0 2px; }
        .order-panel .field label { display: grid; gap: 6px; color: #374151; font-size: 12px; font-weight: 500; }
        html[data-theme="dark"] .order-panel .field label { color: var(--text); }
        .order-footer { justify-content: space-between; }
        .order-footer .button-danger { border-color: transparent; background: transparent; }
        .order-footer .button-danger:hover { border-color: #fecaca; background: #fef2f2; }
        @media (max-width: 767px) {
            .order-slot { touch-action: pan-y; }
            .order-remove { position: absolute; width: 1px; height: 1px; min-width: 0; min-height: 0; overflow: hidden; clip-path: inset(50%); }
            .order-remove:focus-visible { top: 4px; right: 4px; z-index: 2; width: 44px; height: 44px; clip-path: none; background: var(--white); }
            .pl-item { grid-template-columns: auto auto minmax(0, 1fr); }
            .order-controls { grid-column: 3; }
            .order-footer { flex-wrap: nowrap; gap: 6px; }
            .order-footer .button { min-width: 0; padding: 0 6px; font-size: 12px; }
        }
        .song-dialog { width: min(1200px, calc(100% - 24px)); height: calc(100dvh - 24px); max-width: none; max-height: none; padding: 12px; border: 1px solid var(--line); border-radius: 5px; background: var(--white); color: var(--ink); }
        .song-dialog[open] { display: flex; flex-direction: column; }
        .song-dialog::backdrop { background: rgb(0 0 0 / 55%); }
        .song-frame { display: block; flex: 1; width: 100%; min-height: 0; border: 1px solid var(--line); border-radius: 5px; background: white; }
        .workspace-empty { padding: 60px 20px; text-align: center; }
        .song-nav { margin-bottom: 8px; gap: 10px; }
        .nav-title { min-width: 0; overflow: hidden; color: var(--ink); font-family: var(--heading-font); text-align: center; text-overflow: ellipsis; white-space: nowrap; }
        body.playing > header, body.playing .site-header { display: none !important; }
        body.playing { height: 100dvh; overflow: hidden; }
        .play { position: fixed; inset: 0; z-index: 50; display: flex; flex-direction: column; background: #fff; padding-top: env(safe-area-inset-top); padding-bottom: env(safe-area-inset-bottom); }
        .play-bar { display: flex; align-items: center; gap: 10px; padding: 8px 12px; color: #fff; background: var(--navy); }
        .play-bar .play-title { flex: 1; min-width: 0; overflow: hidden; text-align: center; text-overflow: ellipsis; white-space: nowrap; font-family: var(--heading-font); font-weight: 600; }
        .play-bar .play-title small { display: block; font-weight: 400; opacity: .75; }
        @media (max-width: 760px) {
            .listen .listen-youtube { width: 44px; min-width: 44px; min-height: 44px; padding: 0; }
            .listen-youtube .provider-label { display: none; }
            .play-bar .play-action-label { display: none; }
            .play-bar .button { min-width: 44px; padding: 0 10px; }
            .play-bar { gap: 6px; }
        }
        .play-bar .button { min-height: 44px; border-color: rgb(255 255 255 / 50%); color: #fff; background: transparent; }
        .pedal-mode { min-height: 44px; max-width: 110px; border: 1px solid rgb(255 255 255 / 50%); border-radius: 5px; color: #fff; background: var(--navy); }
        .play-frame { flex: 1; width: 100%; min-height: 0; border: 0; }
        .play-nav { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; padding: 10px 12px; border-top: 1px solid var(--line); background: var(--soft); }
        .play-nav .button { min-height: 56px; font-size: 18px; }
        .play-list { position: absolute; top: var(--play-list-top, 76px); right: 12px; width: min(400px, calc(100% - 24px)); max-height: min(60dvh, 480px); z-index: 2; overflow-y: auto; padding: 10px; border: 1px solid var(--line); border-radius: 8px; background: var(--white); box-shadow: 0 8px 28px rgb(0 0 0 / 24%); }
        .play-list .item { display: flex; width: 100%; align-items: center; gap: 12px; min-height: 60px; padding: 10px 14px; margin-bottom: 8px; border: 1px solid var(--line); border-radius: 8px; background: #fff; font-size: 17px; text-align: left; }
        .play-list .item.active { border-color: var(--crimson); box-shadow: inset 4px 0 0 var(--crimson); }
        .play-list .item .num { width: 28px; color: var(--muted); font-weight: 600; }
        .play-list .item .grow { flex: 1; }
        .play-list .item .key { color: var(--muted); font-size: 14px; }
        @media (max-width: 560px) {
            .form-grid { grid-template-columns: 1fr; }
            .song-nav .nav-title { order: -1; flex: 1 0 100%; }
            .song-nav .button { flex: 1; justify-content: center; padding-inline: 6px; }
        }
        @media (max-width: 900px) {
            main.wide { padding-bottom: calc(110px + env(safe-area-inset-bottom)); }
            .plan-actions { position: fixed; inset: auto 0 0; z-index: 20; margin: 0; padding: 10px 16px calc(10px + env(safe-area-inset-bottom)); border-top: 1px solid var(--line); background: var(--white); box-shadow: 0 -3px 12px rgb(0 0 0 / 8%); }
            .plan-actions .save-status { flex: 1; }
        }
        @media (pointer: coarse) {
            .button.small, .listen .button, .plan-row select, button.name, #planOrganizationPicker { min-height: 44px; }
            .button.small, .plan-row select { min-width: 44px; }
            .pl-item { gap: 8px; }
        }
    </style>
</head>
<body>
    <?php renderHeader('services', ['content' => true]); ?>
    <main id="root"></main>
    <?php renderSharedScripts(); ?>
<script src="assets/langs.js"></script>
<script src="assets/datepick.js"></script>
<script src="assets/media-player.js"></script>
<script src="assets/service-offline.js?v=<?= applicationVersion() ?>"></script>
<script>
(() => {
    const messages = {
        en: {
            brand: 'OpenPlanner', songs: 'Songs', plans: 'Service plans', newPlan: 'New service plan', empty: 'No service plans yet.', songCount: (n) => `${n} song${n === 1 ? '' : 's'}`,
            name: 'Service name', date: 'Service date', notes: 'Notes', addSongs: 'Add songs', searchSongs: 'Search songs by title or artist…', add: 'Add', save: 'Save', delete: 'Delete', cancel: 'Back to services',
            setlist: 'Service order', noSongs: 'No items in this service yet.', up: 'Move up', down: 'Move down', remove: 'Remove', key: 'Key', original: 'Original', saved: 'Saved.',
            editSetlist: 'Edit service order', doneEditing: 'Done editing', close: 'Close', added: 'Added to service order.',
            confirmDelete: 'Delete this service plan? Its set list and team assignments will be removed too.', readOnly: 'Only song planners and organization admins/owners can change song plans.', team: 'Team', noTeam: 'Service plans belong to a team. Join or create a team first.', openTeam: 'Open Team', by: 'by', open: 'Open', noResults: 'No songs found.', fromOsd: 'More from opensongdatabase', importAdd: 'Import and add', osdUnavailable: 'opensongdatabase is not available right now.',
            requestFailed: 'Request failed.', networkError: 'Could not reach the server.', unnamed: 'Untitled service', workspace: 'Song', prev: 'Previous', next: 'Next', pickSong: 'Select a song from the service order, or add songs to start.', planDetails: 'Service details', play: 'Stage Mode', exitPlay: 'Exit', songList: 'Songs', ofN: (i, n) => `Song ${i} of ${n}`, playHelp: 'Use the Previous and Next buttons or the arrow keys.', playEmpty: 'This plan has no songs yet.',
        },
        th: {
            brand: 'OpenPlanner', songs: 'เพลง', plans: 'แผนนมัสการ', newPlan: 'สร้างแผนนมัสการใหม่', empty: 'ยังไม่มีแผนนมัสการ', songCount: (n) => `${n} เพลง`,
            name: 'ชื่อการนมัสการ', date: 'วันที่', notes: 'บันทึก', addSongs: 'เพิ่มเพลง', searchSongs: 'ค้นหาเพลงจากชื่อหรือศิลปิน…', add: 'เพิ่ม', save: 'บันทึก', delete: 'ลบ', cancel: 'กลับไปที่การนมัสการ',
            setlist: 'ลำดับการนมัสการ', noSongs: 'ยังไม่มีรายการในการนมัสการ', up: 'เลื่อนขึ้น', down: 'เลื่อนลง', remove: 'เอาออก', key: 'คีย์', original: 'ต้นฉบับ', saved: 'บันทึกแล้ว',
            editSetlist: 'แก้ไขลำดับการนมัสการ', doneEditing: 'เสร็จสิ้น', close: 'ปิด', added: 'เพิ่มในลำดับการนมัสการแล้ว',
            confirmDelete: 'ลบแผนนมัสการนี้หรือไม่? รายการเพลงและการมอบหมายทีมจะถูกลบด้วย', readOnly: 'เฉพาะผู้วางแผนเพลง ผู้ดูแล และเจ้าขององค์กรเท่านั้นที่แก้ไขแผนเพลงได้', team: 'ทีม', noTeam: 'แผนนมัสการเป็นของทีม กรุณาเข้าร่วมหรือสร้างทีมก่อน', openTeam: 'เปิดหน้าทีม', by: 'โดย', open: 'เปิด', noResults: 'ไม่พบเพลง', fromOsd: 'เพิ่มเติมจาก opensongdatabase', importAdd: 'นำเข้าและเพิ่ม', osdUnavailable: 'ตอนนี้ไม่สามารถเชื่อมต่อ opensongdatabase ได้',
            requestFailed: 'คำขอล้มเหลว', networkError: 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้', unnamed: 'การนมัสการที่ไม่มีชื่อ', workspace: 'เพลง', prev: 'ก่อนหน้า', next: 'ถัดไป', pickSong: 'เลือกเพลงจากรายการเพลง หรือเพิ่มเพลงเพื่อเริ่มต้น', planDetails: 'รายละเอียดการนมัสการ', play: 'โหมดเวที', exitPlay: 'ออก', songList: 'เพลง', ofN: (i, n) => `เพลงที่ ${i} จาก ${n}`, playHelp: 'ใช้ปุ่มก่อนหน้า/ถัดไป หรือปุ่มลูกศร', playEmpty: 'แผนนี้ยังไม่มีเพลง',
        },
    };
    const keys = ['C', 'C#', 'Db', 'D', 'D#', 'Eb', 'E', 'F', 'F#', 'Gb', 'G', 'G#', 'Ab', 'A', 'A#', 'Bb', 'B'];
    Object.assign(messages.en, { osdPreview: 'Preview selected languages', osdPreviewLoading: 'Loading preview…' });
    Object.assign(messages.th, { osdPreview: 'ดูตัวอย่างภาษาที่เลือก', osdPreviewLoading: 'กำลังโหลดตัวอย่าง…' });
    Object.assign(messages.en, { unsaved: 'Unsaved changes', saving: 'Saving…', saved: 'Saved', retry: 'Retry', discard: 'Discard unsaved changes?', invalidDate: 'Enter a valid date (dd/mm/yyyy).', invalidTitle: 'Enter a service name.' });
    Object.assign(messages.th, { unsaved: 'มีการเปลี่ยนแปลงที่ยังไม่บันทึก', saving: 'กำลังบันทึก…', saved: 'บันทึกแล้ว', retry: 'ลองอีกครั้ง', discard: 'ละทิ้งการเปลี่ยนแปลงที่ยังไม่บันทึกหรือไม่?', invalidDate: 'กรุณาระบุวันที่ที่ถูกต้อง (dd/mm/yyyy)', invalidTitle: 'กรุณาระบุชื่อการนมัสการ' });
    Object.assign(messages.en, { runningOrder: 'Add a service item', addItem: 'Add item', itemType: 'Item type', songType: 'Song', editDetails: 'Edit service details', editItem: 'Edit item', sermon: 'Sermon', announcement: 'Announcement', prayer: 'Prayer', other: 'Other / note', itemTitle: 'Title', itemNotes: 'Notes', responsible: 'Responsible person', duration: 'Duration (seconds)', moveUp: 'Move up', moveDown: 'Move down', removeItem: 'Remove item', itemRequired: 'Enter a title for this running-order item.' });
    Object.assign(messages.th, { runningOrder: 'เพิ่มรายการนมัสการ', addItem: 'เพิ่มรายการ', itemType: 'ประเภทรายการ', songType: 'เพลง', editDetails: 'แก้ไขรายละเอียดการนมัสการ', editItem: 'แก้ไขรายการ', sermon: 'คำเทศนา', announcement: 'ประกาศ', prayer: 'บทอธิษฐาน', other: 'อื่น ๆ / บันทึก', itemTitle: 'ชื่อ', itemNotes: 'บันทึก', responsible: 'ผู้รับผิดชอบ', duration: 'ระยะเวลา (วินาที)', moveUp: 'เลื่อนขึ้น', moveDown: 'เลื่อนลง', removeItem: 'เอารายการออก', itemRequired: 'กรุณาระบุชื่อสำหรับรายการในลำดับการนมัสการ' });
    Object.assign(messages.en, { orderConflict: 'This service has inconsistent song and order records. Contact an administrator to repair them before editing.' });
    Object.assign(messages.th, { orderConflict: 'ข้อมูลเพลงและลำดับการนมัสการไม่ตรงกัน กรุณาติดต่อผู้ดูแลเพื่อแก้ไขข้อมูลก่อนแก้ไขรายการ' });
    Object.assign(messages.en, { listenHere: 'Listen in app', openProvider: (name) => `Open in ${name}`, playerHelp: 'Playback is provided by this service and may require sign-in, allow only a preview, or be unavailable for this recording. Use the external link if needed. Closing this window stops playback.', playerUnavailable: 'This link cannot be embedded. Open it in the provider to listen.' });
    Object.assign(messages.th, { listenHere: 'ฟังในแอป', openProvider: (name) => `เปิดใน ${name}`, playerHelp: 'เล่นผ่านบริการภายนอก อาจต้องเข้าสู่ระบบ เล่นได้เฉพาะตัวอย่าง หรือไม่รองรับเพลงนี้ หากเล่นไม่ได้ให้เปิดลิงก์ภายนอก ปิดหน้าต่างนี้เพื่อหยุดเล่น', playerUnavailable: 'ลิงก์นี้ไม่รองรับการเล่นในแอป กรุณาเปิดในบริการเพื่อฟัง' });
    Object.assign(messages.en, { pedalMode: 'Pedal mode', pedalSongs: 'Songs', pedalScroll: 'Scroll chart' });
    Object.assign(messages.th, { pedalMode: 'โหมดแป้นเหยียบ', pedalSongs: 'เพลง', pedalScroll: 'เลื่อนคอร์ด' });
    Object.assign(messages.en, { bpm: 'BPM', beatsPerBar: 'Beats per bar', metronome: 'Metronome', startMetronome: 'Start', stopMetronome: 'Stop' });
    Object.assign(messages.th, { bpm: 'จังหวะต่อนาที', beatsPerBar: 'จังหวะต่อห้อง', metronome: 'เครื่องเคาะจังหวะ', startMetronome: 'เริ่ม', stopMetronome: 'หยุด' });
    Object.assign(messages.en, { annotation: 'Personal note', saveAnnotation: 'Save note', deleteAnnotation: 'Delete note', annotationSaved: 'Note saved.', annotationChanged: 'This note is from an earlier chart revision.' });
    Object.assign(messages.th, { annotation: 'บันทึกส่วนตัว', saveAnnotation: 'บันทึกโน้ต', deleteAnnotation: 'ลบโน้ต', annotationSaved: 'บันทึกโน้ตแล้ว', annotationChanged: 'โน้ตนี้มาจากเวอร์ชันคอร์ดก่อนหน้า' });
    Object.assign(messages.en, { pendingAssignment: 'Pending', acceptedAssignment: 'Accepted' });
    Object.assign(messages.th, { pendingAssignment: 'รอตอบ', acceptedAssignment: 'ตอบรับแล้ว' });
    Object.assign(messages.en, { cancelEdit: 'Cancel', total: 'Total', minutes: 'min', durationMinutes: 'Duration (min)', tempo: 'Tempo / BPM', itemNotes: 'Notes / Details', responsible: 'Assigned person / Leader', addFirst: 'Add first item', edit: 'Edit', reorder: 'Drag to reorder; use arrow keys to move', deleteService: 'Delete service' });
    Object.assign(messages.th, { cancelEdit: 'ยกเลิก', total: 'รวม', minutes: 'นาที', durationMinutes: 'ระยะเวลา (นาที)', tempo: 'จังหวะ / BPM', itemNotes: 'บันทึก / รายละเอียด', responsible: 'ผู้รับผิดชอบ / ผู้นำ', addFirst: 'เพิ่มรายการแรก', edit: 'แก้ไข', reorder: 'ลากเพื่อเปลี่ยนลำดับ หรือใช้ปุ่มลูกศร', deleteService: 'ลบการนมัสการ' });
    let lang = WL.ui;
    const auth = { user: null, csrf: '' };
    const root = document.getElementById('root');
    let plan = null;
    let orgId = 0;
    let orgs = [];
    let canEdit = false;
    let baseline = null, dateDraft = '', saving = false, navigationApproved = false;
    let saveTimer = null, saveFailure = '', saveFailureField = false, saveRequestFailure = '', saveFailedRequest = false, saveCurrentPlan = () => {};
    let editorView = null, playReturnView = null;
    let detailsDraft = null;
    let refreshSaveState = () => {};

    const t = (key, ...args) => { const value = (messages[lang] || messages.en)[key] ?? messages.en[key] ?? key; return typeof value === 'function' ? value(...args) : value; };
    const songTitle = (song) => `${song.display_number ? '#' + song.display_number + ' ' : ''}${song.display_title || [lang, ...WL.content].map((code) => song.titles?.[code]).find(Boolean) || Object.values(song.titles || {}).find(Boolean) || song.title || ''}`;
    const cleanSongTitle = (song) => song.display_title || [lang, ...WL.content].map((code) => song.titles?.[code]).find(Boolean) || Object.values(song.titles || {}).find(Boolean) || song.title || '';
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
    const playbackIcon = WLMedia.icon;
    const hideSaveToast = () => WLSaveToast.hideSuccess();
    const showSaveToast = () => WLSaveToast.show(t('saved'));

    function listenButton(song, media) {
        const provider = media.kind === 'spotify' ? 'Spotify' : 'YouTube';
        const label = `${provider}${song.media.some((other) => other.kind === media.kind && other !== media) ? ` (${media.lang.toUpperCase()})` : ''}`;
        const button = h('button', { class: `button small listen-${media.kind}`, type: 'button', title: `${t('listenHere')} · ${provider} · ${WL.name(media.lang)}`, 'aria-label': `${t('listenHere')}: ${label} · ${WL.name(media.lang)} · ${songTitle(song)}`, onclick: (event) => {
            event.stopPropagation();
            const src = WLMedia.source(media);
            if (src) {
                if (window.parent !== window && window.parent.WLListening) {
                    window.parent.WLListening.open(song, media, plan.id);
                } else if (approveNavigation()) {
                    location.href = `listen.php?service=${plan.id}&song=${song.song_id}&kind=${media.kind}&lang=${encodeURIComponent(media.lang)}`;
                }
                return;
            }
            const dialog = h('dialog', { class: 'media-dialog', 'aria-labelledby': 'mediaPlayerTitle' },
                h('div', { class: 'row between' },
                    h('h2', { id: 'mediaPlayerTitle', text: `${provider} · ${songTitle(song)}` }),
                    h('button', { class: 'wl-dialog-close', type: 'button', 'aria-label': t('close'), text: '×', onclick: () => dialog.close() })),
                src ? h('iframe', { class: `media-frame ${media.kind}`, src, title: `${provider}: ${songTitle(song)}`, allow: 'autoplay; encrypted-media; fullscreen; picture-in-picture', allowfullscreen: true, referrerpolicy: 'strict-origin-when-cross-origin' }) : null,
                h('p', { class: 'muted', text: t(src ? 'playerHelp' : 'playerUnavailable') }),
                h('a', { class: 'button', href: media.url, target: '_blank', rel: 'noopener noreferrer', text: t('openProvider', provider) }));
            dialog.addEventListener('close', () => { dialog.remove(); button.focus({ preventScroll: true }); }, { once: true });
            dialog.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') { event.preventDefault(); dialog.close(); }
            });
            root.append(dialog);
            dialog.showModal();
        } }, playbackIcon(media.kind), h('span', { class: 'provider-label', text: label }));
        return button;
    }
    async function call(path, options = {}) {
        let response;
        try {
            response = await fetch(path, { credentials: 'same-origin', ...options, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': auth.csrf } });
        } catch (error) { throw new Error(t('networkError')); }
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(result.error || t('requestFailed'));
        return result;
    }
    const send = (method, body) => call('services.php', { method, body: JSON.stringify({ org: orgId, ...body }) });
    const planUrl = (id) => `plan?org=${orgId}${id ? `&id=${id}` : ''}`;
    const isoToDmy = (value) => { const m = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/); return m ? `${m[3]}/${m[2]}/${m[1]}` : ''; };
    const dmyToIso = (value) => {
        const text = String(value || '').trim();
        if (!text) return '';
        const m = text.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
        if (!m) return null;
        const [d, mo, y] = [+m[1], +m[2], +m[3]];
        const date = new Date(Date.UTC(y, mo - 1, d));
        if (date.getUTCFullYear() !== y || date.getUTCMonth() !== mo - 1 || date.getUTCDate() !== d) return null;
        return `${y}-${String(mo).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
    };
    const snapshot = () => {
        const songs = (plan?.songs || []).map((song) => ({ song_id: Number(song.song_id), key: song.key || '' }));
        const items = (plan?.items || []).map((item) => ({
            id: item.id || null, item_type: item.item_type, title: item.item_type === 'song' ? (item.item_title || '') : (item.title || ''),
            notes: item.notes || '', duration_seconds: item.duration_seconds ?? null, bpm: item.bpm ?? null,
            beats_per_bar: item.beats_per_bar ?? null, responsible: item.responsible || '',
            song_id: item.item_type === 'song' ? Number(item.song_id) : null, key: item.item_type === 'song' ? (item.key || '') : '',
        }));
        return JSON.stringify({
            title: String(plan?.title || '').trim(),
            service_date: dmyToIso(dateDraft) ?? `invalid:${dateDraft}`,
            notes: String(plan?.notes || '').trim(),
            plan_revision: Number(plan?.plan_revision || 0),
            songs,
            items,
        });
    };
    const isDirty = () => baseline !== null && snapshot() !== baseline;
    const detailsDirty = () => detailsDraft !== null && (detailsDraft.title !== (plan?.title || '') || detailsDraft.date !== dateDraft || detailsDraft.notes !== (plan?.notes || ''));
    const hasPendingChanges = () => isDirty() || saving || saveFailedRequest || detailsDirty();
    function approveNavigation() {
        if (hasPendingChanges() && !window.confirm(t('discard'))) return false;
        navigationApproved = true;
        setTimeout(() => { navigationApproved = false; }, 1000);
        return true;
    }
    window.addEventListener('beforeunload', (event) => {
        if (!navigationApproved && hasPendingChanges()) { event.preventDefault(); event.returnValue = ''; }
    });
    window.addEventListener('wl-before-update', (event) => { if (hasPendingChanges()) event.preventDefault(); });
    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target || link.hasAttribute('download')) return;
        const url = new URL(link.href, location.href);
        if (url.origin !== location.origin || (url.pathname === location.pathname && url.search === location.search && url.hash)) return;
        if (!approveNavigation()) event.preventDefault();
    });

    function renderChrome() {
        document.documentElement.lang = lang;
        for (const node of document.querySelectorAll('[data-i18n]')) node.textContent = t(node.dataset.i18n);
        document.title = `${t('plans')} – ${t('brand')}`;
    }

    // Plans are opened from the organization's Services page; there is no separate list here.
    function showList() { if (approveNavigation()) location.href = `organization_services.php?org=${orgId}`; }

    let wakeLock = null;
    let metroStop = null;
    async function keepAwake() { if (wakeLock && !wakeLock.released) return; try { wakeLock = await navigator.wakeLock?.request('screen'); } catch (error) { wakeLock = null; } }
    function endPlay(service) {
        document.body.classList.remove('playing');
        if (metroStop) metroStop();
        document.removeEventListener('keydown', playKeys);
        document.removeEventListener('visibilitychange', playVisible);
        wakeLock?.release?.().catch(() => {}); wakeLock = null;
        playKeys = playVisible = null;
        history.replaceState(null, '', planUrl(service.id));
        showEditor(plan || service, playReturnView);
    }
    let playKeys = null, playVisible = null;

    // The service worker keeps play=1 requests in its song cache, so each song's page and data are warmed here and reopen instantly.
    const playSrc = (song) => `song?embed=1&play=1&id=${encodeURIComponent(song.song_id)}&lang=${lang}&service=${plan.id}${song.key ? `&key=${encodeURIComponent(song.key)}` : ''}`;

    // Full-screen mode for use during a service: big Previous/Next buttons, a tappable set list and no site chrome.
    function showPlay(service, startIndex = null) {
        if (!document.body.classList.contains('playing')) playReturnView = editorView?.capture() || null;
        plan = { ...service, songs: service.songs.map((s) => ({ ...s })), items: (service.items || []).map((item) => ({ ...item })) };
        history.replaceState(null, '', `plan?org=${orgId}&id=${service.id}&mode=play`);
        document.body.classList.add('playing');
        const storeKey = `wl_play_${service.id}`;
        let index = Math.min(Math.max(startIndex ?? (Number(sessionStorage.getItem(storeKey)) || 0), 0), Math.max(plan.songs.length - 1, 0));
        const frame = h('iframe', { class: 'play-frame', title: t('workspace'), allow: 'fullscreen' });
        const title = h('div', { class: 'play-title' });
        const prev = h('button', { class: 'button', type: 'button', onclick: () => go(index - 1) }, WLIcons.create('arrow-left'), t('prev'));
        const next = h('button', { class: 'button button-primary', type: 'button', onclick: () => go(index + 1) }, t('next'), WLIcons.create('arrow-right'));
        const list = h('div', { id: 'playSongList', class: 'play-list hidden', role: 'region', 'aria-label': t('songList') });
        let pedalMode = localStorage.getItem('wl_pedal_mode') === 'scroll' ? 'scroll' : 'songs';
        const pedal = h('select', { class: 'pedal-mode', 'aria-label': t('pedalMode'), title: t('pedalMode'), onchange: () => { pedalMode = pedal.value; localStorage.setItem('wl_pedal_mode', pedalMode); } },
            h('option', { value: 'songs', text: t('pedalSongs'), selected: pedalMode === 'songs' }),
            h('option', { value: 'scroll', text: t('pedalScroll'), selected: pedalMode === 'scroll' }));
        let metroRunning = false;
        let metroTimer = null;
        let metroContext = null;
        let metroBeat = 0;
        const metro = h('button', { class: 'button', type: 'button', 'aria-pressed': 'false', text: t('startMetronome') });
        metroStop = () => {
            if (metroTimer) clearInterval(metroTimer);
            metroTimer = null;
            metroRunning = false;
            metroBeat = 0;
            metro.setAttribute('aria-pressed', 'false');
            metro.textContent = t('startMetronome');
            try { metroContext?.close?.(); } catch (error) {}
            metroContext = null;
        };
        metro.onclick = () => {
            if (metroRunning) { metroStop(); return; }
            const songItems = (plan.items || []).filter((item) => item.item_type === 'song');
            const override = songItems[index] || {};
            const bpm = Number(override.bpm || 120);
            const beats = Number(override.beats_per_bar || 4);
            try {
                metroContext = new (window.AudioContext || window.webkitAudioContext)();
                metroRunning = true;
                metro.setAttribute('aria-pressed', 'true');
                metro.textContent = t('stopMetronome');
                const tick = () => {
                    if (!metroContext) return;
                    const osc = metroContext.createOscillator();
                    const gain = metroContext.createGain();
                    osc.frequency.value = metroBeat === 0 ? 1000 : 700;
                    gain.gain.setValueAtTime(0.0001, metroContext.currentTime);
                    gain.gain.exponentialRampToValueAtTime(0.18, metroContext.currentTime + 0.002);
                    gain.gain.exponentialRampToValueAtTime(0.0001, metroContext.currentTime + 0.055);
                    osc.connect(gain).connect(metroContext.destination);
                    osc.start();
                    osc.stop(metroContext.currentTime + 0.06);
                    metroBeat = (metroBeat + 1) % beats;
                };
                tick();
                metroTimer = setInterval(tick, Math.max(100, Math.round(60000 / Math.max(30, Math.min(300, bpm)))));
            } catch (error) {
                metroStop();
            }
        };
        const listToggle = h('button', { class: 'button', type: 'button', 'aria-label': t('songList'), title: t('songList'), 'aria-controls': 'playSongList', 'aria-expanded': 'false', onclick: () => { buildList(); toggleList(list.classList.contains('hidden')); } },
            WLIcons.create('list'), h('span', { class: 'play-action-label', text: t('songList') }));
        function toggleList(open, focus = false) {
            list.classList.toggle('hidden', !open);
            listToggle.setAttribute('aria-expanded', String(open));
            screen.style.setProperty('--play-list-top', `${screen.querySelector('.play-bar').getBoundingClientRect().bottom + 6}px`);
            if (open) list.querySelector('.item.active')?.focus();
            else if (focus) listToggle.focus();
        }
        const screen = h('div', { class: 'play' },
            h('div', { class: 'play-bar' },
                h('button', { class: 'button', type: 'button', 'aria-label': t('exitPlay'), title: t('exitPlay'), onclick: () => endPlay(service) },
                    WLIcons.create('x'), h('span', { class: 'play-action-label', text: t('exitPlay') })), title, WLTheme.button(),
                pedal, metro, listToggle),
            plan.songs.length ? frame : h('p', { class: 'muted workspace-empty', text: t('playEmpty') }),
            h('div', { class: 'play-nav' }, prev, next), list);
        function buildList() {
            list.replaceChildren(...plan.songs.map((song, i) => h('button', { class: `item${i === index ? ' active' : ''}`, type: 'button', onclick: () => { toggleList(false, true); go(i); } },
                h('span', { class: 'num', text: String(i + 1) }), h('span', { class: 'grow', text: songTitle(song) }), h('span', { class: 'key', text: song.key || song.original_key || '' }))));
        }
        function go(i) {
            if (i < 0 || i >= plan.songs.length) return;
            index = i; sessionStorage.setItem(storeKey, String(i));
            const song = plan.songs[i];
            const src = playSrc(song);
            if (frame.getAttribute('src') !== src) frame.setAttribute('src', src);
            if (metroRunning) { metroStop(); metro.click(); }
            title.replaceChildren(songTitle(song), h('small', { text: t('ofN', i + 1, plan.songs.length) }));
            prev.disabled = i === 0; next.disabled = i === plan.songs.length - 1;
        }
        editorView = { playIndex: () => index };
        playKeys = (event) => {
            if (event.key === 'Escape' && !list.classList.contains('hidden')) { event.preventDefault(); toggleList(false, true); return; }
            if (event.target.closest?.('input, textarea, select, dialog')) return;
            if (pedalMode === 'scroll') {
                if (['ArrowRight', 'ArrowDown', 'PageDown'].includes(event.key)) {
                    event.preventDefault();
                    frame.contentWindow?.scrollBy({ top: frame.contentWindow.innerHeight * 0.7, behavior: 'smooth' });
                } else if (['ArrowLeft', 'ArrowUp', 'PageUp'].includes(event.key)) {
                    event.preventDefault();
                    frame.contentWindow?.scrollBy({ top: -frame.contentWindow.innerHeight * 0.7, behavior: 'smooth' });
                }
                return;
            }
            if (event.key === 'ArrowRight' || event.key === 'PageDown') { event.preventDefault(); go(index + 1); }
            else if (event.key === 'ArrowLeft' || event.key === 'PageUp') { event.preventDefault(); go(index - 1); }
        };
        screen.addEventListener('pointerdown', (event) => {
            if (!list.contains(event.target) && !listToggle.contains(event.target)) toggleList(false);
        });
        frame.addEventListener('load', () => {
            frame.contentWindow.addEventListener('pointerdown', () => toggleList(false));
            frame.contentWindow.addEventListener('keydown', (event) => playKeys(event));
        });
        playVisible = () => { if (document.visibilityState === 'visible') keepAwake(); };
        document.addEventListener('keydown', playKeys);
        document.addEventListener('visibilitychange', playVisible);
        root.className = '';
        root.replaceChildren(screen);
        WLTheme.refresh();
        if (plan.songs.length) go(index); else title.textContent = service.title;
        WLServiceOffline.prepare(service.id, lang, WL.content, screen);
        keepAwake();
    }

    async function openPlan(id) {
        const { service } = await call(`services.php?id=${encodeURIComponent(id)}`);
        orgId = Number(service.org_id);
        plan = service;
        dateDraft = isoToDmy(service.service_date);
        showEditor(service);
        baseline = snapshot();
        refreshSaveState();
    }

    function showEditor(source, view = null) {
        let songIndex = 0;
        plan = { ...source, items: (source.items && source.items.length ? source.items : source.songs.map((song) => ({
                id: null, item_type: 'song', title: '', notes: '', duration_seconds: null, bpm: null, beats_per_bar: null, responsible: '',
                song_id: song.song_id, key: song.key || '',
            }))).map((item) => item.item_type === 'song'
                ? Object.assign(item, { item_title: item.item_title ?? item.title ?? '', ...source.songs[songIndex++], id: item.id, item_type: 'song' })
                : item) };
        const syncSongs = () => { plan.songs = plan.items.filter((item) => item.item_type === 'song'); };
        syncSongs();
        if (plan.id) history.replaceState(null, '', planUrl(plan.id));
        const offline = document.documentElement.dataset.offline === 'true';
        const editable = !offline && !plan.order_conflict && (plan.id ? !!plan.can_edit : canEdit);
        const manageService = !offline && !plan.order_conflict && (plan.id ? !!plan.can_manage_service : canEdit);
        const message = h('p', { class: view?.messageClass || 'message', role: 'alert', text: view?.message || '' });
        const setlist = h('div', { class: 'order-list' });
        const runningTypeSelect = h('select', { id: 'serviceItemType' },
            h('option', { value: 'song', text: t('songType') }),
            ...(manageService ? ['sermon', 'announcement', 'prayer', 'other'].map((type) => h('option', { value: type, text: t(type) })) : []));
        const runningTitle = h('input', { maxlength: 200, required: true, placeholder: t('itemTitle'), 'aria-label': t('itemTitle'), oninput: (event) => event.target.setCustomValidity('') });
        const runningNotes = h('textarea', { maxlength: 2000, placeholder: t('itemNotes'), 'aria-label': t('itemNotes') });
        const runningResponsible = h('input', { maxlength: 200, placeholder: t('responsible'), 'aria-label': t('responsible') });
        const runningDuration = h('input', { type: 'number', min: 0, max: 1440, step: 'any', placeholder: t('durationMinutes'), 'aria-label': t('durationMinutes') });
        const runningBpm = h('input', { type: 'number', min: 30, max: 300, step: 1, placeholder: t('bpm'), 'aria-label': t('bpm') });
        const runningBeats = h('input', { type: 'number', min: 1, max: 12, step: 1, placeholder: t('beatsPerBar'), 'aria-label': t('beatsPerBar') });
        let setlistEditing = editable && !!view?.editing;
        const search = h('input', { type: 'search', placeholder: t('searchSongs'), 'aria-label': t('searchSongs'), autocomplete: 'off' });
        const results = h('div', { class: 'dialog-results hidden', 'aria-live': 'polite' });
        const dialogMessage = h('p', { class: 'message dialog-message', role: 'status', 'aria-live': 'polite' });
        const dialogRetry = h('button', { class: 'button small hidden', type: 'button', text: t('retry'), onclick: retrySave });
        const songPanel = h('div', { class: 'stack' }, search, results);
        const itemForm = h('form', { class: 'stack hidden', onsubmit: (event) => {
            event.preventDefault();
            if (!runningTitle.value.trim()) { runningTitle.setCustomValidity(t('itemRequired')); runningTitle.reportValidity(); return; }
            plan.items.push({ id: null, item_type: runningTypeSelect.value, title: runningTitle.value.trim(), notes: runningNotes.value.trim(), duration_seconds: runningDuration.value !== '' ? Math.round(Number(runningDuration.value) * 60) : null, bpm: runningBpm.value ? Number(runningBpm.value) : null, beats_per_bar: runningBeats.value ? Number(runningBeats.value) : null, responsible: runningResponsible.value.trim(), song_id: null, key: '' });
            runningTitle.value = ''; runningNotes.value = ''; runningResponsible.value = ''; runningDuration.value = ''; runningBpm.value = ''; runningBeats.value = '';
            renderSetlist();
            changed();
            dialogMessage.className = 'message ok dialog-message';
            dialogMessage.textContent = t('added');
            runningTitle.focus();
        } },
            h('div', { class: 'field' }, h('label', { text: t('itemTitle') }), runningTitle),
            h('div', { class: 'field' }, h('label', { text: t('itemNotes') }), runningNotes),
            h('div', { class: 'form-grid' },
                h('div', { class: 'field' }, h('label', { text: t('responsible') }), runningResponsible),
                h('div', { class: 'field' }, h('label', { text: t('durationMinutes') }), runningDuration)),
            h('div', { class: 'form-grid' },
                h('div', { class: 'field' }, h('label', { text: t('bpm') }), runningBpm),
                h('div', { class: 'field' }, h('label', { text: t('beatsPerBar') }), runningBeats)),
            h('button', { class: 'button button-primary', type: 'submit' }, WLIcons.create('plus'), t('addItem')));
        runningTypeSelect.addEventListener('change', () => {
            const song = runningTypeSelect.value === 'song';
            songPanel.classList.toggle('hidden', !song);
            itemForm.classList.toggle('hidden', song);
            dialogMessage.textContent = '';
            (song ? search : runningTitle).focus();
        });
        const addDialog = h('dialog', { class: 'add-songs-dialog', 'aria-labelledby': 'addSongsDialogTitle' },
            h('div', { class: 'dialog-head' },
                h('h2', { id: 'addSongsDialogTitle', text: t('runningOrder') }),
                h('button', { class: 'wl-dialog-close', type: 'button', 'aria-label': t('close'), text: '×', onclick: () => addDialog.close() })),
            h('div', { class: 'dialog-body' }, manageService ? h('div', { class: 'field' }, h('label', { for: 'serviceItemType', text: t('itemType') }), runningTypeSelect) : null, songPanel, itemForm, dialogMessage, dialogRetry));
        addDialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                addDialog.close();
            }
        });
        let timer;
        let searchGeneration = 0;
        let currentSong = plan.songs[view?.selected ?? 0] || plan.songs[0] || null;
        const frame = h('iframe', { class: 'song-frame', title: t('workspace') });
        const nav = h('div', { class: 'row between song-nav' });
        const songSaveError = h('p', { class: 'message error hidden', role: 'alert' });
        const songRetry = h('button', { class: 'button small hidden', type: 'button', text: t('retry'), onclick: retrySave });
        const songDialog = h('dialog', { class: 'song-dialog', 'aria-label': t('workspace') }, nav,
            h('button', { class: 'wl-dialog-close', type: 'button', 'aria-label': t('close'), text: '×', onclick: () => songDialog.close() }),
            songSaveError, songRetry, frame);
        songDialog.addEventListener('close', () => {
            setlist.querySelector(`[data-song-index="${plan.songs.indexOf(currentSong)}"] [data-action="select"]`)?.focus({ preventScroll: true });
        });
        frame.addEventListener('load', () => {
            frame.contentWindow.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !frame.contentDocument.querySelector('dialog[open]')) {
                    event.preventDefault();
                    songDialog.close();
                }
            }, true);
        });

        function loadFrame() {
            if (!currentSong || !songDialog.open) return;
            const src = `song?embed=1&id=${encodeURIComponent(currentSong.song_id)}&lang=${lang}&service=${plan.id}${currentSong.key ? `&key=${encodeURIComponent(currentSong.key)}` : ''}`;
            if (frame.getAttribute('src') !== src) frame.setAttribute('src', src);
            renderNav();
        }
        function renderNav() {
            const index = plan.songs.indexOf(currentSong);
            nav.replaceChildren(
                h('button', { class: 'button small', type: 'button', disabled: index <= 0 || (!plan.songs[index - 1]?.id && hasPendingChanges()), onclick: () => select(plan.songs[index - 1]) }, WLIcons.create('arrow-left'), t('prev')),
                h('strong', { class: 'nav-title', text: currentSong ? songTitle(currentSong) : '' }),
                h('button', { class: 'button small', type: 'button', disabled: index < 0 || index >= plan.songs.length - 1 || (!plan.songs[index + 1]?.id && hasPendingChanges()), onclick: () => select(plan.songs[index + 1]) }, t('next'), WLIcons.create('arrow-right')));
        }
        function select(song) {
            if (!song || (!song.id && hasPendingChanges())) return;
            currentSong = song;
            if (!songDialog.open) songDialog.showModal();
            loadFrame();
            renderSetlist();
        }

        const expandedItems = new Set((view?.expanded || []).map((index) => plan.items[index]).filter(Boolean));
        let swipedRow = null;
        let itemFieldId = 0;
        const minutes = (seconds) => Number((Number(seconds || 0) / 60).toFixed(2));
        function moveItem(index, target) {
            if (index === target || target < 0 || target >= plan.items.length) return;
            const item = plan.items.splice(index, 1)[0];
            plan.items.splice(target, 0, item);
            syncSongs();
            renderSetlist();
            renderNav();
            changed();
            setlist.querySelector(`[data-order-index="${target}"] .order-handle`)?.focus({ preventScroll: true });
        }
        function removeItem(item) {
            const orderIndex = plan.items.indexOf(item);
            if (orderIndex < 0) return;
            const index = plan.songs.indexOf(item);
            plan.items.splice(orderIndex, 1);
            expandedItems.delete(item);
            syncSongs();
            if (item === currentSong) { currentSong = plan.songs[Math.min(index, plan.songs.length - 1)] || null; loadFrame(); }
            renderSetlist();
            renderNav();
            changed();
            (setlist.querySelector(`[data-order-index="${Math.min(orderIndex, plan.items.length - 1)}"] .order-handle`) || addSongsButton)?.focus({ preventScroll: true });
        }
        function attachGestures(slot, row, handle, index, removable) {
            if (handle) {
                handle.addEventListener('keydown', (event) => {
                    if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
                    event.preventDefault();
                    moveItem(index, index + (event.key === 'ArrowUp' ? -1 : 1));
                });
                handle.addEventListener('pointerdown', (event) => {
                    if (event.button !== 0) return;
                    event.preventDefault();
                    handle.setPointerCapture(event.pointerId);
                    let target = index, marker = null, dragging = false, animation = 0;
                    let lastX = event.clientX, lastY = event.clientY;
                    const startY = event.clientY;
                    const clear = () => { cancelAnimationFrame(animation); marker?.classList.remove('drop-before', 'drop-after'); row.classList.remove('dragging'); };
                    const mark = () => {
                        const next = document.elementFromPoint(lastX, lastY)?.closest('.order-slot');
                        if (!next || !setlist.contains(next)) {
                            marker?.classList.remove('drop-before', 'drop-after');
                            marker = null; target = index;
                            return;
                        }
                        const nextIndex = Number(next.dataset.orderIndex);
                        const after = lastY > next.getBoundingClientRect().top + next.offsetHeight / 2;
                        const insertion = nextIndex + (after ? 1 : 0);
                        target = insertion > index ? insertion - 1 : insertion;
                        marker?.classList.remove('drop-before', 'drop-after');
                        marker = next;
                        marker.classList.add(after ? 'drop-after' : 'drop-before');
                    };
                    const scroll = () => {
                        const delta = lastY < 70 ? -12 : lastY > window.innerHeight - 100 ? 12 : 0;
                        if (delta) { window.scrollBy(0, delta); mark(); }
                        animation = requestAnimationFrame(scroll);
                    };
                    const move = (e) => {
                        lastX = e.clientX; lastY = e.clientY;
                        if (!dragging && Math.abs(lastY - startY) < 5) return;
                        if (!dragging) { dragging = true; row.classList.add('dragging'); animation = requestAnimationFrame(scroll); }
                        mark();
                    };
                    const end = (e) => {
                        handle.removeEventListener('pointermove', move);
                        handle.removeEventListener('pointerup', end);
                        handle.removeEventListener('pointercancel', end);
                        clear();
                        if (e.type === 'pointerup' && dragging) moveItem(index, target);
                    };
                    handle.addEventListener('pointermove', move);
                    handle.addEventListener('pointerup', end);
                    handle.addEventListener('pointercancel', end);
                });
            }
            if (!removable) return;
            const setSwipeOpen = (open) => {
                row.classList.toggle('swiped', open);
                const button = slot.querySelector('.order-delete-swipe');
                button.tabIndex = open ? 0 : -1;
                button.setAttribute('aria-hidden', String(!open));
            };
            row.addEventListener('pointerdown', (event) => {
                if (event.pointerType !== 'touch' || !matchMedia('(max-width: 767px)').matches || (event.target.closest('button, input, select, textarea, details, a') && !event.target.closest('button.name'))) return;
                const startX = event.clientX, startY = event.clientY;
                let horizontal = false;
                const move = (e) => {
                    const dx = e.clientX - startX, dy = e.clientY - startY;
                    if (!horizontal && Math.abs(dx) > 12 && Math.abs(dx) > Math.abs(dy)) {
                        horizontal = true;
                        row.setPointerCapture(e.pointerId);
                    }
                    if (horizontal && dx < -35) {
                        if (swipedRow && swipedRow !== row) {
                            swipedRow.classList.remove('swiped');
                            const previous = swipedRow.parentElement.querySelector('.order-delete-swipe');
                            previous.tabIndex = -1; previous.setAttribute('aria-hidden', 'true');
                        }
                        setSwipeOpen(true); swipedRow = row;
                    } else if (horizontal && dx > 35) { setSwipeOpen(false); swipedRow = null; }
                };
                const end = (e) => {
                    if (horizontal && e.type === 'pointerup') {
                        const preventClick = (click) => { click.preventDefault(); click.stopImmediatePropagation(); };
                        row.addEventListener('click', preventClick, { capture: true, once: true });
                        setTimeout(() => row.removeEventListener('click', preventClick, true), 400);
                    }
                    row.removeEventListener('pointermove', move);
                    row.removeEventListener('pointerup', end);
                    row.removeEventListener('pointercancel', end);
                };
                row.addEventListener('pointermove', move);
                row.addEventListener('pointerup', end);
                row.addEventListener('pointercancel', end);
            });
        }
        function renderSetlist() {
            const playlist = setlist.closest('.playlist');
            const scrollTop = playlist?.scrollTop;
            setlist.classList.toggle('setlist-editing', setlistEditing);
            swipedRow = null;
            totalBadge.textContent = `${t('total')}: ${minutes(plan.items.reduce((sum, item) => sum + (Number(item.duration_seconds) || 0), 0))} ${t('minutes')}`;
            setlist.replaceChildren(...(plan.items.length ? plan.items.map((item, orderIndex) => {
                const isSong = item.item_type === 'song';
                const index = plan.songs.indexOf(item);
                const title = isSong ? cleanSongTitle(item) : item.title;
                const scheduled = (plan.order_people?.[item.item_type] || []).map((assignment) => `${assignment.position}: ${assignment.person} (${t(assignment.status === 'accepted' ? 'acceptedAssignment' : 'pendingAssignment')})`);
                const canChange = setlistEditing && (isSong ? editable : manageService);
                const canExpand = (setlistEditing && (isSong ? editable : manageService)) || (isSong && plan.id && !offline) || !!item.media?.length || !!item.notes || !!item.responsible;
                const handle = canChange ? h('button', { class: 'order-handle', type: 'button', title: t('reorder'), 'aria-label': `${t('reorder')}: ${title}`, text: '⋮⋮' }) : h('span');
                const durationPill = h('span', { class: `duration-pill${item.duration_seconds === null ? ' hidden' : ''}`, text: `${minutes(item.duration_seconds)} ${t('minutes')}` });
                const controls = h('div', { class: 'order-controls' },
                    isSong ? (editable ? h('select', { title: t('key'), 'aria-label': `${t('key')}: ${title}`, onchange: (event) => { item.key = event.target.value; changed(); if (item === currentSong) loadFrame(); } },
                        h('option', { value: '', text: `${t('original')} (${item.original_key || '–'})`, selected: !item.key }),
                        keys.map((key) => h('option', { value: key, text: key, selected: item.key === key }))) : h('span', { class: 'planned-key', text: `${t('key')}: ${item.key || item.original_key || '–'}` })) : null,
                    durationPill,
                    canExpand ? h('button', { class: 'button small', type: 'button', 'aria-expanded': String(expandedItems.has(item)), text: t('edit'), onclick: () => { if (expandedItems.has(item)) expandedItems.delete(item); else expandedItems.add(item); renderSetlist(); setlist.querySelector(`[data-order-index="${orderIndex}"] [aria-expanded]`)?.focus({ preventScroll: true }); } }) : null,
                    canChange ? h('button', { class: 'order-remove', type: 'button', 'data-action': 'remove', title: t('remove'), 'aria-label': `${t('remove')}: ${title}`, onclick: () => removeItem(item) }, WLIcons.create('x')) : null);
                const panel = h('div', { class: 'order-panel' });
                const field = (label, control) => {
                    control.id = `order-field-${++itemFieldId}`;
                    return h('div', { class: 'field' }, h('label', { for: control.id, text: label }), control);
                };
                if (expandedItems.has(item)) {
                    if (canChange) panel.append(field(t('itemTitle'), h('input', { 'data-item-title': '', value: isSong ? (item.item_title || '') : item.title, required: !isSong, maxlength: 200, placeholder: t('itemTitle'), oninput: (event) => { if (isSong) item.item_title = event.target.value; else item.title = event.target.value; changed(); } })));
                    if (canChange && manageService) {
                        panel.append(field(t('itemNotes'), h('textarea', { maxlength: 2000, placeholder: t('itemNotes'), oninput: (event) => { item.notes = event.target.value; changed(); } }, item.notes || '')));
                        panel.append(field(t('responsible'), h('input', { value: item.responsible || '', maxlength: 200, placeholder: t('responsible'), oninput: (event) => { item.responsible = event.target.value; changed(); } })));
                        panel.append(field(t('durationMinutes'), h('input', { type: 'number', min: 0, max: 1440, step: 'any', placeholder: t('durationMinutes'), value: item.duration_seconds === null ? '' : item.duration_seconds / 60, oninput: (event) => { item.duration_seconds = event.target.value === '' ? null : Math.round(Number(event.target.value) * 60); durationPill.classList.toggle('hidden', item.duration_seconds === null); durationPill.textContent = `${minutes(item.duration_seconds)} ${t('minutes')}`; totalBadge.textContent = `${t('total')}: ${minutes(plan.items.reduce((sum, entry) => sum + (Number(entry.duration_seconds) || 0), 0))} ${t('minutes')}`; changed(); } })));
                    } else {
                        if (item.notes) panel.append(h('p', { class: 'muted', text: item.notes }));
                        if (item.responsible) panel.append(h('p', { class: 'muted', text: `${t('responsible')}: ${item.responsible}` }));
                    }
                    if (canChange) {
                        panel.append(field(t('tempo'), h('input', { type: 'number', min: 30, max: 300, placeholder: t('tempo'), value: item.bpm || '', oninput: (event) => { item.bpm = event.target.value ? Number(event.target.value) : null; changed(); } })));
                        panel.append(field(t('beatsPerBar'), h('input', { type: 'number', min: 1, max: 12, placeholder: t('beatsPerBar'), value: item.beats_per_bar || '', oninput: (event) => { item.beats_per_bar = event.target.value ? Number(event.target.value) : null; changed(); } })));
                    }
                    if (item.media?.length) panel.append(h('div', { class: 'listen' }, item.media.map((media) => listenButton(item, media))));
                    if (isSong && plan.id && !offline) {
                        const existing = (plan.annotations || []).find((annotation) => Number(annotation.service_item_id) === Number(item.id));
                        panel.append(h('button', { class: 'button small', type: 'button', title: existing && existing.chart_revision !== `${plan.plan_revision}:${item.song_id}` ? t('annotationChanged') : t('annotation'), onclick: async () => {
                            if (!item.id) { message.textContent = t('annotation'); return; }
                            const note = window.prompt(t('annotation'), existing?.note || '');
                            if (note === null) return;
                            try {
                                if (!note.trim()) await send('POST', { action: 'annotation_delete', service_id: plan.id, service_item_id: item.id });
                                else await send('POST', { action: 'annotation_save', service_id: plan.id, service_item_id: item.id, chart_revision: `${plan.plan_revision}:${item.song_id}`, section_key: '', note: note.trim() });
                                plan.annotations = (await call(`services.php?id=${encodeURIComponent(plan.id)}`)).service.annotations || [];
                                renderSetlist();
                                WLSaveToast.show(t('annotationSaved'));
                            } catch (error) { editorView?.error?.(error.message); }
                        } }, WLIcons.create(existing ? 'pencil' : 'plus'), t('annotation')));
                    }
                }
                const row = h('div', { class: 'pl-item', 'data-order-index': orderIndex, ...(isSong ? { 'data-song-index': index } : {}) },
                    handle, h('span', { class: 'num', text: String(orderIndex + 1) }),
                    h('div', { class: 'grow' }, isSong
                        ? h('button', { class: 'name', type: 'button', 'data-action': 'select', 'aria-haspopup': 'dialog', text: title, onclick: () => select(item) })
                        : h('strong', { class: 'name', text: title }),
                        h('span', { class: 'muted', text: isSong ? [item.item_title, item.artist].filter(Boolean).join(' · ') : [t(item.item_type), ...scheduled].join(' · ') })),
                    controls, expandedItems.has(item) ? panel : null);
                const slot = h('div', { class: 'order-slot', 'data-order-index': orderIndex },
                    canChange ? h('button', { class: 'order-delete-swipe', type: 'button', tabindex: '-1', 'aria-hidden': 'true', 'aria-label': `${t('delete')}: ${title}`, text: t('delete'), onclick: () => removeItem(item) }) : null, row);
                attachGestures(slot, row, canChange ? handle : null, orderIndex, canChange);
                return slot;
            }) : [h('div', { class: 'muted' }, h('p', { text: t('noSongs') }), editable ? h('button', { class: 'button button-primary small', type: 'button', onclick: () => addSongsButton.click() }, WLIcons.create('plus'), t('addFirst')) : null)]));
            refreshSaveState();
            if (playlist) playlist.scrollTop = scrollTop;
        }

        const addToPlan = (song) => { plan.items.push({ id: null, item_type: 'song', item_title: '', notes: '', duration_seconds: null, bpm: null, beats_per_bar: null, responsible: '', song_id: song.id, display_number: song.display_number, key: '', title: song.title, titles: song.titles, artist: song.artist, original_key: song.original_key }); syncSongs(); if (!currentSong) { currentSong = plan.songs[0]; loadFrame(); } renderSetlist(); renderNav(); changed(); };
        const editSetlistButton = editable ? h('button', { class: 'button small', type: 'button', 'aria-pressed': String(setlistEditing), text: t(setlistEditing ? 'doneEditing' : 'editSetlist'), onclick: () => {
            setlistEditing = !setlistEditing;
            if (!setlistEditing) expandedItems.clear();
            editSetlistButton.setAttribute('aria-pressed', String(setlistEditing));
            editSetlistButton.textContent = t(setlistEditing ? 'doneEditing' : 'editSetlist');
            editSetlistButton.classList.toggle('button-primary', setlistEditing);
            addSongsButton.classList.toggle('button-primary', !setlistEditing);
            playButton?.classList.toggle('hidden', setlistEditing);
            renderSetlist();
        } }) : null;
        const addSongsButton = editable ? h('button', { class: 'button button-primary small', type: 'button', onclick: () => {
            searchGeneration++;
            clearTimeout(timer);
            search.value = '';
            results.replaceChildren();
            results.classList.add('hidden');
            runningTypeSelect.value = 'song';
            songPanel.classList.remove('hidden');
            itemForm.classList.add('hidden');
            dialogMessage.className = 'message dialog-message';
            dialogMessage.textContent = '';
            addDialog.showModal();
            search.focus();
        } }, WLIcons.create('plus'), t('runningOrder')) : null;
        if (setlistEditing) { editSetlistButton?.classList.add('button-primary'); addSongsButton?.classList.remove('button-primary'); }
        addDialog.addEventListener('close', () => { addSongsButton?.focus({ preventScroll: true }); });

        // Songs that are not in the local library yet come from opensongdatabase and are copied in when chosen.
        function osdPreview(song) {
            const content = h('div', { class: 'stack' });
            const details = h('details', {}, h('summary', { text: t('osdPreview') }), content);
            let loadedLanguages = '';
            details.addEventListener('toggle', async () => {
                if (!details.open) return;
                const langs = WL.content.join(',');
                if (loadedLanguages === langs) return;
                content.replaceChildren(h('p', { class: 'muted', text: t('osdPreviewLoading') }));
                try {
                    const result = await call(`osd_import.php?action=preview&id=${encodeURIComponent(song.source_song_id)}&langs=${encodeURIComponent(langs)}`);
                    if (WL.content.join(',') !== langs) { details.open = false; return; }
                    content.replaceChildren(...Object.entries(result.song.versions).flatMap(([code, version]) => [
                        h('strong', { text: `${version.title || song.title} (${code.toUpperCase()})` }),
                        h('pre', { lang: code, style: 'white-space:pre-wrap;overflow-wrap:anywhere;margin:0', text: version.lyrics }),
                    ]));
                    loadedLanguages = langs;
                } catch (error) { content.replaceChildren(h('p', { class: 'message error', text: error.message })); }
            });
            return details;
        }
        async function osdRows(query, localIds) {
            let found;
            try { found = (await call(`osd_import.php?action=search&q=${encodeURIComponent(query)}&ui=${encodeURIComponent(lang)}&langs=${encodeURIComponent(WL.content.join(','))}`)).songs; }
            catch (error) { return [h('p', { class: 'message error', style: 'padding:6px 12px;margin:0', text: t('osdUnavailable') })]; }
            const rows = found.filter((song) => !localIds.has(song.local_id));
            if (!rows.length) return [];
            return [h('p', { class: 'muted', style: 'padding:6px 12px;margin:0', text: t('fromOsd') }), ...rows.slice(0, 10).map((song) => h('div', { class: 'plan-row' },
                h('div', { class: 'grow' }, h('span', { class: 'name', text: song.title }), h('span', { class: 'muted', text: `${song.artist || ''} · ${song.original_key}` }), osdPreview(song)),
                h('button', { class: 'button small', type: 'button', onclick: async (event) => {
                    const button = event.currentTarget;
                    button.disabled = true;
                    try {
                        addToPlan((await call('osd_import.php?action=import', { method: 'POST', body: JSON.stringify({ source_song_id: song.source_song_id, langs: [...WL.content] }) })).song);
                        dialogMessage.className = 'message ok dialog-message';
                        dialogMessage.textContent = t('added');
                    } catch (error) {
                        dialogMessage.className = 'message error dialog-message';
                        dialogMessage.textContent = error.message;
                    }
                    button.disabled = false;
                } }, WLIcons.create('plus'), t('importAdd'))))];
        }

        async function runSearch(generation) {
            if (generation !== searchGeneration) return;
            const query = search.value.trim();
            if (!query) {
                results.classList.add('hidden');
                results.replaceChildren();
                dialogMessage.textContent = '';
                return;
            }
            dialogMessage.className = 'message dialog-message';
            dialogMessage.textContent = '';
            results.classList.add('hidden');
            const { songs } = await call(`api.php?ui=${lang}&langs=${WL.content.join(",")}&q=${encodeURIComponent(query)}&limit=30`);
            const remote = manageService ? await osdRows(query, new Set(songs.map((song) => song.id))) : [];
            if (generation !== searchGeneration || search.value.trim() !== query) return;
            results.replaceChildren(...(songs.length ? songs.slice(0, 15).map((song) => h('div', { class: 'plan-row' },
                h('div', { class: 'grow' }, h('span', { class: 'name', text: songTitle(song) }), h('span', { class: 'muted', text: `${song.artist || ''} · ${song.original_key}` })),
                h('button', { class: 'button small', type: 'button', onclick: () => {
                    addToPlan(song);
                    dialogMessage.className = 'message ok dialog-message';
                    dialogMessage.textContent = t('added');
                } }, WLIcons.create('plus'), t('add')),
            )) : remote.length ? [] : [h('p', { class: 'muted', style: 'padding:10px 12px;margin:0', text: t('noResults') })]), ...remote);
            results.classList.remove('hidden');
        }
        search.addEventListener('input', () => {
            const generation = ++searchGeneration;
            clearTimeout(timer);
            timer = setTimeout(() => runSearch(generation).catch((error) => {
                if (generation !== searchGeneration) return;
                dialogMessage.className = 'message error dialog-message';
                dialogMessage.textContent = error.message;
            }), 200);
        });

        const saveStatus = h('span', { class: 'save-status', role: 'status', 'aria-live': 'polite' });
        const saveError = h('p', { class: 'message error', role: 'alert' });
        const retryButton = h('button', { class: 'button small hidden', type: 'button', text: t('retry'), onclick: retrySave });
        const playButton = plan.id && plan.can_use_worship_mode ? h('button', { class: `button${setlistEditing ? ' hidden' : ''}`, type: 'button', onclick: () => showPlay(plan) }, playbackIcon('play'), h('span', { text: t('play') })) : null;
        const planActions = h('div', { class: 'row plan-actions' }, editable ? saveStatus : null, retryButton, saveError, message);
        const totalBadge = h('span', { class: 'order-total' });
        const setlistToolbar = h('div', { class: 'row between setlist-toolbar' },
            h('div', { class: 'order-heading' }, h('h2', { text: t('setlist') }), totalBadge),
            h('div', { class: 'setlist-actions' }, playButton, addSongsButton, editSetlistButton));
        const formatServiceDate = () => {
            const iso = dmyToIso(dateDraft);
            if (!iso) return '–';
            const date = new Date(`${iso}T00:00:00Z`);
            const locale = lang === 'th' ? 'th-TH' : 'en-US';
            return [new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric', timeZone: 'UTC' }).format(date),
                new Intl.DateTimeFormat(locale, { weekday: 'short', timeZone: 'UTC' }).format(date),
                String(plan.service_time || '').slice(0, 5)].filter(Boolean).join(' · ');
        };
        const dateDisplay = h('p', { class: 'muted service-date', text: formatServiceDate() });
        const notesDisplay = h('dd', { text: plan.notes || '–' });
        const heading = h('h1', { text: plan.id ? plan.title : t('newPlan') });
        const picker = h('select', { id: 'planOrganizationPicker', 'aria-label': lang === 'th' ? 'เปลี่ยนองค์กร' : 'Switch organization', onchange: event => {
            if (!approveNavigation()) { event.target.value = String(orgId); return; }
            location.href = `organization_services.php?org=${encodeURIComponent(event.target.value)}`;
        } }, orgs.map(org => h('option', { value: org.id, selected: +org.id === +orgId, text: org.name })));
        const detailsDisplay = h('div', {}, heading, dateDisplay,
            h('dl', { class: 'service-information', 'aria-label': t('planDetails') },
                h('dt', { text: t('notes') }), notesDisplay));
        const detailsEditor = h('div', { class: 'plan-settings hidden' });
        const editDetailsButton = manageService ? h('button', { class: 'button service-edit', type: 'button', title: t('editDetails'), 'aria-label': t('editDetails'), onclick: () => {
            detailsDraft = { title: plan.title || '', date: dateDraft, notes: plan.notes || '' };
            showDetailsEditor();
            detailsEditor.querySelector('#pn')?.focus();
        } }, WLIcons.create('pencil')) : null;
        function showDetailsEditor() {
            const editing = detailsDraft !== null && manageService;
            detailsDisplay.classList.toggle('hidden', editing);
            editDetailsButton?.classList.toggle('hidden', editing);
            detailsEditor.classList.toggle('hidden', !editing);
            if (!editing) { detailsEditor.replaceChildren(); refreshSaveState(); return; }
            const titleInput = h('input', { id: 'pn', required: true, maxlength: 200, value: detailsDraft.title, oninput: (event) => { detailsDraft.title = event.target.value; refreshSaveState(); } });
            const dateInput = h('input', { id: 'pd', type: 'text', inputmode: 'numeric', placeholder: 'dd/mm/yyyy', maxlength: 10, value: detailsDraft.date, oninput: (event) => { detailsDraft.date = event.target.value; refreshSaveState(); } });
            const notesInput = h('textarea', { id: 'pt', maxlength: 2000, oninput: (event) => { detailsDraft.notes = event.target.value; refreshSaveState(); } }, detailsDraft.notes);
            detailsEditor.replaceChildren(h('div', { class: 'stack' },
                h('div', { class: 'form-grid' },
                    h('div', { class: 'field' }, h('label', { for: 'pn', text: t('name') }), titleInput),
                    h('div', { class: 'field' }, h('label', { for: 'pd', text: t('date') }), dateInput)),
                h('div', { class: 'field' }, h('label', { for: 'pt', text: t('notes') }), notesInput),
                h('div', { class: 'row' },
                    h('button', { class: 'button button-primary small', type: 'button', 'data-action': 'save-details', text: t('save'), onclick: () => {
                        if (!detailsDraft.title.trim()) { WLFieldErrors.show(titleInput, t('invalidTitle')); titleInput.focus(); return; }
                        if (dmyToIso(detailsDraft.date) === null) { WLFieldErrors.show(dateInput, t('invalidDate')); dateInput.focus(); return; }
                        plan.title = detailsDraft.title; plan.notes = detailsDraft.notes; dateDraft = detailsDraft.date;
                        plan.service_date = dmyToIso(dateDraft);
                        heading.textContent = plan.title; notesDisplay.textContent = plan.notes || '–'; dateDisplay.textContent = formatServiceDate();
                        detailsDraft = null; showDetailsEditor(); changed(); editDetailsButton?.focus();
                    } }),
                    h('button', { class: 'button small', type: 'button', text: t('cancelEdit'), onclick: () => { WLFieldErrors.clear(titleInput); WLFieldErrors.clear(dateInput); detailsDraft = null; showDetailsEditor(); editDetailsButton?.focus(); } }))));
            refreshSaveState();
        }
        const form = h('form', { class: 'stack', onsubmit: (event) => { event.preventDefault(); if (detailsDraft && document.activeElement?.closest('.plan-settings')) detailsEditor.querySelector('[data-action="save-details"]').click(); else retrySave(); } },
            h('div', { class: 'service-details' },
                h('p', { class: 'muted service-organization', text: orgs.find((o) => +o.id === +orgId)?.name || '' }),
                orgs.length > 1 ? picker : null,
                detailsDisplay, editDetailsButton, detailsEditor),
            offline ? h('p', { role: 'status', text: lang === 'th' ? 'ออฟไลน์ — ข้อมูลการนมัสการที่บันทึกไว้ ดูได้อย่างเดียว' : 'Offline — saved service, read-only.' }) : null,
            plan.order_conflict ? h('p', { class: 'message error', role: 'alert', text: t('orderConflict') }) : null,
            planActions,
            setlistToolbar, setlist,
            !editable ? h('p', { class: 'muted', text: t('readOnly') }) : null,
            h('div', { class: 'row order-footer' },
                h('button', { class: 'button', type: 'button', onclick: () => showList() }, WLIcons.create('arrow-left'), t('cancel')),
                manageService && plan.id ? h('button', { class: 'button button-danger', type: 'button', text: t('deleteService'), onclick: async () => {
                    if (saving) return;
                    if (!window.confirm(t('confirmDelete'))) return;
                    clearTimeout(saveTimer);
                    detailsDraft = null;
                    try { await send('DELETE', { id: plan.id }); baseline = null; showList(); } catch (error) { editorView?.error?.(error.message); }
                } }) : null));

        function scheduleSave() {
            clearTimeout(saveTimer);
            if (editable && isDirty() && !saving && !saveFailure) {
                saveTimer = setTimeout(() => saveCurrentPlan(), 400);
            }
        }
        function changed() {
            hideSaveToast();
            if (saveFailureField) {
                saveFailure = saveFailedRequest ? saveRequestFailure : '';
                saveFailureField = false;
            } else if (!saveFailedRequest) saveFailure = '';
            refreshSaveState();
            scheduleSave();
        }
        function retrySave() {
            clearTimeout(saveTimer);
            saveFailure = '';
            saveFailureField = false;
            saveCurrentPlan();
        }
        saveCurrentPlan = async () => {
            if (saving || !editable || (!isDirty() && !saveFailedRequest)) { refreshSaveState(); return; }
            const sentSnapshot = snapshot();
            const values = JSON.parse(sentSnapshot);
            const sentItems = plan.items.slice();
            const invalidControl = [...form.elements].find((control) => !control.closest('.plan-settings') && control.willValidate && !control.validity.valid);
            let fieldFailure = null;
            if (manageService && dmyToIso(dateDraft) === null) { saveFailure = t('invalidDate'); fieldFailure = form.querySelector('[name="date"]'); }
            else if (manageService && !values.title) { saveFailure = t('invalidTitle'); fieldFailure = form.querySelector('[name="title"]'); }
            else if (values.items.some((item) => item.item_type !== 'song' && !item.title.trim())) {
                saveFailure = t('itemRequired');
                const index = values.items.findIndex((item) => item.item_type !== 'song' && !item.title.trim());
                fieldFailure = form.querySelector(`[data-order-index="${index}"] [data-item-title]`);
            }
            else if (invalidControl) { saveFailure = invalidControl.validationMessage; fieldFailure = invalidControl; }
            saveFailureField = !!fieldFailure;
            if (fieldFailure) WLFieldErrors.show(fieldFailure, saveFailure);
            if (saveFailure) { refreshSaveState(); return; }
            const payload = { ...(manageService ? { title: values.title, service_date: values.service_date, notes: values.notes } : {}), songs: values.songs, items: values.items, plan_revision: values.plan_revision };
            saving = true;
            refreshSaveState();
            let saved = false;
            try {
                if (plan.id) {
                    const saved = await send('PUT', { ...payload, id: plan.id });
                    if (saved.plan_revision) plan.plan_revision = Number(saved.plan_revision);
                    if (Array.isArray(saved.item_ids)) {
                        saved.item_ids.forEach((id, index) => {
                            sentItems[index].id = Number(id);
                            values.items[index].id = Number(id);
                        });
                    }
                } else plan.id = (await send('POST', payload)).id;
                values.plan_revision = Number(plan.plan_revision || 0);
                baseline = JSON.stringify(values);
                saveFailedRequest = false;
                saveRequestFailure = '';
                saved = true;
                if (!document.body.classList.contains('playing')) history.replaceState(null, '', planUrl(plan.id));
            } catch (error) { saveFailure = error.message; saveRequestFailure = error.message; saveFailedRequest = true; }
            finally {
                saving = false;
                refreshSaveState();
                if (saved && !hasPendingChanges()) showSaveToast();
                scheduleSave();
            }
        };
        root.className = 'wide';
        root.replaceChildren(h('section', { class: 'playlist card' }, form), addDialog, songDialog);
        refreshSaveState = () => {
            saveStatus.textContent = saving ? t('saving') : hasPendingChanges() ? t('unsaved') : '';
            const generalFailure = saveFailureField ? '' : saveFailure;
            saveError.textContent = generalFailure;
            songSaveError.textContent = generalFailure;
            songSaveError.classList.toggle('hidden', !generalFailure);
            retryButton.classList.toggle('hidden', !generalFailure);
            dialogRetry.classList.toggle('hidden', !generalFailure);
            songRetry.classList.toggle('hidden', !generalFailure);
            if (addDialog.open && (saving || generalFailure || !hasPendingChanges())) {
                dialogMessage.className = `message ${generalFailure ? 'error' : 'ok'} dialog-message`;
                dialogMessage.textContent = generalFailure || (saving ? t('saving') : '');
            }
            form.setAttribute('aria-busy', String(saving));
            setlist.querySelectorAll('[data-song-index] [data-action="select"]').forEach((button) => {
                const song = plan.songs[Number(button.closest('[data-song-index]').dataset.songIndex)];
                button.disabled = !plan.id || (!song?.id && hasPendingChanges());
            });
            if (songDialog.open) renderNav();
            if (playButton) playButton.disabled = hasPendingChanges();
        };
        editorView = {
            capture: () => ({
                selected: plan.songs.indexOf(currentSong), editing: setlistEditing,
                songOpen: songDialog.open,
                expanded: [...expandedItems].map((item) => plan.items.indexOf(item)).filter((index) => index >= 0),
                scrollY: window.scrollY, scrollX: window.scrollX,
                playlistScroll: root.querySelector('.playlist').scrollTop,
                message: message.textContent, messageClass: message.className,
                focusId: document.activeElement?.id,
            }),
            error: (text) => { message.className = 'message error'; message.textContent = text; },
        };
        showDetailsEditor();
        renderSetlist();
        if (view?.songOpen && currentSong) { songDialog.showModal(); loadFrame(); }
        refreshSaveState();
        if (view) {
            root.querySelector('.playlist').scrollTop = view.playlistScroll || 0;
            window.scrollTo(view.scrollX || 0, view.scrollY || 0);
            (view.focusId ? document.getElementById(view.focusId) : playButton)?.focus({ preventScroll: true });
        }
    }

    async function render() {
        renderChrome();
        const query = new URLSearchParams(location.search);
        const id = query.get('id');
        try {
            if (!orgs.length) orgs = (await call('org.php?action=orgs')).orgs;
            if (!orgs.length) { root.replaceChildren(h('p', { class: 'muted', text: t('noTeam') }), h('a', { class: 'button button-primary', href: 'team', text: t('openTeam') })); return; }
            if (!orgId) orgId = orgs.find((o) => o.id === +query.get('org'))?.id || orgs[0].id;
            if (plan) showEditor(plan, editorView?.capture?.());
            else if (id && query.get('mode') === 'play') { const { service } = await call(`services.php?id=${encodeURIComponent(id)}`); orgId = Number(service.org_id); plan = service; dateDraft = isoToDmy(service.service_date); showEditor(service); baseline = snapshot(); if (service.can_use_worship_mode) showPlay(plan); }
            else if (id) await openPlan(id);
            else await showList();
        } catch (error) { root.replaceChildren(h('p', { class: 'message error', text: error.message })); }
    }

    WL.mountUiPicker(document.getElementById('uiLangPicker'));
    WL.mountContentPicker(document.getElementById('contentLangPicker'));
    WL.onChange(() => {
        lang = WL.ui;
        if (document.body.classList.contains('playing')) {
            const index = editorView.playIndex();
            document.removeEventListener('keydown', playKeys);
            document.removeEventListener('visibilitychange', playVisible);
            renderChrome();
            showPlay(plan, index);
        } else render();
    });
    fetch('auth.php?action=me', { credentials: 'same-origin' }).then((r) => r.json()).then((me) => {
        if (!me.user) { location.href = `login?return_to=${encodeURIComponent(location.pathname + location.search + location.hash)}`; return; }
        auth.user = me.user;
        auth.csrf = me.csrf || '';
        if (me.offline) document.documentElement.dataset.offline = 'true';
        WL.init(me);
        lang = WL.ui;
        render();
    }).catch(() => { root.textContent = t('networkError'); });
})();
</script>
<script src="assets/pwa.js" defer></script>
</body>
</html>
