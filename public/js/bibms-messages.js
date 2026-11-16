(() => {
    'use strict';

    const badge = document.querySelector('[data-message-unread]');
    if (!badge) return;
    const thread = document.querySelector('[data-message-thread]');
    const log = thread?.querySelector('[data-message-log]');
    const composer = thread?.querySelector('[data-message-composer]');
    const connection = thread?.querySelector('[data-message-connection]');
    const locked = thread?.querySelector('[data-message-locked]');
    const statusLabel = document.querySelector('[data-message-status]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    let cursor = Number(thread?.dataset.lastId || 0);
    let marked = cursor;
    let reading = false;
    let stopped = false;
    let polling = false;
    let timer;

    const nearBottom = () => log && log.scrollHeight - log.scrollTop - log.clientHeight < 100;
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
                if (composer) composer.disabled = true;
                if (connection) connection.textContent = 'Messaging access has changed. Refresh this page or sign in again.';
            }
            if (!response.ok) throw new Error('Messaging request failed');
            return await response.json();
        } finally {
            clearTimeout(timeout);
        }
    };

    const markRead = async () => {
        if (!thread || reading || stopped || document.hidden || !nearBottom() || cursor <= marked) return;
        reading = true;
        const rendered = cursor;
        try {
            await request(thread.dataset.readUrl, {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ message_id: rendered }),
            });
            marked = rendered;
        } catch {
            // A failed receipt is retried when the conversation is visible again.
        } finally {
            reading = false;
        }
    };

    const append = message => {
        const article = document.createElement('article');
        article.className = 'message-bubble' + (message.kind === 'system' ? ' is-system' : message.mine ? ' is-mine' : '');
        article.dataset.messageId = String(message.id);
        const meta = document.createElement('div');
        meta.className = 'message-bubble-meta';
        const sender = document.createElement('strong');
        sender.textContent = message.sender;
        const time = document.createElement('time');
        time.textContent = message.time;
        meta.append(sender, time);
        const body = document.createElement('p');
        body.className = 'message-text';
        body.textContent = message.body;
        article.append(meta, body);
        log.append(article);
    };

    const poll = async () => {
        if (stopped || polling) return;
        clearTimeout(timer);
        polling = true;
        try {
            if (!document.hidden) {
                if (thread) {
                    const stick = nearBottom();
                    let batches = 0;
                    let more;
                    do {
                        const url = new URL(thread.dataset.feedUrl, window.location.href);
                        url.searchParams.set('after', String(cursor));
                        const data = await request(url);
                        if (stopped) return;
                        for (const message of data.messages) {
                            if (message.id > cursor) {
                                log.querySelector('[data-message-empty]')?.remove();
                                append(message);
                                cursor = message.id;
                            }
                        }
                        composer.disabled = !data.can_send;
                        locked.hidden = data.can_send;
                        if (statusLabel) statusLabel.textContent = data.status;
                        more = data.has_more;
                    } while (more && ++batches < 4);
                    if (stick) log.scrollTop = log.scrollHeight;
                    await markRead();
                    if (stopped) return;
                    connection.textContent = 'Messages refresh automatically.';
                }
                const counts = await request(badge.dataset.messageUnread);
                badge.textContent = counts.total > 99 ? '99+' : String(counts.total);
                badge.hidden = counts.total === 0;
                badge.setAttribute('aria-label', counts.total + ' unread messaging items');
            }
        } catch {
            if (connection && !stopped) connection.textContent = 'Connection interrupted. Retrying automatically; your saved messages are safe.';
        } finally {
            polling = false;
            if (!stopped) timer = setTimeout(poll, 15000);
        }
    };

    if (log) {
        log.scrollTop = log.scrollHeight;
        log.addEventListener('scroll', markRead, { passive: true });
    }
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !stopped && !polling) {
            clearTimeout(timer);
            timer = setTimeout(poll, 500);
        }
    });
    window.addEventListener('pagehide', () => { stopped = true; clearTimeout(timer); });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            stopped = false;
            clearTimeout(timer);
            poll();
        }
    });
    poll();
})();
