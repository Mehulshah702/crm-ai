@extends('admin.layouts.admin')

@section('content')
<div class="py-3" style="max-width: 1100px">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h4 class="mb-0"><i class="fi fi-rr-envelope me-1"></i> Email Accounts</h4>
        <a href="{{ route('leadmail.templates.index') }}" class="btn btn-sm btn-outline-secondary ms-auto"><i class="fi fi-rr-document"></i> Email Templates</a>
    </div>

    @if (session('lm_ok'))<div class="alert alert-success small py-2">{{ session('lm_ok') }}</div>@endif
    @if (session('lm_error'))<div class="alert alert-danger small py-2">{{ session('lm_error') }}</div>@endif

    @if ($isAdmin)
    <div class="lm-connect">
        <a class="lm-connect-card is-primary" href="{{ route('leadmail.google.connect') }}" @unless ($googleReady) data-lm-setup @endunless>
            <span class="lm-connect-ico"><i class="fab fa-google"></i></span>
            <span><b>Connect with Google</b><small>Gmail or Google Workspace. Sign in once — no SMTP settings or app password.</small></span>
        </a>
        <button type="button" class="lm-connect-card" data-lm-new="smtp">
            <span class="lm-connect-ico"><i class="fi fi-rr-server"></i></span>
            <span><b>Other email (SMTP)</b><small>Zoho, Hostinger, Outlook or your own mail server.</small></span>
        </button>
        <button type="button" class="lm-connect-card" data-lm-new="test">
            <span class="lm-connect-ico"><i class="fi fi-rr-flask"></i></span>
            <span><b>Test mode</b><small>Nothing is delivered; the email is only saved on the lead.</small></span>
        </button>
    </div>
    <details class="lm-setup" id="lmSetup" @unless ($googleReady) open @endunless>
        <summary>{{ $googleReady ? 'Google sign-in setup (for your developer)' : 'How to set up Google sign-in on this server (one time, for your developer)' }}</summary>
        <ol>
            <li>In <b>Google Cloud Console</b>, open the project SetuCRM already uses for Google Drive (or create one).</li>
            <li><b>APIs &amp; Services → Library</b>: enable the <b>Gmail API</b>.</li>
            <li><b>OAuth consent screen</b>: add the scope <code>https://www.googleapis.com/auth/gmail.send</code>.</li>
            <li><b>Credentials</b> → your OAuth client → <b>Authorised redirect URIs</b>: add <code>{{ $googleRedirect }}</code></li>
            <li>Put the client's ID and secret in <code>.env</code> as <code>GOOGLE_CLIENT_ID</code> and <code>GOOGLE_CLIENT_SECRET</code>, then run <code>php artisan config:clear</code>.</li>
        </ol>
        <p class="mb-0">SetuCRM only asks for permission to <b>send</b> email. It can't read anyone's inbox. Until Google verifies the app, people see an "unverified app" notice and must be added as test users on the consent screen.</p>
    </details>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Name</th><th>From</th><th>Type</th><th>Server</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                @forelse ($accounts as $a)
                    <tr>
                        <td class="fw-semibold">{{ $a->name }} @if ($a->is_default)<span class="badge bg-primary-subtle text-primary ms-1">Default</span>@endif</td>
                        <td>{{ $a->from_name ?: $a->name }} &lt;{{ $a->from_email }}&gt;</td>
                        <td>
                            @if ($a->isGoogle())
                                <span class="badge bg-primary-subtle text-primary"><i class="fab fa-google me-1"></i>Google</span>
                                @if ($a->needsReconnect())<span class="badge bg-danger-subtle text-danger ms-1">Reconnect needed</span>@endif
                            @elseif ($a->isTest())<span class="badge bg-warning-subtle text-warning-emphasis">Test mode</span>
                            @else<span class="badge bg-success-subtle text-success">SMTP</span>@endif
                        </td>
                        <td class="small text-muted">{{ $a->isGoogle() ? 'Gmail API' : ($a->isTest() ? '—' : $a->host.':'.($a->port ?: 587).($a->encryption ? ' ('.strtoupper($a->encryption).')' : '')) }}</td>
                        <td class="text-end text-nowrap">
                            @if ($isAdmin)
                                @if ($a->isGoogle())
                                    <a class="btn btn-sm {{ $a->needsReconnect() ? 'btn-primary' : 'btn-light border' }}" href="{{ route('leadmail.google.connect', ['account' => $a->id]) }}" title="Sign in with Google again"><i class="fab fa-google"></i> Reconnect</a>
                                @endif
                                <button class="btn btn-sm btn-light border" data-lm-test="{{ $a->id }}" title="Send a test email to {{ $a->from_email }}"><i class="fi fi-rr-paper-plane"></i> Test</button>
                                <button class="btn btn-sm btn-light border" data-lm-edit="{{ json_encode($a->only(['id', 'name', 'from_email', 'from_name', 'driver', 'host', 'port', 'encryption', 'username', 'signature', 'is_default'])) }}" title="Edit"><i class="fi fi-rr-pencil"></i></button>
                                <button class="btn btn-sm btn-light border text-danger" data-lm-del="{{ $a->id }}" title="Delete"><i class="fi fi-rr-trash"></i></button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No email account yet.@if ($isAdmin) Connect one above — <b>Connect with Google</b> is the quickest.@endif</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@if ($isAdmin)
