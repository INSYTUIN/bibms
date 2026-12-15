(function () {
    'use strict';

    const form = document.querySelector('[data-registration-scan]');
    const fragment = window.location.hash;
    if (!form || !fragment.startsWith('#register=')) {
        return;
    }

    const registrationId = new URLSearchParams(fragment.slice(1)).get('register');
    window.history.replaceState(null, '', window.location.pathname + window.location.search);

    if (!/^RES-[0-9]{6,19}-[0-9a-f]{24}$/i.test(registrationId || '')) {
        return;
    }

    form.action = form.dataset.registrationScan;
    form.elements.namedItem('registration_id').value = registrationId;
    form.requestSubmit();
}());
