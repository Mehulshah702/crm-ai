@extends('superadmin.layouts.superadmin')

@php
    use App\TransactionLog\Classifier;

    $f = fn ($k, $d = '') => request()->input($k, $d);
    $hb = function ($b) {
        $b = (int) $b;
        return $b < 1024 ? $b.' B' : ($b < 1048576 ? round($b / 1024, 1).' KB' : round($b / 1048576, 1).' MB');
    };
    $statusClass = fn ($s) => $s === null ? 'bg-secondary' : ($s >= 500 ? 'bg-danger' : ($s >= 400 ? 'bg-warning text-dark' : ($s >= 300 ? 'bg-info text-dark' : 'bg-success')));
    $link = fn (array $q) => request()->fullUrlWithQuery($q + ['page' => null]);
    $total = (int) ($stats->total ?? 0);
    $bad = (int) ($stats->bad ?? 0);
@endphp

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item active" aria-current="page">Transaction logs</li>
            </ol>
        </nav>
        <div class="d-flex gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('superadmin.transaction-logs.export', request()->query()) }}">Export CSV (up to 10,000)</a>
            <a class="btn btn-sm btn-outline-primary" href="{{ request()->fullUrl() }}">Refresh</a>
        </div>
    </div>
    <div class="small text-muted mb-2">Only the last {{ config('transactionlog.retention.hours') }} hours are kept: older entries are deleted automatically, checked every hour.</div>

    @unless ($enabled)
        <div class="alert alert-warning">
            <strong>Transaction logging is switched off</strong>, so nothing new is being recorded. To turn it on, add
            <code>TXLOG_ENABLED=true</code> to <code>.env</code> and run <code>php artisan config:clear</code>.
        </div>
    @endunless

    {{-- ===================== filters ===================== --}}
    <form method="get" action="{{ route('superadmin.transaction-logs.index') }}" class="card mb-3" id="txlog-filters">
        <div class="card-body">
            <div class="row g-2">
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="f-range">Period</label>
                    <select name="range" class="form-select form-select-sm" id="f-range">
                        @foreach ($ranges as $r)
                            <option value="{{ $r }}" @selected($f('range', '24h') === $r)>Last {{ $r }}</option>
                        @endforeach
                        <option value="custom" @selected($f('range') === 'custom')>Custom…</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 custom-range" style="display:none">
                    <label class="form-label small mb-1">From</label>
                    <input type="datetime-local" name="from" value="{{ $f('from', $from->format('Y-m-d\TH:i')) }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2 custom-range" style="display:none">
                    <label class="form-label small mb-1">To</label>
                    <input type="datetime-local" name="to" value="{{ $f('to', $to->format('Y-m-d\TH:i')) }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="f-date-from">Date from</label>
                    <input type="date" name="date_from" id="f-date-from" value="{{ $f('date_from') }}" max="{{ now()->format('Y-m-d') }}" class="form-control form-control-sm date-filter">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="f-date-to">Date to <span class="text-muted">(optional)</span></label>
                    <input type="date" name="date_to" id="f-date-to" value="{{ $f('date_to') }}" max="{{ now()->format('Y-m-d') }}" class="form-control form-control-sm date-filter">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="f-time-from">Time from</label>
                    <input type="time" name="time_from" id="f-time-from" value="{{ $f('time_from') }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="f-time-to">Time to</label>
                    <input type="time" name="time_to" id="f-time-to" value="{{ $f('time_to') }}" class="form-control form-control-sm">
                </div>
                <div class="col-12 small text-muted mt-0" id="f-date-hint">
                    A date overrides the period. Time from / to narrows every day in the window to those hours (22:00 → 02:00 crosses midnight).
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1">Company</label>
                    <select name="company_id" class="form-select form-select-sm" id="f-company">
                        <option value="">All companies</option>
                        <option value="none" @selected($f('company_id') === 'none')>— no company (unknown / not logged in) —</option>
                        @foreach ($companies as $c)
                            <option value="{{ $c->id }}" @selected((string) $f('company_id') === (string) $c->id)>{{ $c->name }} ({{ $c->email }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1">Employee / user</label>
                    <select name="actor_id" class="form-select form-select-sm" id="f-actor">
                        <option value="">Everyone</option>
                        @foreach ($employees as $e)
                            <option value="{{ $e->id }}" data-company="{{ $e->admin_id ?? $e->id }}" @selected((string) $f('actor_id') === (string) $e->id)>{{ $e->name }} ({{ $e->email }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Done by</label>
                    <select name="actor_type" class="form-select form-select-sm">
                        <option value="">Anyone</option>
                        <option value="user" @selected($f('actor_type') === 'user')>A person</option>
                        <option value="external" @selected($f('actor_type') === 'external')>An outside system</option>
                        <option value="system" @selected($f('actor_type') === 'system')>SetuCRM itself</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Direction</label>
                    <select name="direction" class="form-select form-select-sm">
                        <option value="">In and out</option>
                        <option value="in" @selected($f('direction') === 'in')>Coming in</option>
                        <option value="out" @selected($f('direction') === 'out')>Going out</option>
                        <option value="internal" @selected($f('direction') === 'internal')>Inside (jobs)</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Type</label>
                    <select name="kind" class="form-select form-select-sm">
                        <option value="">All types</option>
                        @foreach (['ui' => 'In the app', 'api' => 'API', 'webhook' => 'Webhook', 'mcp' => 'MCP', 'http' => 'Outgoing call', 'mail' => 'Email', 'job' => 'Queue job'] as $k => $label)
                            <option value="{{ $k }}" @selected($f('kind') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Integration</label>
                    <select name="integration" class="form-select form-select-sm">
                        <option value="">All</option>
                        @foreach ($integrations as $k => $label)
                            <option value="{{ $k }}" @selected($f('integration') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Result</label>
                    <select name="outcome" class="form-select form-select-sm">
                        <option value="">Any</option>
                        <option value="ok" @selected($f('outcome') === 'ok')>Succeeded</option>
                        <option value="errors" @selected($f('outcome') === 'errors')>Any problem</option>
                        <option value="client_error" @selected($f('outcome') === 'client_error')>Refused (4xx)</option>
                        <option value="server_error" @selected($f('outcome') === 'server_error')>Server error (5xx)</option>
                        <option value="failed" @selected($f('outcome') === 'failed')>Failed / no answer</option>
                    </select>
                </div>
                <div class="col-6 col-md-1">
                    <label class="form-label small mb-1">Status</label>
                    <input type="text" name="status" value="{{ $f('status') }}" placeholder="4xx or 404" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-1">
                    <label class="form-label small mb-1">Method</label>
                    <select name="method" class="form-select form-select-sm">
                        <option value="">Any</option>
                        @foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $m)
                            <option @selected(strtoupper($f('method')) === $m)>{{ $m }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">IP address</label>
                    <input type="text" name="ip" value="{{ $f('ip') }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small mb-1">Trace id</label>
                    <input type="text" name="trace" value="{{ $f('trace') }}" placeholder="01H… (from the X-Setu-Trace-Id header)" class="form-control form-control-sm">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-1">Search (URL, summary, person, error)</label>
                    <input type="search" name="q" value="{{ $f('q') }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="f-per-page">Rows per page</label>
                    <select name="per_page" id="f-per-page" class="form-select form-select-sm">
                        @foreach ($perPageOptions as $n)
                            <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4 d-flex align-items-end gap-3 flex-wrap">
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="slow" value="1" id="f-slow" @checked(request()->boolean('slow'))>
                        <label class="form-check-label small" for="f-slow">Slow only (≥ <input type="number" name="slow_ms" min="1" value="{{ $f('slow_ms', $slowMs) }}" style="width:5.5em" class="form-control form-control-sm d-inline-block py-0"> ms)</label>
                    </div>
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="roots" value="1" id="f-roots" @checked(request()->boolean('roots'))>
                        <label class="form-check-label small" for="f-roots">Entry points only</label>
                    </div>
                </div>
                <div class="col-12 col-md-4 d-flex align-items-end gap-2 ms-md-auto justify-content-md-end">
                    <a href="{{ route('superadmin.transaction-logs.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    <button class="btn btn-sm btn-primary">Apply filters</button>
                </div>
            </div>
        </div>
    </form>

    {{-- ===================== summary ===================== --}}
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-2"><div class="card"><div class="card-body py-2"><div class="small text-muted">Transactions</div><div class="fs-5 fw-semibold">{{ number_format($total) }}</div></div></div></div>
        <div class="col-6 col-md-2"><div class="card"><div class="card-body py-2"><div class="small text-muted">With a problem</div><div class="fs-5 fw-semibold {{ $bad ? 'text-danger' : '' }}">{{ number_format($bad) }}@if ($total) <span class="small text-muted">({{ round($bad * 100 / $total, 1) }}%)</span>@endif</div></div></div></div>
        <div class="col-6 col-md-2"><div class="card"><div class="card-body py-2"><div class="small text-muted">Average time</div><div class="fs-5 fw-semibold">{{ $stats->avg_ms !== null ? number_format($stats->avg_ms).' ms' : '—' }}</div></div></div></div>
        <div class="col-6 col-md-2"><div class="card"><div class="card-body py-2"><div class="small text-muted">Coming in</div><div class="fs-5 fw-semibold">{{ number_format((int) $stats->ins) }}</div></div></div></div>
        <div class="col-6 col-md-2"><div class="card"><div class="card-body py-2"><div class="small text-muted">Going out</div><div class="fs-5 fw-semibold">{{ number_format((int) $stats->outs) }}</div></div></div></div>
        <div class="col-6 col-md-2"><div class="card"><div class="card-body py-2"><div class="small text-muted">Data moved</div><div class="fs-5 fw-semibold">{{ $hb($stats->bytes) }}</div></div></div></div>
    </div>

    <details class="card mb-3">
        <summary class="card-body py-2 small fw-semibold" style="cursor:pointer">Breakdown of what is filtered above (top 8)</summary>
        <div class="card-body pt-0">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="small text-muted mb-1">By integration</div>
                    <table class="table table-sm mb-0">
                        @forelse ($byIntegration as $r)
                            <tr><td><a href="{{ $link(['integration' => $r->integration]) }}">{{ Classifier::label($r->integration) }}</a></td><td class="text-end">{{ number_format($r->n) }}</td><td class="text-end {{ $r->bad ? 'text-danger' : 'text-muted' }}">{{ $r->bad }} problems</td></tr>
                        @empty
                            <tr><td class="text-muted">Nothing</td></tr>
                        @endforelse
                    </table>
                </div>
                <div class="col-md-4">
                    <div class="small text-muted mb-1">By company</div>
                    <table class="table table-sm mb-0">
                        @forelse ($byCompany as $r)
                            <tr><td><a href="{{ $link(['company_id' => $r->company_id]) }}">{{ $companyNames[$r->company_id] ?? 'Company #'.$r->company_id }}</a></td><td class="text-end">{{ number_format($r->n) }}</td><td class="text-end {{ $r->bad ? 'text-danger' : 'text-muted' }}">{{ $r->bad }} problems</td></tr>
                        @empty
                            <tr><td class="text-muted">Nothing</td></tr>
                        @endforelse
                    </table>
                </div>
                <div class="col-md-4">
                    <div class="small text-muted mb-1">By employee / user</div>
                    <table class="table table-sm mb-0">
                        @forelse ($byActor as $r)
                            <tr><td><a href="{{ $link(['actor_id' => $r->actor_id]) }}">{{ $r->actor_label }}</a></td><td class="text-end">{{ number_format($r->n) }}</td><td class="text-end {{ $r->bad ? 'text-danger' : 'text-muted' }}">{{ $r->bad }} problems</td></tr>
                        @empty
                            <tr><td class="text-muted">Nothing</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>
        </div>
    </details>

    {{-- ===================== list ===================== --}}
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Time</th>
                            <th></th>
                            <th>Integration</th>
                            <th>Company</th>
                            <th>Done by</th>
                            <th>Request</th>
                            <th>Status</th>
                            <th class="text-end">Time taken</th>
                            <th class="text-end">Data</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $l)
                            @php $slow = $l->duration_ms !== null && $l->duration_ms >= $slowMs; @endphp
                            <tr class="{{ $l->outcome !== 'ok' ? 'table-danger' : '' }}">
                                <td class="text-nowrap small" title="{{ $l->started_at?->format('Y-m-d H:i:s.v') }}">{{ $l->started_at?->format('d M, H:i:s') }}</td>
                                <td>
                                    @if ($l->direction === 'in')<span class="badge bg-primary">in</span>
                                    @elseif ($l->direction === 'out')<span class="badge bg-info text-dark">out</span>
                                    @else<span class="badge bg-secondary">job</span>@endif
                                </td>
                                <td class="small"><a href="{{ $link(['integration' => $l->integration]) }}">{{ Classifier::label($l->integration) }}</a></td>
                                <td class="small">
                                    @if ($l->company_id)<a href="{{ $link(['company_id' => $l->company_id]) }}">{{ $companyNames[$l->company_id] ?? '#'.$l->company_id }}</a>@else<span class="text-muted">—</span>@endif
                                </td>
                                <td class="small">
                                    @if ($l->actor_id)<a href="{{ $link(['actor_id' => $l->actor_id]) }}">{{ $l->actor_label }}</a>@else{{ $l->actor_label }}@endif
                                </td>
                                <td class="small" style="max-width: 420px">
                                    @if ($l->method)<span class="badge bg-light text-dark border">{{ $l->method }}</span>@endif
                                    <span class="text-break">{{ $l->host }}{{ $l->path }}</span>
                                    @if ($l->summary)<div class="text-muted text-truncate" style="max-width: 400px">{{ $l->summary }}</div>@endif
                                    @if ($l->error)<div class="text-danger text-truncate" style="max-width: 400px">{{ $l->error }}</div>@endif
                                </td>
                                <td class="text-nowrap">
                                    @if ($l->status_code)<span class="badge {{ $statusClass($l->status_code) }}">{{ $l->status_code }}</span>
                                    @else<span class="badge {{ $l->outcome === 'ok' ? 'bg-success' : 'bg-danger' }}">{{ $l->outcome === 'ok' ? 'ok' : 'failed' }}</span>@endif
                                </td>
                                <td class="text-end text-nowrap {{ $slow ? 'text-danger fw-semibold' : '' }}">{{ $l->duration_ms !== null ? number_format($l->duration_ms).' ms' : '—' }}</td>
                                <td class="text-end text-nowrap small text-muted">{{ $hb(($l->request_bytes ?? 0) + ($l->response_bytes ?? 0)) }}</td>
                                <td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('superadmin.transaction-logs.show', $l->id) }}">Open</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-muted py-4">No transactions match these filters in this time window.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between align-items-center small">
            <span class="text-muted">Page {{ $logs->currentPage() }}: {{ $logs->count() }} {{ \Illuminate\Support\Str::plural('row', $logs->count()) }} ({{ $perPage }} per page), newest first · {{ $from->format('d M H:i') }} → {{ $to->format('d M H:i') }}</span>
            <span class="d-flex gap-2">
                @if ($logs->previousPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $logs->previousPageUrl() }}">‹ Newer</a>@endif
                @if ($logs->hasMorePages())<a class="btn btn-sm btn-outline-secondary" href="{{ $logs->nextPageUrl() }}">Older ›</a>@endif
            </span>
        </div>
    </div>

    <script>
        (function () {
            var company = document.getElementById('f-company'), actor = document.getElementById('f-actor'), range = document.getElementById('f-range');
            var all = Array.prototype.map.call(actor.options, function (o) { return { v: o.value, t: o.text, c: o.getAttribute('data-company') || '' }; });
            function renderActors() {
                var c = company.value, cur = actor.value;
                actor.innerHTML = '';
                all.forEach(function (o) {
                    if (o.v === '' || c === '' || c === 'none' || o.c === c) {
                        var op = new Option(o.t, o.v); op.setAttribute('data-company', o.c);
                        if (o.v === cur) op.selected = true;
                        actor.add(op);
                    }
                });
            }
            var dates = document.querySelectorAll('.date-filter');
            function renderRange() {
                var byDate = Array.prototype.some.call(dates, function (d) { return d.value !== ''; });
                range.disabled = byDate;   // a date wins over the period, so the period is not sent
                document.querySelectorAll('.custom-range').forEach(function (el) { el.style.display = !byDate && range.value === 'custom' ? '' : 'none'; });
            }
            company.addEventListener('change', renderActors);
            range.addEventListener('change', renderRange);
            dates.forEach(function (d) { d.addEventListener('input', renderRange); d.addEventListener('change', renderRange); });
            renderActors(); renderRange();
        })();
    </script>
@endsection
