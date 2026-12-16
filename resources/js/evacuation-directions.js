const routingEndpoint = 'https://routing.openstreetmap.de/routed-car/route/v1/driving/';
const routeOptions = 'steps=true&geometries=geojson&overview=full';
const routeFallback = 'Try again or open Google Maps directions from the center card.';

function formatDistance(meters) {
    return meters < 1000 ? Math.round(meters) + ' m' : (meters / 1000).toFixed(1) + ' km';
}

function describeStep({ maneuver, name, ref, distance }, destination) {
    const road = name || ref;
    const ontoRoad = road ? ' onto ' + road : '';
    const direction = maneuver.modifier?.replace('slight ', 'slightly ').replace('sharp ', 'sharply ');
    let instruction;

    switch (maneuver.type) {
        case 'depart':
            instruction = road ? 'Start on ' + road : 'Follow the road from your starting point';
            break;
        case 'arrive':
            return 'Arrive at ' + destination;
        case 'roundabout':
        case 'rotary':
        case 'roundabout turn':
            instruction = maneuver.exit
                ? 'At the roundabout, take exit ' + maneuver.exit + ontoRoad
                : 'Enter the roundabout';
            break;
        case 'exit roundabout':
        case 'exit rotary':
            instruction = 'Exit the roundabout' + ontoRoad;
            break;
        case 'merge':
            instruction = 'Merge' + ontoRoad;
            break;
        case 'fork':
            instruction = 'Keep ' + (direction?.endsWith('left') ? 'left' : 'right') + ' at the fork' + ontoRoad;
            break;
        case 'on ramp':
        case 'off ramp':
            instruction = 'Take the ' + (maneuver.type === 'on ramp' ? 'entrance' : 'exit') + ' ramp' + ontoRoad;
            break;
        default:
            if (direction === 'uturn') {
                instruction = 'Make a U-turn' + ontoRoad;
            } else if (direction?.endsWith('left') || direction?.endsWith('right')) {
                instruction = 'Turn ' + direction + ontoRoad;
            } else {
                instruction = road ? 'Continue on ' + road : 'Continue straight';
            }
    }

    return distance > 0 ? instruction + ' for ' + formatDistance(distance) : instruction;
}

