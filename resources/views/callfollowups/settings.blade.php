@extends('admin.layouts.admin')

@section('content')
@php
    $stageLabel = function ($stage) use ($pipelines) {
        return trim(($pipelines->firstWhere('id', $stage->pipeline_id)->name ?? '').' › '.$stage->name, ' ›');
    };
    $days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $outcomePill = ['created' => 'bg-success', 'dry_run' => 'bg-info text-dark', 'skipped' => 'bg-secondary'];
    $w = $settings->normalisedWeights();
    $weights = array_merge(\App\CallFollowups\Models\CallFollowupSetting::DEFAULT_WEIGHTS, (array) $settings->weights);
    // value + unit that show a minute count best
    $delayParts = function (int $m) {
        if ($m > 0 && $m % 1440 === 0) { return [$m / 1440, 'days']; }
        if ($m > 0 && $m % 60 === 0) { return [$m / 60, 'hours']; }
        return [$m, 'minutes'];
    };
    $ruleForm = function ($rule = null) use ($triggers, $channels, $defaultMessage, $pipelines, $stages, $sources, $priorities, $stageLabel, $delayParts) {
        return compact('rule', 'triggers', 'channels', 'defaultMessage', 'pipelines', 'stages', 'sources', 'priorities', 'stageLabel', 'delayParts');
    };
    $channelPill = ['call' => 'bg-primary', 'whatsapp' => 'bg-success'];
@endphp
<div class="app-page-head">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
            <li class="breadcrumb-item active" aria-current="page">Auto follow-ups (call &amp; WhatsApp)</li>
        </ol>
    </nav>
</div>

