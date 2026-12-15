const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../public/js/bibms-projects-disclosure.js'), 'utf8');

function openOverview({ preference, hash = '', storageBlocked = false } = {}) {
    const saved = [];
    const projects = { open: true, addEventListener(_event, handler) { this.toggle = handler; } };
    const window = {
        location: { hash },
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
        addEventListener(_event, handler) { this.hashchange = handler; },
    };
    vm.runInNewContext(script, { window, document: { querySelector: () => projects } });
    return { projects, saved, window };
}

test('the overview restores and updates the project visibility preference', () => {
    const { projects, saved } = openOverview({ preference: 'closed' });
    assert.equal(projects.open, false);
    projects.open = true;
    projects.toggle();
    assert.deepEqual(saved, [['bibms.portal.projects', 'open']]);
});

test('project links open the section even after the resident hides it', () => {
    const linked = openOverview({ preference: 'closed', hash: '#barangay-projects' });
    assert.equal(linked.projects.open, true);
    const overview = openOverview({ preference: 'closed' });
    overview.window.location.hash = '#barangay-projects';
    overview.window.hashchange();
    assert.equal(overview.projects.open, true);
});

test('the section works without browser storage', () => {
    const { projects } = openOverview({ storageBlocked: true });
    assert.equal(projects.open, true);
    projects.open = false;
    assert.doesNotThrow(() => projects.toggle());
});
