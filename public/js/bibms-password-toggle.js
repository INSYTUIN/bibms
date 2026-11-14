(function () {
    'use strict';

    document.querySelectorAll('[data-password-field-toggle]').forEach(function (toggle) {
        var input = document.getElementById(toggle.getAttribute('aria-controls'));
        if (!input || input.type !== 'password') return;

        var revealIcon = toggle.querySelector('[data-password-reveal-icon]');
        var concealIcon = toggle.querySelector('[data-password-conceal-icon]');
        var label = toggle.dataset.passwordLabel || 'password';
        toggle.hidden = false;

        toggle.addEventListener('click', function () {
            var reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            toggle.setAttribute('aria-label', (reveal ? 'Hide ' : 'Show ') + label);
            revealIcon.hidden = reveal;
            concealIcon.hidden = !reveal;
        });
    });
}());