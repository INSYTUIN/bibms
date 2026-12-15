const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function setup({ selected = '1', fetcher } = {}) {
    const timers = new Map();
    let nextTimer = 0;
    const events = {};
    const attributes = {};
    const requests = [];
    const controls = { hidden: true };
    const status = { textContent: '' };
    const search = {
        value: '',
        addEventListener(name, callback) { events[name] = callback; },
    };
    const select = {
        value: selected,
        options: [
            { value: '', textContent: 'Select a household' },
            { value: '1', textContent: 'HH-001 — Purok 1', parentElement: { label: 'Purok 1' } },
            { value: '2', textContent: 'HH-002 — Purok 2', parentElement: { label: 'Purok 2' } },
        ],
        setAttribute(name, value) { attributes[name] = value; },
        removeAttribute(name) { delete attributes[name]; },
        replaceChildren(placeholder, ...groups) {
            this.groups = groups;
            this.options = [placeholder, ...groups.flatMap(group => group.options)];
            this.value = placeholder.value;
        },
    };
    const container = {
        dataset: { householdSearchUrl: 'http://bibms.test/households/options' },
        querySelector(selector) {
            return {
                '[data-household-search-controls]': controls,
                '[data-household-search]': search,
                '[data-household-options]': select,
                '[data-household-search-status]': status,
            }[selector];
        },
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/bibms-household-selector.js'), 'utf8'), {
        document: {
            querySelectorAll() { return [container]; },
            createElement(tag) {
                if (tag === 'optgroup') {
                    return {
                        label: '', options: [],
                        append(option) { option.parentElement = this; this.options.push(option); },
                    };
                }
                assert.equal(tag, 'option');
                return {
                    value: '', textContent: '',
                    set innerHTML(value) { throw new Error('Unsafe HTML insertion: ' + value); },
                };
            },
        },
        window: { location: { href: 'http://bibms.test/residents/create' } },
        URL, AbortController,
        setTimeout(callback, delay) { const id = ++nextTimer; timers.set(id, { callback, delay }); return id; },
        clearTimeout(id) { timers.delete(id); },
        fetch(url, options) {
            requests.push({ url, options });
            return fetcher ? fetcher(url, options) : Promise.resolve(response([]));
        },
    });
    return {
        controls, status, search, select, requests, attributes,
        input(value) { search.value = value; events.input(); },
        enter() {
            let prevented = false;
            events.keydown({ key: 'Enter', preventDefault() { prevented = true; } });
            assert.equal(prevented, true);
        },
        async advance(delay = 250) {
            for (const [id, timer] of [...timers]) {
                if (timer.delay === delay) { timers.delete(id); timer.callback(); }
            }
            await settle();
        },
    };
}

function response(households, hasMore = false) {
    return { ok: true, json: async () => ({
        households: households.map(household => ({ purok: 'Purok 4', ...household })),
        has_more: hasMore,
    }) };
}

async function settle() {
    await new Promise(setImmediate);
}

test('search debounces typing and sends the latest query to the authenticated endpoint', async () => {
    const page = setup();
    assert.equal(page.controls.hidden, false);
    assert.equal(page.requests.length, 0);
    page.input('H');
    page.input('HH');
    page.input(' HH-040 ');
    await page.advance();

    assert.equal(page.requests.length, 1);
    assert.equal(page.requests[0].url.searchParams.get('q'), 'HH-040');
    assert.equal(page.requests[0].options.credentials, 'same-origin');
    assert.equal(page.requests[0].options.headers.Accept, 'application/json');
});

test('searching keeps the chosen household even when it is outside the results', async () => {
    const page = setup({ fetcher: async () => response([{ id: 40, label: 'HH-040 — Purok 4' }], true) });
    page.input('HH-040');
    await page.advance();

    assert.equal(page.select.value, '1');
    assert.deepEqual(Array.from(page.select.options, item => item.value), ['', '1', '40']);
    assert.match(page.status.textContent, /Keep typing/);
    assert.match(page.status.textContent, /selected household is kept/);
    assert.equal(page.attributes['aria-busy'], undefined);
});

test('results and the current selection are grouped in natural purok and household order', async () => {
    const page = setup({ selected: '2', fetcher: async () => response([
        { id: 40, label: 'HH-0001 — Purok 10', purok: 'Purok 10' },
        { id: 41, label: 'HH-0009 — Purok 2', purok: 'Purok 2' },
        { id: 42, label: 'HH-0005 — Purok 2', purok: 'Purok 2' },
    ]) });
    page.input('HH');
    await page.advance();

    assert.deepEqual(page.select.groups.map(group => group.label), ['Purok 2', 'Purok 10']);
    assert.deepEqual(page.select.options.map(option => option.value), ['', '2', '42', '41', '40']);
    assert.equal(page.select.value, '2');
});

