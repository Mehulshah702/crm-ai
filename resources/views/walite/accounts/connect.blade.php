@extends(config('walite.layout'))

@section(config('walite.layout_section'))
<div class="container-fluid py-3" style="max-width: 860px">
    <div class="d-flex align-items-center gap-2 mb-3">
        <a href="{{ route('walite.accounts.index') }}" class="btn btn-sm btn-light border"><i class="fa-solid fa-arrow-left"></i></a>
        <h4 class="mb-0">{{ $account->name }}</h4>
        <span class="badge bg-{{ $account->statusColor() }}" id="wl-badge">{{ $account->statusLabel() }}</span>
    </div>

    @foreach (['success', 'error'] as $flash)
        @if (session($flash))
            <div class="alert alert-{{ $flash === 'error' ? 'danger' : 'success' }}">{{ session($flash) }}</div>
        @endif
    @endforeach

    <div class="card">
        <div class="card-body">
            <div class="row g-4 align-items-center">
                <div class="col-md-6">
                    <h5>Link this employee's WhatsApp</h5>
                    <ol class="small ps-3 mb-3">
                        <li>Open <b>WhatsApp</b> or <b>WhatsApp Business</b> on the employee's phone.</li>
                        <li>Tap <b>⋮ Menu</b> (Android) or <b>Settings</b> (iPhone) → <b>Linked devices</b>.</li>
                        <li>Tap <b>Link a device</b> and point the phone at the QR code.</li>
                    </ol>
                    <div class="small text-muted mb-2">
                        Can't scan? Use <b>Link with phone number</b>: type the number here, then on the phone tap
                        <b>Link with phone number instead</b> under the camera and enter the 8-character code.
                    </div>
                    <div class="small text-muted">
                        Chats from the last {{ (int) config('walite.history_days', 30) }} days are imported after linking (group chats are skipped).
                        The phone must go online at least once every 14 days to stay linked.
                    </div>
                </div>
                <div class="col-md-6 text-center">
                    <div id="wl-state" style="min-height: 320px" class="d-flex flex-column align-items-center justify-content-center gap-2">
                        @if ($account->isConnected())
                            <div class="display-6 text-success"><i class="fa-solid fa-circle-check"></i></div>
                            <div class="fw-semibold">Connected{{ $account->phone ? ' as +'.$account->phone : '' }}</div>
                        @else
                            <button class="btn btn-success btn-lg" id="wl-start"><i class="fa-solid fa-qrcode"></i> Show QR code</button>
                            <button type="button" class="btn btn-link btn-sm" id="wl-pair-open"><i class="fa-solid fa-mobile-screen"></i> Link with phone number</button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        @if ($account->isConnected() || in_array($account->status, ['reconnecting', 'connecting', 'qr'], true))
        <div class="card-footer d-flex gap-2 justify-content-end">
            <a href="{{ route('walite.inbox') }}" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-inbox"></i> Open inbox</a>
            <form method="POST" action="{{ route('walite.accounts.logout', $account) }}" onsubmit="return confirm('Disconnect this WhatsApp from SetuCRM? Chat history stays in the CRM.');">
                @csrf
                <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-link-slash"></i> Disconnect</button>
            </form>
        </div>
        @endif
    </div>
</div>

