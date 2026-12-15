(function () {
    'use strict';

    document.querySelectorAll('[data-password-toggle]').forEach(function (toggle) {
        var password = document.getElementById(toggle.getAttribute('aria-controls'));
        if (!password || password.type !== 'password') return;

        var showIcon = toggle.querySelector('[data-password-show]');
        var hideIcon = toggle.querySelector('[data-password-hide]');
        var label = toggle.dataset.passwordLabel || 'password';
        toggle.hidden = false;
        toggle.setAttribute('aria-pressed', 'false');

        toggle.addEventListener('click', function () {
            var reveal = password.type === 'password';
            password.type = reveal ? 'text' : 'password';
            toggle.setAttribute('aria-label', (reveal ? 'Hide ' : 'Show ') + label);
            toggle.setAttribute('aria-pressed', reveal ? 'true' : 'false');
            showIcon.hidden = reveal;
            hideIcon.hidden = !reveal;
        });
    });
}());
