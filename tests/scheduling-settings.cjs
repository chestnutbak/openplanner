const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'lib', 'org_views', 'availability.php'), 'utf8');
const h = (tag, attrs = {}, ...children) => ({
    tag, value: '', ...attrs, children: children.flat().filter(Boolean),
    setAttribute(name, value) { this[name] = value; },
    dispatchEvent() {}, focus() {},
});
const nodes = (node) => [node, ...(node.children || []).flatMap(nodes)];

async function main() {
    const calls = [], errors = [];
    let fail = false;
    const context = {
        h, lang: 'en', data: { teams: [] }, root: { querySelector: () => null },
        t: (key) => key, field: (label, input) => h('div', { label }, input),
        fmtDate: (date, time) => [date, time].filter(Boolean).join(' '),
        scheduleDateParts: (date, time) => [date || 'undated', time].filter(Boolean),
        dateInput: (props) => h('input', { type: 'text', ...props }),
        dmyToIso: (value) => value, render: async () => {}, say() {}, WLSaveToast: { show() {} },
        WLFieldErrors: { show: (field, message) => errors.push({ field, message }) },
        post: async (action, body) => {
            calls.push({ action, ...body });
            if (fail) throw new Error('Save failed');
        },
        Event: class {},
    };
    const { availabilityEditor, serviceAvailabilityEditor } =
        vm.runInNewContext(`${source}\n({ availabilityEditor, serviceAvailabilityEditor })`, context);
    const service = { id: 8, title: 'Test service', service_date: '2026-12-13', service_time: '09:00:00' };
    const availability = { ready: true, services: [service], unavailable: [] };
    const compact = serviceAvailabilityEditor(availability, [], undefined);
    const buttons = nodes(compact).filter((node) => node.tag === 'button');
    assert.equal(buttons.length, 2);
    assert.equal(buttons[0]['aria-pressed'], 'true');
    await buttons[0].onclick();
    assert.equal(calls.length, 0);
    await buttons[1].onclick();
    assert.equal(buttons[1]['aria-pressed'], 'true');
    assert.deepEqual(calls.pop(), { action: 'service_availability_save', service_id: 8, available: false });
    fail = true;
    await buttons[0].onclick();
    assert.equal(buttons[1]['aria-pressed'], 'true');
    assert.equal(nodes(compact).find((node) => node.role === 'alert').textContent, 'Save failed');
    fail = false;

    const person = serviceAvailabilityEditor(availability, [], 42);
    assert.equal(nodes(person).filter((node) => node.tag === 'select').length, 1);
    assert.equal(nodes(person).filter((node) => node.tag === 'button').length, 0);

    const editor = availabilityEditor([], undefined, availability);
    const dates = nodes(editor).filter((node) => node.tag === 'input' && node.type === 'date');
    assert.equal(dates.length, 2);
    dates[0].value = '2026-12-13';
    dates[1].value = '2026-12-12';
    const form = nodes(editor).find((node) => node.tag === 'form');
    assert.equal(await form.onsubmit({ preventDefault() {}, currentTarget: form }), false);
    assert.equal(errors[0].field, dates[1]);
    assert.equal(errors[0].message, 'invalidDates');
    dates[1].value = '2026-12-15';
    await form.onsubmit({ preventDefault() {}, currentTarget: form });
    assert.deepEqual(calls.pop(), { action: 'blockout_save', start_date: '2026-12-13', end_date: '2026-12-15' });
    const personEditor = availabilityEditor([], 42, availability);
    assert.equal(nodes(personEditor).filter((node) => node.tag === 'input' && node.type === 'text').length, 2);
    console.log('Scheduling settings tests passed');
}

main().catch((error) => { console.error(error); process.exitCode = 1; });
