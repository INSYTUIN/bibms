(function () {
    'use strict';

    document.querySelectorAll('[data-geohazard-preview]').forEach(function (preview) {
        var template = preview.querySelector('template');
        var content = preview.querySelector('[data-geohazard-preview-content]');
        if (!template || !content) return;

        preview.hidden = false;
        preview.addEventListener('toggle', function () {
            if (!preview.open || !template.isConnected) return;
            content.appendChild(template.content.cloneNode(true));
            template.remove();
        });
    });
}());