export function addResidentDirections(L, map, section, coordinates) {
    const controls = section.querySelector('[data-location-controls]');
    const showButton = section.querySelector('[data-location-start]');
    const stopButton = section.querySelector('[data-location-stop]');
    const locationStatus = section.querySelector('[data-location-status]');
    const panel = section.querySelector('[data-route-panel]');
    const routeTitle = section.querySelector('[data-route-title]');
    const routeStatus = section.querySelector('[data-route-status]');
    const steps = section.querySelector('[data-route-steps]');
    const refreshButton = section.querySelector('[data-route-refresh]');
    const geolocation = navigator.geolocation;

    const positionDot = L.circleMarker([0, 0], {
        radius: 8, color: '#fff', weight: 3, fillColor: '#1167af', fillOpacity: 1, interactive: false,
    });
    const accuracyArea = L.circle([0, 0], {
        radius: 0, color: '#1167af', weight: 1, fillOpacity: 0.13, interactive: false,
    });
    let watch = null;
    let position = null;
    let destination = null;
    let routeOnFix = false;
    let routeLine = null;
    let routeRequest = null;
    let nextRequestAt = 0;

    function clearRoute() {
        routeRequest?.abort();
        routeRequest = null;
        routeLine?.remove();
        routeLine = null;
        steps.replaceChildren();
        steps.hidden = true;
        refreshButton.disabled = true;
    }

    function stopLocation() {
        if (watch) geolocation.clearWatch(watch.id);
        watch = null;
        position = null;
        destination = null;
        routeOnFix = false;
        positionDot.remove();
        accuracyArea.remove();
        clearRoute();
        panel.hidden = true;
        showButton.hidden = false;
        stopButton.hidden = true;
        locationStatus.textContent = 'Location hidden.';
    }

    async function loadRoute() {
        if (!position || !destination) return;

        clearRoute();
        routeStatus.textContent = 'Finding a driving route…';
        const request = new AbortController();
        routeRequest = request;
        const start = position;
        const target = destination;
        const points = [start, target.point].map(point => [...point].reverse().join(',')).join(';');
        let timeout;
        try {
            const waitTime = Math.max(nextRequestAt - Date.now(), 0);
            if (waitTime) await new Promise(resolve => setTimeout(resolve, waitTime));
            if (request.signal.aborted) return;
            nextRequestAt = Date.now() + 1000;
            timeout = setTimeout(() => request.abort(), 12000);
            const response = await fetch(routingEndpoint + points + '?' + routeOptions, {
                signal: request.signal, credentials: 'omit', referrerPolicy: 'strict-origin-when-cross-origin',
            });
            const data = await response.json();
            if (routeRequest !== request) return;
            if (data.code === 'NoRoute' || data.code === 'NoSegment') {
                routeStatus.textContent = 'No mapped driving route was found. ' + routeFallback;
                return;
            }

            const route = data.routes?.[0];
            if (!response.ok || data.code !== 'Ok' || route?.geometry?.type !== 'LineString'
                || !Array.isArray(route.geometry.coordinates) || route.geometry.coordinates.length < 2
                || !Number.isFinite(route.distance)
                || !Number.isFinite(route.duration) || !Array.isArray(route.legs)) {
                throw new Error('Routing response was incomplete');
            }

            const routeSteps = route.legs.flatMap(leg => leg.steps).map(step => {
                const item = document.createElement('li');
                item.textContent = describeStep(step, target.name);
                return item;
            });
            routeLine = L.geoJSON(route.geometry, {
                style: { color: '#146e51', weight: 6, opacity: 0.9 },
                interactive: false,
            }).addTo(map);
            positionDot.bringToFront();
            map.fitBounds(routeLine.getBounds().extend(position || start).extend(target.point), {
                maxZoom: 17, padding: [26, 26],
            });

            const minutes = Math.max(1, Math.round(route.duration / 60));
            routeStatus.textContent = formatDistance(route.distance) + ' · About ' + minutes + ' min by car';
            steps.replaceChildren(...routeSteps);
            steps.hidden = routeSteps.length === 0;
        } catch {
            if (routeRequest !== request) return;
            clearRoute();
            routeStatus.textContent = 'Driving directions are temporarily unavailable. ' + routeFallback;
        } finally {
            clearTimeout(timeout);
            if (routeRequest === request) routeRequest = null;
            if (destination && !routeRequest) refreshButton.disabled = !position;
        }
    }

    function showPosition({ coords }) {
        const point = coordinates(coords.latitude, coords.longitude);
        if (!point) return;

        const firstFix = !position;
        position = point;
        if (Number.isFinite(coords.accuracy) && coords.accuracy > 0) {
            accuracyArea.setLatLng(point).setRadius(coords.accuracy).addTo(map);
        } else {
            accuracyArea.remove();
        }
        positionDot.setLatLng(point).addTo(map).bringToFront();
        if (firstFix) {
            locationStatus.textContent = 'The blue dot shows your current location.';
            if (!destination && !map.getBounds().contains(point)) {
                map.setView(point, Math.max(15, map.getZoom()));
            }
        }
        if (routeOnFix) {
            routeOnFix = false;
            loadRoute();
        }
        refreshButton.disabled = !destination || Boolean(routeRequest);
    }

    function startLocation() {
        if (!window.isSecureContext || !geolocation) {
            stopLocation();
            locationStatus.textContent = window.isSecureContext
                ? 'Location access is unavailable in this browser. You can still use the center map and map links.'
                : 'Open the site over HTTPS to share your location on this device. You can still use the center map and map links.';
            return;
        }
        if (watch) return;

        showButton.hidden = true;
        stopButton.hidden = false;
        locationStatus.textContent = 'Waiting for your device location…';
        const currentWatch = {};
        watch = currentWatch;
        currentWatch.id = geolocation.watchPosition(fix => {
            if (watch === currentWatch) showPosition(fix);
        }, error => {
            if (watch !== currentWatch) return;
            if (error.code === 1 || !position) {
                stopLocation();
                locationStatus.textContent = error.code === 1
                    ? 'Location access was declined. You can allow it in your browser settings or use the center map and map links.'
                    : 'Your location is unavailable. Try again or use the center map and map links.';
                return;
            }
            position = null;
            refreshButton.disabled = true;
            locationStatus.textContent = 'Location signal lost. The map shows your last known location.';
        }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 });
    }

    controls.hidden = false;
    showButton.addEventListener('click', () => {
        startLocation();
        locationStatus.focus({ preventScroll: true });
    });
    stopButton.addEventListener('click', () => {
        stopLocation();
        showButton.focus();
    });
    refreshButton.addEventListener('click', loadRoute);
    window.addEventListener('pagehide', stopLocation);

    return (name, point) => {
        map.closePopup();
        clearRoute();
        destination = { name, point };
        panel.hidden = false;
        routeTitle.textContent = 'Driving directions to ' + name;
        routeStatus.textContent = 'Waiting for your location to calculate a route…';
        if (position) {
            loadRoute();
        } else {
            routeOnFix = true;
            startLocation();
        }
        locationStatus.focus({ preventScroll: true });
    };
}
