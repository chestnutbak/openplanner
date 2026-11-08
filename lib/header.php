<?php
declare(strict_types=1);

// Shared site header and footer. Labels, sign-in state and which links appear are handled by assets/header.js.
// $active: songs | plans | team | account | '' ; $options['note']: show the tagline under the brand; $options['content']: include the song-language picker mount.
// On small screens the account button opens a dropdown holding the account link and the language pickers.

function renderHeader(string $active = '', array $options = []): void
{
    $current = static fn (string $name): string => $active === $name ? ' aria-current="page"' : '';
    $note = true;
    $publicPage = in_array(basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')), ['login.php', 'signup.php', 'policies.php', 'setup.php'], true);
    $headerUser = $publicPage ? null : currentUser();
    $showSongs = $headerUser !== null && canAccessSongs(db(), $headerUser);
    ?>
    <?php if (!$publicPage): ?><script src="assets/session.js"></script><?php endif; ?>
    <script src="assets/theme.js"></script>
    <a class="skip-link" href="#main-content" data-wl-nav="skipContent">Skip to content</a>
    <header class="topbar"><div class="topbar-inner">
        <a class="brand" href="./">
            <span class="brand-mark" aria-hidden="true">♪</span>
            <span class="brand-text"><span class="brand-title">OpenPlanner</span><?php if ($note): ?><span class="brand-note" data-wl-nav="tagline">Worship planning</span><?php endif; ?></span>
        </a>
        <button type="button" class="menu-btn" id="menuBtn" aria-expanded="false" aria-controls="topTools" aria-label="Account and language">
            <span class="menu-avatar" id="menuAvatar" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M12 12a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9Zm0 2c-4.4 0-8 2.2-8 5v1h16v-1c0-2.8-3.6-5-8-5Z"/></svg></span>
        </button>
        <nav class="top-nav" aria-label="Main">
            <a class="nav-link<?= $showSongs ? '' : ' hidden' ?>" id="songsLink" href="songs"<?= $current('songs') ?> data-wl-nav="songs">Songs</a>
            <a class="nav-link" id="teamLink" href="team"<?= $current('team') ?> data-wl-nav="team">Team</a>
            <a class="nav-link hidden" id="adminLink" href="admin"<?= $current('admin') ?> data-wl-nav="admin">Admin</a>
        </nav>
        <div class="top-tools" id="topTools">
            <button type="button" class="theme-toggle" data-wl-theme aria-label="Dark mode" title="Dark mode" aria-pressed="false"></button>
            <span id="contentLangPicker"<?= $showSongs ? '' : ' class="hidden"' ?>></span>
            <span id="uiLangPicker"></span>
            <a class="account-pill" id="accountLink" href="login"<?= $current('account') ?> data-wl-nav="signIn">Sign in</a>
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
            <span>OpenPlanner</span>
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
}
