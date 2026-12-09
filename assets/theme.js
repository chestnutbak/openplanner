(() => {
    'use strict';
    function createIcon(name, size = 20, className = '') {
        if (!/^[a-z0-9-]+$/.test(name)) throw new Error('Invalid icon name');
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        for (const [key, value] of Object.entries({
            viewBox: '0 0 24 24', width: size, height: size, fill: 'none',
            stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round',
            'stroke-linejoin': 'round', 'aria-hidden': 'true', focusable: 'false',
            class: `wl-icon${className ? ` ${className}` : ''}`,
        })) svg.setAttribute(key, value);
        const use = document.createElementNS(svg.namespaceURI, 'use');
        use.setAttribute('href', `assets/lucide.svg#${name}`);
        svg.append(use);
        return svg;
    }
    window.WLIcons = Object.freeze({ create: createIcon });
    const key = 'wl_theme';
    let theme = 'light';
    try { if (localStorage.getItem(key) === 'dark') theme = 'dark'; }
    catch (error) { console.warn('Theme preference cannot be read; using light mode.', error); }
    function paintButton(button) {
        const label = window.WL?.ui === 'th' ? 'โหมดมืด' : 'Dark mode';
        button.setAttribute('aria-label', label);
        button.setAttribute('title', label);
        button.setAttribute('aria-pressed', String(theme === 'dark'));
        const icon = WLIcons.create(theme === 'dark' ? 'sun' : 'moon');
        icon.dataset.themeIcon = theme === 'dark' ? 'sun' : 'moon';
        button.replaceChildren(icon);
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
