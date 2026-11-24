@once
<style>
    .wl-wrap { --wl-in: var(--bs-tertiary-bg, #f1f3f5); --wl-out: rgba(37, 211, 102, .16); --wl-border: var(--bs-border-color, #dee2e6); --wl-muted: var(--bs-secondary-color, #6c757d); }
    .wl-thread { overflow-y: auto; padding: 12px; display: flex; flex-direction: column; gap: 6px; background: var(--bs-body-bg); }
    .wl-day { align-self: center; font-size: 11px; color: var(--wl-muted); background: var(--wl-in); border-radius: 10px; padding: 2px 10px; margin: 8px 0 4px; }
    .wl-msg { max-width: 78%; padding: 7px 10px 5px; border-radius: 10px; background: var(--wl-in); align-self: flex-start; word-wrap: break-word; white-space: pre-wrap; font-size: 13.5px; line-height: 1.4; }
    .wl-msg.out { align-self: flex-end; background: var(--wl-out); }
    .wl-meta { display: flex; gap: 6px; justify-content: flex-end; align-items: center; font-size: 10.5px; color: var(--wl-muted); margin-top: 3px; white-space: nowrap; }
    .wl-who { font-size: 11px; font-weight: 600; color: var(--wl-muted); margin-bottom: 2px; }
    .wl-tick.read { color: #34b7f1; } .wl-tick.failed { color: #dc3545; }
    .wl-msg img.wl-img { max-width: 240px; max-height: 240px; border-radius: 6px; display: block; margin-bottom: 4px; cursor: zoom-in; }
    .wl-msg video, .wl-msg audio { max-width: 260px; display: block; margin-bottom: 4px; }
    .wl-doc { display: inline-flex; align-items: center; gap: 6px; padding: 6px 8px; border: 1px solid var(--wl-border); border-radius: 6px; text-decoration: none; margin-bottom: 4px; }
    .wl-missing { font-style: italic; color: var(--wl-muted); }
    .wl-composer { display: flex; gap: 6px; align-items: flex-end; padding: 8px; border-top: 1px solid var(--wl-border); }
    .wl-composer textarea { resize: none; min-height: 38px; max-height: 140px; }
    .wl-file-chip { font-size: 12px; padding: 2px 8px 6px; color: var(--wl-muted); }
    .wl-empty { margin: auto; color: var(--wl-muted); text-align: center; padding: 30px 10px; font-size: 13px; }
    .wl-older { align-self: center; }
    .wl-chatlist .list-group-item { cursor: pointer; border-left: 0; border-right: 0; }
    .wl-chatlist .list-group-item.active { background: var(--wl-out); color: inherit; border-color: var(--wl-border); }
    /* Swipe-reply: the quoted earlier message, and the composer's "Replying to" bar */
    .wl-msg { position: relative; }
    .wl-quote { display: block; border-left: 3px solid #25d366; background: rgba(0,0,0,.05); border-radius: 6px; padding: 4px 8px; margin: 0 0 5px; font-size: 12px; line-height: 1.35; cursor: pointer; white-space: normal; text-decoration: none; color: inherit; }
    .wl-msg.out .wl-quote { border-left-color: #128c7e; }
    .wl-quote b { display: block; font-size: 11px; color: #128c7e; }
    .wl-quote span { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; color: var(--wl-muted); }
    .wl-reply-btn { position: absolute; top: 4px; right: -26px; border: 0; background: var(--bs-body-bg); border-radius: 50%; width: 22px; height: 22px; font-size: 11px; color: var(--wl-muted); box-shadow: 0 1px 3px rgba(0,0,0,.15); opacity: 0; transition: opacity .15s; cursor: pointer; }
    .wl-msg.out .wl-reply-btn { right: auto; left: -26px; }
    .wl-msg:hover .wl-reply-btn, .wl-reply-btn:focus { opacity: 1; }
    .wl-flash { animation: wlFlash 1.4s ease; }
    @keyframes wlFlash { 0%, 60% { box-shadow: 0 0 0 3px rgba(37,211,102,.55); } 100% { box-shadow: none; } }
    .wl-replybar { display: flex; align-items: center; gap: 8px; margin: 0 8px; padding: 6px 10px; border-left: 3px solid #25d366; background: var(--wl-in); border-radius: 6px 6px 0 0; font-size: 12px; }
    .wl-replybar div { flex: 1; min-width: 0; }
    .wl-replybar b { display: block; font-size: 11px; color: #128c7e; }
    .wl-replybar span { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--wl-muted); }
    .wl-replybar button { border: 0; background: transparent; color: var(--wl-muted); font-size: 16px; line-height: 1; cursor: pointer; }
    .wl-edited { font-style: italic; cursor: help; }
    .wl-msg.wl-deleted { font-style: italic; color: var(--wl-muted); }
    .wl-preview { font-size: 12px; color: var(--wl-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
</style>
<script>
window.WaLite = window.WaLite || (function () {
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const linkify = (s) => esc(s).replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>')
        .replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/_([^_\n]+)_/g, '<i>$1</i>');
    const dayLabel = (d) => {
        const t = new Date(); const y = new Date(); y.setDate(t.getDate() - 1);
        if (d.toDateString() === t.toDateString()) return 'Today';
        if (d.toDateString() === y.toDateString()) return 'Yesterday';
        return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    };
    const timeLabel = (d) => d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
    const shortTime = (iso) => {
        if (!iso) return '';
        const d = new Date(iso);
        return d.toDateString() === new Date().toDateString() ? timeLabel(d) : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
    };
    const ticks = { pending: '🕓', sent: '✓', delivered: '✓✓', read: '✓✓', played: '✓✓', failed: '!' };
    const tickHtml = (status) => status
        ? `<span class="wl-tick ${status === 'read' || status === 'played' ? 'read' : ''} ${status === 'failed' ? 'failed' : ''}" title="${esc(status)}">${ticks[status] || ''}</span>`
        : '';

    async function api(url, opts = {}) {
        const res = await fetch(url, {
            credentials: 'same-origin',
            ...opts,
            headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', ...(opts.headers || {}) },
        });
        let data = {};
        try { data = await res.json(); } catch (e) { /* empty body */ }
        if (!res.ok) throw new Error(data.error || data.message || ('Request failed (' + res.status + ')'));
        return data;
    }

    /**
     * A message thread with a composer.
     * opts: fetchUrl, sendUrl, pollMs, showAccount, sendExtra() -> object, onData(data), canSend() -> bool|string
     */
    class Thread {
        constructor(root, opts) {
            this.root = root; this.opts = opts; this.lastId = 0; this.firstId = null; this.lastDay = null; this.firstDay = null;
            this.ids = new Set(); this.timer = null; this.busy = false;
            root.classList.add('wl-wrap');
            root.innerHTML = `
                <div class="wl-thread" data-thread><div class="wl-empty">Loading…</div></div>
                <div class="wl-file-chip d-none" data-chip></div>
                <div class="wl-replybar d-none" data-replybar></div>
                <form class="wl-composer" data-form>
                    <label class="btn btn-light border mb-0" title="Attach file"><i class="fa-solid fa-paperclip"></i><input type="file" class="d-none" data-file></label>
                    <textarea class="form-control" rows="1" placeholder="Type a WhatsApp message…  (Enter to send, Shift+Enter for new line)" data-text></textarea>
                    <button class="btn btn-success" type="submit" data-send title="Send"><i class="fa-solid fa-paper-plane"></i></button>
                </form>`;
            this.thread = root.querySelector('[data-thread]');
            this.form = root.querySelector('[data-form]');
            this.text = root.querySelector('[data-text]');
            this.file = root.querySelector('[data-file]');
            this.chip = root.querySelector('[data-chip]');
            this.replybar = root.querySelector('[data-replybar]');
            this.replyTo = null;      // { id, sender, preview } while replying to a message
            this.byId = new Map();    // message id -> message (for the Reply button)
            this.thread.addEventListener('click', (e) => {
                const r = e.target.closest('[data-reply]');
                if (r) { e.preventDefault(); this.startReply(Number(r.dataset.reply)); return; }
                const q = e.target.closest('[data-quote]');
                if (q) { e.preventDefault(); this.jumpTo(Number(q.dataset.quote)); }
            });
            this.form.addEventListener('submit', (e) => { e.preventDefault(); this.send(); });
            this.text.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this.send(); } });
            this.text.addEventListener('input', () => { this.text.style.height = 'auto'; this.text.style.height = Math.min(140, this.text.scrollHeight) + 'px'; });
            this.file.addEventListener('change', () => {
                const f = this.file.files[0];
                this.chip.classList.toggle('d-none', !f);
                this.chip.innerHTML = f ? `📎 ${esc(f.name)} <a href="#" data-clear>remove</a>` : '';
                const c = this.chip.querySelector('[data-clear]');
                if (c) c.addEventListener('click', (e) => { e.preventDefault(); this.file.value = ''; this.chip.classList.add('d-none'); });
            });
            this.load();
        }

        url(params) {
            const u = new URL(this.opts.fetchUrl, location.origin);
            Object.entries(params).forEach(([k, v]) => u.searchParams.set(k, v));
            return u.toString();
        }

        async load() {
            try {
                const data = await api(this.url({ mark_read: 1 }));
                this.thread.innerHTML = '';
                this.lastId = 0; this.firstId = null; this.ids.clear(); this.lastDay = null; this.firstDay = null;
                if (data.has_more) this.addOlderButton();
                this.append(data.messages || []);
                this.applyStatuses(data.statuses);
                if (!(data.messages || []).length) this.thread.insertAdjacentHTML('beforeend', '<div class="wl-empty" data-none>No WhatsApp messages yet.</div>');
                this.scrollBottom();
                this.opts.onData && this.opts.onData(data);
            } catch (e) {
                this.thread.innerHTML = `<div class="wl-empty text-danger">${esc(e.message)}</div>`;
            }
            clearInterval(this.timer);
            this.timer = setInterval(() => this.poll(), this.opts.pollMs || 5000);
        }

        async poll() {
            if (document.hidden || this.busy || !this.root.isConnected) { if (!this.root.isConnected) clearInterval(this.timer); return; }
            try {
                const data = await api(this.url({ after_id: this.lastId, mark_read: 1 }));
                this.applyChanged(data.changed);
                const fresh = (data.messages || []).filter((m) => !this.ids.has(m.id));
                if (fresh.length) {
                    const atBottom = this.thread.scrollHeight - this.thread.scrollTop - this.thread.clientHeight < 80;
                    this.append(fresh);
                    if (atBottom) this.scrollBottom();
                }
                this.applyStatuses(data.statuses);
                this.opts.onData && this.opts.onData(data, true);
            } catch (e) { /* transient; try again next tick */ }
        }

        addOlderButton() {
            const b = document.createElement('button');
            b.type = 'button'; b.className = 'btn btn-sm btn-link wl-older'; b.textContent = 'Load older messages';
            b.addEventListener('click', () => this.loadOlder(b));
            this.thread.prepend(b);
        }

        async loadOlder(btn) {
            btn.disabled = true;
            try {
                const data = await api(this.url({ before_id: this.firstId }));
                btn.remove();
                const h = this.thread.scrollHeight;
                const frag = document.createElement('div');
                let day = null;
                (data.messages || []).forEach((m) => {
                    const d = m.time ? dayLabel(new Date(m.time)) : '';
                    if (d && d !== day) { frag.insertAdjacentHTML('beforeend', `<div class="wl-day">${esc(d)}</div>`); day = d; }
                    frag.insertAdjacentHTML('beforeend', this.bubble(m)); this.ids.add(m.id);
                });
                if ((data.messages || []).length) this.firstId = data.messages[0].id;
                // avoid a duplicate day label at the join
                const firstExisting = this.thread.querySelector('.wl-day');
                if (firstExisting && firstExisting.textContent === day) firstExisting.remove();
                this.thread.prepend(...frag.childNodes);
                if (data.has_more) this.addOlderButton();
                this.thread.scrollTop = this.thread.scrollHeight - h;
            } catch (e) { btn.disabled = false; alert(e.message); }
        }

        /** The quoted message a swipe-reply answers. */
        quoteHtml(r) {
            if (!r) return '';
            const who = r.sender || (r.from_me ? 'You' : 'Earlier message');
            const text = r.preview || r.text || r.quoted_text || 'Earlier message';
            return `<a class="wl-quote" href="#" ${r.message_id ? `data-quote="${r.message_id}"` : ''} title="Replied to this message"><b>↩ ${esc(who)}</b><span>${esc(text)}</span></a>`;
        }

        startReply(id) {
            const m = this.byId.get(id);
            if (!m) return;
            const preview = m.body || (m.media_name ? '📄 ' + m.media_name : (m.type && m.type !== 'text' ? m.type : 'Message'));
            this.replyTo = { id, sender: m.from_me ? 'You' : (m.sender || 'Customer'), preview };
            this.replybar.innerHTML = `<div><b>Replying to ${esc(this.replyTo.sender)}</b><span>${esc(preview)}</span></div><button type="button" data-cancel-reply title="Cancel reply">×</button>`;
            this.replybar.classList.remove('d-none');
            this.replybar.querySelector('[data-cancel-reply]').addEventListener('click', () => this.cancelReply());
            this.text.focus();
        }

        cancelReply() {
            this.replyTo = null;
            this.replybar.classList.add('d-none');
            this.replybar.innerHTML = '';
        }

        jumpTo(id) {
            const el = this.thread.querySelector(`.wl-msg[data-id="${id}"]`);
            if (!el) return;
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el.classList.remove('wl-flash'); void el.offsetWidth; el.classList.add('wl-flash');
        }

        bubble(m) {
            this.byId.set(m.id, m);
            let media = '';
            if (m.media_url) {
                if (m.type === 'image' || m.type === 'sticker') media = `<a href="${m.media_url}" target="_blank"><img class="wl-img" src="${m.media_url}" loading="lazy" alt=""></a>`;
                else if (m.type === 'video') media = `<video controls preload="none" src="${m.media_url}"></video>`;
                else if (m.type === 'audio') media = `<audio controls preload="none" src="${m.media_url}"></audio>`;
                else media = `<a class="wl-doc" href="${m.media_url}" target="_blank">📄 ${esc(m.media_name || 'Document')}</a>`;
            } else if (m.media_missing) {
                media = `<div class="wl-missing">📎 ${esc(m.media_name || m.type)} (open on phone)</div>`;
            }
            const who = m.from_me
                ? `${esc(m.sender)}${this.opts.showAccount && m.account ? ' · ' + esc(m.account) : ''}`
                : (this.opts.showAccount && m.account ? `to ${esc(m.account)}` : '');
            const tick = m.from_me ? tickHtml(m.status) : '';
            const t = m.time ? timeLabel(new Date(m.time)) : '';
            const replyBtn = m.deleted ? '' : `<button type="button" class="wl-reply-btn" data-reply="${m.id}" title="Reply to this message"><i class="fa-solid fa-reply"></i></button>`;
            // Edited on WhatsApp (or from the CRM): label it; hovering shows the first text.
            const edited = m.edited && !m.deleted
                ? `<span class="wl-edited" title="${esc(m.original_body ? 'Original: ' + m.original_body : 'This message was edited')}">Edited</span>` : '';
            const body = m.deleted ? `🚫 ${esc(m.body || 'This message was deleted')}` : (m.body ? linkify(m.body) : '');
            return `<div class="wl-msg ${m.from_me ? 'out' : 'in'} ${m.deleted ? 'wl-deleted' : ''}" data-id="${m.id}">${replyBtn}${who ? `<div class="wl-who">${who}</div>` : ''}${m.deleted ? '' : this.quoteHtml(m.reply_to)}${m.deleted ? '' : media}${body}<div class="wl-meta">${edited}${t}${tick}</div></div>`;
        }

        append(messages) {
            const none = this.thread.querySelector('[data-none]');
            if (none && messages.length) none.remove();
            messages.forEach((m) => {
                if (this.ids.has(m.id)) return;
                this.ids.add(m.id);
                const d = m.time ? dayLabel(new Date(m.time)) : '';
                if (d && d !== this.lastDay) { this.thread.insertAdjacentHTML('beforeend', `<div class="wl-day">${esc(d)}</div>`); this.lastDay = d; }
                this.thread.insertAdjacentHTML('beforeend', this.bubble(m));
                this.lastId = Math.max(this.lastId, m.id);
                if (this.firstId === null || m.id < this.firstId) this.firstId = m.id;
            });
        }

        scrollBottom() { this.thread.scrollTop = this.thread.scrollHeight; }

        /** Messages edited / deleted since they were drawn: redraw those bubbles in place. */
        applyChanged(changed) {
            (changed || []).forEach((m) => {
                const el = this.thread.querySelector(`.wl-msg[data-id="${m.id}"]`);
                if (!el) return;
                const prev = this.byId.get(m.id);
                if (prev && prev.body === m.body && prev.deleted === m.deleted && prev.edited === m.edited) return;
                el.outerHTML = this.bubble(m);
            });
        }

        /** Update ✓ / ✓✓ / blue ✓✓ on bubbles already on screen. statuses: { messageId: status } */
        applyStatuses(statuses) {
            if (!statuses) return;
            Object.entries(statuses).forEach(([id, status]) => {
                const meta = this.thread.querySelector(`.wl-msg.out[data-id="${id}"] .wl-meta`);
                if (!meta) return;
                const cur = meta.querySelector('.wl-tick');
                if (cur && cur.getAttribute('title') === status) return;
                if (cur) cur.remove();
                meta.insertAdjacentHTML('beforeend', tickHtml(status));
            });
        }

        async send() {
            if (this.busy) return;
            const text = this.text.value.trim();
            const f = this.file.files[0];
            if (!text && !f) return;
            const blocked = this.opts.canSend ? this.opts.canSend() : true;
            if (blocked !== true) { alert(blocked); return; }
            const fd = new FormData();
            if (text) fd.append('text', text);
            if (f) fd.append('file', f);
            if (this.replyTo) fd.append('reply_to_id', this.replyTo.id);
            Object.entries(this.opts.sendExtra ? this.opts.sendExtra() : {}).forEach(([k, v]) => fd.append(k, v));
            this.busy = true;
            const btn = this.form.querySelector('[data-send]');
            btn.disabled = true;
            try {
                const data = await api(this.opts.sendUrl, { method: 'POST', body: fd });
                this.text.value = ''; this.text.style.height = '';
                this.file.value = ''; this.chip.classList.add('d-none');
                this.cancelReply();
                this.append([data.message]); this.scrollBottom();
                this.opts.onSent && this.opts.onSent(data.message);
            } catch (e) {
                alert('Not sent: ' + e.message);
            } finally {
                this.busy = false; btn.disabled = false; this.text.focus();
            }
        }

        destroy() { clearInterval(this.timer); }
    }

    return { api, esc, shortTime, tickHtml, linkify, Thread };
})();
</script>
@endonce
