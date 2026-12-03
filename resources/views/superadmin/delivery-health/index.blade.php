@extends('superadmin.layouts.superadmin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item active" aria-current="page">Delivery health</li>
            </ol>
        </nav>
        <form class="d-flex gap-2" onsubmit="location.href='{{ url('superadmin/delivery-health') }}/' + this.company.value; return false;">
            <select name="company" class="form-select form-select-sm" style="min-width: 240px">
                @foreach ($companies as $c)
                    <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->email }})</option>
                @endforeach
            </select>
            <button class="btn btn-sm btn-primary">Switches</button>
        </form>
    </div>

    <div class="card mb-3">
        <div class="card-body small d-flex flex-wrap gap-3">
            @foreach ($globals as $flag => $on)
                <span>{{ str_replace('_', ' ', $flag) }}: <span class="badge {{ $on ? 'bg-success' : 'bg-secondary' }}">{{ $on ? 'on' : 'off' }}</span></span>
            @endforeach
            <span>rate limit: <span class="badge {{ $mode === 'enforce' ? 'bg-danger' : ($mode === 'observe' ? 'bg-warning text-dark' : 'bg-secondary') }}">{{ $mode }}</span></span>
            <span>bulk webhook queue: <span class="badge {{ $bulkQueue ? 'bg-success' : 'bg-secondary' }}">{{ $bulkQueue ?: 'off' }}</span></span>
            <span class="text-muted ms-auto">Refreshes every 30 s</span>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header small fw-semibold">Webhook lanes (oldest waiting delivery, measured every minute by webhooks:lag)</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" id="webhook-lanes">
                    <thead class="table-light">
                        <tr><th>Lane</th><th>Queue</th><th class="text-end">Waiting</th><th class="text-end">Oldest waiting</th><th class="text-end">Delivered last minute</th><th class="text-end">Workers</th><th class="text-end">Late after</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($lanes as $l)
                            <tr class="{{ $l['late'] ? 'table-danger' : '' }}">
                                <td>{{ $l['lane'] }}</td>
                                <td><code>{{ $l['queue'] }}</code></td>
                                <td class="text-end">{{ number_format($l['waiting']) }}</td>
                                <td class="text-end {{ $l['late'] ? 'fw-bold text-danger' : '' }}">{{ \App\Services\Webhooks\WebhookLag::human($l['oldest_seconds']) }}{{ $l['late'] ? ' (late)' : '' }}</td>
                                <td class="text-end">{{ number_format($l['delivered_1m'] ?? 0) }}</td>
                                <td class="text-end">{{ $l['workers'] ?? 0 }}</td>
                                <td class="text-end text-muted">{{ \App\Services\Webhooks\WebhookLag::human($l['alert_after']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0" id="delivery-health">
                    <thead class="table-light">
                        <tr>
                            <th>Company</th>
                            <th class="text-end">Webhooks waiting</th>
                            <th class="text-end">Oldest waiting</th>
                            <th class="text-end">Delivered 24 h</th>
                            <th class="text-end">Failed 24 h</th>
                            <th class="text-end">Bulk jobs</th>
                            <th class="text-end">Rate-limit hits today</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $r)
                            @php
                                $age = $r['oldest_pending_seconds'];
                                $ageText = $age === 0 ? '—' : ($age < 120 ? $age.' s' : ($age < 7200 ? round($age / 60).' min' : round($age / 3600, 1).' h'));
                            @endphp
                            <tr class="{{ $age > 300 ? 'table-danger' : '' }}">
                                <td>{{ $r['company_name'] }}</td>
                                <td class="text-end">{{ number_format($r['pending']) }}</td>
                                <td class="text-end {{ $age > 300 ? 'fw-bold text-danger' : '' }}">{{ $ageText }}</td>
                                <td class="text-end">{{ number_format($r['delivered_24h']) }}</td>
                                <td class="text-end {{ $r['failed_24h'] > 0 ? 'text-danger' : '' }}">{{ number_format($r['failed_24h']) }}</td>
                                <td class="text-end">
                                    {{ $r['bulk_running'] }} running{{ $r['bulk_progress'] !== null ? ' ('.$r['bulk_progress'].'%)' : '' }}, {{ $r['bulk_queued'] }} queued
                                </td>
                                <td class="text-end">{{ $r['rate_refused'] }} refused, {{ $r['rate_observed'] }} observed</td>
                                <td><a class="btn btn-sm btn-outline-primary" href="{{ route('superadmin.delivery-health.company', $r['company_id']) }}">Switches</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No webhooks waiting, no bulk jobs and no rate-limit hits today.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script>setTimeout(() => location.reload(), 30000);</script>
@endsection
