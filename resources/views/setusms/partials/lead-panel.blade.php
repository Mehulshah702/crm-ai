{{--
    The SMS tab of the pipeline lead panel (admin/pipeline/partials/lead_panel): the lead's SMS conversation with the customer, and a box to text them.
    The SMS belong to Setu-SMS (separate website + phone app, same database); this page only asks SetuCRM, which asks Setu-SMS (docs/setu-sms.md).
    Defines window.SetuSmsLead:
        SetuSmsLead.mount(containerElement, leadId)   // show the conversation, start polling
        SetuSmsLead.unmount()                         // stop polling when the tab is left
    Only on the page when the link is on and the person holds "Setu-SMS: open" (sms_chat.view); the tab stays hidden otherwise.
--}}
@if (\App\SetuSms\SetuSms::enabled() && \App\SetuPro\Services\Perm::allows('sms_chat.view'))
<style>
    .ss-head { display:flex; align-items:center; gap:8px; flex-wrap:wrap; padding:8px 12px; border-bottom:1px solid var(--bs-border-color); }
    .ss-title { font-weight:600; display:flex; align-items:center; gap:6px; }
    .ss-via { font-size:12px; color:var(--bs-secondary-color); flex:1; min-width:120px; }
    .ss-head button { border:1px solid var(--bs-border-color); background:transparent; color:var(--bs-body-color); border-radius:6px; padding:2px 8px; font-size:13px; cursor:pointer; }
    .ss-scroll { flex:1; min-height:0; overflow-y:auto; padding:12px; background:var(--bs-tertiary-bg); display:flex; flex-direction:column; gap:6px; }
    .ss-state { margin:auto; text-align:center; color:var(--bs-secondary-color); font-size:13px; padding:20px; max-width:320px; }
    .ss-day { align-self:center; font-size:11px; color:var(--bs-secondary-color); background:var(--bs-body-bg); border:1px solid var(--bs-border-color); border-radius:10px; padding:1px 10px; margin:4px 0; }
    .ss-msg { display:flex; }
    .ss-msg.ss-out { justify-content:flex-end; }
    .ss-bubble { max-width:78%; padding:6px 10px; border-radius:10px; font-size:13.5px; line-height:1.4; white-space:pre-wrap; word-break:break-word; border:1px solid var(--bs-border-color); }
    .ss-in .ss-bubble { background:var(--bs-body-bg); color:var(--bs-body-color); border-top-left-radius:2px; }
    .ss-out .ss-bubble { background:var(--bs-primary-bg-subtle); color:var(--bs-body-color); border-color:var(--bs-primary-border-subtle); border-top-right-radius:2px; }
    .ss-out.ss-failed .ss-bubble { background:var(--bs-danger-bg-subtle); border-color:var(--bs-danger-border-subtle); }
    .ss-who { font-size:11px; font-weight:600; color:var(--bs-primary); margin-bottom:1px; }
    .ss-meta { font-size:10.5px; color:var(--bs-secondary-color); text-align:right; margin-top:2px; white-space:normal; }
    .ss-meta .ss-tick { margin-left:3px; }
    .ss-meta .ss-err { display:block; color:var(--bs-danger); text-align:right; }
    .ss-notice { padding:6px 12px; font-size:12px; border-top:1px solid var(--bs-border-color); background:var(--bs-warning-bg-subtle, rgba(255,193,7,.12)); color:var(--bs-body-color); }
    .ss-notice.ss-bad { background:var(--bs-danger-bg-subtle); color:var(--bs-danger); }
    .ss-composer { border-top:1px solid var(--bs-border-color); padding:8px 12px; background:var(--bs-body-bg); }
    .ss-to { display:flex; align-items:center; gap:6px; font-size:12px; color:var(--bs-secondary-color); margin-bottom:6px; }
    .ss-to select { width:auto; max-width:240px; font-size:12.5px; padding:1px 6px; border:1px solid var(--bs-border-color); border-radius:6px; background:var(--bs-body-bg); color:var(--bs-body-color); }
    .ss-to .ss-count { margin-left:auto; }
    .ss-to button { border:0; background:var(--bs-primary); color:#fff; border-radius:8px; padding:4px 18px; font-size:13px; font-weight:600; cursor:pointer; }
    .ss-to button:disabled { opacity:.45; cursor:not-allowed; }
    /* the page's floating WhatsApp / phone buttons sit over the bottom-right corner: keep the Send button above them and the typed text clear of them */
    .ss-compose textarea { width:100%; resize:none; max-height:140px; font-size:13.5px; padding:6px 134px 6px 10px; border:1px solid var(--bs-border-color); border-radius:8px; background:var(--bs-body-bg); color:var(--bs-body-color); display:block; }
    .ss-compose textarea:focus { outline:none; border-color:var(--bs-primary); }
    .ss-count { font-size:11px; color:var(--bs-secondary-color); }
</style>
<script>
window.SetuSmsLead = window.SetuSmsLead || (function () {
    const urls = {
        messages: @json(route('admin.setusms.lead.messages', ['lead' => '__ID__'])),
        send: @json(route('admin.setusms.lead.send', ['lead' => '__ID__'])),
    };
    const POLL_MS = 6000;
    const TICKS = { queued: ['🕒', 'Waiting for the phone'], sending: ['🕒', 'Being sent'], sent: ['✓', 'Sent'], delivered: ['✓✓', 'Delivered'], failed: ['!', 'Failed'], received: ['', ''] };
    let st = null;   // the mounted conversation, or null

    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || @json(csrf_token());
    const hm = (iso) => { const d = new Date(iso); return isNaN(d) ? '' : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); };
    function dayLabel(iso) {
        const d = new Date(iso); if (isNaN(d)) return '';
        const t = new Date(); const y = new Date(); y.setDate(t.getDate() - 1);
        if (d.toDateString() === t.toDateString()) return 'Today';
        if (d.toDateString() === y.toDateString()) return 'Yesterday';
        return d.toLocaleDateString([], { day: 'numeric', month: 'short', year: 'numeric' });
    }
    async function api(url, opts) {
        const res = await fetch(url, Object.assign({ headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), 'Content-Type': 'application/json' }, credentials: 'same-origin' }, opts || {}));
        let data = null; try { data = await res.json(); } catch (e) { /* not JSON */ }
        if (!res.ok) { const err = new Error((data && (data.error || data.message)) || ('Something went wrong (HTTP ' + res.status + ')')); err.status = res.status; throw err; }
        return data;
    }

    function bubble(m) {
        const tick = TICKS[m.status] || ['', ''];
        const who = m.from_me ? (m.sender || 'Phone') : (m.sender || 'Customer');
        const multi = st.numbers.length > 1 ? ' · ' + esc(m.number) : '';
        const via = m.from_me && m.via && m.sender !== m.via ? ' · from ' + esc(m.via) + "'s phone" : '';
        return `<div class="ss-msg ${m.from_me ? 'ss-out' : 'ss-in'} ${m.status === 'failed' ? 'ss-failed' : ''}" data-id="${m.id}" data-day="${esc(dayLabel(m.time))}">
            <div class="ss-bubble"><div class="ss-who">${esc(who)}</div>${esc(m.body)}
            <div class="ss-meta">${esc(hm(m.time))}${multi}${via}${m.from_me ? `<span class="ss-tick" data-s="${esc(m.status)}" title="${esc(tick[1])}">${tick[0]}</span>` : ''}
            ${m.status === 'failed' && m.error ? `<span class="ss-err">${esc(m.error)}</span>` : ''}</div></div></div>`;
    }

    function addMessages(list) {
        const scroll = st.el.querySelector('[data-scroll]');
        const atEnd = scroll.scrollHeight - scroll.scrollTop - scroll.clientHeight < 60;
        const state = scroll.querySelector('[data-state]'); if (state) state.remove();
        list.forEach((m) => {
            if (scroll.querySelector('[data-id="' + m.id + '"]')) return;
            const day = dayLabel(m.time);
            if (day && st.lastDay !== day) { scroll.insertAdjacentHTML('beforeend', `<div class="ss-day">${esc(day)}</div>`); st.lastDay = day; }
            scroll.insertAdjacentHTML('beforeend', bubble(m));
            st.lastId = Math.max(st.lastId, m.id);
        });
        if (!scroll.querySelector('.ss-msg')) {
            scroll.innerHTML = `<div class="ss-state" data-state>No SMS with this customer yet.<br>${st.canSend ? 'Write the first one below.' : ''}</div>`;
        } else if (atEnd || st.first) { scroll.scrollTop = scroll.scrollHeight; }
    }

    function applyStatuses(map) {
        Object.entries(map || {}).forEach(([id, s]) => {
            const row = st.el.querySelector('.ss-msg.ss-out[data-id="' + id + '"]'); if (!row) return;
            const tk = row.querySelector('.ss-tick'); if (!tk || tk.dataset.s === s) return;
            const t = TICKS[s] || ['', '']; tk.dataset.s = s; tk.textContent = t[0]; tk.title = t[1];
            row.classList.toggle('ss-failed', s === 'failed');
        });
    }

    function applyMeta(d) {
        st.numbers = d.numbers || st.numbers; st.canSend = !!d.can_send;
        st.el.querySelector('[data-via]').textContent = d.via_note || '';
        const notice = st.el.querySelector('[data-notice]');
        if (!st.errShown) { notice.style.display = d.send_note ? '' : 'none'; notice.className = 'ss-notice'; notice.textContent = d.send_note || ''; }
        const sel = st.el.querySelector('[data-to]'), wrap = st.el.querySelector('.ss-to');
        if (!st.toFilled && st.numbers.length) {
            sel.innerHTML = st.numbers.map((n) => `<option value="${esc(n.phone)}">${esc(n.phone)}${n.type ? ' · ' + esc(n.type) : ''}</option>`).join('');
            if (d.default_phone) sel.value = d.default_phone;
            st.toFilled = true;
        }
        wrap.style.display = st.numbers.length ? '' : 'none';
        sel.style.display = st.numbers.length > 1 ? '' : 'none';
        wrap.querySelector('[data-to-one]').textContent = st.numbers.length === 1 ? st.numbers[0].phone : '';
        refreshSendButton();
    }

    function refreshSendButton() {
        const ta = st.el.querySelector('[data-text]'), btn = st.el.querySelector('[data-send]');
        const n = ta.value.length, single = /[^\x00-\x7F]/.test(ta.value) ? 70 : 160, parts = n <= single ? (n ? 1 : 0) : Math.ceil(n / (single - (single === 70 ? 3 : 7)));
        st.el.querySelector('[data-count]').textContent = n ? n + ' characters · ' + parts + ' SMS' : '';
        ta.disabled = !st.canSend; btn.disabled = !st.canSend || st.busy || !ta.value.trim();
    }

    async function load(first) {
        if (!st) return;
        const mine = st;
        try {
            const q = new URLSearchParams(); if (!first && st.lastId) q.set('after_id', st.lastId); q.set('mark_read', '1');
            const d = await api(urls.messages.replace('__ID__', st.leadId) + '?' + q.toString());
            if (st !== mine) return;
            st.offline = false; applyMeta(d);
            if (first) { st.el.querySelector('[data-scroll]').innerHTML = ''; st.lastDay = null; st.lastId = 0; }
            addMessages(d.messages || []); applyStatuses(d.statuses); st.first = false;
        } catch (e) {
            if (st !== mine) return;
            if (first) st.el.querySelector('[data-scroll]').innerHTML = `<div class="ss-state" data-state>${esc(e.message)}</div>`;
            else st.el.querySelector('[data-via]').textContent = e.message;
        }
    }

    async function send() {
        const ta = st.el.querySelector('[data-text]'), text = ta.value.trim();
        if (!text || st.busy || !st.canSend) return;
        const mine = st, notice = st.el.querySelector('[data-notice]');
        st.busy = true; refreshSendButton();
        try {
            const body = { text, ref: 'lead' + st.leadId + '-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8) };
            if (st.numbers.length) body.phone = st.el.querySelector('[data-to]').value;
            const d = await api(urls.send.replace('__ID__', st.leadId), { method: 'POST', body: JSON.stringify(body) });
            if (st !== mine) return;
            ta.value = ''; ta.style.height = 'auto'; st.errShown = false;
            if (d.warning) { notice.className = 'ss-notice'; notice.style.display = ''; notice.textContent = d.warning; st.errShown = true; }
            else { notice.style.display = 'none'; }
            addMessages([d.message]);
            const scroll = st.el.querySelector('[data-scroll]'); scroll.scrollTop = scroll.scrollHeight;   // your own message: always show it
        } catch (e) {
            if (st !== mine) return;
            st.errShown = true; notice.className = 'ss-notice ss-bad'; notice.style.display = ''; notice.textContent = e.message;
        } finally { if (st === mine) { st.busy = false; refreshSendButton(); } }
    }

    function unmount() { if (st && st.timer) clearInterval(st.timer); st = null; }

    function mount(container, leadId) {
        if (!container) return;
        if (!leadId) { unmount(); container.innerHTML = '<div class="ss-state" style="margin:30px auto">Save the lead first to text the customer.</div>'; return; }
        if (st && st.leadId === String(leadId) && container.contains(st.el)) return;   // already showing this lead
        unmount();
        container.innerHTML = `<div data-ss-root style="display:flex;flex-direction:column;flex:1;min-height:0">
            <div class="ss-head"><span class="ss-title"><i class="fi fi-rr-comment-sms"></i> SMS</span><span class="ss-via" data-via></span><button type="button" data-refresh title="Refresh">&#8635;</button></div>
            <div class="ss-scroll" data-scroll><div class="ss-state" data-state>Loading&hellip;</div></div>
            <div class="ss-notice" data-notice style="display:none"></div>
            <div class="ss-composer">
                <div class="ss-to">To <span data-to-one></span><select data-to></select><span class="ss-count" data-count></span><button type="button" data-send disabled>Send</button></div>
                <div class="ss-compose"><textarea data-text rows="2" placeholder="Type an SMS&hellip; (Enter sends, Shift+Enter for a new line)" maxlength="1600" disabled></textarea></div>
            </div></div>`;
        st = { leadId: String(leadId), el: container.firstElementChild, lastId: 0, lastDay: null, numbers: [], canSend: false, busy: false, first: true, toFilled: false, errShown: false, timer: null };
        const mine = st, ta = st.el.querySelector('[data-text]');
        ta.addEventListener('input', () => { ta.style.height = 'auto'; ta.style.height = Math.min(140, ta.scrollHeight) + 'px'; refreshSendButton(); });
        ta.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } });
        st.el.querySelector('[data-send]').addEventListener('click', send);
        st.el.querySelector('[data-refresh]').addEventListener('click', () => load(false));
        load(true);
        st.timer = setInterval(() => {
            // the panel can be closed without leaving the tab: stop when this is no longer on screen
            if (st !== mine || !mine.el.isConnected || mine.el.offsetParent === null) { clearInterval(mine.timer); if (st === mine) st = null; return; }
            load(false);
        }, POLL_MS);
    }

    function reveal() {
        const tab = document.getElementById('tabSms');
        if (tab) { tab.style.display = ''; if (typeof window.updateLeadTabArrows === 'function') window.updateLeadTabArrows(); }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', reveal); else reveal();

    return { mount, unmount };
})();
</script>
@endif
