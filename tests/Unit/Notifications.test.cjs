const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/bibms-notifications.js'), 'utf8');
const flush = async () => { for (let i = 0; i < 5; i++) await new Promise(resolve => setImmediate(resolve)); };

class Element {
    constructor(tag = 'div') {
        this.tag = tag;
        this.children = [];
        this.events = {};
        this.attributes = {};
        this.dataset = {};
        this.textContent = '';
        this.hidden = false;
        this.disabled = false;
        this.open = false;
    }
    append(...children) { this.children.push(...children); }
    replaceChildren(...children) { this.children = children; }
    contains(node) { return node === this || this.children.some(child => child.contains(node)); }
    setAttribute(name, value) { this.attributes[name] = value; }
    addEventListener(name, handler) { this.events[name] = handler; }
    set innerHTML(value) { throw new Error('Unsafe HTML insertion: ' + value); }
}

function setup(fetcher = async () => ({ unread: 0, items: [] })) {
    const root = new Element();
    root.dataset = { feedUrl: 'http://bibms.test/notifications/feed', readAllUrl: 'http://bibms.test/notifications/read-all' };
    const list = new Element();
    const count = new Element();
    const status = new Element();
    const readAll = new Element('form');
    const readButton = new Element('button');
    readAll.querySelector = () => readButton;
    const nodes = { '[data-notification-list]': list, '[data-notification-count]': count, '[data-notification-status]': status, '[data-notification-read-all]': readAll };
    root.querySelector = selector => nodes[selector];
    const document = {
        hidden: false, activeElement: null, events: {},
        createElement: tag => new Element(tag),
        querySelector: selector => selector === '[data-notifications]' ? root : { content: 'notification-csrf' },
        addEventListener(name, handler) { this.events[name] = handler; },
    };
    const events = {};
    const requests = [];
    const timers = new Map();
    let id = 0;
    vm.runInNewContext(source, {
        document, URL, AbortController,
        window: { location: { href: 'http://bibms.test/home', origin: 'http://bibms.test' }, addEventListener(name, handler) { events[name] = handler; } },
        setTimeout(callback, delay) { timers.set(++id, { callback, delay }); return id; },
        clearTimeout(timer) { timers.delete(timer); },
        async fetch(url, options) {
            const call = { url: String(url), options };
            requests.push(call);
            const data = await fetcher(call);
            return { ok: !data.http_status, status: data.http_status || 200, json: async () => data };
        },
    });
    const tick = async () => {
        const entry = [...timers].find(([, timer]) => timer.delay === 30000);
        assert.ok(entry, 'Expected a scheduled refresh');
        timers.delete(entry[0]);
        await entry[1].callback();
        await flush();
    };
    return { root, list, count, status, readAll, readButton, document, events, requests, timers, tick };
}

const item = (id, unread = true, message = 'A barangay update') => ({
    id: String(id), title: 'New announcement', message, time: 'Nov 16, 10:00 AM', unread,
    open_url: 'http://bibms.test/notifications/' + id + '/open',
});

test('the bell badge updates counts and empty states', async () => {
    let unread = 107;
    const ui = setup(async () => ({ unread, items: [] }));
    await flush();
    assert.equal(ui.count.textContent, '99+');
    assert.equal(ui.count.hidden, false);
    assert.equal(ui.status.textContent, '107 unread');

    unread = 0;
    await ui.tick();
    assert.equal(ui.count.hidden, true);
    assert.equal(ui.readButton.disabled, true);
    assert.match(ui.list.children[0].textContent, /all caught up/);
});

test('preview text is escaped and opening a notification uses POST and a CSRF token', async () => {
    const hostile = '<script>alert(1)</script>';
    const ui = setup(async () => ({ unread: 1, items: [item(1, true, hostile)] }));
    await flush();
    const form = ui.list.children[0];
    assert.equal(form.method, 'POST');
    assert.equal(form.action, 'http://bibms.test/notifications/1/open');
    assert.equal(form.children[0].name, '_token');
    assert.equal(form.children[0].value, 'notification-csrf');
    assert.equal(form.children[1].children[0].children[1].textContent, hostile);
});

test('mark all as read sends a scoped request and refreshes the badge', async () => {
    let unread = 1;
    const ui = setup(async call => {
        if (call.url.endsWith('read-all')) { unread = 0; return { ok: true }; }
        return { unread, items: [item(1, unread > 0)] };
    });
    await flush();
    let prevented = false;
    await ui.readAll.events.submit({ preventDefault() { prevented = true; } });
    await flush();

    assert.equal(prevented, true);
    const request = ui.requests.find(call => call.url.endsWith('read-all'));
    assert.equal(request.options.method, 'POST');
    assert.equal(request.options.headers['X-CSRF-TOKEN'], 'notification-csrf');
    assert.equal(ui.count.hidden, true);
});

test('polling keeps keyboard focus inside the preview and renders changes after focus leaves', async () => {
    let items = [item(1)];
    const ui = setup(async () => ({ unread: items.length, items }));
    await flush();
    const form = ui.list.children[0];
    ui.document.activeElement = form.children[1];
    items = [item(2), item(1)];
    await ui.tick();
    assert.equal(ui.list.children[0], form);
    assert.equal(ui.list.children.length, 1);
    assert.equal(ui.count.textContent, '2');

    ui.document.activeElement = null;
    await ui.tick();
    assert.equal(ui.list.children.length, 2);
});

test('hidden tabs pause polling and browser back restores notification updates', async () => {
    const ui = setup();
    await flush();
    ui.requests.length = 0;
    ui.document.hidden = true;
    await ui.tick();
    assert.equal(ui.requests.length, 0);
    ui.events.pagehide();
    ui.document.hidden = false;
    ui.events.pageshow({ persisted: true });
    await flush();
    assert.equal(ui.requests.length, 1);
});

test('permission loss stops polling without presenting notifications from another session', async () => {
    const ui = setup(async () => ({ http_status: 403 }));
    await flush();
    assert.equal(ui.readButton.disabled, true);
    assert.match(ui.status.textContent, /sign in again/);
    assert.equal([...ui.timers.values()].filter(timer => timer.delay === 30000).length, 0);
});

test('temporary errors recover without erasing already displayed previews', async () => {
    let fail = false;
    const ui = setup(async () => {
        if (fail) throw new Error('Offline');
        return { unread: 1, items: [item(1)] };
    });
    await flush();
    const form = ui.list.children[0];
    fail = true;
    await ui.tick();
    assert.equal(ui.list.children[0], form);
    assert.match(ui.status.textContent, /Reconnecting/);
    fail = false;
    await ui.tick();
    assert.equal(ui.status.textContent, '1 unread');
});

test('the bell never submits CSRF tokens to an external notification URL', async () => {
    const ui = setup(async () => ({ unread: 1, items: [{ ...item(1), open_url: 'https://example.com/open' }] }));
    await flush();
    assert.equal(ui.list.children.length, 0);
});
