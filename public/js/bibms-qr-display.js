(function () {
    'use strict';

    const scriptUrl = document.currentScript.src;

    function addElement(parent, tag, properties = {}) {
        const element = parent.ownerDocument.createElement(tag);
        Object.assign(element, properties);
        parent.append(element);
        return element;
    }

    function buildWindow(popup, display, image) {
        popup.opener = null;
        const doc = popup.document;
        const title = display.dataset.qrTitle;
        doc.documentElement.lang = document.documentElement.lang || 'en';
        doc.title = title;
        addElement(doc.head, 'meta', { name: 'viewport', content: 'width=device-width, initial-scale=1' });
        addElement(doc.head, 'link', { rel: 'stylesheet', href: display.dataset.qrStylesheet });

        const main = addElement(doc.body, 'main');
        main.dataset.qrWindow = '';
        addElement(main, 'h1', { textContent: title });
        addElement(main, 'img', { src: image.src, alt: image.alt, width: 500, height: 500 });
        addElement(main, 'p', { textContent: 'Scan with your phone.' });

        const controls = addElement(main, 'div', { className: 'qr-window-controls' });
        const fullscreen = addElement(controls, 'button', { type: 'button', textContent: 'Full screen', hidden: true });
        fullscreen.dataset.qrFullscreen = '';
        const close = addElement(controls, 'button', { type: 'button', textContent: 'Close window' });
        close.dataset.qrClose = '';
        const status = addElement(main, 'p');
        status.setAttribute('role', 'status');
        status.dataset.qrWindowStatus = '';
        addElement(doc.head, 'script', { src: scriptUrl });
    }

    const qrWindow = document.querySelector('[data-qr-window]');
    if (qrWindow) {
        const fullscreen = qrWindow.querySelector('[data-qr-fullscreen]');
        const status = qrWindow.querySelector('[data-qr-window-status]');
        qrWindow.querySelector('[data-qr-close]').addEventListener('click', () => window.close());

        if (document.fullscreenEnabled) {
            fullscreen.hidden = false;
            fullscreen.addEventListener('click', async () => {
                try {
                    if (document.fullscreenElement) {
                        await document.exitFullscreen();
                    } else {
                        await document.documentElement.requestFullscreen();
                    }
                } catch {
                    status.textContent = 'Full screen is unavailable. You can still maximize this window.';
                }
            });
            document.addEventListener('fullscreenchange', () => {
                fullscreen.textContent = document.fullscreenElement ? 'Exit full screen' : 'Full screen';
            });
        }

        return;
    }

    document.querySelectorAll('[data-qr-display]').forEach(display => {
        const button = display.querySelector('[data-qr-open]');
        const image = display.querySelector('[data-qr-image]');
        const status = display.querySelector('[data-qr-status]');
        let popup = null;

        button.hidden = false;
        button.addEventListener('click', () => {
            if (popup && !popup.closed) {
                popup.focus();
                return;
            }
            popup = window.open('', '_blank', 'popup,width=680,height=740,resizable=yes,scrollbars=yes');
            if (!popup) {
                status.textContent = 'The browser blocked the display. Allow pop-ups for this site and try again.';
                return;
            }

            status.textContent = '';
            buildWindow(popup, display, image);
            popup.focus();
        });
    });
}());
