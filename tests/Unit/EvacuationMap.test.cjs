const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../resources/js/evacuation-map.js'), 'utf8')
    .replace(/^import .+;$/gm, '');

function renderMap({ picker = false, centers = [], trackCenter = null } = {}) {
    const markers = [];
    const latitude = { value: '', addEventListener(_name, handler) { this.change = handler; } };
    const longitude = { value: '', addEventListener(_name, handler) { this.change = handler; } };
    const element = {
        dataset: { pins: JSON.stringify(centers) },
        hasAttribute: attribute => picker && attribute === 'data-map-picker',
        closest(selector) {
            if (selector === 'form') return { elements: { namedItem: name => ({ latitude, longitude })[name] } };
            return trackCenter ? {} : null;
        },
    };
    const map = {
        setView() { return this; },
        fitBounds() {},
        on(name, handler) { this[name] = handler; },
    };
    function point(lat, lng) {
        return { lat, lng, wrap() { return this; } };
    }
    const leaflet = {
        icon: options => options,
        map: () => map,
        tileLayer: () => ({ once() {}, addTo() {} }),
        marker(position, options) {
            const marker = {
                position,
                options,
                visible: false,
                addTo() { this.visible = true; return this; },
                remove() { this.visible = false; },
                setLatLng(next) { this.position = next; return this; },
                getLatLng() { return point(...this.position); },
                bindPopup(caption) { this.caption = caption; return this; },
                on(name, handler) { this[name] = handler; },
            };
            markers.push(marker);
            return marker;
        },
    };
    vm.runInNewContext(script, {
        L: leaflet,
        markerImage: '/assets/marker.png',
        markerRetinaImage: '/assets/marker-2x.png',
        markerShadow: '/assets/marker-shadow.png',
        addResidentDirections: () => trackCenter,
        document: {
            querySelectorAll: () => [element],
            createElement: () => ({
                setAttribute() {},
                append(...children) { this.children = children; },
                addEventListener(name, handler) { this[name] = handler; },
            }),
        },
    });
    return { markers, map, latitude, longitude, point };
}

test('the location picker displays a draggable pin and saves its coordinates', () => {
    const { markers, map, latitude, longitude, point } = renderMap({ picker: true });
    const [pin] = markers;
    assert.equal(pin.visible, false);
    map.click({ latlng: point(6.731522, 125.361111) });
    assert.equal(pin.visible, true);
    assert.equal(pin.options.draggable, true);
    assert.equal(pin.options.icon.iconUrl, '/assets/marker.png');
    assert.equal(latitude.value, '6.731522');
    assert.equal(longitude.value, '125.361111');

    pin.position = [6.732, 125.353];
    pin.dragend();
    assert.equal(latitude.value, '6.732000');
    assert.equal(longitude.value, '125.353000');
});

test('saved evacuation centers render labeled image pins', () => {
    const centers = [{ name: 'Sample center', latitude: '6.73', longitude: '125.36', open: true }];
    const { markers } = renderMap({ centers });
    assert.equal(markers.length, 1);
    assert.equal(markers[0].visible, true);
    assert.equal(markers[0].options.icon.iconRetinaUrl, '/assets/marker-2x.png');
    assert.equal(markers[0].caption.textContent, 'Sample center · Open');
});

test('a resident can use the pin popup to track the selected center', () => {
    const centers = [{ name: 'Sample center', latitude: '6.73', longitude: '125.36', open: true }];
    let selected;
    const { markers } = renderMap({ centers, trackCenter: (name, point) => { selected = [name, ...point]; } });
    const track = markers[0].caption.children[2];
    assert.equal(track.textContent, 'Track');
    assert.equal(selected, undefined);
    track.click();
    assert.deepEqual(selected, ['Sample center', 6.73, 125.36]);
});
