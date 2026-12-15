const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const code = fs.readFileSync(path.join(__dirname, '../../public/js/bibms-registration-scan.js'), 'utf8');

function scan(hash) {
    const field = { value: '' };
    const actions = [];
    const form = {
        action: '/resident-register/check',
        dataset: { registrationScan: '/resident-register/scan' },
        elements: { namedItem: () => field },
        requestSubmit() { actions.push(['submit', this.action, field.value]); },
    };
    vm.runInNewContext(code, {
        document: { querySelector: () => form },
        window: {
            location: { hash, pathname: '/resident-register', search: '' },
            history: { replaceState: (_state, _title, url) => actions.push(['replace', url]) },
        },
        URLSearchParams,
    });

    return actions;
}

test('a scanned ID is removed from the address before the registration check is submitted', () => {
    const id = 'RES-000123-0123456789ABCDEF01234567';
    assert.deepEqual(scan('#register=' + id), [
        ['replace', '/resident-register'],
        ['submit', '/resident-register/scan', id],
    ]);
});

test('manual visits and malformed scan links do not auto-submit', () => {
    assert.deepEqual(scan(''), []);
    assert.deepEqual(scan('#other'), []);
    assert.deepEqual(scan('#register=RES-000123'), [['replace', '/resident-register']]);
});
