{{--
    Kommo-style action box for the lead panel (included on the pipeline page).
    - Adds "WhatsApp" and "Email" to the Note / Reminder / Report switch under the Timeline.
    - WhatsApp: type and send through WhatsApp Lite right there.
    - Email: opens an email window over the timeline (from, to, cc, subject, templates,
      placeholders, formatting, attachments, save as template).
    - Sent emails appear in the Timeline as email cards (window.LeadMailTimeline).
--}}
<style>
    #leadRightPane { position: relative; }
    .note-type-option i { width: 16px; text-align: center; margin-right: 6px; }
    .note-type-sep { height: 1px; margin: 4px 8px; background: var(--bs-border-color); }

    /* WhatsApp mode inside the composer */
    .lm-wa { display: none; flex-direction: column; gap: 6px; }
    .lm-wa.show { display: flex; }
    .lm-wa-top { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 12px; color: var(--bs-secondary-color); }
    .lm-wa-top select { width: auto; max-width: 230px; font-size: 12px; padding: 2px 26px 2px 8px; height: 28px; }
    .lm-wa-top .lm-wa-to { font-weight: 600; color: var(--bs-body-color); }
    .lm-wa-top a { margin-left: auto; font-weight: 600; cursor: pointer; }
    .lm-wa textarea { width: 100%; border: 0; outline: 0; resize: none; background: transparent; min-height: 44px; max-height: 160px; font-size: .9rem; color: var(--bs-body-color); }
    .lm-wa-actions { display: flex; align-items: center; gap: 8px; }
    .lm-wa-send { background: #25d366; color: #fff; border: 0; border-radius: 6px; padding: 6px 16px; font-weight: 600; font-size: .82rem; }
    .lm-wa-send:disabled { opacity: .6; }
    .lm-wa-cancel { background: none; border: 0; color: var(--bs-secondary-color); font-size: .82rem; }
    .lm-wa-file { font-size: 12px; color: var(--bs-secondary-color); }
    .lm-icon-btn { background: none; border: 0; color: var(--bs-secondary-color); font-size: 1rem; padding: 2px 6px; cursor: pointer; }
    .lm-icon-btn:hover { color: var(--bs-primary); }
    .lm-wa-actions { position: relative; }
    .lm-wa-menu { position: absolute; bottom: calc(100% + 6px); right: 0; width: 320px; max-height: 320px; overflow-y: auto; z-index: 30;
        background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: 8px; box-shadow: 0 12px 32px rgba(15,42,67,.18); padding: 6px; }
    .lm-wa-menu[hidden] { display: none; }
    .lm-wa-menu input { width: 100%; margin-bottom: 6px; font-size: 12px; }
    .lm-wa-menu button.lm-wa-item { display: block; width: 100%; text-align: left; border: 0; background: none; padding: 6px 8px; border-radius: 4px; color: var(--bs-body-color); font-size: 13px; }
    .lm-wa-menu button.lm-wa-item:hover, .lm-wa-menu button.lm-wa-item:focus-visible { background: rgba(var(--bs-primary-rgb), .08); }
    .lm-wa-menu .lm-wa-item small { display: block; color: var(--bs-secondary-color); font-size: 11px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .lm-wa-menu .lm-wa-empty { padding: 8px; font-size: 12px; color: var(--bs-secondary-color); }
    .lm-note { font-size: 12px; color: var(--bs-secondary-color); }
    .lm-note.err { color: #dc3545; }

    /* Email window */
    .lm-win { position: absolute; left: 14px; right: 14px; bottom: 12px; max-height: calc(100% - 64px); z-index: 40;
        display: none; flex-direction: column; background: var(--bs-body-bg); border: 1px solid var(--bs-border-color);
        border-radius: 10px; box-shadow: 0 18px 50px rgba(15, 23, 42, .28); overflow: hidden; }
    .lm-win.show { display: flex; }
    .lm-win.min .lm-win-body, .lm-win.min .lm-win-foot { display: none; }
    .lm-win-head { display: flex; align-items: center; gap: 8px; padding: 8px 12px; background: #111e2e; color: #fff; font-size: .85rem; font-weight: 600; cursor: pointer; }
    .lm-win-head .lm-win-title { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .lm-win-head button { margin-left: auto; background: none; border: 0; color: #cbd5e1; font-size: 1rem; padding: 0 4px; }
    .lm-win-head button + button { margin-left: 0; }
    .lm-win-body { flex: 1; overflow-y: auto; display: flex; flex-direction: column; }
    .lm-row { display: flex; align-items: center; gap: 8px; padding: 6px 14px; border-bottom: 1px solid var(--bs-border-color); font-size: .82rem; }
    .lm-row > label { width: 58px; flex-shrink: 0; color: var(--bs-secondary-color); margin: 0; }
    .lm-row input, .lm-row select { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; color: var(--bs-body-color); font-size: .85rem; padding: 4px 0; }
    .lm-row select { cursor: pointer; }
    .lm-row .lm-link { font-size: .78rem; font-weight: 600; cursor: pointer; color: var(--bs-primary); white-space: nowrap; }
    .lm-tools { display: flex; align-items: center; gap: 2px; flex-wrap: wrap; padding: 4px 10px; border-bottom: 1px solid var(--bs-border-color); background: var(--bs-tertiary-bg); }
    .lm-tools button { background: none; border: 0; border-radius: 4px; padding: 3px 7px; font-size: .82rem; color: var(--bs-body-color); }
    .lm-tools button:hover { background: rgba(var(--bs-primary-rgb), .1); color: var(--bs-primary); }
    .lm-tools .lm-sep { width: 1px; height: 18px; background: var(--bs-border-color); margin: 0 4px; }
    .lm-tools select { border: 1px solid var(--bs-border-color); border-radius: 4px; background: var(--bs-body-bg); color: var(--bs-body-color); font-size: .78rem; padding: 2px 6px; max-width: 180px; }
    .lm-editor { min-height: 170px; padding: 12px 14px; outline: 0; font-size: .9rem; line-height: 1.55; color: var(--bs-body-color); overflow-wrap: anywhere; }
    .lm-editor:empty::before { content: attr(data-placeholder); color: var(--bs-secondary-color); }
    .lm-editor ul, .lm-editor ol { padding-left: 1.4rem; }
    .lm-hint { padding: 0 14px 8px; font-size: .74rem; color: var(--bs-secondary-color); }
    .lm-hint code { font-size: .74rem; color: var(--bs-primary); background: rgba(var(--bs-primary-rgb), .08); padding: 0 3px; border-radius: 3px; }
    .lm-inline { display: none; align-items: center; gap: 6px; padding: 6px 14px; background: var(--bs-tertiary-bg); border-bottom: 1px solid var(--bs-border-color); font-size: .8rem; }
    .lm-inline.show { display: flex; }
    .lm-inline input { flex: 1; min-width: 0; border: 1px solid var(--bs-border-color); border-radius: 4px; padding: 3px 8px; background: var(--bs-body-bg); color: var(--bs-body-color); }
    .lm-files { display: flex; flex-wrap: wrap; gap: 6px; padding: 0 14px 8px; }
    .lm-chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 8px; border-radius: 999px; background: var(--bs-tertiary-bg); border: 1px solid var(--bs-border-color); font-size: .75rem; }
    .lm-chip button { background: none; border: 0; padding: 0; color: var(--bs-secondary-color); line-height: 1; }
    .lm-win-foot { display: flex; align-items: center; gap: 8px; padding: 8px 120px 8px 12px; border-top: 1px solid var(--bs-border-color); } /* right space: SetuCRM's floating WhatsApp / call buttons */
    .lm-btn { border: 0; border-radius: 6px; padding: 6px 16px; font-weight: 600; font-size: .82rem; }
    .lm-btn-primary { background: var(--bs-primary); color: #fff; }
    .lm-btn-primary:disabled { opacity: .6; }
    .lm-btn-light { background: var(--bs-tertiary-bg); color: var(--bs-body-color); border: 1px solid var(--bs-border-color); }
    .lm-status { font-size: .78rem; color: var(--bs-secondary-color); margin-right: auto; }
    .lm-status.err { color: #dc3545; }
    .lm-empty-acc { padding: 18px; font-size: .85rem; }

    /* Email cards in the Timeline */
    .lm-card { margin: 6px 0 10px; border: 1px solid rgba(var(--bs-primary-rgb), .28); border-left: 3px solid var(--bs-primary); border-radius: 10px; background: var(--bs-body-bg); overflow: hidden; }
    .lm-card.failed { border-color: rgba(220, 53, 69, .4); border-left-color: #dc3545; }
    .lm-card-head { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; padding: 6px 10px; font-size: 11.5px; color: var(--bs-secondary-color); border-bottom: 1px solid var(--bs-border-color); }
    .lm-card-head .lm-card-title { font-weight: 700; color: var(--bs-primary); display: inline-flex; align-items: center; gap: 5px; }
    .lm-card-head .lm-card-act { margin-left: auto; font-weight: 600; color: var(--bs-primary); cursor: pointer; }
    .lm-card-body { padding: 8px 12px 10px; }
    .lm-card-subject { font-weight: 700; color: var(--bs-heading-color); font-size: .88rem; margin-bottom: 2px; }
    .lm-card-preview { font-size: .8rem; color: var(--bs-body-color); white-space: pre-line; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
    .lm-card-full { display: none; font-size: .85rem; color: var(--bs-body-color); border-top: 1px dashed var(--bs-border-color); margin-top: 6px; padding-top: 8px; overflow-x: auto; }
    .lm-card.open .lm-card-full { display: block; }
    .lm-card.open .lm-card-preview { display: none; }
    .lm-card-more { font-size: .75rem; font-weight: 600; color: var(--bs-primary); cursor: pointer; margin-top: 4px; display: inline-block; }
    .lm-card-files { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
    .lm-card-files a { font-size: .75rem; text-decoration: none; }
    .lm-badge { font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 3px; }
    .lm-badge.test { background: rgba(245, 158, 11, .15); color: #b45309; }
    .lm-badge.failed { background: rgba(220, 53, 69, .12); color: #dc3545; }
</style>

<script>
(function () {
    const urls = {
        compose: @json(route('leadmail.compose', ['leadId' => '__ID__'])),
        send: @json(route('leadmail.send', ['leadId' => '__ID__'])),
        emails: @json(route('leadmail.emails', ['leadId' => '__ID__'])),
        tplStore: @json(route('leadmail.templates.store')),
        tplUpdate: @json(route('leadmail.templates.update', ['template' => '__ID__'])),
        templatesPage: @json(route('leadmail.templates.index')),
        waMessages: @json(Route::has('walite.lead.messages') ? route('walite.lead.messages', ['leadId' => '__ID__']) : null),
        waSend: @json(Route::has('walite.lead.send') ? route('walite.lead.send', ['leadId' => '__ID__']) : null),
        waTemplates: @json(Route::has('walite.templates.list') ? route('walite.templates.list') : null),
        waTemplateRender: @json(Route::has('walite.templates.render') ? route('walite.templates.render', ['template' => '__ID__']) : null),
        waBots: @json(Route::has('walite.bots.manual') ? route('walite.bots.manual') : null),
        waBotRun: @json(Route::has('walite.bots.run') ? route('walite.bots.run', ['bot' => '__ID__']) : null),
        waTemplatesPage: @json(Route::has('walite.templates.index') ? route('walite.templates.index') : null),
    };
    const u = (k, id) => urls[k].replace('__ID__', id);
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    async function api(url, opts = {}) {
        const res = await fetch(url, { credentials: 'same-origin', ...opts,
            headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(opts.headers || {}) } });
        let data = {};
        try { data = await res.json(); } catch (e) { /* empty */ }
        if (!res.ok) {
            const firstErr = data.errors ? Object.values(data.errors)[0] : null;
            throw new Error(data.error || (firstErr && firstErr[0]) || data.message || ('Request failed (' + res.status + ')'));
        }
        return data;
    }
    const toast = (msg, icon = 'success') => {
        if (window.Swal) Swal.fire({ toast: true, position: 'top-end', timer: 2600, showConfirmButton: false, icon, title: msg });
    };
    const leadId = () => window._currentLeadId ? String(window._currentLeadId) : null;

    /* =================================================================
       1. Timeline: email cards
       ================================================================= */
    window.LeadMailTimeline = (function () {
        let lead = null, emails = [], sig = null, renderFn = null, timer = null;
        const open = new Set();
        const fmtTime = (iso) => iso ? new Date(iso).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) : '';

        function rerender() {
            if (!renderFn) return;
            const feed = document.getElementById('leadActivityFeed');
            renderFn(feed ? { keepScrollFromBottom: feed.scrollHeight - feed.scrollTop } : {});
        }
        async function refresh(force) {
            const id = lead;
            if (!id) return;
            try {
                const data = await api(u('emails', id));
                if (id !== lead) return;
                if (!force && data.sig === sig) return;
                sig = data.sig; emails = data.emails || [];
                rerender();
            } catch (e) { /* timeline works without emails */ }
        }
        function load(id, render) {
            renderFn = render;
            if (String(id) !== lead) { emails = []; sig = null; open.clear(); }
            lead = String(id);
            refresh(true);
            clearInterval(timer);
            timer = setInterval(() => {
                const tab = document.getElementById('tabTimeline');
                if (document.hidden || leadId() !== lead || (tab && !tab.classList.contains('is-active'))) return;
                refresh(false);
            }, 30000);
        }
        function items() {
            if (!lead || leadId() !== lead) return [];
            return emails.map((e) => ({ type: 'email', date: new Date(e.time), data: e }));
        }
        function render(e) {
            const badge = e.status === 'test' ? '<span class="lm-badge test" title="Test mode account: not delivered">TEST — not delivered</span>'
                : e.status === 'failed' ? `<span class="lm-badge failed" title="${esc(e.error || '')}">FAILED</span>` : '';
            const files = (e.attachments || []).map((a) => `<a class="lm-chip" href="${a.url}"><i class="fi fi-rr-clip"></i>${esc(a.name)}</a>`).join('');
            return `<div class="lm-card ${e.status === 'failed' ? 'failed' : ''} ${open.has(e.id) ? 'open' : ''}" data-lm-email="${e.id}">
                <div class="lm-card-head">
                    <span class="lm-card-title"><i class="fi fi-rr-envelope"></i> Email sent</span>
                    <span>to ${esc(e.to)}${e.cc ? ' · cc ' + esc(e.cc) : ''}</span><span>·</span>
                    <span>by ${esc(e.sender || '')}</span><span>·</span><span>${fmtTime(e.time)}</span> ${badge}
                    <span class="lm-card-act" data-lm-reply>Reply ↩</span>
                </div>
                <div class="lm-card-body">
                    <div class="lm-card-subject">${esc(e.subject || '(no subject)')}</div>
                    <div class="lm-card-preview">${esc(e.preview || '')}</div>
                    <div class="lm-card-full">${e.body || ''}</div>
                    <span class="lm-card-more" data-lm-toggle>${open.has(e.id) ? 'Show less' : 'Show full email'}</span>
                    ${files ? `<div class="lm-card-files">${files}</div>` : ''}
                </div>
            </div>`;
        }
        document.addEventListener('click', (ev) => {
            const card = ev.target.closest('[data-lm-email]');
            if (!card) return;
            const id = Number(card.dataset.lmEmail);
            if (ev.target.closest('[data-lm-toggle]')) {
                const isOpen = card.classList.toggle('open');
                isOpen ? open.add(id) : open.delete(id);
                ev.target.textContent = isOpen ? 'Show less' : 'Show full email';
            } else if (ev.target.closest('[data-lm-reply]')) {
                const e = emails.find((x) => x.id === id);
                if (e) Composer.open({ to: e.to, subject: /^re:/i.test(e.subject || '') ? e.subject : 'Re: ' + (e.subject || '') });
            }
        });
        return { load, items, render, refresh: () => refresh(true) };
    })();

    /* =================================================================
       2. Email window
       ================================================================= */
    const Composer = (function () {
        let win = null, data = null, files = [], forLead = null, chosenTpl = null, toEdited = false;

        /** Emails written in the lead card right now (contact first, then company), even before Save. */
        function cardEmails() {
            const vals = [...document.querySelectorAll('#emailRows input[name="emails[]"], input[name="company_emails[]"]')]
                .map((i) => (i.value || '').trim().toLowerCase())
                .filter((v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v));
            return [...new Set(vals)];
        }
        function fillTo() {
            if (toEdited) return;
            const list = [...new Set([...cardEmails(), ...((data && data.to) || [])])];
            f('to').value = list.join(', ');
        }

        function build() {
            const pane = document.getElementById('leadRightPane');
            if (!pane) return null;
            win = document.createElement('div');
            win.className = 'lm-win';
            win.innerHTML = `
                <div class="lm-win-head" data-act="min">
                    <i class="fi fi-rr-envelope"></i><span class="lm-win-title">New email</span>
                    <button type="button" title="Minimise" data-act="min">▁</button>
                    <button type="button" title="Close" data-act="close">✕</button>
                </div>
                <div class="lm-win-body">
                    <div class="lm-row"><label>From</label><select data-f="account"></select></div>
                    <div class="lm-row"><label>To</label><input data-f="to" type="text" placeholder="name@company.com, …" autocomplete="off"><span class="lm-link" data-act="cc">Cc</span></div>
                    <div class="lm-row" data-f="ccrow" style="display:none"><label>Cc</label><input data-f="cc" type="text" placeholder="name@company.com, …" autocomplete="off"></div>
                    <div class="lm-row"><label>Subject</label><input data-f="subject" type="text" placeholder="Subject"></div>
                    <div class="lm-tools">
                        <button type="button" data-cmd="bold" title="Bold"><b>B</b></button>
                        <button type="button" data-cmd="italic" title="Italic"><i>I</i></button>
                        <button type="button" data-cmd="underline" title="Underline"><u>U</u></button>
                        <span class="lm-sep"></span>
                        <button type="button" data-cmd="insertUnorderedList" title="Bullet list">• List</button>
                        <button type="button" data-cmd="insertOrderedList" title="Numbered list">1. List</button>
                        <button type="button" data-act="link" title="Insert link">🔗 Link</button>
                        <button type="button" data-cmd="removeFormat" title="Clear formatting">⨯ Format</button>
                        <span class="lm-sep"></span>
                        <select data-f="ph" title="Insert a placeholder"><option value="">+ Placeholder</option></select>
                        <span class="lm-sep"></span>
                        <select data-f="tpl" title="Use a template"><option value="">Templates…</option></select>
                        <button type="button" data-act="savetpl" title="Save this email as a template">💾 Save as template</button>
                        <button type="button" data-act="updtpl" title="Update the chosen template with this email" style="display:none">⟳ Update template</button>
                    </div>
                    <div class="lm-inline" data-f="linkrow"><span>Link</span><input data-f="linkurl" type="url" placeholder="https://"><button type="button" class="lm-btn lm-btn-light" data-act="addlink">Add</button></div>
                    <div class="lm-inline" data-f="tplrow"><span>Template name</span><input data-f="tplname" type="text" placeholder="e.g. Price list follow-up"><button type="button" class="lm-btn lm-btn-primary" data-act="dosavetpl">Save</button><button type="button" class="lm-btn lm-btn-light" data-act="canceltpl">Cancel</button></div>
                    <div class="lm-editor" contenteditable="true" data-f="body" data-placeholder="Write your email…"></div>
                    <div class="lm-hint" data-f="hint"></div>
                    <div class="lm-files" data-f="files"></div>
                </div>
                <div class="lm-win-foot">
                    <span class="lm-status" data-f="status"></span>
                    <label class="lm-btn lm-btn-light mb-0" title="Attach files" style="cursor:pointer"><i class="fi fi-rr-clip"></i> Attach<input type="file" multiple hidden data-f="file"></label>
                    <button type="button" class="lm-btn lm-btn-light" data-act="close">Discard</button>
                    <button type="button" class="lm-btn lm-btn-primary" data-act="send">Send</button>
                </div>`;
            pane.appendChild(win);
            win.addEventListener('click', onClick);
            win.addEventListener('mousedown', (e) => { if (e.target.closest('[data-cmd]')) e.preventDefault(); }); // keep the selection
            f('ph').addEventListener('change', () => { insertText(f('ph').value); f('ph').value = ''; });
            f('tpl').addEventListener('change', applyTemplate);
            f('to').addEventListener('input', () => { toEdited = true; });
            f('file').addEventListener('change', () => { files.push(...f('file').files); f('file').value = ''; drawFiles(); });
            return win;
        }
        const f = (name) => win.querySelector(`[data-f="${name}"]`);
        const status = (msg, err) => { const s = f('status'); s.textContent = msg || ''; s.classList.toggle('err', !!err); };

        function drawFiles() {
            f('files').innerHTML = files.map((x, i) => `<span class="lm-chip">📎 ${esc(x.name)} <button type="button" data-rm="${i}" title="Remove">✕</button></span>`).join('');
        }
        function insertText(text) {
            if (!text) return;
            const ed = f('body');
            ed.focus();
            document.execCommand('insertText', false, text);
        }
        function drawTemplates(selectId) {
            const sel = f('tpl');
            sel.innerHTML = '<option value="">Templates…</option>' + (data.templates || []).map((t) => `<option value="${t.id}">${esc(t.name)}</option>`).join('')
                + `<option value="__manage">Manage templates…</option>`;
            if (selectId) sel.value = String(selectId);
        }
        function hint() {
            const p = data.placeholders || {};
            const sample = Object.entries(p).filter(([, v]) => v).slice(0, 2).map(([k, v]) => `<code>{${k}}</code> → ${esc(v)}`).join(', ');
            f('hint').innerHTML = 'Placeholders like <code>{contact_name}</code> are filled in when you send' + (sample ? ': ' + sample : '.');
        }

        async function applyTemplate() {
            const val = f('tpl').value;
            if (val === '__manage') { window.open(urls.templatesPage, '_blank'); f('tpl').value = chosenTpl ? String(chosenTpl.id) : ''; return; }
            const t = (data.templates || []).find((x) => String(x.id) === val);
            if (!t) { chosenTpl = null; win.querySelector('[data-act="updtpl"]').style.display = 'none'; return; }
            const hasContent = f('body').innerText.trim() || f('subject').value.trim();
            if (hasContent && window.Swal) {
                const r = await Swal.fire({ title: 'Replace the current email?', text: `Use template "${t.name}"`, showCancelButton: true, confirmButtonText: 'Use template' });
                if (!r.isConfirmed) { f('tpl').value = chosenTpl ? String(chosenTpl.id) : ''; return; }
            }
            chosenTpl = t;
            f('subject').value = t.subject || '';
            f('body').innerHTML = t.body || '';
            win.querySelector('[data-act="updtpl"]').style.display = '';
        }

        async function saveTemplate(update) {
            const body = { subject: f('subject').value, body: f('body').innerHTML };
            try {
                if (update && chosenTpl) {
                    const r = await api(u('tplUpdate', chosenTpl.id), { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ name: chosenTpl.name, ...body }) });
                    Object.assign(chosenTpl, r.template);
                    status('Template "' + chosenTpl.name + '" updated.');
                } else {
                    const name = f('tplname').value.trim();
                    if (!name) { f('tplname').focus(); return; }
                    const r = await api(urls.tplStore, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ name, ...body }) });
                    data.templates.push(r.template);
                    data.templates.sort((a, b) => a.name.localeCompare(b.name));
                    chosenTpl = r.template;
                    drawTemplates(r.template.id);
                    f('tplrow').classList.remove('show');
                    win.querySelector('[data-act="updtpl"]').style.display = '';
                    status('Saved as template "' + name + '".');
                }
            } catch (e) { status(e.message, true); }
        }

        async function send() {
            const btn = win.querySelector('[data-act="send"]');
            if (!f('account').value) { status('Add an email account first (Settings → Email Accounts).', true); return; }
            if (!f('to').value.trim()) { status('Add a recipient.', true); f('to').focus(); return; }
            if (!f('subject').value.trim()) { status('Add a subject.', true); f('subject').focus(); return; }
            if (!f('body').innerText.trim()) { status('Write the email first.', true); f('body').focus(); return; }
            const fd = new FormData();
            fd.append('account_id', f('account').value);
            fd.append('to', f('to').value);
            fd.append('cc', f('cc').value);
            fd.append('subject', f('subject').value);
            fd.append('body', f('body').innerHTML);
            if (chosenTpl) fd.append('template_id', chosenTpl.id);
            files.forEach((x) => fd.append('files[]', x));
            btn.disabled = true; status('Sending…');
            try {
                const r = await api(u('send', forLead), { method: 'POST', body: fd });
                close(true);
                toast(r.email && r.email.status === 'test' ? 'Saved — test mode, not delivered' : 'Email sent');
                window.LeadMailTimeline.refresh();
            } catch (e) {
                status(e.message, true);
                window.LeadMailTimeline.refresh();
            } finally { btn.disabled = false; }
        }

        function onClick(e) {
            const rm = e.target.closest('[data-rm]');
            if (rm) { files.splice(Number(rm.dataset.rm), 1); drawFiles(); return; }
            const cmd = e.target.closest('[data-cmd]');
            if (cmd) { f('body').focus(); document.execCommand(cmd.dataset.cmd, false, null); return; }
            const act = (e.target.closest('[data-act]') || {}).dataset?.act;
            if (!act) return;
            if (act === 'min') { if (!e.target.closest('button') || e.target.closest('button').dataset.act === 'min') win.classList.toggle('min'); }
            else if (act === 'close') close(false);
            else if (act === 'cc') { f('ccrow').style.display = ''; f('cc').focus(); }
            else if (act === 'link') { f('linkrow').classList.toggle('show'); f('linkurl').focus(); }
            else if (act === 'addlink') {
                const url = f('linkurl').value.trim();
                if (/^(https?:|mailto:)/i.test(url)) { f('body').focus(); document.execCommand('createLink', false, url); }
                f('linkurl').value = ''; f('linkrow').classList.remove('show');
            }
            else if (act === 'savetpl') { f('tplrow').classList.add('show'); f('tplname').value = f('subject').value; f('tplname').focus(); }
            else if (act === 'canceltpl') f('tplrow').classList.remove('show');
            else if (act === 'dosavetpl') saveTemplate(false);
            else if (act === 'updtpl') saveTemplate(true);
            else if (act === 'send') send();
        }

        async function close(force) {
            if (!win) return;
            const dirty = f('body').innerText.trim() || f('subject').value.trim();
            if (!force && dirty && window.Swal) {
                const r = await Swal.fire({ title: 'Discard this email?', showCancelButton: true, confirmButtonText: 'Discard', confirmButtonColor: '#dc3545' });
                if (!r.isConfirmed) return;
            }
            win.classList.remove('show', 'min');
            forLead = null;
        }

        async function openWin(prefill = {}) {
            const id = leadId();
            if (!id) { toast('Save the lead first', 'info'); return; }
            if (!win && !build()) return;
            if (forLead && forLead !== id) await close(true);
            const fresh = forLead !== id;
            forLead = id;
            win.classList.add('show'); win.classList.remove('min');
            if (fresh) {
                files = []; drawFiles(); chosenTpl = null; toEdited = false;
                ['to', 'cc', 'subject'].forEach((k) => { f(k).value = ''; });
                f('body').innerHTML = ''; f('ccrow').style.display = 'none';
                f('linkrow').classList.remove('show'); f('tplrow').classList.remove('show');
                win.querySelector('[data-act="updtpl"]').style.display = 'none';
                status('Loading…');
                try {
                    data = await api(u('compose', id));
                } catch (e) { status(e.message, true); return; }
                if (forLead !== id) return;
                win.querySelector('.lm-win-title').textContent = 'New email — ' + (data.lead.title || 'Lead #' + id);
                f('account').innerHTML = data.accounts.length
                    ? data.accounts.map((a) => `<option value="${a.id}">${esc(a.label)}</option>`).join('')
                    : '<option value="">No email account yet</option>';
                if (data.default_account_id) f('account').value = data.default_account_id;
                fillTo();
                f('ph').innerHTML = '<option value="">+ Placeholder</option>' + Object.entries(data.placeholder_labels).map(([k, label]) => `<option value="{${k}}">${esc(label)}</option>`).join('');
                drawTemplates();
                hint();
                status(data.accounts.length ? '' : (data.can_manage ? 'No email account yet — ' : 'Ask your admin to add an email account.'), !data.accounts.length);
                if (!data.accounts.length && data.can_manage) f('status').insertAdjacentHTML('beforeend', `<a href="${data.settings_url}" target="_blank">add one in Settings</a>`);
            }
            if (prefill.to) { f('to').value = prefill.to; toEdited = true; } else { fillTo(); }
            if (prefill.subject) f('subject').value = prefill.subject;
            (f('to').value ? f('subject').value ? f('body') : f('subject') : f('to')).focus();
        }

        return { open: openWin, close };
    })();
    window.LeadMailComposer = Composer;

    /* =================================================================
       3. WhatsApp mode inside the Note / Reminder / Report box
       ================================================================= */
    const WaMode = (function () {
        let box = null, active = false, accounts = [], file = null, loadedFor = null;
        const hidden = ['noteTextarea', 'noteFilePreviewStrip', 'noteHeaderSuffix', 'noteParticipants', 'chatWithAllRow'];

        function build() {
            const panel = document.getElementById('leadNotePanel');
            const header = document.getElementById('notePanelHeaderRow');
            if (!panel || !header) return null;
            box = document.createElement('div');
            box.className = 'lm-wa';
            box.innerHTML = `
                <div class="lm-wa-top">
                    <span>From</span><select class="form-select" data-w="acc"></select>
                    <span>to <span class="lm-wa-to" data-w="to">—</span></span>
                    <a data-w="open" title="Open the full WhatsApp chat">Open chat →</a>
                </div>
                <textarea data-w="text" rows="2" placeholder="Type a WhatsApp message… (Enter to send, Shift+Enter for new line)"></textarea>
                <div class="lm-wa-file" data-w="file"></div>
                <div class="lm-wa-actions">
                    <button type="button" class="lm-wa-send" data-w="send"><i class="fab fa-whatsapp"></i> Send</button>
                    <button type="button" class="lm-wa-cancel" data-w="cancel">Cancel</button>
                    <span class="lm-note" data-w="note"></span>
                    <button type="button" class="lm-icon-btn ms-auto" data-w="tpl" title="Templates" aria-label="Templates"><i class="fi fi-rr-comment-alt"></i></button>
                    <button type="button" class="lm-icon-btn" data-w="bot" title="Run Salesbot" aria-label="Run Salesbot"><i class="fi fi-rr-robot"></i></button>
                    <label class="lm-icon-btn mb-0" title="Attach file"><i class="fi fi-rr-clip"></i><input type="file" hidden data-w="pick"></label>
                    <div class="lm-wa-menu" data-w="menu" hidden></div>
                </div>`;
            header.insertAdjacentElement('afterend', box);
            const w = (k) => box.querySelector(`[data-w="${k}"]`);
            w('send').addEventListener('click', send);
            w('cancel').addEventListener('click', () => { w('text').value = ''; setFile(null); backToNote(); });
            w('open').addEventListener('click', () => window.switchRightTab && window.switchRightTab('walite'));
            w('pick').addEventListener('change', () => { setFile(w('pick').files[0] || null); w('pick').value = ''; });
            w('text').addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } });
            w('tpl').addEventListener('click', () => toggleMenu('tpl'));
            w('bot').addEventListener('click', () => toggleMenu('bot'));
            document.addEventListener('mousedown', (e) => { if (box && !w('menu').hidden && !e.target.closest('.lm-wa-menu, [data-w="tpl"], [data-w="bot"]')) w('menu').hidden = true; });
            w('text').addEventListener('input', () => { w('text').style.height = 'auto'; w('text').style.height = Math.min(160, w('text').scrollHeight) + 'px'; });
            return box;
        }
        const w = (k) => box.querySelector(`[data-w="${k}"]`);
        const note = (msg, err) => { w('note').textContent = msg || ''; w('note').classList.toggle('err', !!err); };
        let tplId = null, tplMedia = null, tplCache = null;
        async function toggleMenu(kind) {
            const m = w('menu');
            if (!m.hidden && m.dataset.kind === kind) { m.hidden = true; return; }
            m.dataset.kind = kind; m.hidden = false;
            m.innerHTML = '<div class="lm-wa-empty">Loading…</div>';
            try {
                if (kind === 'tpl') {
                    tplCache = tplCache || (await api(urls.waTemplates)).templates || [];
                    const paint = (q) => {
                        const list = tplCache.filter((t) => !q || (t.name + ' ' + (t.body || '')).toLowerCase().includes(q.toLowerCase()));
                        m.querySelector('[data-list]').innerHTML = list.length ? list.map((t) => `<button type="button" class="lm-wa-item" data-t="${t.id}">${esc(t.name)}${t.media_name ? ' 📎' : ''}<small>${esc((t.body || t.media_name || '').slice(0, 80))}</small></button>`).join('')
                            : `<div class="lm-wa-empty">No templates${q ? ' match' : ' yet'}. <a href="${urls.waTemplatesPage}" target="_blank">Create one</a></div>`;
                    };
                    m.innerHTML = '<input class="form-control form-control-sm" placeholder="Search templates" data-q><div data-list></div>';
                    paint('');
                    m.querySelector('[data-q]').addEventListener('input', (e) => paint(e.target.value));
                    m.querySelector('[data-q]').focus();
                    m.onclick = async (e) => {
                        const b = e.target.closest('[data-t]'); if (!b) return;
                        const d = await api(urls.waTemplateRender.replace('__ID__', b.dataset.t) + '?lead_id=' + encodeURIComponent(leadId()) + '&account_id=' + encodeURIComponent(w('acc').value));
                        w('text').value = d.text || ''; w('text').dispatchEvent(new Event('input'));
                        tplId = d.id; tplMedia = d.media_name || null;
                        w('file').innerHTML = tplMedia ? `📎 ${esc(tplMedia)} <span class="text-muted">(from template)</span> <a href="#" data-x>remove</a>` : '';
                        const x = w('file').querySelector('[data-x]'); if (x) x.onclick = (ev) => { ev.preventDefault(); tplMedia = null; w('file').innerHTML = ''; };
                        m.hidden = true; w('text').focus();
                    };
                } else {
                    const bots = (await api(urls.waBots)).bots || [];
                    m.innerHTML = bots.length ? '<div class="lm-wa-empty">Start a Salesbot conversation with this lead:</div>' + bots.map((b) => `<button type="button" class="lm-wa-item" data-b="${b.id}">${esc(b.name)}</button>`).join('')
                        : '<div class="lm-wa-empty">No Salesbot is switched on.</div>';
                    m.onclick = async (e) => {
                        const b = e.target.closest('[data-b]'); if (!b) return;
                        m.hidden = true; note('Starting Salesbot…');
                        const fd = new FormData(); fd.append('lead_id', leadId());
                        try {
                            const r = await api(urls.waBotRun.replace('__ID__', b.dataset.b), { method: 'POST', body: fd });
                            note(r.status === 'failed' ? 'Salesbot failed: ' + (r.error || '') : 'Salesbot started', r.status === 'failed');
                            if (window.WaLiteTimeline && WaLiteTimeline.refresh) WaLiteTimeline.refresh();
                        } catch (err) { note(err.message, true); }
                    };
                }
            } catch (e) { m.innerHTML = `<div class="lm-wa-empty">${esc(e.message)}</div>`; }
        }
        function setFile(fl) { file = fl; if (fl) { tplMedia = null; } w('file').innerHTML = fl ? `📎 ${esc(fl.name)} <a href="#" data-x>remove</a>` : ''; const x = w('file').querySelector('[data-x]'); if (x) x.onclick = (e) => { e.preventDefault(); setFile(null); }; }

        async function loadLead() {
            const id = leadId();
            if (!id || !urls.waMessages) return;
            if (loadedFor === id) return;
            loadedFor = id;
            note('Loading…');
            try {
                const data = await api(u('waMessages', id));
                accounts = data.accounts || [];
                w('acc').innerHTML = accounts.length
                    ? accounts.map((a) => `<option value="${a.id}">${esc(a.name)}${a.connected ? '' : ' (' + esc(a.label) + ')'}</option>`).join('')
                    : '<option value="">No WhatsApp Lite account</option>';
                if (data.default_account_id) w('acc').value = data.default_account_id;
                w('to').textContent = data.phone ? '+' + String(data.phone).replace(/^\+/, '') : 'no number saved';
                note('');
            } catch (e) { note(e.message, true); loadedFor = null; }
        }

        async function send() {
            const id = leadId();
            const text = w('text').value.trim();
            if (!id || (!text && !file && !(tplId && tplMedia))) return;
            const acc = accounts.find((a) => String(a.id) === w('acc').value);
            if (!acc) { note('No WhatsApp Lite account is assigned to you.', true); return; }
            if (!acc.connected) { note(`"${acc.name}" is not connected (${acc.label}).`, true); return; }
            const fd = new FormData();
            fd.append('account_id', acc.id);
            if (text) fd.append('text', text);
            if (file) fd.append('file', file);
            else if (tplId && tplMedia) fd.append('template_id', tplId);   // the template's saved attachment
            w('send').disabled = true; note('Sending…');
            try {
                await api(u('waSend', id), { method: 'POST', body: fd });
                w('text').value = ''; w('text').style.height = ''; setFile(null); tplId = null; tplMedia = null; note('');
                toast('WhatsApp sent');
                if (window.WaLiteTimeline && WaLiteTimeline.refresh) WaLiteTimeline.refresh();
            } catch (e) { note('Not sent: ' + e.message, true); }
            finally { w('send').disabled = false; w('text').focus(); }
        }

        function enter() {
            if (!box && !build()) return;
            active = true;
            hidden.forEach((id) => { const el = document.getElementById(id); if (el) el.dataset.lmHidden = '1', el.style.display = 'none'; });
            const actions = document.querySelector('#leadNotePanel .note-actions');
            if (actions) actions.style.display = 'none';
            const label = document.getElementById('noteTypeLabel');
            if (label) label.textContent = 'WhatsApp';
            box.classList.add('show');
            loadedFor = null;
            loadLead();
            setTimeout(() => w('text').focus(), 30);
        }
        function exit() {
            if (!active) return;
            active = false;
            if (box) box.classList.remove('show');
            const actions = document.querySelector('#leadNotePanel .note-actions');
            if (actions) actions.style.display = '';
            ['noteFilePreviewStrip'].forEach((id) => { const el = document.getElementById(id); if (el && el.dataset.lmHidden) { el.style.display = 'none'; delete el.dataset.lmHidden; } });
            ['noteParticipants'].forEach((id) => { const el = document.getElementById(id); if (el && el.dataset.lmHidden) { el.style.display = ''; delete el.dataset.lmHidden; } });
            ['noteTextarea', 'noteHeaderSuffix', 'chatWithAllRow'].forEach((id) => { const el = document.getElementById(id); if (el) delete el.dataset.lmHidden; });
        }
        function backToNote() {
            const opt = document.querySelector('#noteTypeDropdown .note-type-option[data-type="note"]');
            if (opt) opt.click();
        }
        return { enter, exit, backToNote, isActive: () => active };
    })();

    /* =================================================================
       4. Wire into the Note / Reminder / Report switch
       ================================================================= */
    document.addEventListener('DOMContentLoaded', () => {
        const dd = document.getElementById('noteTypeDropdown');
        if (!dd) return;
        // Runs after SetuCRM's own option handler (registered earlier, inline).
        dd.querySelectorAll('.note-type-option').forEach((opt) => {
            opt.addEventListener('click', () => {
                const type = opt.getAttribute('data-type');
                if (type === 'whatsapp') {
                    WaMode.enter();
                } else if (type === 'email') {
                    WaMode.exit();
                    WaMode.backToNote();     // the box goes back to Note; the email gets its own window
                    Composer.open();
                } else {
                    WaMode.exit();
                }
            });
        });
        // Lead switched / panel reset → leave WhatsApp mode cleanly.
        const label = document.getElementById('noteTypeLabel');
        if (label) new MutationObserver(() => { if (WaMode.isActive() && label.textContent !== 'WhatsApp') WaMode.exit(); })
            .observe(label, { childList: true, characterData: true, subtree: true });
        let lastLead = leadId();
        setInterval(() => {
            const now = leadId();
            if (now !== lastLead) { lastLead = now; if (WaMode.isActive()) WaMode.backToNote(); }
        }, 800);
    });
})();
</script>
