/* SetuCRM v5: shared leads on the board and in the lead panel, WhatsApp group messages in the lead timeline. */
(function () {
    'use strict';
    const base = window.SETU_UI_BASE || '';
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const call = (method, u, body) => fetch(base + u, {
        method, credentials: 'same-origin',
        headers: Object.assign({ Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body ? { 'Content-Type': 'application/json' } : {}),
        body: body ? JSON.stringify(body) : undefined,
    }).then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.message || d.error || 'Request failed'); return d; });
    const get = (u) => call('GET', u);
    const toast = (m, icon) => { if (window.Swal) Swal.fire({ toast: true, position: 'bottom-end', icon: icon || 'success', title: m, timer: 2800, showConfirmButton: false }); };
    const can = (p) => !window.SETU_PERMS || window.SETU_PERMS[p] !== false;
    const currentLead = () => (document.body.classList.contains('lead-panel-open') && window._currentLeadId) ? Number(window._currentLeadId) : null;
    const initials = (s) => String(s || '?').trim().split(/\s+/).slice(0, 2).map((w) => w[0] || '').join('').toUpperCase();
    const GROUP = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="9" cy="8" r="3.2" stroke="currentColor" stroke-width="2"/><path d="M3 19c.6-3 3-5 6-5s5.4 2 6 5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="17" cy="9" r="2.4" stroke="currentColor" stroke-width="2"/><path d="M16.5 14.2c2.3.3 4 2 4.5 4.8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';

    /* ============================================ board: "Shared" pill on cards */
    let flagT = null;
    async function boardFlags() {
        const cards = [...document.querySelectorAll('.lead-mini-card[data-lead-id]')].filter((c) => !c.dataset.sgFlag);
        if (!cards.length) return;
        cards.forEach((c) => { c.dataset.sgFlag = '1'; });
        let d;
        try { d = await get('/shares/flags?ids=' + [...new Set(cards.map((c) => c.dataset.leadId))].join(',')); } catch (e) { return; }
        cards.forEach((c) => {
            const f = d.flags[c.dataset.leadId];
            if (!f || c.dataset.shareId || c.querySelector('.sg-shared-pill')) return;   // shared copies already carry their pill
            const pill = document.createElement('span');
            pill.className = 'sg-shared-pill is-owner';
            pill.textContent = f.group != null ? 'Group' + (f.group ? ' · ' + f.group : '') : 'Shared · ' + f.count;
            pill.title = (f.group != null ? 'WhatsApp group with ' + f.group + ' members. ' : '') + (f.count ? 'Shared with ' + f.names.join(', ') : '');
            if (f.group != null) pill.classList.add('is-group');
            const slot = c.querySelector('.lmc-lead-title > span:last-child') || c.querySelector('.lmc-lead-title');
            if (slot) slot.prepend(pill);
        });
    }

    /* =================================== lead panel: Shared chip and its sheet */
    let info = null, infoFor = null, pop = null;
    async function loadInfo(leadId) {
        infoFor = leadId;
        try { const d = await get('/shares/lead/' + leadId); if (infoFor !== leadId) return; info = d; } catch (e) { info = null; }
        chip();
    }
    function chip() {
        const head = document.getElementById('leadPaneHeader');
        if (!head) return;
        let c = head.querySelector('.sg-lead-chip');
        const show = info && (info.shared || info.groups.length || info.can_share);
        if (!show) { if (c) c.remove(); return; }
        if (!c) {
            c = document.createElement('button');
            c.type = 'button'; c.className = 'sg-lead-chip';
            c.addEventListener('click', (e) => { e.stopPropagation(); togglePop(); });
            const title = head.querySelector('.lead-title-input');
            (title && title.parentElement ? title.parentElement : head).appendChild(c);
        }
        const n = info.people.length;
        c.classList.toggle('is-shared', info.shared);
        c.innerHTML = GROUP + (info.shared_only ? ' Shared with you' : info.shared ? ' Shared · ' + n : (info.groups.length ? ' Group' : ' Share'));
        c.title = info.shared_only ? 'This lead is ' + (info.owner ? info.owner + '\'s' : 'someone else\'s') + '. You see it in ' + (info.mine ? info.mine.stage + ' (' + info.mine.pipeline + ')' : 'your pipeline') + '.'
            : info.shared ? 'Shared with ' + info.people.map((p) => p.name).join(', ') : 'Share this lead with a colleague';
        let note = head.querySelector('.sg-lead-note');
        if (info.shared_only && !info.can_edit) {
            if (!note) { note = document.createElement('div'); note.className = 'sg-lead-note'; head.appendChild(note); }
            note.textContent = 'Shared lead — ' + (info.owner || 'the owner') + ' changes its fields and stage. You can add notes, tasks, calls and messages, and move it in your own pipeline.';
        } else if (note) note.remove();
    }
    function togglePop(force) {
        const on = force !== undefined ? force : !(pop && !pop.hidden);
        if (!pop) {
            pop = document.createElement('div');
            pop.className = 'sg-pop'; pop.hidden = true; pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', 'Shared lead');
            document.body.appendChild(pop);
            pop.addEventListener('click', onPop);
            pop.addEventListener('change', onPopChange);
            document.addEventListener('click', (e) => { if (pop && !pop.hidden && !pop.contains(e.target) && !e.target.closest('.sg-lead-chip')) togglePop(false); });
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && pop && !pop.hidden) togglePop(false); });
        }
        if (!on || !info) { pop.hidden = true; return; }
        const c = document.querySelector('#leadPaneHeader .sg-lead-chip');
        const r = c ? c.getBoundingClientRect() : { left: 200, bottom: 120 };
        pop.style.top = Math.round(r.bottom + 6) + 'px';
        pop.style.left = Math.round(Math.max(12, Math.min(r.left, window.innerWidth - 392))) + 'px';
        pop.innerHTML = renderPop();
        pop.hidden = false;
    }
    function renderPop() {
        const i = info;
        let h = `<div class="sg-pop-head"><b>${i.shared ? 'Shared lead' : 'Share this lead'}</b><button type="button" class="btn-close" data-x aria-label="Close"></button></div>`;
        h += `<div class="sg-pop-sec"><div class="sg-kv"><span>Owner</span><b>${esc(i.owner || 'Nobody')}${i.is_owner ? ' (you)' : ''}</b></div>`;
        if (i.mine) {
            h += `<label class="sg-kv" for="sgMyStage"><span>Your place</span><select id="sgMyStage" class="form-select form-select-sm" data-share="${i.mine.id}">${i.stages.map((s) => `<option value="${s.id}" ${s.id === i.mine.stage_id ? 'selected' : ''}>${esc(s.name)}</option>`).join('')}</select></label>
                <div class="sg-muted">In ${esc(i.mine.pipeline)}. Moving it here does not change the owner's stage.</div>`;
        }
        h += '</div>';
        if (i.people.length) {
            h += `<div class="sg-pop-sec"><h6>Shared with</h6>${i.people.map((p) => `<div class="sg-person"><span class="sg-av-s">${esc(initials(p.name))}</span><span class="sg-person-main"><b>${esc(p.name)}</b><small>${esc(p.stage || '—')}${p.pipeline ? ' · ' + esc(p.pipeline) : ''}${p.source === 'group' ? ' · from the WhatsApp group' : ''}</small></span>
                ${(i.can_share || (i.mine && i.mine.id === p.id)) ? `<button type="button" class="sg-x" data-unshare="${p.id}" title="${i.mine && i.mine.id === p.id ? 'Remove from my pipeline' : 'Stop sharing'}" aria-label="Stop sharing with ${esc(p.name)}">✕</button>` : ''}</div>`).join('')}</div>`;
        }
        if (i.can_share && i.colleagues && i.colleagues.length && can('lead_shares.manage')) {
            h += `<div class="sg-pop-sec"><h6>Share with a colleague</h6><div class="sg-row"><select class="form-select form-select-sm" id="sgShareWho"><option value="">Choose…</option>${i.colleagues.map((u) => `<option value="${u.id}">${esc(u.name)}</option>`).join('')}</select><button type="button" class="btn btn-sm btn-primary" data-share-add>Share</button></div>
                <div class="sg-muted">They see it in a stage of their own pipeline and get a notification.</div></div>`;
        }
        i.groups.forEach((g) => {
            h += `<div class="sg-pop-sec"><h6>${GROUP} WhatsApp group · ${esc(g.subject)}${g.can_open ? ` <a href="${base}/walite/groups?group=${g.id}">Open</a>` : ''}</h6>
                <div class="sg-members-s">${g.members.map((m) => `<span class="sg-mem" title="${esc(m.name)}${m.phone ? ' +' + esc(m.phone) : ''}"><span class="sg-av-s ${m.user ? 'is-team' : m.lead_id ? 'is-lead' : ''}">${esc(initials(m.name))}</span>${esc(m.name)}${m.user ? ' <small>team</small>' : m.lead_id ? ' <small>lead</small>' : ''}${m.admin ? ' <small>admin</small>' : ''}</span>`).join('') || '<span class="sg-muted">Members appear after the next sync.</span>'}</div></div>`;
        });
        return h;
    }
    async function onPop(e) {
        if (e.target.closest('[data-x]')) { togglePop(false); return; }
        const un = e.target.closest('[data-unshare]');
        const add = e.target.closest('[data-share-add]');
        try {
            if (un) { const r = await call('DELETE', '/shares/' + un.dataset.unshare); toast(r.message); }
            else if (add) { const who = pop.querySelector('#sgShareWho').value; if (!who) return; const r = await call('POST', '/shares', { lead_id: infoFor, user_id: +who }); toast(r.message); }
            else return;
            await loadInfo(infoFor); togglePop(true);
        } catch (err) { toast(err.message, 'error'); }
    }
    async function onPopChange(e) {
        const s = e.target.closest('#sgMyStage');
        if (!s) return;
        try {
            const r = await call('POST', '/shares/' + s.dataset.share + '/stage', { stage_id: +s.value }); toast(r.message);
            const card = document.querySelector('.lead-mini-card[data-share-id="' + s.dataset.share + '"]');
            const col = document.querySelector('.kanban-col-body[data-stage-id="' + s.value + '"]');
            if (card && col) { col.prepend(card); card.dataset.stageId = s.value; }
            await loadInfo(infoFor);
        } catch (err) { toast(err.message, 'error'); }
    }

    /* ================================ group messages in the lead's timeline */
    const groupSource = (function () {
        let msgs = [], leadFor = null;
        async function load(leadId, rerender) {
            leadFor = leadId;
            try { const d = await get('/shares/lead/' + leadId + '/group-messages'); if (leadFor !== leadId) return; msgs = d.messages || []; } catch (e) { msgs = []; }
            if (msgs.length && typeof rerender === 'function') rerender();
        }
        function items() { return msgs.map((m) => ({ type: 'sg_group', date: new Date(m.time), data: m })); }
        function render(m) {
            const tm = new Date(m.time).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            return `<div class="sg-tl ${m.me ? 'is-me' : ''}"><div class="sg-tl-head"><span class="sg-tl-ic">${GROUP}</span><b>${esc(m.who)}</b><span>in</span>
                ${m.can_open ? `<a href="${base}/walite/groups?group=${m.group_id}">${esc(m.group)}</a>` : `<span>${esc(m.group)}</span>`}<span>·</span><span>${tm}</span></div>`
                + (m.reply_to ? `<div class="sg-tl-quote" style="border-left:3px solid #25d366;background:rgba(0,0,0,.05);border-radius:5px;padding:3px 7px;margin:3px 0;font-size:11.5px;"><b style="display:block;font-size:10.5px;color:#128c7e;">↩ Reply to ${esc(m.reply_to.sender || 'earlier message')}</b>${esc(m.reply_to.preview || m.reply_to.text || '')}</div>` : '')
                + `<div class="sg-tl-text">${esc(m.text)}</div></div>`;
        }
        return { type: 'sg_group', load, items, render };
    })();
    window.SetuTimelineSources = window.SetuTimelineSources || [];
    window.SetuTimelineSources.push(groupSource);

    /* ==================================================================== boot */
    function boot() {
        const board = document.querySelector('.kanban-board-scroll, .kanban-board');
        if (board) {
            boardFlags();
            new MutationObserver(() => { clearTimeout(flagT); flagT = setTimeout(boardFlags, 300); }).observe(board, { childList: true, subtree: true });
        }
        let seen = null;
        setInterval(() => {
            const id = currentLead();
            if (id !== seen) { seen = id; info = null; togglePop(false); if (id) loadInfo(id); }
            else if (id && info && !document.querySelector('#leadPaneHeader .sg-lead-chip')) chip();   // header was re-rendered
        }, 700);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
