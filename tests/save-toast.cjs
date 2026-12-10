'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

class Element {
    constructor() {
        this.nodeType = 1;
        this.attributes = {};
        this.classes = new Set();
        this.classList = {
            add: (value) => this.classes.add(value),
            remove: (value) => this.classes.delete(value),
            contains: (value) => this.classes.has(value),
            toggle: (value, enabled) => enabled ? this.classes.add(value) : this.classes.delete(value),
        };
        this.isConnected = true;
        this.textContent = '';
        this.children = [];
    }
    set className(value) { this.classes = new Set(value.split(' ')); }
    setAttribute(name, value) { this.attributes[name] = value; }
    getAttribute(name) { return this.attributes[name] ?? null; }
    removeAttribute(name) { delete this.attributes[name]; }
    append(...nodes) { for (const node of nodes) { this.children.push(node); node.parentElement = this; } }
    get lastElementChild() { return this.children[this.children.length - 1]; }
    addEventListener(name, callback) { this[`on${name}`] = callback; }
    insertAdjacentElement(_where, node) { this.parentElement.append(node); }
    remove() { this.isConnected = false; }
    contains(node) { return node === this || node.parentElement === this; }
    matches(selector) {
        if (selector === 'input, select, textarea') return this.isControl === true;
        return (this.classes.has('message') && this.classes.has('error')) || (this.attributes.role === 'alert' && !this.classes.has('message'));
    }
    closest(selector) { return selector === 'form' ? this.form || null : selector.startsWith('.field') ? this.parentElement : this.matches() ? this : null; }
    querySelector() { return null; }
    querySelectorAll() { return []; }
    getClientRects() { return [{}]; }
}

const body = new Element();
let callback, timeout, delay, dialogs = [];
const listeners = {};
const context = {
    window: {}, Node: { ELEMENT_NODE: 1 },
    document: {
        body, documentElement: { lang: 'en' }, readyState: 'complete', activeElement: null,
        createElement: () => new Element(), querySelectorAll: (selector) => selector === 'dialog:modal' ? dialogs : [], getElementById: () => null,
        addEventListener: (name, fn) => { listeners[name] = fn; },
    },
    MutationObserver: class {
        constructor(fn) { callback = fn; }
        observe() {}
    },
    setTimeout: (fn, ms) => { timeout = fn; delay = ms; return 1; },
    clearTimeout() { timeout = null; }, requestAnimationFrame: (fn) => { fn(); return 1; }, cancelAnimationFrame() {}, queueMicrotask,
};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '..', 'assets', 'save-toast.js'), 'utf8'), context);
const toast = context.window.WLSaveToast;
toast.show('Saved');
const pill = body.children[0];
assert.equal(delay, 2500);
assert.equal(pill.children[0].textContent, '✓ Saved');
assert.equal(pill.attributes.role, 'status');
pill.lastElementChild.onclick();
assert.equal(pill.attributes['aria-hidden'], 'true');
assert.equal(pill.lastElementChild.disabled, true);
const error = new Element();
const area = new Element();
area.append(error);
error.className = 'message';
error.attributes.role = 'alert';
error.textContent = 'Saving…';
callback([{ target: error, addedNodes: [], removedNodes: [] }]);
assert.equal(delay, 2500);
error.className = 'message error';
error.textContent = 'Save failed';
callback([{ target: error, addedNodes: [], removedNodes: [] }]);
assert.equal(timeout, null);
assert.equal(pill.children[0].textContent, 'Save failed');
assert.equal(pill.attributes.role, 'alert');
assert.equal(pill.lastElementChild.disabled, false);
assert(pill.classList.contains('wl-save-toast-error'));
assert(!area.classList.contains('wl-error-area'));
assert(error.classList.contains('wl-error-text'));
assert.equal(area.children.length, 1);
toast.hideSuccess();
assert.equal(pill.getAttribute('aria-hidden'), null);
error.className = 'message ok';
error.textContent = 'Saved';
callback([{ target: error, addedNodes: [], removedNodes: [] }]);
assert.equal(pill.getAttribute('aria-hidden'), 'true');
assert(!error.classList.contains('wl-error-text'));
error.className = 'message error';
error.textContent = 'Save failed';
callback([{ target: error, addedNodes: [], removedNodes: [] }]);
error.form = { dataset: { saving: 'true' }, getAttribute: () => null };
error.textContent = '';
callback([{ target: error, addedNodes: [], removedNodes: [] }]);
assert.equal(pill.getAttribute('aria-hidden'), null);
error.form = null;
error.className = 'message error';
error.textContent = 'Another failure';
callback([{ target: error, addedNodes: [], removedNodes: [] }]);
error.isConnected = false;
callback([{ target: area, addedNodes: [], removedNodes: [error] }]);
assert(!error.classList.contains('wl-error-text'));
const field = new Element();
field.isControl = true;
field.setAttribute('aria-describedby', 'existing-help');
area.append(field);
context.window.WLFieldErrors.show(field, 'Please select a volunteer before submitting.');
assert(field.classList.contains('wl-field-invalid'));
assert.equal(field.getAttribute('aria-invalid'), 'true');
assert.equal(pill.children[0].textContent, 'Please select a volunteer before submitting.');
const description = area.lastElementChild;
assert.equal(description.textContent, 'Please select a volunteer before submitting.');
assert.equal(field.getAttribute('aria-describedby'), `existing-help ${description.id}`);
listeners.change({ target: field });
assert(!field.classList.contains('wl-field-invalid'));
assert.equal(field.getAttribute('aria-invalid'), null);
assert.equal(field.getAttribute('aria-describedby'), 'existing-help');
assert(!description.isConnected);
assert.equal(pill.getAttribute('aria-hidden'), 'true');
context.window.WLFieldErrors.show(field, 'Please select a volunteer before submitting.');
toast.error('Another error');
listeners.change({ target: field });
assert.equal(pill.getAttribute('aria-hidden'), null);
assert.equal(pill.children[0].textContent, 'Another error');
toast.show('Saved');
assert.equal(pill.children[0].textContent, '✓ Saved');
assert.equal(delay, 2500);
assert.equal(pill.attributes.role, 'status');
timeout();
assert.equal(pill.attributes['aria-hidden'], 'true');
field.validationMessage = 'Please fill out this field.';
let prevented = false;
listeners.invalid({ target: field, preventDefault: () => { prevented = true; } });
assert(prevented);
assert(field.classList.contains('wl-field-invalid'));
assert.equal(pill.children[0].textContent, field.validationMessage);
listeners.input({ target: field });
assert(!field.classList.contains('wl-field-invalid'));
assert.equal(pill.attributes['aria-hidden'], 'true');
toast.error('Dismiss me');
assert.equal(timeout, null);
pill.lastElementChild.onclick();
assert.equal(pill.attributes['aria-hidden'], 'true');
assert(!pill.classList.contains('wl-save-toast-visible'));
const dialog = new Element();
dialogs = [dialog];
toast.error('Dialog failure');
assert.equal(pill.parentElement, dialog);
dialogs = [];
listeners.close({ target: dialog });
assert.equal(pill.getAttribute('aria-hidden'), 'true');
assert.equal(pill.parentElement, body);
dialogs = [dialog];
toast.show('Saved');
dialogs = [];
listeners.close({ target: dialog });
assert.equal(pill.getAttribute('aria-hidden'), null);
assert.equal(pill.parentElement, body);
console.log('Save and error toast tests passed');
