/* Setu Pro (v3): Find lead (duplicate control), AI assistant panel, board badges, phone duplicate warning,
   calls in the lead timeline. Needs window.SETU_UI_BASE (set by the SetuCRM layout). */
(function () {
    'use strict';
    const base = window.SETU_UI_BASE || '';
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const get = (u) => fetch(base + u, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.error || d.message || 'Request failed'); return d; });
    const post = (u, body) => fetch(base + u, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(body || {}),
    }).then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.error || d.message || 'Request failed'); return d; });
    const toast = (msg, icon) => { if (window.Swal) Swal.fire({ toast: true, position: 'bottom-end', icon: icon || 'success', title: msg, timer: 2600, showConfirmButton: false }); };
    const md = (t) => esc(t).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/^#{1,4} (.+)$/gm, '<b>$1</b>').replace(/(^|\n)\s*[-•*] (.+)/g, '$1<li>$2</li>').replace(/<\/li>\n(?=<li>)/g, '</li>').replace(/((?:<li>.*?<\/li>)+)/g, '<ul>$1</ul>')
        .replace(/(^|\n)(\d+)\. (.+)/g, '$1<div class="pro-ol"><b>$2.</b> $3</div>').replace(/#(\d{1,7})\b/g, '<a href="' + base + '/pipelines?lead_id=$1" class="pro-leadref">#$1</a>').replace(/\n/g, '<br>');
    const SPARK = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3z" fill="currentColor"/><path d="M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15z" fill="currentColor" opacity=".6"/></svg>';
    const FIND = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="10" cy="8" r="4" stroke="currentColor" stroke-width="2"/><path d="M3 20c0-3.3 3.1-6 7-6 1 0 2 .2 2.8.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="17.5" cy="16.5" r="3" stroke="currentColor" stroke-width="2"/><path d="M20 19l2 2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
    // what this person's role allows (window.SETU_PERMS is printed by the layout); unknown = allowed, the server checks again
    const can = (p) => !window.SETU_PERMS || window.SETU_PERMS[p] !== false;
    const currentLead = () => (document.body.classList.contains('lead-panel-open') && window._currentLeadId) ? Number(window._currentLeadId) : null;

    /* ============================================================ header buttons */
    function headerButtons() {
        const end = document.querySelector('.app-header .app-header-end');
        if (!end || end.querySelector('.pro-tools')) return;
        if (!can('lead_duplicates.find') && !can('ai.use')) return;
        const box = document.createElement('div');
        box.className = 'pro-tools';
        box.innerHTML = (can('lead_duplicates.find') ? `<button type="button" class="pro-find-btn" title="Find a lead in the whole company (duplicate check)">${FIND}<span>Find lead</span></button>` : '')
            + (can('ai.use') ? `<button type="button" class="pro-ai-btn" title="Ask Setu AI">${SPARK}<span>AI</span></button>` : '');
        end.insertBefore(box, end.firstChild);
        const fb = box.querySelector('.pro-find-btn'); if (fb) fb.addEventListener('click', () => openLookup(''));
        const ab = box.querySelector('.pro-ai-btn'); if (ab) ab.addEventListener('click', () => toggleAi());
    }

    /* ================================================================= lookup */
    let lookupEl = null;
    function openLookup(q) {
        if (!lookupEl) {
            lookupEl = document.createElement('div');
            lookupEl.className = 'pro-lookup';
            lookupEl.setAttribute('role', 'dialog');
            lookupEl.setAttribute('aria-label', 'Find a lead');
            lookupEl.innerHTML = `<div class="pro-lookup-in">
                <div class="pro-lookup-head"><h4>Find a lead</h4><button type="button" class="btn-close" data-close aria-label="Close"></button></div>
                <p class="pro-muted">Search the whole company by mobile number, email or name. You see whose lead it is and its stage; ask for it if it should be yours.</p>
                <div class="pro-lookup-search">${FIND}<input type="search" placeholder="Mobile number, email or name" aria-label="Mobile number, email or name" autocomplete="off"></div>
                <div class="pro-lookup-results" aria-live="polite"></div>
                <div class="pro-lookup-requests"></div></div>`;
            document.body.appendChild(lookupEl);
            lookupEl.addEventListener('click', (e) => { if (e.target === lookupEl || e.target.closest('[data-close]')) closeLookup(); });
            let t;
            lookupEl.querySelector('input').addEventListener('input', (e) => { clearTimeout(t); t = setTimeout(() => runLookup(e.target.value), 280); });
            lookupEl.addEventListener('click', onLookupClick);
        }
        lookupEl.hidden = false;
        document.body.classList.add('pro-overlay-open');
        const inp = lookupEl.querySelector('input');
        inp.value = q || '';
        setTimeout(() => inp.focus(), 30);
        runLookup(inp.value);
    }
    function closeLookup() { if (lookupEl) lookupEl.hidden = true; document.body.classList.remove('pro-overlay-open'); }
    async function runLookup(q) {
        const box = lookupEl.querySelector('.pro-lookup-results');
        q = (q || '').trim();
        let d;
        try { d = await get('/pro/lookup?q=' + encodeURIComponent(q)); } catch (e) { box.innerHTML = `<div class="pro-empty">${esc(e.message)}</div>`; return; }
        if (q.length < 3) box.innerHTML = '<div class="pro-empty">Type at least 3 characters.</div>';
        else box.innerHTML = d.results.length ? d.results.map(resultCard).join('') : '<div class="pro-empty pro-ok"><b>No lead found.</b> This contact is new for the company — you can add it.</div>';
        const req = lookupEl.querySelector('.pro-lookup-requests');
        req.innerHTML = d.requests && d.requests.length ? '<h5>Requests waiting for your answer</h5>' + d.requests.map((r) => `<div class="pro-req" data-req="${r.id}">
            <div><b>${esc(r.requester)}</b> asks for <a href="${esc(r.url)}">${esc(r.lead)}</a> <span class="pro-muted">(owner ${esc(r.owner)}, ${esc(r.when)})</span>${r.reason ? `<div class="pro-muted">“${esc(r.reason)}”</div>` : ''}</div>
            <div class="pro-req-btns"><button class="btn btn-sm btn-primary" data-decide="approve">Give lead</button><button class="btn btn-sm btn-light border" data-decide="decline">Keep</button></div></div>`).join('') : '';
    }
    function resultCard(r) {
        const owner = r.mine ? '<span class="pro-pill is-mine">Your lead</span>' : `<span class="pro-pill">${esc(r.owner)}</span>`;
        const act = r.can_open ? `<a class="btn btn-sm btn-primary" href="${esc(r.url)}">Open</a>`
            : r.requested ? '<span class="pro-muted">Request sent</span>'
            : `<button class="btn btn-sm btn-outline-primary" data-request="${r.id}">Request this lead</button>`;
        return `<div class="pro-res ${r.status !== 'open' ? 'is-closed' : ''}">
            <div class="pro-res-main"><div class="pro-res-title">${esc(r.title)} ${owner}</div>
            <div class="pro-muted">${esc(r.phone || '')}${r.contact && r.contact !== r.title ? ' · ' + esc(r.contact) : ''}</div>
            <div class="pro-res-meta"><span>${esc(r.pipeline || '')} › <b>${esc(r.stage || '')}</b></span><span>${esc(r.status)}</span><span>added ${esc(r.created)}</span>${r.last_activity ? `<span>last activity ${esc(r.last_activity)}</span>` : ''}</div></div>
            <div class="pro-res-act">${act}</div></div>`;
    }
    async function onLookupClick(e) {
        const rq = e.target.closest('[data-request]');
        if (rq) {
            const r = window.Swal ? await Swal.fire({ title: 'Request this lead?', input: 'text', inputLabel: 'Why should it be yours? (optional)', inputPlaceholder: 'e.g. customer called me directly',
                showCancelButton: true, confirmButtonText: 'Send request' }) : { isConfirmed: true, value: '' };
            if (!r.isConfirmed) return;
            try { const d = await post('/pro/leads/' + rq.dataset.request + '/request', { reason: r.value || '' }); toast(d.message); runLookup(lookupEl.querySelector('input').value); } catch (err) { toast(err.message, 'error'); }
            return;
        }
        const dc = e.target.closest('[data-decide]');
        if (dc) {
            try { await post('/pro/requests/' + dc.closest('[data-req]').dataset.req + '/decide', { decision: dc.dataset.decide }); toast(dc.dataset.decide === 'approve' ? 'Lead moved' : 'Request declined'); runLookup(lookupEl.querySelector('input').value); } catch (err) { toast(err.message, 'error'); }
        }
    }

    /* ============================================== duplicate warning on number fields */
    let dupTimer = null, dupBox = null;
    document.addEventListener('input', (e) => {
        const el = e.target;
        if (!el.matches || !el.matches('input') || el.closest('.pro-lookup, .pro-ai, .sx-panel, #pipelinePageHead, .ch, .pro-page')) return;
        const id = ((el.name || '') + ' ' + (el.id || '') + ' ' + (el.placeholder || '') + ' ' + (el.type || '')).toLowerCase();
        if (!/phone|mobile|whatsapp|contact_no|tel/.test(id)) return;
        clearTimeout(dupTimer);
        const digits = el.value.replace(/\D/g, '');
        if (digits.length < 10) { hideDup(); return; }
        if (!can('lead_duplicates.find')) return;
        dupTimer = setTimeout(async () => {
            let d; try { d = await get('/pro/lookup?q=' + encodeURIComponent(digits)); } catch (err) { return; }
            const open = currentLead();
            const hits = (d.results || []).filter((r) => r.id !== open);
            if (!hits.length) { hideDup(); return; }
            showDup(el, hits);
        }, 450);
    });
    function showDup(el, hits) {
        if (!dupBox) { dupBox = document.createElement('div'); dupBox.className = 'pro-dup'; document.body.appendChild(dupBox); dupBox.addEventListener('click', onDupClick); }
        const h = hits[0];
        dupBox.innerHTML = `<button type="button" class="btn-close" data-x aria-label="Close"></button><b>${h.mine ? 'You already have this number' : 'This number is already a lead'}</b>
            <div>${esc(h.title)} — ${h.mine ? 'your lead' : 'owner <b>' + esc(h.owner) + '</b>'}, ${esc(h.pipeline || '')} › ${esc(h.stage || '')}${hits.length > 1 ? ` (+${hits.length - 1} more)` : ''}</div>
            <div class="pro-dup-btns">${h.can_open ? `<a class="btn btn-sm btn-primary" href="${esc(h.url)}">Open that lead</a>` : `<button class="btn btn-sm btn-primary" data-find="${esc(h.phone)}">See details</button>`}
            <span class="pro-muted">Adding it again makes a duplicate.</span></div>`;
        const z = parseFloat(getComputedStyle(document.documentElement).zoom) || 1;
        const r = el.getBoundingClientRect();
        dupBox.style.left = Math.max(8, Math.min(r.left / z, innerWidth / z - 340)) + 'px';
        dupBox.style.top = (r.bottom / z + 6) + 'px';
        dupBox.hidden = false;
        dupBox.dataset.q = el.value.replace(/\D/g, '');
    }
    function hideDup() { if (dupBox) dupBox.hidden = true; }
    function onDupClick(e) {
        if (e.target.closest('[data-x]')) hideDup();
        if (e.target.closest('[data-find]')) { openLookup(dupBox.dataset.q); hideDup(); }
    }

    /* ============================================================== AI panel */
    let aiEl = null, aiLead = null, aiStatus = null, aiReadOnly = false;
    const READONLY_PILL = '<span class="pro-pill is-warm" data-ai-off title="AI is switched off for this lead: Setu AI reads and summarises it, but suggests no actions and writes no messages for the customer.">AI off · read-only</span>';
    async function toggleAi(force, leadId, ask) {
        if (!aiEl) buildAi();
        const show = force !== undefined ? force : aiEl.hidden;
        aiEl.hidden = !show;
        document.body.classList.toggle('pro-ai-open', show);
        if (!show) return;
        if (!aiStatus) { try { aiStatus = await get('/pro/ai/status'); } catch (e) { aiStatus = { ready: false, why: e.message }; } }
        setAiLead(leadId !== undefined ? leadId : currentLead());
        if (ask) sendAi(ask);
        else aiEl.querySelector('textarea').focus();
    }
    function buildAi() {
        aiEl = document.createElement('aside');
        aiEl.className = 'pro-ai';
        aiEl.hidden = true;
        aiEl.setAttribute('aria-label', 'Setu AI assistant');
        aiEl.innerHTML = `<div class="pro-ai-head"><span class="pro-ai-logo">${SPARK}</span><div><b>Setu AI</b><small>Reads your leads, timelines and tasks</small></div>
            <button type="button" class="pro-ai-clear" title="Start a new conversation">New chat</button><button type="button" class="btn-close" data-close aria-label="Close"></button></div>
            <div class="pro-ai-ctx"></div>
            <div class="pro-ai-msgs" aria-live="polite"></div>
            <div class="pro-ai-quick"></div>
            <form class="pro-ai-form"><textarea rows="2" placeholder="Ask anything about your leads… (Enter to send)" aria-label="Message to Setu AI"></textarea><button class="btn btn-primary btn-sm" aria-label="Send">${SPARK}</button></form>`;
        document.body.appendChild(aiEl);
        aiEl.querySelector('[data-close]').addEventListener('click', () => toggleAi(false));
        aiEl.querySelector('.pro-ai-clear').addEventListener('click', async () => { await post('/pro/ai/clear', { lead_id: aiLead }).catch(() => {}); aiEl.querySelector('.pro-ai-msgs').innerHTML = ''; intro(); });
        const ta = aiEl.querySelector('textarea');
        ta.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); aiEl.querySelector('form').requestSubmit(); } });
        aiEl.querySelector('form').addEventListener('submit', (e) => { e.preventDefault(); const q = ta.value.trim(); if (q) { ta.value = ''; sendAi(q); } });
        aiEl.addEventListener('click', onAiClick);
    }
    async function setAiLead(id) {
        aiLead = id || null;
        const ctx = aiEl.querySelector('.pro-ai-ctx');
        const title = aiLead ? ((document.querySelector('#leadPaneHeader .lead-title-input') || {}).value || 'Lead #' + aiLead) : null;
        // The lead panel's AI switch: off = Setu AI only reads, summarises and answers for this lead.
        const sw = document.getElementById('leadAiToggle');
        aiReadOnly = !!aiLead && !!sw && sw.style.display !== 'none' && !sw.classList.contains('is-on');
        ctx.innerHTML = aiLead ? `<span class="pro-pill is-mine">About: ${esc(title)}</span>${aiReadOnly ? READONLY_PILL : ''}<button type="button" data-ctx-off>Ask about everything instead</button>` : '<span class="pro-pill">All my leads</span>';
        const quick = aiLead
            ? (aiReadOnly ? ['Summarise this lead', 'What does the customer need?', 'What was said on the last call?'] : ['Summarise this lead', 'Suggest my next WhatsApp reply', 'What should I do next?', 'What does the customer need?'])
            : ['Which leads should I call today?', 'Who is waiting for my reply?', 'Show leads not contacted for days', aiStatus && aiStatus.manager ? 'How is my team doing this week?' : 'How am I doing this week?'];
        aiEl.querySelector('.pro-ai-quick').innerHTML = quick.map((q) => `<button type="button" data-q="${esc(q)}">${esc(q)}</button>`).join('');
        const box = aiEl.querySelector('.pro-ai-msgs');
        box.innerHTML = '';
        if (!aiStatus.ready) { box.innerHTML = `<div class="pro-ai-warn"><b>AI is not connected yet.</b><br>${esc(aiStatus.why || '')}${aiStatus.can_manage ? `<br><a class="btn btn-sm btn-primary mt-2" href="${base}/pro/ai-connector">Connect AI now</a>` : '<br>Ask your admin to connect it.'}</div>`; return; }
        try {
            const h = await get('/pro/ai/history' + (aiLead ? '?lead_id=' + aiLead : ''));
            h.messages.forEach((m) => addMsg(m.role, m.content, m.actions));
        } catch (e) { /* new conversation */ }
        if (!box.children.length) intro();
    }
    function intro() {
        addMsg('assistant', aiLead ? (aiReadOnly ? 'I have read this lead\'s whole timeline. AI is switched off for it, so I can summarise it and answer questions, but I will not suggest actions or write messages for the customer.'
            : 'I have read this lead\'s whole timeline. Ask me for a summary, the next step, or a reply to the customer.')
            : 'Hi! I can find leads to call, check who is waiting for a reply, draft WhatsApp messages and give sales advice. What do you need?');
    }
    function addMsg(role, text, actions) {
        const box = aiEl.querySelector('.pro-ai-msgs');
        const el = document.createElement('div');
        el.className = 'pro-ai-msg ' + role;
        el.innerHTML = role === 'assistant' ? md(text) : esc(text);
        (actions || []).forEach((a) => { el.insertAdjacentHTML('beforeend', actionCard(a)); });
        box.appendChild(el);
        box.scrollTop = box.scrollHeight;
        return el;
    }
    function actionCard(a) {
        const data = esc(JSON.stringify(a));
        const lead = `<a href="${base}/pipelines?lead_id=${a.lead_id}">${esc(a.lead_title || '#' + a.lead_id)}</a>`;
        if (a.type === 'whatsapp_draft') {
            return `<div class="pro-act" data-act="${data}"><div class="pro-act-k">WhatsApp draft for ${lead}</div><div class="pro-act-text">${esc(a.text)}</div>
                <div class="pro-act-btns"><button type="button" data-copy>Copy</button><button type="button" data-fill>Put in WhatsApp box</button></div></div>`;
        }
        const label = { create_task: `Add task: <b>${esc(a.title)}</b> · ${esc(a.due)}`, move_stage: `Move to <b>${esc(a.stage_name)}</b>${a.reason ? ' — ' + esc(a.reason) : ''}`,
            add_note: `Add note: ${esc(a.text)}`, open_lead: 'Open the lead' }[a.type] || esc(a.type);
        const btn = a.type === 'open_lead' ? `<a class="pro-act-go" href="${base}/pipelines?lead_id=${a.lead_id}">Open</a>` : '<button type="button" data-do>Do it</button>';
        return `<div class="pro-act" data-act="${data}"><div class="pro-act-k">${lead}</div><div class="pro-act-text">${label}</div><div class="pro-act-btns">${btn}</div></div>`;
    }
    async function sendAi(q) {
        if (!aiStatus || !aiStatus.ready) { toast('AI is not connected yet', 'info'); return; }
        addMsg('user', q);
        const wait = addMsg('assistant', '');
        wait.classList.add('is-wait');
        wait.innerHTML = '<span class="pro-dots"><i></i><i></i><i></i></span> Reading your CRM…';
        try {
            const d = await post('/pro/ai/ask', { q, lead_id: aiLead });
            wait.remove();
            if (d.read_only && !aiEl.querySelector('[data-ai-off]')) {   // opened from somewhere without the lead panel's switch
                aiReadOnly = true;
                const ctx = aiEl.querySelector('.pro-ai-ctx .pro-pill');
                if (ctx) ctx.insertAdjacentHTML('afterend', READONLY_PILL);
            }
            addMsg('assistant', d.reply, d.actions);
        } catch (e) {
            wait.classList.remove('is-wait');
            wait.innerHTML = `<span class="pro-ai-err">${esc(e.message)}</span>`;
        }
    }
    async function onAiClick(e) {
        const q = e.target.closest('[data-q]');
        if (q) { sendAi(q.dataset.q); return; }
        if (e.target.closest('[data-ctx-off]')) { setAiLead(null); return; }
        const card = e.target.closest('.pro-act');
        if (!card) return;
        const a = JSON.parse(card.dataset.act);
        if (e.target.closest('[data-copy]')) { navigator.clipboard.writeText(a.text).then(() => toast('Copied')); return; }
        if (e.target.closest('[data-fill]')) { fillWhatsApp(a.text, a.lead_id); return; }
        const b = e.target.closest('[data-do]');
        if (b) {
            b.disabled = true;
            try { const d = await post('/pro/ai/action', { action: a }); b.outerHTML = `<span class="pro-done">✓ ${esc(d.message)}</span>`; refreshLeadPanel(); } catch (err) { b.disabled = false; toast(err.message, 'error'); }
        }
    }
    /* Put text into the WhatsApp message box that is open (inbox, lead WA tab or lead composer). Never sends. */
    function fillWhatsApp(text, leadId) {
        const boxes = [...document.querySelectorAll('#chText, #leadRightPane textarea, .wl-compose textarea, .lm-composer textarea')].filter((t) => t.offsetParent !== null);
        const t = boxes[0];
        if (!t) {
            if (leadId && String(leadId) !== String(currentLead())) { navigator.clipboard.writeText(text).catch(() => {}); toast('Copied. Open the lead\'s WhatsApp tab and paste.', 'info'); return; }
            if (typeof window.switchRightTab === 'function') window.switchRightTab('walite');
            setTimeout(() => fillWhatsApp(text, null), 700);
            return;
        }
        t.value = text; t.dispatchEvent(new Event('input', { bubbles: true })); t.focus();
        toast('Put in the message box — check it and press Send');
    }
    function refreshLeadPanel() {
        const id = currentLead();
        if (id && typeof window.loadActivityFeed === 'function') window.loadActivityFeed(id);
    }
    window.SetuPro = { openLookup, toggleAi, fillWhatsApp, ask: (q, leadId) => toggleAi(true, leadId, q) };

    /* ======================================== lead panel: Ask AI + suggest reply */
    function leadButtons() {
        const head = document.getElementById('leadPaneHeader');
        if (!head || head.querySelector('.pro-lead-ai') || !can('ai.use')) return;
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'pro-lead-ai'; b.innerHTML = SPARK + ' Ask AI'; b.title = 'Ask Setu AI about this lead';
        b.addEventListener('click', () => toggleAi(true, currentLead()));
        const title = head.querySelector('.lead-title-input');
        (title && title.parentElement ? title.parentElement : head).appendChild(b);
    }

    /* ====================================================== calls in the timeline */
    const callSource = (function () {
        let calls = [], leadFor = null;
        async function load(leadId, rerender) {
            leadFor = leadId;
            try { const d = await get('/pro/leads/' + leadId + '/calls'); if (leadFor !== leadId) return; calls = d.calls || []; } catch (e) { calls = []; }
            if (typeof rerender === 'function') rerender();
        }
        function items() { return calls.map((c) => ({ type: 'pro_call', date: new Date(c.time), data: c })); }
        function dur(s) { s = +s || 0; return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); }
        function render(c) {
            const tm = new Date(c.time).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            const icon = c.status === 'missed' ? '↙︎' : (c.direction === 'in' ? '↙︎' : '↗︎');
            const head = `<div class="pro-call-head"><span class="pro-call-ic ${c.status === 'missed' ? 'is-missed' : ''}">${icon}</span>
                <b>${c.direction === 'in' ? 'Incoming' : 'Outgoing'} call</b><span>${esc(c.user)}</span><span>·</span><span>${c.status === 'answered' ? dur(c.duration) : esc(c.status)}</span><span>·</span><span>${tm}</span>
                ${c.is_test ? '<span class="pro-pill">Test</span>' : ''}${c.interest ? `<span class="pro-pill is-${esc(c.interest)}">${esc(c.interest)}</span>` : ''}</div>`;
            const audio = c.recording ? `<audio controls preload="none" src="${esc(c.recording)}"></audio>` : '';
            let ai = '';
            if (c.summary) {
                ai = `<div class="pro-call-sum"><div class="pro-call-k">${SPARK} AI summary</div>${esc(c.summary)}`
                    + (c.requirements && c.requirements.length ? `<div class="pro-call-req">${c.requirements.map((r) => `<span>${esc(r)}</span>`).join('')}</div>` : '')
                    + (c.question ? `<div class="pro-call-q">${esc(c.question)}</div>` : '')
                    + (c.actions || []).map((a, i) => {
                        const done = (c.done_actions || {})[i];
                        const label = { create_task: `Add task: <b>${esc(a.title)}</b> · ${esc(a.due)}`, move_stage: `Move to <b>${esc(a.stage_name)}</b>`, whatsapp_draft: `WhatsApp: “${esc(a.text)}”`, add_note: 'Add note' }[a.type] || esc(a.type);
                        const btns = done ? `<span class="pro-done">${done === 'done' ? '✓ Done' : 'Dismissed'}</span>`
                            : a.type === 'whatsapp_draft' ? `<button type="button" data-call-fill="${c.id}" data-i="${i}">Put in WhatsApp box</button><button type="button" data-call-act="${c.id}" data-i="${i}" data-dismiss="1">Dismiss</button>`
                            : `<button type="button" data-call-act="${c.id}" data-i="${i}">Yes, do it</button><button type="button" data-call-act="${c.id}" data-i="${i}" data-dismiss="1">No</button>`;
                        return `<div class="pro-call-act"><span>${label}</span><span class="pro-call-btns">${btns}</span></div>`;
                    }).join('')
                    + (c.transcript ? `<details><summary>Transcript</summary><div class="pro-call-tr">${esc(c.transcript)}</div></details>` : '') + '</div>';
            } else if (c.ai_status === 'pending') ai = '<div class="pro-call-sum pro-muted">AI is listening to this call… the summary appears in a minute.</div>';
            else if (c.ai_status === 'off' || c.ai_status === 'failed') ai = `<div class="pro-call-sum pro-muted">${esc(c.ai_error || 'No summary.')} <button type="button" data-call-again="${c.id}">Try again</button></div>`;
            return `<div class="pro-call" data-call="${c.id}">${head}${audio}${ai}</div>`;
        }
        document.addEventListener('click', async (e) => {
            const f = e.target.closest('[data-call-fill]');
            if (f) { const c = calls.find((x) => String(x.id) === f.dataset.callFill); if (c) fillWhatsApp(c.actions[+f.dataset.i].text, null); return; }
            const b = e.target.closest('[data-call-act]');
            if (b) {
                b.disabled = true;
                try { const d = await post('/pro/calls/' + b.dataset.callAct + '/action', { index: +b.dataset.i, dismiss: !!b.dataset.dismiss }); toast(d.message); refreshLeadPanel(); } catch (err) { b.disabled = false; toast(err.message, 'error'); }
                return;
            }
            const g = e.target.closest('[data-call-again]');
            if (g) { g.disabled = true; g.textContent = 'Working…'; try { await post('/pro/calls/' + g.dataset.callAgain + '/reanalyse'); } catch (err) { toast(err.message, 'error'); } refreshLeadPanel(); }
        });
        return { type: 'pro_call', load, items, render };
    })();
    window.SetuTimelineSources = window.SetuTimelineSources || [];
    window.SetuTimelineSources.push(callSource);

    /* ============================================================== board badges */
    let flagT = null;
    async function boardFlags() {
        const cards = [...document.querySelectorAll('.lead-mini-card[data-lead-id]')].filter((c) => !c.dataset.proFlag);
        if (!cards.length) return;
        cards.forEach((c) => { c.dataset.proFlag = '1'; });
        let d;
        try { d = await get('/pro/board-flags?ids=' + cards.map((c) => c.dataset.leadId).join(',')); } catch (e) { return; }
        cards.forEach((c) => {
            const f = d.flags[c.dataset.leadId];
            if (!f) return;
            c.querySelectorAll('.pro-badges').forEach((x) => x.remove());
            const parts = [];
            if (f.quiet) parts.push(`<span class="pro-quiet" title="No calls, messages or notes for ${f.quiet} days">${f.quiet}d quiet</span>`);
            if (f.others.length) parts.push(`<span class="pro-also" title="Also in contact with ${esc(f.others.join(', '))} (duplicate control)">Also: ${esc(f.others.join(', '))}</span>`);
            if (f.last) {
                const who = f.last.who ? ` · ${esc(f.last.who)}` : '';
                parts.push(`<span class="pro-last" title="Last action${who ? ' by ' + esc(f.last.who) : ''}, ${esc(new Date(f.last.at).toLocaleString())}:\n${esc(f.last.text)}"><i class="fi fi-rr-time-past"></i><b>${esc(f.last.text)}</b><em>${esc(f.last.ago)}</em></span>`);
            }
            if (parts.length) {
                const foot = c.querySelector('.lmc-footer');
                const el = document.createElement('div');
                el.className = 'pro-badges'; el.innerHTML = parts.join('');
                foot ? foot.parentElement.insertBefore(el, foot) : c.appendChild(el);
            }
        });
    }

    /* ==================================================================== boot */
    function boot() {
        headerButtons();
        const board = document.querySelector('.kanban-board-scroll, .kanban-board');
        if (board) {
            boardFlags();
            new MutationObserver(() => { clearTimeout(flagT); flagT = setTimeout(boardFlags, 250); }).observe(board, { childList: true, subtree: true });
        }
        setInterval(() => { if (document.body.classList.contains('lead-panel-open')) leadButtons(); if (aiEl && !aiEl.hidden && aiLead && !currentLead()) { /* lead closed */ } }, 900);
        // Notification links: /pro/lookup?q=… opens Find lead on that page
        const m = location.pathname.match(/\/pro\/lookup$/);
        if (m) openLookup(new URLSearchParams(location.search).get('q') || '');
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') { if (lookupEl && !lookupEl.hidden) closeLookup(); else if (aiEl && !aiEl.hidden) toggleAi(false); hideDup(); }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
