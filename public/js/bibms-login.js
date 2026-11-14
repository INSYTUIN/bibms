(function () {
    'use strict';

    var password = document.getElementById('password');
    var toggle = document.querySelector('[data-password-toggle]');
    if (!password || !toggle) return;

    var showIcon = toggle.querySelector('[data-password-show]');
    var hideIcon = toggle.querySelector('[data-password-hide]');
    toggle.hidden = false;

    toggle.addEventListener('click', function () {
        var reveal = password.type === 'password';
        password.type = reveal ? 'text' : 'password';
        toggle.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
        showIcon.hidden = reveal;
        hideIcon.hidden = !reveal;
    });
}());