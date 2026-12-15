(function () {
    'use strict';

    var disclosure = document.querySelector('[data-news-disclosure]');
    var container = disclosure && disclosure.querySelector('[data-local-news]');
    if (!container) return;

    var preferenceKey = 'bibms.portal.localNews';
    var requested = false;
    try {
        disclosure.open = window.localStorage.getItem(preferenceKey) !== 'closed';
    } catch {
        // The disclosure still works when browser storage is disabled.
    }

    function loadNews() {
        if (!disclosure.open || requested) return;
        requested = true;

        container.textContent = 'Loading local headlines…';
        container.setAttribute('aria-busy', 'true');
        var controller = new AbortController();
        var timeout = window.setTimeout(function () { controller.abort(); }, 6500);

        fetch(container.dataset.localNews, {
            credentials: 'same-origin',
            redirect: 'error',
            headers: { 'Accept': 'text/html' },
            signal: controller.signal
        }).then(function (response) {
            if (!response.ok) throw new Error('News unavailable');
            return response.text();
        }).then(function (html) {
            container.innerHTML = html;
            container.querySelectorAll('[data-news-thumbnail]').forEach(function (thumbnail) {
                var fallback = thumbnail.src;
                thumbnail.addEventListener('error', function () {
                    thumbnail.src = fallback;
                }, { once: true });
                thumbnail.src = thumbnail.dataset.newsThumbnail;
            });
        }).catch(function () {
            container.textContent = 'Local headlines are temporarily unavailable. Use “More local news” to browse coverage.';
        }).finally(function () {
            window.clearTimeout(timeout);
            container.setAttribute('aria-busy', 'false');
        });
    }

    disclosure.addEventListener('toggle', function () {
        try {
            window.localStorage.setItem(preferenceKey, disclosure.open ? 'open' : 'closed');
        } catch {
            // Ignore storage failures and load the headlines as usual.
        }
        loadNews();
    });
    loadNews();
}());
