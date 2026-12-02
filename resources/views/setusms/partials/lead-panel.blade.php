{{--
    The Messenger tab of the pipeline lead panel (admin/pipeline/partials/lead_panel): the lead's SMS conversation with the customer, and a box to text them.
    The SMS belong to Setu-SMS (separate website + phone app, same database); this page only asks SetuCRM, which asks Setu-SMS (docs/setu-sms.md).
    In the box: the company's SMS templates already filled in for this lead (a picker), and an "AI draft" button (the AI writes, a person reads and sends).
    Each bubble says who wrote it: the person, "AI" (the auto-reply), "Rule" (a stage rule), "Phone" (typed on the employee's phone itself), "Campaign".
    Defines window.SetuSmsLead:
        SetuSmsLead.mount(containerElement, leadId)   // show the conversation, start polling
        SetuSmsLead.unmount()                         // stop polling when the tab is left
        SetuSmsLead.refreshBadge(leadId)              // the number on the tab: this person's unread SMS replies for the lead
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
    .ss-out.ss-ai .ss-bubble { background:rgba(79,70,229,.10); border-color:rgba(79,70,229,.35); }
    .ss-out.ss-ai .ss-who { color:#4f46e5; }
    .ss-out.ss-failed .ss-bubble { background:var(--bs-danger-bg-subtle); border-color:var(--bs-danger-border-subtle); }
    .ss-who { font-size:11px; font-weight:600; color:var(--bs-primary); margin-bottom:1px; display:flex; align-items:center; gap:5px; }
    .ss-tag { font-size:9.5px; font-weight:700; letter-spacing:.02em; border-radius:4px; padding:0 5px; text-transform:uppercase; color:#fff; background:#6c757d; }
    .ss-tag.ss-tag-ai { background:#4f46e5; }
    .ss-tag.ss-tag-phone { background:#0d9488; }
    .ss-meta { font-size:10.5px; color:var(--bs-secondary-color); text-align:right; margin-top:2px; white-space:normal; }
    .ss-meta .ss-tick { margin-left:3px; }
    .ss-meta .ss-err { display:block; color:var(--bs-danger); text-align:right; }
    .ss-notice { padding:6px 12px; font-size:12px; border-top:1px solid var(--bs-border-color); background:var(--bs-warning-bg-subtle, rgba(255,193,7,.12)); color:var(--bs-body-color); }
    .ss-notice.ss-bad { background:var(--bs-danger-bg-subtle); color:var(--bs-danger); }
    .ss-notice.ss-ai { background:rgba(79,70,229,.10); }
    .ss-composer { border-top:1px solid var(--bs-border-color); padding:8px 12px; background:var(--bs-body-bg); position:relative; }
    .ss-to { display:flex; align-items:center; gap:6px; font-size:12px; color:var(--bs-secondary-color); margin-bottom:6px; flex-wrap:wrap; }
    .ss-to select { width:auto; max-width:240px; font-size:12.5px; padding:1px 6px; border:1px solid var(--bs-border-color); border-radius:6px; background:var(--bs-body-bg); color:var(--bs-body-color); }
    .ss-to .ss-count { margin-left:auto; }
    .ss-to button[data-send] { border:0; background:var(--bs-primary); color:#fff; border-radius:8px; padding:4px 18px; font-size:13px; font-weight:600; cursor:pointer; }
    .ss-to button:disabled { opacity:.45; cursor:not-allowed; }
    .ss-tool { border:1px solid var(--bs-border-color); background:transparent; color:var(--bs-body-color); border-radius:8px; padding:2px 9px; font-size:12px; cursor:pointer; display:inline-flex; align-items:center; gap:4px; }
    .ss-tool:hover:not(:disabled) { border-color:var(--bs-primary); color:var(--bs-primary); }
    .ss-tool.ss-ai-btn { color:#4f46e5; border-color:rgba(79,70,229,.4); }
    /* the page's floating WhatsApp / phone buttons sit over the bottom-right corner: keep the Send button above them and the typed text clear of them */
    .ss-compose textarea { width:100%; resize:none; max-height:140px; font-size:13.5px; padding:6px 134px 6px 10px; border:1px solid var(--bs-border-color); border-radius:8px; background:var(--bs-body-bg); color:var(--bs-body-color); display:block; }
    .ss-compose textarea:focus { outline:none; border-color:var(--bs-primary); }
    .ss-count { font-size:11px; color:var(--bs-secondary-color); }
    .ss-pop { position:absolute; left:12px; right:12px; bottom:100%; margin-bottom:4px; z-index:30; background:var(--bs-body-bg); border:1px solid var(--bs-border-color); border-radius:10px; box-shadow:0 8px 24px rgba(0,0,0,.18); display:flex; flex-direction:column; max-height:min(340px, 55vh); }
    .ss-pop input { margin:8px; padding:5px 9px; font-size:13px; border:1px solid var(--bs-border-color); border-radius:8px; background:var(--bs-body-bg); color:var(--bs-body-color); }
    .ss-pop-list { overflow-y:auto; padding:0 6px 6px; }
    .ss-pop-item { display:block; width:100%; text-align:left; border:0; background:transparent; color:var(--bs-body-color); padding:6px 8px; border-radius:8px; cursor:pointer; }
    .ss-pop-item:hover { background:var(--bs-tertiary-bg); }
    .ss-pop-item b { font-size:13px; }
    .ss-pop-item small { display:block; color:var(--bs-secondary-color); font-size:12px; overflow:hidden; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; white-space:normal; }
    .ss-pop-item .ss-tag { margin-left:6px; }
    .ss-pop-empty { padding:14px; text-align:center; color:var(--bs-secondary-color); font-size:13px; }
</style>
<script>
window.SetuSmsLead = window.SetuSmsLead || (function () {
    const urls = {
        messages: @json(route('admin.setusms.lead.messages', ['lead' => '__ID__'])),
        send: @json(route('admin.setusms.lead.send', ['lead' => '__ID__'])),
        badge: @json(route('admin.setusms.lead.badge', ['lead' => '__ID__'])),
        templates: @json(route('admin.setusms.lead.templates', ['lead' => '__ID__'])),
        ai: @json(route('admin.setusms.lead.ai', ['lead' => '__ID__'])),
        draft: @json(route('admin.setusms.lead.draft', ['lead' => '__ID__'])),
    };
    const POLL_MS = 6000, BADGE_MS = 20000;
    const TICKS = { queued: ['🕒', 'Waiting for the phone'], sending: ['🕒', 'Being sent'], sent: ['✓', 'Sent'], delivered: ['✓✓', 'Delivered'], failed: ['!', 'Failed'], received: ['', ''] };
    // who wrote an outgoing SMS, when it was not a person at a screen: shown instead of a name. SMS typed on the employee's own phone keep the person's name with a "Phone" chip.
    const ACTORS = { ai: 'AI auto-reply', stage_rule: 'Stage rule', bulk: 'Campaign' };
    let st = null;   // the mounted conversation, or null

    const url = (key, leadId) => urls[key].replace('__ID__', leadId);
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
    async function api(u, opts) {
        const res = await fetch(u, Object.assign({ headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), 'Content-Type': 'application/json' }, credentials: 'same-origin' }, opts || {}));
        let data = null; try { data = await res.json(); } catch (e) { /* not JSON */ }
        if (!res.ok) { const err = new Error((data && (data.error || data.message)) || ('Something went wrong (HTTP ' + res.status + ')')); err.status = res.status; err.code = data && data.code; throw err; }
        return data;
    }

    // ---------------------------------------------------------------- the number on the tab
    function setBadge(n) {
        const b = document.getElementById('smsTabBadge'); if (!b) return;
        b.textContent = n > 99 ? '99+' : n; b.style.display = n > 0 ? '' : 'none';
    }
    async function refreshBadge(leadId) {
        if (!leadId || st) return;   // while the conversation is open everything is read
        try { const d = await api(url('badge', leadId)); if (String(window._currentLeadId) === String(leadId) && !st) setBadge(d.unread || 0); } catch (e) { /* the badge is a nicety */ }
    }

    // ---------------------------------------------------------------- bubbles
    function bubble(m) {
        const tick = TICKS[m.status] || ['', ''];
        const who = m.from_me ? (ACTORS[m.source] || m.sender || 'Phone') : (m.sender || 'Customer');
        const tag = m.from_me && m.source === 'phone' ? ' <span class="ss-tag ss-tag-phone" title="Typed on the employee\x27s phone itself">Phone</span>' : '';
        const multi = st.numbers.length > 1 ? ' · ' + esc(m.number) : '';
        const via = m.from_me && m.via && m.sender !== m.via ? ' · from ' + esc(m.via) + "'s phone" : '';
        return `<div class="ss-msg ${m.from_me ? 'ss-out' : 'ss-in'} ${m.source === 'ai' ? 'ss-ai' : ''} ${m.status === 'failed' ? 'ss-failed' : ''}" data-id="${m.id}" data-day="${esc(dayLabel(m.time))}">
            <div class="ss-bubble"><div class="ss-who">${esc(who)}${tag}</div>${esc(m.body)}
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

    // ---------------------------------------------------------------- the composer
    function applyMeta(d) {
        const phoneBefore = selectedPhone();
        st.numbers = d.numbers || st.numbers; st.canSend = !!d.can_send;
        st.el.querySelector('[data-via]').textContent = d.via_note || '';
        const notice = st.el.querySelector('[data-notice]');
        if (!st.errShown && !st.draftShown) { notice.style.display = d.send_note ? '' : 'none'; notice.className = 'ss-notice'; notice.textContent = d.send_note || ''; }
        const sel = st.el.querySelector('[data-to]'), wrap = st.el.querySelector('.ss-to');
        if (!st.toFilled && st.numbers.length) {
            sel.innerHTML = st.numbers.map((n) => `<option value="${esc(n.phone)}">${esc(n.phone)}${n.type ? ' · ' + esc(n.type) : ''}</option>`).join('');
            if (d.default_phone) sel.value = d.default_phone;
            st.toFilled = true;
        }
        wrap.style.display = st.numbers.length ? '' : 'none';
        sel.style.display = st.numbers.length > 1 ? '' : 'none';
        wrap.querySelector('[data-to-one]').textContent = st.numbers.length === 1 ? st.numbers[0].phone : '';
        if (phoneBefore !== selectedPhone()) st.templates = null;   // ##contact_phone## follows the number being texted
        refreshStop();
        refreshSendButton();
    }

    const selectedPhone = () => { const s = st && st.el.querySelector('[data-to]'); return s && s.value ? s.value : (st && st.numbers[0] ? st.numbers[0].phone : ''); };

    // A customer who texted STOP may still be written to by a person, but never by accident: a red banner, and "Send anyway?" before the SMS goes (Setu-SMS enforces it: 409).
    const STOP_Q = 'This customer texted STOP earlier. Send anyway?';
    const optedOutNow = () => { if (!st) return false; const p = selectedPhone(); const n = st.numbers.find((x) => x.phone === p); return !!(n && n.opted_out); };
    function refreshStop() { const b = st && st.el.querySelector('[data-stop]'); if (b) b.style.display = optedOutNow() ? '' : 'none'; }

    function refreshSendButton() {
        const ta = st.el.querySelector('[data-text]'), btn = st.el.querySelector('[data-send]');
        const n = ta.value.length, single = /[^\x00-\x7F]/.test(ta.value) ? 70 : 160, parts = n <= single ? (n ? 1 : 0) : Math.ceil(n / (single - (single === 70 ? 3 : 7)));
        st.el.querySelector('[data-count]').textContent = n ? n + ' characters · ' + parts + ' SMS' : '';
        ta.disabled = !st.canSend; btn.disabled = !st.canSend || st.busy || !ta.value.trim();
        st.el.querySelector('[data-tpl-btn]').disabled = !st.canSend;
        const ai = st.el.querySelector('[data-ai-btn]');
        ai.disabled = !st.canSend || !st.ai.available || st.drafting;
        ai.title = st.ai.available ? 'Let the AI write a short reply for you to review (it sends nothing)' : (st.ai.reason || 'AI draft is not available');
    }

    function setText(text) {
        const ta = st.el.querySelector('[data-text]');
        ta.value = text; ta.style.height = 'auto'; ta.style.height = Math.min(140, ta.scrollHeight) + 'px'; ta.focus(); refreshSendButton();
    }

    function showNotice(kind, text) {
        const notice = st.el.querySelector('[data-notice]');
        notice.className = 'ss-notice' + (kind ? ' ss-' + kind : ''); notice.style.display = text ? '' : 'none'; notice.textContent = text || '';
    }

    // template picker ------------------------------------------------
    function closePicker() { const p = st && st.el.querySelector('[data-pop]'); if (p) p.remove(); document.removeEventListener('mousedown', onDocDown, true); }
    function onDocDown(e) { if (st && !e.target.closest('[data-pop]') && !e.target.closest('[data-tpl-btn]')) closePicker(); }
    function renderPicker(list, q) {
        const box = st.el.querySelector('[data-pop-list]'); if (!box) return;
        q = (q || '').trim().toLowerCase();
        const rows = (list || []).filter((t) => !q || t.name.toLowerCase().includes(q) || t.text.toLowerCase().includes(q) || (t.hint || '').toLowerCase().includes(q));
        box.innerHTML = rows.length ? rows.map((t) => `<button type="button" class="ss-pop-item" data-tpl="${t.id}"><b>${esc(t.name)}</b>${t.setu_sms ? '<span class="ss-tag ss-tag-ai" title="Also usable by the AI auto-reply">Setu-SMS</span>' : ''}<small>${esc(t.text)}</small></button>`).join('')
            : `<div class="ss-pop-empty">${list && list.length ? 'No template matches.' : 'No SMS templates yet. Add one under SMS Templates.'}</div>`;
    }
    async function openPicker() {
        if (st.el.querySelector('[data-pop]')) { closePicker(); return; }
        const mine = st;
        st.el.querySelector('.ss-composer').insertAdjacentHTML('afterbegin', `<div class="ss-pop" data-pop><input type="search" data-pop-q placeholder="Search templates…" autocomplete="off"><div class="ss-pop-list" data-pop-list><div class="ss-pop-empty">Loading…</div></div></div>`);
        document.addEventListener('mousedown', onDocDown, true);
        const q = st.el.querySelector('[data-pop-q]'); q.focus();
        q.addEventListener('input', () => renderPicker(st.templates, q.value));
        st.el.querySelector('[data-pop-list]').addEventListener('click', (e) => {
            const it = e.target.closest('[data-tpl]'); if (!it) return;
            const t = (st.templates || []).find((x) => String(x.id) === it.dataset.tpl); if (!t) return;
            const ta = st.el.querySelector('[data-text]');
            if (ta.value.trim() && !window.confirm('Replace what you have typed with this template?')) return;
            st.templateId = t.id; st.draftShown = false; showNotice('', ''); setText(t.text); closePicker();
        });
        if (!st.templates) {
            try { const d = await api(url('templates', st.leadId) + '?phone=' + encodeURIComponent(selectedPhone())); if (st !== mine) return; st.templates = d.templates || []; }
            catch (e) { if (st !== mine) return; st.el.querySelector('[data-pop-list]').innerHTML = `<div class="ss-pop-empty">${esc(e.message)}</div>`; return; }
        }
        renderPicker(st.templates, q.value);
    }

    // AI draft -------------------------------------------------------
    async function draft() {
        if (st.drafting || !st.ai.available || !st.canSend) return;
        const mine = st, btn = st.el.querySelector('[data-ai-btn]');
        st.drafting = true; btn.innerHTML = '<i class="fi fi-rr-magic-wand"></i> Writing…'; refreshSendButton();
        try {
            const d = await api(url('draft', st.leadId), { method: 'POST', body: JSON.stringify({ phone: selectedPhone() || null }) });
            if (st !== mine) return;
            const ta = st.el.querySelector('[data-text]');
            if (ta.value.trim() && !window.confirm('Replace what you have typed with the AI draft?')) return;
            st.templateId = null; st.errShown = false; st.draftShown = true; setText(d.text);
            showNotice('ai', '✨ AI draft: read it, change what you like, then press Send. Nothing has been sent.');
        } catch (e) {
            if (st !== mine) return;
            if (e.code === 'ai_off' || e.code === 'draft_off' || e.code === 'ai_not_configured') { st.ai = { available: false, reason: e.message }; }
            st.errShown = true; showNotice('bad', e.message);
        } finally { if (st === mine) { st.drafting = false; btn.innerHTML = '<i class="fi fi-rr-magic-wand"></i> AI draft'; refreshSendButton(); } }
    }

    // loading + sending -----------------------------------------------
    async function load(first) {
        if (!st) return;
        const mine = st;
        try {
            const q = new URLSearchParams(); if (!first && st.lastId) q.set('after_id', st.lastId); q.set('mark_read', '1');
            const d = await api(url('messages', st.leadId) + '?' + q.toString());
            if (st !== mine) return;
            st.offline = false; applyMeta(d);
            if (first) { st.el.querySelector('[data-scroll]').innerHTML = ''; st.lastDay = null; st.lastId = 0; }
            addMessages(d.messages || []); applyStatuses(d.statuses); st.first = false; setBadge(0);
            if (first && typeof window.syncSmsHighlights === 'function') window.syncSmsHighlights();   // the board's card stops glowing now, not at the next poll
        } catch (e) {
            if (st !== mine) return;
            if (first) st.el.querySelector('[data-scroll]').innerHTML = `<div class="ss-state" data-state>${esc(e.message)}</div>`;
            else st.el.querySelector('[data-via]').textContent = e.message;
        }
    }

    async function send() {
        const ta = st.el.querySelector('[data-text]'), text = ta.value.trim();
        if (!text || st.busy || !st.canSend) return;
        const mine = st;
        st.busy = true; refreshSendButton();
        try {
            const body = { text, ref: 'lead' + st.leadId + '-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8) };
            if (st.numbers.length) body.phone = st.el.querySelector('[data-to]').value;
            if (st.templateId) body.template_id = st.templateId;
            if (optedOutNow()) {
                if (!window.confirm(STOP_Q)) return;   // asked about STOP and the person said no: nothing is sent (the finally below frees the button)
                body.confirm_opted_out = true;
            }
            let d;
            try { d = await api(url('send', st.leadId), { method: 'POST', body: JSON.stringify(body) }); }
            catch (e) {
                // the tab did not know yet (the customer texted STOP a moment ago): ask now and send again with the same ref
                if (e.code !== 'opted_out_confirm' || body.confirm_opted_out) throw e;
                if (st !== mine || !window.confirm(STOP_Q)) { if (st === mine) refreshStop(); return; }
                body.confirm_opted_out = true;
                d = await api(url('send', st.leadId), { method: 'POST', body: JSON.stringify(body) });
            }
            if (st !== mine) return;
            ta.value = ''; ta.style.height = 'auto'; st.errShown = false; st.draftShown = false; st.templateId = null;
            if (d.warning) { showNotice('', d.warning); st.errShown = true; }
            else { showNotice('', ''); }
            addMessages([d.message]);
            const scroll = st.el.querySelector('[data-scroll]'); scroll.scrollTop = scroll.scrollHeight;   // your own message: always show it
        } catch (e) {
            if (st !== mine) return;
            st.errShown = true; showNotice('bad', e.message);
        } finally { if (st === mine) { st.busy = false; refreshSendButton(); } }
    }

    function unmount() { closePicker(); if (st && st.timer) clearInterval(st.timer); st = null; }

    function mount(container, leadId) {
        if (!container) return;
        if (!leadId) { unmount(); container.innerHTML = '<div class="ss-state" style="margin:30px auto">Save the lead first to text the customer.</div>'; return; }
        if (st && st.leadId === String(leadId) && container.contains(st.el)) return;   // already showing this lead
        unmount();
        container.innerHTML = `<div data-ss-root style="display:flex;flex-direction:column;flex:1;min-height:0">
            <div class="ss-head"><span class="ss-title"><i class="fi fi-rr-comment-sms"></i> Messenger <span style="font-weight:400;font-size:12px;color:var(--bs-secondary-color)">SMS</span></span><span class="ss-via" data-via></span><button type="button" data-refresh title="Refresh">&#8635;</button></div>
            <div class="ss-scroll" data-scroll><div class="ss-state" data-state>Loading&hellip;</div></div>
            <div class="ss-notice" data-notice style="display:none"></div>
            <div class="ss-notice ss-bad" data-stop role="alert" style="display:none"><b>This customer texted STOP.</b> You can still write to them, but you will be asked to confirm.</div>
            <div class="ss-composer">
                <div class="ss-to">To <span data-to-one></span><select data-to></select>
                    <button type="button" class="ss-tool" data-tpl-btn title="Insert an SMS template, filled in for this lead"><i class="fi fi-rr-document"></i> Templates</button>
                    <button type="button" class="ss-tool ss-ai-btn" data-ai-btn disabled><i class="fi fi-rr-magic-wand"></i> AI draft</button>
                    <span class="ss-count" data-count></span><button type="button" data-send disabled>Send</button></div>
                <div class="ss-compose"><textarea data-text rows="2" placeholder="Type an SMS&hellip; (Enter sends, Shift+Enter for a new line)" maxlength="1600" disabled></textarea></div>
            </div></div>`;
        st = { leadId: String(leadId), el: container.firstElementChild, lastId: 0, lastDay: null, numbers: [], canSend: false, busy: false, first: true, toFilled: false, errShown: false, draftShown: false,
            timer: null, templates: null, templateId: null, ai: { available: false, reason: 'Checking…' }, drafting: false };
        const mine = st, ta = st.el.querySelector('[data-text]');
        ta.addEventListener('input', () => { ta.style.height = 'auto'; ta.style.height = Math.min(140, ta.scrollHeight) + 'px'; if (!ta.value.trim()) st.templateId = null; refreshSendButton(); });
        ta.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } });
        st.el.querySelector('[data-send]').addEventListener('click', send);
        st.el.querySelector('[data-refresh]').addEventListener('click', () => load(false));
        st.el.querySelector('[data-tpl-btn]').addEventListener('click', openPicker);
        st.el.querySelector('[data-ai-btn]').addEventListener('click', draft);
        st.el.querySelector('[data-to]').addEventListener('change', () => { st.templates = null; closePicker(); refreshStop(); });
        load(true);
        api(url('ai', leadId)).then((d) => { if (st === mine) { st.ai = d; refreshSendButton(); } }).catch(() => { if (st === mine) { st.ai = { available: false, reason: 'AI draft is not available right now.' }; refreshSendButton(); } });
        st.timer = setInterval(() => {
            // the panel can be closed without leaving the tab: stop when this is no longer on screen
            if (st !== mine || !mine.el.isConnected || mine.el.offsetParent === null) { closePicker(); clearInterval(mine.timer); if (st === mine) st = null; return; }
            load(false);
        }, POLL_MS);
    }

    function reveal() {
        const tab = document.getElementById('tabSms');
        if (tab) { tab.style.display = ''; if (typeof window.updateLeadTabArrows === 'function') window.updateLeadTabArrows(); }
        // a reply that arrives while the lead is open and another tab is showing: keep the number on the tab fresh
        setInterval(() => {
            const t = document.getElementById('tabSms');
            if (window._currentLeadId && !st && t && t.offsetParent !== null && !document.hidden) refreshBadge(window._currentLeadId);
        }, BADGE_MS);
        if (window._currentLeadId) refreshBadge(window._currentLeadId);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', reveal); else reveal();

    return { mount, unmount, refreshBadge };
})();
</script>
@endif