<div class="row justify-content-center">
<div class="col-xl-11">
    @if (session('success'))<div class="alert alert-success small py-2">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger small py-2">{{ $errors->first() }}</div>@endif

    {{-- Intro --}}
    <div class="card mb-3 h-auto">
        <div class="card-body small text-muted">
            Book a <b>call</b> or <b>WhatsApp</b> follow-up by itself when something happens to a lead, give it to the right person,
            and show it in the Telecaller app and dashboard. A WhatsApp follow-up carries the message to send: the person taps
            <i>WhatsApp from my phone</i> and the chat opens on their phone with the message filled in. A new rule starts as a
            <b>dry run</b>: it only writes to the log below, so you can see who it would have contacted and when. <b>Go live</b> and it
            books follow-ups for leads created from that moment on.
        </div>
    </div>

    {{-- Rules --}}
    <div class="card mb-3 h-auto">
        <div class="card-header d-flex align-items-center gap-2">
            <h6 class="card-title mb-0">Rules</h6>
            <button class="btn btn-sm btn-primary ms-auto" type="button" data-bs-toggle="collapse" data-bs-target="#newRule">New rule</button>
        </div>
        <div class="collapse" id="newRule">
            <div class="card-body border-bottom">
                <form method="POST" action="{{ route('callfollowups.rules.store') }}">@csrf
                    @include('callfollowups::rule-form', $ruleForm(null))
                    <button class="btn btn-primary btn-sm mt-3">Save rule</button>
                </form>
            </div>
        </div>
        @forelse ($rules as $rule)
            <div class="border-bottom px-3 py-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <b>{{ $rule->name }}</b>
                    <span class="badge {{ $channelPill[$rule->type()] }}">{{ $rule->channelLabel() }}</span>
                    @if (! $rule->is_active)<span class="badge bg-secondary">Off</span>
                    @elseif ($rule->dry_run)<span class="badge bg-info text-dark">Dry run</span>
                    @else<span class="badge bg-success">Live</span>@endif
                    <span class="small text-muted">{{ $triggers[$rule->trigger] ?? $rule->trigger }}
                        @if ($rule->trigger === 'call_not_answered') · retry after {{ rtrim(rtrim(number_format($rule->retry_delay_minutes / 60, 1), '0'), '.') }} h, up to {{ $rule->max_attempts }} calls
                        @elseif ($rule->trigger === 'lead_idle') · idle {{ $rule->idle_days }} days
                        @else · {{ $rule->isWhatsapp() ? 'message' : 'call' }} {{ $rule->delay_minutes >= 1440 ? ($rule->delay_minutes / 1440).' d' : ($rule->delay_minutes >= 60 ? round($rule->delay_minutes / 60, 1).' h' : $rule->delay_minutes.' min') }} later @endif
                    </span>
                    <span class="ms-auto d-flex gap-1">
                        <button type="button" class="btn btn-sm btn-light border cfPreview" data-url="{{ route('callfollowups.rules.preview', $rule) }}" data-target="#prev{{ $rule->id }}">Preview</button>
                        <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="collapse" data-bs-target="#edit{{ $rule->id }}">Edit</button>
                        @if (! $rule->is_active || $rule->dry_run)
                            <form method="POST" action="{{ route('callfollowups.rules.state', $rule) }}">@csrf<input type="hidden" name="mode" value="live"><button class="btn btn-sm btn-success">Go live</button></form>
                        @endif
                        @if (! $rule->is_active)
                            <form method="POST" action="{{ route('callfollowups.rules.state', $rule) }}">@csrf<input type="hidden" name="mode" value="dry_run"><button class="btn btn-sm btn-light border">Dry run</button></form>
                        @else
                            <form method="POST" action="{{ route('callfollowups.rules.state', $rule) }}">@csrf<input type="hidden" name="mode" value="pause"><button class="btn btn-sm btn-light border">Pause</button></form>
                        @endif
                        <form method="POST" action="{{ route('callfollowups.rules.destroy', $rule) }}" onsubmit="return confirm('Delete this rule? Follow-ups it already booked stay.')">@csrf @method('DELETE')<button class="btn btn-sm btn-light border text-danger">Delete</button></form>
                    </span>
                </div>
                <div class="small mt-2" id="prev{{ $rule->id }}" hidden></div>
                <div class="collapse mt-2" id="edit{{ $rule->id }}">
                    <form method="POST" action="{{ route('callfollowups.rules.update', $rule) }}">@csrf @method('PUT')
                        @include('callfollowups::rule-form', $ruleForm($rule))
                        <button class="btn btn-primary btn-sm mt-3">Save changes</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="card-body small text-muted">No rules yet. Start with "A new lead arrives": call within 5 minutes.</div>
        @endforelse
    </div>

    {{-- Hours, assignment and Telecaller --}}
    <form method="POST" action="{{ route('callfollowups.settings') }}" class="card mb-3 h-auto">@csrf
        <div class="card-header"><h6 class="card-title mb-0">Calling hours, who gets the call, and Telecaller</h6></div>
        <div class="card-body">
            <div class="row g-3 small">
                <div class="col-md-6">
                    <label class="form-label mb-1">Calling hours (rules that follow business hours book inside this window)</label>
                    <div class="input-group input-group-sm">
                        <input class="form-control" type="time" name="hours_start" value="{{ $settings->hours_start }}">
                        <span class="input-group-text">to</span>
                        <input class="form-control" type="time" name="hours_end" value="{{ $settings->hours_end }}">
                    </div>
                    <div class="mt-2 d-flex flex-wrap gap-3">
                        @foreach ($days as $n => $d)
                            <label class="form-check-label"><input class="form-check-input" type="checkbox" name="work_days[]" value="{{ $n }}" @checked(in_array($n, (array) $settings->work_days))> {{ $d }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label mb-1">Away today (no new follow-ups)</label>
                    <div class="d-flex flex-wrap gap-3">
                        @foreach ($people as $p)
                            <label class="form-check-label"><input class="form-check-input" type="checkbox" name="away_user_ids[]" value="{{ $p->id }}" @checked($settings->isAway($p->id))> {{ $p->name }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="col-12"><hr class="my-1"></div>
                <div class="col-md-4">
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="assign_enabled" value="1" id="cfAssign" @checked($settings->assign_enabled)><label class="form-check-label" for="cfAssign">Pick the person automatically</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="use_history" value="1" id="cfHist" @checked($settings->use_history)><label class="form-check-label" for="cfHist">Prefer someone with history with the customer</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="move_lead" value="1" id="cfMove" @checked($settings->move_lead)><label class="form-check-label" for="cfMove">Make them the lead's owner when it has none</label></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-1">History looks back (days)</label>
                    <input class="form-control form-control-sm" type="number" name="history_days" min="7" max="730" value="{{ $settings->history_days }}">
                    <label class="form-label mb-1 mt-2">Most open follow-ups per person</label>
                    <input class="form-control form-control-sm" type="number" name="rep_cap" min="1" max="500" value="{{ $settings->rep_cap }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-1">New customer: what counts (relative weights)</label>
                    <div class="row g-1">
                        @foreach (['performance' => 'Results', 'workload' => 'Workload', 'availability' => 'Around today', 'fairness' => 'Fair turns'] as $k => $label)
                            <div class="col-6"><div class="input-group input-group-sm"><span class="input-group-text" style="min-width:6.5rem">{{ $label }}</span><input class="form-control" type="number" min="0" max="100" name="weights[{{ $k }}]" value="{{ $weights[$k] }}"></div></div>
                        @endforeach
                    </div>
                    <label class="form-label mb-1 mt-2">Most leads handled per minute (big imports are worked through gradually)</label>
                    <input class="form-control form-control-sm" type="number" name="per_run_cap" min="1" max="300" value="{{ $settings->per_run_cap }}">
                </div>
                <div class="col-12"><hr class="my-1"></div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="push_followups" value="1" id="cfPush" @checked($push['on']) @disabled(! $push['configured'])>
                        <label class="form-check-label" for="cfPush"><b>Show call follow-ups in the Telecaller app and dashboard</b></label>
                    </div>
                    <div class="text-muted mt-1">
                        @if (! $push['configured'])
                            <span class="text-danger">Set TELECALLER_API_URL and TELECALLER_API_TOKEN in SetuCRM's .env first.</span>
                        @else
                            Each follow-up goes to the app of the person it is for, and to managers on the dashboard. Telecaller must have this company's SetuCRM admin email set.
                            @if ($push['counts']->isNotEmpty())
                                Sent: {{ (int) ($push['counts']['sent'] ?? 0) }}, waiting: {{ (int) ($push['counts']['dirty'] ?? 0) }}, failed: {{ (int) ($push['counts']['failed'] ?? 0) }}.
                            @endif
                            @if ($push['last_error'])<div class="text-danger">Last error: {{ $push['last_error'] }}</div>@endif
                        @endif
                    </div>
                </div>
            </div>
            <button class="btn btn-primary btn-sm mt-3">Save settings</button>
        </div>
    </form>

    {{-- Pins --}}
    <div class="card mb-3 h-auto">
        <div class="card-header"><h6 class="card-title mb-0">Pinned customers</h6></div>
        <div class="card-body small">
            <p class="text-muted">A pinned customer's follow-ups always go to that person, whatever else is decided.</p>
            <form method="POST" action="{{ route('callfollowups.pins.store') }}" class="row g-2 mb-3">@csrf
                <div class="col-md-4"><input class="form-control form-control-sm" name="phone" placeholder="Customer's phone number" value="{{ old('phone') }}" required></div>
                <div class="col-md-4">
                    <select class="form-select form-select-sm" name="user_id" required>
                        <option value="">Pin to…</option>
                        @foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2"><button class="btn btn-sm btn-primary">Pin</button></div>
            </form>
            @forelse ($pins as $pin)
                <div class="d-flex align-items-center gap-2 border-top py-1">
                    <span>{{ $pin->contact?->name ?? 'Contact #'.$pin->contact_id }}</span><span class="text-muted">→</span><b>{{ $pin->user?->name }}</b>
                    <form class="ms-auto" method="POST" action="{{ route('callfollowups.pins.destroy', $pin) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-light border">Remove</button></form>
                </div>
            @empty
                <span class="text-muted">None pinned.</span>
            @endforelse
        </div>
    </div>

    {{-- Open automatic follow-ups --}}
    <div class="card mb-3 h-auto">
        <div class="card-header"><h6 class="card-title mb-0">Open automatic follow-ups</h6></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 small">
                <thead><tr><th>Due</th><th>Lead</th><th>Title</th><th>For</th><th>Why</th></tr></thead>
                <tbody>
                @forelse ($open as $f)
                    <tr>
                        <td class="text-nowrap">{{ $f->followup_date->format('j M, g:i A') }}</td>
                        <td>{{ $f->lead?->contact?->name ?: $f->lead?->title }}</td>
                        <td>
                            <span class="badge {{ $channelPill[$f->type] ?? 'bg-secondary' }}">{{ $f->type === 'whatsapp' ? 'WhatsApp' : 'Call' }}</span>
                            {{ $f->title }}@if ($f->attempt_no > 1) <span class="badge bg-light text-dark border">attempt {{ $f->attempt_no }}</span>@endif
                            @if ($f->whatsappMessage())<div class="text-muted fst-italic">“{{ \Illuminate\Support\Str::limit($f->whatsappMessage(), 110) }}”</div>@endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('callfollowups.reassign', $f) }}" class="d-flex gap-1">@csrf
                                <select name="user_id" class="form-select form-select-sm" style="min-width:9rem" onchange="this.form.submit()">
                                    <option value="">{{ $f->assignee?->name ?? 'Nobody' }}</option>
                                    @foreach ($people as $p)@continue($p->id === $f->assigned_to)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                                </select>
                            </form>
                        </td>
                        <td class="text-muted">{{ $f->assign_reason }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Nothing open.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Log --}}
    <div class="card mb-4 h-auto">
        <div class="card-header"><h6 class="card-title mb-0">What the rules decided</h6></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 small">
                <thead><tr><th>When</th><th>Rule</th><th>Lead</th><th>Result</th><th>Why</th></tr></thead>
                <tbody>
                @forelse ($log as $row)
                    <tr>
                        <td class="text-nowrap">{{ $row->created_at?->format('j M, g:i A') }}</td>
                        <td>@if ($row->rule)<span class="badge {{ $channelPill[$row->rule->type()] ?? 'bg-secondary' }}">{{ $row->rule->channelLabel() }}</span> @endif{{ $row->rule?->name }}</td>
                        <td>{{ $row->lead?->contact?->name ?: $row->lead?->title ?: '#'.$row->lead_id }}</td>
                        <td><span class="badge {{ $outcomePill[$row->outcome] ?? 'bg-secondary' }}">{{ str_replace('_', ' ', $row->outcome) }}</span></td>
                        <td class="text-muted">{{ $row->reason }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Nothing yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>

<script>
// A rule's channel decides which fields matter: a WhatsApp rule has a message and cannot use "call not answered".
document.querySelectorAll('.cfChannel').forEach(function (sel) {
    var form = sel.closest('.row');
    var title = form.querySelector('input[name="title"]');
    var trigger = form.querySelector('select[name="trigger"]');
    function apply() {
        var wa = sel.value === 'whatsapp';
        form.querySelectorAll('.cfWaOnly').forEach(function (el) { el.hidden = !wa; });
        var notAnswered = trigger.querySelector('option[value="call_not_answered"]');
        if (notAnswered) { notAnswered.disabled = wa; if (wa && trigger.value === 'call_not_answered') { trigger.value = 'lead_created'; } }
        if (title && (title.value === title.dataset.callTitle || title.value === title.dataset.waTitle)) {
            title.value = wa ? title.dataset.waTitle : title.dataset.callTitle;   // only touch a title nobody has changed
        }
    }
    sel.addEventListener('change', apply);
    apply();
});
document.querySelectorAll('.cfPreview').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var box = document.querySelector(btn.dataset.target);
        box.hidden = false; box.textContent = 'Looking…';
        fetch(btn.dataset.url, {headers: {'Accept': 'application/json'}}).then(function (r) { return r.json(); }).then(function (d) {
            if (!d.total) { box.textContent = 'No open lead matches this rule right now.'; return; }
            var html = '<div class="mb-1"><b>' + d.total + '</b> open leads match. Latest, and who each would go to:</div>';
            d.sample.forEach(function (s) {
                var row = document.createElement('div');
                row.textContent = s.lead + ' (' + s.where + ') → ' + (s.assignee || 'nobody') + '. ' + s.reason;
                html += row.outerHTML;
                if (s.message) {
                    var msg = document.createElement('div');
                    msg.className = 'text-muted fst-italic ms-3 mb-1';
                    msg.textContent = '“' + s.message + '”';
                    html += msg.outerHTML;
                }
            });
            box.innerHTML = html;
        }).catch(function () { box.textContent = 'Could not load the preview.'; });
    });
});
</script>
@endsection