<div class="modal fade" id="lmAccModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" id="lmAccForm" autocomplete="off">
            <div class="modal-header"><h5 class="modal-title" data-title>Add email account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="id"><input type="hidden" name="is_google">
                <div class="alert alert-light border small lm-only-google" hidden>Signed in with Google as <b data-gmail></b>. To use a different address, use <b>Connect with Google</b> again.</div>
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Name</label><input class="form-control" name="name" required placeholder="e.g. Sales — Unicrop"></div>
                    <div class="col-md-6 lm-not-google"><label class="form-label">Type</label>
                        <select class="form-select" name="driver"><option value="smtp">SMTP (real sending)</option><option value="test">Test mode (not delivered)</option></select></div>
                    <div class="col-md-6 lm-not-google"><label class="form-label">From email</label><input class="form-control" type="email" name="from_email" required placeholder="sales@unicropbiochem.com"></div>
                    <div class="col-md-6"><label class="form-label">From name</label><input class="form-control" name="from_name" placeholder="Unicrop Biochem"></div>
                    <div class="col-md-6 lm-smtp"><label class="form-label">SMTP host</label><input class="form-control" name="host" placeholder="smtp.gmail.com"></div>
                    <div class="col-md-3 lm-smtp"><label class="form-label">Port</label><input class="form-control" type="number" name="port" placeholder="587"></div>
                    <div class="col-md-3 lm-smtp"><label class="form-label">Security</label>
                        <select class="form-select" name="encryption"><option value="tls">TLS</option><option value="ssl">SSL</option><option value="">None</option></select></div>
                    <div class="col-md-6 lm-smtp"><label class="form-label">Username</label><input class="form-control" name="username" autocomplete="off" placeholder="usually the full email address"></div>
                    <div class="col-md-6 lm-smtp"><label class="form-label">Password / app password</label><input class="form-control" type="password" name="password" autocomplete="new-password" placeholder="leave blank to keep the saved one"></div>
                    <div class="col-12"><label class="form-label">Signature <span class="text-muted small">(added under every email)</span></label>
                        <div class="form-control" contenteditable="true" data-sig style="min-height:80px"></div></div>
                    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_default" id="lmDef"><label class="form-check-label" for="lmDef">Default account</label></div></div>
                </div>
                <div class="text-danger small mt-2" data-err></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
        </form>
    </div>
