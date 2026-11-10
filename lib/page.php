<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/seo.php';

$pageUser = requirePageUser();
$canAccessSongs = canAccessSongs(db(), $pageUser);

$page = $page ?? 'home';
if ($page !== 'home' && !$canAccessSongs
    && !($page === 'song' && canAccessSong(db(), $pageUser, (int) ($_GET['id'] ?? 0)))) { header('Location: team', true, 302); exit; }
if (!in_array($page, ['home', 'songs', 'song'], true)) {
    $page = 'home';
}
$homeOrganizations = [];
if ($page === 'home') {
    $organizations = db()->prepare(
        'SELECT o.id, o.name, m.level
           FROM org_members m JOIN organizations o ON o.id = m.org_id
          WHERE m.user_id = ? ORDER BY o.name, o.id'
    );
    $organizations->execute([$pageUser['id']]);
    $homeOrganizations = array_map(static fn (array $organization): array => [
        'id' => (int) $organization['id'],
        'name' => (string) $organization['name'],
        'level' => (string) $organization['level'],
    ], $organizations->fetchAll());
}
$embed = $page === 'song' && isset($_GET['embed']);
$seoSong = null;
$seoError = false;
$seoTitle = $page === 'songs' ? 'Worship songs, lyrics and chords – OpenPlanner' : 'OpenPlanner';
$seoDescription = 'Worship songs, lyrics and chords in Thai, English and Burmese. Transpose song chords in your browser.';
$seoCanonical = seoBaseUrl() . ($page === 'home' ? '/' : '/' . $page);
$seoNoindex = !seoIndexable() || $embed || isset($_GET['new']) || isset($_GET['q']);
$directoryPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000000]]) ?: 1;
$seoDirectory = '';
if ($page !== 'song' && $canAccessSongs) {
    ob_start();
    try {
        seoRenderDirectory(db(), $page === 'home' ? 1 : $directoryPage);
        $seoDirectory = ob_get_contents();
    } catch (Throwable $error) {
        error_log($error->__toString());
        recordOperationalAlert('public_pages', 'library_unavailable');
        http_response_code(503);
        $seoNoindex = true;
        $seoDirectory = '<p>The song library is temporarily unavailable. Please try again shortly.</p>';
        header('Retry-After: 300');
    } finally {
        ob_end_clean();
    }
}
if ($page === 'songs' && $directoryPage > 1) {
    $seoCanonical .= '?page=' . $directoryPage;
}
if ($page === 'song' && !isset($_GET['new'])) {
    try {
        $id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $seoSong = $id ? seoSong(db(), $id) : null;
        if ($seoSong) {
            $seoCanonical .= '?id=' . (int) $seoSong['id'];
            $seoTitle = seoSongTitle($seoSong) . ' – OpenPlanner';
            $seoDescription = seoSongTitle($seoSong) . ($seoSong['artist'] ? ' — ' . $seoSong['artist'] : '') . '. Lyrics, chords and browser transposition.';
        } else {
            http_response_code(404);
            $seoTitle = 'Song not found – OpenPlanner';
            $seoNoindex = true;
        }
    } catch (Throwable $error) {
        error_log($error->__toString());
        recordOperationalAlert('public_pages', 'song_unavailable');
        http_response_code(503);
        $seoError = true;
        $seoNoindex = true;
        header('Retry-After: 300');
    }
}
if ($seoNoindex) {
    header('X-Robots-Tag: noindex, follow');
}
?>
<!doctype html>
<html lang="th">
<head>
<?php if ($embed): ?>
    <base target="_top">
    <style>.topbar, .footer-bar, .fab, .song-toolbar, .source-meta, .song-info { display: none !important; } .song-artist { display: block !important; } .song-layout { grid-template-columns: minmax(0, 1fr) !important; } .page { padding-top: 8px; }</style>
<?php endif; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#252B49">
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <meta name="mobile-web-app-capable" content="yes">
    <title><?= seoEscape($seoTitle) ?></title>
    <meta name="description" content="<?= seoEscape($seoDescription) ?>">
    <meta name="robots" content="<?= $seoNoindex ? 'noindex, follow' : 'index, follow' ?>">
    <link rel="canonical" href="<?= seoEscape($seoCanonical) ?>">
    <meta property="og:type" content="<?= $seoSong ? 'music.song' : 'website' ?>">
    <meta property="og:title" content="<?= seoEscape($seoTitle) ?>">
    <meta property="og:description" content="<?= seoEscape($seoDescription) ?>">
    <meta property="og:url" content="<?= seoEscape($seoCanonical) ?>">
<?php if ($seoSong):
    $structuredSong = [
        '@context' => 'https://schema.org', '@type' => 'MusicComposition',
        'name' => seoSongTitle($seoSong), 'url' => $seoCanonical,
        'inLanguage' => array_keys($seoSong['versions']),
    ];
    if ($seoSong['writers'] !== '') {
        $structuredSong['composer'] = ['@type' => 'Person', 'name' => $seoSong['writers']];
    }
