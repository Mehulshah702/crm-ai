@php
    $r = $rule;
    [$delayValue, $delayUnit] = $delayParts((int) ($r->delay_minutes ?? 5));
    $retryHours = $r ? $r->retry_delay_minutes / 60 : 2;
    $uid = $r ? 'r'.$r->id : 'rnew';
    // the placeholder is written in two parts: a literal pair of braces would end a Blade echo early
    $defaultTitle = 'Call '.'{'.'{name}'.'}';
    $defaultWaTitle = 'WhatsApp '.'{'.'{name}'.'}';
    $isWa = ($r->channel ?? 'call') === 'whatsapp';
@endphp
<div class="row g-2 small">
    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}name">Name</label>
        <input class="form-control form-control-sm" id="{{ $uid }}name" name="name" maxlength="120" required value="{{ old('name', $r->name ?? '') }}" placeholder="New lead: call within 5 minutes">
    </div>
    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}trigger">When</label>
        <select class="form-select form-select-sm" id="{{ $uid }}trigger" name="trigger">
            @foreach ($triggers as $key => $label)<option value="{{ $key }}" @selected(($r->trigger ?? 'lead_created') === $key)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}title">Follow-up title</label>
        <input class="form-control form-control-sm" id="{{ $uid }}title" name="title" maxlength="255" required value="{{ old('title', $r->title ?? $defaultTitle) }}"
               data-call-title="{{ $defaultTitle }}" data-wa-title="{{ $defaultWaTitle }}">
    </div>

    {{-- Channel: a call to place, or a WhatsApp message to send (the person taps "WhatsApp from my phone"; the chat opens with the text filled in) --}}
    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}channel">What to ask for</label>
        <select class="form-select form-select-sm cfChannel" id="{{ $uid }}channel" name="channel">
            @foreach ($channels as $key => $label)<option value="{{ $key }}" @selected(old('channel', $r->channel ?? 'call') === $key)>{{ $label }}{{ $key === 'whatsapp' ? ': send a message' : ': place a call' }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-8 cfWaOnly" @unless (old('channel', $isWa ? 'whatsapp' : 'call') === 'whatsapp') hidden @endunless>
        <label class="form-label mb-1" for="{{ $uid }}message">Message to send</label>
        <textarea class="form-control form-control-sm" id="{{ $uid }}message" name="message" rows="2" maxlength="1000" placeholder="{{ $defaultMessage }}">{{ old('message', $r->message ?? '') }}</textarea>
        <div class="form-text">Leave empty to use the placeholder text. Fill-ins: <code>@{{name}}</code> <code>@{{business_name}}</code> <code>@{{phone}}</code> <code>@{{email}}</code> and <code>@{{rep_name}}</code> (the person it is for).</div>
    </div>

    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}pipeline">Only in pipeline</label>
        <select class="form-select form-select-sm" id="{{ $uid }}pipeline" name="pipeline_id">
            <option value="">Any</option>
            @foreach ($pipelines as $p)<option value="{{ $p->id }}" @selected(($r->pipeline_id ?? null) == $p->id)>{{ $p->name }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}stage">Only in stage</label>
        <select class="form-select form-select-sm" id="{{ $uid }}stage" name="stage_id">
            <option value="">Any</option>
            @foreach ($stages as $s)<option value="{{ $s->id }}" @selected(($r->stage_id ?? null) == $s->id)>{{ $stageLabel($s) }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}source">Only from source</label>
        <select class="form-select form-select-sm" id="{{ $uid }}source" name="source_id">
            <option value="">Any</option>
            @foreach ($sources as $s)<option value="{{ $s->id }}" @selected(($r->source_id ?? null) == $s->id)>{{ $s->name }}</option>@endforeach
        </select>
    </div>

    <div class="col-md-4">
        <label class="form-label mb-1">Follow up after</label>
        <div class="input-group input-group-sm">
            <input class="form-control" type="number" min="0" max="999" name="delay_value" value="{{ old('delay_value', $delayValue) }}" aria-label="Delay">
            <select class="form-select" name="delay_unit" aria-label="Delay unit">
                @foreach (['minutes', 'hours', 'days'] as $u)<option value="{{ $u }}" @selected(old('delay_unit', $delayUnit) === $u)>{{ $u }}</option>@endforeach
            </select>
        </div>
    </div>
    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}prio">Follow-up priority</label>
        <select class="form-select form-select-sm" id="{{ $uid }}prio" name="priority">
            @foreach ($priorities as $p)<option value="{{ $p }}" @selected(($r->priority ?? 'medium') === $p)>{{ ucwords(str_replace('_', ' ', $p)) }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}cap">At most per lead per day</label>
        <input class="form-control form-control-sm" id="{{ $uid }}cap" type="number" min="1" max="20" name="daily_cap" value="{{ old('daily_cap', $r->daily_cap ?? 3) }}">
    </div>

    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}att">"Not answered": calls in total (first included)</label>
        <input class="form-control form-control-sm" id="{{ $uid }}att" type="number" min="1" max="10" name="max_attempts" value="{{ old('max_attempts', $r->max_attempts ?? 3) }}">
    </div>
    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}retry">"Not answered": wait before the next call (hours)</label>
        <input class="form-control form-control-sm" id="{{ $uid }}retry" type="number" step="0.5" min="0.1" max="720" name="retry_delay_hours" value="{{ old('retry_delay_hours', $retryHours) }}">
    </div>
    <div class="col-md-4">
        <label class="form-label mb-1" for="{{ $uid }}idle">"No activity": days without any</label>
        <input class="form-control form-control-sm" id="{{ $uid }}idle" type="number" min="1" max="365" name="idle_days" value="{{ old('idle_days', $r->idle_days ?? 7) }}">
    </div>

    <div class="col-md-8">
        <span class="form-label d-block mb-1">Only leads with priority (none ticked = any)</span>
        <div class="d-flex flex-wrap gap-3">
            @foreach ($priorities as $p)
                <label class="form-check-label"><input class="form-check-input" type="checkbox" name="priorities[]" value="{{ $p }}" @checked(in_array($p, (array) ($r->priorities ?? [])))> {{ ucwords(str_replace('_', ' ', $p)) }}</label>
            @endforeach
        </div>
    </div>
    <div class="col-md-4 d-flex align-items-end">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="business_hours" value="1" id="{{ $uid }}bh" @checked($r ? $r->business_hours : true)>
            <label class="form-check-label" for="{{ $uid }}bh">Only inside calling hours</label>
        </div>
    </div>
</div>