</div>
<script>
// runs after SetuCRM loads Bootstrap at the end of the page
document.addEventListener('DOMContentLoaded', function () {
    const base = @json(url('lead-mail/accounts'));
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const modalEl = document.getElementById('lmAccModal');
    const modal = new bootstrap.Modal(modalEl);
    const form = document.getElementById('lmAccForm');
    const sig = form.querySelector('[data-sig]');
    const toggleSmtp = () => {
        const g = form.is_google.value === '1';
        form.querySelectorAll('.lm-smtp').forEach((el) => el.style.display = (!g && form.driver.value === 'smtp') ? '' : 'none');
        form.querySelectorAll('.lm-not-google').forEach((el) => el.style.display = g ? 'none' : '');
        form.querySelector('.lm-only-google').hidden = !g;
        form.from_email.required = !g;
    };
    form.driver.addEventListener('change', toggleSmtp);
    const call = async (url, method, body) => {
        const res = await fetch(url, { method, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined });
        const d = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(d.error || (d.errors && Object.values(d.errors)[0][0]) || d.message || 'Failed');
        return d;
    };
    const open = (a, kind) => {
        form.reset(); form.querySelector('[data-err]').textContent = '';
        form.is_google.value = a && a.driver === 'google' ? '1' : '';
        if (a && a.driver === 'google') form.querySelector('[data-gmail]').textContent = a.from_email;
        modalEl.querySelector('[data-title]').textContent = a ? 'Edit email account' : 'Add email account';
        form.id.value = a ? a.id : '';
        if (a) ['name', 'from_email', 'from_name', 'driver', 'host', 'port', 'encryption', 'username'].forEach((k) => { form[k].value = a[k] ?? ''; });
        form.is_default.checked = a ? !!a.is_default : false;
        sig.innerHTML = a ? (a.signature || '') : '';
        if (!a) { form.port.value = 587; form.encryption.value = 'tls'; form.driver.value = kind === 'test' ? 'test' : 'smtp'; }
        toggleSmtp(); modal.show();
    };
    document.querySelectorAll('[data-lm-new]').forEach((b) => b.addEventListener('click', () => open(null, b.dataset.lmNew)));
    document.querySelector('[data-lm-setup]')?.addEventListener('click', (e) => { e.preventDefault(); const d = document.getElementById('lmSetup'); d.open = true; d.scrollIntoView({ behavior: 'smooth', block: 'center' }); });
    document.querySelectorAll('[data-lm-edit]').forEach((b) => b.addEventListener('click', () => open(JSON.parse(b.dataset.lmEdit))));
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const keys = form.is_google.value === '1' ? ['name', 'from_name'] : ['name', 'from_email', 'from_name', 'driver', 'host', 'port', 'encryption', 'username', 'password'];
        const body = Object.fromEntries(keys.map((k) => [k, form[k].value || null]));
        body.is_default = form.is_default.checked; body.signature = sig.innerHTML;
        try { await call(form.id.value ? base + '/' + form.id.value : base, form.id.value ? 'PUT' : 'POST', body); location.reload(); }
        catch (err) { form.querySelector('[data-err]').textContent = err.message; }
    });
    document.querySelectorAll('[data-lm-test]').forEach((b) => b.addEventListener('click', async () => {
        b.disabled = true;
        try { const d = await call(base + '/' + b.dataset.lmTest + '/test', 'POST'); Swal.fire({ icon: 'success', title: d.message }); }
        catch (err) { Swal.fire({ icon: 'error', title: 'Test failed', text: err.message }); }
        b.disabled = false;
    }));
    document.querySelectorAll('[data-lm-del]').forEach((b) => b.addEventListener('click', async () => {
        const r = await Swal.fire({ title: 'Delete this email account?', text: 'Emails already sent stay on the leads.', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545' });
        if (!r.isConfirmed) return;
        try { await call(base + '/' + b.dataset.lmDel, 'DELETE'); location.reload(); } catch (err) { Swal.fire({ icon: 'error', title: err.message }); }
    }));
});
</script>
@endif
@endsection
