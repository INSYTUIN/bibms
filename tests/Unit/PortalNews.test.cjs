const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../public/js/bibms-news.js'), 'utf8');

function openPortal(preference, storageBlocked = false) {
    const saved = [];
    const requests = [];
    const container = {
        dataset: { localNews: '/portal/news' },
        setAttribute() {},
        querySelectorAll() { return []; },
    };
    const disclosure = {
        open: true,
        querySelector() { return container; },
        addEventListener(_name, callback) { this.toggle = callback; },
    };

    vm.runInNewContext(script, {
        document: { querySelector: () => disclosure },
        window: {
            localStorage: {
                getItem() {
                    if (storageBlocked) throw new Error('Storage disabled');
                    return preference;
                },
                setItem(key, value) {
                    if (storageBlocked) throw new Error('Storage disabled');
                    saved.push([key, value]);
                },
            },
            setTimeout() { return 1; },
            clearTimeout() {},
        },
        AbortController,
        fetch(url) {
            requests.push(url);
            return Promise.resolve({ ok: true, text: () => '<p>Local headline</p>' });
        },
    });

    return {
        disclosure, requests, saved,
        toggle(open) {
            disclosure.open = open;
            disclosure.toggle();
        },
    };
}

test('the news returns collapsed after hiding and waits to load until reopened', () => {
    const portal = openPortal('closed');
    assert.equal(portal.disclosure.open, false);
    assert.deepEqual(portal.requests, []);

    portal.toggle(true);
    portal.toggle(false);
    portal.toggle(true);

    assert.deepEqual(portal.requests, ['/portal/news']);
    assert.deepEqual(portal.saved, [
        ['bibms.portal.localNews', 'open'],
        ['bibms.portal.localNews', 'closed'],
        ['bibms.portal.localNews', 'open'],
    ]);
});

test('the news starts open on a first visit and remains usable with blocked storage', () => {
    for (const blocked of [false, true]) {
        const portal = openPortal(null, blocked);
        assert.equal(portal.disclosure.open, true);
        portal.toggle(false);
        portal.toggle(true);
        assert.deepEqual(portal.requests, ['/portal/news']);
    }
});
