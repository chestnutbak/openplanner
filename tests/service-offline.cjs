'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '..', 'assets', 'service-offline.js'), 'utf8');

async function prepare({ secure, supported, ok, compact = false, ui = 'en' }) {
    let status;
    const container = {
        dataset: { compactPlayer: String(compact) },
        querySelector: () => status,
        append: (node) => { status = node; },
    };
    const navigator = { onLine: true };
    if (supported) {
        const worker = { postMessage: (_data, ports) => queueMicrotask(() => ports[0].reply(ok)) };
        const reg = { active: worker };
        navigator.serviceWorker = { register: async () => reg, ready: Promise.resolve(reg) };
    }
    const errors = [];
    const context = {
        window: { isSecureContext: secure }, navigator,
        document: { createElement: () => ({
            style: {}, attributes: {}, setAttribute(name, value) { this.attributes[name] = value; },
        }) },
        console: { error: (...args) => errors.push(args) },
        MessageChannel: class {
            constructor() {
                this.port1 = { close() {} };
                this.port2 = { reply: (value) => this.port1.onmessage({ data: { ok: value } }) };
            }
        },
        setTimeout, clearTimeout,
    };
    vm.runInNewContext(script, context);
    await context.window.WLServiceOffline.prepare(1, ui, ['en'], container);
    return { status, errors };
}

(async () => {
    const insecure = await prepare({ secure: false, supported: false });
    assert.match(insecure.status.textContent, /HTTPS or localhost/);
    assert.equal(insecure.status.attributes.role, 'alert');
    assert.equal(insecure.errors.length, 1);
    const thai = await prepare({ secure: false, supported: false, ui: 'th', compact: true });
    assert.match(thai.status.textContent, /HTTPS หรือ localhost/);
    const unsupported = await prepare({ secure: true, supported: false, compact: true });
    assert.match(unsupported.status.title, /not supported by this browser/);
    assert.match(unsupported.status.textContent, /not supported/);
    const failed = await prepare({ secure: true, supported: true, ok: false });
    assert.match(failed.status.textContent, /Offline save incomplete/);
    const saved = await prepare({ secure: true, supported: true, ok: true });
    assert.match(saved.status.textContent, /Offline ready/);
    assert.equal(saved.status.attributes.role, 'status');
    console.log('Service offline status tests passed');
})().catch((error) => { console.error(error); process.exitCode = 1; });
