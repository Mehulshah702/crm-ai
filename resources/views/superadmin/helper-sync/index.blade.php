@extends('superadmin.layouts.superadmin')

@section('content')
    @if ($running)
        {{-- Refresh while "Sync all" runs so the progress moves. --}}
        <meta http-equiv="refresh" content="5">
    @endif

    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item active" aria-current="page">Helper sync</li>
            </ol>
        </nav>
        <form method="POST" action="{{ route('superadmin.helper-sync.all') }}"
            onsubmit="return confirm('Send all {{ $companies->count() }} companies and all their employees to the Helper? Existing ones are updated, not duplicated.');">
            @csrf
            <button class="btn btn-primary" @disabled(! $hasToken || $running)>
                <i class="fi fi-rr-refresh me-1"></i> {{ $running ? 'Sync running…' : 'Sync all companies & employees' }}
            </button>
        </form>
    </div>

    @foreach (['success' => 'success', 'error' => 'danger'] as $key => $cls)
        @if (session($key))
            <div class="alert alert-{{ $cls }} alert-dismissible fade show" role="alert">
                {{ session($key) }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif
    @endforeach
    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="row">
        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header"><h6 class="card-title mb-0">SetuCRM Helper</h6></div>
                <div class="card-body">
                    <p class="small text-muted">
                        When a company or an employee is created in SetuCRM it is sent to the Helper's webhook
                        <code>{{ $url }}/api/webhooks/companies</code>. The Helper matches a company by email and an
                        employee by email, so sending again updates instead of duplicating. A company's Helper token is
                        filled in automatically from the Helper's answer when it is empty.
                    </p>
                    <p class="small text-muted">
                        Passwords: a password typed in SetuCRM (new company, new employee, or a changed employee
                        password) is sent so the same login works in the Helper. SetuCRM keeps passwords encrypted, so
                        “Sync all” cannot send them; the Helper then keeps the passwords it already has.
                    </p>
                    <form method="POST" action="{{ route('superadmin.helper-sync.settings') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label" for="url">Helper address</label>
                            <input type="url" class="form-control" id="url" name="url" value="{{ old('url', $url) }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="token">Admin token</label>
                            <input type="password" class="form-control" id="token" name="token" autocomplete="new-password"
                                placeholder="{{ $hasToken ? '•••••••• saved — type to replace' : 'sk_admin_… from Helper → MCP Access' }}">
                            <div class="form-text">
                                Create it in the Helper under <strong>MCP Access</strong>. Stored encrypted.
                                @if ($tokenFromEnv) Currently taken from <code>HELPER_ADMIN_TOKEN</code> in .env. @endif
                            </div>
                            @if ($hasToken && ! $tokenFromEnv)
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" value="1" id="remove_token" name="remove_token">
                                    <label class="form-check-label small" for="remove_token">Remove the saved token</label>
                                </div>
                            @endif
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" value="1" id="auto" name="auto" @checked($autoPush)>
                            <label class="form-check-label" for="auto">Send new companies and employees automatically</label>
                        </div>
                        <button class="btn btn-primary">Save</button>
                        <span class="ms-2 badge {{ $hasToken ? ($autoPush ? 'bg-success' : 'bg-warning text-dark') : 'bg-secondary' }}">
                            {{ $hasToken ? ($autoPush ? 'Automatic sending on' : 'Automatic sending off') : 'No token: nothing is sent' }}
                        </span>
                    </form>
                </div>
            </div>

            @if ($progress)
                <div class="card mb-3">
                    <div class="card-header"><h6 class="card-title mb-0">{{ $running ? 'Sync running' : 'Last "Sync all"' }}</h6></div>
                    <div class="card-body small">
                        @php($pct = $progress['total'] ? intdiv($progress['done'] * 100, $progress['total']) : 100)
                        <div class="progress mb-2" style="height: 8px;">
                            <div class="progress-bar {{ $progress['failed'] ? 'bg-warning' : 'bg-success' }}" style="width: {{ $pct }}%"></div>
                        </div>
                        <div>{{ $progress['done'] }} of {{ $progress['total'] }} companies · {{ $progress['ok'] }} sent · {{ $progress['failed'] }} failed · {{ $progress['employees'] }} employees</div>
                        <div class="text-muted">
                            Started {{ \Illuminate\Support\Carbon::parse($progress['started_at'])->diffForHumans() }}
                            @if ($progress['finished_at']) · finished {{ \Illuminate\Support\Carbon::parse($progress['finished_at'])->diffForHumans() }} @endif
                        </div>
                        @if (! $running && $progress['running'])
                            <div class="text-danger mt-1">This run stopped before the end. Press “Sync all” again; it is safe to repeat.</div>
                        @endif
                        @foreach ($progress['errors'] as $err)
                            <div class="text-danger mt-1">{{ $err }}</div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-7">
            <div class="card overflow-hidden">
                <div class="card-header"><h6 class="card-title mb-0">Companies</h6></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Company</th>
                                    <th class="text-end">Employees</th>
                                    <th>Helper</th>
                                    <th class="text-end pe-3"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($companies as $company)
                                    @php($s = $status[$company->id] ?? collect())
                                    <tr>
                                        <td class="ps-3">
                                            <div class="fw-semibold">{{ $company->name }}</div>
                                            <div class="small text-muted">{{ $company->email }}</div>
                                        </td>
                                        <td class="text-end">{{ $employeeCounts[$company->id] ?? 0 }}</td>
                                        <td class="small">
                                            @if ($s->get('helper.sync_error'))
                                                <span class="badge bg-danger">Failed</span>
                                                <div class="text-danger">{{ \Illuminate\Support\Str::limit($s->get('helper.sync_error'), 120) }}</div>
                                            @elseif ($s->get('helper.synced_at'))
                                                <span class="badge bg-success">Sent</span>
                                                @if ($s->get('helper.company_id')) <span class="text-muted">#{{ $s->get('helper.company_id') }}</span> @endif
                                                <div class="text-muted">{{ \Illuminate\Support\Carbon::parse($s->get('helper.synced_at'))->diffForHumans() }}</div>
                                            @else
                                                <span class="badge bg-secondary">Not sent</span>
                                            @endif
                                        </td>
                                        <td class="text-end pe-3">
                                            <form method="POST" action="{{ route('superadmin.helper-sync.company', $company->id) }}" class="d-inline">
                                                @csrf
                                                <button class="btn btn-white btn-sm btn-shadow" @disabled(! $hasToken)>Sync</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted py-4">No companies yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
