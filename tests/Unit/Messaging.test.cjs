const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/bibms-messages.js'), 'utf8');
const flush = async () => { for (let i = 0; i < 6; i++) await new Promise(resolve => setImmediate(resolve)); };

class Element {
    constructor(tag = 'div') {
        this.tag = tag;
        this.children = [];
        this.dataset = {};
        this.attributes = {};
        this.events = {};
        this.hidden = false;
        this.disabled = false;
        this.textContent = '';
        this.scrollHeight = 100;
        this.clientHeight = 100;
        this.scrollTop = 0;
    }
    append(...children) { this.children.push(...children); }
    setAttribute(name, value) { this.attributes[name] = value; }
    addEventListener(name, handler) { this.events[name] = handler; }
    querySelector() { return null; }
    set innerHTML(value) { throw new Error('Untrusted HTML must not be inserted: ' + value); }
}

function setup({ thread = false, fetcher } = {}) {
    const badge = new Element();
    badge.dataset.messageUnread = 'http://bibms.test/messages/unread';
    const log = new Element();
    const composer = new Element('fieldset');
    const locked = new Element();
    const connection = new Element();
    const status = new Element();
    const root = new Element();
    root.dataset = { lastId: '0', feedUrl: 'http://bibms.test/messages/thread/feed', readUrl: 'http://bibms.test/messages/thread/read' };
    const nodes = { '[data-message-log]': log, '[data-message-composer]': composer, '[data-message-locked]': locked, '[data-message-connection]': connection };
    root.querySelector = selector => nodes[selector] || null;
    const document = {
        hidden: false,
        events: {},
        querySelector(selector) {
            return {
                '[data-message-unread]': badge,
                '[data-message-thread]': thread ? root : null,
                '[data-message-status]': status,
                'meta[name="csrf-token"]': { content: 'test-csrf-token' },
            }[selector] || null;
        },
        createElement: tag => new Element(tag),
        addEventListener(name, handler) { this.events[name] = handler; },
    };
    const events = {};
    const requests = [];
    const timers = new Map();
    let timerId = 0;
    const window = {
        location: { href: 'http://bibms.test/messages' },
        addEventListener(name, handler) { events[name] = handler; },
    };
    vm.runInNewContext(source, {
        document, window, URL, AbortController,
        setTimeout(callback, delay) { const id = ++timerId; timers.set(id, { callback, delay }); return id; },
        clearTimeout(id) { timers.delete(id); },
        async fetch(url, options) {
            const call = { url: String(url), options };
            requests.push(call);
            const result = fetcher ? await fetcher(call) : { total: 0 };
            return { ok: !result.http_status, status: result.http_status || 200, json: async () => result };
        },
    });
    const tick = async (delay = 15000) => {
        const match = [...timers].find(([, timer]) => timer.delay === delay);
        assert.ok(match, 'Expected a scheduled refresh');
        timers.delete(match[0]);
        await match[1].callback();
        await flush();
    };
    return { badge, root, log, composer, locked, connection, status, document, events, requests, timers, tick };
}

const message = (id, body = 'Saved message') => ({ id, body, sender: 'Health staff', time: 'Nov 16, 2026 3:00 PM', kind: 'text', mine: false });
const feed = (messages, canSend = true) => ({ messages, cursor: messages.at(-1)?.id || 0, has_more: false, can_send: canSend, status: canSend ? 'Approved' : 'Awaiting approval' });

test('sidebar shows unread totals and hides an empty badge', async () => {
    let total = 104;
    const ui = setup({ fetcher: async () => ({ total }) });
    await flush();
    assert.equal(ui.badge.textContent, '99+');
    assert.equal(ui.badge.hidden, false);
    assert.equal(ui.badge.attributes['aria-label'], '104 unread messaging items');

    total = 0;
    await ui.tick();
    assert.equal(ui.badge.hidden, true);
});

