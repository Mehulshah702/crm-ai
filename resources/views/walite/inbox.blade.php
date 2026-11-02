@extends(config('walite.layout'))

@section(config('walite.layout_section'))
@include('walite.partials.assets')
<div class="container-fluid py-3 wl-wrap">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h4 class="mb-0"><i class="fa-brands fa-whatsapp text-success"></i> WhatsApp Inbox</h4>
        <a href="{{ route('walite.accounts.index') }}" class="btn btn-sm btn-outline-secondary ms-auto"><i class="fa-solid fa-mobile-screen"></i> Accounts</a>
    </div>

    @if ($accounts->isEmpty())
        <div class="alert alert-info">
            No WhatsApp account is assigned to you yet.
            @if ($isAdmin) <a href="{{ route('walite.accounts.create') }}">Add one</a>. @else Ask your admin to add one. @endif
        </div>
    @else
    <div class="card" style="height: calc(100vh - 190px); min-height: 520px;">
        <div class="row g-0 h-100">
            <div class="col-md-4 col-lg-3 border-end d-flex flex-column h-100" id="wl-left">
                <div class="p-2 border-bottom d-flex flex-column gap-2">
                    <input type="search" class="form-control form-control-sm" placeholder="Search name or number" id="wl-q">
                    <div class="d-flex gap-2">
                        <select class="form-select form-select-sm" id="wl-account">
                            @if ($accounts->count() > 1)<option value="">All accounts</option>@endif
                            @foreach ($accounts as $a)
                                <option value="{{ $a->id }}">{{ $a->name }}{{ $a->isConnected() ? '' : ' ('.$a->statusLabel().')' }}</option>
                            @endforeach
                        </select>
                        <select class="form-select form-select-sm" id="wl-filter" style="max-width: 120px">
                            <option value="">All</option>
                            <option value="unread">Unread</option>
                            <option value="unlinked">Not linked</option>
                        </select>
                    </div>
                </div>
                <div class="list-group list-group-flush overflow-auto flex-grow-1 wl-chatlist" id="wl-list">
                    <div class="wl-empty">Loading chats…</div>
                </div>
            </div>
            <div class="col-md-8 col-lg-9 d-flex flex-column h-100" id="wl-right">
                <div class="p-2 border-bottom d-flex flex-wrap align-items-center gap-2 d-none" id="wl-head">
                    <button class="btn btn-sm btn-light border d-md-none" id="wl-back"><i class="fa-solid fa-arrow-left"></i></button>
                    <div>
                        <div class="fw-semibold" id="wl-name"></div>
                        <div class="small text-muted" id="wl-sub"></div>
                    </div>
                    <div class="ms-auto d-flex align-items-center gap-2" id="wl-lead"></div>
                </div>
                <div class="flex-grow-1 d-flex flex-column" style="min-height:0" id="wl-box">
                    <div class="wl-empty">Select a chat</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Link to lead --}}
    <div class="modal fade" id="wl-link-modal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Link chat to a lead</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <input type="search" class="form-control mb-2" placeholder="Lead name, contact name, phone or lead ID" id="wl-lead-q">
                    <div class="list-group" id="wl-lead-results"><div class="small text-muted">Type at least 2 characters.</div></div>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

