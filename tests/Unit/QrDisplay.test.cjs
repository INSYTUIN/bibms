const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../public/js/bibms-qr-display.js'), 'utf8');
const scriptUrl = 'http://bibms.test/js/bibms-qr-display.js';

function mockDocument() {
    const doc = { title: '', currentScript: { src: scriptUrl } };
    doc.createElement = tag => ({
        ownerDocument: doc,
        tag,
        dataset: {},
        children: [],
        append(child) { this.children.push(child); },
        setAttribute() {},
        addEventListener(name, handler) { this[name] = handler; },
    });
    doc.head = doc.createElement('head');
    doc.body = doc.createElement('body');
    doc.documentElement = doc.createElement('html');
    return doc;
}

function setup(title) {
    const doc = mockDocument();
    const image = { src: 'data:image/svg+xml;base64,' + Buffer.from(title).toString('base64'), alt: title + ' QR' };
    const button = doc.createElement('button');
    const status = doc.createElement('p');
    const display = {
        dataset: { qrTitle: title, qrStylesheet: 'http://bibms.test/css/bibms-qr-display.css' },
        querySelector(selector) {
            return { '[data-qr-open]': button, '[data-qr-image]': image, '[data-qr-status]': status }[selector];
        },
    };
    return { display, image, button, status };
}

function openPage(displays, blocked = false) {
    const doc = mockDocument();
    const opened = [];
    doc.querySelector = () => null;
    doc.querySelectorAll = () => displays.map(entry => entry.display);
    vm.runInNewContext(script, {
        document: doc,
        window: {
            open(url, target, features) {
                const popup = blocked ? null : {
                    document: mockDocument(), focused: 0, closed: false,
                    focus() { this.focused++; },
                };
                opened.push({ url, target, features, popup });
                return popup;
            },
        },
    });
    return opened;
}

test('arrival, departure, and registration open their own display with only the matching image', () => {
    const displays = ['Check in', 'Sign out', 'Resident account registration'].map(setup);
    const opened = openPage(displays);
    for (const entry of displays) {
        assert.equal(entry.button.hidden, false);
        entry.button.click();
    }
    assert.equal(opened.length, 3);
    for (let index = 0; index < opened.length; index++) {
        const { popup, url, target, features } = opened[index];
        assert.equal(url, '');
        assert.equal(target, '_blank');
        assert.match(features, /popup/);
        assert.equal(popup.opener, null);
        assert.equal(popup.document.title, displays[index].display.dataset.qrTitle);
        assert.equal(popup.document.body.children[0].children[1].src, displays[index].image.src);
        assert.equal(popup.document.head.children.at(-1).src, scriptUrl);
    }
    displays[0].button.click();
    assert.equal(opened.length, 3);
    assert.equal(opened[0].popup.focused, 2);
    opened[0].popup.closed = true;
    displays[0].button.click();
    assert.equal(opened.length, 4);
});

test('a blocked popup leaves the inline QR and explains what happened', () => {
    const entry = setup('Resident account registration');
    const originalImage = entry.image.src;
    openPage([entry], true);
    entry.button.click();
    assert.match(entry.status.textContent, /blocked/);
    assert.equal(entry.image.src, originalImage);
});

test('the display owns its fullscreen and close controls', async () => {
    const doc = mockDocument();
    const fullscreen = doc.createElement('button');
    const close = doc.createElement('button');
    const status = doc.createElement('p');
    const qrWindow = { querySelector: selector => ({
        '[data-qr-fullscreen]': fullscreen,
        '[data-qr-close]': close,
        '[data-qr-window-status]': status,
    })[selector] };
    doc.querySelector = () => qrWindow;
    doc.fullscreenEnabled = true;
    doc.addEventListener = (name, handler) => { doc[name] = handler; };
    doc.documentElement.requestFullscreen = async () => {
        doc.fullscreenElement = doc.documentElement;
        doc.fullscreenchange();
    };
    doc.exitFullscreen = async () => {
        doc.fullscreenElement = null;
        doc.fullscreenchange();
    };
    let closed = false;
    vm.runInNewContext(script, { document: doc, window: { close() { closed = true; } } });

    await fullscreen.click();
    assert.equal(fullscreen.textContent, 'Exit full screen');
    await fullscreen.click();
    assert.equal(fullscreen.textContent, 'Full screen');
    close.click();
    assert.equal(closed, true);
});
