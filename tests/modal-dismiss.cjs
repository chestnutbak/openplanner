'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'assets', 'header.js'), 'utf8');
const start = source.indexOf('    let backdropPointer');
const end = source.lastIndexOf("    document.addEventListener('pointerdown'", source.indexOf('document.documentElement.dataset.inputMethod'));
assert(start >= 0 && end > start);
const listeners = {};
class Dialog {
    constructor() { this.closed = false; this.cancelled = false; }
    matches(selector) { return selector === ':modal' && !this.closed; }
    getBoundingClientRect() { return { left: 10, right: 110, top: 10, bottom: 110 }; }
    dispatchEvent(event) { assert.equal(event.type, 'cancel'); return !this.cancelled; }
    close() { this.closed = true; }
}
class Event {
    constructor(type, options) { this.type = type; this.cancelable = options.cancelable; }
}
vm.runInNewContext(source.slice(start, end), {
    HTMLDialogElement: Dialog, Event,
    document: { addEventListener: (type, listener) => { listeners[type] = listener; } },
});
const dialog = new Dialog();
const click = (type, x, y) => listeners[type]({ target: dialog, clientX: x, clientY: y });
click('pointerdown', 50, 50); click('click', 2, 2);
assert.equal(dialog.closed, false);
dialog.cancelled = true;
click('pointerdown', 2, 2); click('click', 2, 2);
assert.equal(dialog.closed, false);
dialog.cancelled = false;
click('pointerdown', 2, 2); click('click', 2, 2);
assert.equal(dialog.closed, true);
console.log('Modal backdrop dismissal tests passed');
