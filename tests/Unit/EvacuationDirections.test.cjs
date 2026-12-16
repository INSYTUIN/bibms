const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../resources/js/evacuation-directions.js'), 'utf8')
    .replace('export function', 'function');

function renderDirections({ secure = true, fetchRoute } = {}) {
    const elements = new Map();
    const clearedWatches = [];
    const requests = [];
    const positionLayers = [];
    const geolocation = {
        watchPosition(success, failure) {
            this.update = (latitude, longitude) => success({ coords: { latitude, longitude, accuracy: 15 } });
            this.fail = failure;
            return 0;
        },
        clearWatch(id) { clearedWatches.push(id); },
    };
    const map = {
        closePopup() {},
        fitBounds() {},
        getBounds: () => ({ contains: () => true }),
    };
    function layer() {
        return {
            visible: false,
            setLatLng(point) { this.point = point; return this; },
            setRadius(radius) { this.radius = radius; return this; },
            addTo() { this.visible = true; return this; },
            remove() { this.visible = false; },
            bringToFront() {},
        };
    }
    const leaflet = {
        circleMarker() { return positionLayers[0] = layer(); },
        circle() { return positionLayers[1] = layer(); },
        geoJSON(geometry) {
            map.route = { ...layer(), geometry, getBounds: () => ({ extend() { return this; } }) };
            return map.route;
        },
    };
    const section = {
        querySelector(selector) {
            const node = {
                addEventListener(name, handler) { this[name] = handler; },
                replaceChildren(...children) { this.children = children; },
                focus() {},
            };
            elements.set(selector, node);
            return node;
        },
    };
    const setup = vm.runInNewContext(script + '\naddResidentDirections;', {
        navigator: { geolocation },
        window: { isSecureContext: secure, addEventListener() {} },
        document: { createElement: () => ({}) },
        fetch(url, options) {
            requests.push({ url, options });
            return fetchRoute(url, options);
        },
        AbortController, setTimeout, clearTimeout,
    });
    const track = setup(leaflet, map, section, (latitude, longitude) => [latitude, longitude]);
    const element = name => elements.get('[data-' + name + ']');
    return { geolocation, track, element, requests, clearedWatches, positionLayers, map };
}

test('showing and hiding the live position does not request a route', () => {
    const { geolocation, element, requests, clearedWatches, positionLayers } = renderDirections();
    assert.equal(geolocation.update, undefined);
    element('location-start').click();
    geolocation.update(6.7313, 125.347);
    geolocation.update(6.7314, 125.348);
    assert.equal(positionLayers[0].point[0], 6.7314);
    assert.equal(positionLayers[1].radius, 15);
    assert.equal(requests.length, 0);

    element('location-stop').click();
    geolocation.update(6.7315, 125.349);
    assert.deepEqual(clearedWatches, [0]);
    assert.ok(positionLayers.every(positionLayer => !positionLayer.visible));
});

test('tracking waits for permission and handles declined or insecure location access', () => {
    const denied = renderDirections();
    denied.track('Center A', [6.7296, 125.356]);
    assert.equal(denied.requests.length, 0);
    denied.geolocation.fail({ code: 1 });
    assert.match(denied.element('location-status').textContent, /declined/);
    assert.equal(denied.element('route-panel').hidden, true);
    assert.equal(denied.element('location-start').hidden, false);

    const insecure = renderDirections({ secure: false });
    insecure.track('Center A', [6.7296, 125.356]);
    assert.match(insecure.element('location-status').textContent, /HTTPS/);
    assert.equal(insecure.geolocation.update, undefined);
    assert.equal(insecure.requests.length, 0);
});

test('tracking shows road geometry and named turns, and stopping clears the route', async () => {
    const geometry = { type: 'LineString', coordinates: [[125.347, 6.7313], [125.356, 6.7296]] };
    const { geolocation, track, element, requests, map } = renderDirections({
        fetchRoute: async () => ({
            ok: true,
            json: async () => ({
                code: 'Ok',
                routes: [{
                    geometry, distance: 1250, duration: 180,
                    legs: [{ steps: [
                        { maneuver: { type: 'turn', modifier: 'right' }, name: 'Balutakay Road', distance: 120 },
                        { maneuver: { type: 'arrive' }, distance: 0 },
                    ] }],
                }],
            }),
        }),
    });
    track('Center A', [6.7296, 125.356]);
    geolocation.update(6.7313, 125.347);
    await new Promise(setImmediate);
    assert.match(requests[0].url, /125\.347,6\.7313;125\.356,6\.7296\?steps=true/);
    assert.equal(requests[0].options.credentials, 'omit');
    assert.equal(map.route.geometry, geometry);
    assert.match(element('route-status').textContent, /1\.3 km · About 3 min by car/);
    assert.equal(element('route-steps').children[0].textContent, 'Turn right onto Balutakay Road for 120 m');
    geolocation.update(6.7314, 125.348);
    assert.equal(requests.length, 1);

    element('location-stop').click();
    assert.equal(map.route.visible, false);
    assert.equal(element('route-panel').hidden, true);
});

test('a response that arrives after tracking stops cannot restore the route', async () => {
    let complete;
    const { geolocation, track, element, requests, map } = renderDirections({
        fetchRoute: () => new Promise(resolve => { complete = resolve; }),
    });
    track('Center A', [6.7296, 125.356]);
    geolocation.update(6.7313, 125.347);
    element('location-stop').click();
    assert.equal(requests[0].options.signal.aborted, true);
    complete({ ok: false, json: async () => ({ code: 'NoRoute' }) });
    await new Promise(setImmediate);
    assert.equal(element('route-panel').hidden, true);
    assert.equal(map.route, undefined);
});

test('a missing route leaves the map usable with a directions fallback', async () => {
    const { geolocation, track, element, map } = renderDirections({
        fetchRoute: async () => ({ ok: false, json: async () => ({ code: 'NoRoute' }) }),
    });
    track('Center A', [6.7296, 125.356]);
    geolocation.update(6.7313, 125.347);
    await new Promise(setImmediate);
    assert.match(element('route-status').textContent, /No mapped driving route.*Google Maps/);
    assert.equal(element('route-refresh').disabled, false);
    assert.equal(map.route, undefined);
});