test('results never automatically select a household and returned labels remain plain text', async () => {
    const markup = '<img src=x onerror=alert(1)>';
    const page = setup({ selected: '', fetcher: async () => response([{ id: 40, label: markup }]) });
    page.input('HH-040');
    await page.advance();

    assert.equal(page.select.value, '');
    assert.equal(page.select.options[1].textContent, markup);
    assert.equal(page.select.options[1].value, '40');
});

test('an empty search result keeps the chosen household and offers another search', async () => {
    const page = setup();
    page.input('unknown');
    await page.advance();

    assert.equal(page.select.value, '1');
    assert.match(page.status.textContent, /No matching households/);
    assert.deepEqual(Array.from(page.select.options, item => item.value), ['', '1']);
});

test('failed requests keep the existing options and report a recoverable error', async () => {
    const page = setup({ fetcher: async () => ({ ok: false }) });
    page.input('HH');
    await page.advance();

    assert.equal(page.select.value, '1');
    assert.equal(page.select.options.length, 3);
    assert.match(page.status.textContent, /Could not load households/);
    assert.equal(page.attributes['aria-busy'], undefined);
});

test('older requests cannot replace a newer result, even if cancellation is ignored', async () => {
    const pending = [];
    const page = setup({ fetcher: () => new Promise(resolve => pending.push(resolve)) });
    page.input('old query');
    await page.advance();
    page.input('latest query');
    assert.equal(page.requests[0].options.signal.aborted, true);
    await page.advance();
    pending[1](response([{ id: 40, label: 'Latest household' }]));
    await settle();
    pending[0](response([{ id: 30, label: 'Stale household' }]));
    await settle();

    assert.equal(page.select.options.some(item => item.value === '40'), true);
    assert.equal(page.select.options.some(item => item.value === '30'), false);
    assert.equal(page.select.value, '1');
});

test('typing invalidates an old response before the next search starts', async () => {
    let resolve;
    const page = setup({ fetcher: () => new Promise(callback => { resolve = callback; }) });
    page.input('old');
    await page.advance();
    page.input('new');
    resolve(response([{ id: 30, label: 'Stale household' }]));
    await settle();

    assert.equal(page.select.options.some(item => item.value === '30'), false);
    assert.match(page.status.textContent, /Searching households/);
});

test('a selection made while a search is pending is the selection preserved by its response', async () => {
    let resolve;
    const page = setup({ fetcher: () => new Promise(callback => { resolve = callback; }) });
    page.input('HH-040');
    await page.advance();
    page.select.value = '2';
    resolve(response([{ id: 40, label: 'HH-040' }]));
    await settle();

    assert.equal(page.select.value, '2');
    assert.deepEqual(Array.from(page.select.options, item => item.value), ['', '2', '40']);
});

test('Enter searches immediately without submitting the resident form or sending twice', async () => {
    const page = setup();
    page.input('HH-040');
    page.enter();
    await settle();
    await page.advance();

    assert.equal(page.requests.length, 1);
});

test('clearing search reloads initial options while retaining a selection', async () => {
    const page = setup({ fetcher: async () => response([{ id: 1, label: 'HH-001 — Purok 1' }]) });
    page.input('');
    await page.advance();

    assert.equal(page.requests[0].url.searchParams.get('q'), '');
    assert.equal(page.select.value, '1');
    assert.deepEqual(Array.from(page.select.options, item => item.value), ['', '1']);
});

test('malformed results leave the existing options and selection intact', async () => {
    const page = setup({ fetcher: async () => response([{ id: '<script>', label: 'Invalid identifier' }]) });
    page.input('HH');
    await page.advance();

    assert.equal(page.select.value, '1');
    assert.equal(page.select.options.length, 3);
    assert.match(page.status.textContent, /Could not load households/);
});

test('requests time out without losing the current selection', async () => {
    const page = setup({
        fetcher: (url, { signal }) => new Promise((resolve, reject) => {
            signal.addEventListener('abort', () => reject(new Error('Timed out')));
        }),
    });
    page.input('HH');
    await page.advance();
    assert.equal(page.attributes['aria-busy'], 'true');
    await page.advance(10000);

    assert.equal(page.select.value, '1');
    assert.equal(page.attributes['aria-busy'], undefined);
    assert.match(page.status.textContent, /Could not load households/);
});
