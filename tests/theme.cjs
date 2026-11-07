'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require.resolve('../assets/theme.js'), 'utf8');
function load(saved, blocked = false) {
    const listeners = {}, windowListeners = {}, values = new Map(saved ? [['wl_theme', saved]] : []);
    const buttons = [];
    const parent = {};
    const window = {
        parent,
        WL: { ui: 'en' },
        addEventListener: (name, fn) => { windowListeners[name] = fn; },
        dispatchEvent() {},
    };
    const document = {
        documentElement: { dataset: {} },
        querySelectorAll: selector => selector === '[data-wl-theme]' ? buttons : [],
        addEventListener: (name, fn) => { listeners[name] = fn; },
        createElement: () => ({ dataset: {}, attributes: {}, setAttribute(name, value) { this.attributes[name] = value; } }),
    };
    vm.runInNewContext(source, {
        window, document, location: { origin: 'https://staging.example' },
        localStorage: {
            getItem(key) { if (blocked) throw new Error('Storage disabled'); return values.get(key); },
            setItem(key, value) { if (blocked) throw new Error('Storage disabled'); values.set(key, value); },
        },
        console: { warn() {} },
        CustomEvent: class {},
        HTMLIFrameElement: class {},
    });
    return { window, document, listeners, windowListeners, values, buttons, parent };
}
const fresh = load();
assert.equal(fresh.window.WLTheme.current, 'light', 'Fresh browsers keep the light default');
fresh.window.WLTheme.set('dark');
assert.equal(fresh.document.documentElement.dataset.theme, 'dark');
assert.equal(fresh.values.get('wl_theme'), 'dark', 'Explicit selection persists');
const button = fresh.window.WLTheme.button();
assert.match(button.innerHTML, /data-theme-icon="sun"/, 'New Play controls show a sun in dark mode');
fresh.buttons.push(button);
fresh.window.WLTheme.refresh();
assert.equal(button.attributes['aria-pressed'], 'true');
fresh.window.WL.ui = 'th';
fresh.window.WLTheme.refresh();
assert.equal(button.attributes['aria-label'], 'โหมดมืด');
fresh.listeners.click({ target: { closest: () => button } });
assert.equal(fresh.window.WLTheme.current, 'light', 'Delegated Play/header button toggles');
assert.match(button.innerHTML, /data-theme-icon="moon"/, 'Light mode offers the moon icon');
fresh.windowListeners.storage({ key: 'wl_theme', newValue: 'dark' });
assert.equal(fresh.window.WLTheme.current, 'dark', 'Other tabs update without reloading');
assert.match(button.innerHTML, /data-theme-icon="sun"/, 'Cross-tab updates also switch the icon');
fresh.windowListeners.message({ source: fresh.parent, origin: 'https://foreign.example', data: { type: 'wl-theme', theme: 'light' } });
assert.equal(fresh.window.WLTheme.current, 'dark', 'Foreign frame messages are ignored');
fresh.windowListeners.message({ source: fresh.parent, origin: 'https://staging.example', data: { type: 'wl-theme', theme: 'light' } });
assert.equal(fresh.window.WLTheme.current, 'light', 'Same-origin parent synchronizes embedded charts');
assert.match(button.innerHTML, /data-theme-icon="moon"/, 'Parent-frame updates also switch the icon');
assert.equal(load('dark').window.WLTheme.current, 'dark', 'Reload adopts saved selection');
const unavailable = load(null, true);
unavailable.window.WLTheme.set('dark');
assert.equal(unavailable.window.WLTheme.current, 'dark', 'Blocked storage does not prevent this-page theme changes');
console.log('Theme preference and synchronization checks passed');
