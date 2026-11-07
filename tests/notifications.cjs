'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const handlers = {}, shown = [], fetched = [], navigated = [];
const items = [
    { id: 1, organization: 'Organization One', text: 'First assignment', url: 'team?org=11' },
    { id: 2, organization: 'Organization Two', text: 'Second assignment', url: 'team?org=22' },
];
const context = {
    self: {
        addEventListener: (name, fn) => { handlers[name] = fn; },
        registration: { scope: 'https://staging.example/', showNotification: async (title, options) => { shown.push({ title, options }); } },
        clients: {
            matchAll: async () => [{ navigate(url) { navigated.push(url); }, focus() {} }],
        },
    },
    fetch: async (url, options) => { fetched.push({ url, options }); return { ok: true, json: async () => ({ items }) }; },
    URL,
};
vm.runInNewContext(fs.readFileSync(require.resolve('../sw.js'), 'utf8'), context);
(async () => {
    let work;
    handlers.push({ waitUntil(promise) { work = promise; } });
    await work;
    assert.equal(fetched[0].url, 'push.php?action=inbox', 'Inbox request is account-wide, not scoped to the open organization');
    assert.equal(fetched[0].options.credentials, 'same-origin');
    assert.equal(shown.length, 2);
    assert.match(shown[0].title, /Organization One/);
    assert.match(shown[1].title, /Organization Two/);
    assert.notEqual(shown[0].options.tag, shown[1].options.tag, 'Notifications from different organizations do not replace each other');
    for (const notification of shown) {
        handlers.notificationclick({ notification: { data: notification.options.data, close() {} }, waitUntil(promise) { work = promise; } });
        await work;
    }
    assert.deepEqual(navigated, ['https://staging.example/team?org=11', 'https://staging.example/team?org=22']);
    console.log('Cross-organization app notification checks passed');
})().catch(error => { console.error(error); process.exitCode = 1; });
