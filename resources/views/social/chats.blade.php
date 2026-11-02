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
            <b class="wa-title">Chats</b><span class="wa-scope" id="waScope"></span>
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

<style>
:root { --wa-panel: #F0F2F5; --wa-bg: #EFEAE2; --wa-in: #FFFFFF; --wa-out: #D9FDD3; --wa-ink: #111B21; --wa-sub: #667781; --wa-line: #E9EDEF; --wa-green: #00A884; --wa-hover: #F5F6F6; --wa-sel: #F0F2F5; --wa-list: #FFFFFF; }
html[data-bs-theme="dark"] { --wa-panel: #202C33; --wa-bg: #0B141A; --wa-in: #202C33; --wa-out: #005C4B; --wa-ink: #E9EDEF; --wa-sub: #8696A0; --wa-line: #222D34; --wa-green: #00A884; --wa-hover: #202C33; --wa-sel: #2A3942; --wa-list: #111B21; }
.wa { position: fixed; top: var(--app-header-height, 66px); left: calc(var(--app-sidebar-width, 80px) + 8px); right: 12px; bottom: 10px; z-index: 5;
  display: grid; grid-template-columns: minmax(300px, 400px) minmax(0, 1fr); border-radius: 12px; overflow: hidden; border: 1px solid var(--wa-line);
  background: var(--wa-list); color: var(--wa-ink); box-shadow: 0 6px 24px rgba(15, 42, 67, .08); }
@media (max-width: 1199.98px) { .wa { left: 8px; right: 8px; } }
.wa.has-info { grid-template-columns: minmax(300px, 400px) minmax(0, 1fr) 340px; }
.wa.has-rail { grid-template-columns: 72px minmax(300px, 400px) minmax(0, 1fr); }
.wa.has-rail.has-info { grid-template-columns: 72px minmax(300px, 400px) minmax(0, 1fr) 340px; }
.wa-rail { background: var(--wa-panel); border-right: 1px solid var(--wa-line); display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 10px 0; overflow-y: auto; min-height: 0; }
.wa-acc { border: 0; background: none; display: flex; flex-direction: column; align-items: center; gap: 3px; width: 64px; padding: 5px 0; border-radius: 10px; color: var(--wa-sub); }
.wa-acc:hover { background: rgba(0, 0, 0, .05); }
html[data-bs-theme="dark"] .wa-acc:hover { background: rgba(255, 255, 255, .06); }
.wa-acc small { font-size: 10.5px; line-height: 1.1; max-width: 62px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wa-acc-av { width: 42px; height: 42px; border-radius: 50%; background: #DFE5E7; color: #54656F; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 15px; position: relative; border: 2px solid transparent; }
html[data-bs-theme="dark"] .wa-acc-av { background: #374248; color: #D1D7DB; }
.wa-acc-av.all { background: rgba(0, 168, 132, .14); color: var(--wa-green); }
.wa-acc-av.pipe { border-radius: 12px; }
.wa-acc.is-on .wa-acc-av { border-color: var(--wa-green); }
.wa-acc.is-on small { color: var(--wa-ink); font-weight: 700; }
.wa-acc.is-removed { opacity: .55; }
.wa-acc-av b { position: absolute; top: -4px; right: -6px; background: var(--wa-green); color: #fff; font-size: 10px; border-radius: 9px; min-width: 18px; height: 18px; padding: 0 4px; display: flex; align-items: center; justify-content: center; }
.wa-acc-dot { position: absolute; bottom: -1px; right: -1px; width: 11px; height: 11px; border-radius: 50%; border: 2px solid var(--wa-panel); }
.wa-acc-dot.is-on { background: #25D366; } .wa-acc-dot.is-off { background: #8696A0; }
.wa-rail-sep { width: 32px; height: 1px; background: var(--wa-line); margin: 6px 0; flex: none; }
.wa-scope { font-size: 12px; color: var(--wa-sub); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 200px; }
.wa.is-max { top: 0; left: 0; right: 0; bottom: 0; border-radius: 0; z-index: 1040; border: 0; }
/* lists */
.wa-list { display: flex; flex-direction: column; min-height: 0; border-right: 1px solid var(--wa-line); background: var(--wa-list); }
.wa-bar { height: 59px; flex: none; display: flex; align-items: center; gap: 10px; padding: 0 16px; background: var(--wa-panel); }
.wa-title { font-size: 20px; font-weight: 700; }
.wa-icon { margin-left: auto; width: 36px; height: 36px; border-radius: 50%; border: 0; background: none; color: var(--wa-sub); display: inline-flex; align-items: center; justify-content: center; font-size: 16px; }
.wa-icon:hover { background: rgba(0, 0, 0, .06); color: var(--wa-ink); }
html[data-bs-theme="dark"] .wa-icon:hover { background: rgba(255, 255, 255, .08); }
.wa-search { margin: 8px 12px 4px; height: 36px; border-radius: 8px; background: var(--wa-panel); display: flex; align-items: center; gap: 10px; padding: 0 14px; color: var(--wa-sub); }
.wa-search input { border: 0; outline: 0; background: none; flex: 1; font-size: 14px; color: var(--wa-ink); }
.wa-chips { display: flex; gap: 6px; padding: 6px 12px 8px; flex-wrap: wrap; border-bottom: 1px solid var(--wa-line); }
.wa-chips button { border: 0; border-radius: 16px; background: var(--wa-panel); color: var(--wa-sub); font-size: 13px; padding: 4px 12px; }
.wa-chips button.is-on { background: rgba(0, 168, 132, .16); color: var(--wa-green); font-weight: 700; }
.wa-items { flex: 1; overflow-y: auto; min-height: 0; }
.wa-item { display: grid; grid-template-columns: 49px minmax(0, 1fr); gap: 12px; align-items: center; width: 100%; border: 0; background: none; text-align: left; padding: 0 0 0 13px; color: var(--wa-ink); }
.wa-item:hover { background: var(--wa-hover); }
.wa-item.is-on { background: var(--wa-sel); }
.wa-item-body { border-bottom: 1px solid var(--wa-line); padding: 11px 15px 11px 0; min-width: 0; }
.wa-row { display: flex; align-items: baseline; gap: 8px; }
.wa-name { font-size: 16px; flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-time { font-size: 12px; color: var(--wa-sub); flex: none; }
.wa-item.has-unread .wa-time { color: var(--wa-green); font-weight: 700; }
.wa-prev { font-size: 14px; color: var(--wa-sub); flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-count { background: var(--wa-green); color: #fff; font-size: 12px; font-weight: 700; border-radius: 10px; min-width: 20px; height: 20px; padding: 0 6px; display: inline-flex; align-items: center; justify-content: center; flex: none; }
.wa-lead { font-size: 12px; color: var(--wa-sub); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 1px; }
.wa-lead i { color: var(--wa-green); font-style: normal; }
.wa-av { width: 49px; height: 49px; border-radius: 50%; background: #DFE5E7; color: #FFFFFF; display: flex; align-items: center; justify-content: center; font-size: 19px; font-weight: 700; position: relative; flex: none; }
html[data-bs-theme="dark"] .wa-av { background: #6B7C85; }
.wa-av img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
.wa-av.sm { width: 40px; height: 40px; font-size: 16px; }
.wa-av .wa-ch { position: absolute; right: -2px; bottom: -2px; width: 18px; height: 18px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 10px; color: #fff; border: 2px solid var(--wa-list); }
.wa-ch.whatsapp { background: #25D366; } .wa-ch.instagram { background: #C13584; } .wa-ch.facebook { background: #0866FF; }
.wa-empty { padding: 34px 20px; text-align: center; color: var(--wa-sub); font-size: 14px; }
.wa-connect { display: block; padding: 12px 16px; font-size: 13px; text-decoration: none; border-top: 1px solid var(--wa-line); }
/* conversation */
.wa-thread { display: flex; flex-direction: column; min-width: 0; min-height: 0; background: var(--wa-bg); position: relative; }
.wa-thread::before { content: ''; position: absolute; inset: 0; opacity: .5; pointer-events: none;
  background-image: radial-gradient(rgba(0, 0, 0, .05) 1px, transparent 1.4px), radial-gradient(rgba(0, 0, 0, .035) 1px, transparent 1.4px); background-size: 22px 22px, 22px 22px; background-position: 0 0, 11px 11px; }
html[data-bs-theme="dark"] .wa-thread::before { background-image: radial-gradient(rgba(255, 255, 255, .04) 1px, transparent 1.4px), radial-gradient(rgba(255, 255, 255, .025) 1px, transparent 1.4px); }
.wa-blank { margin: auto; text-align: center; display: flex; flex-direction: column; align-items: center; gap: 10px; color: var(--wa-sub); max-width: 460px; font-size: 14px; line-height: 1.6; position: relative; }
.wa-blank b { font-size: 26px; font-weight: 300; color: var(--wa-ink); }
.wa-blank-ic { width: 84px; height: 84px; border-radius: 50%; background: rgba(0, 168, 132, .12); color: var(--wa-green); display: flex; align-items: center; justify-content: center; font-size: 42px; }
.wa-top { height: 59px; flex: none; display: flex; align-items: center; gap: 12px; padding: 0 12px 0 16px; background: var(--wa-panel); position: relative; z-index: 1; border-left: 1px solid var(--wa-line); }
.wa-top-main { min-width: 0; flex: 1; cursor: pointer; }
.wa-top-name { font-size: 16px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-top-sub { font-size: 13px; color: var(--wa-sub); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-top .wa-icon { margin-left: 0; }
.wa-top-btn { border: 0; background: none; color: var(--wa-sub); height: 36px; border-radius: 18px; padding: 0 10px; font-size: 13px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px; text-decoration: none; }
.wa-top-btn:hover { background: rgba(0, 0, 0, .06); color: var(--wa-ink); }
.wa-top-btn.ai { color: var(--pro-ai, #6C4CF5); }
.wa-msgs { flex: 1; overflow-y: auto; min-height: 0; padding: 14px 7% 10px; display: flex; flex-direction: column; gap: 2px; position: relative; z-index: 1; }
.wa-day { align-self: center; font-size: 12.5px; color: var(--wa-sub); background: var(--wa-in); border-radius: 8px; padding: 5px 12px; margin: 10px 0; box-shadow: 0 1px .5px rgba(11, 20, 26, .13); text-transform: uppercase; }
.wa-msg { max-width: min(560px, 72%); padding: 6px 7px 8px 9px; border-radius: 8px; font-size: 14.2px; line-height: 19px; white-space: pre-wrap; word-wrap: break-word;
  background: var(--wa-in); align-self: flex-start; box-shadow: 0 1px .5px rgba(11, 20, 26, .13); position: relative; margin-top: 2px; }
.wa-msg.me { align-self: flex-end; background: var(--wa-out); }
.wa-msg.first:not(.me) { border-top-left-radius: 0; margin-top: 8px; }
.wa-msg.first.me { border-top-right-radius: 0; margin-top: 8px; }
.wa-msg .wa-who { display: block; font-size: 12.5px; font-weight: 700; color: var(--wa-green); margin-bottom: 1px; }
.wa-msg .wa-meta { float: right; margin: 6px 0 -4px 10px; font-size: 11px; color: var(--wa-sub); display: inline-flex; align-items: center; gap: 3px; }
.wa-msg img { max-width: 300px; width: 100%; border-radius: 6px; display: block; margin-bottom: 4px; }
.wa-msg a { word-break: break-all; color: #027EB5; }
html[data-bs-theme="dark"] .wa-msg a { color: #53BDEB; }
.wa-tick { font-size: 12px; letter-spacing: -3px; margin-right: 2px; }
.wa-tick.read { color: #53BDEB; }
.wa-compose { flex: none; display: flex; align-items: flex-end; gap: 8px; padding: 8px 14px; background: var(--wa-panel); position: relative; z-index: 1; }
.wa-compose .wa-icon { margin: 0 0 2px; }
.wa-compose textarea { flex: 1; resize: none; border: 0; border-radius: 8px; padding: 10px 12px; font-size: 15px; background: var(--wa-in); color: var(--wa-ink); max-height: 140px; line-height: 20px; }
.wa-compose textarea:focus { outline: 0; }
.wa-send { width: 42px; height: 42px; border-radius: 50%; border: 0; background: var(--wa-green); color: #fff; display: inline-flex; align-items: center; justify-content: center; flex: none; font-size: 17px; }
.wa-send:disabled { opacity: .6; }
.wa-file { font-size: 12px; color: var(--wa-sub); padding: 4px 18px; background: var(--wa-panel); position: relative; z-index: 1; }
.wa-note { font-size: 13px; color: var(--wa-sub); padding: 12px 18px; background: var(--wa-panel); text-align: center; position: relative; z-index: 1; }
.wa-suggest { position: relative; z-index: 1; margin: 0 14px 6px; padding: 8px 12px; border-radius: 8px; background: var(--wa-in); border-left: 3px solid var(--pro-ai, #6C4CF5); font-size: 13px; }
.wa-suggest b { color: var(--pro-ai, #6C4CF5); font-size: 12px; }
.wa-suggest .wa-sg-text { white-space: pre-wrap; margin: 2px 0 6px; }
.wa-suggest button { border: 1px solid var(--pro-ai, #6C4CF5); color: var(--pro-ai, #6C4CF5); background: none; border-radius: 6px; font-size: 12px; font-weight: 700; padding: 1px 9px; margin-right: 4px; }
/* lead info */
.wa-info { border-left: 1px solid var(--wa-line); background: var(--wa-list); overflow-y: auto; min-height: 0; }
.wa-info-top { height: 59px; display: flex; align-items: center; gap: 12px; padding: 0 12px 0 20px; background: var(--wa-panel); }
.wa-info-top b { font-size: 16px; font-weight: 400; flex: 1; }
.wa-info-hero { text-align: center; padding: 22px 18px 16px; border-bottom: 8px solid var(--wa-panel); }
.wa-info-hero .wa-av { width: 96px; height: 96px; font-size: 36px; margin: 0 auto 10px; }
.wa-info-hero h5 { font-size: 19px; margin: 0; font-weight: 400; }
.wa-info-hero div { color: var(--wa-sub); font-size: 14px; }
.wa-sec { padding: 14px 20px; border-bottom: 8px solid var(--wa-panel); font-size: 14px; }
.wa-sec h6 { font-size: 13px; color: var(--wa-sub); font-weight: 400; margin: 0 0 8px; }
.wa-kv { display: flex; justify-content: space-between; gap: 10px; padding: 3px 0; }
.wa-kv span:first-child { color: var(--wa-sub); }
.wa-kv span:last-child { text-align: right; }
.wa-stage { display: inline-block; font-size: 12px; font-weight: 700; padding: 2px 10px; border-radius: 10px; background: rgba(0, 168, 132, .14); color: var(--wa-green); }
.wa-warn { background: rgba(232, 145, 45, .12); border-radius: 8px; padding: 8px 10px; font-size: 13px; margin-top: 6px; line-height: 1.45; }
.wa-warn b { color: #B86A10; }
html[data-bs-theme="dark"] .wa-warn b { color: #F3B060; }
.wa-tags { display: flex; flex-wrap: wrap; gap: 4px; }
.wa-tags span { font-size: 11px; border: 1px solid var(--wa-line); border-radius: 4px; padding: 0 6px; }
.wa-btns { display: flex; flex-direction: column; gap: 0; padding: 4px 0 16px; }
.wa-btns a, .wa-btns button { display: flex; align-items: center; gap: 14px; padding: 12px 22px; border: 0; background: none; color: var(--wa-ink); font-size: 15px; text-align: left; text-decoration: none; }
.wa-btns a:hover, .wa-btns button:hover { background: var(--wa-hover); }
.wa-btns i, .wa-btns svg { width: 20px; color: var(--wa-sub); text-align: center; }
@media (max-width: 900px) {
  .wa, .wa.has-info, .wa.has-rail, .wa.has-rail.has-info { grid-template-columns: 1fr; }
  .wa-rail { flex-direction: row; overflow-x: auto; padding: 6px; } .wa.has-thread .wa-rail { display: none; }
  .wa.has-thread .wa-list { display: none; } .wa:not(.has-thread) .wa-thread { display: none; }
  .wa .wa-info:not([hidden]) { position: absolute; inset: 0; z-index: 3; }
}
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
    const $wa = document.getElementById('ch'), $items = document.getElementById('chItems'), $thread = document.getElementById('chThread'), $info = document.getElementById('waInfo');

    async function load() {
        const q = new URLSearchParams({ channel, q: document.getElementById('chQ').value.trim(), filter: unread ? 'unread' : '', account, pipeline });
        const d = await fetch(base + '/chats/list?' + q, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).catch(() => null);
        if (!d) return;
        items = d.items;
        $items.innerHTML = items.length ? items.map((i) => `<button type="button" class="wa-item ${current && current.key === i.key ? 'is-on' : ''} ${i.unread ? 'has-unread' : ''}" data-key="${i.key}">
            <span class="wa-av">${i.avatar ? `<img src="${esc(i.avatar)}" alt="">` : initial(i.name)}<span class="wa-ch ${i.channel}"><i class="${icon[i.channel]}"></i></span></span>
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
        return `<div class="wa-msg ${m.from_me ? 'me' : ''} ${first ? 'first' : ''}" data-id="${m.id}">${who}${media}${att}${linkify(m.body || '')}<span class="wa-meta">${m.time ? hm(new Date(m.time)) : ''}${m.from_me ? tick(m.status) : ''}</span></div>`;
    }
    function urls(i) {
        return i.channel === 'whatsapp'
            ? { msgs: base + '/walite/chats/' + i.id + '/messages?mark_read=1', send: base + '/walite/chats/' + i.id + '/send' }
            : { msgs: base + '/chats/social/' + i.id + '/messages', send: base + '/chats/social/' + i.id + '/send' };
    }
    async function open(key) {
        const i = items.find((x) => x.key === key); if (!i) return;
        current = i; lastId = 0; lastFrom = null; file = null;
        $wa.classList.add('has-thread');
        $items.querySelectorAll('.wa-item').forEach((b) => b.classList.toggle('is-on', b.dataset.key === key));
        $thread.innerHTML = `<div class="wa-top">
            <button type="button" class="wa-icon d-md-none" data-back aria-label="Back to chats"><i class="fi fi-rr-arrow-left"></i></button>
            <span class="wa-av sm">${i.avatar ? `<img src="${esc(i.avatar)}" alt="">` : initial(i.name)}<span class="wa-ch ${i.channel}"><i class="${icon[i.channel]}"></i></span></span>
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
        const r = await fetch(urls(current).send, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body: fd });
        const d = await r.json().catch(() => ({}));
        btn.disabled = false;
        if (!r.ok) { Swal.fire({ icon: 'error', title: 'Not sent', text: d.error || d.message || 'Try again' }); return; }
        t.value = ''; t.style.height = ''; file = null; const f = document.getElementById('chFile'); if (f) { f.hidden = true; f.textContent = ''; }
        fetchMsgs(false); load();
    }
    async function showInfo() {
        if (!current) return;
        $info.hidden = false; $wa.classList.add('has-info');
        const i = current;
        $info.innerHTML = `<div class="wa-info-top"><button type="button" class="wa-icon" data-info-close aria-label="Close" style="margin:0"><i class="fi fi-rr-cross-small"></i></button><b>Lead details</b></div>
            <div class="wa-info-hero"><div class="wa-av">${i.avatar ? `<img src="${esc(i.avatar)}" alt="">` : initial(i.name)}</div><h5>${esc(i.name)}</h5><div>${esc(i.sub || '')}</div></div><div id="waInfoBody"><div class="wa-empty">Loading…</div></div>`;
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
