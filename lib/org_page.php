<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
if (is_string($_GET['invite'] ?? null) && $_GET['invite'] !== '' && !currentUser()) {
    header('Cache-Control: no-store');
    header('Location: signup?invite=' . rawurlencode($_GET['invite']), true, 302);
    exit;
}
$pageUser = requirePageUser();
require_once __DIR__ . '/header.php';
$orgPages = [
    'my' => ['file' => 'schedule.php', 'view' => 'viewMy', 'level' => 'member'],
    'services' => ['file' => 'organization_services.php', 'view' => 'viewServices', 'level' => 'viewer'],
    'planner' => ['file' => 'planner.php', 'view' => 'viewPlanner', 'level' => 'scheduler'],
    'people' => ['file' => 'people.php', 'view' => 'viewPeople', 'level' => 'admin'],
    'teams' => ['file' => 'teams.php', 'view' => 'viewTeams', 'level' => 'admin'],
    'members' => ['file' => 'access.php', 'view' => 'viewMembers', 'level' => 'admin'],
];
if (!isset($orgPage, $orgPages[$orgPage])) { http_response_code(404); exit; }
$pageOrgs = userOrgs(db(), (int) $pageUser['id']);
$pageOrgId = isset($_GET['org']) ? (int) $_GET['org'] : (int) ($pageOrgs[0]['id'] ?? 0);
$pageLevel = null;
foreach ($pageOrgs as $membership) if ((int) $membership['id'] === $pageOrgId) $pageLevel = $membership['level'];
$pageForbidden = $pageOrgId !== 0 && ($pageLevel === null || !orgLevelAtLeast($pageLevel, $orgPages[$orgPage]['level']));
if ($orgPage === 'my' && $pageLevel === 'viewer') {
    header('Location: organization_services.php?org=' . $pageOrgId, true, 302);
    exit;
}
if ($pageForbidden) http_response_code(403);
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
    <meta name="robots" content="noindex">
    <title>OpenPlanner</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Myanmar:wght@400;700&family=Noto+Sans+Thai:wght@400;500;600;700&family=Open+Sans:wght@400;600&family=Roboto:wght@400;500;600;700&family=Varela+Round&display=swap">
    <link rel="stylesheet" href="assets/header.css?v=<?= applicationVersion() ?>">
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
        main { width: 100%; max-width: 860px; flex: 1; margin: 0 auto; padding: 16px 14px 32px; }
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
        .save-state { margin: 0; color: var(--muted); font-size: 13px; }
        .team-drafts { margin-bottom: 14px; padding: 12px; border: 2px solid #a35400; border-radius: 8px; }
        .team-drafts[hidden] { display: none; }
        .team-drafts h2 { margin: 0; }
        .team-draft { outline: 2px solid #a35400; outline-offset: 4px; border-radius: 4px; }
        details.team-draft-container > summary::after { content: ' •'; color: #a35400; }
        .service-card.is-past { border-style: dashed; }
        .service-month { margin: 24px 0 12px; }
        .planner-summary { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; }
        .planner-summary button { min-height: 36px; padding: 6px 12px; border: 1px solid var(--line); border-radius: 999px; color: var(--text); background: var(--soft); font: inherit; font-size: 13px; cursor: pointer; }
        .planner-summary button[aria-pressed="true"] { border-color: var(--link); box-shadow: inset 0 0 0 1px var(--link); }
        .ui-dialog textarea { width: 100%; min-height: 90px; padding: 10px; font: inherit; }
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
        .schedule-assignment .badge.pending, .schedule-exchange-badge { color: #805500; background: #fff3cd; }
        html[data-theme="dark"] .schedule-assignment .badge.pending, html[data-theme="dark"] .schedule-exchange-badge { color: #ffe4a3; background: #594115; }
        .item { padding: 10px 0; border-bottom: 1px solid var(--line); }
        .item:last-child { border-bottom: 0; }
        .name { color: var(--ink); font-family: var(--heading-font); font-weight: 600; }
        .schedule-assignment { display: grid; grid-template-columns: 120px minmax(0, 1fr) auto; align-items: start; gap: 8px 12px; }
        .schedule-assignment-date, .schedule-assignment-details { min-width: 0; overflow-wrap: anywhere; }
        .schedule-assignment-date .name { display: block; }
        .schedule-assignment-details .row { align-items: baseline; }
        .schedule-exchange-note { font-style: italic; }
        .schedule-incoming { background: #f3f6fd; box-shadow: inset 3px 0 #91a5d2; }
        html[data-theme="dark"] .schedule-incoming { background: #202c41; box-shadow: inset 3px 0 #7892c8; }
        .schedule-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 12px; min-width: 0; }
        .schedule-actions .message:empty { display: none; }
        .schedule-response { gap: 4px; }
        .schedule-response .row { gap: 12px; }
        .schedule-action { position: relative; isolation: isolate; display: inline-flex; min-width: 0; max-width: 100%; min-height: 32px; align-items: center; justify-content: center; padding: 0 8px; border: 0; border-radius: 6px; background: transparent; font-size: 13px; font-weight: 600; text-align: left; overflow-wrap: anywhere; }
        body main .schedule-actions .schedule-action { min-height: 32px !important; }
        .schedule-action:focus-visible { outline: 2px solid var(--link); outline-offset: 2px; }
        .schedule-action:disabled { cursor: wait; opacity: .6; }
        .schedule-accept { color: #1a6035; }
        .schedule-accept::before { content: ''; position: absolute; z-index: -1; inset: 0; border-radius: 6px; background: #e2f4e7; }
        .schedule-accept:hover:not(:disabled)::before { background: #ccebd5; }
        .schedule-decline { border: 1px solid #e8b3bd; color: var(--crimson); background: #fff; }
        .schedule-decline:hover:not(:disabled) { border-color: #c76b7d; background: #fbe5e8; }
        .schedule-unavailable { padding: 5px 12px; border: 1px solid #d1d5db; color: #374151; background: #fff; font-weight: 500; }
        .schedule-unavailable:hover:not(:disabled) { border-color: #9ca3af; background: #f9fafb; }
        .schedule-withdraw:hover { text-decoration: underline; text-underline-offset: 3px; }
        .schedule-withdraw { color: var(--link); }
        html[data-theme="dark"] .schedule-accept { color: #b6efc8; }
        html[data-theme="dark"] .schedule-accept::before { background: #183d30; }
        html[data-theme="dark"] .schedule-accept:hover:not(:disabled)::before { background: #24543f; }
        html[data-theme="dark"] .schedule-decline { border-color: #a65c73; color: #ffd1da; background: #201b24; }
        html[data-theme="dark"] .schedule-decline:hover:not(:disabled) { border-color: #db91a1; background: #4a2534; }
        html[data-theme="dark"] .schedule-unavailable { border-color: var(--line); color: var(--link); background: var(--soft); }
        html[data-theme="dark"] .schedule-unavailable:hover:not(:disabled) { border-color: var(--link); color: var(--ink); background: #2b3750; }
        @media (max-width: 600px) {
            .schedule-assignment { grid-template-columns: 90px minmax(0, 1fr); }
            .schedule-actions { grid-column: 2; justify-content: flex-start; }
            .schedule-actions > .schedule-withdraw { margin-left: -8px; }
        }
        .chips { display: flex; flex-wrap: wrap; gap: 6px; }
        .chips label { display: inline-flex; align-items: center; gap: 4px; padding: 6px 10px; border: 1px solid var(--line); border-radius: 999px; font-size: 13px; }
        main.master-planner { max-width: 1380px; }
        .planner-scroll { min-width: 0; max-height: 70vh; overflow: auto; border: 1px solid var(--line); border-radius: 8px; }
        .planner-table { table-layout: fixed; border-collapse: separate; border-spacing: 0; width: 100%; }
        .planner-table th, .planner-table td { min-width: 0; padding: 6px 0; border-right: 1px solid var(--line); border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; overflow: hidden; overflow-wrap: anywhere; }
        .planner-table thead th:first-child, .planner-table tbody th[scope="row"] { width: 130px; }
        .planner-table thead th, .planner-table tbody th[scope="row"] { padding: 10px 12px; }
        .planner-table th > *, .planner-table td > * { min-width: 0; max-width: 100%; }
        .planner-table select { width: 100%; min-width: 0; max-width: 100%; padding-inline: 0; appearance: none; }
        .planner-table .badge { max-width: 100%; white-space: normal; }
        .planner-table thead th { position: sticky; top: 0; z-index: 2; background: var(--soft); }
        .planner-table tbody th[scope="row"] { position: sticky; left: 0; z-index: 1; background: var(--soft); }
        .planner-table thead th:first-child { left: 0; z-index: 3; }
        .planner-table .planner-team th { padding: 7px 10px; background: var(--soft); }
        .planner-team span { position: sticky; left: 10px; }
        .planner-table .item:first-child { padding-top: 0; }
        .planner-table .item { padding: 4px 0; }
        .planner-table .stack { min-width: 0; grid-template-columns: minmax(0, 1fr); gap: 4px; }
        .planner-table p { margin: 4px 0; }
        .planner-table .message:empty { display: none; }
        .planner-table .item .badge { margin-top: 2px; }
        .planner-table .badge.pending { color: #805500; background: #fff3cd; }
        html[data-theme="dark"] .planner-table .badge.pending { color: #ffe4a3; background: #594115; }
        .planner-conflict { margin-top: 4px; color: #92400e; font-size: 12px; line-height: 1.35; }
        html[data-theme="dark"] .planner-conflict { color: #ffe4a3; }
        .planner-exchange { margin-top: 4px; font-size: .8125rem; }
        .planner-assign > summary { display: inline-flex; align-items: center; min-height: 32px; padding: 4px 8px; border: 1px dashed var(--line); border-radius: 6px; color: var(--link); font-size: 13px; list-style: none; }
        body main .planner-assign.planner-add > summary { min-height: 28px !important; padding: 2px 6px; }
        .planner-assign > summary::-webkit-details-marker { display: none; }
        .planner-assign > summary:hover, .planner-assign[open] > summary { border-color: var(--link); background: var(--soft); }
        .planner-assign .item { border-bottom: 0; }
        .planner-table td.planner-editable:hover:not(.planner-highlight), .planner-table td.planner-editable:focus-within:not(.planner-highlight) { background: var(--soft); }
        .planner-assignment { position: relative; padding-right: 32px !important; }
        body main .planner-remove { position: absolute; top: 0; right: 0; min-width: 28px; min-height: 28px !important; padding: 0; border: 1px solid var(--line); border-radius: 6px; color: var(--link); background: var(--white, white); font-size: 20px; line-height: 1; opacity: 0; }
        .planner-editable:hover .planner-remove, .planner-remove:focus { opacity: 1; }
        .planner-remove:hover { background: var(--soft); }
        @media (hover: none), (pointer: coarse) {
            body main .planner-remove { min-width: 44px; min-height: 44px !important; opacity: 1; }
            .planner-assignment { padding-right: 48px !important; }
            body main .planner-assign.planner-add > summary { min-height: 44px !important; }
        }
        .planner-table td.planner-highlight { background: #fff7db; box-shadow: inset 0 0 0 2px #c08a20; }
        html[data-theme="dark"] .planner-table td.planner-highlight { background: #4a3a1c; box-shadow: inset 0 0 0 2px #dfb75d; }
        @media (max-width: 1199px) {
            .planner-table { table-layout: auto; }
            .planner-table th, .planner-table td { min-width: 180px; padding: 6px 10px; overflow: visible; }
            .planner-table thead th:first-child, .planner-table tbody th[scope="row"] { min-width: 130px; max-width: 130px; }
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
        main.service-editor { max-width: 1380px; }
        .service-workspace-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
        .service-workspace-header h1, .service-workspace-header p { margin: 0; }
        .service-workspace-header p { margin-top: 6px; }
        .service-workspace-columns { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; align-items: start; }
        .service-workspace-columns > * { min-width: 0; }
        .service-workspace .card { margin-bottom: 16px; }
        .service-workspace .card h2, .service-workspace .card p { margin: 0; }
        .service-back, .service-delete { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 8px; border: 0; border-radius: 6px; background: transparent; color: var(--link); font: inherit; }
        .service-delete:hover { color: #dc2626; background: rgb(220 38 38 / 8%); }
        .service-details-card { position: relative; }
        .service-details-card h2 { padding-right: 100px; }
        .service-detail-summary { display: grid; gap: 8px; margin: 12px 0 0; }
        .service-detail-summary[hidden] { display: none; }
        .service-detail-summary > div { display: grid; grid-template-columns: 90px minmax(0, 1fr); gap: 8px; }
        .service-detail-summary dt { color: var(--muted); font-size: 13px; font-weight: 600; }
        .service-detail-summary dd { margin: 0; overflow-wrap: anywhere; }
        .service-details-edit > summary { position: absolute; top: 8px; right: 8px; list-style: none; }
        .service-details-edit > summary::-webkit-details-marker { display: none; }
        .service-details-edit[open] > form { margin-top: 12px; }
        .service-detail-fields .field, .service-history-filter .field { flex: 1; min-width: 130px; }
        .service-add-help { margin: 0; }
        .service-assignment-selects { display: flex; flex-wrap: wrap; gap: 8px; }
        .service-assignment-selects select { flex: 1; min-width: min(100%, 180px); min-height: 44px; padding: 0 10px; border: 1px solid var(--line); border-radius: 6px; background: white; }
        .service-assignment-selects select[hidden] { display: none; }
        .service-workspace .message:empty { display: none; }
        .service-template-form { display: flex; flex-wrap: wrap; align-items: end; gap: 8px; }
        .service-template-form .field { flex: 1 1 0; min-width: 0; }
        .service-template-form .save-state { flex-basis: 100%; }
        @media (min-width: 1024px) { .service-workspace-columns { grid-template-columns: minmax(0, 65fr) minmax(0, 35fr); } }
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
        .position-options > .position-options-body { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; padding: 6px 0; }
        .position-options.section-details[open] > summary { margin-bottom: 0; }
        .position-options .field { display: flex; flex: 1 1 150px; align-items: center; gap: 6px; }
        .position-options .field select { width: auto; flex: 1; min-width: 90px; }
        .position-options .check { flex-basis: 100%; margin: 0; font-size: 13px; }
        .position-options .message:empty { display: none; }
        .position-options .message { flex-basis: 100%; min-height: 0; }
        .scheduling-dialog { max-height: min(85dvh, calc(100dvh - 24px)); overflow-y: auto; overscroll-behavior: contain; }
        .scheduling-dialog .availability-editor { margin: 0; padding: 0; border: 0; gap: 10px; }
        .scheduling-dialog h3, .scheduling-dialog p { margin: 0; }
        .scheduling-dialog .dialog-heading { flex-wrap: nowrap; gap: 8px; }
        .scheduling-dialog .dialog-heading h2 { min-width: 0; }
        .scheduling-dialog :is(.message, .save-state):empty { display: none; }
        .scheduling-tabs { display: flex; overflow-x: auto; border-bottom: 1px solid var(--line); margin-bottom: 14px; }
        .scheduling-tabs button { flex: 1 0 auto; min-height: 44px; padding: 8px 5px; border: 0; border-bottom: 3px solid transparent; color: var(--text); background: transparent; font-size: clamp(12px, 3.5vw, 15px); font-weight: 600; white-space: nowrap; }
        .scheduling-tabs button[aria-selected="true"] { border-color: var(--navy); color: var(--ink); }
        .unavailable-dialog { width: min(480px, calc(100% - 24px)); max-height: calc(100dvh - 24px); overflow-y: auto; }
        .unavailable-dialog .dialog-heading { margin-bottom: 12px; }
        .exchange-form, .exchange-panel { display: grid; gap: 12px; }
        .exchange-panel[hidden] { display: none; }
        .exchange-form p { margin: 0; }
        .exchange-form .message:empty { display: none; }
        .exchange-summary { padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 6px; background: #f9fafb; font-size: 14px; }
        html[data-theme="dark"] .exchange-summary { border-color: var(--line); background: var(--soft); }
        .exchange-tabs { display: flex; padding: 3px; border-radius: 7px; background: var(--soft); }
        .exchange-tabs button { flex: 1 1 0; min-width: 0; min-height: 44px; padding: 6px 4px; border: 0; border-radius: 5px; background: transparent; color: var(--text); font-size: clamp(11px, 3.2vw, 14px); font-weight: 600; white-space: nowrap; }
        .exchange-tabs button[aria-selected="true"] { background: var(--white, white); box-shadow: 0 1px 3px rgb(0 0 0 / 18%); }
        .exchange-panel .button { justify-self: start; }
        .scheduling-limits-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        .scheduling-save { justify-self: end; }
        .scheduling-help { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; }
        .scheduling-help > p { flex: 1 1 0; min-width: 0; }
        .scheduling-info[open] { flex-basis: 100%; }
        .scheduling-info > summary { display: grid; width: 44px; min-height: 44px; place-items: center; color: var(--link); cursor: pointer; list-style: none; }
        .scheduling-info > summary::-webkit-details-marker { display: none; }
        .scheduling-info-mark { display: grid; width: 20px; height: 20px; place-items: center; border: 1px solid currentColor; border-radius: 50%; font-size: 13px; font-weight: 600; }
        .scheduling-info p { margin-top: 6px; }
        .scheduling-dialog .service-availability-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 16px; }
        .service-availability-row { display: grid; grid-template-columns: minmax(0, 1fr); align-items: center; gap: 2px; padding: 3px 0; border-bottom: 1px solid var(--line); }
        .service-availability-row .message { grid-column: 1 / -1; }
        .service-availability-label { min-width: 0; overflow-wrap: anywhere; }
        .service-availability-toggle { display: flex; flex-wrap: wrap; }
        .service-availability-toggle button { position: relative; isolation: isolate; min-height: 44px; padding: 0 10px; border: 0; color: var(--link); background: transparent; font-size: 13px; }
        .service-availability-toggle button::before { content: ''; position: absolute; z-index: -1; inset: 4px 0; border: 1px solid var(--line); background: var(--white, white); }
        .service-availability-toggle button:first-child::before { border-radius: 6px 0 0 6px; }
        .service-availability-toggle button:last-child { margin-left: -1px; }
        .service-availability-toggle button:last-child::before { border-radius: 0 6px 6px 0; }
        .service-availability-toggle button:first-child[aria-pressed="true"] { color: #1a6035; }
        .service-availability-toggle button:first-child[aria-pressed="true"]::before { border-color: #80b894; background: #e2f4e7; }
        .service-availability-toggle button:last-child[aria-pressed="true"] { color: #8d2638; }
        .service-availability-toggle button:last-child[aria-pressed="true"]::before { border-color: #d8949f; background: #fbe5e8; }
        html[data-theme="dark"] .service-availability-toggle button:first-child[aria-pressed="true"] { color: #b6efc8; }
        html[data-theme="dark"] .service-availability-toggle button:first-child[aria-pressed="true"]::before { border-color: #4b8c68; background: #183d30; }
        html[data-theme="dark"] .service-availability-toggle button:last-child[aria-pressed="true"] { color: #ffd1da; }
        html[data-theme="dark"] .service-availability-toggle button:last-child[aria-pressed="true"]::before { border-color: #a65c73; background: #4a2534; }
        .blockout-fields { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; align-items: end; gap: 8px; }
        .blockout-fields .field { min-width: 0; }
        .blockout-fields .field input { min-width: 0; }
        @media (max-width: 480px) {
            .scheduling-dialog .service-availability-grid { grid-template-columns: 1fr; }
            .service-availability-toggle { justify-content: flex-start; }
            .blockout-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .blockout-fields > .row { grid-column: 1 / -1; }
        }
        .scheduling-dialog [hidden] { display: none !important; }
        @media (min-width: 700px) { main { padding-top: 28px; } }
        @media (pointer: coarse) {
            .button.small, summary { min-height: 44px; }
            body main .schedule-actions .schedule-action { min-width: 44px; }
            .schedule-action::after { content: ''; position: absolute; inset: -6px 0; }
            .schedule-decline::after, .schedule-unavailable::after { inset: -7px -1px; }
        }
    </style>
</head>
<body>
    <?php renderHeader($orgPage); ?>
    <?php if ($pageForbidden): ?>
    <main><h1>Access unavailable / ไม่มีสิทธิ์เข้าถึง</h1><p>This page requires organization access. / หน้านี้ต้องมีสิทธิ์ในองค์กร</p><a class="button" href="organization_services.php">Services / การนมัสการ</a></main>
    <?php renderSharedScripts(); return; endif; ?>
    <main id="root"></main>
<?php renderSharedScripts(); ?>
<script type="application/json" id="orgPageConfig"><?= json_encode(['page' => $orgPage, 'file' => $orgPages[$orgPage]['file'], 'level' => $orgPages[$orgPage]['level'], 'publicRegistration' => publicRegistrationEnabled()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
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
    messages.en.autoHelp = 'Fill positions in teams enabled for auto-scheduling from Highest to Lowest priority for each upcoming service. Balance service workloads first, then prefer higher skill levels, rotate positions and balance position usage. Equally suitable choices are shuffled consistently so an unchanged preview matches confirmation. Availability, conflicts and monthly limits still apply.';
    messages.th.autoHelp = 'จัดตำแหน่งในทีมที่เปิดการจัดตารางอัตโนมัติตามความสำคัญจากสูงสุดไปต่ำสุดในแต่ละการนมัสการ แบ่งจำนวนครั้งรับใช้ให้สมดุลก่อน แล้วเลือกระดับทักษะที่สูงกว่า สลับตำแหน่งและกระจายงาน ตัวเลือกที่เหมาะสมเท่ากันจะสลับลำดับแบบคงที่เพื่อให้ตัวอย่างตรงกับการยืนยันเมื่อข้อมูลไม่เปลี่ยนแปลง ยังคำนึงถึงวันว่าง เวลาซ้ำ และจำนวนครั้งรับใช้ต่อเดือน';
    Object.assign(messages.en, { teamAutoSchedule: 'Include this team in auto-scheduling', teamAutoScheduleHelp: 'Turning this off excludes the team from auto-scheduling. Manual scheduling and existing assignments are unchanged.', teamAutoScheduleMigration: 'Run migration 019_team_auto_schedule to configure auto-scheduling for teams.' });
    Object.assign(messages.th, { teamAutoSchedule: 'รวมทีมนี้ในการจัดตารางอัตโนมัติ', teamAutoScheduleHelp: 'เมื่อปิด ระบบจะไม่จัดตารางทีมนี้โดยอัตโนมัติ การจัดด้วยตนเองและเวรที่มีอยู่ยังคงเดิม', teamAutoScheduleMigration: 'รัน migration 019_team_auto_schedule เพื่อตั้งค่าการจัดตารางอัตโนมัติสำหรับทีม' });
    Object.assign(messages.en, { peopleAutoSaveHelp: 'Changes to existing people and their serving limits save automatically when you leave a field or change a position or skill.', personInvalid: 'Enter a name and a valid email address before saving.', limitsInvalid: 'Enter whole-number limits from 0 to 100, or leave them blank.', retrySave: 'Retry save' });
    Object.assign(messages.th, { peopleAutoSaveHelp: 'การแก้ไขบุคคลและจำนวนครั้งรับใช้จะบันทึกอัตโนมัติเมื่อออกจากช่องหรือเปลี่ยนตำแหน่งหรือทักษะ', personInvalid: 'กรุณาระบุชื่อและอีเมลที่ถูกต้องก่อนบันทึก', limitsInvalid: 'กรุณาระบุจำนวนเต็มตั้งแต่ 0 ถึง 100 หรือเว้นว่างไว้', retrySave: 'ลองบันทึกอีกครั้ง' });
    Object.assign(messages.en, { skillLevel: 'Skill level', skillBeginner: 'Beginner', skillIntermediate: 'Intermediate', skillAdvanced: 'Advanced', skillHelp: 'Choose a skill level for each selected position. With equal service workloads, auto-scheduling prefers Advanced, then Intermediate, then Beginner, before position rotation.', skillMigration: 'Run migration 011_position_skill_levels in Admin → System to enable position skill levels.' });
    Object.assign(messages.th, { skillLevel: 'ระดับทักษะ', skillBeginner: 'เริ่มต้น', skillIntermediate: 'ปานกลาง', skillAdvanced: 'ชำนาญ', skillHelp: 'เลือกระดับทักษะสำหรับแต่ละตำแหน่ง เมื่อจำนวนครั้งรับใช้เท่ากัน ระบบจะเลือกชำนาญ ตามด้วยปานกลาง และเริ่มต้น ก่อนพิจารณาสลับตำแหน่ง', skillMigration: 'รัน migration 011_position_skill_levels ใน ผู้ดูแล → ระบบ เพื่อเปิดใช้ระดับทักษะรายตำแหน่ง' });
    Object.assign(messages.en, { accountLinked: 'Account linked', inviteInvalid: 'This invitation is invalid, expired or already used. Ask an organization admin for a new link.', invitePerson: 'The person on this invitation no longer exists. Ask an organization admin for a new invitation.', inviteLinked: 'This person is already linked to another account. Sign in with the correct account or contact an organization admin.', inviteRoster: 'Your account is already linked to a different person in this organization. Ask an organization admin to review the roster before accepting this invitation.' });
    Object.assign(messages.en, { viewer: 'Viewer (read-only)', viewerHelp: 'Viewers can browse the song library and read charts, services, song plans and Play. They cannot import, edit, schedule, respond or change availability. General Viewer invitations do not add a roster person.', viewerMigration: 'Run migration 014_organization_viewers in Admin → System to enable the Viewer role.' });
    Object.assign(messages.th, { viewer: 'ผู้ชม (ดูอย่างเดียว)', viewerHelp: 'ผู้ชมดูคลังเพลง ชาร์ตเพลง การนมัสการ แผนเพลง และโหมดเล่นได้ แต่นำเข้า แก้ไข จัดตาราง ตอบรับ หรือเปลี่ยนวันว่างไม่ได้ คำเชิญผู้ชมทั่วไปไม่เพิ่มบุคคลในรายชื่อ', viewerMigration: 'รัน migration 014_organization_viewers ใน ผู้ดูแล → ระบบ เพื่อเปิดใช้สิทธิ์ผู้ชม' });
    Object.assign(messages.th, { accountLinked: 'เชื่อมบัญชีแล้ว', inviteInvalid: 'คำเชิญนี้ไม่ถูกต้อง หมดอายุ หรือใช้แล้ว กรุณาขอลิงก์ใหม่จากผู้ดูแลองค์กร', invitePerson: 'ไม่พบบุคคลในคำเชิญนี้แล้ว กรุณาขอคำเชิญใหม่จากผู้ดูแลองค์กร', inviteLinked: 'บุคคลนี้เชื่อมกับบัญชีอื่นแล้ว กรุณาเข้าสู่ระบบด้วยบัญชีที่ถูกต้องหรือติดต่อผู้ดูแลองค์กร', inviteRoster: 'บัญชีของคุณเชื่อมกับบุคคลอื่นในองค์กรนี้แล้ว กรุณาให้ผู้ดูแลองค์กรตรวจสอบรายชื่อก่อนรับคำเชิญ' });
    const root = document.getElementById('root');
    const pageConfig = JSON.parse(document.getElementById('orgPageConfig').textContent);
    let lang = WL.ui, orgs = [], orgId = 0, data = null, tab = pageConfig.page, editId = null;
    let plannerMonth = null;
    let plannerDraft = null;
    let plannerLeaseToken = '';
    let beforeOrgNavigation = null;
    let peopleQuery = '', peopleTeam = '';
    let serviceQuery = '', servicePeriod = 'upcoming', plannerTeam = '';
    let mySettingsOpen = false, mySettingsTab = 'availability';
    Object.assign(messages.en, { mySchedulingSettings: 'My scheduling settings' });
    Object.assign(messages.th, { mySchedulingSettings: 'การตั้งค่าตารางของฉัน' });
    Object.assign(messages.en, { availabilityCompactHelp: 'Selections save automatically; unavailable date ranges override individual service settings.', limitsCompactHelp: 'Leave blank for no limit, or enter 0 to pause auto-scheduling.', servingLimitsTab: 'Serving limits', settingsInfo: 'More information' });
    Object.assign(messages.th, { availabilityCompactHelp: 'บันทึกความพร้อมอัตโนมัติ ช่วงวันที่ไม่ว่างมีผลเหนือความพร้อมแต่ละการนมัสการ', limitsCompactHelp: 'เว้นว่างหากไม่จำกัด หรือใส่ 0 เพื่อหยุดการจัดเวรอัตโนมัติ', servingLimitsTab: 'จำนวนครั้งรับใช้', settingsInfo: 'ข้อมูลเพิ่มเติม' });
    Object.assign(messages.en, { attendance: 'Attendance', attendanceCount: 'Attendee count', saveAttendance: 'Save attendance', attendanceSaved: 'Attendance saved.', attendanceHistory: 'Correction history', noAttendanceHistory: 'No attendance corrections recorded.', attendanceUnrecorded: 'Not recorded', filter: 'Filter' });
    Object.assign(messages.th, { attendance: 'ผู้เข้าร่วม', attendanceCount: 'จำนวนผู้เข้าร่วม', saveAttendance: 'บันทึกผู้เข้าร่วม', attendanceSaved: 'บันทึกผู้เข้าร่วมแล้ว', attendanceHistory: 'ประวัติการแก้ไข', noAttendanceHistory: 'ยังไม่มีประวัติการแก้ไขผู้เข้าร่วม', attendanceUnrecorded: 'ยังไม่บันทึก', filter: 'กรอง' });
    Object.assign(messages.en, { templates: 'Templates', template: 'Template', saveAsTemplate: 'Save as template', templateName: 'Template name', createFromTemplate: 'Create from template', noTemplates: 'No saved templates.', templateSaved: 'Template saved.' });
    Object.assign(messages.th, { templates: 'แม่แบบ', template: 'แม่แบบ', saveAsTemplate: 'บันทึกเป็นแม่แบบ', templateName: 'ชื่อแม่แบบ', createFromTemplate: 'สร้างจากแม่แบบ', noTemplates: 'ยังไม่มีแม่แบบ', templateSaved: 'บันทึกแม่แบบแล้ว' });
    Object.assign(messages.en, { serviceDetailHeading: 'Service details', serviceSchedulingHelp: 'Choose an eligible person for a position.' });
    Object.assign(messages.th, { serviceDetailHeading: 'รายละเอียดการนมัสการ', serviceSchedulingHelp: 'เลือกผู้ที่มีคุณสมบัติเหมาะสมสำหรับตำแหน่ง' });
    Object.assign(messages.en, { withdrawRequest: 'Withdraw request' });
    Object.assign(messages.th, { withdrawRequest: 'ถอนคำขอ' });
    Object.assign(messages.en, { swapSubstitute: 'Swap / substitute', iAmUnavailable: "Can't make it?", unavailableHelp: 'Choose a substitute for this position or an accepted assignment to swap. The selected person must accept the request.', chooseAssignment: 'Assignment to swap', chooseSubstitute: 'Person to substitute', requestSubstitute: 'Request substitute', requestSwap: 'Request swap', chooseOwnAssignment: 'Choose your assignment', incomingRequests: 'Incoming exchange requests', outgoingRequests: 'Outgoing exchange requests', acceptSwap: 'Accept exchange', rejectSwap: 'Reject exchange', noExchangeOptions: 'No other accepted assignments are available.', noExchangeRequests: 'No exchange requests.' });
    Object.assign(messages.th, { swapSubstitute: 'สลับ / ทดแทน', iAmUnavailable: 'มาไม่ได้ใช่ไหม?', unavailableHelp: 'เลือกผู้ทดแทนสำหรับตำแหน่งนี้ หรือเลือกเวรที่ได้รับตอบรับเพื่อแลกเปลี่ยน บุคคลที่เลือกต้องตอบรับคำขอ', chooseAssignment: 'เวรที่ต้องการแลก', chooseSubstitute: 'ผู้ทดแทน', requestSubstitute: 'ขอผู้รับใช้แทน', requestSwap: 'ขอแลกเวร', chooseOwnAssignment: 'เลือกเวรของคุณ', incomingRequests: 'คำขอสลับ/ทดแทนเข้ามา', outgoingRequests: 'คำขอสลับ/ทดแทนที่ส่งไป', acceptSwap: 'ตอบรับการสลับ', rejectSwap: 'ปฏิเสธการสลับ', noExchangeOptions: 'ไม่มีเวรที่ได้รับตอบรับจากผู้อื่นให้เลือก', noExchangeRequests: 'ไม่มีคำขอสลับหรือทดแทน' });
    Object.assign(messages.en, { pendingSwap: 'Pending swap', pendingSubstitute: 'Pending substitute', pendingExchanges: 'Pending requests', swapRequestBadge: 'Swap request', substituteRequestBadge: 'Substitute request', plannerSwapWith: 'With {name}: {service}', plannerSubstituteWith: 'Waiting for {name} to cover' });
    Object.assign(messages.th, { pendingSwap: 'รอการแลกเวร', pendingSubstitute: 'รอผู้ทดแทน', pendingExchanges: 'คำขอที่รอตอบ', swapRequestBadge: 'คำขอแลกเวร', substituteRequestBadge: 'คำขอรับใช้แทน', plannerSwapWith: 'แลกกับ {name}: {service}', plannerSubstituteWith: 'รอ {name} รับใช้แทน' });
    Object.assign(messages.en, { exchangeHelp: 'To request a swap or substitute, select “Can’t make it?” on an accepted assignment. Your schedule changes only after the other person accepts.', exchangeEmpty: 'No pending requests.', exchangeIncomingSwap: '{name} asks to swap assignments with you', exchangeIncomingSub: '{name} asks you to cover their assignment', exchangeOutgoingSwap: 'Waiting for {name} to accept your swap request', exchangeOutgoingSub: 'Waiting for {name} to cover your assignment', exchangeCover: 'Assignment needing cover', exchangeYouTake: 'You would take', exchangeTheyTake: 'They would take', acceptRequest: 'Accept request', declineRequest: 'Decline request' });
    Object.assign(messages.th, { exchangeHelp: 'หากต้องการแลกเวรหรือหาผู้ทดแทน ให้เลือก “มาไม่ได้ใช่ไหม?” ในเวรที่ตอบรับแล้ว ตารางจะเปลี่ยนเมื่ออีกฝ่ายตอบรับเท่านั้น', exchangeEmpty: 'ไม่มีคำขอที่รอตอบ', exchangeIncomingSwap: '{name} ขอแลกเวรกับคุณ', exchangeIncomingSub: '{name} ขอให้คุณรับใช้แทน', exchangeOutgoingSwap: 'กำลังรอ {name} ตอบรับคำขอแลกเวรของคุณ', exchangeOutgoingSub: 'กำลังรอ {name} ตอบรับคำขอรับใช้แทน', exchangeCover: 'เวรที่ต้องการผู้ทดแทน', exchangeYouTake: 'คุณจะรับเวร', exchangeTheyTake: 'อีกฝ่ายจะรับเวร', acceptRequest: 'ตอบรับคำขอ', declineRequest: 'ปฏิเสธคำขอ' });
    Object.assign(messages.en, { substituteHelp: 'Ask someone to cover this shift for you', swapHelp: "Exchange this shift for another volunteer's upcoming shift", noSubstituteOptions: 'No eligible substitutes are available.', noExchangeOptions: 'No other accepted shifts are available to swap', findSubstitute: 'Find a substitute', swapShifts: 'Swap shifts', substituteVolunteer: 'Substitute volunteer', selectVolunteer: 'Select a volunteer...' });
    Object.assign(messages.th, { substituteHelp: 'ขอให้ผู้อื่นรับใช้แทนในเวรนี้', swapHelp: 'แลกเวรนี้กับเวรที่กำลังจะมาถึงของผู้รับใช้คนอื่น', noSubstituteOptions: 'ไม่มีผู้ทดแทนที่มีคุณสมบัติให้เลือก', noExchangeOptions: 'ไม่มีเวรที่ตอบรับแล้วให้แลก', findSubstitute: 'หาผู้รับใช้แทน', swapShifts: 'แลกเวร', substituteVolunteer: 'ผู้รับใช้แทน', selectVolunteer: 'เลือกผู้รับใช้...' });
    Object.assign(messages.en, { selectVolunteerError: 'Please select a volunteer before submitting.', chooseAssignmentError: 'Please select a shift before submitting.' });
    Object.assign(messages.th, { selectVolunteerError: 'กรุณาเลือกผู้รับใช้ก่อนส่งคำขอ', chooseAssignmentError: 'กรุณาเลือกเวรก่อนส่งคำขอ' });
    Object.assign(messages.en, { unsaved: 'Unsaved changes', saving: 'Saving…', discardChanges: 'Discard your unsaved changes?', autoSaved: 'Changes save automatically.', copyLink: 'Copy link', copied: 'Link copied.', copyFailed: 'Could not copy. Select the link and copy it manually.', declineHelp: 'Declining tells your planner that you cannot serve. Your note is optional.', searchServices: 'Search title or date', allServices: 'All services', upcomingServices: 'Upcoming', pastServices: 'Past', noServiceMatch: 'No matching services.', openSlots: 'Open slots', pendingResponses: 'Pending responses', conflicts: 'Assignments with conflicts', viewServices: 'View services', rosterHelp: 'Ask an organization admin to add or link your roster entry. You can still view services.', noServicesHelp: 'No services yet. An organization admin can add the first service.', noPositionsHelp: 'Add a team and positions in Settings > Teams to start planning.' });
    Object.assign(messages.th, { unsaved: 'มีการแก้ไขที่ยังไม่บันทึก', saving: 'กำลังบันทึก…', discardChanges: 'ละทิ้งการแก้ไขที่ยังไม่บันทึกหรือไม่?', autoSaved: 'บันทึกการเปลี่ยนแปลงอัตโนมัติ', copyLink: 'คัดลอกลิงก์', copied: 'คัดลอกลิงก์แล้ว', copyFailed: 'คัดลอกไม่สำเร็จ กรุณาเลือกลิงก์แล้วคัดลอกด้วยตนเอง', declineHelp: 'การปฏิเสธจะแจ้งผู้วางแผนว่าคุณรับใช้ไม่ได้ ระบุเหตุผลได้หากต้องการ', searchServices: 'ค้นหาชื่อหรือวันที่', allServices: 'ทุกการนมัสการ', upcomingServices: 'กำลังจะมาถึง', pastServices: 'ที่ผ่านมาแล้ว', noServiceMatch: 'ไม่พบการนมัสการที่ตรงกัน', openSlots: 'ตำแหน่งที่ยังว่าง', pendingResponses: 'รอการตอบรับ', conflicts: 'เวรที่มีข้อขัดแย้ง', viewServices: 'ดูการนมัสการ', rosterHelp: 'ขอให้ผู้ดูแลองค์กรเพิ่มหรือเชื่อมโยงชื่อของคุณ คุณยังดูการนมัสการได้', noServicesHelp: 'ยังไม่มีการนมัสการ ผู้ดูแลองค์กรเพิ่มการนมัสการแรกได้', noPositionsHelp: 'เพิ่มทีมและตำแหน่งใน การตั้งค่า > ทีม เพื่อเริ่มวางแผน' });
    Object.assign(messages.en, { accessUnavailable: 'This page requires organization access. Ask an organization admin if you need additional permissions.', memberRoleHelp: 'Members can respond to their own assignments and manage their availability.', adminRoleHelp: 'Admins manage people, teams, services, song plans and organization access.', ownerRoleHelp: 'Owners have admin access and can also manage organization ownership.', plannerFilterHelp: 'The team filter changes the chart and totals only. Auto-schedule still previews all teams you are allowed to plan.' });
    Object.assign(messages.th, { accessUnavailable: 'หน้านี้ต้องมีสิทธิ์ในองค์กร ขอสิทธิ์เพิ่มเติมจากผู้ดูแลองค์กร', memberRoleHelp: 'สมาชิกตอบรับเวรและจัดการวันว่างของตนเองได้', adminRoleHelp: 'ผู้ดูแลจัดการบุคคล ทีม การนมัสการ แผนเพลง และสิทธิ์ในองค์กร', ownerRoleHelp: 'เจ้าของมีสิทธิ์ผู้ดูแลและจัดการสิทธิ์เจ้าขององค์กรได้', plannerFilterHelp: 'ตัวกรองทีมเปลี่ยนเฉพาะตารางและยอดรวม การจัดเวรอัตโนมัติยังแสดงตัวอย่างทุกทีมที่คุณมีสิทธิ์วางแผน' });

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
            else if (key === 'onsubmit' && tag === 'form') node.addEventListener('submit', async (event) => {
                if (node.dataset.saving === 'true') { event.preventDefault(); return; }
                node.dataset.saving = 'true';
                delete node.dataset.saveConfirmed;
                updateTeamDrafts();
                const submittedSnapshot = formSnapshot(node);
                const buttons = [...node.querySelectorAll('button[type="submit"], button:not([type])')];
                const disabled = buttons.map((button) => button.disabled);
                buttons.forEach((button) => { button.disabled = true; });
                const state = node.querySelector(':scope > .save-state');
                if (state) state.textContent = t('saving');
                try {
                    node.querySelector(':scope > .message.error')?.replaceChildren();
                    const result = await value(event);
                    if (result !== false && ![...node.querySelectorAll('.message.error')].some((item) => item.textContent)) {
                        node.dataset.baseline = submittedSnapshot;
                        if (state) state.textContent = isDirty(node) ? t('unsaved') : '';
                        if (node.dataset.saveConfirmed === 'true' && !isDirty(node)) WLSaveToast.show(t('saved'));
                    } else if (state) state.textContent = isDirty(node) ? t('unsaved') : '';
                } catch (error) {
                    let errorBox = node.querySelector(':scope > .message.error');
                    if (!errorBox) { errorBox = h('p', { class: 'message error', role: 'alert' }); node.append(errorBox); }
                    errorBox.textContent = error.message;
                    if (state) state.textContent = isDirty(node) ? t('unsaved') : '';
                } finally {
                    delete node.dataset.saving;
                    delete node.dataset.saveConfirmed;
                    buttons.forEach((button, index) => { button.disabled = disabled[index]; });
                    updateTeamDrafts();
                }
            });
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
        try { response = await fetch(path, { credentials: 'same-origin', ...options, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': auth.csrf, ...(plannerLeaseToken ? { 'X-Planner-Token': plannerLeaseToken } : {}) } }); }
        catch (error) { throw new Error(t('networkError')); }
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            const inviteError = { invite: 'inviteInvalid', invite_person: 'invitePerson', invite_linked: 'inviteLinked', invite_roster: 'inviteRoster' }[result.code];
            const e = new Error(inviteError ? t(inviteError) : result.error || t('requestFailed')); e.status = response.status; e.code = result.code; throw e;
        }
        return result;
    }
    const get = (action, extra = '') => call(`org.php?action=${action}&org=${orgId}${extra}`);
    const post = async (action, body = {}, form = null) => {
        const submittedSnapshot = form ? formSnapshot(form) : null;
        const result = await call(`org.php?action=${action}`, { method: 'POST', body: JSON.stringify({ org: orgId, ...body }) });
        if (form) {
            form.dataset.saveConfirmed = 'true';
            form.dataset.baseline = submittedSnapshot;
            const state = form.querySelector(':scope > .save-state');
            if (state) state.textContent = isDirty(form) ? t('unsaved') : '';
        }
        return result;
    };
    const atLeast = (need) => ['viewer', 'member', 'song_plan', 'scheduler', 'admin', 'owner'].indexOf(data?.level) >= ['viewer', 'member', 'song_plan', 'scheduler', 'admin', 'owner'].indexOf(need);
    const canPlanTeam = (teamId) => atLeast('admin') || (data?.planner_team_ids || []).includes(teamId);
    const disabledTeamLeader = (position) => {
        const team = data.teams.find((item) => item.id === position.team_id);
        return !!team && team.leader_position_id === position.id && !team.leader_enabled;
    };
    function teamPositions(team, byPriority = false) {
        return data.positions.filter((position) => position.team_id === team.id).sort((a, b) =>
            Number(b.id === team.leader_position_id) - Number(a.id === team.leader_position_id)
            || (byPriority ? b.priority - a.priority : 0)
            || a.name.localeCompare(b.name, lang) || a.id - b.id);
    }
    function pairState(service, positionId) {
        const group = (data.position_pair_groups || []).find((g) => g.pairs.some((pair) => pair.includes(positionId)));
        if (!group) return null;
        const assigned = new Set(service.assignments.filter((a) => a.status !== 'declined').map((a) => a.position_id));
        const active = group.pairs.map((pair, index) => pair.some((id) => assigned.has(id)) ? index : -1).filter((index) => index >= 0);
        const index = group.pairs.findIndex((pair) => pair.includes(positionId));
        const selected = active.length === 1 ? group.pairs[active[0]] : [];
        const first = service.assignments.filter((a) => a.status !== 'declined' && a.position_id === selected[0]);
        const second = service.assignments.filter((a) => a.status !== 'declined' && a.position_id === selected[1]);
        const conflict = active.length > 1 || first.length > 1 || second.length > 1 || first.some((a) => second.some((b) => a.person_id === b.person_id));
        const partner = group.pairs[index].find((id) => id !== positionId);
        const partnerPeople = service.assignments.filter((a) => a.status !== 'declined' && a.position_id === partner).map((a) => a.person_id);
        return { blocked: active.length > 0 && !active.includes(index), conflict, partnerPeople,
            incomplete: active.length === 1 && active[0] === index && group.pairs[index].some((id) => !assigned.has(id)), group, active };
    }
    let fieldId = 0;
    const field = (label, input) => {
        if (!input.id) input.id = `org-field-${++fieldId}`;
        return h('div', { class: 'field' }, h('label', { for: input.id, text: label }), input);
    };
    const dmyToIso = (v) => { const m = String(v || '').trim().match(/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/); if (!m) return ''; const iso = `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}`; const d = new Date(iso + 'T00:00:00Z'); return d.getUTCDate() === Number(m[1]) && d.getUTCMonth() + 1 === Number(m[2]) ? iso : ''; };
    const dateInput = (props = {}) => h('input', { type: 'text', inputmode: 'numeric', placeholder: 'dd/mm/yyyy', maxlength: 10, ...props });
    const fmtDate = (d, tm) => [String(d || '').replace(/^(\d{4})-(\d{2})-(\d{2})$/, '$3/$2/$1'), String(tm || '').slice(0, 5)].filter(Boolean).join(' ');
    const scheduleDateParts = (dateValue, time) => {
        const date = dateValue ? new Date(`${dateValue}T00:00:00Z`) : null;
        const locale = lang === 'th' ? 'th-TH-u-ca-gregory' : 'en-US';
        const dateText = date ? date.toLocaleDateString(locale, {
            month: 'short', day: 'numeric', ...(date.getUTCFullYear() !== new Date().getFullYear() ? { year: 'numeric' } : {}), timeZone: 'UTC',
        }) : t('undated');
        const dayTime = [date ? date.toLocaleDateString(locale, { weekday: 'short', timeZone: 'UTC' }) : '', String(time || '').slice(0, 5)].filter(Boolean).join(' · ');
        return [dateText, dayTime].filter(Boolean);
    };
    const msg = h('p', { class: 'message', role: 'status' });
    const say = (text, ok) => {
        if (ok && [t('saved'), t('attendanceSaved'), t('templateSaved'), t('autoDone')].includes(text)) {
            msg.textContent = '';
            WLSaveToast.show(text);
        } else { msg.textContent = text; msg.className = 'message ' + (ok ? 'ok' : 'error'); }
    };
    const act = (fn) => async (event) => {
        const form = event?.currentTarget?.closest('form');
        const row = event?.currentTarget?.closest('.item, .card');
        try { return await fn(event); }
        catch (error) {
            if (form) {
                let box = form.querySelector(':scope > .message.error');
                if (!box) { box = h('p', { class: 'message error', role: 'alert' }); form.append(box); }
                box.textContent = error.message;
            } else if (row) {
                let box = row.querySelector(':scope > .action-error');
                if (!box) { box = h('p', { class: 'message error action-error', role: 'alert' }); row.append(box); }
                box.textContent = error.message;
            } else say(error.message);
            return false;
        }
    };
    const trackedControls = new WeakMap();
    const formControls = (form) => trackedControls.get(form) || [...form.querySelectorAll('input:not([readonly]):not(.dp-native), select, textarea')];
    const formSnapshot = (form) => JSON.stringify(formControls(form).map((input) => input.type === 'checkbox' || input.type === 'radio' ? input.checked : input.value));
    const isDirty = (form) => form.dataset.edited === 'true' && form.dataset.baseline !== undefined && (form.dataset.saveFailed === 'true' || form.dataset.baseline !== formSnapshot(form));
    const hasDirty = () => !!plannerDraft || peopleSaves.size > 0 || [...root.querySelectorAll('form')].some(isDirty);
    const canLeave = () => !hasDirty() || confirm(t('discardChanges'));
    const canLeaveOtherForm = (current) => (!peopleSaves.size && ![...root.querySelectorAll('form')].some((form) => form !== current && isDirty(form))) || confirm(t('discardChanges'));
    function updateTeamDrafts() {
        const notice = root.querySelector('[data-team-drafts]');
        if (!notice) return;
        const forms = [...root.querySelectorAll('form[data-team-draft-label]')];
        root.querySelectorAll('.team-draft, .team-draft-container').forEach((node) => node.classList.remove('team-draft', 'team-draft-container'));
        const dirty = forms.filter(isDirty);
        notice.hidden = !dirty.length;
        const list = notice.querySelector('[data-team-draft-list]');
        list.replaceChildren(...dirty.map((form) => {
            form.classList.add('team-draft');
            for (let parent = form.parentElement; parent && parent !== root; parent = parent.parentElement) {
                if (parent.tagName === 'DETAILS') parent.classList.add('team-draft-container');
            }
            const submit = form.querySelector('button[type="submit"], button:not([type])');
            return h('div', { class: 'row between' },
                h('span', { text: form.dataset.teamDraftLabel }),
                h('button', { type: 'button', class: 'button small', text: form.dataset.saving === 'true' ? t('saving') : t('save'),
                    disabled: !submit || submit.disabled || form.dataset.saving === 'true',
                    onclick: () => {
                        for (let parent = form.parentElement; parent && parent !== root; parent = parent.parentElement) {
                            if (parent.tagName === 'DETAILS') parent.open = true;
                        }
                        form.scrollIntoView({ block: 'center', behavior: 'smooth' });
                        form.requestSubmit(submit);
                    } }));
        }));
    }
    function prepareForms(scope) {
        for (const form of scope.querySelectorAll('form')) {
            if (form.dataset.baseline !== undefined) continue;
            trackedControls.set(form, formControls(form));
            form.dataset.baseline = formSnapshot(form);
            const state = h('p', { class: 'save-state', role: 'status', 'aria-live': 'polite' });
            form.append(state);
            const update = (event) => {
                if (formControls(form).includes(event.target)) form.dataset.edited = 'true';
                state.textContent = isDirty(form) ? t('unsaved') : '';
                form.querySelector(':scope > .message.error')?.replaceChildren();
                updateTeamDrafts();
            };
            form.addEventListener('input', update);
            form.addEventListener('change', update);
        }
    }
    let allowUnload = false;
    window.addEventListener('pageshow', () => { allowUnload = false; });
    window.addEventListener('beforeunload', (event) => { if (!allowUnload && hasDirty()) { event.preventDefault(); event.returnValue = ''; } });
    window.addEventListener('wl-before-update', (event) => { if (hasDirty()) event.preventDefault(); });
    document.addEventListener('click', async (event) => {
        const link = event.target.closest('a[href]');
        if (link && !event.defaultPrevented && !link.target && !link.hasAttribute('download') && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && event.button === 0) {
            if (!canLeave()) event.preventDefault();
            else {
                allowUnload = true;
                const target = new URL(link.href, location.href);
                if (beforeOrgNavigation && ['http:', 'https:'].includes(target.protocol) && (target.origin !== location.origin || target.pathname !== location.pathname || target.search !== location.search)) {
                    event.preventDefault();
                    try { await beforeOrgNavigation(); location.href = target.href; }
                    catch (error) { allowUnload = false; say(error.message); }
                }
            }
        }
    });
    function showDialog(title, content, dialogClass = '') {
        const previousFocus = document.activeElement;
        const dialog = h('dialog', { class: `ui-dialog ${dialogClass}`, 'aria-labelledby': 'teamDialogTitle' },
            h('div', { class: 'row between dialog-heading' }, h('h2', { id: 'teamDialogTitle', text: title }),
                h('button', { class: 'wl-dialog-close', type: 'button', 'aria-label': t('close'), text: '×', onclick: () => dialog.close() })), content);
        dialog.addEventListener('close', () => { dialog.remove(); if (previousFocus?.isConnected) previousFocus.focus(); });
        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') { event.preventDefault(); dialog.close(); }
        });
        root.append(dialog);
        prepareForms(dialog);
        dialog.showModal();
        return dialog;
    }
    const inlineAction = (fn) => async (event) => {
        const control = event.currentTarget;
        const parent = control.closest('td, .field, label') || control.parentElement;
        let state = parent.querySelector('.action-state');
        if (!state) { state = h('p', { class: 'message action-state', role: 'status' }); parent.append(state); }
        state.className = 'message action-state'; state.textContent = t('saving');
        try { await fn(event); state.textContent = ''; WLSaveToast.show(t('saved')); }
        catch (error) { state.className = 'message error action-state'; state.textContent = error.message; }
    };
    function inviteDialog(person = null) {
        const levels = person ? ['member'] : [...(data.viewers_ready ? ['viewer'] : []), 'member', ...(data.song_planners_ready ? ['song_plan'] : []), 'admin', ...(data.level === 'owner' ? ['owner'] : [])];
        const level = h('select', { 'aria-label': t('level'), onchange: () => { description.textContent = roleDescription(level.value); result.hidden = true; } },
            levels.map((value) => h('option', { value, text: t(value), selected: value === 'member' })));
        const roleDescription = (value) => t(({ viewer: 'viewerHelp', song_plan: 'songPlannerHelp', member: 'memberRoleHelp', admin: 'adminRoleHelp', owner: 'ownerRoleHelp' })[value]);
        const description = h('p', { class: 'muted', text: roleDescription('member') });
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const link = h('input', { readonly: true, 'aria-label': t('copy'), onclick: (event) => event.target.select() });
        const copied = h('p', { class: 'message', role: 'status' });
        const copy = h('button', { type: 'button', class: 'button', text: t('copyLink'), onclick: async () => {
            copied.textContent = '';
            try {
                if (!navigator.clipboard?.writeText) throw new Error(t('copyFailed'));
                await navigator.clipboard.writeText(link.value);
                copied.className = 'message ok'; copied.textContent = t('copied');
            } catch {
                link.focus(); link.select(); copied.className = 'message error'; copied.textContent = t('copyFailed');
            }
        } });
        const result = h('div', { class: 'stack', hidden: true }, h('p', { text: t('invitationReady') }), field(t('copy'), link), copy, copied);
        const form = h('form', { class: 'stack', onsubmit: async (event) => {
            event.preventDefault(); errorBox.textContent = ''; result.hidden = true;
            try {
                const r = await post('invite_create', { level: level.value, ...(person ? { person_id: person.id } : {}) }, event.currentTarget);
                link.value = r.url; result.hidden = false; copied.textContent = ''; link.focus(); link.select();
            } catch (error) { errorBox.textContent = error.message; return false; }
        } }, person ? h('p', { class: 'name', text: person.name }) : field(t('level'), level), description,
            person ? null : h('p', { class: 'muted', text: t('plannerInviteHelp') }),
            h('button', { class: 'button button-primary', type: 'submit', text: t('invite') }), errorBox, result);
        showDialog(t('invite'), form);
    }
    let displayedView = '', displayedUrl = location.href;
    function writeRoute(replace = false) {
        const url = new URL(location.href);
        url.searchParams.set('org', orgId);
        url.searchParams.delete('tab'); url.searchParams.delete('section');
        if (tab === 'planner' && plannerMonth) url.searchParams.set('month', plannerMonth); else url.searchParams.delete('month');
        url.searchParams.delete('service');
        url.hash = editId === null ? '' : `service-${editId}`;
        history[replace ? 'replaceState' : 'pushState'](null, '', url.pathname + url.search + url.hash);
        displayedUrl = location.href;
    }
    function readRoute() {
        const query = new URLSearchParams(location.search);
        const requestedOrg = +query.get('org');
        if (orgs.some((org) => org.id === requestedOrg)) orgId = requestedOrg;
        tab = pageConfig.page;
        plannerMonth = /^[1-9]\d{3}-(0[1-9]|1[0-2])$/.test(query.get('month') || '') ? query.get('month') : null;
        const service = location.hash.match(/^#service-(\d+|new)$/);
        editId = service ? (service[1] === 'new' ? 'new' : +service[1]) : null;
    }
    function disclosureKey(node) {
        if (node.dataset.disclosureKey) return node.dataset.disclosureKey;
        const owner = node.closest('[data-person-id], [data-team-id], [data-service-id]');
        const prefix = owner ? `${owner.dataset.personId ? 'person' : owner.dataset.teamId ? 'team' : 'service'}-${owner.dataset.personId || owner.dataset.teamId || owner.dataset.serviceId}` : 'root';
        return `${prefix}-${owner === node ? 'self' : [...(owner || root).querySelectorAll('details')].indexOf(node)}`;
    }

    Object.assign(messages.en, { noOrg: 'You are not in an organization yet. Join using an invitation link, or create an organization with this account.', createHelp: 'Use this account in multiple organizations. You own organizations you create; each organization has its own members, roles and schedules.', switchOrg: 'Switch organization', discardOrg: 'Switch organization and discard any unsaved changes?', createdOrg: 'Organization created.' });
    Object.assign(messages.th, { noOrg: 'คุณยังไม่ได้อยู่ในองค์กร เข้าร่วมผ่านลิงก์เชิญหรือสร้างองค์กรด้วยบัญชีนี้', createHelp: 'ใช้บัญชีเดียวกับหลายองค์กรได้ คุณเป็นเจ้าขององค์กรที่สร้าง แต่ละองค์กรมีสมาชิก สิทธิ์ และตารางแยกกัน', switchOrg: 'เปลี่ยนองค์กร', discardOrg: 'เปลี่ยนองค์กรและละทิ้งการแก้ไขที่ยังไม่บันทึกหรือไม่?', createdOrg: 'สร้างองค์กรแล้ว' });
    if (!pageConfig.publicRegistration) {
        messages.en.noOrg = 'You are not in an organization yet. Ask your church for an invitation link.';
        messages.th.noOrg = 'คุณยังไม่ได้อยู่ในองค์กร กรุณาขอลิงก์เชิญจากคริสตจักรของคุณ';
    }
    Object.assign(messages.en, { priority: 'Priority', priorityHighest: 'Highest', priorityHigh: 'High', priorityNormal: 'Normal', priorityLow: 'Low', priorityLowest: 'Lowest', priorityHelp: 'Auto-scheduling fills higher priority positions first. Within each priority, scarce skills and fair workload still apply.', priorityMigration: 'Run migration 004_five_level_priority in Admin → System to enable five priority levels.' });
    Object.assign(messages.en, { teamLeaderEnabled: 'Use team leader position', teamLeaderDisabled: 'Team leader position disabled', teamLeaderEnabledHelp: 'When disabled, no new leader assignments are scheduled. Existing assignments, skills and settings are kept for re-enabling. Remove the leader from any alternative pair before disabling.', optionalLeaderMigration: 'Run migration 018_optional_team_leaders to enable the team leader switch.' });
    Object.assign(messages.th, { teamLeaderEnabled: 'ใช้ตำแหน่งหัวหน้าทีม', teamLeaderDisabled: 'ปิดตำแหน่งหัวหน้าทีม', teamLeaderEnabledHelp: 'เมื่อปิดจะไม่มอบหมายหัวหน้าทีมใหม่ แต่ยังเก็บเวร ทักษะ และการตั้งค่าที่มีไว้เพื่อเปิดใช้อีกครั้ง หากตำแหน่งนี้อยู่ในคู่ทางเลือก ให้ลบออกจากคู่ก่อนปิด', optionalLeaderMigration: 'รัน migration 018_optional_team_leaders เพื่อเปิดใช้สวิตช์หัวหน้าทีม' });
    Object.assign(messages.en, { leaderName: 'Team leader position name', leaderNameHelp: 'Changing the name does not change leader scheduling rules or existing assignments.' });
    Object.assign(messages.th, { leaderName: 'ชื่อตำแหน่งหัวหน้าทีม', leaderNameHelp: 'การเปลี่ยนชื่อไม่เปลี่ยนกฎการจัดตารางหัวหน้าทีมหรือเวรที่มีอยู่' });
    Object.assign(messages.en, { pairGroups: 'Alternative position pairs', pairHelp: 'Choose four different positions in this team, each needing one person. Position 1 in each pair shares a planner row, as does position 2. Use names such as MC (EN) and MC (TH) to show a common row name. Only one pair of different people can serve at a service. Auto-scheduling fills a complete pair; manual scheduling can temporarily leave a pair incomplete.', pairFirstA: 'First pair: position 1', pairFirstB: 'First pair: position 2', pairSecondA: 'Second pair: position 1', pairSecondB: 'Second pair: position 2', pairSave: 'Save pairs', pairRemove: 'Remove pairs', pairChoose: 'Choose a position', pairIncomplete: 'Paired position is not assigned', pairConflict: 'Conflicting pair assignments; choose one pair with one different person per position.', pairInactive: 'Other pair selected', pairMigration: 'Run migration 017_position_pair_groups to enable alternative position pairs.' });
    Object.assign(messages.th, { pairGroups: 'คู่ตำแหน่งทางเลือก', pairHelp: 'เลือกสี่ตำแหน่งที่ต่างกันในทีมนี้ โดยแต่ละตำแหน่งต้องการหนึ่งคน ตำแหน่ง 1 ของทั้งสองคู่จะแสดงในแถวเดียวกันในตาราง เช่นเดียวกับตำแหน่ง 2 ใช้ชื่อเช่น MC (EN) และ MC (TH) เพื่อแสดงชื่อแถวร่วมกัน แต่ละการนมัสการใช้ได้เพียงหนึ่งคู่และต้องเป็นคนละคน ระบบจัดเวรอัตโนมัติจะจัดให้ครบคู่ ส่วนการจัดด้วยตนเองอาจยังไม่ครบคู่ชั่วคราว', pairFirstA: 'คู่แรก: ตำแหน่ง 1', pairFirstB: 'คู่แรก: ตำแหน่ง 2', pairSecondA: 'คู่ที่สอง: ตำแหน่ง 1', pairSecondB: 'คู่ที่สอง: ตำแหน่ง 2', pairSave: 'บันทึกคู่', pairRemove: 'ลบคู่', pairChoose: 'เลือกตำแหน่ง', pairIncomplete: 'ยังไม่ได้มอบหมายตำแหน่งคู่', pairConflict: 'การมอบหมายคู่ขัดแย้งกัน กรุณาเลือกหนึ่งคู่และใช้คนละคนในแต่ละตำแหน่ง', pairInactive: 'เลือกอีกคู่แล้ว', pairMigration: 'รัน migration 017_position_pair_groups เพื่อเปิดใช้คู่ตำแหน่งทางเลือก' });
    Object.assign(messages.en, { pairUnavailable: 'No complete eligible pair is available' });
    Object.assign(messages.th, { pairUnavailable: 'ไม่มีคู่ที่มีคุณสมบัติครบและพร้อมรับใช้' });
    Object.assign(messages.th, { priority: 'ความสำคัญ', priorityHighest: 'สูงสุด', priorityHigh: 'สูง', priorityNormal: 'ปกติ', priorityLow: 'ต่ำ', priorityLowest: 'ต่ำสุด', priorityHelp: 'จัดเวรอัตโนมัติให้ตำแหน่งความสำคัญสูงกว่าก่อน ในแต่ละระดับยังคำนึงถึงทักษะที่หายากและการแบ่งงานอย่างเป็นธรรม', priorityMigration: 'รัน migration 004_five_level_priority ใน ผู้ดูแล → ระบบ เพื่อเปิดใช้ความสำคัญห้าระดับ' });
    Object.assign(messages.en, { positionHeader: 'Position', peopleNeeded: 'People needed', actions: 'Actions' });
    Object.assign(messages.th, { positionHeader: 'ตำแหน่ง', peopleNeeded: 'จำนวนคนที่ต้องการ', actions: 'การดำเนินการ' });
    Object.assign(messages.en, { orderPositionHelp: 'Show this position’s scheduled people on every item of the selected type in the service order.', orderPositionSermon: 'Show on sermons', orderPositionAnnouncement: 'Show on announcements', orderPositionMigration: 'Run migration 030_service_order_positions to link scheduled positions to the service order.' });
    Object.assign(messages.th, { orderPositionHelp: 'แสดงผู้ที่ได้รับมอบหมายตำแหน่งนี้ในทุกรายการประเภทที่เลือกในลำดับการนมัสการ', orderPositionSermon: 'แสดงในคำเทศนา', orderPositionAnnouncement: 'แสดงในประกาศ', orderPositionMigration: 'รัน migration 030_service_order_positions เพื่อเชื่อมตำแหน่งที่จัดเวรกับลำดับการนมัสการ' });
    Object.assign(messages.en, { previousMonth: 'Previous month', nextMonth: 'Next month', currentMonth: 'Current month' });
    Object.assign(messages.th, { previousMonth: 'เดือนก่อนหน้า', nextMonth: 'เดือนถัดไป', currentMonth: 'เดือนปัจจุบัน' });
    Object.assign(messages.en, { servingLimits: 'Monthly serving limits', totalServing: 'Total services per month', noLimit: 'No limit', servingLimitsHelp: 'Count each service once overall and once per team, even with multiple positions. Blank means no limit; 0 means do not auto-schedule. Limits apply within this organization and do not remove existing assignments. Manual scheduling remains available. A person with limits is not auto-scheduled for undated services.', limitsMigration: 'Monthly serving limits require migration 002_serving_limits. Ask a site admin to run migrations in Admin → System.' });
    Object.assign(messages.th, { servingLimits: 'จำนวนครั้งรับใช้ต่อเดือน', totalServing: 'จำนวนการนมัสการรวมต่อเดือน', noLimit: 'ไม่จำกัด', servingLimitsHelp: 'นับแต่ละการนมัสการครั้งเดียวโดยรวมและครั้งเดียวต่อทีม แม้รับใช้หลายตำแหน่ง เว้นว่างคือไม่จำกัด 0 คือไม่จัดเวรอัตโนมัติ ใช้เฉพาะองค์กรนี้และไม่ลบเวรที่มีอยู่ ยังจัดเวรด้วยตนเองได้ ผู้ที่กำหนดจำนวนครั้งจะไม่ถูกจัดเวรอัตโนมัติในการนมัสการที่ไม่ระบุวันที่', limitsMigration: 'ต้องใช้ migration 002_serving_limits เพื่อกำหนดจำนวนครั้งรับใช้ ขอให้ผู้ดูแลเว็บไซต์รัน migration ใน ผู้ดูแล → ระบบ' });
    Object.assign(messages.en, { noAvailablePeople: 'None available', schedulingHelp: 'Choose active, qualified people who are available, have no scheduling conflict, and are within their monthly serving limits. Services without a time reserve the whole date.', plannerTimeConflict: 'Also scheduled: {assignment}', plannerTotalLimit: 'Monthly serving limit exceeded: {count}/{limit}', plannerTeamLimit: 'Monthly team limit exceeded: {count}/{limit}' });
    Object.assign(messages.th, { noAvailablePeople: 'ไม่มีคนว่าง', schedulingHelp: 'เลือกผู้รับใช้ที่มีคุณสมบัติ ว่าง ไม่มีเวลารับใช้ซ้ำ และไม่เกินจำนวนครั้งต่อเดือน การนมัสการที่ไม่ระบุเวลาถือว่าจองทั้งวัน', plannerTimeConflict: 'มีเวรซ้ำ: {assignment}', plannerTotalLimit: 'เกินจำนวนครั้งรับใช้ต่อเดือน: {count}/{limit}', plannerTeamLimit: 'เกินจำนวนครั้งรับใช้ในทีมต่อเดือน: {count}/{limit}' });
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
    Object.assign(messages.en, { plannerRemoveConfirm: 'Remove {name} from this assignment?', plannerRemovePending: 'Pending swap or substitute requests may no longer be valid.' });
    Object.assign(messages.th, { plannerRemoveConfirm: 'นำ {name} ออกจากเวรนี้หรือไม่?', plannerRemovePending: 'คำขอแลกเวรหรือผู้ทดแทนที่รออยู่ อาจไม่สามารถดำเนินการต่อได้' });
    Object.assign(messages.en, { plannerAssign: 'Assign', plannerHighlights: 'Highlight planner cells' });
    Object.assign(messages.th, { plannerAssign: 'มอบหมาย', plannerHighlights: 'เน้นช่องในตาราง' });
    Object.assign(messages.en, { availabilityHelp: 'Choose availability per service or add unavailable date ranges. Both apply to every position and auto-scheduling.', availabilityConflict: 'Unavailable for this service', serviceAvailabilityWindowHelp: 'All dated services this month are shown, including completed services. Next month appears during the final seven days of this month.' });
    Object.assign(messages.th, { availabilityHelp: 'เลือกความพร้อมแต่ละการนมัสการหรือเพิ่มช่วงวันที่ไม่ว่าง ใช้กับทุกตำแหน่งและการจัดเวรอัตโนมัติ', availabilityConflict: 'ไม่ว่างสำหรับการนมัสการนี้', serviceAvailabilityWindowHelp: 'แสดงการนมัสการที่ระบุวันที่ทั้งหมดในเดือนนี้ รวมรายการที่ผ่านมาแล้ว เดือนถัดไปจะแสดงในช่วงเจ็ดวันสุดท้ายของเดือนนี้' });
    Object.assign(messages.en, { plannerTeams: 'Planner teams', plannerTeamsHelp: 'Select one or more teams for a planner. Planners can assign and auto-schedule only these teams; shared services, song plans and roster edits require an admin.', plannerTeamsMigration: 'Run migration 006_planner_teams in Admin → System to configure planner teams.', noPlannerTeams: 'Ask an organization admin to select your planner teams.', plannerInviteHelp: 'Invite new planners as members, then select their planner role and teams after they join.', scheduler: 'Planner' });
    Object.assign(messages.th, { plannerTeams: 'ทีมที่วางแผนได้', plannerTeamsHelp: 'เลือกหนึ่งทีมหรือหลายทีมสำหรับผู้วางแผน สามารถมอบหมายและจัดเวรอัตโนมัติได้เฉพาะทีมเหล่านี้ การแก้ไขการนมัสการ แผนเพลง และรายชื่อบุคลากรต้องเป็นผู้ดูแล', plannerTeamsMigration: 'รัน migration 006_planner_teams ใน ผู้ดูแล → ระบบ เพื่อกำหนดทีมผู้วางแผน', noPlannerTeams: 'ขอให้ผู้ดูแลองค์กรเลือกทีมที่คุณวางแผนได้', plannerInviteHelp: 'เชิญผู้วางแผนใหม่เป็นสมาชิกก่อน แล้วเลือกบทบาทผู้วางแผนและทีมหลังเข้าร่วม', scheduler: 'ผู้วางแผน' });
    Object.assign(messages.en, { songAccess: 'Allow this team to view songs and service song plans', songAccessMigration: 'Run migration 007_team_song_access in Admin → System to configure song-enabled teams.', noServiceSongs: 'No songs scheduled.', songKey: 'Key' });
    Object.assign(messages.th, { songAccess: 'อนุญาตทีมนี้ดูเพลงและแผนเพลงการนมัสการ', songAccessMigration: 'รัน migration 007_team_song_access ใน ผู้ดูแล → ระบบ เพื่อกำหนดทีมที่เข้าถึงเพลงได้', noServiceSongs: 'ยังไม่มีเพลงในแผน', songKey: 'คีย์' });
    Object.assign(messages.en, { serviceOrder: 'Service order', serviceSummary: 'Assignments & service order', noServiceItems: 'No service items yet.', orderSong: 'Song', orderSermon: 'Sermon', orderAnnouncement: 'Announcement', orderPrayer: 'Prayer', orderOther: 'Other / note', orderResponsible: 'Responsible', orderDuration: 'seconds' });
    Object.assign(messages.th, { serviceOrder: 'ลำดับการนมัสการ', serviceSummary: 'การมอบหมายและลำดับการนมัสการ', noServiceItems: 'ยังไม่มีรายการนมัสการ', orderSong: 'เพลง', orderSermon: 'คำเทศนา', orderAnnouncement: 'ประกาศ', orderPrayer: 'บทอธิษฐาน', orderOther: 'อื่น ๆ / บันทึก', orderResponsible: 'ผู้รับผิดชอบ', orderDuration: 'วินาที' });
    Object.assign(messages.en, { worshipModeAccess: 'Allow this worship or production team to use Stage Mode' });
    Object.assign(messages.th, { worshipModeAccess: 'อนุญาตทีมสรรเสริญหรือทีมโปรดักชันใช้โหมดเวที' });
    let renderVersion = 0;
    const peopleSaves = new Set();
    let peopleSaveVersion = 0;
    function autoSavePersonForm(form, errorBox, action, values, valid, invalidMessage, onSaved = () => {}) {
        let saving = false, queued = false;
        const retry = h('button', { type: 'button', class: 'button small', text: t('retrySave'), hidden: true, onclick: () => requestSave() });
        form.append(retry);
        form.dataset.autoSave = 'true';
        async function save() {
            saving = true;
            try {
                do {
                    queued = false;
                    if (!isDirty(form)) break;
                    const state = form.querySelector(':scope > .save-state');
                    if (!valid() || !form.checkValidity()) {
                        errorBox.textContent = t(invalidMessage); retry.hidden = false;
                        if (state) state.textContent = t('unsaved');
                        break;
                    }
                    const body = values(), snapshot = formSnapshot(form);
                    if (state) state.textContent = t('saving');
                    errorBox.textContent = ''; retry.hidden = true;
                    await post(action, body);
                    delete form.dataset.saveFailed;
                    form.dataset.baseline = snapshot;
                    onSaved(body);
                    if (state) state.textContent = isDirty(form) ? t('unsaved') : '';
                    if (!isDirty(form)) WLSaveToast.show(t('saved'));
                } while (queued);
            } finally { saving = false; }
        }
        function requestSave() {
            if (saving) { queued = true; return; }
            peopleSaveVersion++;
            const promise = save().catch((error) => {
                form.dataset.saveFailed = 'true';
                errorBox.textContent = error.message; retry.hidden = false;
                const state = form.querySelector(':scope > .save-state');
                if (state) state.textContent = t('unsaved');
            });
            peopleSaves.add(promise);
            promise.finally(() => peopleSaves.delete(promise));
        }
        form.addEventListener('change', (event) => { if (event.isTrusted) queueMicrotask(requestSave); });
        form.addEventListener('submit', (event) => { event.preventDefault(); requestSave(); });
    }
    function createOrgForm() {
        const name = h('input', { id: 'newOrgName', required: true, maxlength: 150, autocomplete: 'organization' });
        const submit = h('button', { type: 'submit', class: 'button button-primary', text: t('create') });
        const errorBox = h('p', { class: 'message error', role: 'alert' });
        const form = h('form', { class: 'stack', onsubmit: async event => {
            event.preventDefault();
            if (!canLeaveOtherForm(form)) return false;
            submit.disabled = true; errorBox.textContent = '';
            try {
                const result = await post('org_create_self', { name: name.value }, event.currentTarget);
                editId = null;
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
        window.dispatchEvent(new Event('wl-org'));
    }
    async function render() {
        const version = ++renderVersion;
        if (peopleSaves.size) await Promise.all([...peopleSaves]);
        if (version !== renderVersion) return;
        const saveVersion = peopleSaveVersion;
        const view = `${orgId}:${tab}:${editId}`;
        const preserve = displayedView === view;
        if (!auth.user) { renderLanding(); return; }
        document.querySelectorAll('[data-i18n]').forEach((n) => { n.textContent = t(n.dataset.i18n); });
        document.title = `${t(tab)} – ${document.getElementById('siteBranding')?.dataset.name || 'OpenPlanner'}`;
        if (!orgs.length) {
            root.replaceChildren(h('h1', { text: t('team') }), h('p', { text: t('noOrg') }),
                ...(pageConfig.publicRegistration ? [createOrgForm()] : []), msg);
            prepareForms(root);
            return;
        }
        const overview = await get('overview');
        if (version !== renderVersion) return;
        data = overview;
        if (tab === 'my' && data.level === 'viewer') { location.replace(`organization_services.php?org=${orgId}`); return; }
        if (!atLeast(pageConfig.level)) {
            root.replaceChildren(h('h1', { text: t('settings') }), h('p', { class: 'message error', text: t('accessUnavailable') }),
                h('a', { class: 'button', href: `organization_services.php?org=${orgId}`, text: t('viewServices') }));
            return;
        }
        const hm = tab === 'services' ? location.hash.match(/^#service-(\d+|new)$/) : null;
        if (hm && editId === null && atLeast('scheduler')) { editId = hm[1] === 'new' ? 'new' : +hm[1]; tab = 'services'; }
        const picker = h('select', { id: 'organizationPicker', 'aria-label': t('switchOrg'), onchange: act(async (e) => {
            if (!canLeave()) { e.target.value = String(orgId); return; }
            if (beforeOrgNavigation) await beforeOrgNavigation();
            allowUnload = true;
            location.href = `${pageConfig.file}?org=${encodeURIComponent(e.target.value)}`;
        }) },
            orgs.map((o) => h('option', { value: o.id, text: o.name, selected: o.id === orgId })));
        const body = await <?= $orgPages[$orgPage]['view'] ?>();
        if (version !== renderVersion) return;
        if (saveVersion !== peopleSaveVersion || peopleSaves.size) return render();
        const disclosures = preserve ? new Map([...root.querySelectorAll('details')].map((node) => [disclosureKey(node), node.open])) : new Map();
        const drafts = preserve ? new Map([...root.querySelectorAll('form[data-form-key]')].filter(isDirty).map((form) => [form.dataset.formKey, { baseline: form.dataset.baseline, values: JSON.parse(formSnapshot(form)), error: form.querySelector(':scope > .message.error')?.textContent, saveFailed: form.dataset.saveFailed }])) : new Map();
        const saveStates = preserve ? new Map([...root.querySelectorAll('form[data-form-key]')].map((form) => [form.dataset.formKey, form.querySelector(':scope > .save-state')?.textContent])) : new Map();
        const focusKey = preserve && root.contains(document.activeElement) ? document.activeElement.dataset.focusKey : null;
        const scroll = preserve ? { x: scrollX, y: scrollY, planner: root.querySelector('.planner-scroll')?.scrollLeft } : null;
        root.classList.toggle('master-planner', tab === 'planner');
        root.classList.toggle('service-editor', tab === 'services' && editId !== null && editId !== 'new');
        const orgName = h('p', { class: 'muted', style: 'margin:0;font-weight:600', text: orgs.find((o) => o.id === orgId)?.name || '' });
        root.replaceChildren(...[h('div', { class: 'row between' }, h('div', {}, orgName, tab === 'services' && editId !== null && editId !== 'new' ? null : h('h1', { text: t(tab === 'planner' ? 'masterPlanner' : tab) })),
            h('div', { class: 'row' }, orgs.length > 1 ? field(t('switchOrg'), picker) : null)),
            data.level === 'scheduler' && !data.planner_team_ids.length ? h('p', { class: 'message error', text: data.planner_teams_ready ? t('noPlannerTeams') : t('plannerTeamsMigration') }) : null,
            body, msg].filter((node) => node !== null));
        for (const node of root.querySelectorAll('details')) {
            const open = disclosures.get(disclosureKey(node));
            if (open !== undefined) node.open = open;
        }
        prepareForms(root);
        for (const form of root.querySelectorAll('form[data-form-key]')) {
            const draft = drafts.get(form.dataset.formKey);
            if (draft) {
                formControls(form).forEach((input, index) => {
                    if (input.type === 'checkbox' || input.type === 'radio') input.checked = draft.values[index];
                    else input.value = draft.values[index];
                });
                form.dataset.baseline = draft.baseline;
                form.dataset.edited = 'true';
                if (draft.saveFailed) form.dataset.saveFailed = draft.saveFailed;
                for (const input of formControls(form).filter((input) => input.type === 'checkbox')) input.dispatchEvent(new Event('change'));
                form.dispatchEvent(new Event('input'));
                if (form.dataset.autoSave === 'true') {
                    const retry = form.querySelector(':scope > button[type="button"]');
                    if (retry) retry.hidden = false;
                    if (draft.error) form.querySelector(':scope > .message.error').textContent = draft.error;
                }
            } else if (saveStates.get(form.dataset.formKey)) form.querySelector(':scope > .save-state').textContent = saveStates.get(form.dataset.formKey);
        }
        updateTeamDrafts();
        for (const [index, control] of [...root.querySelectorAll('input, select, textarea, button, summary, a')].entries()) {
            const form = control.closest('form[data-form-key]');
            const disclosure = control.closest('details[data-disclosure-key]');
            control.dataset.focusKey = form ? `${form.dataset.formKey}-${[...form.querySelectorAll('input, select, textarea, button, summary, a')].indexOf(control)}`
                : disclosure ? `${disclosure.dataset.disclosureKey}-${[...disclosure.querySelectorAll('input, select, textarea, button, summary, a')].indexOf(control)}`
                : `control-${index}`;
        }
        if (focusKey) [...root.querySelectorAll('[data-focus-key]')].find((control) => control.dataset.focusKey === focusKey)?.focus({ preventScroll: true });
        if (scroll) { window.scrollTo(scroll.x, scroll.y); if (scroll.planner !== undefined && root.querySelector('.planner-scroll')) root.querySelector('.planner-scroll').scrollLeft = scroll.planner; }
        displayedView = `${orgId}:${tab}:${editId}`;
        displayedUrl = location.href;
        if (mySettingsOpen) root.querySelector('.scheduling-dialog')?.showModal();
        const requestedService = +(new URLSearchParams(location.search).get('service') || 0);
        if (!preserve && tab === 'services' && requestedService) {
            const card = root.querySelector(`[data-service-id="${requestedService}"]`);
            if (card) { card.querySelector('details').open = true; card.scrollIntoView({ block: 'start' }); }
        }
    }

    const statusBadge = (s) => h('span', { class: 'badge ' + s, text: t(s) });

<?php
$viewFiles = [
    'my' => ['availability.php', 'schedule.php'],
    'services' => ['assignment_picker.php', 'service_editor.php', 'services.php'],
    'planner' => ['assignment_picker.php', 'planner.php'],
    'people' => ['availability.php', 'people.php'],
    'teams' => ['teams.php'],
    'members' => ['access.php'],
];
foreach ($viewFiles[$orgPage] as $viewFile) require __DIR__ . '/org_views/' . $viewFile;
?>

    async function loadOrgs(select) {
        orgs = (await call('org.php?action=orgs')).orgs.map((o) => ({ ...o, id: +o.id }));
        let stored = 0;
        try { stored = +(localStorage.getItem('wl_org') || 0); }
        catch (error) { console.warn('Organization selection cannot be read.', error); }
        const saved = +(select || stored);
        orgId = orgs.some((o) => o.id === saved) ? saved : (orgs[0]?.id || 0);
        if (orgId) rememberOrg();
        readRoute();
        await render();
    }

    function renderLanding() {
        const invite = new URLSearchParams(location.search).get('invite');
        if (invite) { location.replace(`signup?invite=${encodeURIComponent(invite)}`); return; }
        if (!pageConfig.publicRegistration) {
            location.replace(`login?return_to=${encodeURIComponent(location.pathname + location.search)}`);
            return;
        }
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
            try { const r = await call('org.php?action=invite_accept', { method: 'POST', body: JSON.stringify({ token: invite }) }); location.replace(`schedule.php?org=${r.org_id}`); return; }
            catch (error) { await loadOrgs(); say(error.message); return; }
        }
        const org = +(new URLSearchParams(location.search).get('org') || 0);
        await loadOrgs(org);
    }

    WL.mountUiPicker(document.getElementById('uiLangPicker'));
    WL.mountContentPicker(document.getElementById('contentLangPicker'));
    window.addEventListener('popstate', () => {
        if (!canLeave()) { history.pushState(null, '', displayedUrl); return; }
        if (tab === 'planner' && +(new URLSearchParams(location.search).get('org') || 0) !== orgId) { location.reload(); return; }
        plannerDraft = null;
        readRoute(); displayedView = ''; render().catch((error) => say(error.message));
    });
    WL.onChange(() => { lang = WL.ui; render().catch((error) => say(error.message)); });
    document.addEventListener('wl-pwa', () => { if (auth.user && tab === 'my') render().catch((error) => say(error.message)); });
    WL.sessionInfo().then((me) => {
        if (!me.user) { WL.init(me); lang = WL.ui; renderLanding(); return; }
        auth.user = me.user; auth.csrf = me.csrf || '';
        WL.init(me); lang = WL.ui;
        return boot();
    }).catch((error) => { WLSaveToast.error(error.message || t('networkError')); });
})();
</script>
<script src="assets/pwa.js" defer></script>
</body>
</html>
