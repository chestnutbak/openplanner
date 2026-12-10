'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'lib', 'org_views', 'service_editor.php'), 'utf8');
const h = (tag, attrs = {}, ...children) => ({
    tag, ...attrs, children: children.flat().filter((child) => child != null), dataset: {},
    append(...items) { this.children.push(...items); },
    replaceChildren(...items) { this.children = items; },
    querySelector() { return null; },
});
const nodes = (node) => [node, ...(node.children || []).flatMap(nodes)];

async function main() {
    const service = { id: 1, title: 'Disposable service', service_date: '2030-12-13', service_time: '10:00:00', assignments: [] };
    const actions = [], toasts = [], errors = [];
    let level = 'admin', fail = false;
    const context = {
        h, editId: 1, orgId: 1, lang: 'en', data: { position_pair_groups: [], positions: [], teams: [], can_view_songs: true },
        atLeast: (needed) => level === 'admin' || needed === 'scheduler',
        get: async (action) => {
            if (action === 'schedule') return { services: [service] };
            if (action === 'attendance') return { ready: true, attendance: null, history: [] };
            if (action === 'templates') return { ready: true, templates: [] };
            throw new Error(`Unexpected request: ${action}`);
        },
        post: async (action, body) => {
            if (fail) throw new Error('Save failed');
            actions.push({ action, ...body });
            return { attendance: { count: body.count, revision: 1 } };
        },
        WLSaveToast: { show: (message) => toasts.push(message), error: (message) => errors.push(message) },
        WLFieldErrors: { clear() {}, show: (_, message) => errors.push(message) },
        WLIcons: { create: () => h('svg') }, t: (key) => key,
        fmtDate: (date) => date ? date.split('-').reverse().join('/') : '',
        dateInput: (props) => h('input', props), dmyToIso: (date) => date.split('/').reverse().join('-'),
        field: (label, input) => h('div', { label }, input),
        assignmentPicker: () => h('div', { class: 'picker' }),
        isDirty: (form) => form.dataset.edited === 'true',
        confirm: () => true, canLeave: () => true, closeEdit() {}, writeRoute() {}, render: async () => {},
    };
    const viewServiceEdit = vm.runInNewContext(`${source}\nviewServiceEdit`, context);
    const view = await viewServiceEdit();
    const find = (predicate) => nodes(view).find(predicate);
    const header = find((node) => node.class === 'service-workspace-header');
    assert(nodes(header).some((node) => node.tag === 'h1' && node.text === service.title));
    assert(nodes(header).some((node) => node.tag === 'a' && node.text === undefined && nodes(node).includes('serviceOrder')));
    const columns = find((node) => node.class === 'service-workspace-columns');
    assert(nodes(columns.children[0]).some((node) => node.text === 'whoServes'));
    assert(nodes(columns.children[0]).some((node) => node.text === 'serviceDetailHeading'));
    assert(nodes(columns.children[1]).some((node) => node.text === 'attendance'));
    assert(nodes(columns.children[1]).some((node) => node.text === 'templates'));
    const history = find((node) => node['data-disclosure-key'] === 'attendance-history-1');
    assert(!history.open);
    const editor = find((node) => node['data-disclosure-key'] === 'service-details-1');
    assert(!editor.open);
    const form = find((node) => node['data-form-key'] === 'service-1');
    const title = nodes(form).find((node) => node.tag === 'input' && node.value === service.title);
    title.value = 'Changed';
    const cancel = nodes(form).find((node) => node.text === 'cancel');
    cancel.onclick();
    assert.equal(title.value, service.title);
    fail = true;
    const attendanceForm = find((node) => node['data-form-key'] === 'attendance-1');
    await attendanceForm.onsubmit({ preventDefault() {}, currentTarget: attendanceForm });
    assert.equal(errors[0], 'Save failed');
    fail = false;
    await attendanceForm.onsubmit({ preventDefault() {}, currentTarget: attendanceForm });
    assert.equal(actions[0].action, 'attendance_save');
    assert.equal(toasts[0], 'saved');
    level = 'scheduler';
    const schedulerView = await viewServiceEdit();
    assert(!nodes(schedulerView).some((node) => node.text === 'attendance' || node.text === 'templates'));
    assert(!nodes(schedulerView).some((node) => node['data-disclosure-key'] === 'service-details-1'));
    console.log('Service management tests passed');
}
main().catch((error) => { console.error(error); process.exitCode = 1; });
