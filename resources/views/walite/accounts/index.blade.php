@extends(config('walite.layout'))

@section(config('walite.layout_section'))
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h4 class="mb-0"><i class="fa-brands fa-whatsapp text-success"></i> WhatsApp Lite Accounts</h4>
        <div class="ms-auto d-flex gap-2">
            <a href="{{ route('walite.inbox') }}" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-inbox"></i> Inbox</a>
            @if ($isAdmin)
                <a href="{{ route('walite.accounts.create') }}" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus"></i> Add account</a>
            @endif
        </div>
    </div>

    @foreach (['success', 'error'] as $flash)
        @if (session($flash))
            <div class="alert alert-{{ $flash === 'error' ? 'danger' : 'success' }}">{{ session($flash) }}</div>
        @endif
    @endforeach

    <div class="alert alert-light border small">
        Each employee links their own WhatsApp (or WhatsApp Business) app by scanning a QR code, the same way as WhatsApp Web.
        Messages they send and receive on the phone are copied into SetuCRM, matched to leads by phone number, and they can reply from the CRM.
        Keep the phone on the internet and open WhatsApp on it at least once every 14 days, or WhatsApp logs the device out.
    </div>

    @if ($isAdmin)
    @php $ls = $leadSettings; @endphp
    <form method="POST" action="{{ route('walite.accounts.lead-settings') }}" class="card card-body mb-3" id="wl-lead-settings">
        @csrf
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <h6 class="mb-0"><i class="fa-solid fa-user-plus text-success"></i> Leads from new chats</h6>
            <span class="small text-muted">When a number that is not in the CRM yet writes to one of these WhatsApp numbers, a lead is created for it.</span>
        </div>
        <div class="row g-3 align-items-end">
            <div class="col-md-12 d-flex flex-wrap gap-4">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" name="enabled" value="1" id="wl-ls-enabled" {{ $ls['enabled'] ? 'checked' : '' }}>
                    <label class="form-check-label" for="wl-ls-enabled">Create a lead when a new number messages us</label>
                </div>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" name="outgoing" value="1" id="wl-ls-outgoing" {{ $ls['outgoing'] ? 'checked' : '' }}>
                    <label class="form-check-label" for="wl-ls-outgoing">Also when we message a new number first (from the phone or the CRM)</label>
                </div>
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Default pipeline</label>
                <select name="pipeline_id" class="form-select form-select-sm" id="wl-ls-pipeline">
                    <option value="">— Automatic: employee's pipeline, else the master pipeline —</option>
                    @foreach ($pipelines as $id => $name)
                        <option value="{{ $id }}" {{ (string) $ls['pipeline_id'] === (string) $id ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Stage</label>
                <select name="stage_id" class="form-select form-select-sm" id="wl-ls-stage"></select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Responsible when the number has no employee</label>
                <select name="assign_to" class="form-select form-select-sm">
                    <option value="">— Nobody (admins see it) —</option>
                    @foreach ($users as $id => $name)
                        <option value="{{ $id }}" {{ (string) $ls['assign_to'] === (string) $id ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 text-md-end">
                <button class="btn btn-sm btn-primary w-100"><i class="fa-solid fa-check"></i> Save</button>
            </div>
        </div>
        <div class="form-text mb-0">
            A number with its own pipeline (<i class="fa-solid fa-pen"></i> Edit) keeps using that pipeline and its "stage for new leads".
            Leads made this way are assigned to the number's employee, use the source "WhatsApp" and are highlighted on the board.
            Office / company numbers and history imported when a phone is linked never become leads.
        </div>
    </form>
    @php $stageLists = collect($stages)->map(fn ($list) => collect($list)->map(fn ($n, $sid) => [(string) $sid, $n])->values()); @endphp
    <script>
    (function () {
        const stages = @json($stageLists);   // {pipeline_id: [[stage_id, name], ...]} in pipeline order
        const current = @json((string) ($ls['stage_id'] ?? ''));
        const p = document.getElementById('wl-ls-pipeline'), s = document.getElementById('wl-ls-stage');
        const fill = () => {
            s.disabled = !p.value;
            s.innerHTML = '<option value="">— First stage —</option>' + (stages[p.value] || [])
                .map(([id, name]) => `<option value="${id}" ${id === current ? 'selected' : ''}>${String(name).replace(/</g, '&lt;')}</option>`).join('');
        };
        p.addEventListener('change', fill);
        fill();
    })();
    </script>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr><th>Account</th><th>Employee</th><th>New leads go to</th><th>WhatsApp number</th><th>Status</th><th class="text-end">Action</th></tr>
                </thead>
                <tbody>
                @forelse ($accounts as $a)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $a->name }}</div>
                            @unless ($a->is_active)<span class="badge bg-secondary">Switched off</span>@endunless
                        </td>
                        <td>{{ $users[$a->user_id] ?? '—' }}</td>
                        <td>
                            @php $r = $routes[$a->id] ?? null; @endphp
                            @if (! $leadSettings['enabled'])
                                <span class="text-muted">No new leads (switched off)</span>
                            @elseif ($r)
                                {{ $r['pipeline'] }} <span class="text-muted">›</span> {{ $r['stage'] }}
                                <div class="small text-muted">{{ ucfirst($r['why']) }}</div>
                            @else
                                <span class="text-danger small">No pipeline with a stage — no lead can be created</span>
                            @endif
                        </td>
                        <td>{{ $a->phone ? '+'.$a->phone : '—' }}@if ($a->wa_name)<div class="small text-muted">{{ $a->wa_name }}</div>@endif</td>
                        <td>
                            <span class="badge bg-{{ $a->statusColor() }}">{{ $a->statusLabel() }}</span>
                            @if ($a->status_changed_at)<div class="small text-muted">{{ $a->status_changed_at->diffForHumans() }}</div>@endif
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('walite.accounts.connect', $a) }}" class="btn btn-sm {{ $a->isConnected() ? 'btn-outline-success' : 'btn-success' }}">
                                <i class="fa-solid fa-qrcode"></i> {{ $a->isConnected() ? 'Manage' : 'Connect' }}
                            </a>
                            @if ($a->isConnected() || in_array($a->status, ['reconnecting', 'connecting'], true))
                                <form action="{{ route('walite.accounts.reconnect', $a) }}" method="POST" class="d-inline"
                                      onsubmit="return confirm('Reconnect {{ e(addslashes($a->name)) }}? It stays linked (no QR scan). Use it when it shows Connected but new messages do not come in.');">
                                    @csrf
                                    <button class="btn btn-sm btn-light border text-primary" title="Reconnect: connected but no new messages? (no QR scan)"><i class="fa-solid fa-rotate"></i></button>
                                </form>
                            @endif
                            @if ($isAdmin)
                                <a href="{{ route('walite.accounts.edit', $a) }}" class="btn btn-sm btn-light border" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                <form action="{{ route('walite.accounts.destroy', $a) }}" method="POST" class="d-inline" data-wl-remove="{{ $a->name }}">
                                    @csrf @method('DELETE')
                                    <input type="hidden" name="purge" value="0">
                                    <button class="btn btn-sm btn-light border text-danger" title="Remove number"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">
                        No WhatsApp Lite accounts yet. @if ($isAdmin)<a href="{{ route('walite.accounts.create') }}">Add one for each employee</a>.@endif
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
// Removing a number keeps its chats on the leads by default; deleting the history is a separate, explicit choice.
document.addEventListener('submit', async function (e) {
    const form = e.target.closest('form[data-wl-remove]');
    if (!form || form.dataset.confirmed) return;
    e.preventDefault();
    const name = form.dataset.wlRemove;
    let choice;
    if (window.Swal) {
        const r = await Swal.fire({
            title: 'Remove "' + name + '"?',
            html: 'The number is logged out and removed from SetuCRM.<br><b>Its chats stay on each lead\'s timeline.</b>',
            icon: 'question', showCancelButton: true, showDenyButton: true,
            confirmButtonText: 'Remove, keep history', denyButtonText: 'Delete history too', cancelButtonText: 'Cancel',
            confirmButtonColor: '#3D8AF7', denyButtonColor: '#dc3545', reverseButtons: false,
        });
        if (r.isDismissed) return;
        choice = r.isDenied ? 'purge' : 'keep';
        if (choice === 'purge') {
            const c = await Swal.fire({ title: 'Delete all chat history?', text: 'Every message from "' + name + '" is deleted from SetuCRM, including on lead timelines. This cannot be undone.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete everything', confirmButtonColor: '#dc3545' });
            if (!c.isConfirmed) return;
        }
    } else {
        if (!confirm('Remove "' + name + '"? Its chats stay on the leads\' timelines.')) return;
        choice = 'keep';
    }
    form.querySelector('input[name=purge]').value = choice === 'purge' ? '1' : '0';
    form.dataset.confirmed = '1';
    form.submit();
});
</script>
@endsection
