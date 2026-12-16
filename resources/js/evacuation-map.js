import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerImage from 'leaflet/dist/images/marker-icon.png';
import markerRetinaImage from 'leaflet/dist/images/marker-icon-2x.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';
import { addResidentDirections } from './evacuation-directions';

const barangayArea = [6.73, 125.36];
const maxLatitude = 85.051129;
const pinIcon = L.icon({
    iconUrl: markerImage,
    iconRetinaUrl: markerRetinaImage,
    shadowUrl: markerShadow,
    iconSize: [30, 49],
    iconAnchor: [15, 49],
    popupAnchor: [0, -45],
    shadowSize: [41, 41],
    shadowAnchor: [12, 41],
});

function coordinates(latitude, longitude) {
    if (latitude == null || longitude == null || latitude === '' || longitude === '') return null;

    const lat = Number(latitude);
    const lng = Number(longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || Math.abs(lat) > maxLatitude || Math.abs(lng) > 180) {
        return null;
    }
    return [lat, lng];
}

function addPicker(map, node) {
    const form = node.closest('form');
    const latitude = form.elements.namedItem('latitude');
    const longitude = form.elements.namedItem('longitude');
    const pin = L.marker(barangayArea, {
        icon: pinIcon, draggable: true, title: 'Selected center location', alt: 'Selected center location',
    });

    function showPin(pan) {
        const point = coordinates(latitude.value, longitude.value);
        if (point === null) {
            pin.remove();
            return;
        }
        pin.setLatLng(point).addTo(map);
        if (pan) map.setView(point, 16);
    }

    function placePin(latlng) {
        const point = latlng.wrap();
        latitude.value = Math.max(-maxLatitude, Math.min(maxLatitude, point.lat)).toFixed(6);
        longitude.value = point.lng.toFixed(6);
        showPin(false);
    }

    map.on('click', event => placePin(event.latlng));
    pin.on('dragend', () => placePin(pin.getLatLng()));
    latitude.addEventListener('change', () => showPin(true));
    longitude.addEventListener('change', () => showPin(true));
    showPin(true);
}

function addCenterPins(map, node, trackCenter) {
    const points = [];
    for (const center of JSON.parse(node.dataset.pins)) {
        const position = coordinates(center.latitude, center.longitude);
        if (!position) continue;
        points.push(position);
        const caption = document.createElement('span');
        caption.textContent = center.name + (center.open ? ' · Open' : ' · Closed to arrivals');
        let popup = caption;
        if (trackCenter) {
            popup = document.createElement('div');
            const trackButton = document.createElement('button');
            trackButton.className = 'dash-button dash-button-primary mt-2';
            trackButton.type = 'button';
            trackButton.textContent = 'Track';
            trackButton.setAttribute('aria-label', 'Track directions to ' + center.name);
            trackButton.addEventListener('click', () => trackCenter(center.name, position));
            popup.append(caption, document.createElement('br'), trackButton);
        }
        L.marker(position, { icon: pinIcon, title: center.name, alt: center.name })
            .bindPopup(popup).addTo(map);
    }
    if (points.length === 1) {
        map.setView(points[0], 16);
    } else if (points.length) {
        map.fitBounds(points, { maxZoom: 16, padding: [25, 25] });
    }
}

document.querySelectorAll('[data-evacuation-map]').forEach(node => {
    const map = L.map(node, { scrollWheelZoom: false, minZoom: 2, maxZoom: 19 }).setView(barangayArea, 14);
    const tiles = L.tileLayer(node.dataset.mapTileUrl, {
        attribution: node.dataset.mapAttribution,
        maxZoom: 19,
        noWrap: true,
        referrerPolicy: 'strict-origin-when-cross-origin',
    });
    tiles.once('tileerror', () => {
        const message = document.createElement('p');
        message.className = 'small text-muted mt-2';
        message.textContent = 'Map tiles are unavailable. You can still use the coordinates or open the center’s location link.';
        node.after(message);
    });
    tiles.addTo(map);

    if (node.hasAttribute('data-map-picker')) {
        addPicker(map, node);
    } else {
        const directions = node.closest('[data-evacuation-directions]');
        const trackCenter = directions ? addResidentDirections(L, map, directions, coordinates) : null;
        addCenterPins(map, node, trackCenter);
    }
});
