'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'plan.php'), 'utf8');
const start = source.indexOf('        function attachGestures(');
const end = source.indexOf('        function renderSetlist()', start);
assert(start >= 0 && end > start);

class Element {
    constructor() {
        this.listeners = {};
        this.classes = new Set();
        this.classList = {
            add: (...names) => names.forEach((name) => this.classes.add(name)),
            remove: (...names) => names.forEach((name) => this.classes.delete(name)),
            toggle: (name, force) => force ? this.classes.add(name) : this.classes.delete(name),
        };
        this.attributes = {};
        this.offsetHeight = 100;
    }
    addEventListener(type, fn) { (this.listeners[type] ||= new Set()).add(fn); }
    removeEventListener(type, fn) { this.listeners[type]?.delete(fn); }
    fire(type, values = {}) {
        const event = { type, button: 0, pointerId: 1, clientX: 100, clientY: 0, preventDefault() {}, target: { closest: () => null }, ...values };
        for (const fn of [...(this.listeners[type] || [])]) fn(event);
    }
    setPointerCapture() {}
    setAttribute(name, value) { this.attributes[name] = value; }
    querySelector() { return this.deleteButton; }
    getBoundingClientRect() { return { top: 100 }; }
    closest() { return this; }
}

const moves = [];
let target;
const context = {
    swipedRow: null,
    moveItem: (from, to) => moves.push([from, to]),
    setlist: { contains: () => true },
    document: { elementFromPoint: () => target },
    window: { innerHeight: 800, scrollBy() {} },
    matchMedia: () => ({ matches: true }),
    requestAnimationFrame: () => 1,
    cancelAnimationFrame() {},
    setTimeout() {},
};
vm.runInNewContext(source.slice(start, end) + '\nthis.attach = attachGestures;', context);
function createRow(index) {
    const slot = new Element(), row = new Element(), handle = new Element();
    slot.dataset = { orderIndex: String(index) };
    slot.deleteButton = new Element();
    row.parentElement = slot;
    context.attach(slot, row, handle, index, true);
    return { slot, row, handle };
}
const first = createRow(0), second = createRow(1), third = createRow(2);
first.handle.fire('keydown', { key: 'ArrowDown' });
assert.deepEqual(moves.pop(), [0, 1]);
target = third.slot;
first.handle.fire('pointerdown', { clientY: 50 });
first.handle.fire('pointermove', { clientY: 190 });
assert(third.slot.classes.has('drop-after'));
first.handle.fire('pointerup', { clientY: 190 });
assert.deepEqual(moves.pop(), [0, 2]);
assert(!third.slot.classes.has('drop-after'));
first.handle.fire('pointerdown', { clientY: 50 });
first.handle.fire('pointermove', { clientY: 190 });
first.handle.fire('pointercancel', { clientY: 190 });
assert.equal(moves.length, 0);

function swipe(row) {
    row.fire('pointerdown', { pointerType: 'touch', clientX: 200 });
    row.fire('pointermove', { pointerType: 'touch', clientX: 100 });
    row.fire('pointerup', { pointerType: 'touch', clientX: 100 });
}
swipe(first.row);
assert(first.row.classes.has('swiped'));
assert.equal(first.slot.deleteButton.attributes['aria-hidden'], 'false');
swipe(second.row);
assert(!first.row.classes.has('swiped'));
assert.equal(first.slot.deleteButton.attributes['aria-hidden'], 'true');
assert(second.row.classes.has('swiped'));
console.log('Service order gesture tests passed');
