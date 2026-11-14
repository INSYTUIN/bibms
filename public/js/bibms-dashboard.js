(function () {
    'use strict';

    var body = document.body;
    var sidebar = document.getElementById('dashboard-sidebar');
    var shell = document.getElementById('dashboard-shell');
    var backdrop = document.querySelector('.dash-backdrop');
    var openButton = document.querySelector('[data-sidebar-open]');
    var mobileQuery = window.matchMedia('(max-width: 1023px)');
    var previousFocus = null;

    function setSidebar(open, restoreFocus) {
        if (!sidebar || !shell || !backdrop || !openButton) return;
        var isOpen = Boolean(open && mobileQuery.matches);
        if (isOpen) previousFocus = document.activeElement;
        body.classList.toggle('is-sidebar-open', isOpen);
        sidebar.inert = mobileQuery.matches && !isOpen;
        shell.inert = isOpen;
        backdrop.hidden = !isOpen;
        openButton.setAttribute('aria-expanded', String(isOpen));

        if (isOpen) {
            var closeButton = sidebar.querySelector('[data-sidebar-close]');
            if (closeButton) closeButton.focus();
        } else if (restoreFocus && previousFocus && document.contains(previousFocus)) {
            previousFocus.focus();
        }
    }

    if (openButton) {
        openButton.addEventListener('click', function () {
            setSidebar(true, false);
        });
    }
    document.querySelectorAll('[data-sidebar-close]').forEach(function (button) {
        button.addEventListener('click', function () {
            setSidebar(false, true);
        });
    });
    if (sidebar) {
        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                setSidebar(false, false);
            });
        });
    }
    mobileQuery.addEventListener('change', function () {
        setSidebar(false, false);
    });
    setSidebar(false, false);

    document.addEventListener('keydown', function (event) {
        // Let a modal dialog own Escape and Tab while it is open.
        if (document.querySelector('dialog[open]')) return;
        if (event.key === 'Escape') {
            if (body.classList.contains('is-sidebar-open')) {
                setSidebar(false, true);
            }
            document.querySelectorAll('.dash-user-menu[open]').forEach(function (menu) {
                menu.open = false;
                menu.querySelector('summary').focus();
            });
        }

        if (event.key === 'Tab' && body.classList.contains('is-sidebar-open') && sidebar) {
            var focusable = Array.from(sidebar.querySelectorAll(
                'a[href], button:not([disabled]), summary, [tabindex="0"]'
            )).filter(function (element) {
                return element.getClientRects().length > 0;
            });
            if (!focusable.length) return;
            var first = focusable[0];
            var last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    document.addEventListener('click', function (event) {
        document.querySelectorAll('.dash-user-menu[open]').forEach(function (menu) {
            if (!menu.contains(event.target)) menu.open = false;
        });
    });

    var guide = document.getElementById('workspace-guide');
    document.querySelectorAll('[data-guide-open]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (guide) guide.showModal();
        });
    });
    if (guide) {
        guide.addEventListener('click', function (event) {
            if (event.target !== guide) return;
            var bounds = guide.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right ||
                event.clientY < bounds.top || event.clientY > bounds.bottom) {
                guide.close();
            }
        });
    }

    var dateElement = document.querySelector('[data-manila-date]');
    if (dateElement) {
        try {
            dateElement.textContent = new Intl.DateTimeFormat('en-PH', {
                timeZone: 'Asia/Manila',
                weekday: 'short',
                month: 'short',
                day: 'numeric',
                year: 'numeric'
            }).format(new Date());
        } catch (error) {
            // The server-rendered date remains available if Intl is unsupported.
        }
    }

    // Only the downloadable HTML preview uses these actions.
    // Normal Laravel links and native POST logout forms are left to the browser.
    var toastTimer;
    function showPreviewMessage(message) {
        var toast = document.getElementById('dashboard-toast');
        if (!toast) return;
        window.clearTimeout(toastTimer);
        toast.textContent = message;
        toast.hidden = false;
        toastTimer = window.setTimeout(function () {
            toast.hidden = true;
        }, 4500);
    }
    document.querySelectorAll('[data-preview-action]').forEach(function (element) {
        element.addEventListener(element.tagName === 'FORM' ? 'submit' : 'click', function (event) {
            event.preventDefault();
            showPreviewMessage(element.getAttribute('data-preview-action'));
        });
    });
}());
