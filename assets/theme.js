(() => {
    'use strict';
    const key = 'wl_theme';
    let theme = 'light';
    try { if (localStorage.getItem(key) === 'dark') theme = 'dark'; }
    catch (error) { console.warn('Theme preference cannot be read; using light mode.', error); }
    const icons = {
        light: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" data-theme-icon="moon"><path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z"/></svg>',
        dark: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" data-theme-icon="sun"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>',
    };
    function paintButton(button) {
        const label = window.WL?.ui === 'th' ? 'โหมดมืด' : 'Dark mode';
        button.setAttribute('aria-label', label);
        button.setAttribute('title', label);
        button.setAttribute('aria-pressed', String(theme === 'dark'));
        button.innerHTML = icons[theme];
    }
    function refresh() {
        for (const button of document.querySelectorAll('[data-wl-theme]')) {
            paintButton(button);
        }
    }
    function syncFrame(frame) {
        frame.contentWindow?.postMessage({ type: 'wl-theme', theme }, location.origin);
    }
    function apply(value) {
        theme = value === 'dark' ? 'dark' : 'light';
        document.documentElement.dataset.theme = theme;
        refresh();
        for (const frame of document.querySelectorAll('iframe')) syncFrame(frame);
        window.dispatchEvent(new CustomEvent('wl-theme', { detail: { theme } }));
    }
    function set(value) {
        apply(value);
        try { localStorage.setItem(key, theme); }
        catch (error) { console.warn('Theme changed for this page but cannot be saved.', error); }
    }
    function button() {
        const element = document.createElement('button');
        element.type = 'button';
        element.className = 'button theme-toggle';
        element.dataset.wlTheme = '';
        paintButton(element);
        return element;
    }
    window.WLTheme = { get current() { return theme; }, set, refresh, button };
    document.addEventListener('click', event => {
        if (event.target.closest?.('[data-wl-theme]')) set(theme === 'dark' ? 'light' : 'dark');
    });
    document.addEventListener('load', event => {
        if (event.target instanceof HTMLIFrameElement) syncFrame(event.target);
    }, true);
    window.addEventListener('storage', event => {
        if (event.key === key || event.key === null) apply(event.newValue);
    });
    window.addEventListener('message', event => {
        if (window.parent !== window && event.source === window.parent && event.origin === location.origin && event.data?.type === 'wl-theme') {
            apply(event.data.theme);
        }
    });
    document.addEventListener('DOMContentLoaded', refresh);
    apply(theme);
})();
