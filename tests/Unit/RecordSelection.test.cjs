const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function control() {
    const listeners = {};
    const attributes = {};
    return {
        checked: false, disabled: false, hidden: false, indeterminate: false, textContent: '', focused: false,
        addEventListener(event, callback) { (listeners[event] ??= []).push(callback); },
        setAttribute(name, value) { attributes[name] = value; },
        getAttribute(name) { return attributes[name] ?? null; },
        focus() { this.focused = true; },
        dispatch(event, detail = {}) { (listeners[event] ?? []).forEach(callback => callback(detail)); },
        click() { if (!this.disabled) this.dispatch('click'); },
        change() { this.dispatch('change'); }
    };
}

function setup(sizes) {
    const forms = sizes.map((size, index) => {
        const all = control();
        const count = control();
        const submit = control();
        const enable = control();
        const cancel = control();
        const summary = control();
        const menu = { open: false, querySelector() { return summary; } };
        const controls = {
            querySelector(selector) {
                return { '[data-delete-enable]': enable, '[data-delete-menu]': menu }[selector];
            }
        };
        const form = Object.assign(control(), {
            id: 'delete-register-' + index, all, count, submit, enable, cancel, menu, summary,
            closest() { return controls; },
            querySelector(selector) {
                return {
                    '[data-delete-select-all]': all, '[data-delete-count]': count,
                    '[data-delete-selected]': submit, '[data-delete-cancel]': cancel
                }[selector];
            }
        });
        form.items = Array.from({ length: size }, () => Object.assign(control(), { form }));
        form.sections = Array.from({ length: size + 1 }, () => {
            const section = control();
            section.setAttribute('data-delete-for', form.id);
            return section;
        });
        return form;
    });
    const events = {};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/bibms-delete.js'), 'utf8'), {
        document: {
            querySelectorAll(selector) {
                if (selector === '[data-delete-selection]') return forms;
                if (selector === '[data-delete-item]') return forms.flatMap(form => form.items);
                if (selector === '[data-delete-for]') return forms.flatMap(form => form.sections);
                throw new Error('Unexpected selector: ' + selector);
            }
        },
        window: { addEventListener(event, callback) { (events[event] ??= []).push(callback); } }
    });
    return { forms, events };
}

test('registers start with selection controls and columns hidden', () => {
    const { forms: [form] } = setup([3]);
    assert.equal(form.hidden, true);
    assert.ok(form.sections.every(section => section.hidden));
    assert.ok(form.items.every(item => !item.checked));
    assert.equal(form.submit.disabled, true);
    assert.equal(form.enable.textContent, 'Select records');
    assert.equal(form.enable.getAttribute('aria-expanded'), 'false');
});

test('the Actions menu enables selection and focuses the first checkbox', () => {
    const { forms: [form] } = setup([2]);
    form.menu.open = true;
    form.enable.click();
    assert.equal(form.hidden, false);
    assert.ok(form.sections.every(section => !section.hidden));
    assert.equal(form.enable.getAttribute('aria-expanded'), 'true');
    assert.equal(form.items[0].focused, true);
    assert.equal(form.menu.open, false);
    assert.equal(form.submit.disabled, true);
});

test('select all affects only the active register and current page', () => {
    const { forms: [first, second] } = setup([3, 2]);
    first.enable.click();
    first.all.checked = true;
    first.all.change();
    assert.ok(first.items.every(item => item.checked));
    assert.ok(second.items.every(item => !item.checked));
    assert.equal(first.count.textContent, '3 selected');
    assert.equal(second.count.textContent, '0 selected');
    assert.equal(first.submit.disabled, false);
    assert.equal(second.hidden, true);
});

test('manual selection updates the count, indeterminate state, and bulk-delete button', () => {
    const { forms: [form] } = setup([2]);
    form.enable.click();
    form.items[0].checked = true;
    form.items[0].change();
    assert.equal(form.all.checked, false);
    assert.equal(form.all.indeterminate, true);
    assert.equal(form.count.textContent, '1 selected');
    assert.equal(form.submit.disabled, false);
    form.items[1].checked = true;
    form.items[1].change();
    assert.equal(form.all.checked, true);
    assert.equal(form.all.indeterminate, false);
    form.items.forEach(item => { item.checked = false; item.change(); });
    assert.equal(form.count.textContent, '0 selected');
    assert.equal(form.submit.disabled, true);
});

test('cancel clears selected rows, hides controls, and returns focus to Actions', () => {
    const { forms: [form] } = setup([2]);
    form.enable.click();
    form.all.checked = true;
    form.all.change();
    form.cancel.click();
    assert.equal(form.hidden, true);
    assert.ok(form.sections.every(section => section.hidden));
    assert.ok(form.items.every(item => !item.checked));
    assert.equal(form.count.textContent, '0 selected');
    assert.equal(form.all.indeterminate, false);
    assert.equal(form.submit.disabled, true);
    assert.equal(form.summary.focused, true);
    assert.equal(form.enable.textContent, 'Select records');
});

test('the menu can also exit selection mode without keeping a hidden selection', () => {
    const { forms: [form] } = setup([1]);
    form.enable.click();
    form.items[0].checked = true;
    form.items[0].change();
    form.enable.click();
    assert.equal(form.hidden, true);
    assert.equal(form.items[0].checked, false);
    assert.equal(form.enable.getAttribute('aria-expanded'), 'false');
});

test('bulk deletion cannot submit until selection mode is active and rows are selected', () => {
    const { forms: [form] } = setup([1]);
    function submit() {
        const event = { prevented: false, preventDefault() { this.prevented = true; } };
        form.dispatch('submit', event);
        return event.prevented;
    }
    assert.equal(submit(), true);
    form.enable.click();
    assert.equal(submit(), true);
    form.items[0].checked = true;
    form.items[0].change();
    assert.equal(submit(), false);
    form.cancel.click();
    assert.equal(submit(), true);
});

test('browser restoration preserves active selections but does not reveal inactive controls', () => {
    const { forms: [form], events } = setup([2]);
    form.enable.click();
    form.items[1].checked = true;
    events.pageshow.forEach(callback => callback());
    assert.equal(form.count.textContent, '1 selected');
    assert.equal(form.hidden, false);
    form.cancel.click();
    form.items[0].checked = true;
    events.pageshow.forEach(callback => callback());
    assert.equal(form.hidden, true);
    assert.ok(form.items.every(item => !item.checked));
});

test('empty registers keep selection disabled and hidden', () => {
    const { forms: [form] } = setup([0]);
    assert.equal(form.enable.disabled, true);
    assert.equal(form.all.disabled, true);
    assert.equal(form.submit.disabled, true);
    form.enable.click();
    assert.equal(form.hidden, true);
});