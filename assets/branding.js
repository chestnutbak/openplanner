(() => {
    const name = document.getElementById('siteBranding')?.dataset.name;
    if (!name) return;
    let appliedTitle;
    const updateTitle = () => {
        if (document.title === appliedTitle) return;
        const title = document.title.replace(/OpenPlanner$/, () => name);
        appliedTitle = title;
        if (title !== document.title) document.title = title;
    };
    updateTitle();
    const title = document.querySelector('title');
    if (title) new MutationObserver(updateTitle).observe(title, { childList: true, subtree: true, characterData: true });
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', getComputedStyle(document.documentElement).getPropertyValue('--navy').trim());
    if (document.getElementById('siteBranding').dataset.manifest === 'true') {
        const manifest = document.querySelector('link[rel="manifest"]');
        manifest?.setAttribute('crossorigin', 'use-credentials');
        manifest?.setAttribute('href', 'manifest.php');
    }
})();
