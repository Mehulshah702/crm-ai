@extends(config('social.layout'))

@section(config('social.layout_section'))
{{-- Inbox in WhatsApp Web style: chats | conversation | lead info. WhatsApp Lite, Instagram and Messenger together. --}}
<div class="wa {{ ($numbers->count() > 1 || $pipelines->count()) ? 'has-rail' : '' }}" id="ch">
    @if ($numbers->count() > 1 || $pipelines->count())
    {{-- Multi-WhatsApp: switch between numbers (each employee's WhatsApp) or a whole pipeline --}}
    <nav class="wa-rail" aria-label="WhatsApp numbers">
        <button type="button" class="wa-acc is-on" data-acc="" title="All chats"><span class="wa-acc-av all"><i class="fi fi-rr-comments"></i></span><small>All</small></button>
        @foreach ($numbers as $n)
            <button type="button" class="wa-acc {{ $n['status'] === 'removed' ? 'is-removed' : '' }}" data-acc="{{ $n['id'] }}"
                    title="{{ $n['name'] }}{{ $n['owner'] ? ' — '.$n['owner'] : '' }}{{ $n['phone'] ? ' · +'.$n['phone'] : '' }} ({{ $n['status'] }})">
                @php($who = $n['owner'] ?: $n['name'])
                <span class="wa-acc-av">{{ collect(preg_split('/\s+/', trim($who)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') }}<i class="wa-acc-dot is-{{ $n['status'] === 'connected' ? 'on' : 'off' }}"></i>
                    @if ($n['unread'])<b>{{ $n['unread'] > 99 ? '99+' : $n['unread'] }}</b>@endif</span>
                <small>{{ \Illuminate\Support\Str::limit($who, 11, '…') }}</small>
            </button>
        @endforeach
        @if ($pipelines->count())
            <span class="wa-rail-sep" aria-hidden="true"></span>
            @foreach ($pipelines as $pid => $pname)
                <button type="button" class="wa-acc" data-pipe="{{ $pid }}" title="All chats of the pipeline {{ $pname }}"><span class="wa-acc-av pipe"><i class="fi fi-rr-list"></i></span><small>{{ \Illuminate\Support\Str::limit($pname, 11, '…') }}</small></button>
            @endforeach
        @endif
    </nav>
    @endif
    <aside class="wa-list">
        <div class="wa-bar">
            @if (Route::has('groups.index') && $hasWa && (! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows('whatsapp_lite.groups')))
                <nav class="wa-switch" aria-label="WhatsApp"><a class="is-on" href="{{ route('social.chats', ['channel' => 'whatsapp']) }}" aria-current="page">Chats</a><a href="{{ route('groups.index') }}">Groups</a></nav>
            @else
                <b class="wa-title">Chats</b>
            @endif
            <span class="wa-scope" id="waScope"></span>
            <button type="button" class="wa-icon" id="waMax" title="Full screen inbox" aria-label="Full screen inbox"><i class="fi fi-rr-expand"></i></button>
        </div>
        <div class="wa-search"><i class="fi fi-rr-search"></i><input type="search" id="chQ" placeholder="Search name or number" aria-label="Search chats"></div>
        <div class="wa-chips" role="tablist" aria-label="Filter chats">
            <button class="is-on" data-ch="all">All</button>
            <button data-unread="1">Unread</button>
            @if ($hasWa)<button data-ch="whatsapp">WhatsApp</button>@endif
            <button data-ch="instagram">Instagram</button>
            <button data-ch="facebook">Messenger</button>
        </div>
        <div class="wa-items" id="chItems" aria-live="polite"><div class="wa-empty">Loading…</div></div>
        @if (! $channels)
            <a class="wa-connect" href="{{ route('social.integrations') }}"><i class="fi fi-rr-plus-small"></i> Connect Instagram or Facebook</a>
        @endif
    </aside>
    <section class="wa-thread" id="chThread">
        <div class="wa-blank">
            <div class="wa-blank-ic"><i class="fab fa-whatsapp"></i></div>
            <b>Setu inbox</b>
            <span>WhatsApp, Instagram and Messenger chats arrive here. Choose a chat to reply.<br>Messages are linked to their lead, and the lead's owner sees them.</span>
        </div>
    </section>
    <aside class="wa-info" id="waInfo" hidden></aside>
</div>

@include('social.partials.wa-style')
<style>
    /* WhatsApp swipe-reply: quoted message, hover Reply button, "Replying to" bar */
    #chMsgs .wa-msg { position: relative; }
    .ch-quote { display: block; border-left: 3px solid #25d366; background: rgba(0,0,0,.06); border-radius: 6px; padding: 4px 8px; margin: 2px 0 5px; font-size: 12px; line-height: 1.35; cursor: pointer; text-decoration: none; color: inherit; }
    .ch-quote b { display: block; font-size: 11px; color: #128c7e; }
    .ch-quote span { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; opacity: .8; }
    .ch-reply-btn { position: absolute; top: 4px; right: -26px; border: 0; background: var(--bs-body-bg, #fff); border-radius: 50%; width: 22px; height: 22px; font-size: 11px; box-shadow: 0 1px 3px rgba(0,0,0,.15); opacity: 0; transition: opacity .15s; cursor: pointer; }
    #chMsgs .wa-msg.me .ch-reply-btn { right: auto; left: -26px; }
    #chMsgs .wa-msg:hover .ch-reply-btn, .ch-reply-btn:focus { opacity: 1; }
    .ch-flash { animation: chFlash 1.4s ease; }
    @keyframes chFlash { 0%, 60% { box-shadow: 0 0 0 3px rgba(37,211,102,.55); } 100% { box-shadow: none; } }
    .ch-replybar { display: flex; align-items: center; gap: 8px; margin: 0 10px; padding: 6px 10px; border-left: 3px solid #25d366; background: rgba(0,0,0,.05); border-radius: 6px 6px 0 0; font-size: 12px; }
    .ch-replybar div { flex: 1; min-width: 0; }
    .ch-replybar b { display: block; font-size: 11px; color: #128c7e; }
    .ch-replybar span { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; opacity: .8; }
    .ch-edited { font-style: italic; cursor: help; margin-right: 4px; }
    #chMsgs .wa-msg.ch-deleted { font-style: italic; opacity: .75; }
    .ch-replybar button { border: 0; background: transparent; font-size: 16px; line-height: 1; cursor: pointer; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const CAN_AI = {!! json_encode(! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows('ai.use')) !!};
    const base = @json(url('/'));
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const linkify = (s) => esc(s).replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>').replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/_([^_\n]+)_/g, '<i>$1</i>');
    const icon = { whatsapp: 'fab fa-whatsapp', instagram: 'fab fa-instagram', facebook: 'fab fa-facebook-messenger' };
    const label = { whatsapp: 'WhatsApp', instagram: 'Instagram', facebook: 'Messenger' };
    const hm = (d) => d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    const fmt = (t) => {
        if (!t) return ''; const d = new Date(t), n = new Date(), y = new Date(); y.setDate(n.getDate() - 1);
        if (d.toDateString() === n.toDateString()) return hm(d);
        if (d.toDateString() === y.toDateString()) return 'Yesterday';
        return (n - d) < 6 * 864e5 ? d.toLocaleDateString([], { weekday: 'long' }) : d.toLocaleDateString([], { day: '2-digit', month: '2-digit', year: '2-digit' });
    };
    const dayLabel = (t) => { const d = new Date(t), n = new Date(), y = new Date(); y.setDate(n.getDate() - 1);
        return d.toDateString() === n.toDateString() ? 'Today' : d.toDateString() === y.toDateString() ? 'Yesterday' : d.toLocaleDateString([], { day: 'numeric', month: 'long', year: 'numeric' }); };
    const tick = (s) => s === 'read' || s === 'played' ? '<span class="wa-tick read">✓✓</span>' : s === 'delivered' ? '<span class="wa-tick">✓✓</span>' : s === 'failed' ? '<span class="wa-tick" style="color:#E5484D">!</span>' : s ? '<span class="wa-tick">✓</span>' : '';
    const initial = (n) => esc(((n || '?').replace(/[^\p{L}\p{N}]/gu, '').charAt(0) || '#').toUpperCase());
    let channel = 'all', unread = false, items = [], current = null, lastId = 0, lastFrom = null, file = null, account = '', pipeline = '';
    const msgById = new Map();   // WhatsApp message id -> message, for the Reply button
    let replyTo = null;          // { id, who, preview } while replying
    function quoteHtml(r) {
        if (!r) return '';
        const who = r.sender || (r.from_me ? 'You' : 'Earlier message');
        return `<a class="ch-quote" href="#" ${r.message_id ? `data-quote="${r.message_id}"` : ''} title="Replied to this message"><b>↩ ${esc(who)}</b><span>${esc(r.preview || r.text || r.quoted_text || 'Earlier message')}</span></a>`;
    }
    function startReply(id) {
        const m = msgById.get(id);
        const foot = document.getElementById('chFoot');
        if (!m || !foot || !document.getElementById('chText')) return;
        const preview = m.body || (m.media_name ? '📄 ' + m.media_name : (m.type && m.type !== 'text' ? m.type : 'Message'));
        replyTo = { id, who: m.from_me ? 'You' : (current && current.name) || 'Customer', preview };
        let bar = document.getElementById('chReplyBar');
        if (!bar) { foot.insertAdjacentHTML('afterbegin', '<div class="ch-replybar" id="chReplyBar"></div>'); bar = document.getElementById('chReplyBar'); }
        bar.hidden = false;
        bar.innerHTML = `<div><b>Replying to ${esc(replyTo.who)}</b><span>${esc(preview)}</span></div><button type="button" aria-label="Cancel reply" title="Cancel reply">×</button>`;
        bar.querySelector('button').addEventListener('click', cancelReply);
        document.getElementById('chText').focus();
    }
    function cancelReply() {
        replyTo = null;
        const bar = document.getElementById('chReplyBar');
        if (bar) { bar.hidden = true; bar.innerHTML = ''; }
    }
    document.addEventListener('click', (e) => {
        const box = document.getElementById('chMsgs');
        if (!box || !box.contains(e.target)) return;
        const r = e.target.closest('[data-reply]');
        if (r) { e.preventDefault(); startReply(Number(r.dataset.reply)); return; }
        const q = e.target.closest('[data-quote]');
        if (q) {
            e.preventDefault();
            const t = box.querySelector('.wa-msg[data-id="' + q.dataset.quote + '"]');
            if (t) { t.scrollIntoView({ behavior: 'smooth', block: 'center' }); t.classList.remove('ch-flash'); void t.offsetWidth; t.classList.add('ch-flash'); }
        }
    });
    const $wa = document.getElementById('ch'), $items = document.getElementById('chItems'), $thread = document.getElementById('chThread'), $info = document.getElementById('waInfo');

    async function load() {
        const q = new URLSearchParams({ channel, q: document.getElementById('chQ').value.trim(), filter: unread ? 'unread' : '', account, pipeline });
        const d = await fetch(base + '/chats/list?' + q, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).catch(() => null);
        if (!d) return;
        items = d.items;
        $items.innerHTML = items.length ? items.map((i) => `<button type="button" class="wa-item ${current && current.key === i.key ? 'is-on' : ''} ${i.unread ? 'has-unread' : ''}" data-key="${i.key}">
            <span class="wa-av">${initial(i.name)}${i.avatar ? `<img src="${esc(i.avatar)}" alt="" loading="lazy" onerror="this.remove()">` : ''}<span class="wa-ch ${i.channel}"><i class="${icon[i.channel]}"></i></span></span>
            <span class="wa-item-body"><span class="wa-row"><span class="wa-name">${esc(i.name)}</span><span class="wa-time">${fmt(i.time)}</span></span>
            <span class="wa-row"><span class="wa-prev">${esc(i.preview || '')}</span>${i.unread ? `<span class="wa-count">${i.unread}</span>` : ''}</span>
            ${i.lead_title ? `<span class="wa-lead d-block"><i>●</i> ${esc(i.lead_title)}${i.account ? ' · ' + esc(i.account) : ''}</span>` : (i.account ? `<span class="wa-lead d-block">${esc(i.account)}</span>` : '')}</span></button>`).join('')
            : `<div class="wa-empty">${unread ? 'No unread chats.' : 'No chats' + (channel !== 'all' ? ' on ' + label[channel] : '') + ' yet.'}</div>`;
    }
    function bubble(m, ch) {
        let media = '';
        if (m.media_url && (String(m.media_mime || '').startsWith('image/') || m.type === 'image' || m.type === 'sticker')) media = `<a href="${esc(m.media_url)}" target="_blank" rel="noopener"><img src="${esc(m.media_url)}" alt=""></a>`;
        else if (m.media_url && (m.type === 'audio' || String(m.media_mime || '').startsWith('audio/'))) media = `<audio controls preload="none" src="${esc(m.media_url)}" style="max-width:260px;display:block;margin-bottom:4px"></audio>`;
        else if (m.media_url) media = `<a href="${esc(m.media_url)}" target="_blank" rel="noopener">📄 ${esc(m.media_name || 'Attachment')}</a><br>`;
        else if (m.media_missing) media = `<i>📎 ${esc(m.media_name || m.type || 'Attachment')}</i><br>`;
        const att = (m.attachments || []).map((a) => a.url ? `<a href="${esc(a.url)}" target="_blank" rel="noopener">📎 ${esc(a.type)}</a><br>` : '').join('');
        const first = lastFrom !== (m.from_me ? 'me' : 'them');
        lastFrom = m.from_me ? 'me' : 'them';
        const who = m.from_me && first && m.sender ? `<span class="wa-who">${esc(m.sender)}</span>` : '';
        // WhatsApp Lite chats: swipe-reply quote + Reply button.
        let quote = '', replyBtn = '';
        if (ch === 'whatsapp') {
            msgById.set(m.id, m);
            quote = quoteHtml(m.reply_to);
            if (!m.deleted) replyBtn = `<button type="button" class="ch-reply-btn" data-reply="${m.id}" title="Reply to this message" aria-label="Reply"><i class="fa-solid fa-reply"></i></button>`;
        }
        // Edited on WhatsApp: label it (hover = first text). Deleted for everyone: show it as deleted.
        const edited = m.edited && !m.deleted ? `<span class="ch-edited" title="${esc(m.original_body ? 'Original: ' + m.original_body : 'This message was edited')}">Edited</span>` : '';
        const text = m.deleted ? '🚫 ' + esc(m.body || 'This message was deleted') : linkify(m.body || '');
        return `<div class="wa-msg ${m.from_me ? 'me' : ''} ${first ? 'first' : ''} ${m.deleted ? 'ch-deleted' : ''}" data-id="${m.id}">${replyBtn}${who}${m.deleted ? '' : quote}${m.deleted ? '' : media}${att}${text}<span class="wa-meta" data-s="${esc(m.status || '')}">${edited}${m.time ? hm(new Date(m.time)) : ''}${m.from_me ? tick(m.status) : ''}</span></div>`;
    }
    /** Move ✓ → ✓✓ → blue ✓✓ on bubbles already on screen. statuses: { messageId: status } */
    function applyStatuses(box, statuses) {
        if (!statuses) return;
        Object.entries(statuses).forEach(([id, s]) => {
            const meta = box.querySelector('.wa-msg.me[data-id="' + id + '"] .wa-meta');
            if (!meta || meta.dataset.s === s) return;
            meta.dataset.s = s;
            const old = meta.querySelector('.wa-tick');
            if (old) old.remove();
            meta.insertAdjacentHTML('beforeend', tick(s));
        });
    }
    function urls(i) {
        return i.channel === 'whatsapp'
            ? { msgs: base + '/walite/chats/' + i.id + '/messages?mark_read=1', send: base + '/walite/chats/' + i.id + '/send' }
            : { msgs: base + '/chats/social/' + i.id + '/messages', send: base + '/chats/social/' + i.id + '/send' };
    }
    async function open(key) {
        const i = items.find((x) => x.key === key); if (!i) return;
        current = i; lastId = 0; lastFrom = null; file = null; replyTo = null; msgById.clear();
        $wa.classList.add('has-thread');
        $items.querySelectorAll('.wa-item').forEach((b) => b.classList.toggle('is-on', b.dataset.key === key));
        $thread.innerHTML = `<div class="wa-top">
            <button type="button" class="wa-icon d-md-none" data-back aria-label="Back to chats"><i class="fi fi-rr-arrow-left"></i></button>
            <span class="wa-av sm">${initial(i.name)}${i.avatar ? `<img src="${esc(i.avatar)}" alt="" loading="lazy" onerror="this.remove()">` : ''}<span class="wa-ch ${i.channel}"><i class="${icon[i.channel]}"></i></span></span>
            <div class="wa-top-main" data-info title="Lead details"><div class="wa-top-name">${esc(i.name)}</div><div class="wa-top-sub">${esc([i.sub, label[i.channel] + (i.account ? ' · ' + i.account : ''), i.lead_title ? 'Lead: ' + i.lead_title : ''].filter(Boolean).join(' · '))}</div></div>
            ${i.lead_id && CAN_AI ? `<button type="button" class="wa-top-btn ai" data-ai title="Ask Setu AI about this chat">✨ AI</button>` : ''}
            ${i.lead_id ? `<a class="wa-top-btn" href="${base}/pipelines?lead_id=${i.lead_id}">Open lead</a>` : ''}
            <button type="button" class="wa-icon" data-info aria-label="Lead details" title="Lead details"><i class="fi fi-rr-info"></i></button></div>
            <div class="wa-msgs" id="chMsgs"><div class="wa-empty">Loading…</div></div><div id="chSuggest"></div><div id="chFoot"></div>`;
        await fetchMsgs(true);
        load();
        if (!$info.hidden || window.innerWidth >= 1400) showInfo();
    }
    async function fetchMsgs(first) {
        if (!current) return;
        const u = urls(current);
        const d = await fetch(u.msgs + (lastId ? (u.msgs.includes('?') ? '&' : '?') + 'after_id=' + lastId : ''), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).catch(() => null);
        if (!d || !current) return;
        const box = document.getElementById('chMsgs');
        if (!box) return;
        if (first) box.innerHTML = '';
        let day = first ? '' : box.dataset.day || '';
        const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
        (d.messages || []).forEach((m) => {
            if (box.querySelector('[data-id="' + m.id + '"]')) return;
            const dd = m.time ? new Date(m.time).toDateString() : '';
            if (dd && dd !== day) { box.insertAdjacentHTML('beforeend', `<div class="wa-day">${dayLabel(m.time)}</div>`); day = dd; lastFrom = null; }
            box.insertAdjacentHTML('beforeend', bubble(m, current.channel));
            lastId = Math.max(lastId, m.id);
        });
        applyStatuses(box, d.statuses);
        // Messages edited / deleted since they were drawn: redraw them in place (keeping their grouping).
        (d.changed || []).forEach((m) => {
            const el = box.querySelector('.wa-msg[data-id="' + m.id + '"]');
            const old = msgById.get(m.id);
            if (!el || (old && old.body === m.body && old.edited === m.edited && old.deleted === m.deleted)) return;
            const saved = lastFrom;
            lastFrom = el.classList.contains('first') ? null : (m.from_me ? 'me' : 'them');
            el.outerHTML = bubble(m, current.channel);
            lastFrom = saved;
        });
        box.dataset.day = day;
        if (first && !(d.messages || []).length) box.innerHTML = '<div class="wa-empty">No messages yet.</div>';
        if (first || (atBottom && (d.messages || []).length)) box.scrollTop = box.scrollHeight;
        if (first) composer(current.channel === 'whatsapp' ? current.can_reply : d.can_reply !== false, d.reply_note);
    }
    function composer(can, note) {
        const foot = document.getElementById('chFoot');
        if (!can) { foot.innerHTML = `<div class="wa-note">${esc(note || 'This conversation can no longer be answered from here.')}</div>`; return; }
        foot.innerHTML = `<div class="wa-file" id="chFile" hidden></div><div class="wa-compose">
            ${current.channel === 'whatsapp' ? '<label class="wa-icon mb-0" title="Attach a file" style="cursor:pointer"><i class="fi fi-rr-clip"></i><input type="file" hidden id="chPick"></label>' : ''}
            ${current.lead_id && CAN_AI ? '<button type="button" class="wa-icon" id="chSuggestBtn" title="Suggest a reply with AI" aria-label="Suggest a reply with AI" style="color:var(--pro-ai,#6C4CF5)">✨</button>' : ''}
            <textarea id="chText" rows="1" placeholder="Type a message" aria-label="Message"></textarea>
            <button class="wa-send" id="chSend" aria-label="Send"><i class="fi fi-rr-paper-plane"></i></button></div>`;
        const t = document.getElementById('chText');
        t.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } });
        t.addEventListener('input', () => { t.style.height = 'auto'; t.style.height = Math.min(140, t.scrollHeight) + 'px'; });
        document.getElementById('chSend').addEventListener('click', send);
        const sg = document.getElementById('chSuggestBtn');
        if (sg) sg.addEventListener('click', suggest);
        const pick = document.getElementById('chPick');
        if (pick) pick.addEventListener('change', () => { file = pick.files[0] || null; const f = document.getElementById('chFile'); f.hidden = !file; f.textContent = file ? '📎 ' + file.name : ''; });
        t.focus();
    }
    async function suggest() {
        const box = document.getElementById('chSuggest');
        box.innerHTML = '<div class="wa-suggest"><b>✨ Setu AI</b><div class="wa-sg-text">Reading the chat and the lead…</div></div>';
        try {
            const r = await fetch(base + '/pro/ai/reply', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ lead_id: current.lead_id }) });
            const d = await r.json();
            if (!r.ok) throw new Error(d.error || 'Failed');
            const opts = [d.text, d.alt].filter(Boolean);
            box.innerHTML = `<div class="wa-suggest"><b>✨ Suggested reply</b>${d.why ? ` <span style="color:var(--wa-sub);font-size:12px">— ${esc(d.why)}</span>` : ''}
                ${opts.map((o, k) => `<div class="wa-sg-text">${esc(o)}</div><button type="button" data-use="${k}">Use${opts.length > 1 ? ' this' : ''}</button>`).join('')}<button type="button" data-close-sg>Close</button></div>`;
            box.querySelectorAll('[data-use]').forEach((b) => b.addEventListener('click', () => { const t = document.getElementById('chText'); t.value = opts[+b.dataset.use]; t.dispatchEvent(new Event('input')); t.focus(); box.innerHTML = ''; }));
            box.querySelector('[data-close-sg]').addEventListener('click', () => { box.innerHTML = ''; });
        } catch (e) { box.innerHTML = `<div class="wa-suggest"><b>✨ Setu AI</b><div class="wa-sg-text">${esc(e.message)}</div><button type="button" onclick="this.closest('.wa-suggest').remove()">Close</button></div>`; }
    }
    async function send() {
        const t = document.getElementById('chText'); const text = t.value.trim();
        if (!current || (!text && !file)) return;
        const btn = document.getElementById('chSend'); btn.disabled = true;
        const fd = new FormData(); if (text) fd.append('text', text); if (file) fd.append('file', file);
        if (replyTo && current.channel === 'whatsapp') fd.append('reply_to_id', replyTo.id);
        const r = await fetch(urls(current).send, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body: fd });
        const d = await r.json().catch(() => ({}));
        btn.disabled = false;
        if (!r.ok) { Swal.fire({ icon: 'error', title: 'Not sent', text: d.error || d.message || 'Try again' }); return; }
        t.value = ''; t.style.height = ''; file = null; const f = document.getElementById('chFile'); if (f) { f.hidden = true; f.textContent = ''; }
        cancelReply();
        fetchMsgs(false); load();
    }
    async function showInfo() {
        if (!current) return;
        $info.hidden = false; $wa.classList.add('has-info');
        const i = current;
        $info.innerHTML = `<div class="wa-info-top"><button type="button" class="wa-icon" data-info-close aria-label="Close" style="margin:0"><i class="fi fi-rr-cross-small"></i></button><b>Lead details</b></div>
            <div class="wa-info-hero"><div class="wa-av">${initial(i.name)}${i.avatar ? `<img src="${esc(i.avatar)}" alt="" loading="lazy" onerror="this.remove()">` : ''}</div><h5>${esc(i.name)}</h5><div>${esc(i.sub || '')}</div></div><div id="waInfoBody"><div class="wa-empty">Loading…</div></div>`;
        const phone = i.channel === 'whatsapp' ? (i.sub || '') : '';
        const d = await fetch(base + '/pro/chat-info?' + new URLSearchParams({ lead_id: i.lead_id || '', phone }), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).catch(() => null);
        const body = document.getElementById('waInfoBody');
        if (!body || !d || current !== i) return;
        let h = '';
        if (d.lead) {
            const l = d.lead;
            h += `<div class="wa-sec"><h6>Lead</h6><div style="font-size:15px;margin-bottom:6px"><b>${esc(l.title)}</b></div>
                <div class="wa-kv"><span>Stage</span><span class="wa-stage">${esc(l.stage || '')}</span></div>
                <div class="wa-kv"><span>Pipeline</span><span>${esc(l.pipeline || '')}</span></div>
                <div class="wa-kv"><span>Owner</span><span>${esc(l.owner)}</span></div>
                ${l.company ? `<div class="wa-kv"><span>Company</span><span>${esc(l.company)}</span></div>` : ''}
                ${l.city ? `<div class="wa-kv"><span>Place</span><span>${esc(l.city)}</span></div>` : ''}
                ${l.value ? `<div class="wa-kv"><span>Value</span><span>₹${Number(l.value).toLocaleString('en-IN')}</span></div>` : ''}
                <div class="wa-kv"><span>Last activity</span><span>${esc(l.last_activity || '—')}${l.quiet_days >= 3 ? ` <b style="color:#E5484D">(${l.quiet_days}d)</b>` : ''}</span></div>
                ${l.tags && l.tags.length ? `<div class="wa-tags mt-2">${l.tags.map((t) => `<span>${esc(t)}</span>`).join('')}</div>` : ''}
                ${d.others && d.others.length ? `<div class="wa-warn"><b>Also in contact:</b> ${esc(d.others.join(', '))}. Coordinate with ${esc(l.owner)} before replying.</div>` : ''}</div>`;
            if (d.calls && d.calls.length) h += `<div class="wa-sec"><h6>Recent calls</h6>${d.calls.map((c) => `<div class="wa-kv"><span>${c.direction === 'in' ? '↙︎ In' : '↗︎ Out'} · ${esc(c.user)}</span><span>${new Date(c.time).toLocaleDateString([], { day: '2-digit', month: 'short' })}</span></div>${c.summary ? `<div style="font-size:12px;color:var(--wa-sub);margin-bottom:6px">${esc(c.summary)}</div>` : ''}`).join('')}</div>`;
        } else {
            h += `<div class="wa-sec"><h6>Lead</h6>This chat is not linked to a lead you can see.</div>`;
        }
        if (d.matches && d.matches.length) {
            h += `<div class="wa-sec"><h6>Same number in other leads</h6>${d.matches.map((m) => `<div class="wa-warn"><b>${esc(m.title)}</b><br>${m.mine ? 'Your lead' : 'Owner: ' + esc(m.owner)} · ${esc(m.pipeline || '')} › ${esc(m.stage || '')}
                ${m.can_open ? `<br><a href="${esc(m.url)}">Open</a>` : ''}</div>`).join('')}</div>`;
        }
        h += `<div class="wa-btns">${i.lead_id ? `<a href="${base}/pipelines?lead_id=${i.lead_id}"><i class="fi fi-rr-id-badge"></i> Open lead</a>
            ${CAN_AI ? '<button type="button" data-ai><span style="width:20px;text-align:center;color:var(--pro-ai,#6C4CF5)">✨</span> Ask AI about this customer</button>' : ''}` : ''}
            <button type="button" data-find><i class="fi fi-rr-users-alt"></i> Find this number in the company</button></div>`;
        body.innerHTML = h;
    }
    function hideInfo() { $info.hidden = true; $wa.classList.remove('has-info'); }

    $items.addEventListener('click', (e) => { const b = e.target.closest('.wa-item'); if (b) open(b.dataset.key); });
    $thread.addEventListener('click', (e) => {
        if (e.target.closest('[data-back]')) { $wa.classList.remove('has-thread'); current = null; hideInfo(); return; }
        if (e.target.closest('[data-info]')) { $info.hidden ? showInfo() : hideInfo(); return; }
        if (e.target.closest('[data-ai]') && window.SetuPro && current) SetuPro.toggleAi(true, current.lead_id);
    });
    $info.addEventListener('click', (e) => {
        if (e.target.closest('[data-info-close]')) hideInfo();
        if (e.target.closest('[data-ai]') && window.SetuPro && current) SetuPro.toggleAi(true, current.lead_id);
        if (e.target.closest('[data-find]') && window.SetuPro && current) SetuPro.openLookup((current.sub || current.name || '').replace(/^@/, ''));
    });
    document.querySelectorAll('.wa-chips button').forEach((b) => b.addEventListener('click', () => {
        if (b.dataset.unread) { unread = !unread; b.classList.toggle('is-on', unread); }
        else { channel = b.dataset.ch; document.querySelectorAll('.wa-chips [data-ch]').forEach((x) => x.classList.toggle('is-on', x === b)); }
        load();
    }));
    document.getElementById('waMax').addEventListener('click', () => {
        const on = $wa.classList.toggle('is-max');
        document.getElementById('waMax').innerHTML = on ? '<i class="fi fi-rr-compress"></i>' : '<i class="fi fi-rr-expand"></i>';
    });
    document.querySelectorAll('.wa-acc').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('.wa-acc').forEach((x) => x.classList.toggle('is-on', x === b));
        account = b.dataset.acc || ''; pipeline = b.dataset.pipe || '';
        document.getElementById('waScope').textContent = account || pipeline ? '· ' + (b.querySelector('small').textContent) : '';
        try { localStorage.setItem('setu_inbox_scope', JSON.stringify({ account, pipeline })); } catch (e) { /* not remembered */ }
        load();
    }));
    try {   // come back to the same number / pipeline
        const sc = JSON.parse(localStorage.getItem('setu_inbox_scope') || '{}');
        const b = sc.account ? document.querySelector('.wa-acc[data-acc="' + sc.account + '"]') : sc.pipeline ? document.querySelector('.wa-acc[data-pipe="' + sc.pipeline + '"]') : null;
        if (b) { document.querySelectorAll('.wa-acc').forEach((x) => x.classList.toggle('is-on', x === b)); account = sc.account || ''; pipeline = sc.pipeline || ''; document.getElementById('waScope').textContent = '· ' + b.querySelector('small').textContent; }
    } catch (e) { /* first visit */ }
    let qt; document.getElementById('chQ').addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(load, 300); });
    const startCh = new URLSearchParams(location.search).get('channel');
    if (startCh) { const b = document.querySelector('.wa-chips [data-ch="' + startCh + '"]'); if (b) b.click(); else load(); } else load();
    setInterval(() => { if (!document.hidden) { load(); fetchMsgs(false); } }, 6000);
});
</script>
@endsection
