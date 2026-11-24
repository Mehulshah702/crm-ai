{{--
    WhatsApp Lite for SetuCRM's pipeline lead panel (admin/pipeline/partials/lead_panel).
    Defines window.WaLiteLead (WA Lite tab) and window.WaLiteTimeline (Timeline cards):
        WaLiteLead.mount(containerElement, leadId)   // show/refresh the chat for a lead
        WaLiteLead.unmount()                         // stop polling when the tab is hidden
--}}
@include('walite.partials.assets')
@include('walite.partials.board')
<style>
    .wl-lp-head { display:flex; align-items:center; gap:8px; flex-wrap:wrap; padding:8px 12px; border-bottom:1px solid var(--bs-border-color, rgba(255,255,255,.08)); }
    .wl-lp-head .wl-lp-title { font-weight:600; display:flex; align-items:center; gap:6px; }
    .wl-lp-head .wl-lp-phone { font-size:12px; opacity:.7; }
    .wl-lp-head select { width:auto; max-width:220px; }
    .wl-lp-body { flex:1; display:flex; flex-direction:column; min-height:0; }
    .wl-lp-body > .wl-wrap { flex:1; display:flex; flex-direction:column; min-height:0; }
    .wl-lp-body .wl-thread { flex:1; }
    .wl-tl-quote { border-left: 3px solid #25d366; background: rgba(0,0,0,.05); border-radius: 5px; padding: 3px 7px; margin-bottom: 4px; font-size: 11.5px; line-height: 1.3; }
    .wl-tl-quote b { display: block; font-size: 10.5px; color: #128c7e; }
    .wl-tl-quote span { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; opacity: .8; }
</style>
<script>
window.WaLiteLead = window.WaLiteLead || (function () {
    const urls = {
        messages: @json(route('walite.lead.messages', ['leadId' => '__ID__'])),
        send: @json(route('walite.lead.send', ['leadId' => '__ID__'])),
        accounts: @json(route('walite.accounts.index')),
    };
    const pollMs = {{ (int) config('walite.poll_ms', 5000) }};
    let thread = null, mountedLead = null;

    function unmount() {
        if (thread) thread.destroy();
        thread = null; mountedLead = null;
    }

    function mount(container, leadId) {
        if (!container) return;
        if (!leadId) { unmount(); container.innerHTML = '<div class="wl-empty">Save the lead first to chat on WhatsApp.</div>'; return; }
        if (mountedLead === String(leadId) && thread && container.contains(thread.root)) return; // already showing
        unmount();
        mountedLead = String(leadId);
        container.innerHTML = `
            <div class="wl-lp-head">
                <span class="wl-lp-title"><i class="fab fa-whatsapp" style="color:#25d366"></i> WhatsApp Lite</span>
                <span class="wl-lp-phone" data-phone></span>
                <span style="margin-left:auto;font-size:12px;opacity:.7">Send from</span>
                <select class="form-select form-select-sm" data-account></select>
            </div>
            <div class="wl-lp-body"><div data-box></div></div>`;
        const select = container.querySelector('[data-account]');
        const phone = container.querySelector('[data-phone]');
        let accounts = [], filled = false;
        thread = new WaLite.Thread(container.querySelector('[data-box]'), {
            fetchUrl: urls.messages.replace('__ID__', leadId),
            sendUrl: urls.send.replace('__ID__', leadId),
            pollMs,
            showAccount: true,
            sendExtra: () => ({ account_id: select.value }),
            canSend: () => {
                if (!select.value) return 'No WhatsApp Lite account is assigned to you. Set one up under Settings → WhatsApp Lite.';
                const acc = accounts.find((a) => String(a.id) === select.value);
                return acc && !acc.connected ? `"${acc.name}" is not connected (${acc.label}). Reconnect it under Settings → WhatsApp Lite.` : true;
            },
            onData: (data) => {
                accounts = data.accounts || accounts;
                if (data.phone) phone.textContent = '+' + String(data.phone).replace(/^\+/, '');
                if (!filled && data.accounts) {
                    select.innerHTML = accounts.length
                        ? accounts.map((a) => `<option value="${a.id}">${WaLite.esc(a.name)}${a.connected ? '' : ' (' + WaLite.esc(a.label) + ')'}</option>`).join('')
                        : '<option value="">No account</option>';
                    if (data.default_account_id) select.value = data.default_account_id;
                    filled = true;
                }
            },
        });
    }

    return { mount, unmount };
})();
</script>

{{--
    WhatsApp Lite chats inside the lead's Timeline tab (Kommo-style).
    Messages close together are grouped into one conversation card, so the
    timeline stays readable. Each user can hide them with the switch at the
    top of the timeline (remembered in this browser).
    Hooks used by lead_panel.blade.php:
        WaLiteTimeline.load(leadId, renderUnifiedTimeline)   // fetch + re-render
        WaLiteTimeline.items()                               // items to merge into the feed
        WaLiteTimeline.render(group)                         // HTML for one card
--}}
<style>
    #wlTlToggle { position: sticky; top: 0; z-index: 3; display: flex; justify-content: flex-end; padding: 6px 4px 2px; pointer-events: none; }
    #wlTlToggle .wl-tl-switch { pointer-events: auto; display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 600;
        padding: 3px 10px; border-radius: 999px; cursor: pointer; user-select: none; border: 1px solid rgba(37, 211, 102, .45);
        background: var(--bs-body-bg, #fff); color: var(--bs-secondary-color, #6c757d); }
    #wlTlToggle .wl-tl-switch.on { background: rgba(37, 211, 102, .14); color: #1a9e4b; }
    #wlTlToggle .wl-tl-dot { width: 26px; height: 14px; border-radius: 7px; background: rgba(127, 127, 127, .35); position: relative; transition: background .15s; }
    #wlTlToggle .wl-tl-dot::after { content: ''; position: absolute; top: 2px; left: 2px; width: 10px; height: 10px; border-radius: 50%; background: #fff; transition: left .15s; }
    #wlTlToggle .on .wl-tl-dot { background: #25d366; }
    #wlTlToggle .on .wl-tl-dot::after { left: 14px; }

    .wl-tl-card { margin: 6px 0 10px; border: 1px solid rgba(37, 211, 102, .35); border-left: 3px solid #25d366; border-radius: 10px;
        background: rgba(37, 211, 102, .04); overflow: hidden; }
    .wl-tl-head { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; padding: 6px 10px; font-size: 11.5px;
        color: var(--bs-secondary-color, #6c757d); border-bottom: 1px solid rgba(37, 211, 102, .18); }
    .wl-tl-head .wl-tl-title { font-weight: 700; color: #1a9e4b; display: inline-flex; align-items: center; gap: 5px; }
    .wl-tl-head .wl-tl-open { margin-left: auto; font-weight: 600; color: var(--bs-primary); cursor: pointer; white-space: nowrap; }
    .wl-tl-head .wl-tl-open:hover { text-decoration: underline; }
    .wl-tl-body { padding: 6px 10px 8px; display: flex; flex-direction: column; gap: 4px; }
    .wl-tl-msg { max-width: 82%; padding: 5px 9px 3px; border-radius: 9px; font-size: 12.5px; line-height: 1.4; white-space: pre-wrap; word-wrap: break-word;
        align-self: flex-start; background: var(--bs-tertiary-bg, rgba(127, 127, 127, .12)); }
    .wl-tl-msg.out { align-self: flex-end; background: rgba(37, 211, 102, .18); }
    .wl-tl-msg .wl-tl-meta { display: flex; justify-content: flex-end; gap: 5px; font-size: 10px; color: var(--bs-secondary-color, #6c757d); margin-top: 1px; white-space: nowrap; }
    .wl-tl-msg .wl-tl-who { font-size: 10.5px; font-weight: 600; color: var(--bs-secondary-color, #6c757d); }
    .wl-tl-msg img { max-width: 160px; max-height: 120px; border-radius: 6px; display: block; margin: 2px 0; }
    .wl-tl-msg .wl-tick.read { color: #34b7f1; } .wl-tl-msg .wl-tick.failed { color: #dc3545; }
    .wl-tl-more { align-self: center; font-size: 11px; font-weight: 600; color: var(--bs-primary); background: none; border: 0; padding: 2px 6px; cursor: pointer; }
    .wl-tl-card:not(.expanded) .wl-tl-msg.wl-tl-hidden { display: none; }
</style>
<script>
window.WaLiteTimeline = window.WaLiteTimeline || (function () {
    const url = @json(route('walite.lead.timeline', ['leadId' => '__ID__']));
    const GAP_MS = {{ (int) config('walite.timeline_group_gap_minutes', 60) }} * 60000;
    const VISIBLE = 6;          // newest messages shown per card before "Show N earlier"
    const POLL_MS = 15000;
    const KEY = 'walite_timeline_show';
    const esc = WaLite.esc;
    let leadId = null, messages = [], sig = null, renderFn = null, timer = null;
    const expanded = new Set();

    const enabled = () => { try { return localStorage.getItem(KEY) !== '0'; } catch (e) { return true; } };
    const time = (iso) => iso ? new Date(iso).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) : '';

    function rerender() {
        if (!renderFn) return;
        const feed = document.getElementById('leadActivityFeed');
        renderFn(feed ? { keepScrollFromBottom: feed.scrollHeight - feed.scrollTop } : {});
    }

    function ensureToggle() {
        const wrap = document.getElementById('activityFeedWrap');
        if (!wrap) return;
        let bar = document.getElementById('wlTlToggle');
        if (!bar) {
            bar = document.createElement('div');
            bar.id = 'wlTlToggle';
            wrap.insertBefore(bar, wrap.firstChild);
            bar.addEventListener('click', (e) => {
                if (!e.target.closest('.wl-tl-switch')) return;
                try { localStorage.setItem(KEY, enabled() ? '0' : '1'); } catch (err) { /* private mode */ }
                ensureToggle();
                rerender();
            });
        }
        const on = enabled();
        bar.style.display = messages.length ? '' : 'none';
        bar.innerHTML = `<span class="wl-tl-switch ${on ? 'on' : ''}" title="Show or hide WhatsApp Lite chats in this timeline">
            <i class="fab fa-whatsapp"></i> WhatsApp chats <span class="wl-tl-dot"></span></span>`;
    }

    async function fetchLead(id) {
        const data = await WaLite.api(url.replace('__ID__', id));
        return data;
    }

    async function refresh(force) {
        const id = leadId;
        if (!id) return;
        try {
            const data = await fetchLead(id);
            if (id !== leadId) return;                       // another lead opened meanwhile
            const s = (data.last_id || 0) + '|' + (data.last_update || '');
            if (!force && s === sig) return;
            sig = s;
            messages = data.messages || [];
            ensureToggle();
            if (enabled()) rerender();
        } catch (e) { /* timeline still works without WhatsApp */ }
    }

    function load(id, render) {
        renderFn = render;
        if (String(id) !== String(leadId)) { messages = []; sig = null; expanded.clear(); }
        leadId = String(id);
        ensureToggle();
        refresh(true);
        clearInterval(timer);
        timer = setInterval(() => {
            const tab = document.getElementById('tabTimeline');
            if (document.hidden || String(window._currentLeadId) !== leadId || (tab && !tab.classList.contains('is-active'))) return;
            refresh(false);
        }, POLL_MS);
    }

    /** Group messages: same account, same day, and no more than GAP_MS between neighbours. */
    function items() {
        if (!enabled() || !messages.length || String(window._currentLeadId) !== leadId) return [];
        const groups = [];
        let g = null, prev = null;
        messages.forEach((m) => {
            const t = m.time ? new Date(m.time) : null;
            const split = !g || !t || !prev || (t - prev) > GAP_MS || t.toDateString() !== prev.toDateString() || m.account !== g.account;
            if (split) { g = { id: m.id, account: m.account, messages: [] }; groups.push(g); }
            g.messages.push(m);
            prev = t;
        });
        return groups.map((grp) => ({ type: 'walite', date: new Date(grp.messages[0].time), data: grp }));
    }

    function bubble(m, hidden) {
        let media = '';
        if (m.media_url && (m.type === 'image' || m.type === 'sticker')) media = `<a href="${m.media_url}" target="_blank"><img src="${m.media_url}" loading="lazy" alt=""></a>`;
        else if (m.media_url) media = `<a href="${m.media_url}" target="_blank">${m.type === 'audio' ? '🎤' : m.type === 'video' ? '🎥' : '📄'} ${esc(m.media_name || m.type)}</a><br>`;
        else if (m.media_missing) media = `<i>📎 ${esc(m.media_name || m.type)}</i><br>`;
        const who = m.from_me ? `<div class="wl-tl-who">${esc(m.sender)}</div>` : '';
        const body = m.deleted ? '🚫 <i>This message was deleted</i>' : (m.body ? WaLite.linkify(m.body) : '');
        const r = m.deleted ? null : m.reply_to;
        const quote = r ? `<div class="wl-tl-quote"><b>↩ Reply to ${esc(r.sender || (r.from_me ? 'You' : 'earlier message'))}</b><span>${esc(r.preview || r.text || r.quoted_text || 'Earlier message')}</span></div>` : '';
        return `<div class="wl-tl-msg ${m.from_me ? 'out' : 'in'} ${hidden ? 'wl-tl-hidden' : ''}">${who}${quote}${media}${body}
            <div class="wl-tl-meta">${m.edited && !m.deleted ? `<i title="${esc(m.original_body ? 'Original: ' + m.original_body : 'Edited')}">Edited</i> ` : ''}${time(m.time)}${m.from_me ? WaLite.tickHtml(m.status) : ''}</div></div>`;
    }

    function render(g) {
        const n = g.messages.length;
        const first = g.messages[0], last = g.messages[n - 1];
        const range = time(first.time) + (n > 1 && time(last.time) !== time(first.time) ? '–' + time(last.time) : '');
        const hiddenCount = Math.max(0, n - VISIBLE);
        const isOpen = expanded.has(g.id);
        let html = `<div class="wl-tl-card ${isOpen ? 'expanded' : ''}" data-wl-group="${g.id}">
            <div class="wl-tl-head">
                <span class="wl-tl-title"><i class="fab fa-whatsapp"></i> WhatsApp</span>
                <span>${esc(g.account || '')}</span><span>·</span>
                <span>${n} message${n === 1 ? '' : 's'}</span><span>·</span><span>${esc(range)}</span>
                <span class="wl-tl-open" data-wl-open>Open chat →</span>
            </div><div class="wl-tl-body">`;
        if (hiddenCount) html += `<button type="button" class="wl-tl-more" data-wl-more>${isOpen ? 'Show fewer' : 'Show ' + hiddenCount + ' earlier message' + (hiddenCount === 1 ? '' : 's')}</button>`;
        g.messages.forEach((m, i) => { html += bubble(m, i < hiddenCount); });
        return html + '</div></div>';
    }

    document.addEventListener('click', (e) => {
        if (e.target.closest('[data-wl-open]')) {
            if (typeof window.switchRightTab === 'function') window.switchRightTab('walite');
            return;
        }
        const more = e.target.closest('[data-wl-more]');
        if (more) {
            const card = more.closest('.wl-tl-card');
            const id = Number(card.dataset.wlGroup);
            const open = card.classList.toggle('expanded');
            open ? expanded.add(id) : expanded.delete(id);
            const hidden = card.querySelectorAll('.wl-tl-hidden').length;
            more.textContent = open ? 'Show fewer' : `Show ${hidden} earlier message${hidden === 1 ? '' : 's'}`;
        }
    });

    return { load, items, render, refresh: () => refresh(true) };
})();
</script>