@if ($accounts->isNotEmpty())
<script>
(function () {
    const urls = {
        chats: @json(route('walite.chats')),
        messages: @json(route('walite.chats.messages', ['chat' => '__ID__'])),
        send: @json(route('walite.chats.send', ['chat' => '__ID__'])),
        link: @json(route('walite.chats.link', ['chat' => '__ID__'])),
        search: @json(route('walite.leads.search')),
    };
    const u = (k, id) => urls[k].replace('__ID__', id);
    const $ = (id) => document.getElementById(id);
    const list = $('wl-list'), q = $('wl-q'), accSel = $('wl-account'), filt = $('wl-filter');
    let chats = [], current = null, thread = null, listTimer = null;

    async function loadChats() {
        const p = new URLSearchParams({ q: q.value, account_id: accSel.value, filter: filt.value });
        try {
            const data = await WaLite.api(urls.chats + '?' + p.toString());
            chats = data.chats || [];
            renderList();
        } catch (e) {
            list.innerHTML = `<div class="wl-empty text-danger">${WaLite.esc(e.message)}</div>`;
        }
    }

    function renderList() {
        if (!chats.length) { list.innerHTML = '<div class="wl-empty">No chats yet. New WhatsApp messages will appear here.</div>'; return; }
        list.innerHTML = chats.map((c) => `
            <div class="list-group-item ${current && current.id === c.id ? 'active' : ''}" data-id="${c.id}">
                <div class="d-flex justify-content-between gap-2">
                    <span class="fw-semibold text-truncate">${WaLite.esc(c.name)}</span>
                    <small class="text-muted text-nowrap">${WaLite.shortTime(c.time)}</small>
                </div>
                <div class="d-flex justify-content-between gap-2 align-items-center">
                    <span class="wl-preview">${WaLite.esc(c.preview || '')}</span>
                    ${c.unread ? `<span class="badge rounded-pill bg-success">${c.unread}</span>` : ''}
                </div>
                <div class="small mt-1">
                    ${c.lead ? `<span class="badge bg-primary-subtle text-primary-emphasis">${WaLite.esc(c.lead.title)}</span>` : '<span class="badge bg-warning-subtle text-warning-emphasis">Not linked</span>'}
                    ${accSel.options.length > 1 && !accSel.value ? `<span class="text-muted ms-1">${WaLite.esc(c.account || '')}</span>` : ''}
                </div>
            </div>`).join('');
    }

    list.addEventListener('click', (e) => {
        const item = e.target.closest('[data-id]');
        if (!item) return;
        const chat = chats.find((c) => c.id === Number(item.dataset.id));
        if (chat) openChat(chat);
    });

    function header(c) {
        $('wl-head').classList.remove('d-none');
        $('wl-name').textContent = c.name;
        $('wl-sub').textContent = (c.phone ? '+' + c.phone : '') + (c.account ? '  ·  via ' + c.account : '');
        $('wl-lead').innerHTML = c.lead
            ? `<a class="btn btn-sm btn-outline-primary" href="${c.lead.url}" target="_blank"><i class="fa-solid fa-arrow-up-right-from-square"></i> ${WaLite.esc(c.lead.title)}</a>
               <button class="btn btn-sm btn-light border" data-relink title="Link to a different lead"><i class="fa-solid fa-link"></i></button>`
            : `<button class="btn btn-sm btn-warning" data-relink><i class="fa-solid fa-link"></i> Link to lead</button>`;
        const b = $('wl-lead').querySelector('[data-relink]');
        if (b) b.addEventListener('click', openLinkModal);
    }

    function openChat(c) {
        current = c;
        c.unread = 0;
        renderList();
        header(c);
        if (thread) thread.destroy();
        const box = $('wl-box');
        box.innerHTML = '<div style="flex:1;display:flex;flex-direction:column;min-height:0"></div>';
        thread = new WaLite.Thread(box.firstElementChild, {
            fetchUrl: u('messages', c.id),
            sendUrl: u('send', c.id),
            pollMs: {{ (int) config('walite.poll_ms', 5000) }},
            onData: (data) => { if (data.chat && current && data.chat.id === current.id) { Object.assign(current, data.chat, { unread: 0 }); header(current); } },
            onSent: () => loadChats(),
        });
        box.firstElementChild.firstElementChild.style.flex = '1';
        if (window.innerWidth < 768) { $('wl-left').classList.add('d-none'); $('wl-right').classList.remove('d-none'); }
    }

    $('wl-back').addEventListener('click', () => { $('wl-left').classList.remove('d-none'); });
    window.addEventListener('resize', () => { if (window.innerWidth >= 768) $('wl-left').classList.remove('d-none'); });

    // ---- link to lead ----
    const modalEl = $('wl-link-modal');
    const modal = window.bootstrap ? new bootstrap.Modal(modalEl) : null;
    function openLinkModal() {
        $('wl-lead-q').value = current && current.phone ? current.phone.slice(-10) : '';
        modal ? modal.show() : modalEl.classList.add('show', 'd-block');
        searchLeads();
        setTimeout(() => $('wl-lead-q').focus(), 300);
    }
    let st;
    $('wl-lead-q').addEventListener('input', () => { clearTimeout(st); st = setTimeout(searchLeads, 300); });
    async function searchLeads() {
        const term = $('wl-lead-q').value.trim();
        const box = $('wl-lead-results');
        if (term.length < 2) { box.innerHTML = '<div class="small text-muted">Type at least 2 characters.</div>'; return; }
        box.innerHTML = '<div class="small text-muted">Searching…</div>';
        try {
            const data = await WaLite.api(urls.search + '?q=' + encodeURIComponent(term));
            box.innerHTML = (data.leads || []).length
                ? data.leads.map((l) => `<button type="button" class="list-group-item list-group-item-action" data-lead="${l.id}">#${l.id} · ${WaLite.esc(l.title)}</button>`).join('')
                : '<div class="small text-muted">No matching leads.</div>';
        } catch (e) { box.innerHTML = `<div class="small text-danger">${WaLite.esc(e.message)}</div>`; }
    }
    $('wl-lead-results').addEventListener('click', async (e) => {
        const b = e.target.closest('[data-lead]');
        if (!b || !current) return;
        const fd = new FormData(); fd.append('lead_id', b.dataset.lead);
        try {
            const data = await WaLite.api(u('link', current.id), { method: 'POST', body: fd });
            Object.assign(current, data.chat); header(current); loadChats();
            modal ? modal.hide() : modalEl.classList.remove('show', 'd-block');
        } catch (err) { alert(err.message); }
    });

    let qt;
    q.addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(loadChats, 300); });
    accSel.addEventListener('change', loadChats);
    filt.addEventListener('change', loadChats);
    loadChats();
    listTimer = setInterval(() => { if (!document.hidden) loadChats(); }, 10000);
})();
</script>
@endif
@endsection