<script>
(function () {
    const startUrl = @json(route('walite.accounts.start', $account));
    const pairUrl = @json(route('walite.accounts.pair', $account));
    const statusUrl = @json(route('walite.accounts.status', $account));
    const inboxUrl = @json(route('walite.inbox'));
    const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const state = document.getElementById('wl-state');
    const badge = document.getElementById('wl-badge');
    let timer = null, lastStatus = @json($account->status);

    const call = async (url, method, body) => {
        const headers = { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (body) headers['Content-Type'] = 'application/json';
        const res = await fetch(url, { method, credentials: 'same-origin', headers, body: body ? JSON.stringify(body) : undefined });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.error || data.message || 'Request failed');
        return data;
    };
    const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

    function render(d) {
        badge.className = 'badge bg-' + d.color;
        badge.textContent = d.label;
        if (d.status === 'qr' && d.pairing_code) {
            const code = String(d.pairing_code).toUpperCase();
            state.innerHTML = `<div class="small text-muted">On the phone: Linked devices → Link a device → <b>Link with phone number instead</b>, then enter</div>
                <div class="display-6 fw-bold font-monospace" style="letter-spacing:.15em">${esc(code.length === 8 ? code.slice(0, 4) + '-' + code.slice(4) : code)}</div>
                <div class="small text-muted">Enter it within about 2 minutes. Waiting…</div>`;
        } else if (d.status === 'qr' && d.qr) {
            state.innerHTML = `<img src="${d.qr}" alt="WhatsApp QR code" width="300" height="300" style="background:#fff;padding:8px;border-radius:8px">
                <div class="small text-muted">The code refreshes automatically. Waiting for scan…</div>`;
        } else if (d.status === 'connected') {
            clearInterval(timer);
            state.innerHTML = `<div class="display-6 text-success"><i class="fa-solid fa-circle-check"></i></div>
                <div class="fw-semibold">Connected${d.phone ? ' as +' + d.phone : ''}</div>
                <div class="small text-muted">Importing recent chats… new messages will appear in the Inbox and on each lead.</div>
                <a class="btn btn-sm btn-success mt-2" href="${inboxUrl}">Open inbox</a>`;
            if (lastStatus !== 'connected') setTimeout(() => location.reload(), 4000);
        } else if (d.status === 'qr_timeout' || d.status === 'logged_out' || d.status === 'idle') {
            clearInterval(timer);
            state.innerHTML = `<div class="small text-muted mb-2">${d.status === 'qr_timeout' ? 'The code expired.' : 'Not connected.'}</div>
                <button class="btn btn-success btn-lg" id="wl-start"><i class="fa-solid fa-qrcode"></i> Show QR code</button>
                <button type="button" class="btn btn-link btn-sm" id="wl-pair-open"><i class="fa-solid fa-mobile-screen"></i> Link with phone number</button>`;
            bindStart();
        } else {
            state.innerHTML = `<div class="spinner-border text-success"></div><div class="small text-muted">${String(d.label).replace(/</g, '&lt;')}</div>`;
        }
        lastStatus = d.status;
    }

    function poll() {
        clearInterval(timer);
        timer = setInterval(async () => {
            try { render(await call(statusUrl, 'GET')); } catch (e) { /* keep trying */ }
        }, 2500);
    }

    function bindStart() {
        const btn = document.getElementById('wl-start');
        if (btn) btn.addEventListener('click', async () => {
            btn.disabled = true;
            state.innerHTML = '<div class="spinner-border text-success"></div><div class="small text-muted">Generating QR code…</div>';
            try { render(await call(startUrl, 'POST')); poll(); }
            catch (e) { state.innerHTML = `<div class="alert alert-danger small">${esc(e.message)}</div>`; }
        });
        const open = document.getElementById('wl-pair-open');
        if (open) open.addEventListener('click', () => {
            state.innerHTML = `<form id="wl-pair" class="d-flex flex-column align-items-center gap-2" style="max-width:280px">
                    <label class="small text-muted" for="wl-pair-phone">WhatsApp number of the phone being linked</label>
                    <input class="form-control text-center" id="wl-pair-phone" inputmode="tel" placeholder="91 98765 43210" required>
                    <button class="btn btn-success w-100"><i class="fa-solid fa-key"></i> Get code</button>
                </form>`;
            const form = document.getElementById('wl-pair');
            form.querySelector('input').focus();
            form.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                const phone = form.querySelector('input').value;
                state.innerHTML = '<div class="spinner-border text-success"></div><div class="small text-muted">Getting a code from WhatsApp…</div>';
                try { render(await call(pairUrl, 'POST', { phone })); poll(); }
                catch (e) { state.innerHTML = `<div class="alert alert-danger small">${esc(e.message)}</div>`; }
            });
        });
    }

    bindStart();
    if (['connecting', 'qr', 'reconnecting'].includes(lastStatus)) poll();
})();
</script>
@endsection
