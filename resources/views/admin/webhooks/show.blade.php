@extends('admin.layouts.admin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.webhooks.index') }}">Webhooks</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $endpoint->name }}</li>
            </ol>
        </nav>
        <div class="d-flex gap-2">
            @can('webhook.edit')
                <form method="POST" action="{{ route('admin.webhooks.test', $endpoint->id) }}">
                    @csrf
                    <button class="btn btn-success"><i class="fi fi-rr-paper-plane me-1"></i> Send test</button>
                </form>
                <a href="{{ route('admin.webhooks.edit', $endpoint->id) }}" class="btn btn-outline-primary">Edit</a>
            @endcan
            @can('webhook.delete')
                <form method="POST" action="{{ route('admin.webhooks.destroy', $endpoint->id) }}"
                      onsubmit="return confirm('Delete this webhook? No more events will be sent to it.')">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-outline-danger">Delete</button>
                </form>
            @endcan
        </div>
    </div>

    @include('admin.webhooks.partials.flash')

    @if (!$endpoint->is_active && $endpoint->disabled_reason)
        <div class="alert alert-warning">{{ $endpoint->disabled_reason }} Fix the URL, then switch it back on under Edit.</div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header"><h6 class="card-title mb-0">Details</h6></div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-sm-4">URL</dt>
                        <dd class="col-sm-8"><code>{{ $endpoint->url }}</code></dd>

                        <dt class="col-sm-4">Events</dt>
                        <dd class="col-sm-8">{{ $endpoint->eventsSummary() }}</dd>

                        <dt class="col-sm-4">Status</dt>
                        <dd class="col-sm-8">
                            {!! $endpoint->is_active ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Off</span>' !!}
                        </dd>

                        <dt class="col-sm-4">Signing secret</dt>
                        <dd class="col-sm-8">
                            <div class="input-group input-group-sm">
                                <input type="password" class="form-control font-monospace" id="wh-secret" value="{{ $endpoint->secret }}" readonly>
                                <button type="button" class="btn btn-outline-secondary"
                                        onclick="const i=document.getElementById('wh-secret');i.type=i.type==='password'?'text':'password'">Show</button>
                                <button type="button" class="btn btn-outline-secondary"
                                        onclick="navigator.clipboard.writeText(document.getElementById('wh-secret').value)">Copy</button>
                            </div>
                            @can('webhook.edit')
                                <form method="POST" action="{{ route('admin.webhooks.rotate-secret', $endpoint->id) }}" class="mt-1"
                                      onsubmit="return confirm('Create a new secret? The receiving system must be updated straight away.')">
                                    @csrf
                                    <button class="btn btn-link btn-sm p-0">Create a new secret</button>
                                </form>
                            @endcan
                        </dd>

                        <dt class="col-sm-4">Last success</dt>
                        <dd class="col-sm-8">{{ optional($endpoint->last_success_at)->diffForHumans() ?? 'never' }}</dd>

                        <dt class="col-sm-4">Last failure</dt>
                        <dd class="col-sm-8">{{ optional($endpoint->last_failure_at)->diffForHumans() ?? 'never' }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><h6 class="card-title mb-0">Last 7 days</h6></div>
                <div class="card-body d-flex gap-3 flex-wrap">
                    @foreach (['success' => 'Delivered', 'retrying' => 'Retrying', 'failed' => 'Failed'] as $key => $label)
                        <div class="border rounded p-3 text-center flex-fill">
                            <div class="fs-4 fw-semibold">{{ $stats[$key] ?? 0 }}</div>
                            <div class="small text-muted">{{ $label }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <h6 class="card-title mb-0">Deliveries</h6>
            <form method="GET" class="d-flex gap-2">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All statuses</option>
                    @foreach (['success', 'retrying', 'failed', 'pending'] as $s)
                        <option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <select name="event" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All events</option>
                    @foreach (\App\Support\WebhookEventCatalogue::keys() as $e)
                        <option value="{{ $e }}" @selected(request('event') === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="card-body p-0 pb-2">
            <table class="table align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Event</th>
                        <th>Status</th>
                        <th class="text-center">Tries</th>
                        <th>Answer</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($deliveries as $delivery)
                        <tr>
                            <td title="{{ $delivery->created_at }}">{{ $delivery->created_at->diffForHumans() }}</td>
                            <td><code>{{ $delivery->event }}</code></td>
                            <td>
                                <span class="badge {{ $delivery->badgeClass() }}">{{ ucfirst($delivery->status) }}</span>
                                @if ($delivery->status === 'retrying' && $delivery->next_attempt_at)
                                    <div class="text-muted">next {{ $delivery->next_attempt_at->diffForHumans() }}</div>
                                @endif
                            </td>
                            <td class="text-center">{{ $delivery->attempts }}</td>
                            <td>
                                @if ($delivery->response_status)
                                    HTTP {{ $delivery->response_status }} &middot; {{ $delivery->duration_ms }} ms
                                @endif
                                @if ($delivery->error)
                                    <div class="text-danger">{{ \Illuminate\Support\Str::limit($delivery->error, 120) }}</div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#payload-{{ $delivery->id }}">Body</button>
                                @can('webhook.edit')
                                    @if (in_array($delivery->status, ['success', 'failed', 'retrying'], true))
                                        <form method="POST" class="d-inline"
                                              action="{{ route('admin.webhooks.resend', [$endpoint->id, $delivery->id]) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-primary">Resend</button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                        <tr class="collapse" id="payload-{{ $delivery->id }}">
                            <td colspan="6" class="bg-light">
                                <div class="row g-2">
                                    <div class="col-md-7">
                                        <div class="fw-semibold mb-1">Request body</div>
                                        <pre class="mb-0 small" style="max-height:320px;overflow:auto">{{ json_encode($delivery->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                    </div>
                                    <div class="col-md-5">
                                        <div class="fw-semibold mb-1">Response</div>
                                        <pre class="mb-0 small" style="max-height:320px;overflow:auto">{{ $delivery->response_body ?: '(empty)' }}</pre>
                                        <div class="text-muted mt-1">Delivery id: {{ $delivery->delivery_id }}</div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Nothing sent yet. Press "Send test" to try it.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($deliveries->hasPages())
            <div class="card-footer">{{ $deliveries->links() }}</div>
        @endif
    </div>
@endsection
