'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'plan.php'), 'utf8');
const start = source.indexOf("        const runningTypeSelect = h('select'");
const end = source.indexOf("        addDialog.addEventListener('keydown'", start);
assert(start >= 0 && end > start);

function h(tag, attrs = {}, ...children) {
    const classes = new Set((attrs.class || '').split(/\s+/).filter(Boolean));
    const node = {
        tag, ...attrs, children: children.flat().filter((child) => child != null), value: attrs.value || '',
        classList: {
            contains: (name) => classes.has(name),
            toggle: (name, force) => force ? classes.add(name) : classes.delete(name),
        },
        addEventListener(type, handler) { this[`on${type}`] = handler; },
        focus() {},
        setCustomValidity() {},
    };
    if (tag === 'select') node.value = node.children[0].value;
    return node;
}
const plan = { items: [] };
const context = {
    h, plan, manageService: true, editable: true, view: null, t: (key) => key,
    WLIcons: { create: () => h('svg') },
    retrySave() {}, renderSetlist() {}, changed() {},
};
const dialog = vm.runInNewContext(`${source.slice(start, end)}
    ({ runningTypeSelect, runningTitle, runningNotes, runningResponsible, runningDuration, songPanel, itemForm, addDialog });`, context);
const nodes = (node) => [node, ...(node.children || []).flatMap(nodes)];
const inputs = nodes(dialog.itemForm).filter((node) => node.tag === 'input');
assert(!inputs.some((input) => ['bpm', 'beatsPerBar'].includes(input.placeholder)));

for (const type of ['sermon', 'announcement', 'prayer', 'other']) {
    dialog.runningTypeSelect.value = type;
    dialog.runningTypeSelect.onchange();
    assert(!dialog.itemForm.classList.contains('hidden'));
    assert(dialog.songPanel.classList.contains('hidden'));
    dialog.runningTitle.value = `Test ${type}`;
    dialog.runningNotes.value = 'Details';
    dialog.runningResponsible.value = 'Person';
    dialog.runningDuration.value = '2.5';
    dialog.itemForm.onsubmit({ preventDefault() {} });
    const item = plan.items.at(-1);
    assert.equal(item.item_type, type);
    assert.equal(item.duration_seconds, 150);
    assert.equal(item.bpm, null);
    assert.equal(item.beats_per_bar, null);
    assert.equal(item.notes, 'Details');
    assert.equal(item.responsible, 'Person');
}
dialog.runningTypeSelect.value = 'song';
dialog.runningTypeSelect.onchange();
assert(dialog.itemForm.classList.contains('hidden'));
assert(!dialog.songPanel.classList.contains('hidden'));
console.log('Service item dialog tests passed');
