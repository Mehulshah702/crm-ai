@extends('admin.layouts.admin')

@php
    $webhookUrl = $integration->webhookUrl();
    $unmapped   = $integration->events->whereNull('stage_id')->count();
@endphp

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.website-integrations.index') }}">Website Integrations</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $integration->name }}</li>
            </ol>
        </nav>
        @can('website_integration.edit')
            <a href="{{ route('admin.website-integrations.edit', $integration->id) }}" class="btn btn-outline-secondary">
                <i class="fi fi-rr-settings me-1"></i> Settings
            </a>
        @endcan
    </div>

    @include('admin.website_integration.partials.flash')

    {{-- ------------------------------------------------------- connection --}}
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                @if (!$integration->is_active)
                    <span class="badge bg-secondary fs-6 px-3 py-2">Disabled</span>
                    <div class="text-muted small">Incoming events are rejected. Turn it on in Settings.</div>
                @elseif ($integration->hasEverReceived())
                    <span class="badge bg-success fs-6 px-3 py-2"><i class="fi fi-rr-check me-1"></i> Connected</span>
                    <div class="small">Last event {{ $integration->last_event_at->diffForHumans() }}</div>
                @else
                    <span class="badge bg-warning text-dark fs-6 px-3 py-2">Waiting</span>
                    <div class="text-muted small">Turns green the moment the first event arrives.</div>
                @endif
                <div class="ms-auto small text-muted">
                    Pipeline: <strong>{{ $integration->pipeline->name ?? 'not set' }}</strong>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small text-muted mb-1">Webhook URL &mdash; the website POSTs here</label>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace small" readonly value="{{ $webhookUrl }}">
                        <button class="btn btn-outline-secondary" type="button" data-copy="{{ $webhookUrl }}">Copy</button>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small text-muted mb-1">Secret &mdash; send as <code>X-Webhook-Secret</code></label>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace small" readonly value="{{ $integration->webhook_secret }}">
                        <button class="btn btn-outline-secondary" type="button" data-copy="{{ $integration->webhook_secret }}">Copy</button>
                    </div>
                </div>
            </div>

            @php
                $pingSnippet = "curl -i \"{$integration->pingUrl()}\" \\\n  -H \"X-Webhook-Secret: {$integration->webhook_secret}\"";
            @endphp
            <div class="mt-3">
                <label class="form-label small text-muted mb-1">
                    Test the connection first &mdash; writes nothing, a <code>200</code> means everything is correct
                </label>
                <div class="position-relative">
                    <pre class="bg-dark text-light p-3 rounded small mb-0" style="overflow-x:auto;"><code>{{ $pingSnippet }}</code></pre>
                    <button class="btn btn-sm btn-outline-light position-absolute top-0 end-0 m-2" data-copy="{{ $pingSnippet }}">Copy</button>
                </div>
            </div>

            <div class="alert alert-warning small mb-0 mt-3">
                <strong>Never block the shopper.</strong> Fire these calls in the background from your server
                (on WooCommerce use Action Scheduler). Keep the secret server-side &mdash; never in browser code.
            </div>
        </div>
    </div>

    @if ($health['failed'] > 0 || $health['pending'] > 0)
        <div class="alert alert-{{ $health['failed'] > 0 ? 'danger' : 'warning' }} small d-flex align-items-start">
            <i class="fi fi-rr-exclamation me-2 mt-1"></i>
            <div>
                @if ($health['failed'] > 0)
                    <strong>{{ $health['failed'] }} event{{ $health['failed'] === 1 ? '' : 's' }} failed.</strong>
                    The reason is on the Activity tab. These were retried and gave up.
                @endif
                @if ($health['pending'] > 0)
                    <strong>{{ $health['pending'] }} event{{ $health['pending'] === 1 ? '' : 's' }} still waiting.</strong>
                    Events normally finish in the same second they arrive. Anything sitting here for minutes means
                    processing was interrupted &mdash; it will be retried automatically on the next event, or run
                    <code>php artisan website:pump</code> to clear it now.
                @endif
            </div>
        </div>
    @endif

    @if ($stages->isEmpty())
        <div class="alert alert-danger small">
            <strong>This pipeline has no stages.</strong> Add stages to
            &ldquo;{{ $integration->pipeline->name ?? 'the pipeline' }}&rdquo; first &mdash; events have nowhere to move a lead to.
        </div>
    @elseif ($unmapped > 0)
        <div class="alert alert-warning small">
            <strong>{{ $unmapped }} event{{ $unmapped === 1 ? '' : 's' }} not pointed at a stage.</strong>
            {{ $unmapped === 1 ? 'It' : 'They' }} will be received and logged, but no lead will move.
        </div>
    @endif

    <ul class="nav nav-tabs" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-events" type="button">
            Events <span class="badge bg-secondary ms-1">{{ $integration->events->count() }}</span>
        </button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-brief" type="button">
            <i class="fi fi-rr-magic-wand me-1"></i> Developer / AI Instructions
        </button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-logs" type="button">
            Activity <span class="badge bg-secondary ms-1">{{ $logs->count() }}</span>
        </button></li>
    </ul>

    <div class="tab-content border border-top-0 rounded-bottom bg-white p-3 p-md-4">
        <div class="tab-pane fade show active" id="tab-events">
            @include('admin.website_integration.partials.events')
        </div>
        <div class="tab-pane fade" id="tab-brief">
            @include('admin.website_integration.partials.ai_brief')
        </div>
        <div class="tab-pane fade" id="tab-logs">
            @include('admin.website_integration.partials.logs')
        </div>
    </div>

    <script>
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-copy]');
            if (!btn) return;
            navigator.clipboard.writeText(btn.getAttribute('data-copy')).then(function () {
                const original = btn.innerHTML;
                btn.innerHTML = 'Copied';
                setTimeout(function () { btn.innerHTML = original; }, 1500);
            });
        });
    </script>
@endsection
