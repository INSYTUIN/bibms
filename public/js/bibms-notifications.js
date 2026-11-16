(() => {
    'use strict';

    const root = document.querySelector('[data-notifications]');
    if (!root) return;
    const list = root.querySelector('[data-notification-list]');
    const count = root.querySelector('[data-notification-count]');
    const status = root.querySelector('[data-notification-status]');
    const readAll = root.querySelector('[data-notification-read-all]');
    const readButton = readAll.querySelector('button');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    let signature = '';
    let polling = false;
    let stopped = false;
    let timer;

    const request = async (url, options = {}) => {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch(url, {
                credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                ...options, headers: { Accept: 'application/json', ...options.headers },
            });
            if ([401, 403, 419].includes(response.status)) {
                stopped = true;
                readButton.disabled = true;
                status.textContent = 'Refresh this page or sign in again.';
            }
            if (!response.ok) throw new Error('Notifications unavailable');
            return await response.json();
        } finally {
            clearTimeout(timeout);
        }
    };

    const render = data => {
        count.textContent = data.unread > 99 ? '99+' : String(data.unread);
        count.hidden = data.unread === 0;
        count.setAttribute('aria-label', data.unread + ' unread notifications');
        root.querySelector('summary')?.setAttribute('aria-label', 'Notifications, ' + data.unread + ' unread');
        readButton.disabled = data.unread === 0;
        status.textContent = data.unread ? data.unread + ' unread' : 'All caught up';
        const nextSignature = JSON.stringify(data.items);
        if (signature === nextSignature || list.contains(document.activeElement)) return;
        signature = nextSignature;
        list.replaceChildren();
        if (!data.items.length) {
            const empty = document.createElement('p');
            empty.className = 'dash-notification-empty';
            empty.textContent = 'You are all caught up. New updates will appear here.';
            list.append(empty);
            return;
        }
        for (const item of data.items) {
            const url = new URL(item.open_url, window.location.href);
            if (url.origin !== window.location.origin) continue;
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = url.href;
            const token = document.createElement('input');
            token.type = 'hidden';
            token.name = '_token';
            token.value = csrf;
            const button = document.createElement('button');
            button.type = 'submit';
            button.className = 'dash-notification-open' + (item.unread ? ' is-unread' : '');
            const copy = document.createElement('span');
            copy.className = 'dash-notification-row-copy';
            const title = document.createElement('strong');
            title.textContent = item.title;
            if (item.unread) {
                const dot = document.createElement('span');
                dot.className = 'dash-notification-dot';
                dot.setAttribute('aria-label', 'Unread');
                title.append(dot);
            }
            const message = document.createElement('span');
            message.textContent = item.message;
            const time = document.createElement('time');
            time.textContent = item.time;
            copy.append(title, message, time);
            button.append(copy);
            form.append(token, button);
            list.append(form);
        }
    };

    const refresh = async () => {
        if (polling || stopped) return;
        clearTimeout(timer);
        polling = true;
        try {
            if (!document.hidden) {
                const data = await request(root.dataset.feedUrl);
                if (!stopped) render(data);
            }
        } catch {
            if (!stopped) status.textContent = 'Reconnecting…';
        } finally {
            polling = false;
            if (!stopped) timer = setTimeout(refresh, 30000);
        }
    };

    readAll.addEventListener('submit', async event => {
        event.preventDefault();
        if (stopped || readButton.disabled) return;
        readButton.disabled = true;
        try {
            await request(root.dataset.readAllUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf } });
            await refresh();
        } catch {
            if (!stopped) {
                readButton.disabled = false;
                status.textContent = 'Could not mark as read. Please try again.';
            }
        }
    });
    root.addEventListener('toggle', () => { if (root.open) refresh(); });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    window.addEventListener('pagehide', () => { stopped = true; clearTimeout(timer); });
    window.addEventListener('pageshow', event => {
        if (event.persisted) { stopped = false; refresh(); }
    });
    refresh();
})();
