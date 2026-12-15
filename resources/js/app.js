//
import 'bootstrap';

if (document.querySelector('[data-evacuation-map]')) {
    import('./evacuation-map');
}

if (document.querySelector('[data-evacuation-scanner]')) {
    import('./evacuation-scanner');
}