test('polling appends text safely and sends a CSRF protected read marker for displayed messages', async () => {
    const hostile = '<img src=x onerror=alert(1)>';
    const ui = setup({ thread: true, fetcher: async call => {
        if (call.url.includes('/feed')) return feed([message(1, hostile)]);
        if (call.url.includes('/read')) return { ok: true };
        return { total: 0 };
    } });
    await flush();

    assert.equal(ui.log.children.length, 1);
    assert.equal(ui.log.children[0].children[1].textContent, hostile);
    assert.equal(ui.status.textContent, 'Approved');
    assert.equal(ui.composer.disabled, false);
    const receipt = ui.requests.find(call => call.url.includes('/read'));
    assert.equal(receipt.options.headers['X-CSRF-TOKEN'], 'test-csrf-token');
    assert.deepEqual(JSON.parse(receipt.options.body), { message_id: 1 });
    await ui.tick();
    assert.equal(ui.log.children.length, 1);
    assert.equal(ui.requests.filter(call => call.url.includes('/read')).length, 1);
});

test('messages are not marked read while the user reads earlier content', async () => {
    let id = 1;
    const ui = setup({ thread: true, fetcher: async call => {
        if (call.url.includes('/feed')) return feed([message(id)]);
        return { total: 0 };
    } });
    await flush();
    ui.requests.length = 0;
    ui.log.scrollHeight = 1200;
    ui.log.scrollTop = 0;
    id = 2;

    await ui.tick();
    assert.equal(ui.log.scrollTop, 0);
    assert.equal(ui.requests.filter(call => call.url.includes('/read')).length, 0);

    ui.log.scrollTop = 1150;
    await ui.log.events.scroll();
    const receipt = ui.requests.find(call => call.url.includes('/read'));
    assert.deepEqual(JSON.parse(receipt.options.body), { message_id: 2 });
});

test('pending and approved states disable and enable the composer as approval changes', async () => {
    let approved = false;
    const ui = setup({ thread: true, fetcher: async call => call.url.includes('/feed') ? feed([], approved) : { total: 0 } });
    await flush();
    assert.equal(ui.composer.disabled, true);
    approved = true;
    await ui.tick();
    assert.equal(ui.composer.disabled, false);
    assert.equal(ui.locked.hidden, true);
});

test('visibility changes do not create overlapping polling loops', async () => {
    let release;
    const held = new Promise(resolve => { release = resolve; });
    let calls = 0;
    const ui = setup({ thread: true, fetcher: async call => {
        if (call.url.includes('/feed')) { calls++; await held; return feed([]); }
        return { total: 0 };
    } });
    await flush();
    ui.document.events.visibilitychange();
    assert.equal([...ui.timers.values()].filter(timer => timer.delay === 500).length, 0);
    release();
    await flush();
    assert.equal(calls, 1);
    assert.equal([...ui.timers.values()].filter(timer => timer.delay === 15000).length, 1);
});

test('hidden tabs pause requests and navigation restores polling from browser cache', async () => {
    const ui = setup();
    await flush();
    ui.requests.length = 0;
    ui.document.hidden = true;
    await ui.tick();
    assert.equal(ui.requests.length, 0);

    ui.events.pagehide();
    assert.equal([...ui.timers.values()].filter(timer => timer.delay === 15000).length, 0);
    ui.document.hidden = false;
    ui.events.pageshow({ persisted: true });
    await flush();
    assert.equal(ui.requests.length, 1);
});

test('a temporary network failure schedules recovery and preserves rendered messages', async () => {
    let fail = true;
    const ui = setup({ thread: true, fetcher: async call => {
        if (call.url.includes('/feed')) {
            if (fail) throw new Error('Offline');
            return feed([message(1)]);
        }
        return { total: 0 };
    } });
    await flush();
    assert.match(ui.connection.textContent, /Retrying automatically/);
    fail = false;
    await ui.tick();
    assert.equal(ui.log.children.length, 1);
    assert.equal(ui.connection.textContent, 'Messages refresh automatically.');
});


test('loss of messaging access stops refreshes and locks the reply form', async () => {
    const ui = setup({ thread: true, fetcher: async () => ({ http_status: 403 }) });
    await flush();

    assert.equal(ui.composer.disabled, true);
    assert.match(ui.connection.textContent, /access has changed/);
    assert.equal([...ui.timers.values()].filter(timer => timer.delay === 15000).length, 0);
    assert.equal(ui.requests.length, 1);
});
