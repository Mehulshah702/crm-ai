@extends(config('walite.layout'))

@section(config('walite.layout_section'))
{{-- WhatsApp Lite → Groups: groups | conversation | group info, in WhatsApp Web style. --}}
<div class="wa sg" id="sg">
    <aside class="wa-list">
        <div class="wa-bar">
            <nav class="wa-switch" aria-label="WhatsApp">@if (Route::has('social.chats'))<a href="{{ route('social.chats', ['channel' => 'whatsapp']) }}">Chats</a>@endif<a class="is-on" href="{{ route('groups.index') }}" aria-current="page">Groups</a></nav>
            <button type="button" class="wa-icon" id="sgChoose" title="Choose which of your groups the CRM can see" aria-label="Choose groups"><i class="fi fi-rr-users-medical"></i></button>
            <button type="button" class="wa-icon sg-ml0" id="sgSettings" title="Settings for groups and shared leads" aria-label="Settings"><i class="fi fi-rr-settings"></i></button>
        </div>
        <div class="wa-search"><i class="fi fi-rr-search"></i><input type="search" id="sgQ" placeholder="Search groups" aria-label="Search groups"></div>
        <div class="wa-chips" role="tablist" aria-label="Filter groups">
            <button class="is-on" data-f="all">All</button>
            <button data-f="unread">Unread</button>
            <button data-f="lead">Linked to a lead</button>
        </div>
        <div class="wa-items" id="sgItems" aria-live="polite"><div class="wa-empty">Loading…</div></div>
    </aside>
    <section class="wa-thread" id="sgThread">
        <div class="wa-blank">
            <div class="wa-blank-ic"><i class="fi fi-rr-users"></i></div>
            <b>WhatsApp groups</b>
            <span>Groups you share from your WhatsApp number appear here for every colleague who is in them.
                Link a group to a lead and the lead is shared with those colleagues, in a stage of their own pipeline.</span>
            <button type="button" class="btn btn-sm btn-success mt-2" data-open-choose>Choose groups to share</button>
        </div>
    </section>
    <aside class="wa-info" id="sgInfo" hidden></aside>
</div>

{{-- Choose groups: per number, which groups the CRM can see --}}
<div class="sg-sheet" id="sgChooseSheet" hidden role="dialog" aria-modal="true" aria-labelledby="sgChooseTitle">
    <div class="sg-sheet-in">
        <div class="sg-sheet-head">
            <button type="button" class="sg-back-btn" data-close aria-label="Back to groups"><i class="fi fi-rr-arrow-left"></i> Groups</button><h4 id="sgChooseTitle">Choose groups to share</h4>
            <button type="button" class="btn-close" data-close aria-label="Close"></button>
        </div>
        <p class="sg-muted">Groups stay private until you share them. A shared group is visible in the CRM to colleagues who are in it, and its messages are saved from now on.
            @if ($settings['groups.auto_share_all'] === '1')<br><b>Your company shares every group automatically.</b>@endif</p>
        @if ($numbers->isEmpty())
            <div class="wa-empty">You have no WhatsApp number linked yet. Add one in <a href="{{ route('walite.accounts.index') }}">WhatsApp Lite → Numbers</a>.</div>
        @else
            <div class="sg-tabs" role="tablist">
                @foreach ($numbers as $n)
                    <button type="button" role="tab" data-number="{{ $n->id }}" class="{{ $loop->first ? 'is-on' : '' }}">
                        <i class="sg-dot {{ $n->status === 'connected' ? 'is-on' : '' }}"></i>{{ $n->name }}@if ($manage && $n->user_id !== auth()->id() && $n->user_id) <small>· {{ \App\WaLite\Services\CrmBridge::userName($n->user_id) }}</small>@endif
                    </button>
                @endforeach
            </div>
            <div class="sg-search"><i class="fi fi-rr-search"></i><input type="search" id="sgChooseQ" placeholder="Filter groups" aria-label="Filter groups"></div>
            <div class="sg-choose-list" id="sgChooseList" aria-live="polite"></div>
        @endif
    </div>
</div>

