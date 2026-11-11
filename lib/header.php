<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/branding.php';
require_once __DIR__ . '/languages.php';
require_once __DIR__ . '/orgs.php';

// Shared site header and footer. Labels, sign-in state and which links appear are handled by assets/header.js.
// $active identifies the current page; organization links use the selected membership.
// Account preferences live in a disclosure; song-language mounts stay available on every page.

function renderHeader(string $active = '', array $options = []): void
{
    $current = static fn (string $name): string => $active === $name ? ' aria-current="page"' : '';
    $note = true;
    $publicPage = in_array(basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')), ['login.php', 'signup.php', 'policies.php', 'setup.php'], true);
    $headerUser = $publicPage ? null : currentUser();
    $showSongs = $headerUser !== null && canAccessSongs(db(), $headerUser);
    $showContent = in_array(basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')), ['songs.php', 'song.php', 'plan.php'], true);
    $headerOrgs = $headerUser ? userOrgs(db(), (int) $headerUser['id']) : [];
    $selectedOrg = null;
    foreach ($headerOrgs as $org) {
        if ($selectedOrg === null || (int) $org['id'] === (int) ($_GET['org'] ?? 0)) $selectedOrg = $org;
        if ((int) $org['id'] === (int) ($_GET['org'] ?? 0)) break;
    }
    $orgQuery = $selectedOrg ? '?org=' . (int) $selectedOrg['id'] : '';
    $orgLevel = $selectedOrg['level'] ?? '';
    $orgAdmin = in_array($orgLevel, ['admin', 'owner'], true);
    $orgPlanner = in_array($orgLevel, ['scheduler', 'admin', 'owner'], true);
    $brand = siteBranding();
    $brandName = htmlspecialchars($brand['name'], ENT_QUOTES, 'UTF-8');
    $songLanguages = songLanguages(true);
    $icons = [
        'home' => '<path d="m3 10 9-7 9 7v11h-7v-7h-4v7H3Z"/>',
        'songs' => '<path d="M9 18V5l12-2v13M9 9l12-2"/><ellipse cx="6" cy="18" rx="3" ry="3"/><ellipse cx="18" cy="16" rx="3" ry="3"/>',
        'schedule' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 11h18m-14 5 3 3 6-6"/>',
        'services' => '<rect x="5" y="4" width="14" height="18" rx="2"/><path d="M9 4V2h6v2M9 10h6m-6 4h6m-6 4h4"/>',
        'planner' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 3v18m6-12v12M3 15h18"/>',
        'settings' => '<path d="m10 3-.5 3-2 1-3-.5-2 3 2 2v2l-2 2 2 3 3-.5 2 1 .5 3h4l.5-3 2-1 3 .5 2-3-2-2v-2l2-2-2-3-3 .5-2-1L14 3Z"/><circle cx="12" cy="12" r="3"/>',
        'people' => '<circle cx="9" cy="7" r="4"/><path d="M2 21v-3a7 7 0 0 1 14 0v3m0-18a4 4 0 0 1 0 8m4 10v-3a7 7 0 0 0-3-6"/>',
        'teams' => '<circle cx="12" cy="6" r="3"/><circle cx="4" cy="10" r="2"/><circle cx="20" cy="10" r="2"/><path d="M7 21v-4a5 5 0 0 1 10 0v4M1 21v-4a3 3 0 0 1 4-3m18 7v-4a3 3 0 0 0-4-3"/>',
        'access' => '<path d="m12 2 8 4v6c0 5-8 10-8 10S4 17 4 12V6Z"/><path d="m8 12 3 3 5-6"/>',
    ];
    $navLabel = static function (string $key, string $label) use ($icons): void {
        echo '<svg class="nav-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[$key] . '</svg>';
        echo '<span class="nav-label" data-wl-nav="' . $key . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span>';
    };
    ?>
    <style id="siteBranding" data-name="<?= $brandName ?>" data-primary="<?= $brand['primary'] ?>" data-accent="<?= $brand['accent'] ?>" data-manifest="<?= $publicPage ? 'false' : 'true' ?>">
        :root { --navy: <?= $brand['primary'] ?> !important; --brand-gradient: linear-gradient(130deg, <?= $brand['primary'] ?> 0%, <?= $brand['accent'] ?> 100%) !important; }
        html:not([data-theme="dark"]) { --ink: <?= $brand['primary'] ?> !important; --crimson: <?= $brand['accent'] ?> !important; --link: <?= $brand['primary'] ?> !important; }
    </style>
    <script src="assets/branding.js"></script>
    <script type="application/json" id="songLanguageCatalog"><?= json_encode(array_map(static fn ($code, $meta) => ['code' => $code] + $meta, array_keys($songLanguages), array_values($songLanguages)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script type="application/json" id="orgNavigation"><?= json_encode($headerOrgs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <?php if (!$publicPage): ?><script src="assets/session.js?v=<?= applicationVersion() ?>" data-app-version="<?= applicationVersion() ?>"></script><?php endif; ?>
    <script src="assets/theme.js"></script>
    <a class="skip-link" href="#main-content" data-wl-nav="skipContent">Skip to content</a>
    <header class="topbar"><div class="topbar-inner">
        <a class="brand" href="./">
            <span class="brand-mark" aria-hidden="true">♪</span>
            <span class="brand-text"><span class="brand-title"><?= $brandName ?></span><?php if ($note): ?><span class="brand-note" data-wl-nav="tagline">Worship planning</span><?php endif; ?></span>
        </a>
        <nav class="top-nav" aria-label="Main" data-embedded="<?= !empty($options['embedded']) ? 'true' : 'false' ?>">
            <a class="nav-link mobile-nav-home hidden" id="homeLink" href="./"<?= $current('home') ?>><?php $navLabel('home', 'Home'); ?></a>
            <a class="nav-link<?= $showSongs ? '' : ' hidden' ?>" id="songsLink" href="songs"<?= $current('songs') ?>><?php $navLabel('songs', 'Songs'); ?></a>
            <a class="nav-link<?= $orgLevel === 'viewer' ? ' hidden' : '' ?>" id="scheduleLink" href="schedule.php<?= $orgQuery ?>"<?= $current('my') ?>><?php $navLabel('schedule', 'My schedule'); ?></a>
            <a class="nav-link<?= $selectedOrg ? '' : ' hidden' ?>" id="servicesLink" href="organization_services.php<?= $orgQuery ?>"<?= $current('services') ?>><?php $navLabel('services', 'Services'); ?></a>
            <a class="nav-link<?= $orgPlanner ? '' : ' hidden' ?>" id="plannerLink" href="planner.php<?= $orgQuery ?>"<?= $current('planner') ?>><?php $navLabel('planner', 'Master planner'); ?></a>
            <details class="org-menu<?= $orgAdmin ? '' : ' hidden' ?>" id="orgSettingsMenu">
                <summary class="nav-link"<?= in_array($active, ['people', 'teams', 'members'], true) ? ' aria-current="page"' : '' ?>><?php $navLabel('settings', 'Settings'); ?></summary>
                <div class="org-menu-links">
                    <a class="nav-link" id="peopleLink" href="people.php<?= $orgQuery ?>"<?= $current('people') ?>><?php $navLabel('people', 'People'); ?></a>
                    <a class="nav-link" id="teamsLink" href="teams.php<?= $orgQuery ?>"<?= $current('teams') ?>><?php $navLabel('teams', 'Teams'); ?></a>
                    <a class="nav-link" id="accessLink" href="access.php<?= $orgQuery ?>"<?= $current('members') ?>><?php $navLabel('access', 'Access'); ?></a>
                </div>
            </details>
        </nav>
        <span id="contentLangPicker" data-context="<?= $showContent ? 'songs' : 'none' ?>"<?= $showSongs && $showContent ? '' : ' class="hidden"' ?>></span>
        <button type="button" class="menu-btn" id="menuBtn" aria-expanded="false" aria-controls="topTools" aria-label="Account and language">
            <span class="menu-avatar" id="menuAvatar" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M12 12a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9Zm0 2c-4.4 0-8 2.2-8 5v1h16v-1c0-2.8-3.6-5-8-5Z"/></svg></span>
        </button>
        <div class="top-tools" id="topTools" hidden>
            <a class="account-pill" id="accountLink" href="login"<?= $current('account') ?> data-wl-nav="signIn">Sign in</a>
            <a class="nav-link hidden" id="adminLink" href="admin"<?= $current('admin') ?> data-wl-nav="admin">Admin</a>
            <button type="button" class="theme-toggle" data-wl-theme aria-label="Dark mode" title="Dark mode" aria-pressed="false"></button>
            <span id="uiLangPicker"></span>
            <nav class="mobile-policy-links" aria-label="Help and policies">
                <a href="policies.php?page=privacy" data-wl-nav="privacy">Privacy</a>
                <a href="policies.php?page=terms" data-wl-nav="terms">Terms</a>
                <a href="policies.php?page=storage" data-wl-nav="storage">Cookies &amp; storage</a>
                <a href="policies.php?page=copyright" data-wl-nav="copyright">Copyright</a>
            </nav>
        </div>
    </div></header>
    <span id="main-content" tabindex="-1"></span>
    <?php
}

function renderFooter(bool $bar = true): void
{
    if ($bar) {
        ?>
        <footer class="footer-bar"><div class="footer-inner">
            <span><?= htmlspecialchars(siteBranding()['name'], ENT_QUOTES, 'UTF-8') ?></span>
            <nav class="policy-links" aria-label="Help and policies">
                <a href="policies.php?page=privacy" data-wl-nav="privacy">Privacy</a>
                <a href="policies.php?page=terms" data-wl-nav="terms">Terms</a>
                <a href="policies.php?page=storage" data-wl-nav="storage">Cookies &amp; storage</a>
                <a href="policies.php?page=copyright" data-wl-nav="copyright">Copyright</a>
            </nav>
        </div></footer>
        <?php
    }
    echo '<script src="assets/header.js" defer></script>' . "\n";
    echo '<script src="assets/pwa.js" defer></script>' . "\n";
}
