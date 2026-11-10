<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/branding.php';
require_once __DIR__ . '/languages.php';

// Shared site header and footer. Labels, sign-in state and which links appear are handled by assets/header.js.
// $active: songs | plans | team | account | '' ; $options['note']: show the tagline under the brand; $options['content']: include the song-language picker mount.
// Account preferences live in a disclosure; song-language mounts stay available on every page.

function renderHeader(string $active = '', array $options = []): void
{
    $current = static fn (string $name): string => $active === $name ? ' aria-current="page"' : '';
    $note = true;
    $publicPage = in_array(basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')), ['login.php', 'signup.php', 'policies.php', 'setup.php'], true);
    $headerUser = $publicPage ? null : currentUser();
    $showSongs = $headerUser !== null && canAccessSongs(db(), $headerUser);
    $showContent = in_array(basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')), ['songs.php', 'song.php', 'plan.php'], true);
    $brand = siteBranding();
    $brandName = htmlspecialchars($brand['name'], ENT_QUOTES, 'UTF-8');
    $songLanguages = songLanguages(true);
    ?>
    <style id="siteBranding" data-name="<?= $brandName ?>" data-manifest="<?= $publicPage ? 'false' : 'true' ?>">
        :root { --navy: <?= $brand['primary'] ?> !important; --brand-gradient: linear-gradient(130deg, <?= $brand['primary'] ?> 0%, <?= $brand['accent'] ?> 100%) !important; }
        html:not([data-theme="dark"]) { --ink: <?= $brand['primary'] ?> !important; --crimson: <?= $brand['accent'] ?> !important; --link: <?= $brand['primary'] ?> !important; }
    </style>
    <script src="assets/branding.js"></script>
    <script type="application/json" id="songLanguageCatalog"><?= json_encode(array_map(static fn ($code, $meta) => ['code' => $code] + $meta, array_keys($songLanguages), array_values($songLanguages)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <?php if (!$publicPage): ?><script src="assets/session.js"></script><?php endif; ?>
    <script src="assets/theme.js"></script>
    <a class="skip-link" href="#main-content" data-wl-nav="skipContent">Skip to content</a>
    <header class="topbar"><div class="topbar-inner">
        <a class="brand" href="./">
            <span class="brand-mark" aria-hidden="true">♪</span>
            <span class="brand-text"><span class="brand-title"><?= $brandName ?></span><?php if ($note): ?><span class="brand-note" data-wl-nav="tagline">Worship planning</span><?php endif; ?></span>
        </a>
        <nav class="top-nav" aria-label="Main">
            <a class="nav-link<?= $showSongs ? '' : ' hidden' ?>" id="songsLink" href="songs"<?= $current('songs') ?> data-wl-nav="songs">Songs</a>
            <a class="nav-link" id="teamLink" href="team"<?= $current('team') ?> data-wl-nav="team">Team</a>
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