{{-- Settings --}}
<div class="sg-sheet" id="sgSettingsSheet" hidden role="dialog" aria-modal="true" aria-labelledby="sgSetTitle">
    <div class="sg-sheet-in">
        <div class="sg-sheet-head">
            <button type="button" class="sg-back-btn" data-close aria-label="Back to groups"><i class="fi fi-rr-arrow-left"></i> Groups</button><h4 id="sgSetTitle">Groups and shared leads</h4>
            <button type="button" class="btn-close" data-close aria-label="Close"></button>
        </div>

        <section class="sg-set">
            <h5>Where leads shared with me appear</h5>
            <p class="sg-muted">A shared lead stays in its owner's stage. You see it in this stage of your own pipeline, marked <span class="sg-shared-pill">Shared</span>, and you can move it around your pipeline without touching the owner's stage.</p>
            <div class="sg-row">
                <select class="form-select form-select-sm" id="sgDest" aria-label="Stage for leads shared with me">
                    <option value="">Default ({{ $manage ? 'company default, else ' : '' }}a "Group…" stage, else the first stage)</option>
                    @foreach ($stageTree as $p)
                        <optgroup label="{{ $p['pipeline'] }}{{ $p['master'] ? ' (main pipeline)' : '' }}">
                            @foreach ($p['stages'] as $s)
                                <option value="{{ $s['id'] }}" @selected($myDestChosen && (int) $myDestStage === (int) $s['id'])>{{ $s['name'] }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <label class="sg-check"><input type="checkbox" id="sgDestMove"> Also move the leads already shared with me</label>
                <button type="button" class="btn btn-sm btn-primary" id="sgDestSave">Save</button>
            </div>
            <div class="sg-row">
                <span class="sg-muted">Or add a stage for them:</span>
                <select class="form-select form-select-sm sg-w-auto" id="sgNewStagePipe" aria-label="Pipeline for the new stage">
                    @foreach (\App\Models\Pipeline::visibleTo(auth()->user())->orderBy('id')->get() as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                </select>
                <input class="form-control form-control-sm sg-w-auto" id="sgNewStageName" value="Group leads" aria-label="Stage name">
                <button type="button" class="btn btn-sm btn-light border" id="sgNewStage">Add stage and use it</button>
            </div>
        </section>

        <section class="sg-set">
            <h5>Office / company people</h5>
            <p class="sg-muted">Colleagues who are not CRM users (accounts, dispatch, owners…). Their WhatsApp chats and group messages are never turned into leads. CRM users and linked numbers count as office already.</p>
            <div class="sg-row">
                <input class="form-control form-control-sm sg-w-auto" id="sgOffPhone" placeholder="Mobile number" aria-label="Mobile number" inputmode="tel">
                <input class="form-control form-control-sm sg-w-auto" id="sgOffName" placeholder="Name (optional)" aria-label="Name">
                <button type="button" class="btn btn-sm btn-primary" id="sgOffAdd">Mark as office</button>
            </div>
            <div class="sg-office-list" id="sgOffList"><div class="sg-muted">Loading…</div></div>
        </section>

        @if ($manage)
        <form id="sgCompany" class="sg-set">
            <h5>Company settings</h5>
            <label class="sg-switch"><input type="checkbox" name="groups_auto_share_all" value="1" @checked($settings['groups.auto_share_all'] === '1')>
                <span><b>Share every group automatically</b><small>Off: each person chooses which of their groups the CRM can see (recommended — personal and family groups stay private).</small></span></label>
            <label class="sg-switch"><input type="checkbox" name="groups_match_profile_phone" value="1" @checked($settings['groups.match_profile_phone'] === '1')>
                <span><b>Colleagues in a group through their profile phone see it</b><small>For people whose own WhatsApp is not linked: they can read the group (and write if a posting number is set).</small></span></label>
            <label class="sg-switch"><input type="checkbox" name="groups_post_mode" value="company" @checked($settings['groups.post_mode'] === 'company')>
                <span><b>Colleagues without their own number may write through the group's posting number</b><small>Set the posting number per group in its details. Messages show who wrote them in the CRM.</small></span></label>
            <label class="sg-switch"><input type="checkbox" name="groups_prefix_name" value="1" @checked($settings['groups.prefix_name'] === '1')>
                <span><b>Put the writer's name in front</b><small>When a company number writes for a colleague, the group sees "<b>Name:</b> message".</small></span></label>
            <label class="sg-switch"><input type="checkbox" name="groups_download_media" value="1" @checked($settings['groups.download_media'] === '1')>
                <span><b>Save photos and files of shared groups</b><small>Off: they are fetched only when someone opens them (while WhatsApp still has them).</small></span></label>
            <h5 class="mt-3">Groups on the pipeline</h5>
            <label class="sg-switch"><input type="checkbox" name="groups_create_leads" value="1" @checked($settings['groups.create_leads'] === '1')>
                <span><b>Put every shared group on the pipeline as a lead</b><small>The group's name becomes a lead, owned by the person whose number shared it, in their number's pipeline. Colleagues in the group see it too, marked Shared.</small></span></label>
            <div class="sg-row">
                <label for="sgGroupStage" class="sg-muted">Stage for group leads</label>
                <select class="form-select form-select-sm sg-w-auto" id="sgGroupStage" name="groups_lead_stage_id">
                    <option value="">A stage called "Groups" in the number's pipeline, else its first stage</option>
                    @foreach ($allStages->groupBy('pipeline') as $pipe => $ss)
                        <optgroup label="{{ $pipe }}">@foreach ($ss as $s)<option value="{{ $s->id }}" @selected((string) $s->id === $settings['groups.lead_stage_id'])>{{ $s->name }}</option>@endforeach</optgroup>
                    @endforeach
                </select>
            </div>
            <p class="sg-muted">A stage on the main pipeline is used through the same stage of each team pipeline.</p>
            <h5 class="mt-3">Shared leads</h5>
            <label class="sg-switch"><input type="checkbox" name="shares_enabled" value="1" @checked($settings['shares.enabled'] === '1')>
                <span><b>Shared leads</b><small>A lead can be shared with colleagues; each sees it in their own pipeline.</small></span></label>
            <label class="sg-switch"><input type="checkbox" name="shares_auto_from_groups" value="1" @checked($settings['shares.auto_from_groups'] === '1')>
                <span><b>Share a group's lead with the group's colleagues</b><small>Linking a group to a lead shares it with every colleague in the group; people who leave the group lose it.</small></span></label>
            <label class="sg-switch"><input type="checkbox" name="shares_allow_edit" value="1" @checked($settings['shares.allow_edit'] === '1')>
                <span><b>People a lead is shared with may edit it</b><small>Off: only the owner changes fields, stage and owner. Everyone can still add notes, tasks, calls and messages.</small></span></label>
            <div class="sg-row">
                <label for="sgDefStage" class="sg-muted">Default stage for shared leads</label>
                <select class="form-select form-select-sm sg-w-auto" id="sgDefStage" name="shares_default_stage_id">
                    <option value="">Each person's "Group…" stage, else first stage</option>
                    @foreach ($allStages->groupBy('pipeline') as $pipe => $ss)
                        <optgroup label="{{ $pipe }}">@foreach ($ss as $s)<option value="{{ $s->id }}" @selected((string) $s->id === $settings['shares.default_stage_id'])>{{ $s->name }}</option>@endforeach</optgroup>
                    @endforeach
                </select>
            </div>
            <div class="sg-row"><button type="submit" class="btn btn-sm btn-primary">Save company settings</button></div>
        </form>
        @endif
    </div>
</div>

@include('social.partials.wa-style')
<style>
    /* Swipe-reply in groups: the quoted message, the hover Reply button and the "Replying to" bar */
    #sgMsgs .wa-msg { position: relative; }
    .sg-quote { display: block; border-left: 3px solid #25d366; background: rgba(0,0,0,.06); border-radius: 6px; padding: 4px 8px; margin: 2px 0 5px; font-size: 12px; line-height: 1.35; cursor: pointer; text-decoration: none; color: inherit; }
    .sg-quote b { display: block; font-size: 11px; color: #128c7e; }
    .sg-quote span { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; opacity: .8; }
    .sg-reply-btn { position: absolute; top: 4px; right: -26px; border: 0; background: var(--bs-body-bg, #fff); border-radius: 50%; width: 22px; height: 22px; font-size: 11px; box-shadow: 0 1px 3px rgba(0,0,0,.15); opacity: 0; transition: opacity .15s; cursor: pointer; }
    #sgMsgs .wa-msg.me .sg-reply-btn { right: auto; left: -26px; }
    #sgMsgs .wa-msg:hover .sg-reply-btn, .sg-reply-btn:focus { opacity: 1; }
    #sgMsgs.sg-readonly .sg-reply-btn { display: none; }
    .sg-flash { animation: sgFlash 1.4s ease; }
    @keyframes sgFlash { 0%, 60% { box-shadow: 0 0 0 3px rgba(37,211,102,.55); } 100% { box-shadow: none; } }
    .sg-replybar { display: flex; align-items: center; gap: 8px; margin: 0 10px; padding: 6px 10px; border-left: 3px solid #25d366; background: rgba(0,0,0,.05); border-radius: 6px 6px 0 0; font-size: 12px; }
    .sg-replybar div { flex: 1; min-width: 0; }
    .sg-replybar b { display: block; font-size: 11px; color: #128c7e; }
    .sg-replybar span { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; opacity: .8; }
    .sg-edited { font-style: italic; cursor: help; margin-right: 4px; }
    #sgMsgs .wa-msg.sg-deleted { font-style: italic; opacity: .75; }
    .sg-replybar button { border: 0; background: transparent; font-size: 16px; line-height: 1; cursor: pointer; }
</style>

<script>
(function () {
    'use strict';
    const base = window.SETU_UI_BASE || '';
    const R = {
        list: @json(route('groups.list')),
        g: (id, what) => base + '/walite/groups/' + id + '/' + what,
        numbers: (id) => base + '/walite/groups/numbers/' + id,
        share: @json(route('groups.share')),
        settings: @json(route('groups.settings.save')),
        dest: @json(route('shares.destination')),
        newStage: @json(route('shares.create-stage')),
        office: @json(route('groups.office.index')),
        leads: @json(route('walite.leads.search')),
        leadUrl: (id) => base + '/pipelines?lead_id=' + id,
    };
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const req = async (url, opt) => {
        const r = await fetch(url, Object.assign({ credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } }, opt || {}));
        const d = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(d.message || d.error || 'Something went wrong (' + r.status + ')');
        return d;
    };
    const post = (url, body) => req(url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) });
    const toast = (m, icon) => window.Swal ? Swal.fire({ toast: true, position: 'bottom-end', icon: icon || 'success', title: m, timer: 2800, showConfirmButton: false }) : alert(m);
    const initials = (s) => String(s || '?').replace(/[^\p{L}\p{N} ]/gu, '').trim().split(/\s+/).slice(0, 2).map((w) => w[0] || '').join('').toUpperCase() || '#';
    const HUES = [12, 32, 160, 190, 210, 260, 290, 330, 100, 45];
    const hue = (s) => { let h = 0; for (const c of String(s)) h = (h * 31 + c.charCodeAt(0)) >>> 0; return HUES[h % HUES.length]; };
    const timeShort = (iso) => {
        if (!iso) return '';
        const d = new Date(iso), now = new Date();
        if (d.toDateString() === now.toDateString()) return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        const y = new Date(now); y.setDate(now.getDate() - 1);
        if (d.toDateString() === y.toDateString()) return 'Yesterday';
        return d.toLocaleDateString([], { day: '2-digit', month: '2-digit', year: '2-digit' });
    };

    const el = { root: document.getElementById('sg'), items: document.getElementById('sgItems'), thread: document.getElementById('sgThread'), info: document.getElementById('sgInfo'), q: document.getElementById('sgQ') };
    let groups = [], filter = 'all', current = null, lastId = 0, poll = null;
    const msgById = new Map();   // group message id -> message, for the Reply button
    let replyTo = null;          // { id, who, preview } while replying

    /* ---------------- list ---------------- */
    async function loadList() {
        try { groups = (await req(R.list + '?q=' + encodeURIComponent(el.q.value.trim()))).groups; } catch (e) { el.items.innerHTML = '<div class="wa-empty">' + esc(e.message) + '</div>'; return; }
        renderList();
    }
    function renderList() {
        const rows = groups.filter((g) => filter === 'all' || (filter === 'unread' && g.unread) || (filter === 'lead' && g.lead));
        if (!rows.length) {
            el.items.innerHTML = groups.length ? '<div class="wa-empty">No groups match.</div>'
                : '<div class="wa-empty">No shared groups yet.<br><button type="button" class="btn btn-sm btn-success mt-2" data-open-choose>Choose groups to share</button></div>';
            return;
        }
        el.items.innerHTML = rows.map((g) => `<button type="button" class="wa-item ${current === g.id ? 'is-on' : ''} ${g.unread ? 'has-unread' : ''}" data-g="${g.id}">
            <span class="wa-av sg-av" style="--h:${hue(g.subject)}">${esc(initials(g.subject))}<img src="${base}/walite/groups/avatar/${g.id}" alt="" loading="lazy" onerror="this.remove()"></span>
            <span class="wa-item-body">
                <span class="wa-row"><span class="wa-name">${esc(g.subject)}</span><span class="wa-time">${timeShort(g.time)}</span></span>
                <span class="wa-row"><span class="wa-prev">${esc(g.preview || g.size + ' members')}</span>${g.unread ? `<span class="wa-count">${g.unread}</span>` : ''}</span>
                ${g.lead ? `<span class="wa-lead"><i>●</i> Lead: ${esc(g.lead.title)}</span>` : ''}
            </span></button>`).join('');
    }
    el.items.addEventListener('click', (e) => { const b = e.target.closest('[data-g]'); if (b) open(+b.dataset.g); });
    let qt; el.q.addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(loadList, 250); });
    el.root.querySelectorAll('.wa-chips button').forEach((b) => b.addEventListener('click', () => {
        el.root.querySelectorAll('.wa-chips button').forEach((x) => x.classList.toggle('is-on', x === b));
        filter = b.dataset.f; renderList();
    }));

    /* ---------------- thread ---------------- */
    const tickHtml = (m) => m.me ? `<span class="wa-tick ${m.status === 'read' || m.status === 'played' ? 'read' : ''}" data-s="${esc(m.status || '')}">${m.status === 'sent' || !m.status ? '✓' : '✓✓'}</span>` : '';
    function quoteHtml(r) {
        if (!r) return '';
        const who = r.sender || (r.from_me ? 'You' : 'Earlier message');
        return `<a class="sg-quote" href="#" ${r.message_id ? `data-quote="${r.message_id}"` : ''} title="Replied to this message"><b>↩ ${esc(who)}</b><span>${esc(r.preview || r.text || r.quoted_text || 'Earlier message')}</span></a>`;
    }
    function startReply(id) {
        const m = msgById.get(id);
        const f = document.getElementById('sgForm');
        if (!m || !f) return;
        const preview = m.text || (m.media && m.media.name ? '📄 ' + m.media.name : (m.type && m.type !== 'text' ? m.type : 'Message'));
        replyTo = { id, who: m.me ? 'You' : m.who, preview };
        let bar = document.getElementById('sgReplyBar');
        if (!bar) { f.insertAdjacentHTML('beforebegin', '<div class="sg-replybar" id="sgReplyBar"></div>'); bar = document.getElementById('sgReplyBar'); }
        bar.hidden = false;
        bar.innerHTML = `<div><b>Replying to ${esc(replyTo.who)}</b><span>${esc(preview)}</span></div><button type="button" aria-label="Cancel reply" title="Cancel reply">×</button>`;
        bar.querySelector('button').addEventListener('click', cancelReply);
        f.querySelector('textarea').focus();
    }
    function cancelReply() {
        replyTo = null;
        const bar = document.getElementById('sgReplyBar');
        if (bar) { bar.hidden = true; bar.innerHTML = ''; }
    }
    function jumpTo(id) {
        const box = document.getElementById('sgMsgs');
        const target = box && box.querySelector('.wa-msg[data-m="' + id + '"]');
        if (!target) return;
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        target.classList.remove('sg-flash'); void target.offsetWidth; target.classList.add('sg-flash');
    }
    function bubble(m, prev) {
        msgById.set(m.id, m);
        const first = !prev || prev.me !== m.me || prev.who !== m.who || dayKey(prev.time) !== dayKey(m.time);
        const color = `hsl(${hue(m.phone || m.who)} 65% 38%)`;
        let media = '';
        if (m.media) {
            if ((m.media.mime || '').startsWith('image/')) media = `<a href="${esc(m.media.url)}" target="_blank" rel="noopener"><img src="${esc(m.media.url)}" alt="${esc(m.media.name || 'Photo')}" loading="lazy"></a>`;
            else if ((m.media.mime || '').startsWith('audio/')) media = `<audio controls preload="none" src="${esc(m.media.url)}"></audio>`;
            else if ((m.media.mime || '').startsWith('video/')) media = `<video controls preload="none" src="${esc(m.media.url)}" style="max-width:300px;width:100%"></video>`;
            else media = `<a class="sg-file" href="${esc(m.media.url)}" target="_blank" rel="noopener"><i class="fi fi-rr-document"></i> ${esc(m.media.name || 'File')}</a>`;
        } else if (m.type && m.type !== 'text' && !m.text) media = `<i class="sg-muted">${esc(m.type)}</i>`;
        const tick = tickHtml(m);
        const who = first ? (m.me ? `<span class="wa-who" style="color:var(--wa-sub)">${esc(m.who)}${m.via ? ' · ' + esc(m.via) : ''}</span>` : `<span class="wa-who" style="color:${color}">${esc(m.who)}${m.phone && !String(m.who).startsWith('+') ? ` <small class="sg-phone">+${esc(m.phone)}</small>` : ''}</span>`) : '';
        return (first && (!prev || dayKey(prev.time) !== dayKey(m.time)) ? `<div class="wa-day">${esc(dayLabel(m.time))}</div>` : '')
            + `<div class="wa-msg ${m.me ? 'me' : ''} ${first ? 'first' : ''} ${m.deleted ? 'sg-deleted' : ''}" data-m="${m.id}">${m.deleted ? '' : `<button type="button" class="sg-reply-btn" data-reply="${m.id}" title="Reply to this message" aria-label="Reply"><i class="fa-solid fa-reply"></i></button>`}${who}${m.deleted ? '' : quoteHtml(m.reply_to)}${m.deleted ? '' : media}${m.text ? (m.deleted ? '🚫 ' : '') + linkify(esc(m.text)) : ''}<span class="wa-meta">${m.edited && !m.deleted ? `<span class="sg-edited" title="${esc(m.original ? 'Original: ' + m.original : 'This message was edited')}">Edited</span>` : ''}${tick}${timeShort(m.time).includes(':') ? timeShort(m.time) : new Date(m.time).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</span></div>`;
    }
    const dayKey = (iso) => iso ? new Date(iso).toDateString() : '';
    const dayLabel = (iso) => { const d = new Date(iso), t = new Date(); if (d.toDateString() === t.toDateString()) return 'Today'; return d.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'short' }); };
    const linkify = (s) => s.replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>').replace(/\*([^*\n]+)\*/g, '<b>$1</b>');

    async function open(id) {
        current = id; renderList();
        el.root.classList.add('has-thread');
        el.thread.innerHTML = '<div class="wa-blank"><span>Loading…</span></div>';
        let d;
        try { d = await req(R.g(id, 'messages')); } catch (e) { el.thread.innerHTML = '<div class="wa-blank"><span>' + esc(e.message) + '</span></div>'; return; }
        const g = d.group;
        el.thread.innerHTML = `<div class="wa-top">
                <button type="button" class="wa-icon sg-back" aria-label="Back to groups"><i class="fi fi-rr-arrow-left"></i></button>
                <span class="wa-av sm sg-av" style="--h:${hue(g.subject)}">${esc(initials(g.subject))}<img src="${base}/walite/groups/avatar/${g.id}" alt="" loading="lazy" onerror="this.remove()"></span>
                <div class="wa-top-main" data-info><div class="wa-top-name">${esc(g.subject)}</div><div class="wa-top-sub">${g.size} members${d.posting_as ? ' · you write from ' + esc(d.posting_as) : ' · read only'}</div></div>
                ${g.lead ? `<a class="wa-top-btn" href="${esc(g.lead.url)}" title="Open the lead"><i class="fi fi-rr-briefcase"></i> ${esc(g.lead.title)}</a>` : ''}
                <button type="button" class="wa-icon" data-info title="Group info" aria-label="Group info"><i class="fi fi-rr-info"></i></button>
            </div>
            <div class="wa-msgs" id="sgMsgs">${d.messages.length ? '' : '<div class="wa-day">No messages saved yet — new messages appear here.</div>'}</div>
            ${d.can_post ? `<form class="wa-compose" id="sgForm">
                <label class="wa-icon" title="Attach a file" aria-label="Attach a file"><i class="fi fi-rr-clip"></i><input type="file" name="file" hidden></label>
                <textarea name="text" rows="1" placeholder="Message ${esc(g.subject)}" aria-label="Message"></textarea>
                <button class="wa-send" type="submit" aria-label="Send"><i class="fi fi-rr-paper-plane"></i></button></form><div class="wa-file" id="sgFile" hidden></div>`
                : `<div class="wa-note">${esc(d.read_only_reason)}</div>`}`;
        const box = document.getElementById('sgMsgs');
        cancelReply(); msgById.clear();
        box.addEventListener('click', (e) => {
            const r = e.target.closest('[data-reply]');
            if (r) { e.preventDefault(); if (document.getElementById('sgForm')) startReply(Number(r.dataset.reply)); return; }
            const q = e.target.closest('[data-quote]');
            if (q) { e.preventDefault(); jumpTo(Number(q.dataset.quote)); }
        });
        if (!d.can_post) box.classList.add('sg-readonly');
        box.insertAdjacentHTML('beforeend', d.messages.map((m, i) => bubble(m, d.messages[i - 1])).join(''));
        box.scrollTop = box.scrollHeight;
        box._last = d.messages[d.messages.length - 1] || null;
        lastId = box._last ? box._last.id : 0;
        const f = document.getElementById('sgForm');
        if (f) {
            const ta = f.querySelector('textarea');
            ta.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); f.requestSubmit(); } });
            ta.addEventListener('input', () => { ta.style.height = 'auto'; ta.style.height = Math.min(140, ta.scrollHeight) + 'px'; });
            f.querySelector('input[type=file]').addEventListener('change', (e) => { const fl = document.getElementById('sgFile'); const file = e.target.files[0]; fl.hidden = !file; fl.textContent = file ? 'Attached: ' + file.name : ''; });
            f.addEventListener('submit', send);
        }
        el.thread.querySelectorAll('[data-info]').forEach((b) => b.addEventListener('click', () => toggleInfo(true)));
        el.thread.querySelector('.sg-back').addEventListener('click', () => { el.root.classList.remove('has-thread'); current = null; renderList(); });
        if (!el.info.hidden) loadInfo();
        clearInterval(poll); poll = setInterval(refresh, {{ (int) config('walite.poll_ms', 5000) }});
        loadList();
    }
    async function refresh() {
        if (!current || document.hidden) return;
        const box = document.getElementById('sgMsgs');
        if (!box) return;
        let d;
        try { d = await req(R.g(current, 'messages')); } catch (e) { return; }
        // Update ✓ / ✓✓ / blue ✓✓ on messages already on screen
        d.messages.forEach((m) => {
            if (!m.me || m.id > lastId) return;
            const t = box.querySelector('.wa-msg.me[data-m="' + m.id + '"] .wa-tick');
            if (t && t.dataset.s !== (m.status || '')) t.outerHTML = tickHtml(m);
        });
        // Edited / deleted since drawn: redraw those bubbles in place (keeping their grouping).
        d.messages.forEach((m) => {
            if (m.id > lastId) return;
            const old = msgById.get(m.id);
            const node = box.querySelector('.wa-msg[data-m="' + m.id + '"]');
            if (!old || !node || (old.text === m.text && old.edited === m.edited && old.deleted === m.deleted)) return;
            const firstNow = node.classList.contains('first');
            const html = bubble(m, firstNow ? null : m).replace(/^<div class="wa-day">.*?<\/div>/, '');
            node.outerHTML = html;
        });
        const fresh = d.messages.filter((m) => m.id > lastId);
        if (!fresh.length) return;
        const near = box.scrollHeight - box.scrollTop - box.clientHeight < 120;
        let prev = box._last;
        box.insertAdjacentHTML('beforeend', fresh.map((m) => { const h = bubble(m, prev); prev = m; return h; }).join(''));
        box._last = prev; lastId = prev.id;
        if (near) box.scrollTop = box.scrollHeight;
        loadList();
    }
    async function send(e) {
        e.preventDefault();
        const f = e.target, btn = f.querySelector('.wa-send');
        const fd = new FormData(f);
        if (!String(fd.get('text') || '').trim() && !(fd.get('file') && fd.get('file').size)) return;
        if (replyTo) fd.append('reply_to_id', replyTo.id);
        btn.disabled = true;
        try {
            const d = await req(R.g(current, 'send'), { method: 'POST', body: fd });
            const box = document.getElementById('sgMsgs');
            box.insertAdjacentHTML('beforeend', bubble(d.message, box._last));
            box._last = d.message; lastId = Math.max(lastId, d.message.id);
            box.scrollTop = box.scrollHeight;
            f.reset(); f.querySelector('textarea').style.height = 'auto';
            cancelReply();
            const fl = document.getElementById('sgFile'); if (fl) fl.hidden = true;
            loadList();
        } catch (err) { toast(err.message, 'error'); }
        btn.disabled = false;
    }

    /* ---------------- group info ---------------- */
    function toggleInfo(on) {
        el.info.hidden = !on; el.root.classList.toggle('has-info', on);
        if (on) loadInfo();
    }
    async function loadInfo() {
        if (!current) return;
        el.info.innerHTML = '<div class="wa-info-top"><b>Group info</b></div><div class="wa-empty">Loading…</div>';
        let d;
        try { d = await req(R.g(current, 'info')); } catch (e) { el.info.innerHTML = '<div class="wa-empty">' + esc(e.message) + '</div>'; return; }
        const g = d.group;
        const team = d.members.filter((m) => m.user_id).length, leads = d.members.filter((m) => m.lead_id).length;
        el.info.innerHTML = `<div class="wa-info-top"><button type="button" class="wa-icon" data-close-info aria-label="Close group info"><i class="fi fi-rr-cross-small"></i></button><b>Group info</b></div>
            <div class="wa-info-hero"><span class="wa-av sg-av" style="--h:${hue(g.subject)}">${esc(initials(g.subject))}<img src="${base}/walite/groups/avatar/${g.id}" alt="" loading="lazy" onerror="this.remove()"></span><h5>${esc(g.subject)}</h5><div>Group · ${g.size} members</div>
                ${g.description ? `<p class="sg-desc">${esc(g.description)}</p>` : ''}</div>
            <div class="wa-sec"><h6>Lead</h6>
                ${g.lead ? `<div class="wa-kv"><a href="${esc(g.lead.url)}"><b>${esc(g.lead.title)}</b></a>${d.can_link ? '<button type="button" class="sg-link-btn" data-unlink>Unlink</button>' : ''}</div>
                    <div class="sg-muted mt-1">${d.shared_with.length ? 'Shared with ' + d.shared_with.map(esc).join(', ') : 'Not shared with anyone yet (no colleague in the group, or shared leads are off).'}</div>`
                : (d.can_link ? `<div class="sg-muted mb-1">Link this group to a lead: its messages show in the lead's timeline and colleagues in the group share the lead.</div>
                    <div class="sg-lead-search"><input type="search" class="form-control form-control-sm" placeholder="Search lead by name, phone or #id" aria-label="Search lead" data-lead-q><div class="sg-lead-res" data-lead-res></div></div>` : '<div class="sg-muted">Not linked to a lead.</div>')}
            </div>
            <div class="wa-sec"><h6>${d.members.length} members · ${team} colleague${team === 1 ? '' : 's'} · ${leads} lead${leads === 1 ? '' : 's'}</h6>
                <div class="sg-members">${d.members.map((m) => `<div class="sg-member">
                    <span class="wa-av sm sg-av" style="--h:${hue(m.phone || m.name)}">${esc(initials(m.name))}</span>
                    <span class="sg-member-main"><span class="sg-member-name">${esc(m.name)}${m.admin ? ' <span class="sg-tag">Group admin</span>' : ''}</span>
                        <small>${m.phone ? '+' + esc(m.phone) : ''}</small>
                        <span class="sg-member-tags">${m.user ? `<span class="sg-tag is-team" title="Colleague in the CRM">Team · ${esc(m.user)}</span>` : ''}${m.office ? `<span class="sg-tag is-office" title="Office / company member: never a lead">Office${m.office_id ? ` <button type="button" class="sg-tag-x" data-unoffice="${m.office_id}" aria-label="Remove office mark">×</button>` : ''}</span>` : ''}${m.lead_id ? `<a class="sg-tag is-lead" href="${esc(R.leadUrl(m.lead_id))}">Lead · ${esc(m.lead)}</a>` : ''}
                        ${!m.user && !m.office && m.phone ? `<button type="button" class="sg-tag is-officebtn" data-office="${m.id}" title="A colleague: never make a lead from this number">Mark as office</button>` : ''}
                        ${!m.user && !m.office && !m.lead_id && m.phone ? `<button type="button" class="sg-tag is-add" data-mk-lead="${m.id}">+ Create lead</button>` : ''}</span></span></div>`).join('') || '<div class="sg-muted">Members appear after the next sync from WhatsApp.</div>'}</div>
            </div>
            <div class="wa-sec"><h6>Our numbers in this group</h6>
                ${d.numbers.map((n) => `<div class="wa-kv"><span><i class="sg-dot ${n.connected ? 'is-on' : ''}"></i>${esc(n.name)}${n.owner ? ' · ' + esc(n.owner) : ''}</span><span>${n.shared ? 'shared it' : ''}</span></div>`).join('') || '<div class="sg-muted">None.</div>'}
            </div>
            ${d.can_manage ? `<div class="wa-sec"><h6>Admin</h6>
                <label class="sg-muted" for="sgPost">Posting number for colleagues without their own</label>
                <select class="form-select form-select-sm mb-2" id="sgPost"><option value="">None — members write from their own number</option>
                    ${d.numbers.map((n) => `<option value="${n.id}" ${g.posting_account_id === n.id ? 'selected' : ''}>${esc(n.name)}</option>`).join('')}</select>
                <label class="sg-check"><input type="checkbox" id="sgMedia" ${g.download_media ? 'checked' : ''}> Save photos and files</label>
                <div><button type="button" class="btn btn-sm btn-primary mt-2" id="sgPostSave">Save</button></div></div>` : ''}
            ${d.can_remove ? `<div class="wa-sec"><button type="button" class="sg-remove" data-remove-group><i class="fi fi-rr-trash"></i> Remove group from the CRM</button>
                <div class="sg-muted mt-1">Nobody in the CRM sees it any more and new messages are not saved. WhatsApp itself is not changed.</div></div>` : ''}`;
        el.info.querySelector('[data-close-info]').addEventListener('click', () => toggleInfo(false));
        const lq = el.info.querySelector('[data-lead-q]');
        if (lq) {
            let t; lq.addEventListener('input', () => { clearTimeout(t); t = setTimeout(async () => {
                const res = el.info.querySelector('[data-lead-res]');
                if (lq.value.trim().length < 2) { res.innerHTML = ''; return; }
                try { const r = await req(R.leads + '?q=' + encodeURIComponent(lq.value.trim())); res.innerHTML = r.leads.map((l) => `<button type="button" data-link="${l.id}">#${l.id} ${esc(l.title)}</button>`).join('') || '<div class="sg-muted">No lead found.</div>'; } catch (e) { res.innerHTML = '<div class="sg-muted">' + esc(e.message) + '</div>'; }
            }, 250); });
        }
        const ps = document.getElementById('sgPostSave');
        if (ps) ps.addEventListener('click', async () => {
            try { const r = await post(R.g(current, 'posting'), { posting_account_id: document.getElementById('sgPost').value || null, download_media: document.getElementById('sgMedia').checked }); toast(r.message); open(current); } catch (e) { toast(e.message, 'error'); }
        });
    }
    async function removeGroup() {
        const head = document.querySelector('#sgThread .wa-top-name');
        const name = head ? head.textContent : 'this group';
        const hasLead = !!el.info.querySelector('[data-unlink]');
        let opts = { delete_messages: false, delete_lead: false };
        if (window.Swal) {
            const r = await Swal.fire({
                title: 'Remove "' + name + '"?',
                html: '<p style="font-size:14px;text-align:left">The group leaves the CRM for everyone: it is no longer listed, new messages are not saved, and colleagues lose the lead it shared with them. The group on WhatsApp stays as it is.</p>'
                    + '<label style="display:flex;gap:8px;align-items:center;font-size:14px;margin-top:8px"><input type="checkbox" id="sgRmMsg"> Also delete the messages and files saved in the CRM</label>'
                    + (hasLead ? '<label style="display:flex;gap:8px;align-items:center;font-size:14px;margin-top:6px"><input type="checkbox" id="sgRmLead"> Also delete its lead from the pipeline</label>' : ''),
                icon: 'warning', showCancelButton: true, confirmButtonText: 'Remove group', cancelButtonText: 'Keep it', focusCancel: true, reverseButtons: true,
                customClass: { confirmButton: 'btn btn-danger mx-1', cancelButton: 'btn btn-light border mx-1' }, buttonsStyling: false,
                preConfirm: () => ({ delete_messages: document.getElementById('sgRmMsg').checked, delete_lead: !!(document.getElementById('sgRmLead') || {}).checked }),
            });
            if (!r.isConfirmed) return;
            opts = r.value;
        } else if (!confirm('Remove "' + name + '" from the CRM?')) return;
        try {
            const d = await post(R.g(current, 'remove'), opts);
            toast(d.message);
            current = null; toggleInfo(false); el.root.classList.remove('has-thread');
            el.thread.innerHTML = '<div class="wa-blank"><span>Group removed.</span></div>';
            clearInterval(poll); loadList();
        } catch (err) { toast(err.message, 'error'); }
    }
    async function infoClick(e) {
        if (e.target.closest('[data-remove-group]')) { e.stopImmediatePropagation(); return removeGroup(); }
        const of = e.target.closest('[data-office]'), uo = e.target.closest('[data-unoffice]');
        if (of || uo) {
            e.stopImmediatePropagation();
            try {
                const r = of ? await post(R.office, { member_id: +of.dataset.office })
                    : await req(R.office + '/' + uo.dataset.unoffice, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
                toast(r.message); loadInfo(); loadOffice();
            } catch (err) { toast(err.message, 'error'); }
            return;
        }
        const link = e.target.closest('[data-link]'), un = e.target.closest('[data-unlink]'), mk = e.target.closest('[data-mk-lead]');
        if (!link && !un && !mk) return;
        e.stopImmediatePropagation();
        try {
            if (link || un) { const r = await post(R.g(current, 'link'), { lead_id: link ? +link.dataset.link : null }); toast(r.message); }
            if (mk) { mk.disabled = true; const r = await post(R.g(current, 'members/' + mk.dataset.mkLead + '/lead')); toast(r.message); }
            open(current);
        } catch (err) { toast(err.message, 'error'); if (mk) mk.disabled = false; }
    }

    el.info.addEventListener('click', infoClick);

    /* ---------------- sheets ---------------- */
    function sheet(id, on) {
        const s = document.getElementById(id); s.hidden = !on; document.body.classList.toggle('sg-sheet-open', on);
        if (on) setTimeout(() => (s.querySelector('input,select,button:not(.btn-close)') || s).focus(), 30);
    }
    document.querySelectorAll('.sg-sheet').forEach((s) => s.addEventListener('click', (e) => { if (e.target === s || e.target.closest('[data-close]')) { sheet(s.id, false); loadList(); } }));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') document.querySelectorAll('.sg-sheet:not([hidden])').forEach((s) => { sheet(s.id, false); loadList(); }); });
    document.addEventListener('click', (e) => { if (e.target.closest('[data-open-choose]')) openChoose(); });
    document.getElementById('sgChoose').addEventListener('click', openChoose);
    document.getElementById('sgSettings').addEventListener('click', () => sheet('sgSettingsSheet', true));

    let chooseNumber = null, chooseRows = [];
    function openChoose() {
        sheet('sgChooseSheet', true);
        const first = document.querySelector('#sgChooseSheet [data-number].is-on') || document.querySelector('#sgChooseSheet [data-number]');
        if (first) loadChoose(+first.dataset.number);
    }
    document.querySelectorAll('#sgChooseSheet [data-number]').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('#sgChooseSheet [data-number]').forEach((x) => x.classList.toggle('is-on', x === b));
        loadChoose(+b.dataset.number);
    }));
    async function loadChoose(id) {
        chooseNumber = id;
        const list = document.getElementById('sgChooseList');
        list.innerHTML = '<div class="wa-empty">Reading the groups of this number from WhatsApp…</div>';
        let d;
        try { d = await req(R.numbers(id)); } catch (e) { list.innerHTML = '<div class="wa-empty">' + esc(e.message) + '</div>'; return; }
        chooseRows = d.groups;
        list.dataset.auto = d.auto_share_all ? '1' : '';
        list.dataset.error = d.error || '';
        renderChoose();
    }
    function renderChoose() {
        const list = document.getElementById('sgChooseList');
        const q = (document.getElementById('sgChooseQ').value || '').toLowerCase();
        const rows = chooseRows.filter((g) => !q || g.subject.toLowerCase().includes(q));
        const shared = chooseRows.filter((g) => g.shared).length;
        list.innerHTML = (list.dataset.error ? `<div class="sg-warn">${esc(list.dataset.error)}</div>` : '')
            + `<div class="sg-muted sg-count">${chooseRows.length} groups · ${shared} shared</div>`
            + (rows.map((g) => `<label class="sg-choose">
                <span class="wa-av sm sg-av" style="--h:${hue(g.subject)}">${esc(initials(g.subject))}</span>
                <span class="sg-choose-main"><b>${esc(g.subject)}</b><small>${g.size} members${g.linked ? ' · linked to a lead' : ''}${g.removed ? ' · removed from the CRM — switch on to bring it back' : ''}</small></span>
                <span class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" data-share="${g.id}" ${g.shared ? 'checked' : ''} ${list.dataset.auto && !g.removed ? 'disabled' : ''} aria-label="Share ${esc(g.subject)}"></span></label>`).join('')
            || '<div class="wa-empty">No groups on this number.</div>');
    }
    const cq = document.getElementById('sgChooseQ'); if (cq) cq.addEventListener('input', renderChoose);
    const cl = document.getElementById('sgChooseList');
    if (cl) cl.addEventListener('change', async (e) => {
        const box = e.target.closest('[data-share]'); if (!box) return;
        box.disabled = true;
        try {
            const r = await post(R.share, { account_id: chooseNumber, group_id: +box.dataset.share, shared: box.checked });
            const row = chooseRows.find((g) => g.id === +box.dataset.share); if (row) row.shared = box.checked;
            toast(r.message); renderChoose();
        } catch (err) { box.checked = !box.checked; toast(err.message, 'error'); box.disabled = false; }
    });

    document.getElementById('sgDestSave').addEventListener('click', async () => {
        try { const r = await post(R.dest, { stage_id: document.getElementById('sgDest').value || null, move_existing: document.getElementById('sgDestMove').checked }); toast(r.message); } catch (e) { toast(e.message, 'error'); }
    });
    document.getElementById('sgNewStage').addEventListener('click', async () => {
        try { const r = await post(R.newStage, { pipeline_id: +document.getElementById('sgNewStagePipe').value, name: document.getElementById('sgNewStageName').value }); toast(r.message); setTimeout(() => location.reload(), 900); } catch (e) { toast(e.message, 'error'); }
    });
    async function loadOffice() {
        const box = document.getElementById('sgOffList'); if (!box) return;
        try {
            const d = await req(R.office);
            box.innerHTML = d.office.length ? d.office.map((o) => `<div class="sg-office-row"><span><b>${esc(o.name || 'Office')}</b> <small>+${esc(o.phone)}</small></span><button type="button" class="btn btn-sm btn-light border" data-unoffice="${o.id}">Remove</button></div>`).join('')
                : '<div class="sg-muted">No numbers marked yet. You can also mark people from a group\'s member list.</div>';
        } catch (e) { box.innerHTML = '<div class="sg-muted">' + esc(e.message) + '</div>'; }
    }
    document.getElementById('sgOffAdd').addEventListener('click', async () => {
        try { const r = await post(R.office, { phone: document.getElementById('sgOffPhone').value, name: document.getElementById('sgOffName').value }); toast(r.message); document.getElementById('sgOffPhone').value = ''; document.getElementById('sgOffName').value = ''; loadOffice(); } catch (e) { toast(e.message, 'error'); }
    });
    document.getElementById('sgOffList').addEventListener('click', async (e) => {
        const b = e.target.closest('[data-unoffice]'); if (!b) return;
        try { const r = await req(R.office + '/' + b.dataset.unoffice, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } }); toast(r.message); loadOffice(); } catch (err) { toast(err.message, 'error'); }
    });
    loadOffice();
    const co = document.getElementById('sgCompany');
    if (co) co.addEventListener('submit', async (e) => {
        e.preventDefault();
        const body = {}; new FormData(co).forEach((v, k) => { body[k] = v; });
        try { const r = await post(R.settings, body); toast(r.message); } catch (err) { toast(err.message, 'error'); }
    });

    loadList();
    const qs = new URLSearchParams(location.search);
    const want = +qs.get('group');
    if (want) open(want);
    if (qs.get('settings') === 'choose') openChoose();
    else if (qs.get('settings')) sheet('sgSettingsSheet', true);
    // closing a sheet opened from the menu leaves you on the groups list, with a clean address
    document.querySelectorAll('.sg-sheet').forEach((s) => s.addEventListener('click', (e) => {
        if ((e.target === s || e.target.closest('[data-close]')) && qs.get('settings')) history.replaceState(null, '', location.pathname);
    }));
    setInterval(() => { if (!current && !document.hidden) loadList(); }, 15000);
})();
</script>
@endsection
