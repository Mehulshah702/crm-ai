@extends('admin.layouts.admin')

@section('content')
@php
    $stageName = fn ($id) => optional($ruleStages->firstWhere('id', $id))->name;
    $pill = ['processed' => 'bg-success', 'ignored' => 'bg-secondary', 'failed' => 'bg-danger'];
@endphp
<div class="app-page-head">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
            @if (Route::has('social.integrations'))<li class="breadcrumb-item"><a href="{{ route('social.integrations') }}">Integrations</a></li>@endif
            <li class="breadcrumb-item active" aria-current="page">Telecaller sync</li>
        </ol>
    </nav>
</div>

<div class="row justify-content-center">
<div class="col-xl-10">
    @if (session('success'))<div class="alert alert-success small py-2">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger small py-2">{{ $errors->first() }}</div>@endif

    {{-- Connection --}}
    <div class="card mb-3 h-auto">
        <div class="card-header d-flex align-items-center gap-2">
            <h6 class="card-title mb-0">Telecaller sync</h6>
            <span class="badge {{ $settings->enabled ? 'bg-success' : 'bg-secondary' }}">{{ $settings->enabled ? 'On' : 'Paused' }}</span>
            <span class="ms-auto small text-muted">{{ number_format($counts['calls']) }} calls received · {{ $counts['today'] }} today @if ($counts['failed']) · <span class="text-danger">{{ $counts['failed'] }} failed events</span>@endif</span>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                Every call made with the Telecaller app — phone and WhatsApp, answered or not — arrives here with its result,
                notes, recording and AI summary, and shows on the lead's history. Telecaller leads, notes and scheduled calls
                become SetuCRM leads, notes and follow-ups. A number SetuCRM doesn't know yet becomes a new lead in the caller's
                pipeline. Telecaller files a company here when its <b>SetuCRM admin email</b> (Telecaller → Companies → Edit) is
                <b>{{ $adminEmail }}</b>.
            </p>
            <div class="row g-2 small">
                <div class="col-md-8">
                    <label class="form-label mb-1">Receiver URL — put it in Telecaller's <code>.env</code> as <code>SETUCRM_WEBHOOK_URL</code></label>
                    <div class="input-group input-group-sm">
                        <input class="form-control" id="tcWebhookUrl" readonly value="{{ $webhookUrl }}">
                        <button class="btn btn-light border" type="button" onclick="navigator.clipboard.writeText(document.getElementById('tcWebhookUrl').value); this.textContent='Copied'">Copy</button>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-1">Shared secret</label>
                    <div>
                        @if ($secretSet)
                            <span class="badge bg-success">Set</span> <span class="text-muted">TELECALLER_WEBHOOK_SECRET</span>
                        @else
                            <span class="badge bg-danger">Missing</span> <span class="text-muted">set TELECALLER_WEBHOOK_SECRET in .env (= Telecaller's SETUCRM_WEBHOOK_SECRET)</span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="mt-3 d-flex align-items-center gap-2 flex-wrap">
                <button type="button" class="btn btn-sm btn-light border" id="tcCheck" data-url="{{ route('telecaller.settings.check') }}">Check connection to Telecaller</button>
                <span class="small" id="tcCheckOut">@unless ($apiSet)<span class="text-muted">Needs TELECALLER_API_URL and TELECALLER_API_TOKEN in .env.</span>@endunless</span>
                @if (Route::has('telecaller.night'))
                    <span class="ms-auto d-flex gap-2">
                        <a class="btn btn-sm btn-light border" href="{{ route('telecaller.night') }}"><i class="fi fi-rr-moon"></i> Night AI settings</a>
                        <a class="btn btn-sm btn-light border" href="{{ route('telecaller.night.calls') }}">Night calls</a>
                    </span>
                @endif
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('telecaller.settings.update') }}">
        @csrf
        {{-- New leads --}}
        <div class="card mb-3 h-auto">
            <div class="card-header"><h6 class="card-title mb-0">Where calls and leads go</h6></div>
            <div class="card-body">
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="tcEnabled" name="enabled" value="1" @checked($settings->enabled)>
                    <label class="form-check-label" for="tcEnabled">Receive data from Telecaller <span class="text-muted small">(while paused, Telecaller marks events Failed; retry them there later)</span></label>
                </div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small">Pipeline for new leads</label>
                        <select name="pipeline_id" class="form-select form-select-sm">
                            <option value="">The caller's own pipeline (recommended)</option>
                            @foreach ($pipelines as $p)<option value="{{ $p->id }}" @selected($settings->pipeline_id == $p->id)>{{ $p->name }}{{ $p->is_master ? ' (master)' : '' }}</option>@endforeach
                        </select>
                        <div class="form-text">The caller's pipeline is the one they are responsible for; without one, the master pipeline.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">First stage for new leads</label>
                        <select name="new_lead_stage_id" class="form-select form-select-sm">
                            <option value="">The pipeline's first stage</option>
                            @foreach ($ruleStages as $s)<option value="{{ $s->id }}" @selected($settings->new_lead_stage_id == $s->id)>{{ $s->name }}</option>@endforeach
                        </select>
                        <div class="form-text">Then the call's result moves it (rules below).</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Owner when the caller isn't a SetuCRM user</label>
                        <select name="default_assignee_id" class="form-select form-select-sm">
                            <option value="">The pipeline's first responsible person</option>
                            @foreach ($users as $u)<option value="{{ $u->id }}" @selected($settings->default_assignee_id == $u->id)>{{ $u->name }}</option>@endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        {{-- Stage rules --}}
        <div class="card mb-3 h-auto">
            <div class="card-header"><h6 class="card-title mb-0">Move the lead to a stage</h6></div>
            <div class="card-body">
                <p class="small text-muted">
                    Stages of <b>{{ $rulePipeline->name ?? 'your pipeline' }}</b>. A lead in another pipeline moves to the same stage of its own pipeline.
                    A call's result wins over "every call". <b>Only forward</b> never moves a lead back to an earlier stage —
                    an unanswered call won't pull a customer back to "Call not received". Stage automations (WhatsApp, SMS, follow-ups) run
                    for moves from the last {{ config('telecaller.automation_window_hours') }} hours only, so older records sent later don't message anyone.
                </p>
                <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>When</th><th style="width:45%">Move to</th><th class="text-center">Only forward</th></tr></thead>
                    <tbody>
                    @foreach (\App\Telecaller\Models\TelecallerSetting::TRIGGERS as $group => $triggers)
                        <tr class="table-light"><td colspan="3" class="small fw-semibold">{{ $group }}</td></tr>
                        @foreach ($triggers as $key => $label)
                            @php($rule = $settings->stage_rules[$key] ?? null)
                            <tr>
                                <td class="small">{{ $label }}</td>
                                <td>
                                    <select name="rules[{{ $key }}][stage_id]" class="form-select form-select-sm">
                                        <option value="">Don't move</option>
                                        @foreach ($ruleStages as $s)<option value="{{ $s->id }}" @selected(($rule['stage_id'] ?? null) == $s->id)>{{ $s->name }}</option>@endforeach
                                    </select>
                                </td>
                                <td class="text-center">
                                    <input type="hidden" name="rules[{{ $key }}][forward_only]" value="0">
                                    <input class="form-check-input" type="checkbox" name="rules[{{ $key }}][forward_only]" value="1" @checked($rule['forward_only'] ?? true)>
                                </td>
                            </tr>
                        @endforeach
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary btn-sm">Save</button></div>
        </div>

        {{-- Leads → Telecaller --}}
        <div class="card mb-3 h-auto">
            <div class="card-header d-flex align-items-center gap-2">
                <h6 class="card-title mb-0">Send pipeline leads to Telecaller</h6>
                <span class="badge {{ $settings->push_leads ? 'bg-success' : 'bg-secondary' }}">{{ $settings->push_leads ? 'On' : 'Off' }}</span>
            </div>
            <div class="card-body">
                <div class="form-check mb-2">
                    <input type="hidden" name="push_leads" value="0">
                    <input class="form-check-input" type="checkbox" name="push_leads" value="1" id="tcPushLeads" @checked($settings->push_leads) @disabled(! $apiSet)>
                    <label class="form-check-label" for="tcPushLeads"><b>Show this company's pipeline leads in Telecaller</b></label>
                </div>
                <p class="small text-muted mb-2">
                    @if (! $apiSet)
                        <span class="text-danger">Set TELECALLER_API_URL and TELECALLER_API_TOKEN in SetuCRM's .env first.</span>
                    @else
                        Every lead of every pipeline (Data Source leads excluded) becomes a lead in Telecaller under the company whose SetuCRM admin email is
                        <b>{{ $adminEmail }}</b>: name, phones, e-mail, company, city, source, pipeline, stage and owner. The owner is the Telecaller user with
                        the same phone number; a lead whose owner isn't in Telecaller yet is in the shared pool, and gets its owner once that person is added there.
                        What the callers do in Telecaller (status, notes, reassigning) still comes back to SetuCRM as before.
                    @endif
                </p>
                @if ($leadSync['counts']->isNotEmpty())
                    <p class="small mb-2">
                        @foreach ($leadSync['counts'] as $state => $n)<span class="badge bg-light text-dark border me-1">{{ $state }}: {{ number_format($n) }}</span>@endforeach
                        @if ($leadSync['last_error'])<span class="text-danger ms-1">Last problem: {{ $leadSync['last_error'] }}</span>@endif
                    </p>
                @endif

                <h6 class="small fw-semibold mt-3">Which Telecaller status each stage shows as</h6>
                <p class="small text-muted">Telecaller has six fixed statuses. A lead's status is set when its <b>stage</b> changes in SetuCRM; a status a caller picks in Telecaller stays until the stage changes again.
                    "Leave as it is" never changes the status Telecaller already shows.</p>
                <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Stage</th><th style="width:45%">Shown in Telecaller as</th></tr></thead>
                    <tbody>
                    @foreach ($leadStatuses as $i => $row)
                        <tr>
                            <td class="small">{{ $row['name'] }} @if ($row['custom'])<span class="badge bg-info text-dark">changed</span>@endif</td>
                            <td>
                                <input type="hidden" name="lead_status[{{ $i }}][key]" value="{{ $row['key'] }}">
                                <select name="lead_status[{{ $i }}][status]" class="form-select form-select-sm">
                                    @foreach (\App\CallFollowups\Telecaller\LeadStatusMap::STATUSES as $k => $label)<option value="{{ $k }}" @selected($row['status'] === $k)>{{ $label }}</option>@endforeach
                                    <option value="keep" @selected($row['status'] === 'keep')>Leave as it is</option>
                                </select>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary btn-sm">Save</button></div>
        </div>
    </form>

    {{-- Team phones --}}
    <div class="card mb-3 h-auto">
        <div class="card-header"><h6 class="card-title mb-0">Who made the call</h6></div>
        <div class="card-body">
            <p class="small text-muted">Calls are filed under the SetuCRM user whose phone number matches the Telecaller caller's (last 10 digits). Add phone numbers in Users so calls aren't shown as "System".</p>
            <div class="table-responsive">
            <table class="table table-sm mb-0 small">
                <thead><tr><th>User</th><th>Email</th><th>Phone</th></tr></thead>
                <tbody>
                @foreach ($users as $u)
                    <tr><td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>@if ($u->phone){{ $u->phone }}@else<span class="text-warning">No phone — their calls show as System</span>@endif</td></tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </div>
    </div>

    {{-- Event log --}}
    <div class="card mb-3 h-auto">
        <div class="card-header"><h6 class="card-title mb-0">Latest events from Telecaller</h6></div>
        <div class="card-body p-0">
            @if ($unfiled->isNotEmpty())
                <div class="alert alert-warning small m-3 mb-0">
                    <b>{{ $unfiled->count() }} recent event(s) could not be matched to any SetuCRM account</b>, e.g.: {{ $unfiled->first()->company_name }} — {{ $unfiled->first()->message }}
                </div>
            @endif
            <div class="table-responsive">
            <table class="table table-sm mb-0 small align-middle">
                <thead><tr><th>Received</th><th>Event</th><th>Company</th><th>Lead</th><th>Result</th></tr></thead>
                <tbody>
                @forelse ($events as $e)
                    <tr>
                        <td class="text-nowrap">{{ optional($e->received_at ?? $e->created_at)->format('d M, h:i:s A') }}</td>
                        <td class="text-nowrap"><code>{{ $e->event }}</code>@if ($e->attempt > 1) <span class="text-muted">try {{ $e->attempt }}</span>@endif</td>
                        <td>{{ $e->company_name }}</td>
                        <td>@if ($e->lead_id)<a href="{{ url('pipelines') }}?lead_id={{ $e->lead_id }}">#{{ $e->lead_id }}</a>@else — @endif</td>
                        <td><span class="badge {{ $pill[$e->status] ?? 'bg-secondary' }}">{{ ucfirst($e->status) }}</span> <span class="text-muted">{{ $e->message }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">Nothing yet. In Telecaller, press <b>Send test event</b> on the SetuCRM page, or make a call.</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </div>
    </div>
</div>
</div>

<script>
document.getElementById('tcCheck')?.addEventListener('click', function () {
    var out = document.getElementById('tcCheckOut');
    out.textContent = 'Checking…';
    fetch(this.dataset.url, {method: 'POST', headers: {'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json'}})
        .then(function (r) { return r.json(); })
        .then(function (d) { out.innerHTML = ''; var s = document.createElement('span'); s.className = d.ok ? 'text-success' : 'text-danger'; s.textContent = d.message; out.appendChild(s); })
        .catch(function () { out.textContent = 'Could not check.'; });
});
</script>
@endsection
