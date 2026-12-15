(function () {
    'use strict';

    var confirmation = document.querySelector('[data-activity-join-dialog]');
    if (!confirmation || typeof confirmation.showModal !== 'function') return;

    confirmation.showModal();
    var fallback = document.querySelector('[data-activity-join-fallback]');
    if (fallback) fallback.hidden = true;
}());
