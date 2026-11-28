@extends('superadmin.layouts.superadmin')

@php
    use App\TransactionLog\Classifier;

    $hb = function ($b) {
        $b = (int) $b;
        return $b < 1024 ? $b.' B' : ($b < 1048576 ? round($b / 1024, 1).' KB' : round($b / 1048576, 1).' MB');
    };
    $statusClass = fn ($s) => $s === null ? 'bg-secondary' : ($s >= 500 ? 'bg-danger' : ($s >= 400 ? 'bg-warning text-dark' : ($s >= 300 ? 'bg-info text-dark' : 'bg-success')));
    $outcomeText = ['ok' => 'Succeeded', 'client_error' => 'Refused (4xx)', 'server_error' => 'Server error (5xx)', 'failed' => 'Failed / no answer'];
    $directionText = ['in' => 'Coming in to SetuCRM', 'out' => 'Going out from SetuCRM', 'internal' => 'Inside SetuCRM (queue job)'];
    $traceStart = $timeline->first()?->started_at;
@endphp

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('superadmin.transaction-logs.index') }}">Transaction logs</a></li>
                <li class="breadcrumb-item active" aria-current="page">#{{ $log->id }}</li>
            </ol>
        </nav>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('superadmin.transaction-logs.index') }}">‹ Back to the list</a>
    </div>

    {{-- ===================== what happened, in one place ===================== --}}
    <div class="card mb-3 {{ $log->outcome !== 'ok' ? 'border-danger' : '' }}">
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                <span class="badge {{ $log->direction === 'in' ? 'bg-primary' : ($log->direction === 'out' ? 'bg-info text-dark' : 'bg-secondary') }}">{{ $directionText[$log->direction] ?? $log->direction }}</span>
                <span class="badge bg-light text-dark border">{{ Classifier::label($log->integration) }}</span>
                @if ($log->status_code)<span class="badge {{ $statusClass($log->status_code) }}">HTTP {{ $log->status_code }}</span>@endif
                <span class="badge {{ $log->outcome === 'ok' ? 'bg-success' : 'bg-danger' }}">{{ $outcomeText[$log->outcome] ?? $log->outcome }}</span>
                @if ($log->signature_valid !== null)<span class="badge {{ $log->signature_valid ? 'bg-success' : 'bg-danger' }}">Signature {{ $log->signature_valid ? 'valid' : 'INVALID' }}</span>@endif
            </div>
            <h5 class="mb-1">{{ $log->summary ?: ($log->method.' '.$log->host.$log->path) }}</h5>
            @if ($log->error)<div class="text-danger">{{ $log->error }}</div>@endif
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header py-2 fw-semibold">Overview</div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <tr><th class="w-25">Time</th><td>{{ $log->started_at?->format('d M Y, H:i:s.v') }}</td></tr>
                        <tr><th>Took</th><td>{{ $log->duration_ms !== null ? number_format($log->duration_ms).' ms' : '—' }}</td></tr>
                        <tr><th>Company</th><td>@if ($log->company_id)<a href="{{ route('superadmin.transaction-logs.index', ['company_id' => $log->company_id]) }}">{{ $companyNames[$log->company_id] ?? '#'.$log->company_id }}</a>@else <span class="text-muted">not known (outside a company, or the sender could not be identified)</span>@endif</td></tr>
                        <tr><th>Done by</th><td>
                            @if ($log->actor_id)<a href="{{ route('superadmin.transaction-logs.index', ['actor_id' => $log->actor_id]) }}">{{ $log->actor_label }}</a>
                            @else{{ $log->actor_label ?: '—' }}@endif
                            <span class="text-muted small">({{ ['user' => 'a person', 'external' => 'an outside system', 'system' => 'SetuCRM itself'][$log->actor_type] ?? $log->actor_type }})</span>
                        </td></tr>
                        <tr><th>Request</th><td class="text-break">@if ($log->method)<span class="badge bg-light text-dark border">{{ $log->method }}</span>@endif {{ $log->host }}{{ $log->path }}@if ($body?->request_query)<span class="text-muted">?{{ $body->request_query }}</span>@endif</td></tr>
                        @if ($log->route)<tr><th>Route</th><td class="text-break">{{ $log->route }}</td></tr>@endif
                        <tr><th>Sent / received</th><td>{{ $hb($log->request_bytes) }} request · {{ $hb($log->response_bytes) }} response</td></tr>
                        @if ($log->ip)<tr><th>IP address</th><td><a href="{{ route('superadmin.transaction-logs.index', ['ip' => $log->ip, 'range' => '30d']) }}">{{ $log->ip }}</a></td></tr>@endif
                        @if ($log->user_agent)<tr><th>User agent</th><td class="text-break small">{{ $log->user_agent }}</td></tr>@endif
                        @if ($log->origin)<tr><th>Origin</th><td>{{ $log->origin }}@if ($log->bulk_batch_id) · bulk batch <code>{{ $log->bulk_batch_id }}</code>@endif</td></tr>@endif
                        @if ($log->attempt)<tr><th>Attempt</th><td>{{ $log->attempt }}</td></tr>@endif
                        @if ($log->ref_type)<tr><th>Related record</th><td><code>{{ $log->ref_type }} #{{ $log->ref_id }}</code></td></tr>@endif
                        <tr><th>Trace id</th><td><a href="{{ route('superadmin.transaction-logs.index', ['trace' => $log->trace_id, 'range' => '90d']) }}"><code>{{ $log->trace_id }}</code></a> <span class="text-muted small">(everything that belongs to the same transaction)</span></td></tr>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header py-2 fw-semibold">Records this transaction touched ({{ count($affected) }})</div>
                <div class="card-body p-0">
                    @forelse ($affected as $a)
                        @if ($loop->first)<table class="table table-sm mb-0"><thead class="table-light"><tr><th>Record</th><th>What happened</th><th>Fields</th></tr></thead><tbody>@endif
                        <tr>
                            <td>{{ $a['model'] }}@if (($a['id'] ?? 0) > 0) #{{ $a['id'] }}@endif</td>
                            <td><span class="badge {{ ($a['action'] ?? '') === 'created' ? 'bg-success' : (($a['action'] ?? '') === 'deleted' ? 'bg-danger' : 'bg-secondary') }}">{{ $a['action'] ?? '' }}</span></td>
                            <td class="small text-muted">{{ implode(', ', $a['fields'] ?? []) }}</td>
                        </tr>
                        @if ($loop->last)</tbody></table>@endif
                    @empty
                        <div class="p-3 small text-muted">
                            @if ($body)No leads, contacts, notes or follow-ups were created, changed or deleted by this transaction.
                            @else The details of this transaction were purged (bodies are kept {{ config('transactionlog.retention.bodies_days') }} days for successful calls).@endif
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- ===================== request / response ===================== --}}
    @if ($body)
        <div class="row g-3 mb-3">
            @foreach (['request' => 'Request', 'response' => 'Response'] as $side => $title)
                @php
                    $text = $side === 'request' ? $requestBody : $responseBody;
                    $headers = $body->headersOf($side);
                    $truncated = $side === 'request' ? $body->request_truncated : $body->response_truncated;
                @endphp
                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-header py-2 d-flex justify-content-between align-items-center">
                            <span class="fw-semibold">{{ $title }} {{ $side === 'request' ? ($log->direction === 'in' ? '(what was sent to SetuCRM)' : '(what SetuCRM sent)') : ($log->direction === 'in' ? '(what SetuCRM answered)' : '(what came back)') }}</span>
                            @if ($text['text'])<button type="button" class="btn btn-sm btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('{{ $side }}-body').innerText)">Copy</button>@endif
                        </div>
                        <div class="card-body">
                            <div class="small text-muted mb-1">Headers <span class="text-muted">(secrets are hidden)</span></div>
                            @if ($headers)
                                <table class="table table-sm small mb-3">
                                    @foreach ($headers as $name => $value)
                                        <tr><td class="text-nowrap fw-semibold" style="width:30%">{{ $name }}</td><td class="text-break">{{ $value }}</td></tr>
                                    @endforeach
                                </table>
                            @else
                                <div class="small text-muted mb-3">None recorded.</div>
                            @endif

                            <div class="small text-muted mb-1">Body @if ($truncated)<span class="badge bg-warning text-dark">cut at the size limit</span>@endif</div>
                            @if ($text['text'] !== null)
                                <pre id="{{ $side }}-body" class="small bg-body-tertiary border rounded p-2 mb-0" style="max-height: 460px; overflow: auto; white-space: pre-wrap; word-break: break-word">{{ $text['text'] }}</pre>
                            @else
                                <div class="small text-muted">No body{{ $side === 'response' && $log->direction === 'in' ? ' kept (pages shown in the app are not stored)' : '' }}.</div>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="alert alert-secondary">The headers and bodies of this transaction were removed to save space (kept {{ config('transactionlog.retention.bodies_days') }} days for successful calls, as long as the row for failed ones).</div>
    @endif

    @if ($curl)
        <div class="card mb-3">
            <div class="card-header py-2 d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Repeat this call by hand (cURL)</span>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('curl-cmd').innerText)">Copy</button>
            </div>
            <div class="card-body">
                <div class="small text-muted mb-1">Secrets are hidden, so put the real token in yourself before running it.</div>
                <pre id="curl-cmd" class="small bg-body-tertiary border rounded p-2 mb-0" style="white-space: pre-wrap; word-break: break-all">{{ $curl }}</pre>
            </div>
        </div>
    @endif

    {{-- ===================== the whole transaction ===================== --}}
    <div class="card mb-4">
        <div class="card-header py-2 fw-semibold">Everything in this transaction ({{ $timeline->count() }}), in time order</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th class="text-end">+ ms</th><th></th><th>Integration</th><th>What</th><th>Status</th><th class="text-end">Took</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($timeline as $t)
                            <tr class="{{ $t->id === $log->id ? 'table-active fw-semibold' : '' }} {{ $t->outcome !== 'ok' ? 'table-danger' : '' }}">
                                <td class="text-end text-muted small">{{ $traceStart ? number_format(max(0, $traceStart->diffInMilliseconds($t->started_at, false))) : '' }}</td>
                                <td>@if ($t->direction === 'in')<span class="badge bg-primary">in</span>@elseif ($t->direction === 'out')<span class="badge bg-info text-dark">out</span>@else<span class="badge bg-secondary">job</span>@endif</td>
                                <td class="small">{{ Classifier::label($t->integration) }}</td>
                                <td class="small text-break">
                                    @if ($t->method)<span class="badge bg-light text-dark border">{{ $t->method }}</span>@endif
                                    {{ $t->summary ?: $t->host.$t->path }}
                                    @if ($t->error)<div class="text-danger">{{ $t->error }}</div>@endif
                                </td>
                                <td>@if ($t->status_code)<span class="badge {{ $statusClass($t->status_code) }}">{{ $t->status_code }}</span>@else<span class="badge {{ $t->outcome === 'ok' ? 'bg-success' : 'bg-danger' }}">{{ $t->outcome === 'ok' ? 'ok' : 'failed' }}</span>@endif</td>
                                <td class="text-end small">{{ $t->duration_ms !== null ? number_format($t->duration_ms).' ms' : '—' }}</td>
                                <td>@if ($t->id !== $log->id)<a class="btn btn-sm btn-outline-primary" href="{{ route('superadmin.transaction-logs.show', $t->id) }}">Open</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