?>
    <script type="application/ld+json"><?= json_encode($structuredSong, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Myanmar:wght@400;700&family=Noto+Sans+Thai:wght@400;500;600;700&family=Open+Sans:wght@400;600&family=Roboto:wght@400;500;600;700&family=Sarabun:wght@400;600;700&family=Varela+Round&display=swap">
    <link rel="stylesheet" href="assets/header.css">
    <style>
        :root {
            color-scheme: light;
            --white: #ffffff;
            --ink: #000000;
            --text: #626262;
            --muted: #7a7a7a;
            --line: #d5d8dc;
            --navy: #252B49;
            --crimson: #A91B30;
            --link: #3D4459;
            --soft: #f4f4f6;
            --brand-gradient: linear-gradient(130deg, #252B49 0%, #A91B30 100%);
            --heading-font: "Roboto", "Noto Sans Thai", "Noto Sans Myanmar", sans-serif;
        }
        * { box-sizing: border-box; }
        body {
            min-width: 0;
            min-height: 100vh;
            margin: 0;
            color: var(--text);
            background-color: var(--white);
            font-family: "Open Sans", "Noto Sans Thai", "Noto Sans Myanmar", sans-serif;
            font-size: 15px;
        }
        button, input, select, textarea { font: inherit; }
        button { cursor: pointer; }
        .shell { max-width: 1380px; margin: 0 auto; padding: 32px 32px 44px; }
        .count { color: rgb(255 255 255 / 85%); font-size: 13px; }
        .button { display: inline-flex; min-height: 39px; align-items: center; justify-content: center; gap: 8px; padding: 0 14px; border: 1px solid var(--line); border-radius: 5px; color: var(--link); background: var(--white); font-family: "Roboto", "Noto Sans Thai", sans-serif; font-weight: 500; }
        .button:hover { border-color: var(--navy); color: var(--navy); }
        .button-primary { border-color: var(--navy); color: white; background: var(--navy); }
        .button-primary:hover { border-color: var(--crimson); color: white; background: var(--crimson); }
        .fab { position: fixed; right: 22px; bottom: 22px; z-index: 20; display: grid; width: 56px; height: 56px; padding: 0; border: 0; cursor: pointer; place-items: center; border-radius: 50%; color: white; background: var(--crimson); box-shadow: 0 4px 14px rgb(0 0 0 / 30%); text-decoration: none; }
        .fab::before { content: ""; width: 24px; height: 24px; background: linear-gradient(white, white) center / 100% 3px no-repeat, linear-gradient(white, white) center / 3px 100% no-repeat; }
        .fab:hover { background: var(--navy); }
        .fab.hidden { display: none; }
        .button-danger { color: var(--crimson); }
        .icon-button { width: 38px; padding: 0; font-size: 18px; }
        .page { max-width: 980px; margin: 0 auto; padding: 24px 24px 56px; }
        .upcoming { margin-bottom: 42px; }
        .upcoming h1 { margin: 0 0 16px; color: var(--ink); font-family: var(--heading-font); font-size: 30px; }
        .upcoming-card { padding: 28px; border: 2px solid var(--navy); border-radius: 8px; background: linear-gradient(135deg, #f8f8fa, var(--white) 55%); box-shadow: 0 5px 18px rgb(37 43 73 / 10%); }
        .upcoming-card h2 { margin: 0 0 6px; color: var(--ink); font-family: var(--heading-font); font-size: 26px; }
        .upcoming-card h3 { margin: 20px 0 8px; color: var(--ink); font-size: 16px; }
        .upcoming-card p { margin: 6px 0; }
        .upcoming-card .notes { white-space: pre-wrap; overflow-wrap: anywhere; }
        .upcoming-songs { margin: 0 0 18px; padding-left: 24px; }
        .upcoming-songs li { padding: 8px 0; border-bottom: 1px solid var(--line); }
        .upcoming-song { display: flex; justify-content: space-between; gap: 16px; }
        .upcoming-key { flex: none; font-weight: 700; color: var(--crimson); }
        .upcoming-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 18px; }
        .recent-section { margin-top: 28px; border-top: 1px solid var(--line); }
        .recent-section > summary { display: flex; min-height: 60px; align-items: center; justify-content: space-between; gap: 12px; color: var(--link); cursor: pointer; list-style: none; }
        .recent-section > summary::-webkit-details-marker { display: none; }
        .recent-section > summary::after { content: "+"; color: var(--muted); font-size: 24px; }
        .recent-section[open] > summary::after { content: "−"; }
        .recent-section > summary h2 { margin: 0; color: var(--ink); font-family: var(--heading-font); font-size: 20px; }
        .recent-section .section-head { margin: 0 0 10px; }
        .section-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin: 34px 0 10px; }
        .section-head h2 { margin: 0; color: var(--ink); font-family: var(--heading-font); font-size: 20px; font-weight: 700; }
        .section-head a, .back-link { color: var(--link); font-weight: 600; text-decoration: none; }
        .section-head a:hover, .back-link:hover { color: var(--crimson); text-decoration: underline; }
        .search { width: 100%; height: 46px; padding: 0 12px; border: 1px solid var(--line); border-radius: 5px; background: white; font-size: 16px; }
        .search:focus, input:focus, select:focus, textarea:focus { border-color: var(--navy); box-shadow: 0 0 0 3px rgb(37 43 73 / 14%); outline: 0; }
        .song-list { border-top: 1px solid var(--line); }
        .song-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 13px 10px; border-bottom: 1px solid var(--line); color: inherit; text-decoration: none; }
        .song-row:hover { background: var(--soft); }
        .song-row-title, .song-row-artist { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .song-row-title { color: var(--ink); font-family: var(--heading-font); font-size: 16px; font-weight: 600; }
        .song-row-artist { margin-top: 4px; color: var(--muted); font-size: 13px; }
        .song-row-key { flex: 0 0 auto; min-width: 2.4em; color: var(--crimson); font-family: var(--heading-font); font-size: 14px; font-weight: 700; text-align: right; }
        .song-row > span:first-child { flex: 1; min-width: 0; }
        .ver-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .ver-tabs { display: flex; flex-wrap: wrap; gap: 6px; }
        .ver-tabs button { min-height: 36px; padding: 0 14px; border: 1px solid var(--line); border-radius: 5px; background: white; font: inherit; cursor: pointer; }
        .ver-tabs button[aria-selected="true"] { color: white; background: var(--navy); }
        .song-row-langs { display: flex; flex: 0 0 auto; gap: 4px; }
        .lang-badge { padding: 2px 6px; border-radius: 4px; color: white; background: var(--navy); font-family: var(--heading-font); font-size: 11px; font-weight: 700; letter-spacing: .04em; }
        .lang-badge.off { color: #626262; background: transparent; box-shadow: inset 0 0 0 1px var(--line); }
        .editor-section { border: 1px solid var(--line); border-radius: 5px; padding: 0 14px; }
        .editor-section > summary { min-height: 48px; padding: 12px 0; color: var(--navy); font-weight: 600; cursor: pointer; }
        .editor-section > .stack { display: grid; gap: 14px; padding-bottom: 14px; }
        .song-form .stack { display: grid; gap: 14px; }
        .song-row-artist, .empty-list { color: #626262; }
        .editor-error { color: var(--crimson); margin: 0; white-space: pre-wrap; }
        .editor-error:empty { display: none; }
        .search-match { display: block; margin-top: 7px; color: #4b5263; font-size: 13px; line-height: 1.6; overflow-wrap: anywhere; }
        .match-label { display: inline-block; margin-right: 7px; padding: 1px 6px; border-radius: 4px; background: #eef0f5; color: #252b49; font-weight: 600; }
        .song-row mark { color: #252b49; background: #ffecab; border-radius: 2px; }
        .empty-list { padding: 22px 10px; color: var(--muted); line-height: 1.5; }
        .search-row { display: flex; gap: 10px; }
        .search-row .search { flex: 1; }
        .adv-panel { display: flex; flex-wrap: wrap; align-items: end; gap: 16px 24px; margin: 12px 0 0; padding: 14px 16px; border: 1px solid var(--line); border-radius: 5px; background: #fafafb; }
        .adv-panel fieldset { display: flex; flex-wrap: wrap; gap: 8px 16px; margin: 0; padding: 0; border: 0; }
        .adv-panel legend, .adv-field > span { display: block; margin-bottom: 6px; padding: 0; color: var(--link); font-size: 13px; font-weight: 600; }
        .adv-panel fieldset label { display: inline-flex; align-items: center; gap: 6px; }
        .adv-field select { min-width: 150px; height: 40px; }
        .letter-nav { display: flex; flex-wrap: wrap; gap: 6px; margin: 16px 0 4px; }
        .letter-nav a { min-width: 34px; padding: 5px 9px; border: 1px solid var(--line); border-radius: 5px; color: var(--link); font-weight: 600; text-align: center; text-decoration: none; }
        .letter-nav a:hover, .letter-nav a[aria-current] { border-color: var(--navy); color: var(--navy); }
        .letter-nav a[aria-current] { color: white; background: var(--navy); }
        .letter-head { margin: 24px 0 2px; color: var(--crimson); font-family: var(--heading-font); font-size: 22px; font-weight: 700; scroll-margin-top: 16px; }
        .song-toolbar { display: flex; min-height: 50px; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 8px; }
        .source-meta { color: var(--muted); font-size: 12px; }
        .source-meta strong { color: var(--ink); }
        .toolbar-actions { display: flex; gap: 7px; }
        .song-toolbar-actions { margin-left: auto; justify-content: flex-end; flex-wrap: wrap; }
        .button.song-play-toggle { border-color: var(--navy); background: var(--navy); color: white; }
        .button.song-play-toggle:hover { color: white; background: var(--navy); }
        .single-play-bar { display: none; }
        body.single-song-playing .topbar, body.single-song-playing .footer-bar,
        body.single-song-playing .song-toolbar, body.single-song-playing .source-meta,
        body.single-song-playing .song-info, body.single-song-playing .fab,
        body.single-song-playing .song-tools { display: none !important; }
        body.single-song-playing .song-layout { grid-template-columns: minmax(0, 1fr); }
        body.single-song-playing .page { width: 100%; max-width: 1280px; padding-top: 12px; }
        body.single-song-playing .single-play-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; position: sticky; top: 0; z-index: 10; padding: max(4px, env(safe-area-inset-top)) 0 4px; background: var(--white); }
        .single-play-settings { flex: 1 0 100%; }
        .transpose-bar.play-chart-controls { position: sticky; top: 0; z-index: 9; display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 6px 8px; margin-bottom: 12px; background: var(--soft); }
        .single-play-settings .play-chart-controls { position: static; margin: 0; }
        .play-chart-controls .chart-layout-control { display: flex; flex: 1 1 130px; flex-wrap: nowrap; min-width: 0; align-items: center; justify-content: center; gap: 6px; }
        .play-chart-controls .chart-layout-control > span { min-width: 0; }
        .play-chart-controls .play-control-label { display: flex; flex: 0 0 22px; align-items: center; justify-content: center; }
        .play-chart-controls .chart-layout-control select { flex: 0 1 90px; width: 90px; min-width: 0; font-size: 16px; }
        .play-chart-controls .chord-switch input { margin-left: 0; }
        .play-control-icon { display: block; width: 22px; height: 22px; }
        @media (max-width: 560px) {
            .single-play-bar .play-action-label { display: none; }
        }
        @media print { .single-play-bar, .play-chart-controls { display: none !important; } }
        body.single-song-playing .song-artist { display: block; }
        body.single-song-playing .lyrics { font-size: calc(20px * var(--chart-zoom, 1)); }
        body.single-song-playing .chord { font-size: calc(16px * var(--chart-zoom, 1)); }
        .reader { padding: 20px 0 34px; }
        .song-layout { display: grid; grid-template-columns: minmax(0, 1fr) 280px; gap: 40px; align-items: start; }
        .song-main { min-width: 0; }
        .song-sidebar { position: sticky; top: 16px; display: grid; gap: 18px; min-width: 0; }
        .song-info { border: 1px solid var(--line); border-radius: 5px; background: var(--soft); }
        .song-panel-heading { margin: 0 0 14px; color: var(--ink); font: 600 18px/1.4 var(--heading-font); }
        .song-primary-controls { flex-wrap: wrap; gap: 10px 18px; }
        .song-primary-controls .chart-layout-control { display: grid; flex: 1 1 190px; grid-template-columns: minmax(0, 1fr) 100px; gap: 12px; }
        #songView .song-primary-controls select { width: 100%; }
        .chart-display-controls { padding: 10px 12px; border: 1px solid var(--line); border-radius: 5px; background: var(--soft); }
        .chart-display-controls > summary { color: var(--link); font-weight: 600; cursor: pointer; }
        .display-control-list { display: grid; gap: 12px; padding-top: 12px; }
        .display-control-list .chart-layout-control { display: grid; grid-template-columns: minmax(0, 1fr) 120px; gap: 12px; }
        #songView .display-control-list select { width: 100%; }
        .song-info { padding: 0; }
        .song-info > summary { margin: 0; padding: 16px 18px; color: var(--ink); font: 600 18px/1.4 var(--heading-font); cursor: pointer; }
        .song-info[open] > summary { padding-bottom: 10px; }
        .song-info-content { padding: 0 18px 16px; }
        body.single-song-playing .song-sidebar { display: none; }
        .info-row { display: grid; gap: 2px; padding: 10px 0; border-bottom: 1px solid var(--line); }
        .info-row:first-child { padding-top: 0; }
        .info-row:last-child { padding-bottom: 0; border-bottom: 0; }
        .info-label { color: var(--muted); font-size: 12px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
        .info-value { color: var(--ink); font-family: var(--heading-font); font-weight: 500; overflow-wrap: anywhere; }
        .info-value a { color: var(--link); text-decoration: none; }
        .info-value a:hover { color: var(--crimson); text-decoration: underline; }
        .download-list { display: grid; gap: 6px; }
        .form-row-3 { display: grid; grid-template-columns: 1fr 1fr 120px; gap: 12px; }
        @media (max-width: 900px) { .song-layout { grid-template-columns: minmax(0, 1fr); gap: 24px; } .song-sidebar { position: static; } .form-row-3 { grid-template-columns: 1fr; } }
        .song-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 18px; margin-bottom: 22px; }
        .song-heading h1 { margin: 0; color: var(--ink); font-family: "Roboto", "Sarabun", "Noto Sans Thai", "Noto Sans Myanmar", sans-serif; font-size: 32px; font-weight: 600; line-height: 1.25; }
        .song-heading p { margin: 8px 0 0; color: var(--link); font-size: 15px; }
        @media (min-width: 901px) { .song-artist { display: none; } }
        .current-key { min-width: 54px; padding: 8px 10px; border-radius: 5px; color: white; background: var(--brand-gradient); font-family: var(--heading-font); font-size: 17px; font-weight: 600; text-align: center; }
        .transpose-bar { display: flex; align-items: center; gap: 8px; padding: 10px; border: 1px solid var(--line); border-radius: 5px; background: var(--soft); }
        .transpose-bar label { color: var(--link); font-size: 13px; font-weight: 600; }
        #songView .transpose-bar :is(.button, select) { box-sizing: border-box; min-width: 76px; min-height: 44px; height: auto; max-width: 100%; padding: 8px 12px; border: 1px solid var(--line); border-radius: 6px; color: var(--link); background-color: white; font: 500 16px/1.5 var(--heading-font); text-decoration: none; }
        #songView .transpose-bar :is(.button, select):hover:not(:disabled) { border-color: var(--navy); color: var(--navy); }
        #songView .transpose-bar :is(.button, select):disabled { opacity: .5; cursor: not-allowed; }
        .lyrics { margin-top: 29px; color: var(--text); font-family: "Open Sans", "Sarabun", "Noto Sans Thai", "Noto Sans Myanmar", sans-serif; font-size: calc(16px * var(--chart-zoom, 1)); line-height: 1.5; overflow-wrap: anywhere; }
        .line { display: flex; flex-wrap: wrap; align-items: flex-end; margin: 2px 0; min-height: 1.5em; }
        .lyric-line-group { padding-bottom: .35em; break-inside: avoid; }
        .lyric-line-group:last-child { padding-bottom: 0; }
        .line.blank { min-height: 1em; }
        .line.in-chorus, .section-label + .line.in-chorus { border-left: 3px solid var(--crimson); padding-left: 12px; }
        .seg { display: inline-flex; flex-direction: column; align-items: flex-start; }
        .seg-text { min-height: 1.5em; white-space: pre-wrap; }
        .chord { display: block; min-height: 1.3em; margin-right: 8px; color: var(--crimson); font-family: var(--heading-font); font-size: calc(13px * var(--chart-zoom, 1)); font-weight: 700; line-height: 1.3; white-space: pre; }
        .section-label { margin: 18px 0 4px; color: var(--ink, #252B49); font-family: "Roboto", "Sarabun", "Noto Sans Thai", "Noto Sans Myanmar", sans-serif; font-size: calc(13px * var(--chart-zoom, 1)); font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
        .comment, .inline-comment { color: #7a7a7a; font-style: italic; }
        .comment { margin: 6px 0; }
        .lyrics.lyrics-columns { column-count: 2; column-gap: 48px; column-rule: 1px solid var(--line); }
        /* Keep sections and lines together when the chart uses columns. */
        @media (min-width: 768px) {
            .lyrics .line { break-inside: avoid; }
            .lyric-section { break-inside: avoid; padding-bottom: 1px; }
            .lyrics > .lyric-section:first-child > .lyric-line-group:first-child > .line.blank:first-child, .lyrics > .lyric-line-group:first-child > .line.blank:first-child { display: none; }
        }
        .lyrics-columns .line, .lyrics-columns .lyric-section { break-inside: avoid; }
        .chart-layout-control { display: inline-flex; flex-wrap: wrap; max-width: 100%; align-items: center; gap: 6px; }
        .song-primary-controls .chord-switch input { margin-left: 0; }
        .chord-switch { min-height: 44px; cursor: pointer; }
        .chord-switch input { appearance: none; flex: none; width: 44px; height: 26px; margin: 0 0 0 6px; padding: 3px; border: 1px solid #626262; border-radius: 999px; background: #e2e4e9; cursor: pointer; }
        .chord-switch input::before { content: ""; display: block; width: 18px; height: 18px; border-radius: 50%; background: #626262; }
        .chord-switch input:checked { border-color: var(--navy); background: var(--navy); }
        .chord-switch input:checked::before { transform: translateX(18px); background: white; }
        .chord-switch input:focus-visible { outline: 3px solid var(--crimson); outline-offset: 3px; }
        .song-main > .transpose-bar { flex-wrap: wrap; gap: 10px 16px; }
        .lyrics.lyrics-measure { position: absolute; visibility: hidden; pointer-events: none; width: max-content; max-width: none; column-count: 1; }
        .lyrics-measure :is(.line, .comment, .section-label) { width: max-content; max-width: none; flex-wrap: nowrap; white-space: pre; }
        .lyrics-measure .seg { flex-shrink: 0; }
        .inline-comment { margin: 0 6px; }
        .reader-empty { display: grid; min-height: 420px; place-content: center; padding: 28px; text-align: center; }
        .reader-empty h1 { margin: 0; color: var(--ink); font-family: var(--heading-font); font-size: 26px; font-weight: 600; }
        .reader-empty p { max-width: 360px; margin: 10px auto 19px; color: var(--muted); line-height: 1.6; }
        .status { min-height: 20px; margin: 10px 20px; color: var(--crimson); font-size: 13px; }
        dialog { width: min(620px, calc(100% - 26px)); max-height: 90vh; padding: 0; border: 1px solid var(--line); border-radius: 5px; box-shadow: 0 24px 80px rgb(37 43 73 / 28%); }
        dialog::backdrop { background: rgb(37 43 73 / 50%); -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px); }
        .dialog-head { display: flex; align-items: center; justify-content: space-between; padding: 17px 20px; color: white; background: var(--brand-gradient); }
        .dialog-head h2 { margin: 0; font-family: var(--heading-font); font-size: 18px; font-weight: 600; }
        .dialog-head .button { border-color: rgb(255 255 255 / 55%); color: white; background: transparent; }
        .song-form { display: grid; gap: 14px; padding: 18px 20px 20px; }
        .field { display: grid; gap: 6px; }
        .field label { font-size: 12px; font-weight: 700; }
        .field input, .field select, .field textarea { width: 100%; border: 1px solid var(--line); border-radius: 5px; background: white; }
        .field input, .field select { height: 38px; padding: 0 9px; }
        .field textarea { min-height: 200px; padding: 9px; resize: vertical; font-family: Consolas, "Courier New", monospace; font-size: 13px; line-height: 1.5; }
        .form-row { display: grid; grid-template-columns: 1fr 170px; gap: 12px; }
        .form-row-2 { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 12px; }
        .form-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 2px; }
        .add-option { display: grid; gap: 4px; padding: 14px 16px; border: 1px solid var(--line); border-radius: 5px; color: var(--ink, inherit); background: white; text-align: left; cursor: pointer; font: inherit; }
        .add-option:hover { border-color: var(--navy); }
        .add-option span, .muted { color: #666; font-size: 13px; }
        .add-heading { margin: 6px 0 0; font-family: var(--heading-font); font-size: 15px; }
        .inline-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .inline-row input { flex: 1 1 220px; min-width: 0; }
        .inline-row input[type="file"] { height: auto; padding: 6px 9px; }
        .osd-results { max-height: 320px; overflow-y: auto; }
        .osd-item { border-bottom: 1px solid var(--line); }
        .osd-item:last-child { border-bottom: 0; }
        .osd-row { display: flex; align-items: center; gap: 10px; padding: 8px 0; }
        .osd-row .grow { display: grid; min-width: 0; flex: 1; }
        .osd-preview { display: grid; gap: 4px; padding: 0 0 10px; }
        .osd-preview-chart { max-height: 240px; margin: 0; padding: 10px; border-radius: 5px; background: var(--soft, #f4f4f6); font: 13px/1.6 "Open Sans", "Sarabun", "Noto Sans Thai", "Noto Sans Myanmar", sans-serif; white-space: pre-wrap; overflow-wrap: anywhere; overflow-y: auto; }
        .draft-note { margin: 0; padding: 10px 20px; background: #fff7e0; font-size: 13px; }
        .draft-note:empty { display: none; }
        .hidden { display: none !important; }
        @media (max-width: 760px) {
            .page { padding: 12px 14px 32px; }
            .song-heading { gap: 10px; }
            .song-heading h1 { font-size: 26px; }
            .transpose-bar { flex-wrap: wrap; }
            .transpose-controls { margin-left: 0; }
            .lyrics { font-size: calc(15px * var(--chart-zoom, 1)); }
        }
        @media (max-width: 430px) {
            .count { display: none; }
            .toolbar-actions { flex-wrap: wrap; }
            .song-toolbar { flex-wrap: wrap; }
            .toolbar-actions .button { width: 35px; min-height: 35px; padding: 0; font-size: 0; }
            .toolbar-actions .button span { font-size: 17px; }
            .toolbar-actions .button span[data-i18n] { display: none; }
            .song-toolbar .song-play-toggle { width: auto; padding: 0 12px; }
            .song-toolbar .song-play-toggle span[data-i18n] { display: inline; font-size: 13px; }
            .form-row, .form-row-2 { grid-template-columns: 1fr; }
            .current-key { min-width: 46px; }
            .transpose-bar { flex-wrap: wrap; }
        }
    </style>
</head>
<body>
    <?php renderHeader($page === 'home' ? 'home' : 'songs', ['note' => true, 'content' => true, 'embedded' => $embed]); ?>
    <button type="button" class="fab hidden" id="addSong" aria-label="Import songs" title="Import songs"></button>
    <dialog id="addDialog" aria-labelledby="addDialogTitle">
        <div class="dialog-head"><h2 id="addDialogTitle" data-i18n="importOsdTitle">Import from the song database</h2><button type="button" class="button icon-button" id="closeAdd" data-i18n-attr="aria-label:close">×</button></div>
        <div class="song-form">
            <form class="field" id="osdSearchForm"><label for="osdSearch" data-i18n="importOsdLabel">Search by title or artist</label>
                <div class="inline-row"><input id="osdSearch" type="search" autocomplete="off"><button type="submit" class="button button-primary" data-i18n="importOsdSearch">Search</button></div></form>
            <div class="osd-results" id="osdResults"></div>
            <p class="muted" id="importStatus" role="status" aria-live="polite"></p>
            <p class="muted" data-i18n="importOsdHint">Songs are copied into the local library, so plans keep working if the source is offline.</p>
            <a class="button hidden" id="createCustomSong" href="song?new" data-i18n="createCustom">Create custom song</a>
        </div>
    </dialog>
    <main class="page">
<?php if ($page === 'home'): ?>
        <section class="upcoming" aria-labelledby="upcomingHeading">
            <h1 id="upcomingHeading" data-i18n="upcomingHeading">Upcoming service</h1>
            <div class="upcoming-card" id="upcomingService" aria-live="polite">Loading service…</div>
        </section>
<?php if ($canAccessSongs): ?>
        <details class="recent-section">
            <summary><h2 data-i18n="recentHeading">Recently added songs</h2></summary>
            <div class="section-head"><a href="songs" data-i18n="browseAll">Browse all songs →</a></div>
            <div class="song-list" id="songList"><?= $seoDirectory ?></div>
        </details>
<?php endif; ?>
<?php elseif ($page === 'songs'): ?>
        <div class="section-head"><h2 data-i18n="indexHeading">Songs</h2><span class="source-meta" id="visibleCount"></span></div>
        <div class="search-row">
            <input class="search" id="search" type="search" autocomplete="off" data-i18n-attr="placeholder:searchPlaceholder,aria-label:searchAria">
            <button class="button" type="button" id="advToggle" aria-expanded="false" aria-controls="advPanel" data-i18n="advanced">Advanced</button>
        </div>
        <div class="adv-panel hidden" id="advPanel">
            <fieldset><legend data-i18n="searchIn">Search in</legend>
                <label><input type="checkbox" name="in" value="title" checked> <span data-i18n="inTitle">Titles and artist</span></label>
                <label><input type="checkbox" name="in" value="lyrics"> <span data-i18n="inLyrics">Lyrics</span></label>
                <label><input type="checkbox" name="in" value="credits"> <span data-i18n="inCredits">Writers and translator</span></label>
            </fieldset>
            <label class="adv-field"><span data-i18n="keyLabel">Original key</span><select id="advKey"></select></label>
            <label class="adv-field"><span data-i18n="hasLang">Has a chart in</span><select id="advHas"></select></label>
            <button class="button" type="button" id="advReset" data-i18n="reset">Reset</button>
        </div>
        <nav class="letter-nav" id="letterNav" data-i18n-attr="aria-label:indexHeading"></nav>
        <div class="song-list" id="songList"><?= $seoDirectory ?></div>
<?php else: ?>
        <div class="song-toolbar">
            <a class="back-link" id="backToService" hidden></a>
<?php if ($canAccessSongs): ?>
            <a class="back-link" id="backToSongs" href="songs" data-i18n="backToIndex">← All songs</a>
<?php endif; ?>
            <div class="toolbar-actions song-toolbar-actions">
<?php if (!$embed): ?>
                <button type="button" class="button button-primary song-play-toggle hidden" id="songPlay" aria-pressed="false" data-i18n-attr="title:songPlay,aria-label:songPlay"><svg width="20" height="20" viewBox="0 0 24 24" fill="white" aria-hidden="true" focusable="false"><path d="M7 3v18l15-9Z"/></svg> <span data-i18n="songPlay">Play mode</span></button>
<?php endif; ?>
                <button class="button hidden" id="suggestSong" data-i18n-attr="title:suggestTitle"><span aria-hidden="true">✎</span> <span data-i18n="suggest">Suggest edit</span></button>
                <div class="toolbar-actions hidden" id="toolbarActions">
                    <button class="button" id="editSong" data-i18n-attr="title:editTitle"><span aria-hidden="true">✎</span> <span data-i18n="edit">Edit</span></button>
                    <button class="button button-danger hidden" id="deleteCustomSong" data-i18n="delete">Delete</button>
                </div>
            </div>
        </div>
        <div class="source-meta" id="sourceMeta"></div>
<?php if (!$embed): ?>
        <div class="single-play-bar"><button type="button" class="button theme-toggle" data-wl-theme aria-label="Dark mode" title="Dark mode" aria-pressed="false"></button><button type="button" class="button song-play-toggle" id="exitSongPlay" data-i18n-attr="title:exitSongPlay,aria-label:exitSongPlay"><span aria-hidden="true">×</span><span class="play-action-label" data-i18n="exitSongPlay">Exit Play mode</span></button><div class="single-play-settings"></div></div>
<?php endif; ?>
        <div id="songView" class="reader" aria-live="polite"><?php
            if ($seoSong) {
                seoRenderSong($seoSong);
            } elseif (!isset($_GET['new'])) {
                echo '<p>' . ($seoError ? 'The song is temporarily unavailable. Please try again shortly.' : 'Song not found.') . '</p>';
            }
        ?></div>
<?php endif; ?>
        <p class="status" id="status" role="status" aria-live="polite"></p>
    </main>
    <?php renderFooter(); ?>
<?php if ($page === 'song'): ?>
    <dialog id="songDialog" aria-labelledby="dialogTitle">
        <div class="dialog-head"><h2 id="dialogTitle"></h2><button type="button" class="button icon-button" id="closeDialog" data-i18n-attr="aria-label:close">×</button></div>
        <p class="draft-note" id="draftNote" role="status"></p>
        <form class="song-form" id="songForm">
            <input id="songId" type="hidden">
            <div class="field hidden" id="suggestFields"><p class="muted" data-i18n="suggestIntro">Your changes are sent to the editors for review. The song is not changed until they approve it.</p><label for="suggestNote" data-i18n="suggestNote">Why are you suggesting this? (optional)</label><textarea id="suggestNote" maxlength="1000" rows="2"></textarea><label for="suggestSender" id="suggestSenderLabel" data-i18n="suggestSender">Your name (optional)</label><input id="suggestSender" maxlength="100" autocomplete="name"><input id="suggestWebsite" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px"><div id="suggestCaptcha"></div></div>
            <div class="form-row">
                <div class="field"><label for="artist" data-i18n="fieldArtist">Artist</label><input id="artist" name="artist" maxlength="200"></div>
                <div class="field"><label for="originalKey" data-i18n="fieldKey">Original key</label><select id="originalKey" name="original_key"></select></div>
            </div>
            <details class="editor-section" id="editorCredits"><summary data-i18n="editorCredits">Credits and release details</summary><div class="stack">
            <div class="field"><label for="writers" data-i18n="writers">Writers</label><input id="writers" name="writers" maxlength="500" data-i18n-attr="placeholder:commaSeparated"></div>
            <div class="form-row-2">
                <div class="field"><label for="translator" data-i18n="translator">Translator</label><input id="translator" name="translator" maxlength="200"></div>
                <div class="field"><label for="releaseDate" data-i18n="releaseDate">Release date</label><input id="releaseDate" name="release_date" maxlength="10" inputmode="numeric" pattern="\d{1,2}/\d{1,2}/\d{4}" placeholder="dd/mm/yyyy" autocomplete="off"></div>
            </div>
            </div></details>
            <div class="ver-bar">
                <div class="ver-tabs" id="verTabs" role="tablist" data-i18n-attr="aria-label:addLanguage"></div>
                <select id="verAdd" data-i18n-attr="aria-label:addLanguage"></select>
            </div>
            <div id="versionPanel" role="tabpanel" class="stack">
            <div class="field"><label for="verTitle" data-i18n="fieldTitle">Title</label><input id="verTitle" maxlength="200"></div>
            <div class="field"><label for="verLyrics" data-i18n="fieldLyrics">Lyrics and chords</label><textarea id="verLyrics" spellcheck="false" data-i18n-attr="placeholder:lyricsPlaceholder"></textarea></div>
            <details class="editor-section" id="editorMedia"><summary data-i18n="editorMedia">Listening links and audio</summary><div class="stack">
            <div class="form-row-2">
                <div class="field"><label for="verSpotify">Spotify</label><input id="verSpotify" type="url" maxlength="500" placeholder="https://open.spotify.com/track/…"></div>
                <div class="field"><label for="verYoutube">YouTube</label><input id="verYoutube" type="url" maxlength="500" placeholder="https://www.youtube.com/watch?v=…"></div>
                <div class="field"><label for="verPreview">Apple audio preview</label><input id="verPreview" type="url" maxlength="1000" placeholder="https://audio-ssl.itunes.apple.com/…"></div>
            </div>
            <div class="field" id="audioRow"></div>
            </div></details>
            <details class="editor-section" id="editorLookup"><summary data-i18n="editorLookup">Find song information</summary><div id="songLookup" class="stack"></div></details>
            <p id="editorError" class="editor-error" role="alert"></p>
            <div><button type="button" class="button button-danger" id="verRemove" data-i18n="removeLanguage">Remove this language</button></div>
            </div>
            <div class="form-actions"><button type="button" class="button" id="cancelDialog"></button><button type="submit" class="button button-primary"></button></div>
        </form>
    </dialog>
<?php endif; ?>
    <script src="assets/langs.js"></script>
    <script src="assets/search-feedback.js"></script>
    <script src="assets/song-layout.js"></script>
    <script src="assets/captcha.js"></script>
<script src="assets/datepick.js"></script>
    <script>
        const PAGE = <?= json_encode($page) ?>;
        const HOME_ORGANIZATIONS = <?= json_encode($homeOrganizations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?>;
        const keyRoots = ['C', 'C#', 'Db', 'D', 'D#', 'Eb', 'E', 'F', 'F#', 'Gb', 'G', 'G#', 'Ab', 'A', 'A#', 'Bb', 'B'];
        const pitchClasses = { C: 0, 'C#': 1, Db: 1, D: 2, 'D#': 3, Eb: 3, E: 4, F: 5, 'F#': 6, Gb: 6, G: 7, 'G#': 8, Ab: 8, A: 9, 'A#': 10, Bb: 10, B: 11 };
        const sharpNotes = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];
        const flatNotes = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'Gb', 'G', 'Ab', 'A', 'Bb', 'B'];
        const flatKeys = new Set(['F', 'Bb', 'Eb', 'Ab', 'Db', 'Gb', 'Dm', 'Gm', 'Cm', 'Fm', 'Bbm', 'Ebm']);
        const ui = Object.fromEntries(['songList', 'visibleCount', 'libraryCount', 'search', 'songView', 'sourceMeta', 'toolbarActions', 'status', 'songDialog', 'songForm', 'dialogTitle', 'songId', 'artist', 'originalKey', 'writers', 'translator', 'releaseDate', 'verTitle', 'verLyrics', 'verSpotify', 'verYoutube', 'verTabs', 'verAdd', 'verRemove', 'audioRow'].map((id) => [id, document.getElementById(id)]));
        ui.verPreview = document.getElementById('verPreview');
        const sourceKeys = [...new Set(keyRoots.flatMap((root) => [root, `${root}m`]))];
        let songs = [];
        let selectedSong = null;
        let songMissing = false;
        let targetKey = 'C';
        let searchTimer;
        let chordsHidden = false;
        let nashvilleEnabled = false;
        let nashvilleMode = false;
        let textZoom = 100;
        let upcomingService;
        let upcomingError = '';

        const messages = {
            en: {
                brand: 'OpenPlanner', tagline: 'Worship planning', addSong: 'Import songs', library: 'Library', libraryAria: 'Song library',
                importOsdTitle: 'Import from the song database', importOsdLabel: 'Search by title or artist', importOsdSearch: 'Search', osdSearching: 'Searching…',
                importOsdHint: 'Songs are copied into the local library, so plans keep working if the source is offline.',
                osdImport: 'Import', osdInLibrary: 'In library', osdImported: 'Imported', osdPreview: 'Preview', osdPreviewLoading: 'Loading preview…',
                allLetters: 'All', advanced: 'Advanced', searchIn: 'Search in', inTitle: 'Titles and artist', inLyrics: 'Lyrics', inCredits: 'Writers and translator', keyLabel: 'Original key', hasLang: 'Has a chart in', reset: 'Reset', anyOption: 'Any', searchPlaceholder: 'Find a song', searchAria: 'Search songs', edit: 'Edit', delete: 'Delete', editTitle: 'Edit song', deleteTitle: 'Delete song',
                close: 'Close', audio: 'Audio', audioMp3: 'MP3', audioPick: 'Upload an MP3', audioRemove: 'Remove MP3', audioSaveFirst: 'Save the song first, then you can add an MP3.', audioPending: 'An MP3 found on the page will be downloaded to our server when you save.', audioFailed: 'The song was saved, but the MP3 could not be downloaded.', audioUploading: 'Uploading…', audioConfirm: 'Remove this MP3?', fieldTitle: 'Title', addLanguage: '+ Add language', removeLanguage: 'Remove this language', fieldKey: 'Original key', fieldArtist: 'Artist', fieldLyrics: 'Lyrics and chords',
                lyricsPlaceholder: '[G]Write lyrics with [D]chords in brackets', save: 'Save song', cancel: 'Cancel', editSongHeading: 'Edit song',
                addChooseTitle: 'Add a song', addManual: 'Write it manually', addManualHint: 'Type or paste the lyrics and chords yourself.', addImportHeading: 'Import automatically',
                importUrlLabel: 'Link to a song page or PDF', importUrlBtn: 'Import from link', importFileLabel: 'Or upload a PDF, text or ChordPro file', importFileBtn: 'Import file', importing: 'Reading the song…',
                importHint: 'You can review and edit everything before saving.', importedNote: 'Imported. Check the details and the chart, then save.', importedAi: 'Imported with AI. Check the details and the chart, then save.',
                warnNoChords: 'No chords were detected. Check the chart.', warnAiFailed: 'AI extraction failed, so the basic reader was used.', warnAiEmpty: 'AI returned no chart, so the basic reader was used.',
                warnDuplicate: (title) => `A song titled “${title}” is already in the library.`, importNeedInput: 'Enter a link or choose a file.',
                suggest: 'Suggest edit', suggestTitle: 'Suggest a change to this song', suggestHeading: 'Suggest an edit', suggestSend: 'Send suggestion', suggestIntro: 'Your changes are sent to the editors for review. The song is not changed until they approve it.', suggestNote: 'Why are you suggesting this? (optional)', suggestSender: 'Your name (optional)', suggestThanks: 'Thank you! Your suggestion was sent to the editors.',
        dupConfirm: (title) => `A song titled “${title}” already exists. Save this as another song anyway?`,
                songOne: 'song', songMany: 'songs', emptyLibrary: 'Your library is empty. Add a song to get started.', noMatches: 'No matching songs.',
                unknownArtist: 'Unknown artist', hasThai: 'Thai available', hasEnglish: 'English available', noThai: 'No Thai title', noEnglish: 'No English title', chooseSong: 'Choose a song from your library', storedIn: 'Stored in',
                emptyHeading: 'Your song library', emptyCopy: 'Add songs with their original key and chord markers. Choose another key anytime; the saved chart stays in its source key.',
                addFirst: 'Add your first song', displayKey: 'Display key', transposeTo: 'Transpose to key', resetKey: 'Reset to original key',
                semitoneUp: 'Up one semitone', semitoneDown: 'Down one semitone', reset: 'Reset', showChords: 'Show chords', hideChords: 'Hide chords',
                confirmDelete: (title) => `Delete “${title}”?`, requestFailed: 'Request failed.', networkError: 'Could not reach the server.',
                signIn: 'Sign in', account: 'Account',
                allSongs: 'Songs', plans: 'Service plans', homeHeading: 'Find a worship song', homeSub: 'Search by title or artist, then open the chart and pick your key.',
                recentHeading: 'Recently added songs', browseAll: 'Browse all songs →', indexHeading: 'Songs', backToIndex: '← All songs', songNotFound: 'This song could not be found.',
                infoHeading: 'Song information', listen: 'Listen', downloads: 'Downloads', songNumber: 'Song number', releaseDate: 'Release date', originalKey: 'Original key', artist: 'Artist', writers: 'Writers', translator: 'Translator', commaSeparated: 'Separate names with commas',
            },
            th: {
                brand: 'OpenPlanner', tagline: 'วางแผนนมัสการ', addSong: 'นำเข้าเพลง', library: 'คลังเพลง', libraryAria: 'คลังเพลง',
                importOsdTitle: 'นำเข้าจากฐานข้อมูลเพลง', importOsdLabel: 'ค้นหาจากชื่อเพลงหรือศิลปิน', importOsdSearch: 'ค้นหา', osdSearching: 'กำลังค้นหา…',
                importOsdHint: 'เพลงจะถูกคัดลอกเข้าคลังเพลงในระบบ แผนนมัสการจึงใช้งานได้แม้แหล่งที่มาออฟไลน์',
                osdImport: 'นำเข้า', osdInLibrary: 'อยู่ในคลังแล้ว', osdImported: 'นำเข้าแล้ว', osdPreview: 'ดูตัวอย่าง', osdPreviewLoading: 'กำลังโหลดตัวอย่าง…',
                allLetters: 'ทั้งหมด', advanced: 'ค้นหาขั้นสูง', searchIn: 'ค้นหาใน', inTitle: 'ชื่อเพลงและศิลปิน', inLyrics: 'เนื้อเพลง', inCredits: 'ผู้แต่งและผู้แปล', keyLabel: 'คีย์ต้นฉบับ', hasLang: 'มีคอร์ดเป็นภาษา', reset: 'รีเซ็ต', anyOption: 'ทั้งหมด', searchPlaceholder: 'ค้นหาเพลง', searchAria: 'ค้นหาเพลง', edit: 'แก้ไข', delete: 'ลบ', editTitle: 'แก้ไขเพลง', deleteTitle: 'ลบเพลง',
                close: 'ปิด', audio: 'เสียง', audioMp3: 'MP3', audioPick: 'อัปโหลดไฟล์ MP3', audioRemove: 'ลบ MP3', audioSaveFirst: 'บันทึกเพลงก่อน แล้วจึงเพิ่มไฟล์ MP3 ได้', audioPending: 'ไฟล์ MP3 ที่พบในหน้าเว็บจะถูกดาวน์โหลดมาเก็บไว้เมื่อคุณบันทึก', audioFailed: 'บันทึกเพลงแล้ว แต่ดาวน์โหลดไฟล์ MP3 ไม่สำเร็จ', audioUploading: 'กำลังอัปโหลด…', audioConfirm: 'ลบไฟล์ MP3 นี้หรือไม่?', fieldTitle: 'ชื่อเพลง', addLanguage: '+ เพิ่มภาษา', removeLanguage: 'ลบภาษานี้', fieldKey: 'คีย์ต้นฉบับ', fieldArtist: 'ศิลปิน', fieldLyrics: 'เนื้อเพลงและคอร์ด',
                lyricsPlaceholder: '[G]พิมพ์เนื้อเพลงพร้อม[D]คอร์ดในวงเล็บ', save: 'บันทึกเพลง', cancel: 'ยกเลิก', editSongHeading: 'แก้ไขเพลง',
                addChooseTitle: 'เพิ่มเพลง', addManual: 'พิมพ์เอง', addManualHint: 'พิมพ์หรือวางเนื้อเพลงและคอร์ดด้วยตัวเอง', addImportHeading: 'นำเข้าอัตโนมัติ',
                importUrlLabel: 'ลิงก์หน้าเพลงหรือไฟล์ PDF', importUrlBtn: 'นำเข้าจากลิงก์', importFileLabel: 'หรืออัปโหลดไฟล์ PDF, ข้อความ หรือ ChordPro', importFileBtn: 'นำเข้าไฟล์', importing: 'กำลังอ่านเพลง…',
                importHint: 'ตรวจสอบและแก้ไขได้ทั้งหมดก่อนบันทึก', importedNote: 'นำเข้าแล้ว ตรวจสอบรายละเอียดและคอร์ด แล้วกดบันทึก', importedAi: 'นำเข้าด้วย AI แล้ว ตรวจสอบรายละเอียดและคอร์ด แล้วกดบันทึก',
                warnNoChords: 'ไม่พบคอร์ด โปรดตรวจสอบเนื้อเพลง', warnAiFailed: 'AI อ่านไม่สำเร็จ จึงใช้ตัวอ่านพื้นฐานแทน', warnAiEmpty: 'AI ไม่ส่งเนื้อเพลงกลับมา จึงใช้ตัวอ่านพื้นฐานแทน',
                warnDuplicate: (title) => `มีเพลงชื่อ “${title}” อยู่ในคลังแล้ว`, importNeedInput: 'ใส่ลิงก์หรือเลือกไฟล์',
                suggest: 'เสนอแก้ไข', suggestTitle: 'เสนอการแก้ไขเพลงนี้', suggestHeading: 'เสนอการแก้ไข', suggestSend: 'ส่งข้อเสนอ', suggestIntro: 'การแก้ไขของคุณจะถูกส่งให้ผู้แก้ไขตรวจสอบ เพลงจะไม่เปลี่ยนจนกว่าจะได้รับอนุมัติ', suggestNote: 'เหตุผลที่เสนอแก้ไข (ไม่บังคับ)', suggestSender: 'ชื่อของคุณ (ไม่บังคับ)', suggestThanks: 'ขอบคุณ! ส่งข้อเสนอของคุณให้ผู้แก้ไขแล้ว',
        dupConfirm: (title) => `มีเพลงชื่อ “${title}” อยู่แล้ว ต้องการบันทึกเป็นอีกเพลงหนึ่งหรือไม่?`,
                songOne: 'เพลง', songMany: 'เพลง', emptyLibrary: 'ยังไม่มีเพลงในคลัง กดเพิ่มเพลงเพื่อเริ่มต้น', noMatches: 'ไม่พบเพลงที่ตรงกัน',
                unknownArtist: 'ไม่ระบุศิลปิน', hasThai: 'มีภาษาไทย', hasEnglish: 'มีภาษาอังกฤษ', noThai: 'ไม่มีชื่อภาษาไทย', noEnglish: 'ไม่มีชื่อภาษาอังกฤษ', chooseSong: 'เลือกเพลงจากคลังเพลงของคุณ', storedIn: 'บันทึกในคีย์',
                emptyHeading: 'คลังเพลงของคุณ', emptyCopy: 'เพิ่มเพลงพร้อมคีย์ต้นฉบับและคอร์ด เลือกเปลี่ยนคีย์ได้ทุกเมื่อ เพลงที่บันทึกไว้จะยังคงอยู่ในคีย์ต้นฉบับ',
                addFirst: 'เพิ่มเพลงแรกของคุณ', displayKey: 'คีย์ที่แสดง', transposeTo: 'ย้ายไปคีย์', resetKey: 'กลับไปคีย์ต้นฉบับ',
                semitoneUp: 'ขึ้นครึ่งเสียง', semitoneDown: 'ลงครึ่งเสียง', reset: 'รีเซ็ต', showChords: 'แสดงคอร์ด', hideChords: 'ซ่อนคอร์ด',
                confirmDelete: (title) => `ลบ “${title}” หรือไม่?`, requestFailed: 'คำขอล้มเหลว', networkError: 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้',
                signIn: 'เข้าสู่ระบบ', account: 'บัญชี',
                allSongs: 'เพลง', plans: 'แผนนมัสการ', homeHeading: 'ค้นหาเพลงนมัสการ', homeSub: 'ค้นหาจากชื่อเพลงหรือศิลปิน แล้วเปิดเนื้อเพลงและเลือกคีย์ที่ต้องการ',
                recentHeading: 'เพลงที่เพิ่มล่าสุด', browseAll: 'ดูเพลงทั้งหมด →', indexHeading: 'เพลง', backToIndex: '← เพลงทั้งหมด', songNotFound: 'ไม่พบเพลงนี้',
                infoHeading: 'ข้อมูลเพลง', listen: 'ฟังเพลง', downloads: 'ดาวน์โหลด', songNumber: 'หมายเลขเพลง', releaseDate: 'วันที่เผยแพร่', originalKey: 'คีย์ต้นฉบับ', artist: 'ศิลปิน', writers: 'ผู้แต่ง', translator: 'ผู้แปล', commaSeparated: 'คั่นชื่อด้วยเครื่องหมายจุลภาค',
            },
            // Burmese covers the core interface; anything missing falls back to English. Needs review by a native speaker.
            my: {
                tagline: 'ဝတ်ပြုချီးမြှင့်သီချင်းစာကြည့်တိုက်', addSong: 'သီချင်းထည့်ရန်', allLetters: 'အားလုံး', advanced: 'အဆင့်မြင့်ရှာဖွေမှု', searchIn: 'ရှာမည့်နေရာ', inTitle: 'ခေါင်းစဉ်နှင့် အနုပညာရှင်', inLyrics: 'သီချင်းစာသား', inCredits: 'ရေးသားသူနှင့် ဘာသာပြန်သူ', keyLabel: 'မူလကီး', hasLang: 'ဘာသာစကားဖြင့် ရှိသည်', reset: 'ပြန်စသည်', anyOption: 'အားလုံး', searchPlaceholder: 'သီချင်းရှာရန်', searchAria: 'သီချင်းရှာရန်',
                edit: 'ပြင်ရန်', delete: 'ဖျက်ရန်', editTitle: 'သီချင်းပြင်ရန်', deleteTitle: 'သီချင်းဖျက်ရန်', close: 'ပိတ်ရန်', save: 'သီချင်းသိမ်းရန်', cancel: 'မလုပ်တော့ပါ',
                fieldTitle: 'ခေါင်းစဉ်', addLanguage: '+ ဘာသာစကားထည့်ရန်', removeLanguage: 'ဤဘာသာစကားကို ဖယ်ရှားရန်', fieldKey: 'မူလကီး', fieldArtist: 'အနုပညာရှင်', fieldLyrics: 'သီချင်းစာသားနှင့် ကော့ဒ်များ',
                editSongHeading: 'သီချင်းပြင်ရန်', signIn: 'ဝင်ရောက်ရန်', account: 'အကောင့်', allSongs: 'သီချင်းစာရင်း', plans: 'ဝတ်ပြုအစီအစဉ်များ',
                homeHeading: 'ဝတ်ပြုသီချင်းရှာရန်', homeSub: 'ခေါင်းစဉ် သို့မဟုတ် အနုပညာရှင်ဖြင့်ရှာပြီး ကီးကိုရွေးပါ။', recentHeading: 'မကြာသေးမီက ထည့်ထားသည်များ',
                browseAll: 'သီချင်းအားလုံးကြည့်ရန် →', indexHeading: 'သီချင်းစာရင်း', backToIndex: '← သီချင်းအားလုံး', songNotFound: 'ဤသီချင်းကို မတွေ့ပါ။',
                songOne: 'သီချင်း', songMany: 'သီချင်း', noMatches: 'ကိုက်ညီသောသီချင်း မရှိပါ။', unknownArtist: 'အနုပညာရှင်မသိ', displayKey: 'ပြသည့်ကီး', transposeTo: 'ကီးပြောင်းရန်',
                resetKey: 'မူလကီးသို့ပြန်ရန်', reset: 'ပြန်သတ်မှတ်', showChords: 'ကော့ဒ်ပြရန်', hideChords: 'ကော့ဒ်ဖျောက်ရန်', infoHeading: 'သီချင်းအချက်အလက်', listen: 'နားထောင်ရန်', downloads: 'ဒေါင်းလုဒ်',
                songNumber: 'သီချင်းနံပါတ်', releaseDate: 'ထုတ်ဝေသည့်ရက်စွဲ', originalKey: 'မူလကီး', artist: 'အနုပညာရှင်', writers: 'ရေးသားသူများ', translator: 'ဘာသာပြန်သူ',
                requestFailed: 'တောင်းဆိုမှု မအောင်မြင်ပါ။', networkError: 'ဆာဗာသို့ မချိတ်ဆက်နိုင်ပါ။',
            },        };
        const serverErrors = {
            'Enter a title, an artist up to 200 characters, and a valid original key.': { th: 'กรุณากรอกชื่อเพลง ศิลปินไม่เกิน 200 ตัวอักษร และเลือกคีย์ต้นฉบับที่ถูกต้อง' },
            'The chart is too large.': { th: 'เนื้อเพลงมีขนาดใหญ่เกินไป' },
            'Invalid JSON request body.': { th: 'รูปแบบคำขอไม่ถูกต้อง' },
            'A valid song ID is required.': { th: 'ต้องระบุรหัสเพลงที่ถูกต้อง' },
            'Song not found.': { th: 'ไม่พบเพลง' },
            'Enter a valid Spotify or YouTube link.': { th: 'กรุณากรอกลิงก์ Spotify หรือ YouTube ที่ถูกต้อง' },
            'A song with that number already exists.': { th: 'มีเพลงหมายเลขนี้อยู่แล้ว' },
            'Method not allowed.': { th: 'ไม่รองรับวิธีการร้องขอนี้' },
            'Please sign in to continue.': { th: 'กรุณาเข้าสู่ระบบเพื่อดำเนินการต่อ' },
            'Your session expired. Reload the page and try again.': { th: 'เซสชันหมดอายุ กรุณารีโหลดหน้าแล้วลองอีกครั้ง' },
            'You do not have permission to do that.': { th: 'คุณไม่มีสิทธิ์ทำรายการนี้' },
            'The database is unavailable. Check the MySQL service, schema, credentials, and PDO MySQL extension.': { th: 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้' },
        };
        Object.assign(messages.en, { editorCredits: 'Credits and release details', editorMedia: 'Listening links and audio', editorLookup: 'Find song information' });
        Object.assign(messages.th, { editorCredits: 'เครดิตและรายละเอียดการเผยแพร่', editorMedia: 'ลิงก์ฟังเพลงและไฟล์เสียง', editorLookup: 'ค้นหาข้อมูลเพลง' });
        Object.assign(messages.en, { createCustom: 'Create custom song', customHeading: 'Custom song (C- number assigned on save)' });
        Object.assign(messages.th, { createCustom: 'สร้างเพลงเฉพาะใน Planner', customHeading: 'เพลงเฉพาะใน Planner (กำหนดหมายเลข C- เมื่อบันทึก)' });
        Object.assign(messages.en, { localEditHelp: 'Changes are saved only in this Planner instance, across its organizations. The source database is unchanged. Re-imports are blocked after a local edit to protect your work.', locallyEdited: 'Locally edited in this Planner instance', editorMedia: 'Listening links', offlineCacheError: 'The song was saved, but its offline copy could not be cleared. Reopen Play online to refresh it.' });
        Object.assign(messages.th, { localEditHelp: 'บันทึกการแก้ไขเฉพาะใน Planner นี้และใช้ร่วมกันทุกองค์กร ไม่เปลี่ยนฐานข้อมูลต้นทาง หลังแก้ไขจะป้องกันการนำเข้าทับเพื่อรักษาข้อมูลของคุณ', locallyEdited: 'แก้ไขเฉพาะใน Planner นี้', editorMedia: 'ลิงก์ฟังเพลง', offlineCacheError: 'บันทึกเพลงแล้ว แต่ล้างสำเนาออฟไลน์ไม่ได้ เปิดโหมดเล่นขณะออนไลน์อีกครั้งเพื่ออัปเดต' });
        Object.assign(messages.en, { upcomingHeading: 'Upcoming service', upcomingLoading: 'Loading service…', noOrganizationUpcoming: 'You are not part of an organization yet. Join an existing organization with an invitation, or create one to get started.', noDatedUpcoming: 'There are no upcoming dated services in your organizations.', joinCreateOrganization: 'Join or create an organization', viewServices: 'View services', backToService: (title) => `← Back to ${title}`, yourPositions: 'Your positions', noPosition: 'You are not assigned to this service.', setList: 'Set list', noScheduledSongs: 'No songs scheduled yet.', scheduledKey: 'Key', originalKeyShort: 'Original key', notes: 'Notes', openPlan: 'Open song plan', openSchedule: 'My schedule', pending: 'Pending', accepted: 'Accepted', declined: 'Declined' });
        Object.assign(messages.th, { upcomingHeading: 'การนมัสการที่กำลังจะมาถึง', upcomingLoading: 'กำลังโหลดการนมัสการ…', noOrganizationUpcoming: 'คุณยังไม่ได้เป็นสมาชิกขององค์กร เข้าร่วมองค์กรด้วยคำเชิญหรือสร้างองค์กรเพื่อเริ่มต้น', noDatedUpcoming: 'ไม่มีการนมัสการที่ระบุวันที่กำลังจะมาถึงในองค์กรของคุณ', joinCreateOrganization: 'เข้าร่วมหรือสร้างองค์กร', viewServices: 'ดูการนมัสการ', backToService: (title) => `← กลับไปยัง${title}`, yourPositions: 'ตำแหน่งของคุณ', noPosition: 'คุณยังไม่ได้รับมอบหมายในการนมัสการนี้', setList: 'ลำดับเพลง', noScheduledSongs: 'ยังไม่มีเพลงในแผนนี้', scheduledKey: 'คีย์', originalKeyShort: 'คีย์ต้นฉบับ', notes: 'บันทึก', openPlan: 'เปิดแผนเพลง', openSchedule: 'ตารางของฉัน', pending: 'รอตอบ', accepted: 'ตอบรับแล้ว', declined: 'ปฏิเสธแล้ว' });
        <?php if (!publicRegistrationEnabled()): ?>
        messages.en.noOrganizationUpcoming = 'You are not part of an organization yet. Ask your church for an invitation link.';
        messages.th.noOrganizationUpcoming = 'คุณยังไม่ได้เป็นสมาชิกขององค์กร กรุณาขอลิงก์เชิญจากคริสตจักรของคุณ';
        <?php endif; ?>
        Object.assign(messages.en, { songPlay: 'Play mode', exitSongPlay: 'Exit Play mode' });
        Object.assign(messages.th, { songPlay: 'โหมดนมัสการ', exitSongPlay: 'ออกจากโหมดนมัสการ' });
        Object.assign(messages.en, { chartColumns: 'Columns', columnsAuto: 'Auto', columnsOne: '1 column', columnsTwo: '2 columns' });
        Object.assign(messages.th, { chartColumns: 'คอลัมน์', columnsAuto: 'อัตโนมัติ', columnsOne: '1 คอลัมน์', columnsTwo: '2 คอลัมน์' });
        Object.assign(messages.en, { textSize: 'Text size' });
        Object.assign(messages.th, { textSize: 'ขนาดตัวอักษร' });
        Object.assign(messages.en, { controlsHeading: 'Song controls' });
        Object.assign(messages.th, { controlsHeading: 'ตัวควบคุมเพลง' });
        Object.assign(messages.en, { displayHeading: 'Display' });
        Object.assign(messages.th, { displayHeading: 'การแสดงผล' });
        Object.assign(messages.en, { songStatus: 'Status' });
        Object.assign(messages.th, { songStatus: 'สถานะ' });
        Object.assign(messages.en, { nashvilleNumbers: 'Nashville Numbers' });
        Object.assign(messages.th, { nashvilleNumbers: 'ตัวเลขแนชวิลล์' });
        Object.assign(messages.en, { chordsLabel: 'Chords' });
        Object.assign(messages.th, { chordsLabel: 'คอร์ด' });
        Object.assign(messages.en, { match_title: 'Title match', match_alternative: 'Alternative title', match_artist: 'Artist match', match_credits: 'Credit match', match_lyrics: 'Lyric match', match_similar: 'Similar title', match_exact: 'Search match' });
        Object.assign(messages.th, { match_title: 'ตรงกับชื่อเพลง', match_alternative: 'ชื่ออื่นของเพลง', match_artist: 'ตรงกับศิลปิน', match_credits: 'ตรงกับเครดิต', match_lyrics: 'ตรงกับเนื้อเพลง', match_similar: 'ชื่อเพลงใกล้เคียง', match_exact: 'ผลการค้นหา' });
        let lang = WL.ui;
        const MONTHS = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
        // Stored as yyyy-mm-dd; older free-text values such as "October 2016" map to the 1st of that month.
        const parseReleaseDate = (value) => {
            const text = String(value || '').trim();
            let m = text.match(/^(\d{4})-(\d{2})-(\d{2})$/);
            if (m) return { y: +m[1], m: +m[2], d: +m[3] };
            m = text.match(/^([A-Za-z]+)\.?\s+(\d{4})$/);
            if (m) {
                const idx = MONTHS.findIndex((name) => name.startsWith(m[1].toLowerCase().slice(0, 3)));
                if (idx >= 0 && m[1].length >= 3) return { y: +m[2], m: idx + 1, d: 1 };
            }
            m = text.match(/^(\d{4})$/);
            return m ? { y: +m[1], m: 1, d: 1 } : null;
        };
        const isoToDmy = (value) => {
            const p = parseReleaseDate(value);
            if (!p) return String(value || '');
            return `${String(p.d).padStart(2, '0')}/${String(p.m).padStart(2, '0')}/${p.y}`;
        };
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
        const formatMonthYear = (value) => {
            const p = parseReleaseDate(value);
            if (!p) return value || '';
            return new Date(Date.UTC(p.y, p.m - 1, 1)).toLocaleDateString(({ th: 'th-TH-u-ca-gregory', my: 'my-MM-u-ca-gregory' })[lang] || 'en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' });
        };
        const auth = { user: null, csrf: '' };
        let suggesting = false;
        function songTitle(song) { return song.display_title || song.title || ''; }
        function t(key, ...args) {
            const value = (messages[lang] || messages.en)[key] ?? messages.en[key] ?? key;
            return typeof value === 'function' ? value(...args) : value;
        }
        function countLabel(n) { return `${n} ${t(n === 1 ? 'songOne' : 'songMany')}`; }
        function errorText(message) { return serverErrors[message]?.[lang] || message || t('requestFailed'); }
        function applyStaticText() {
            document.documentElement.lang = lang;
            for (const node of document.querySelectorAll('[data-i18n]')) node.textContent = t(node.dataset.i18n);
            for (const node of document.querySelectorAll('[data-i18n-attr]')) {
                for (const pair of node.dataset.i18nAttr.split(',')) {
                    const [attribute, key] = pair.split(':');
                    node.setAttribute(attribute, t(key));
                }
            }
            if (ui.songForm) {
                ui.songForm.querySelector('[type="submit"]').textContent = t(suggesting ? 'suggestSend' : 'save');
                document.getElementById('cancelDialog').textContent = t('cancel');
                ui.dialogTitle.textContent = suggesting ? t('suggestHeading') : ui.songId.value ? t('editSongHeading') : t('customHeading');
            }
            const accountLink = document.getElementById('accountLink');
            accountLink.textContent = auth.user ? (auth.user.display_name || auth.user.username) : t('signIn');
            accountLink.title = auth.user ? t('account') : '';
            if (auth.user) accountLink.dataset.initial = Array.from(auth.user.display_name || auth.user.username)[0] || '';
            else delete accountLink.dataset.initial;
            const addSong = document.getElementById('addSong');
            addSong.classList.toggle('hidden', !canEdit());
            addSong.title = addSong.ariaLabel = t('addSong');
            document.getElementById('createCustomSong').classList.toggle('hidden', !canEdit());
        }
        function onLangChange() {
            lang = WL.ui;
            applyStaticText();
            if (PAGE === 'home') renderUpcoming();
            if (PAGE === 'song') {
                if (selectedSong) loadSong(selectedSong.id);
            } else {
                loadSongs();
            }
        }
        WL.mountUiPicker(document.getElementById('uiLangPicker'));
        WL.mountContentPicker(document.getElementById('contentLangPicker'));
        WL.onChange(onLangChange);
        if (ui.originalKey) {
            for (const key of sourceKeys) {
                const option = document.createElement('option');
                option.value = key;
                option.textContent = key;
                ui.originalKey.append(option);
            }
        }

        function pitchOf(key) { return pitchClasses[key.replace(/m$/, '')] ?? 0; }
        function preferFlats(key) { return key.includes('b') || flatKeys.has(key); }
        function transposeNote(note) {
            const pitch = pitchClasses[note];
            if (pitch === undefined) return note;
            const shift = (pitchOf(targetKey) - pitchOf(selectedSong.original_key) + 12) % 12;
            return (preferFlats(shownKey()) ? flatNotes : sharpNotes)[(pitch + shift) % 12];
        }
        function transposeChord(chord) {
            const match = chord.match(/^([A-G][#b]?)(.*)$/);
            if (!match) return chord;
            let suffix = match[2];
            const slash = suffix.match(/^(.*)\/([A-G][#b]?)$/);
            if (slash) suffix = `${slash[1]}/${transposeNote(slash[2])}`;
            return transposeNote(match[1]) + suffix;
        }
        function nashvilleNote(note) {
            const pitch = pitchClasses[note];
            if (pitch === undefined) return note;
            // Nashville uses the relative major as its reference for minor keys.
            const tonic = (pitchOf(targetKey) + (selectedSong.original_key.endsWith('m') ? 3 : 0)) % 12;
            return ['1', 'b2', '2', 'b3', '3', '4', '#4', '5', 'b6', '6', 'b7', '7'][(pitch - tonic + 12) % 12];
        }
        function displayChord(chord) {
            const transposed = transposeChord(chord);
            if (!nashvilleEnabled || !nashvilleMode) return transposed;
            const match = transposed.match(/^([A-G][#b]?)(.*)$/);
            if (!match) return transposed;
            const slash = match[2].match(/^(.*)\/([A-G][#b]?)$/);
            const suffix = (slash ? slash[1] : match[2]).replace(/\d/g, (digit) => '⁰¹²³⁴⁵⁶⁷⁸⁹'[Number(digit)]);
            return nashvilleNote(match[1]) + suffix + (slash ? `/${nashvilleNote(slash[2])}` : '');
        }
        function shownKey() { return `${targetKey}${selectedSong.original_key.endsWith('m') ? 'm' : ''}`; }
        const libraryLabels = {
            en: { tools: 'History, usage and song tools', usage: 'Service usage',
                similar: 'No exact match; showing similar titles.' },
            th: { tools: 'ประวัติ การใช้เพลง และเครื่องมือ', usage: 'ประวัติการใช้เพลง',
                similar: 'ไม่พบคำตรงกัน แสดงชื่อเพลงที่ใกล้เคียง' },
        };
        const lt = (key) => (libraryLabels[lang] || libraryLabels.en)[key] || key;
        Object.assign(libraryLabels.en, {
            lookup: 'Find song information', lookupHelp: 'Search saved songs by title and lyrics, and Apple by title/artist only. Review suggestions before applying. Lyrics are not sent to Apple.',
            fill: 'Fill empty fields and listening links', estimate: 'Use estimated key', suggestedKey: 'Use suggested key', preview: 'Apple audio preview',
            noMatches: 'No matching song information found.', review: 'Suggestions are not verified; confirm the recording and credits before saving.',
        });
        Object.assign(libraryLabels.th, {
            lookup: 'ค้นหาข้อมูลเพลง', lookupHelp: 'ค้นหาเพลงในคลังจากชื่อและเนื้อเพลง และค้นหา Apple ด้วยชื่อและศิลปินเท่านั้น ตรวจสอบก่อนนำไปใช้ เนื้อเพลงจะไม่ถูกส่งให้ Apple',
            fill: 'เติมช่องว่างและลิงก์ฟังเพลง', estimate: 'ใช้คีย์ที่คาดเดา', suggestedKey: 'ใช้คีย์ที่แนะนำ', preview: 'ตัวอย่างเสียง Apple',
            noMatches: 'ไม่พบข้อมูลเพลงที่ตรงกัน', review: 'ข้อมูลแนะนำยังไม่ยืนยัน กรุณาตรวจสอบเวอร์ชันและเครดิตก่อนบันทึก',
        });
        function libraryButton(label, fn) {
            const button = document.createElement('button');
            button.type = 'button'; button.className = 'button'; button.textContent = label;
            button.addEventListener('click', async () => {
                button.disabled = true;
                try { await fn(); } catch (error) { showEditorError(error.message); } finally { button.disabled = false; }
            });
            return button;
        }
        function showEditorError(message) {
            ui.status.textContent = message;
            const box = document.getElementById('editorError');
            if (box && ui.songDialog.open) box.textContent = message;
        }
        function renderSongTools() {
            const box = document.createElement('div'); box.className = 'transpose-bar song-tools';
            return box;
        }

        const directiveLabels = { chorus: 'Chorus', verse: 'Verse', bridge: 'Bridge', tab: 'Tab', grid: 'Grid' };
        const hiddenDirectives = new Set(['title', 't', 'subtitle', 'st', 'artist', 'key', 'capo', 'tempo', 'time', 'duration', 'album', 'year', 'copyright', 'composer', 'lyricist', 'meta', 'define', 'chord', 'new_song', 'ns', 'columns', 'col', 'np', 'new_page', 'npp', 'ng', 'new_physical_page', 'column_break', 'cb_']);

        function parseDirective(line) {
            const match = line.trim().match(/^\{\s*([^:}\s]*)\s*[: ]?\s*([^}]*)\}$/);
            if (!match) return null;
            const name = match[1].toLowerCase();
            const arg = match[2].trim();
            const start = name.match(/^(?:start_of_|so)(chorus|verse|bridge|tab|grid|c|v|b|t|g)$/);
            if (start) {
                const kind = { c: 'chorus', v: 'verse', b: 'bridge', t: 'tab', g: 'grid' }[start[1]] || start[1];
                return { type: 'start', kind, text: arg || directiveLabels[kind] };
            }
            if (/^(?:end_of_|eo)(chorus|verse|bridge|tab|grid|c|v|b|t|g)$/.test(name)) return { type: 'end' };
            if (['comment', 'c', 'comment_italic', 'ci', 'comment_box', 'cb', 'highlight', 'guitar_comment', 'gc'].includes(name)) return { type: 'comment', text: arg };
            if (hiddenDirectives.has(name)) return { type: 'hidden' };
            // Bare tags such as {Verse 1} or {Chorus} become section labels.
            return { type: 'comment', text: `${match[1]} ${arg}`.trim(), section: true };
        }

        function renderLyricLine(line, inChorus) {
            const row = document.createElement('div');
            row.className = inChorus ? 'line in-chorus' : 'line';
            const parts = line.match(/\[[^\]]*\]|\{[^}]*\}|[^\[{]+|[\[{]/g) || [];
            const segments = [];
            let current = { chord: '', text: '' };
            for (const part of parts) {
                if (part.length > 1 && part.startsWith('[') && part.endsWith(']')) {
                    if (current.chord || current.text) segments.push(current);
                    current = { chord: part.slice(1, -1).trim(), text: '' };
                } else if (part.length > 1 && part.startsWith('{') && part.endsWith('}')) {
                    if (current.chord || current.text) segments.push(current);
                    segments.push({ chord: '', text: '', comment: part.slice(1, -1).replace(/^\s*(?:c|comment)\s*:\s*/i, '').trim() });
                    current = { chord: '', text: '' };
                } else {
                    current.text += part;
                }
            }
            if (current.chord || current.text) segments.push(current);
            const showChords = !chordsHidden && segments.some((segment) => segment.chord);
            if (segments.some((segment) => segment.chord || /[/|%]/.test(segment.text)) && segments.every((segment) => segment.comment === undefined && /^[\s/|:.\-%]*$/.test(segment.text))) row.classList.add('chord-only');
            if (!segments.length) row.classList.add('blank');
            for (const segment of segments) {
                const node = document.createElement('span');
                if (segment.comment !== undefined) {
                    node.className = 'inline-comment';
                    node.textContent = segment.comment;
                    row.append(node);
                    continue;
                }
                node.className = 'seg';
                if (showChords) {
                    const chord = document.createElement('span');
                    chord.className = 'chord';
                    chord.textContent = segment.chord ? displayChord(segment.chord) : '';
                    node.append(chord);
                }
                const text = document.createElement('span');
                text.className = 'seg-text';
                text.textContent = segment.text;
                node.append(text);
                row.append(node);
            }
            return row;
        }

        // Section markers (verse, chorus, bridge, intro ...) start a new block so two-column layouts only break between sections.
        const sectionWords = /\b(verse|chorus|pre-?chorus|bridge|intro|outro|ending|tag|interlude|instrumental|refrain|turnaround|coda|vamp)\b|ท่อน|ฮุก|อินโทร|บริดจ์|ดนตรี/i;
        function isSectionMarker(directive) {
            if (directive.type === 'start') return true;
            return directive.type === 'comment' && !!directive.text && (!!directive.section || sectionWords.test(directive.text));
        }

        function renderLyrics(text, lineGroups = []) {
            const output = document.createElement('div');
            output.className = 'lyrics';
            const lines = String(text || '').replace(/\r\n?/g, '\n').split('\n');
            const grouped = lines.some((line) => { const d = parseDirective(line); return d && isSectionMarker(d); });
            let target = output;
            let lineGroup = null, groupId = null;
            const openSection = () => {
                if (!grouped) return;
                target = Object.assign(document.createElement('div'), { className: 'lyric-section' });
                output.append(target);
            };
            openSection();
            let inChorus = false;
            for (const [index, line] of lines.entries()) {
                const directive = parseDirective(line);
                if (directive) {
                    lineGroup = null;
                    if (isSectionMarker(directive) && target.childElementCount) openSection();
                    if (directive.type === 'start') {
                        inChorus = directive.kind === 'chorus';
                        if (directive.text) target.append(Object.assign(document.createElement('div'), { className: 'section-label', textContent: directive.text }));
                    } else if (directive.type === 'end') {
                        inChorus = false;
                    } else if (directive.type === 'comment' && directive.text) {
                        target.append(Object.assign(document.createElement('div'), { className: directive.section ? 'section-label' : 'comment', textContent: directive.text }));
                    }
                    continue;
                }
                const id = lineGroups[index] ?? index;
                if (!lineGroup || groupId !== id) {
                    lineGroup = Object.assign(document.createElement('div'), { className: 'lyric-line-group' });
                    target.append(lineGroup);
                    groupId = id;
                }
                lineGroup.append(renderLyricLine(line, inChorus));
            }
            if (chordsHidden) {
                for (const section of grouped ? Array.from(output.children) : [output]) {
                    const chordLines = Array.from(section.querySelectorAll('.line.chord-only'));
                    if (!chordLines.length) continue;
                    chordLines.forEach((line) => line.remove());
                    section.querySelectorAll('.lyric-line-group').forEach((group) => { if (!group.childElementCount) group.remove(); });
                    if (section !== output && !Array.from(section.querySelectorAll('.line')).some((line) => line.textContent.trim())) section.remove();
                }
            }
            return output;
        }

        let listState = { rendered: 0, matched: 0, hasMore: false, loading: false, token: 0, letter: '', active: '', letters: [], query: '' };
        function renderLetterNav() {
            const nav = document.getElementById('letterNav');
            if (!nav) return;
            nav.replaceChildren();
            if (listState.letters.length < 2 && !listState.active) return;
            const chip = (value, label) => {
                const button = document.createElement('a');
                button.href = '#';
                button.textContent = label;
                if (listState.active === value) button.setAttribute('aria-current', 'true');
                button.addEventListener('click', (event) => { event.preventDefault(); listState.active = value; loadSongs(); });
                nav.append(button);
            };
            chip('', t('allLetters'));
            for (const { letter } of listState.letters) chip(letter || '#', letter || '#');
        }

        function renderList() {
            if (!ui.songList) return;
            ui.songList.replaceChildren();
            listState.rendered = 0;
            listState.letter = '';
            if (ui.visibleCount) ui.visibleCount.textContent = countLabel(listState.matched || songs.length);
            if (!songs.length) {
                const empty = document.createElement('div');
                empty.className = 'empty-list';
                empty.textContent = ui.search?.value.trim() ? t('noMatches') : t('emptyLibrary');
                ui.songList.append(empty);
                return;
            }
            appendRows();
        }

        function appendRows() {
            for (const song of songs.slice(listState.rendered)) {
                if (PAGE === 'songs') {
                    const letter = song.initial || (Array.from(songTitle(song).trim())[0] || '#').toUpperCase();
                    if (letter !== listState.letter) {
                        listState.letter = letter;
                        const head = document.createElement('div');
                        head.className = 'letter-head';
                        head.textContent = letter;
                        ui.songList.append(head);
                    }
                }
                const row = document.createElement('a');
                row.className = 'song-row';
                row.href = `song?id=${encodeURIComponent(song.id)}`;
                const labels = document.createElement('span');
                const title = document.createElement('span');
                title.className = 'song-row-title';
                WLSearch.highlight(title, songTitle(song), listState.query);
                const artist = document.createElement('span');
                artist.className = 'song-row-artist';
                artist.textContent = song.artist || t('unknownArtist');
                if (song.alt_title) artist.textContent = `${song.alt_title} · ${artist.textContent}`;
                WLSearch.highlight(artist, artist.textContent, listState.query);
                labels.append(title, artist);
                if (song.display_number) {
                    const number = document.createElement('span');
                    number.className = 'source-meta';
                    number.textContent = `#${song.display_number}`;
                    labels.prepend(number);
                }
                if (song.match && listState.query) {
                    const match = document.createElement('span'); match.className = 'search-match';
                    const label = document.createElement('span'); label.className = 'match-label';
                    label.textContent = t(`match_${song.match.kind}`);
                    const snippet = document.createElement('span');
                    if (song.match.lang) snippet.lang = song.match.lang;
                    WLSearch.highlight(snippet, song.match.text, song.match.kind === 'similar' ? '' : listState.query);
                    match.append(label, snippet); labels.append(match);
                }
                const key = document.createElement('span');
                key.className = 'song-row-key';
                key.textContent = song.original_key;
                const langs = document.createElement('span');
                langs.className = 'song-row-langs';
                for (const meta of WL.SONG_LANGUAGES) {
                    const present = (song.langs || []).includes(meta.code);
                    if (!present && !WL.content.includes(meta.code)) continue;
                    const badge = document.createElement('span');
                    badge.className = `lang-badge${present ? '' : ' off'}`;
                    badge.textContent = meta.short;
                    badge.title = `${meta.name}${present ? '' : ' ✗'}`;
                    langs.append(badge);
                }                row.append(labels, langs, key);
                ui.songList.append(row);
            }
            listState.rendered = songs.length;
        }

        let songPlaying = false;
        let songPlayScroll = 0;
        let playColumnMode = 'auto';
        let displayControlsOpen = false;
        function setSongPlaying(playing) {
            if (playing && !selectedSong) return;
            if (playing) songPlayScroll = window.scrollY;
            if (!playing) playColumnMode = WLChartLayout.getMode();
            songPlaying = playing;
            document.body.classList.toggle('single-song-playing', playing);
            WLChartLayout.setMode(playing ? playColumnMode : 'auto');
            if (selectedSong) renderSong();
            document.getElementById('songPlay')?.setAttribute('aria-pressed', String(playing));
            if (playing) {
                window.scrollTo(0, 0);
                document.getElementById('exitSongPlay')?.focus({ preventScroll: true });
            } else {
                document.getElementById('songPlay')?.focus({ preventScroll: true });
                window.scrollTo(0, songPlayScroll);
            }
        }
        document.getElementById('songPlay')?.addEventListener('click', () => setSongPlaying(true));
        document.getElementById('exitSongPlay')?.addEventListener('click', () => setSongPlaying(false));
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && songPlaying && !document.querySelector('dialog[open]')) {
                event.preventDefault();
                setSongPlaying(false);
            }
        });

        function renderSong() {
            if (!ui.songView) return;
            const focusedControl = document.activeElement?.closest('.play-chart-controls') ? document.activeElement.id : '';
            document.querySelector('.single-play-settings')?.replaceChildren();
            document.getElementById('songPlay')?.classList.toggle('hidden', !selectedSong);
            if (!selectedSong && songPlaying) setSongPlaying(false);
            ui.toolbarActions.classList.toggle('hidden', !selectedSong || !canEdit());
            document.getElementById('deleteCustomSong').classList.toggle('hidden', !selectedSong?.is_custom || !canEdit());
            document.getElementById('suggestSong').classList.add('hidden');
            if (!selectedSong && document.getElementById('serverSong')) return;
            ui.songView.replaceChildren();
            if (!selectedSong) {
                ui.sourceMeta.textContent = '';
                ui.songView.className = 'reader';
                if (songMissing) ui.songView.append(Object.assign(document.createElement('div'), { className: 'empty-list', textContent: t('songNotFound') }));
                return;
            }
            ui.sourceMeta.textContent = '';
            ui.songView.className = 'reader';
            const heading = document.createElement('div');
            heading.className = 'song-heading';
            const identity = document.createElement('div');
            const title = document.createElement('h1');
            title.textContent = songTitle(selectedSong);
            identity.append(title);
            if (selectedSong.artist) {
                const artist = document.createElement('p');
                artist.className = 'song-artist';
                artist.textContent = selectedSong.artist;
                identity.append(artist);
            }
            const key = document.createElement('div');
            key.className = 'current-key';
            key.textContent = shownKey();
            heading.append(identity, key);

            const primaryControls = document.createElement('div');
            primaryControls.className = 'transpose-bar song-primary-controls';
            const label = document.createElement('label');
            label.htmlFor = 'targetKey';
            label.textContent = t('displayKey');
            const select = document.createElement('select');
            select.id = 'targetKey';
            select.setAttribute('aria-label', t('transposeTo'));
            for (const root of keyRoots) {
                const option = document.createElement('option');
                option.value = root;
                option.textContent = root;
                option.selected = root === targetKey;
                select.append(option);
            }
            select.addEventListener('change', () => { targetKey = select.value; renderSong(); });
            const keyControl = document.createElement('div');
            keyControl.className = 'chart-layout-control';
            keyControl.append(label, select);
            const toggle = document.createElement('label');
            toggle.className = 'chart-layout-control chord-switch';
            const chordLabel = document.createElement('span');
            chordLabel.textContent = t('chordsLabel');
            const chordSwitch = document.createElement('input');
            chordSwitch.type = 'checkbox';
            chordSwitch.id = 'chordSwitch';
            chordSwitch.setAttribute('role', 'switch');
            chordSwitch.checked = !chordsHidden;
            chordSwitch.addEventListener('change', () => {
                chordsHidden = !chordSwitch.checked;
                renderSong();
                document.getElementById('chordSwitch')?.focus({ preventScroll: true });
            });
            toggle.append(chordLabel, chordSwitch);
            const playControls = songPlaying || <?= $embed && isset($_GET['play']) ? 'true' : 'false' ?>;
            if (<?= $embed ? 'true' : 'false' ?>) {
                // Set list songs use the key chosen in the plan.
                primaryControls.append(toggle);
            } else {
                primaryControls.append(keyControl, toggle);
            }
            let numberControl = null;
            if (nashvilleEnabled) {
                numberControl = document.createElement('label');
                numberControl.className = 'chart-layout-control chord-switch';
                const numberLabel = document.createElement('span');
                numberLabel.textContent = t('nashvilleNumbers');
                const numberSwitch = document.createElement('input');
                numberSwitch.type = 'checkbox';
                numberSwitch.id = 'nashvilleSwitch';
                numberSwitch.setAttribute('role', 'switch');
                numberSwitch.checked = nashvilleMode;
                numberSwitch.addEventListener('change', () => {
                    nashvilleMode = numberSwitch.checked;
                    try { sessionStorage.setItem(`wl_nashville_${auth.user.id}`, nashvilleMode ? '1' : '0'); }
                    catch (error) { console.warn('Could not remember Nashville display mode', error); }
                    renderSong();
                    document.getElementById('nashvilleSwitch')?.focus({ preventScroll: true });
                });
                numberControl.append(numberLabel, numberSwitch);
            }
            const displayControls = document.createElement('details');
            displayControls.className = 'chart-display-controls';
            displayControls.open = displayControlsOpen;
            displayControls.addEventListener('toggle', () => { displayControlsOpen = displayControls.open; });
            const displaySummary = document.createElement('summary');
            displaySummary.textContent = t('displayHeading');
            const displayList = document.createElement('div');
            displayList.className = 'display-control-list';
            if (numberControl) displayList.append(numberControl);
            const columnControl = document.createElement('label');
            columnControl.className = 'chart-layout-control';
            const columnLabel = document.createElement('span');
            columnLabel.textContent = t('chartColumns');
            const columnSelect = document.createElement('select');
            columnSelect.id = 'chartColumns';
            columnSelect.setAttribute('aria-label', t('chartColumns'));
            for (const [value, key] of [['auto', 'columnsAuto'], ['1', 'columnsOne'], ['2', 'columnsTwo']]) {
                columnSelect.append(new Option(t(key), value));
            }
            columnSelect.value = WLChartLayout.getMode();
            columnSelect.addEventListener('change', () => WLChartLayout.setMode(columnSelect.value));
            columnControl.append(columnLabel, columnSelect);
            if (playControls) displayList.append(columnControl);
            const zoomControl = document.createElement('label');
            zoomControl.className = 'chart-layout-control';
            const zoomLabel = document.createElement('span');
            zoomLabel.textContent = t('textSize');
            const zoomSelect = document.createElement('select');
            zoomSelect.id = 'textZoom';
            zoomSelect.setAttribute('aria-label', t('textSize'));
            for (const value of [75, 100, 125, 150, 175, 200]) {
                zoomSelect.append(new Option(`${value}%`, String(value)));
            }
            zoomSelect.value = String(textZoom);
            zoomSelect.addEventListener('change', () => {
                textZoom = Number(zoomSelect.value);
                ui.songView.style.setProperty('--chart-zoom', String(textZoom / 100));
                WLChartLayout.refresh();
            });
            zoomControl.append(zoomLabel, zoomSelect);
            if (playControls) displayList.append(zoomControl);
            ui.songView.style.setProperty('--chart-zoom', String(playControls ? textZoom / 100 : 1));
            displayControls.append(displaySummary, displayList);
            const main = document.createElement('div');
            main.className = 'song-main';
            if (playControls) {
                primaryControls.className = 'transpose-bar play-chart-controls';
                primaryControls.setAttribute('role', 'group');
                primaryControls.setAttribute('aria-label', t('displayHeading'));
                for (const [node, path] of [
                    [columnLabel, 'M3 3h7v18H3zM14 3h7v18h-7z'],
                    [zoomLabel, 'M3 5h12M9 5v16M5 21h8M16 13h6M19 10v6'],
                ]) {
                    node.className = 'play-control-label';
                    node.title = node.textContent;
                    const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                    icon.setAttribute('viewBox', '0 0 24 24');
                    icon.setAttribute('class', 'play-control-icon');
                    icon.setAttribute('fill', 'none');
                    icon.setAttribute('stroke', 'currentColor');
                    icon.setAttribute('stroke-width', '1.8');
                    icon.setAttribute('aria-hidden', 'true');
                    const shape = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                    shape.setAttribute('d', path);
                    icon.append(shape);
                    node.replaceChildren(icon);
                }
                primaryControls.append(...displayList.children);
                if (songPlaying) document.querySelector('.single-play-settings').append(primaryControls);
                else main.append(primaryControls);
                main.append(heading);
            } else {
                main.append(heading, primaryControls);
                if (nashvilleEnabled) main.append(displayControls);
            }
            const lyrics = renderLyrics(selectedSong.lyrics, selectedSong.lyric_line_groups);
            main.append(lyrics);
            const layout = document.createElement('div');
            layout.className = 'song-layout';
            layout.append(main);
            if (!songPlaying && !<?= $embed ? 'true' : 'false' ?>) {
                const sidebar = document.createElement('div');
                sidebar.className = 'song-sidebar';
                sidebar.append(renderInfo(selectedSong));
                layout.append(sidebar);
            }
            ui.songView.append(layout);
            WLChartLayout.observe(lyrics);
            if (focusedControl) document.getElementById(focusedControl)?.focus({ preventScroll: true });
        }

        function searchLink(text) {
            const link = document.createElement('a');
            link.href = `songs?q=${encodeURIComponent(text)}`;
            link.textContent = text;
            return link;
        }

        function renderInfo(song) {
            const aside = document.createElement('details');
            aside.className = 'song-info';
            aside.setAttribute('aria-label', t('infoHeading'));
            const heading = document.createElement('summary');
            heading.className = 'song-panel-heading';
            heading.textContent = t('infoHeading');
            const content = document.createElement('div');
            content.className = 'song-info-content';
            aside.append(heading, content);
            const add = (label, value, linked) => {
                const items = linked ? String(value || '').split(/\s*[,،;]\s*/).filter(Boolean) : [];
                if (linked ? !items.length : !value) return;
                const row = document.createElement('div');
                row.className = 'info-row';
                const name = document.createElement('span');
                name.className = 'info-label';
                name.textContent = label;
                const body = document.createElement('span');
                body.className = 'info-value';
                if (linked) {
                    items.forEach((item, index) => {
                        if (index) body.append(', ');
                        body.append(searchLink(item));
                    });
                } else {
                    body.textContent = value;
                }
                row.append(name, body);
                content.append(row);
            };
            add(t('songNumber'), song.display_number);
            if (song.local_edited_at) add(t('songStatus'), t('locallyEdited'));
            add(t('releaseDate'), formatMonthYear(song.release_date));
            add(t('originalKey'), song.original_key);
            add(t('artist'), song.artist, true);
            add(t('writers'), song.writers, true);
            add(t('translator'), song.translator, true);
            const listen = [];
            for (const [code, version] of Object.entries(song.versions || {})) {
                if (version.spotify) listen.push([version.spotify, `Spotify (${WL.name(code)})`]);
                if (version.youtube) listen.push([version.youtube, `YouTube (${WL.name(code)})`]);
                if (version.preview_url) listen.push([version.preview_url, `${lt('preview')} (${WL.name(code)})`]);
            }
            for (const code of song.audio || []) listen.push([`audio.php?id=${encodeURIComponent(song.id)}&lang=${encodeURIComponent(code)}`, `MP3 (${WL.name(code)})`]);
            if (listen.length) {
                const row = document.createElement('div');
                row.className = 'info-row';
                const name = document.createElement('span');
                name.className = 'info-label';
                name.textContent = t('listen');
                const body = document.createElement('span');
                body.className = 'info-value download-list';
                for (const [url, label] of listen) {
                    const link = document.createElement('a');
                    link.href = url;
                    link.textContent = label;
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                    body.append(link);
                }
                row.append(name, body);
                content.append(row);
            }
            const files = Object.keys(downloadFormats);
            {
                const row = document.createElement('div');
                row.className = 'info-row';
                const name = document.createElement('span');
                name.className = 'info-label';
                name.textContent = t('downloads');
                const body = document.createElement('span');
                body.className = 'info-value download-list';
                for (const format of files) {
                    const link = document.createElement('a');
                    link.href = `download.php?id=${encodeURIComponent(song.id)}&format=${format}&langs=${(song.shown_langs || []).join(',')}`;
                    if (format === 'pdf') link.addEventListener('click', (event) => { event.preventDefault(); downloadPdf(song); });
                    link.textContent = downloadFormats[format];
                    body.append(link);
                }
                row.append(name, body);
                content.append(row);
            }
            return aside;
        }

        const downloadFormats = { txt: 'ProChord (.txt)', pdf: 'PDF', pptx: 'PowerPoint (.pptx)', pro: 'ProPresenter 7 (.pro)' };

        // Renders the chart (original key, chords above lyrics) to canvas pages and wraps them in a PDF. Done in the browser so Thai shaping is correct.
        function buildSongPdf(song) {
            const W = 1240, H = 1754, M = Math.floor(W / 21), LH = 44, CH = 30, GAP = 70; // A4: at most 1 cm margins.
            const sans = '"Noto Sans Thai", "Noto Sans Myanmar", "Myanmar Text", "Tahoma", "Segoe UI", sans-serif';
            const measure = document.createElement('canvas').getContext('2d');
            const widthOf = (value, font) => { measure.font = font; return measure.measureText(value).width; };

            // 1. Parse the chart into items with measured sizes; section markers start a new block.
            const items = [];
            const lines = String(song.lyrics || '').replace(/\r\n?/g, '\n').split('\n');
            const sectioned = lines.some((line) => { const d = parseDirective(line); return d && isSectionMarker(d); });
            for (const line of lines) {
                const directive = parseDirective(line);
                if (directive) {
                    if ((directive.type === 'start' || directive.type === 'comment') && directive.text) {
                        items.push({ kind: 'label', text: directive.text, h: 54, w: widthOf(directive.text, `700 26px ${sans}`), starts: isSectionMarker(directive) });
                    }
                    continue;
                }
                const segments = [];
                let current = { chord: '', text: '' };
                for (const part of line.match(/\[[^\]]*\]|\{[^}]*\}|[^\[{]+|[\[{]/g) || []) {
                    if (part.length > 1 && part[0] === '[' && part.endsWith(']')) {
                        if (current.chord || current.text) segments.push(current);
                        current = { chord: part.slice(1, -1).trim(), text: '' };
                    } else if (part.length > 1 && part[0] === '{' && part.endsWith('}')) {
                        continue;
                    } else current.text += part;
                }
                if (current.chord || current.text) segments.push(current);
                if (!segments.length) { items.push({ kind: 'blank', h: 24, w: 0 }); continue; }
                const hasChords = segments.some((s) => s.chord);
                let w = 0;
                for (const segment of segments) {
                    w += Math.max(widthOf(segment.text, `400 30px ${sans}`), segment.chord ? widthOf(segment.chord, `700 26px ${sans}`) + 14 : 0);
                }
                items.push({ kind: 'line', segments, hasChords, h: LH + (hasChords ? CH : 0), w });
            }

            // 2. Two columns whenever the widest line fits a half-width column; otherwise one.
            const halfWidth = (W - 2 * M - GAP) / 2;
            const widest = Math.max(0, ...items.map((item) => item.w));
            // Shrink the type slightly (down to 82%) before giving up on two columns.
            const scale = widest <= halfWidth ? 1 : (halfWidth / widest >= 0.82 ? Math.floor((halfWidth / widest) * 100) / 100 : 1);
            const cols = widest * scale <= halfWidth ? 2 : 1;
            const bodyFont = `400 ${Math.round(30 * scale)}px ${sans}`, chordFont = `700 ${Math.round(26 * scale)}px ${sans}`;
            const colWidth = cols === 2 ? halfWidth : W - 2 * M;
            const blocks = [];
            for (const item of items) {
                const last = blocks[blocks.length - 1];
                if (!last || !sectioned || (item.kind === 'label' && item.starts && last.length)) blocks.push([item]);
                else last.push(item);
            }
            const headerEnd = M + 64 + 56;
            const layout = (cap) => {
                const placed = [];
                let page = 0, col = 0, y = headerEnd;
                const top = () => (page === 0 ? headerEnd : M);
                const bottom = () => Math.min(H - M, top() + cap);
                const nextColumn = () => { col++; if (col >= cols) { col = 0; page++; } y = top(); };
                const put = (item) => {
                    if (y + item.h > bottom() && y > top()) nextColumn();
                    if (item.kind === 'blank' && y === top()) return;
                    placed.push({ page, col, y, item });
                    y += item.h;
                };
                for (const block of blocks) {
                    const height = block.reduce((sum, item) => sum + item.h, 0);
                    if (y + height > bottom() && y > top() && height <= bottom() - top()) nextColumn();
                    block.forEach(put);
                }
                return placed;
            };
            const full = H - M - headerEnd;
            const total = items.reduce((sum, item) => sum + item.h, 0);
            // Balance the columns when the whole song fits on one page.
            let placed = layout(full);
            if (placed.every((p) => p.page === 0)) {
                for (let cap = Math.ceil(total / cols); cap < full; cap += LH / 2) {
                    const trial = layout(cap);
                    if (trial.every((p) => p.page === 0)) { placed = trial; break; }
                }
            }

            // 3. Draw.
            const pages = [];
            const pageCount = placed.reduce((max, p) => Math.max(max, p.page), 0) + 1;
            for (let i = 0; i < pageCount; i++) {
                const canvas = document.createElement('canvas');
                canvas.width = W; canvas.height = H;
                const c = canvas.getContext('2d');
                c.fillStyle = '#fff'; c.fillRect(0, 0, W, H);
                c.textBaseline = 'alphabetic';
                pages.push(canvas);
            }
            let ctx = pages[0].getContext('2d');
            const text = (value, x, baseline, font, color) => { ctx.font = font; ctx.fillStyle = color; ctx.fillText(value, x, baseline); };
            text(songTitle(song), M, M + 44, `700 52px ${sans}`, '#252B49');
            text([song.artist, song.original_key ? `Key: ${song.original_key}` : '', `#${song.display_number}`].filter(Boolean).join('   •   '), M, M + 64 + 24, `400 28px ${sans}`, '#555');
            for (const { page, col, y, item } of placed) {
                ctx = pages[page].getContext('2d');
                const left = M + col * (colWidth + GAP);
                if (item.kind === 'label') {
                    text(item.text, left, y + 14 + 28, `700 26px ${sans}`, '#252B49');
                } else if (item.kind === 'line') {
                    const base = y + (item.hasChords ? CH : 0);
                    let x = left;
                    for (const segment of item.segments) {
                        const textWidth = widthOf(segment.text, bodyFont);
                        const chordWidth = segment.chord ? widthOf(segment.chord, chordFont) + 14 : 0;
                        if (segment.chord) text(segment.chord, x, base, chordFont, '#B3203A');
                        text(segment.text, x, base + 34, bodyFont, '#222');
                        x += Math.max(textWidth, chordWidth);
                    }
                }
            }

            const encoder = new TextEncoder();
            const parts = [];
            const offsets = [];
            let length = 0;
            const push = (chunk) => { const bytes = typeof chunk === 'string' ? encoder.encode(chunk) : chunk; parts.push(bytes); length += bytes.length; };
            const begin = (n) => { offsets[n] = length; };
            const count = pages.length;
            push('%PDF-1.4\n');
            begin(1); push('1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n');
            begin(2); push(`2 0 obj\n<< /Type /Pages /Count ${count} /Kids [${pages.map((_, i) => `${3 + i * 3} 0 R`).join(' ')}] >>\nendobj\n`);
            pages.forEach((page, i) => {
                const base = 3 + i * 3;
                const b64 = page.toDataURL('image/jpeg', 0.88).split(',')[1];
                const binary = atob(b64);
                const jpeg = new Uint8Array(binary.length);
                for (let k = 0; k < binary.length; k++) jpeg[k] = binary.charCodeAt(k);
                const content = `q 595 0 0 842 0 0 cm /Im0 Do Q`;
                begin(base); push(`${base} 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /XObject << /Im0 ${base + 1} 0 R >> >> /Contents ${base + 2} 0 R >>\nendobj\n`);
                begin(base + 1); push(`${base + 1} 0 obj\n<< /Type /XObject /Subtype /Image /Width ${W} /Height ${H} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.length} >>\nstream\n`); push(jpeg); push('\nendstream\nendobj\n');
                begin(base + 2); push(`${base + 2} 0 obj\n<< /Length ${content.length} >>\nstream\n${content}\nendstream\nendobj\n`);
            });
            const objects = 2 + count * 3;
            const xref = length;
            push(`xref\n0 ${objects + 1}\n0000000000 65535 f \n`);
            for (let n = 1; n <= objects; n++) push(`${String(offsets[n]).padStart(10, '0')} 00000 n \n`);
            push(`trailer\n<< /Size ${objects + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`);
            const out = new Uint8Array(length);
            let pos = 0;
            for (const chunk of parts) { out.set(chunk, pos); pos += chunk.length; }
            return out;
        }

        async function downloadPdf(song) {
            try {
                if (document.fonts?.ready) await document.fonts.ready;
                const url = URL.createObjectURL(new Blob([buildSongPdf(song)], { type: 'application/pdf' }));
                const link = Object.assign(document.createElement('a'), { href: url, download: `${song.display_number} ${songTitle(song).replace(/[\\/:*?"<>|]+/g, ' ')}.pdf` });
                document.body.append(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 10000);
            } catch (error) {
                ui.status.textContent = t('requestFailed');
            }
        }
        function canEdit() { return document.documentElement.dataset.offline !== 'true' && Boolean(auth.user) && ['admin', 'editor'].includes(auth.user.role); }

        async function loadAuth() {
            try {
                const response = await fetch('auth.php?action=me', { credentials: 'same-origin' });
                const result = await response.json();
                auth.user = result.user || null;
                auth.csrf = result.csrf || '';
                auth.captcha = result.captcha || null;
                nashvilleEnabled = !!auth.user && result.prefs?.enable_nashville === true;
                nashvilleMode = false;
                if (nashvilleEnabled) {
                    try { nashvilleMode = sessionStorage.getItem(`wl_nashville_${auth.user.id}`) === '1'; }
                    catch (error) { console.warn('Could not read Nashville display mode', error); }
                }
                if (result.offline === true) {
                    document.documentElement.dataset.offline = 'true';
                    const notify = () => document.dispatchEvent(new CustomEvent('wl-offline-status', { detail: { offline: true, saved_at: result.saved_at } }));
                    if (window.WLPwa) notify();
                    else window.addEventListener('load', notify, { once: true });
                }
                WL.init(result);
                lang = WL.ui;
            } catch (error) {
                auth.user = null;
                nashvilleEnabled = false;
                nashvilleMode = false;
            }
        }

        async function api(options = {}, query = '', url = 'api.php') {
            let response;
            try {
                response = await fetch(`${url}${query}`, {
                    ...options,
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': auth.csrf, ...(options.headers || {}) },
                });
            } catch (error) {
                throw new Error(t('networkError'));
            }
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                if (response.status === 401 || response.status === 403) {
                    await loadAuth();
                    applyStaticText();
                    renderPage();
                }
                throw Object.assign(new Error(errorText(result.error)), { code: result.code, data: result });
            }
            return result;
        }

        function renderPage() {
            renderList();
            renderLetterNav();
            renderSong();
        }

        function renderUpcoming() {
            const card = document.getElementById('upcomingService');
            if (!card) return;
            card.replaceChildren();
            const element = (tag, text, className = '') => {
                const node = document.createElement(tag);
                node.textContent = text;
                if (className) node.className = className;
                return node;
            };
            if (upcomingError) {
                card.append(element('p', upcomingError, 'editor-error'));
                return;
            }
            if (upcomingService === undefined) {
                card.append(element('p', t('upcomingLoading')));
                return;
            }
            if (upcomingService === null) {
                if (!HOME_ORGANIZATIONS.length) {
                    card.append(element('p', t('noOrganizationUpcoming')));
                    <?php if (publicRegistrationEnabled()): ?>
                    const link = element('a', t('joinCreateOrganization'), 'button button-primary');
                    link.href = 'schedule.php';
                    card.append(link);
                    <?php endif; ?>
                    return;
                }
                card.append(element('p', t('noDatedUpcoming')));
                for (const organization of HOME_ORGANIZATIONS) {
                    card.append(element('h3', organization.name));
                    const actions = document.createElement('div');
                    actions.className = 'upcoming-actions';
                    const servicesLink = element('a', t('viewServices'), 'button button-primary');
                    servicesLink.href = `organization_services.php?org=${encodeURIComponent(organization.id)}`;
                    actions.append(servicesLink);
                    if (organization.level !== 'viewer') {
                        const scheduleLink = element('a', t('openSchedule'), 'button');
                        scheduleLink.href = `schedule.php?org=${encodeURIComponent(organization.id)}`;
                        actions.append(scheduleLink);
                    }
                    card.append(actions);
                }
                return;
            }
            const service = upcomingService;
            const date = service.service_date.replace(/^(\d{4})-(\d{2})-(\d{2})$/, '$3/$2/$1');
            const time = String(service.service_time || '').slice(0, 5);
            card.append(element('h2', service.title), element('p', [service.organization, date, time].filter(Boolean).join(' · ')));
            card.append(element('h3', t('yourPositions')));
            if (service.assignments.length) {
                for (const assignment of service.assignments) {
                    card.append(element('p', `${assignment.team} – ${assignment.position} · ${t(assignment.status)}`));
                }
            } else {
                card.append(element('p', t('noPosition')));
            }
            if (service.can_view_songs) {
            card.append(element('h3', t('setList')));
            if (service.songs.length) {
                const list = document.createElement('ol');
                list.className = 'upcoming-songs';
                for (const song of service.songs) {
                    const item = document.createElement('li');
                    const row = document.createElement('div');
                    row.className = 'upcoming-song';
                    const title = [lang, ...WL.content].map((code) => song.titles?.[code]).find(Boolean) || Object.values(song.titles || {}).find(Boolean) || song.title;
                    const key = song.key || song.original_key;
                    const songLink = element('a', title, 'back-link');
                    const songParams = new URLSearchParams({
                        id: String(song.song_id),
                        org: String(service.org_id),
                        service: String(service.id),
                    });
                    if (key) songParams.set('key', key);
                    songLink.href = `song?${songParams}`;
                    row.append(songLink, element('span', key ? `${t(song.key ? 'scheduledKey' : 'originalKeyShort')}: ${key}` : '', 'upcoming-key'));
                    item.append(row);
                    if (song.artist) item.append(element('span', song.artist, 'song-row-artist'));
                    list.append(item);
                }
                card.append(list);
            } else {
                card.append(element('p', t('noScheduledSongs')));
            }
            }
            if (service.notes) card.append(element('h3', t('notes')), element('p', service.notes, 'notes'));
            const actions = document.createElement('div');
            actions.className = 'upcoming-actions';
            const servicesLink = element('a', t('viewServices'), 'button button-primary');
            servicesLink.href = `organization_services.php?org=${encodeURIComponent(service.org_id)}&service=${encodeURIComponent(service.id)}`;
            actions.append(servicesLink);
            const organization = HOME_ORGANIZATIONS.find((item) => item.id === Number(service.org_id));
            if (organization && organization.level !== 'viewer') {
                const scheduleLink = element('a', t('openSchedule'), 'button');
                scheduleLink.href = `schedule.php?org=${encodeURIComponent(organization.id)}`;
                actions.append(scheduleLink);
            }
            card.append(actions);
        }

        async function loadUpcoming() {
            try {
                upcomingService = (await api({}, '?action=upcoming', 'services.php')).service;
                upcomingError = '';
            } catch (error) {
                upcomingError = error.message;
            }
            renderUpcoming();
        }

        const PAGE_SIZE = 50;
        function advancedQuery() {
            const panel = document.getElementById('advPanel');
            if (!panel || panel.classList.contains('hidden')) return '';
            const scopes = [...panel.querySelectorAll('input[name=in]:checked')].map((box) => box.value);
            return `&in=${encodeURIComponent(scopes.join(',') || 'title')}&key=${encodeURIComponent(document.getElementById('advKey').value)}&has=${encodeURIComponent(document.getElementById('advHas').value)}`;
        }
        function setupAdvanced() {
            const toggle = document.getElementById('advToggle');
            if (!toggle) return;
            const panel = document.getElementById('advPanel');
            const keySelect = document.getElementById('advKey');
            const hasSelect = document.getElementById('advHas');
            const fill = () => {
                const key = keySelect.value, has = hasSelect.value;
                keySelect.replaceChildren(new Option(t('anyOption'), ''), ...sourceKeys.map((k) => new Option(k, k)));
                hasSelect.replaceChildren(new Option(t('anyOption'), ''), ...WL.SONG_LANGUAGES.map((l) => new Option(l.name, l.code)));
                keySelect.value = key; hasSelect.value = has;
            };
            fill();
            WL.onChange(fill);
            const reload = () => { listState.active = ''; clearTimeout(searchTimer); searchTimer = setTimeout(loadSongs, 120); };
            toggle.addEventListener('click', () => {
                const open = panel.classList.toggle('hidden') === false;
                toggle.setAttribute('aria-expanded', String(open));
                reload();
            });
            panel.addEventListener('change', reload);
            document.getElementById('advReset').addEventListener('click', () => {
                for (const box of panel.querySelectorAll('input[name=in]')) box.checked = box.value === 'title';
                keySelect.value = ''; hasSelect.value = '';
                reload();
            });
        }
        let sentinelObserver;
        async function loadSongs(more = false) {
            if (!<?= $canAccessSongs ? 'true' : 'false' ?>) return;
            if (PAGE === 'home') {
                if (!navigator.onLine || document.documentElement.dataset.offline === 'true') return;
                try {
                    songs = (await api({}, `?recent=10&langs=${WL.content.join(",")}&ui=${lang}`)).songs;
                    listState.matched = 0;
                    renderList();
                    ui.status.textContent = '';
                } catch (error) { ui.status.textContent = error.message; }
                return;
            }
            if (more && (listState.loading || !listState.hasMore)) return;
            const token = more ? listState.token : ++listState.token;
            listState.loading = true;
            ui.songList?.setAttribute('aria-busy', 'true');
            try {
                const offset = more ? songs.length : 0;
                const query = ui.search.value.trim();
                const data = await api({}, `?langs=${WL.content.join(",")}&ui=${lang}&q=${encodeURIComponent(query)}&limit=${PAGE_SIZE}&offset=${offset}&letter=${encodeURIComponent(listState.active)}${advancedQuery()}`);
                if (token !== listState.token) return;
                listState.query = query;
                listState.hasMore = !!data.has_more;
                listState.matched = data.matched ?? data.songs.length;
                if (data.letters) {
                    listState.letters = data.letters;
                    if (listState.active && !data.letters.some((l) => (l.letter || '#') === listState.active)) listState.active = '';
                    renderLetterNav();
                }
                if (more) {
                    songs = songs.concat(data.songs);
                    appendRows();
                } else {
                    songs = data.songs;
                    renderList();
                }
                ui.status.textContent = data.fuzzy ? lt('similar') : countLabel(listState.matched);
                watchSentinel();
            } catch (error) {
                if (token === listState.token) ui.status.textContent = error.message;
            } finally {
                if (token === listState.token) {
                    listState.loading = false;
                    ui.songList?.setAttribute('aria-busy', 'false');
                }
            }
        }

        // An invisible marker after the list: when it scrolls into view the next page is fetched.
        function watchSentinel() {
            if (!ui.songList || !('IntersectionObserver' in window)) return;
            let sentinel = document.getElementById('listSentinel');
            if (!sentinel) {
                sentinel = document.createElement('div');
                sentinel.id = 'listSentinel';
                sentinel.style.height = '1px';
                ui.songList.after(sentinel);
                sentinelObserver = new IntersectionObserver((entries) => { if (entries.some((e) => e.isIntersecting)) loadSongs(true); }, { rootMargin: '600px 0px' });
                sentinelObserver.observe(sentinel);
            } else {
                // Re-check visibility after each page: a short list may leave the marker on screen.
                sentinelObserver.unobserve(sentinel);
                sentinelObserver.observe(sentinel);
            }
        }

        async function loadServiceContext(songId) {
            const backLink = document.getElementById('backToService');
            const songsLink = document.getElementById('backToSongs');
            if (backLink) {
                backLink.hidden = true;
                backLink.removeAttribute('href');
                backLink.textContent = '';
            }
            if (songsLink) songsLink.hidden = false;
            const params = new URLSearchParams(location.search);
            if (params.has('embed') || params.has('new')) return null;
            const orgIdText = params.get('org') || '';
            const serviceIdText = params.get('service') || '';
            if (!/^[1-9]\d*$/.test(orgIdText) || !/^[1-9]\d*$/.test(serviceIdText)) return null;
            const requestedOrgId = Number(orgIdText);
            const requestedServiceId = Number(serviceIdText);
            if (!Number.isSafeInteger(requestedOrgId) || !Number.isSafeInteger(requestedServiceId)) return null;
            try {
                const service = (await api({}, `?id=${encodeURIComponent(requestedServiceId)}`, 'services.php')).service;
                if (!service || Number(service.id) !== requestedServiceId || Number(service.org_id) !== requestedOrgId) return null;
                const scheduledSong = (service.songs || []).find((song) => Number(song.song_id) === Number(songId));
                if (!scheduledSong) return null;
                if (backLink) {
                    const returnParams = new URLSearchParams({ org: String(service.org_id), service: String(service.id) });
                    backLink.href = `organization_services.php?${returnParams}`;
                    backLink.textContent = t('backToService', service.title);
                    backLink.hidden = false;
                }
                if (songsLink) songsLink.hidden = true;
                return scheduledSong;
            } catch (error) {
                return null;
            }
        }

        async function loadSong(id) {
            try {
                const [songResult, scheduledSong] = await Promise.all([
                    api({ cache: 'no-store' }, `?id=${encodeURIComponent(id)}&langs=${WL.content.join(",")}&ui=${lang}${new URLSearchParams(location.search).has('play') ? '&play=1' : ''}`),
                    loadServiceContext(id),
                ]);
                selectedSong = songResult.song;
                songMissing = false;
                targetKey = selectedSong.original_key.replace(/m$/, '');
                const wanted = (new URLSearchParams(location.search).get('key') || '').replace(/m$/, '');
                if (wanted && sourceKeys.includes(wanted)) targetKey = wanted;
                if (scheduledSong) {
                    const scheduledKey = String(scheduledSong.key || selectedSong.original_key || '').replace(/m$/, '');
                    if (sourceKeys.includes(scheduledKey)) targetKey = scheduledKey;
                }
                document.title = `${songTitle(selectedSong)} – ${t('brand')}`;
                renderSong();
                return;
            } catch (error) {
                selectedSong = null;
                songMissing = true;
                ui.status.textContent = error.message;
            }
            renderSong();
        }

        // The editor holds one version (title, links, chart) per language and shows one at a time.
        let editVersions = {};
        let editLang = '';
        let editAudio = new Set();
        let pendingAudio = null;
        let editHash = '';
        async function audioCall(action, init) {
            const response = await fetch(`audio.php?action=${action}`, { method: 'POST', credentials: 'same-origin', ...init, headers: { 'X-CSRF-Token': auth.csrf, ...(init.headers || {}) } });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.error || t('networkError'));
            return result;
        }
        // One MP3 per language: play or replace it for existing songs; a new song gets the MP3 found by the importer once it is saved.
        function renderAudioRow() {
            const box = ui.audioRow;
            box.replaceChildren();
            box.classList.toggle('hidden', suggesting);
            if (suggesting) return;
            const label = document.createElement('label');
            label.textContent = `${t('audioMp3')} (${WL.name(editLang)})`;
            box.append(label);
            const id = ui.songId.value;
            if (!id) {
                const note = document.createElement('p');
                note.className = 'muted';
                note.textContent = pendingAudio?.urls.length && pendingAudio.lang === editLang ? t('audioPending') : t('audioSaveFirst');
                box.append(note);
                return;
            }
            const lang = editLang;
            if (editAudio.has(lang)) {
                const player = document.createElement('audio');
                player.controls = true;
                player.preload = 'none';
                player.src = `audio.php?id=${encodeURIComponent(id)}&lang=${encodeURIComponent(lang)}`;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'button button-danger';
                remove.textContent = t('audioRemove');
                remove.addEventListener('click', async () => {
                    if (!window.confirm(t('audioConfirm'))) return;
                    try {
                        await audioCall('delete', { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ song_id: Number(id), lang }) });
                        editAudio.delete(lang);
                        renderAudioRow();
                    } catch (error) { ui.status.textContent = error.message; }
                });
                box.append(player, remove);
            }
            const pick = document.createElement('input');
            pick.type = 'file';
            pick.accept = 'audio/mpeg,.mp3';
            pick.setAttribute('aria-label', t('audioPick'));
            pick.addEventListener('change', async () => {
                const file = pick.files[0];
                if (!file) return;
                ui.status.textContent = t('audioUploading');
                pick.disabled = true;
                const bar = document.createElement('progress');
                bar.max = 100;
                bar.value = 0;
                bar.style.cssText = 'width:100%;height:14px';
                box.append(bar);
                try {
                    // Sent in small pieces: servers often cap uploads at a few MB.
                    const size = 700000;
                    const total = Math.max(1, Math.ceil(file.size / size));
                    const token = Array.from(crypto.getRandomValues(new Uint8Array(12)), (v) => v.toString(16).padStart(2, '0')).join('');
                    for (let index = 0; index < total; index++) {
                        const body = new FormData();
                        body.append('song_id', id);
                        body.append('lang', lang);
                        body.append('token', token);
                        body.append('index', index);
                        body.append('total', total);
                        body.append('name', file.name);
                        body.append('file', file.slice(index * size, (index + 1) * size), 'part');
                        await audioCall('chunk', { body });
                        const percent = Math.round(((index + 1) / total) * 100);
                        bar.value = percent;
                        ui.status.textContent = `${t('audioUploading')} ${percent}%`;
                    }
                    editAudio.add(lang);
                    ui.status.textContent = '';
                } catch (error) { ui.status.textContent = error.message; }
                renderAudioRow();
            });
            box.append(pick);
        }
        function saveActiveVersion() {
            if (!editLang || !editVersions[editLang]) return;
            editVersions[editLang] = { title: ui.verTitle.value, spotify: ui.verSpotify.value, youtube: ui.verYoutube.value, preview_url: ui.verPreview.value, lyrics: ui.verLyrics.value };
        }
        function showVersion(code) {
            saveActiveVersion();
            editLang = code;
            const version = editVersions[code] || {};
            ui.verTitle.value = version.title || '';
            ui.verSpotify.value = version.spotify || '';
            ui.verYoutube.value = version.youtube || '';
            ui.verPreview.value = version.preview_url || '';
            ui.verLyrics.value = version.lyrics || '';
            renderVersionBar();
            ui.audioRow.classList.add('hidden');
        }
        function renderVersionBar() {
            ui.verTabs.replaceChildren();
            for (const code of Object.keys(editVersions)) {
                const tab = document.createElement('button');
                tab.type = 'button';
                tab.setAttribute('role', 'tab');
                tab.setAttribute('aria-selected', String(code === editLang));
                tab.id = `version-tab-${code}`;
                tab.tabIndex = code === editLang ? 0 : -1;
                tab.setAttribute('aria-controls', 'versionPanel');
                tab.textContent = WL.nativeName(code);
                tab.addEventListener('click', () => { showVersion(code); document.getElementById(`version-tab-${code}`)?.focus(); });
                ui.verTabs.append(tab);
            }
            document.getElementById('versionPanel').setAttribute('aria-labelledby', `version-tab-${editLang}`);
            ui.verAdd.replaceChildren(new Option(t('addLanguage'), ''));
            for (const meta of WL.SONG_LANGUAGES) if (!editVersions[meta.code]) ui.verAdd.append(new Option(`${meta.native} · ${meta.name}`, meta.code));
            ui.verAdd.classList.toggle('hidden', ui.verAdd.options.length < 2);
            ui.verRemove.classList.toggle('hidden', Object.keys(editVersions).length < 2);
        }

        function openEditor(song = null, note = '', suggest = false) {
            lookupGeneration++;
            for (const section of document.querySelectorAll('#songForm details')) section.open = false;
            document.getElementById('editorLookup').classList.add('hidden');
            document.getElementById('editorError').textContent = '';
            suggesting = suggest;
            document.getElementById('suggestFields').classList.toggle('hidden', !suggest);
            document.getElementById('suggestNote').value = '';
            document.getElementById('suggestSender').value = '';
            for (const id of ['suggestSender', 'suggestSenderLabel']) document.getElementById(id).classList.toggle('hidden', !!auth.user);
            if (suggest && !auth.user && auth.captcha) Captcha.mount(document.getElementById('suggestCaptcha'), auth.captcha);
            ui.songForm.querySelector('[type="submit"]').textContent = t(suggest ? 'suggestSend' : 'save');
            document.getElementById('draftNote').textContent = note || t('localEditHelp');
            ui.songId.value = song?.id || '';
            editHash = song?.edit_hash || '';
            ui.dialogTitle.textContent = suggest ? t('suggestHeading') : song?.id ? t('editSongHeading') : t('customHeading');
            ui.artist.value = song?.artist || '';
            ui.originalKey.value = song?.original_key || 'C';
            ui.writers.value = song?.writers || '';
            ui.translator.value = song?.translator || '';
            ui.releaseDate.value = isoToDmy(song?.release_date);
            editVersions = {};
            editAudio = new Set(song?.id ? song.audio || [] : []);
            pendingAudio = !song?.id && song?.audio?.length ? { urls: song.audio, lang: song.audio_lang || '' } : null;
            for (const [code, version] of Object.entries(song?.versions || {})) editVersions[code] = { ...version };
            if (!Object.keys(editVersions).length) editVersions[WL.content[0]] = { title: '', spotify: '', youtube: '', lyrics: '' };
            editLang = '';
            showVersion(WL.content.find((code) => editVersions[code]) || Object.keys(editVersions)[0]);
            ui.status.textContent = '';
            ui.songDialog.showModal();
            ui.verTitle.focus();
        }
        let lookupGeneration = 0;
        function renderLookup() {
            const box = document.getElementById('songLookup');
            box.replaceChildren();
            if (suggesting || !canEdit()) return;
            document.querySelector('label[for="verPreview"]').textContent = lt('preview');
            const results = document.createElement('div');
            const note = document.createElement('p'); note.textContent = lt('lookupHelp');
            box.append(note, libraryButton(lt('lookup'), async () => {
                const generation = lookupGeneration;
                const lookupLang = editLang;
                const data = await api({ method: 'POST', body: JSON.stringify({ title: ui.verTitle.value, artist: ui.artist.value, lyrics: ui.verLyrics.value.slice(0, 5000) }) }, '', 'song_lookup.php');
                if (generation !== lookupGeneration || lookupLang !== editLang) return;
                results.replaceChildren();
                for (const warning of [lt('review'), ...data.warnings]) {
                    const p = document.createElement('p'); p.textContent = warning; results.append(p);
                }
                if (data.estimated_key) {
                    const p = document.createElement('p'); p.textContent = `${data.estimated_key.description} (${data.estimated_key.value})`;
                    results.append(p, libraryButton(lt('estimate'), () => {
                        if (generation === lookupGeneration && lookupLang === editLang) ui.originalKey.value = data.estimated_key.value;
                    }));
                }
                if (!data.candidates.length) {
                    const p = document.createElement('p'); p.textContent = lt('noMatches'); results.append(p);
                }
                for (const candidate of data.candidates) {
                    const card = document.createElement('section'); card.style.cssText = 'border:1px solid #d5d8dc;padding:12px;margin:12px 0';
                    const title = document.createElement('h3'); title.textContent = `${candidate.title} — ${candidate.artist || ''} (${candidate.source})`;
                    const details = document.createElement('p');
                    details.textContent = [candidate.writers, candidate.translator, candidate.release_date, candidate.match?.description].filter(Boolean).join(' · ');
                    card.append(title, details);
                    for (const url of candidate.source_urls || []) {
                        if (!/^https?:\/\//i.test(url)) continue;
                        const link = document.createElement('a'); link.href = url; link.textContent = url; link.target = '_blank'; link.rel = 'noopener noreferrer';
                        card.append(link, document.createElement('br'));
                    }
                    for (const audio of candidate.audio || []) {
                        const link = document.createElement('a'); link.href = audio.url; link.textContent = audio.label; link.target = '_blank'; link.rel = 'noopener noreferrer';
                        card.append(link, document.createElement('br'));
                    }
                    card.append(libraryButton(lt('fill'), () => {
                        if (generation !== lookupGeneration || lookupLang !== editLang) { renderLookup(); return; }
                        for (const key of ['artist', 'writers', 'translator']) if (!ui[key].value.trim() && candidate[key]) ui[key].value = candidate[key];
                        if (!ui.releaseDate.value.trim() && candidate.release_date) ui.releaseDate.value = isoToDmy(candidate.release_date);
                        const version = candidate.versions?.[editLang] || candidate;
                        if (!ui.verYoutube.value && version.youtube) ui.verYoutube.value = version.youtube;
                        if (!ui.verSpotify.value && version.spotify) ui.verSpotify.value = version.spotify;
                        const preview = (candidate.audio || []).find((a) => a.kind === 'preview');
                        if (!ui.verPreview.value && preview) ui.verPreview.value = preview.url;
                        document.getElementById('editorCredits').open = true;
                        document.getElementById('editorMedia').open = true;
                    }));
                    if (candidate.original_key) card.append(libraryButton(`${lt('suggestedKey')} (${candidate.original_key})`, () => {
                        if (generation === lookupGeneration && lookupLang === editLang) ui.originalKey.value = candidate.original_key;
                    }));
                    results.append(card);
                }
            }), results);
        }
        if (ui.verAdd) {
            ui.verAdd.addEventListener('change', () => {
                const code = ui.verAdd.value;
                if (!code) return;
                saveActiveVersion();
                editVersions[code] = { title: '', spotify: '', youtube: '', lyrics: '' };
                showVersion(code);
            });
            ui.verRemove.addEventListener('click', () => {
                if (Object.keys(editVersions).length < 2) return;
                delete editVersions[editLang];
                const next = Object.keys(editVersions)[0];
                editLang = '';
                showVersion(next);
            });
        }
        if (PAGE === 'songs') setupAdvanced();
        if (ui.search) {
            ui.search.addEventListener('input', () => {
                if (PAGE !== 'songs') return;
                clearTimeout(searchTimer);
                listState.active = ''; searchTimer = setTimeout(loadSongs, 180);
            });
        }

        if (PAGE === 'song') {
            const params = new URLSearchParams(location.search);
            const isNew = params.has('new');
            let saved = false;
            document.getElementById('editSong').addEventListener('click', () => selectedSong && openEditor(selectedSong));
            document.getElementById('deleteCustomSong').addEventListener('click', async (event) => {
                if (!selectedSong?.is_custom || !confirm(t('confirmDelete', songTitle(selectedSong)))) return;
                event.currentTarget.disabled = true;
                try {
                    await api({ method: 'DELETE', body: JSON.stringify({ id: selectedSong.id }) });
                    location.href = 'songs';
                } catch (error) { ui.status.textContent = error.message; event.target.disabled = false; }
            });
            document.getElementById('suggestSong').addEventListener('click', () => {
                if (selectedSong) openEditor(selectedSong, '', true);
            });
            document.getElementById('closeDialog').addEventListener('click', () => ui.songDialog.close());
            document.getElementById('cancelDialog').addEventListener('click', () => ui.songDialog.close());
            ui.songDialog.addEventListener('close', () => { if (isNew && !saved) location.href = './'; });
            ui.songForm.addEventListener('invalid', (event) => {
                for (let section = event.target.closest('details'); section; section = section.parentElement.closest('details')) section.open = true;
            }, true);
            ui.songForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                const id = ui.songId.value;
                const releaseIso = dmyToIso(ui.releaseDate.value);
                if (releaseIso === null) {
                    showEditorError('dd/mm/yyyy');
                    document.getElementById('editorCredits').open = true;
                    ui.releaseDate.focus();
                    return;
                }
                saveActiveVersion();
                const payload = { artist: ui.artist.value, original_key: ui.originalKey.value, writers: ui.writers.value, translator: ui.translator.value, release_date: releaseIso, versions: editVersions, expected_hash: editHash };
                if (suggesting) {
                    try {
                        await api({ method: 'POST', body: JSON.stringify({ ...payload, song_id: Number(id), note: document.getElementById('suggestNote').value, sender: document.getElementById('suggestSender').value,                         website: document.getElementById('suggestWebsite').value, captcha: Captcha.token(document.getElementById('suggestCaptcha')) }) }, '', 'suggest.php?action=create');
                        saved = true;
                        ui.songDialog.close();
                        ui.status.textContent = t('suggestThanks');
                    } catch (error) {
                                                Captcha.reset(document.getElementById('suggestCaptcha'));
                                                showEditorError(error.message);
                    }
                    return;
                }
                const send = () => api({ method: id ? 'PUT' : 'POST', body: JSON.stringify({ ...payload, ...(id ? { id: Number(id) } : {}) }) });
                const saveButton = ui.songForm.querySelector('[type="submit"]');
                saveButton.disabled = true;
                try {
                    const result = await send();
                    saved = true;
                    ui.songDialog.close();
                    if (window.caches) {
                        try {
                            const cache = await caches.open('wl-songs-v3');
                            const requests = await cache.keys();
                            await Promise.all(requests.filter((request) => new URL(request.url).searchParams.get('id') === String(id)).map((request) => cache.delete(request)));
                        } catch (error) {
                            console.warn('Local song saved but offline cache invalidation failed.', error);
                            ui.status.textContent = t('offlineCacheError');
                        }
                    }
                    if (id) await loadSong(id);
                    else location.href = `song?id=${encodeURIComponent(result.id)}`;
                } catch (error) {
                    showEditorError(error.message);
                } finally {
                    saveButton.disabled = false;
                }
            });
        }

        const addDialog = document.getElementById('addDialog');
        const importStatus = document.getElementById('importStatus');
        const osdResults = document.getElementById('osdResults');
        const osdSearchInput = document.getElementById('osdSearch');
        async function osdCall(url, init = {}) {
            const response = await fetch(url, { credentials: 'same-origin', ...init, headers: { 'X-CSRF-Token': auth.csrf, ...(init.headers || {}) } });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.error || t('networkError'));
            return result;
        }
        function osdLangParams() {
            return `ui=${encodeURIComponent(lang)}&langs=${encodeURIComponent(WL.content.join(','))}`;
        }
        function osdLibraryLink(id, label) {
            const link = document.createElement('a');
            link.className = 'button small';
            link.href = `song?id=${encodeURIComponent(id)}`;
            link.textContent = label;
            return link;
        }
        // Each result from the source can be previewed read-only and imported; songs already copied in link to the local library instead.
        function osdRow(song) {
            const item = document.createElement('div');
            item.className = 'osd-item';
            const row = document.createElement('div');
            row.className = 'osd-row';
            const info = document.createElement('div');
            info.className = 'grow';
            const name = document.createElement('strong');
            name.textContent = song.title;
            const meta = document.createElement('span');
            meta.className = 'muted';
            meta.textContent = [song.artist, song.original_key].filter(Boolean).join(' · ');
            info.append(name, meta);
            const preview = document.createElement('div');
            preview.className = 'osd-preview hidden';
            let previewLanguages = '';
            const previewButton = document.createElement('button');
            previewButton.type = 'button';
            previewButton.className = 'button small';
            previewButton.textContent = t('osdPreview');
            previewButton.addEventListener('click', async () => {
                const languageParams = osdLangParams();
                if (!preview.classList.contains('hidden') && previewLanguages === languageParams) { preview.classList.add('hidden'); return; }
                if (previewLanguages !== languageParams) {
                    previewButton.disabled = true;
                    preview.replaceChildren();
                    importStatus.textContent = t('osdPreviewLoading');
                    try {
                        const result = await osdCall(`osd_import.php?action=preview&id=${encodeURIComponent(song.source_song_id)}&${languageParams}`);
                        if (languageParams !== osdLangParams()) { previewButton.disabled = false; importStatus.textContent = ''; return; }
                        for (const [code, version] of Object.entries(result.song.versions)) {
                            const heading = document.createElement('strong');
                            heading.textContent = version.title ? `${version.title} (${code.toUpperCase()})` : code.toUpperCase();
                            const chart = document.createElement('pre');
                            chart.className = 'osd-preview-chart';
                            chart.textContent = version.lyrics;
                            preview.append(heading, chart);
                        }
                        previewLanguages = languageParams;
                        importStatus.textContent = '';
                    } catch (error) {
                        importStatus.textContent = errorText(error.message);
                        previewButton.disabled = false;
                        return;
                    }
                    previewButton.disabled = false;
                }
                preview.classList.remove('hidden');
            });
            let action;
            if (song.local_id) {
                action = osdLibraryLink(song.local_id, t('osdInLibrary'));
            } else {
                action = document.createElement('button');
                action.type = 'button';
                action.className = 'button small button-primary';
                action.textContent = t('osdImport');
                action.addEventListener('click', async () => {
                    action.disabled = true;
                    importStatus.textContent = '';
                    try {
                        const result = await osdCall('osd_import.php?action=import', {
                            method: 'POST', headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ source_song_id: song.source_song_id, langs: [...WL.content] }),
                        });
                        action.replaceWith(osdLibraryLink(result.song.id, t('osdImported')));
                        if (PAGE !== 'song') loadSongs();
                    } catch (error) {
                        importStatus.textContent = errorText(error.message);
                        action.disabled = false;
                    }
                });
            }
            row.append(info, previewButton, action);
            item.append(row, preview);
            return item;
        }
        WL.onChange(() => {
            for (const preview of osdResults.querySelectorAll('.osd-preview')) preview.classList.add('hidden');
        });
        document.getElementById('osdSearchForm').addEventListener('submit', async (event) => {
            event.preventDefault();
            const query = osdSearchInput.value.trim();
            if (!query) return;
            importStatus.textContent = t('osdSearching');
            osdResults.replaceChildren();
            try {
                const { songs } = await osdCall(`osd_import.php?action=search&q=${encodeURIComponent(query)}&${osdLangParams()}`);
                if (osdSearchInput.value.trim() !== query) return;
                importStatus.textContent = songs.length ? '' : t('noMatches');
                osdResults.replaceChildren(...songs.map(osdRow));
            } catch (error) {
                importStatus.textContent = errorText(error.message);
            }
        });
        document.getElementById('addSong').addEventListener('click', () => { importStatus.textContent = ''; addDialog.showModal(); osdSearchInput.focus(); });
        document.getElementById('closeAdd').addEventListener('click', () => addDialog.close());

        applyStaticText();
        const authReady = loadAuth().then(() => { applyStaticText(); renderPage(); if (PAGE === 'home') loadUpcoming(); });
        if (PAGE === 'song') {
            const params = new URLSearchParams(location.search);
            if (params.has('new')) {
                authReady.then(() => {
                    if (!canEdit()) { location.replace('songs'); return; }
                    openEditor();
                });
            } else {
                authReady.then(() => loadSong(params.get('id')));
            }
        } else {
            if (PAGE === 'songs') ui.search.value = new URLSearchParams(location.search).get('q') || '';
            authReady.then(() => loadSongs());
        }
    </script>
<script src="assets/pwa.js" defer></script>
</body>
</html>