@extends('admin.layouts.admin')

@section('title', 'WhatsApp API Templates')

@section('content')
<div class="container-fluid py-4">
    <div class="row justify-content-center">
        <div class="col-lg-8">

            <div class="d-flex align-items-center justify-content-between mb-4">
                <div>
                    <h4 class="mb-1 fw-bold">WhatsApp API Templates</h4>
                    <p class="text-muted mb-0" style="font-size:.85rem;">
                        Sync your approved WhatsApp templates from MSG91. These will appear in the stage change rule builder.
                    </p>
                </div>
                <button type="button" class="btn btn-success waves-effect waves-light" id="syncBtn">
                    <i class="fi fi-brands-whatsapp me-1"></i> Sync from MSG91
                </button>
            </div>

            {{-- Alert area --}}
            <div id="syncAlert" class="d-none mb-3"></div>

            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            {{-- Templates List --}}
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-transparent border-bottom d-flex align-items-center justify-content-between py-3">
                    <span class="fw-bold" style="font-size:.9rem;">Synced Templates</span>
                    <span class="badge bg-secondary" id="templateCount">{{ $templates->count() }}</span>
                </div>
                <div class="card-body p-0" id="templatesTable">
                    @if($templates->isEmpty())
                        <div class="text-center py-5 text-muted" id="emptyState">
                            <i class="fi fi-brands-whatsapp" style="font-size:2rem;color:#25d366;"></i>
                            <p class="mt-2 mb-0" style="font-size:.85rem;">No templates yet. Click <strong>Sync from MSG91</strong> to import your approved templates.</p>
                        </div>
                    @else
                        <table class="table table-hover mb-0" id="templatesTableEl">
                            <thead class="table-light">
                                <tr>
                                    <th style="font-size:.78rem;font-weight:700;">Display Name</th>
                                    <th style="font-size:.78rem;font-weight:700;">MSG91 Template Name</th>
                                    <th style="font-size:.78rem;font-weight:700;width:80px;"></th>
                                </tr>
                            </thead>
                            <tbody id="templatesTbody">
                                @foreach($templates as $template)
                                <tr id="row-{{ $template->id }}">
                                    <td style="font-size:.84rem;">{{ $template->name }}</td>
                                    <td style="font-size:.84rem;"><code>{{ $template->template_name }}</code></td>
                                    <td>
                                        <form action="{{ route('admin.whatsapp-api-templates.destroy', $template) }}" method="POST"
                                              onsubmit="return confirm('Delete this template?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="fi fi-rr-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>

        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('syncBtn').addEventListener('click', function () {
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Syncing...';

    const alertEl = document.getElementById('syncAlert');
    alertEl.className = 'd-none mb-3';
    alertEl.innerHTML = '';

    fetch('{{ route('admin.whatsapp-api-templates.sync') }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json',
        },
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            alertEl.className = 'alert alert-success mb-3';
            alertEl.innerHTML = '<i class="fi fi-rr-check me-1"></i> ' + data.message + ' Reloading...';
            setTimeout(() => location.reload(), 1200);
        } else {
            alertEl.className = 'alert alert-danger mb-3';
            alertEl.innerHTML = '<strong>Sync failed:</strong> ' + data.message;
            btn.disabled = false;
            btn.innerHTML = '<i class="fi fi-brands-whatsapp me-1"></i> Sync from MSG91';
        }
    })
    .catch(err => {
        alertEl.className = 'alert alert-danger mb-3';
        alertEl.innerHTML = 'Unexpected error: ' + err.message;
        btn.disabled = false;
        btn.innerHTML = '<i class="fi fi-brands-whatsapp me-1"></i> Sync from MSG91';
    });
});
</script>
@endpush
