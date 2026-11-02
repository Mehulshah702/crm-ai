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

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr><th>Account</th><th>Employee</th><th>Pipeline</th><th>WhatsApp number</th><th>Status</th><th class="text-end">Action</th></tr>
                </thead>
                <tbody>
                @forelse ($accounts as $a)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $a->name }}</div>
                            @unless ($a->is_active)<span class="badge bg-secondary">Switched off</span>@endunless
                        </td>
                        <td>{{ $users[$a->user_id] ?? '—' }}</td>
                        <td>{{ $pipelines[$a->pipeline_id] ?? '—' }}</td>
                        <td>{{ $a->phone ? '+'.$a->phone : '—' }}@if ($a->wa_name)<div class="small text-muted">{{ $a->wa_name }}</div>@endif</td>
                        <td>
                            <span class="badge bg-{{ $a->statusColor() }}">{{ $a->statusLabel() }}</span>
                            @if ($a->status_changed_at)<div class="small text-muted">{{ $a->status_changed_at->diffForHumans() }}</div>@endif
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('walite.accounts.connect', $a) }}" class="btn btn-sm {{ $a->isConnected() ? 'btn-outline-success' : 'btn-success' }}">
                                <i class="fa-solid fa-qrcode"></i> {{ $a->isConnected() ? 'Manage' : 'Connect' }}
                            </a>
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
