@extends('admin.layouts.admin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item active" aria-current="page">Webhooks</li>
            </ol>
        </nav>
        @can('webhook.create')
            <a href="{{ route('admin.webhooks.create') }}" class="btn btn-primary">
                <i class="fi fi-rr-plus me-1"></i> Add Webhook
            </a>
        @endcan
    </div>

    @include('admin.webhooks.partials.flash')

    <div class="card">
        <div class="card-header">
            <h6 class="card-title mb-0">Outgoing Webhooks</h6>
            <small class="text-muted">CRM events are sent to these URLs as they happen (new lead, stage change, follow-up done...).</small>
        </div>
        <div class="card-body p-0 pb-2">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>URL</th>
                        <th>Events</th>
                        <th class="text-center">Last 24 h</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($endpoints as $endpoint)
                        <tr>
                            <td class="fw-semibold">{{ $endpoint->name }}</td>
                            <td><code class="small">{{ \Illuminate\Support\Str::limit($endpoint->url, 50) }}</code></td>
                            <td class="small">{{ \Illuminate\Support\Str::limit($endpoint->eventsSummary(), 60) }}</td>
                            <td class="text-center small">
                                {{ $endpoint->sent_24h }} sent
                                @if ($endpoint->failed_24h)
                                    <br><span class="text-danger">{{ $endpoint->failed_24h }} failed</span>
                                @endif
                            </td>
                            <td>
                                @if ($endpoint->is_active)
                                    <span class="badge bg-success">Active</span>
                                @else
                                    <span class="badge bg-secondary" title="{{ $endpoint->disabled_reason }}">Off</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ route('admin.webhooks.show', $endpoint->id) }}" class="btn btn-sm btn-outline-primary">Open</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                No webhooks yet. Add one to send CRM events to Zapier, Make, n8n, your ERP or any URL.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
