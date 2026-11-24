@extends('superadmin.layouts.superadmin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('superadmin.company.index') }}">Companies</a></li>
                <li class="breadcrumb-item active" aria-current="page">Delete request</li>
            </ol>
        </nav>
    </div>

    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card h-auto border-danger">
                <div class="card-header bg-danger text-white d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h6 class="card-title mb-0 text-white"><i class="fi fi-rr-triangle-warning me-1"></i> Delete request: {{ $d->company_name }}</h6>
                    <span class="badge bg-light text-dark">{{ $d->statusLabel() }}</span>
                </div>
                <div class="card-body">
                    <p class="mb-3">
                        @if ($d->status === 'pending_approval')
                            Check everything below. <b>Approving does not delete the company yet</b> — after approval,
                            press <b>Final delete</b> next to the company in the company list and type DELETE.
                        @elseif ($d->status === 'approved')
                            Approved by {{ $d->approver->name ?? 'a super admin' }} on {{ optional($d->approved_at)->format('d M Y, h:i A') }}.
                            To finish, use <b>Final delete</b> in the company list.
                        @elseif ($d->status === 'deleted')
                            The company was deleted on {{ optional($d->company_deleted_at)->format('d M Y, h:i A') }}. The backup below is kept.
                        @elseif ($d->status === 'cancelled')
                            This request was cancelled on {{ optional($d->cancelled_at)->format('d M Y, h:i A') }}. The company stays.
                        @elseif ($d->status === 'failed')
                            The backup failed, so this request was stopped: {{ $d->error }}
                        @endif
                    </p>
                    @if ($expired)
                        <div class="alert alert-warning py-2">This review link has expired. Cancel this request and make a new one if the company should still be deleted.</div>
                    @endif

                    <h6 class="text-uppercase small text-muted mt-2">Company</h6>
                    <table class="table table-sm mb-4">
                        <tr><th class="w-25">Name</th><td>{{ $company->name ?? $d->company_name }} <span class="text-muted">#{{ $d->company_id }}</span></td></tr>
                        <tr><th>Email</th><td>{{ $company->email ?? $d->company_email }}</td></tr>
                        <tr><th>Phone</th><td>{{ $company->phone ?? '-' }}</td></tr>
                        <tr><th>Domain</th><td>{{ $company->domain ?? '-' }}</td></tr>
                        <tr><th>Customer since</th><td>{{ $company ? $company->created_at->format('d M Y') : '-' }}</td></tr>
                        <tr><th>Requested by</th><td>{{ $d->requester->name ?? '-' }} · {{ $d->created_at->format('d M Y, h:i A') }}</td></tr>
                        @if ($d->reason)<tr><th>Reason</th><td>{{ $d->reason }}</td></tr>@endif
                        @if ($d->emailed_to)<tr><th>Warning email sent to</th><td>{{ implode(', ', $d->emailed_to) }}</td></tr>@endif
                    </table>

                    <h6 class="text-uppercase small text-muted">What will be deleted</h6>
                    <div class="row g-2 mb-4">
                        @foreach (($live ?: ($d->summary['overview'] ?? [])) as $label => $n)
                            <div class="col-6 col-md-3">
                                <div class="border rounded p-2 h-100">
                                    <div class="fs-5 fw-bold">{{ number_format($n) }}</div>
                                    <div class="small text-muted">{{ $label }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if ($employees->isNotEmpty())
                        <h6 class="text-uppercase small text-muted">Users who lose access ({{ $employees->count() + 1 }})</h6>
                        <div class="table-responsive mb-4" style="max-height:240px;">
                            <table class="table table-sm mb-0">
                                <thead class="table-light"><tr><th>Name</th><th>Email</th><th>Since</th></tr></thead>
                                <tbody>
                                    <tr><td>{{ $company->name }} <span class="badge bg-light text-dark">Company admin</span></td><td>{{ $company->email }}</td><td>{{ $company->created_at->format('d M Y') }}</td></tr>
                                    @foreach ($employees as $e)
                                        <tr><td>{{ $e->name }}</td><td>{{ $e->email }}</td><td>{{ optional($e->created_at)->format('d M Y') }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if (! empty($d->summary['tables']))
                        <details class="mb-2">
                            <summary class="small text-muted">All backed-up records by table ({{ count($d->summary['tables']) }} tables)</summary>
                            <div class="table-responsive mt-2" style="max-height:300px;">
                                <table class="table table-sm mb-0">
                                    @foreach ($d->summary['tables'] as $t => $n)
                                        <tr><td><code>{{ $t }}</code></td><td class="text-end">{{ number_format($n) }}</td></tr>
                                    @endforeach
                                </table>
                            </div>
                        </details>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card h-auto mb-3 border-danger">
                <div class="card-header"><h6 class="card-title mb-0">Decision</h6></div>
                <div class="card-body">
                    @if ($d->status === 'pending_approval' && ! $expired)
                        <form method="POST" action="{{ route('superadmin.company-deletions.approve', $d->id) }}" class="mb-2"
                            onsubmit="return document.getElementById('cdAck').checked || (alert('Tick the box first.'), false);">
                            @csrf
                            <input type="hidden" name="token" value="{{ $token }}">
                            <div class="form-check mb-2 small">
                                <input class="form-check-input" type="checkbox" id="cdAck">
                                <label class="form-check-label" for="cdAck">I checked the company and the backup, and this delete is expected.</label>
                            </div>
                            <button class="btn btn-danger w-100" type="submit"><i class="fi fi-rr-check me-1"></i> Approve delete</button>
                        </form>
                    @endif
                    @if (in_array($d->status, ['pending_approval', 'approved', 'backing_up', 'failed'], true))
                        <form method="POST" action="{{ route('superadmin.company-deletions.cancel', $d->id) }}" class="mb-2" onsubmit="return confirm('Cancel this delete request? The company stays.');">
                            @csrf
                            <input type="hidden" name="token" value="{{ $token }}">
                            <button class="btn btn-outline-secondary w-100" type="submit">Cancel request — keep the company</button>
                        </form>
                    @endif
                    @if ($d->status === 'pending_approval')
                        <form method="POST" action="{{ route('superadmin.company-deletions.resend', $d->id) }}">
                            @csrf
                            <button class="btn btn-link btn-sm p-0" type="submit">Send the warning email again</button>
                        </form>
                    @endif
                    @if ($d->status === 'approved')
                        <a href="{{ route('superadmin.company.index') }}" class="btn btn-outline-danger w-100">Go to the company list for Final delete</a>
                    @endif
                    @if (in_array($d->status, ['deleted', 'cancelled'], true))
                        <span class="text-muted small">No action needed.</span>
                    @endif
                </div>
            </div>
            <div class="card h-auto">
                <div class="card-header"><h6 class="card-title mb-0"><i class="fi fi-rr-database me-1"></i> Backup</h6></div>
                <div class="card-body small">
                    @if ($d->backup_path)
                        <div class="mb-1"><b>{{ number_format((int) ($d->summary['rows'] ?? 0)) }}</b> records · {{ number_format(($d->backup_size ?? 0) / 1048576, 2) }} MB</div>
                        <div class="text-muted mb-2" style="word-break:break-all;">storage/app/{{ $d->backup_path }}</div>
                        <a href="{{ route('superadmin.company-deletions.backup', ['deletion' => $d->id, 'token' => $token]) }}" class="btn btn-sm btn-outline-primary">
                            <i class="fi fi-rr-download me-1"></i> Download backup</a>
                    @else
                        <span class="text-muted">No backup.</span>
                    @endif
                </div>
            </div>

        </div>
    </div>
@endsection
