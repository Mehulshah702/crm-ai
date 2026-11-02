@extends(config('walite.layout'))

@section(config('walite.layout_section'))
@include('walite.studio._style')
<style>
.bot-wrap { display: grid; grid-template-columns: 300px 1fr; gap: 18px; align-items: start; }
.bot-side { padding: 16px; position: sticky; top: 72px; }
.bot-side label { font-size: 12px; font-weight: 700; color: var(--bs-secondary-color); margin: 12px 0 4px; display: block; }
.bot-side label:first-child { margin-top: 0; }
.bot-steps { counter-reset: step; display: flex; flex-direction: column; gap: 10px; }
.bot-step { padding: 0; }
.bot-step-head { display: flex; align-items: center; gap: 10px; padding: 9px 12px; border-bottom: 1px solid var(--bs-border-color); }
.bot-num { width: 24px; height: 24px; border-radius: 50%; background: var(--bs-primary); color: #fff; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex: none; }
.bot-step[data-type="question"] .bot-num { background: #25D366; }
.bot-step[data-type="wait"] .bot-num { background: #F2994A; }
.bot-step[data-type="stop"] .bot-num, .bot-step[data-type="goto"] .bot-num { background: var(--bs-secondary-color); }
.bot-step-title { font-weight: 700; font-size: 13px; }
.bot-step-tools { margin-left: auto; display: flex; gap: 2px; }
.bot-step-tools button { border: 0; background: none; width: 26px; height: 26px; border-radius: 4px; color: var(--bs-secondary-color); }
.bot-step-tools button:hover { background: var(--bs-tertiary-bg); color: var(--bs-body-color); }
.bot-step-body { padding: 12px; display: grid; gap: 8px; }
.bot-step-body .row-inline { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 12px; }
.bot-step-body .row-inline .form-control, .bot-step-body .row-inline .form-select { width: auto; }
.bot-branch { display: grid; grid-template-columns: 1fr 160px 28px; gap: 6px; align-items: center; }
.bot-add { border: 1px dashed var(--bs-border-color); border-radius: 8px; padding: 10px; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.bot-hint { font-size: 11px; color: var(--bs-secondary-color); }
@media (max-width: 900px) { .bot-wrap { grid-template-columns: 1fr; } .bot-side { position: static; } }
</style>
<div class="container-fluid wls">
    @include('walite.studio._tabs')
    <div class="wls-head">
        <div><h4>{{ $bot->exists ? 'Edit Salesbot' : 'New Salesbot' }}</h4><p>Steps run from top to bottom. "Ask and wait" steps can jump to another step depending on the reply.</p></div>
        <div class="ms-auto d-flex gap-2">
            @if ($bot->exists)<button class="btn btn-sm btn-link text-danger" id="botDelete">Delete</button>@endif
            <a href="{{ route('walite.bots.index') }}" class="btn btn-sm btn-light border">Cancel</a>
            <button class="btn btn-sm btn-primary" id="botSave">Save</button>
        </div>
    </div>
    <div class="text-danger small mb-2" id="botErr" role="alert"></div>

    <div class="bot-wrap">
        <div class="wls-card bot-side">
            <label for="bName">Name</label>
            <input class="form-control form-control-sm" id="bName" maxlength="120">
            <label for="bTrigger">Starts when</label>
            <select class="form-select form-select-sm" id="bTrigger">@foreach ($triggers as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            <div data-for="keyword">
                <label for="bKeywords">Keywords <span class="fw-normal">(comma separated)</span></label>
                <input class="form-control form-control-sm" id="bKeywords" placeholder="price, rate, catalogue">
                <select class="form-select form-select-sm mt-1" id="bMatch"><option value="contains">Message contains a keyword</option><option value="exact">Message is exactly a keyword</option></select>
            </div>
            <div data-for="any_message">
                <label for="bCooldown">Run again for the same chat after</label>
                <div class="input-group input-group-sm"><input type="number" min="1" max="720" class="form-control" id="bCooldown"><span class="input-group-text">hours</span></div>
            </div>
            <div data-for="stage">
                <label for="bStages">Stages</label>
                <select class="form-select form-select-sm" id="bStages" multiple size="8">
                    @foreach ($stages as $pid => $list)
                        <optgroup label="{{ $pipelines[$pid] ?? 'Pipeline' }}">@foreach ($list as $sid => $sname)<option value="{{ $sid }}">{{ $sname }}</option>@endforeach</optgroup>
                    @endforeach
                </select>
                <div class="bot-hint mt-1">Hold Ctrl / Cmd to pick several.</div>
            </div>
            <div data-for="manual"><div class="bot-hint mt-2">Start it from a lead: open the lead → WhatsApp → <b>Run Salesbot</b>.</div></div>

            <label>WhatsApp numbers</label>
            <div class="bot-hint mb-1">Leave all unticked to use every number.</div>
            @forelse ($accounts as $a)
                <div class="form-check"><input class="form-check-input" type="checkbox" value="{{ $a->id }}" id="acc{{ $a->id }}" data-acc>
                    <label class="form-check-label fw-normal m-0" for="acc{{ $a->id }}" style="font-size:13px;color:var(--bs-body-color)">{{ $a->name }} @if ($a->phone)<span class="text-muted">+{{ $a->phone }}</span>@endif</label></div>
            @empty
                <div class="bot-hint">No WhatsApp Lite numbers yet.</div>
            @endforelse

            <div class="form-check mt-3"><input class="form-check-input" type="checkbox" id="bHuman"><label class="form-check-label fw-normal m-0" for="bHuman" style="font-size:13px;color:var(--bs-body-color)">Stop when a team member replies</label></div>
            <div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="bActive"><label class="form-check-label fw-normal m-0" for="bActive" style="font-size:13px;color:var(--bs-body-color)">Bot is on</label></div>
        </div>

        <div>
            <div class="bot-steps" id="steps"></div>
            <div class="bot-add mt-2">
                <span class="small fw-bold me-1">Add step:</span>
                @foreach ($stepTypes as $k => $v)<button type="button" class="btn btn-sm btn-light border" data-add="{{ $k }}">{{ $v }}</button>@endforeach
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const BOT = {!! json_encode($bot->only(['id', 'name', 'trigger', 'trigger_config', 'account_ids', 'steps', 'stop_on_human_reply', 'is_active']), JSON_HEX_TAG | JSON_HEX_AMP) !!};
    const TYPES = @json($stepTypes);
    const TEMPLATES = @json($templates);
    const STAGES = @json($stages);
    const PIPELINES = @json($pipelines);
    const USERS = @json($users);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    let steps = (BOT.steps || []).map((s) => Object.assign({}, s));
    const cfg = BOT.trigger_config || {};

    // ---- settings ----
    const $ = (id) => document.getElementById(id);
    $('bName').value = BOT.name || '';
    $('bTrigger').value = BOT.trigger || 'first_message';
    $('bKeywords').value = cfg.keywords || '';
    $('bMatch').value = cfg.match || 'contains';
    $('bCooldown').value = cfg.cooldown_hours || 24;
    [...$('bStages').options].forEach((o) => { o.selected = (cfg.stage_ids || []).map(String).includes(o.value); });
    document.querySelectorAll('[data-acc]').forEach((c) => { c.checked = (BOT.account_ids || []).map(String).includes(c.value); });
    $('bHuman').checked = BOT.stop_on_human_reply !== false;
    $('bActive').checked = !!BOT.is_active;
    const showTrigger = () => document.querySelectorAll('[data-for]').forEach((d) => { d.hidden = d.dataset.for !== $('bTrigger').value; });
    $('bTrigger').addEventListener('change', showTrigger); showTrigger();

    // ---- steps ----
    function targetSelect(name, val, idx, allowNext) {
        let o = (allowNext !== false ? '<option value="next">Next step</option>' : '') + '<option value="end">End the bot</option>';
        steps.forEach((s, j) => { if (j !== idx) o += '<option value="' + (j + 1) + '">Step ' + (j + 1) + ' — ' + esc(TYPES[s.type] || s.type) + '</option>'; });
        return '<select class="form-select form-select-sm" data-f="' + name + '">' + o.replace('value="' + esc(val) + '"', 'value="' + esc(val) + '" selected') + '</select>';
    }
    function messageFields(s) {
        const tpl = '<option value="">Write a message</option>' + TEMPLATES.map((t) => '<option value="' + t.id + '"' + (String(s.template_id) === String(t.id) ? ' selected' : '') + '>Template: ' + esc(t.name) + '</option>').join('');
        return '<select class="form-select form-select-sm" data-f="template_id">' + tpl + '</select>'
            + '<textarea class="form-control form-control-sm" rows="3" data-f="text" placeholder="Hi {first_name}…"' + (s.template_id ? ' hidden' : '') + '>' + esc(s.text || '') + '</textarea>'
            + '<div class="bot-hint">Placeholders: {first_name} {contact_name} {company_name} {lead_title} {my_name} {my_phone} {today}</div>';
    }
    function body(s, i) {
        switch (s.type) {
            case 'message': return messageFields(s);
            case 'question':
                return messageFields(s)
                    + '<div class="small fw-bold mt-1">Then, depending on the reply</div>'
                    + (s.branches || []).map((b, k) => '<div class="bot-branch" data-branch="' + k + '"><input class="form-control form-control-sm" data-b="keywords" value="' + esc(b.keywords) + '" placeholder="If the reply contains: 1, price, rate">'
                        + targetSelect('b_to_' + k, b.to || 'next', i).replace('data-f="b_to_' + k + '"', 'data-b="to"') + '<button type="button" class="btn btn-sm btn-light border" data-rm-branch="' + k + '" aria-label="Remove">×</button></div>').join('')
                    + '<div><button type="button" class="btn btn-sm btn-light border" data-add-branch>+ Add a reply option</button></div>'
                    + '<div class="row-inline">Any other reply → ' + targetSelect('else_to', s.else_to || 'next', i) + '</div>'
                    + '<div class="row-inline">No reply within <input type="number" min="1" class="form-control form-control-sm" style="width:90px" data-f="timeout_minutes" value="' + esc(s.timeout_minutes || 1440) + '"> minutes → ' + targetSelect('timeout_to', s.timeout_to || 'end', i) + '</div>';
            case 'wait': return '<div class="row-inline">Wait <input type="number" min="1" class="form-control form-control-sm" style="width:100px" data-f="minutes" value="' + esc(s.minutes || 60) + '"> minutes <span class="bot-hint">(60 = 1 hour, 1440 = 1 day)</span></div>';
            case 'tag': return '<input class="form-control form-control-sm" data-f="tags" value="' + esc(s.tags || '') + '" placeholder="Hot lead, Asked price">';
            case 'stage': {
                let o = '<option value="">Choose a stage…</option>';
                Object.keys(STAGES).forEach((pid) => { o += '<optgroup label="' + esc(PIPELINES[pid] || 'Pipeline') + '">' + Object.keys(STAGES[pid]).map((sid) => '<option value="' + sid + '"' + (String(s.stage_id) === sid ? ' selected' : '') + '>' + esc(STAGES[pid][sid]) + '</option>').join('') + '</optgroup>'; });
                return '<select class="form-select form-select-sm" data-f="stage_id">' + o + '</select><div class="bot-hint">Only moves leads that are in that stage\'s pipeline.</div>';
            }
            case 'assign': return '<select class="form-select form-select-sm" data-f="user_id"><option value="">Choose a person…</option>' + Object.keys(USERS).map((id) => '<option value="' + id + '"' + (String(s.user_id) === id ? ' selected' : '') + '>' + esc(USERS[id]) + '</option>').join('') + '</select>';
            case 'task': return '<input class="form-control form-control-sm" data-f="text" value="' + esc(s.text || '') + '" placeholder="Call {contact_name} about the price list">'
                + '<div class="row-inline">Due in <input type="number" min="0" class="form-control form-control-sm" style="width:100px" data-f="due_minutes" value="' + esc(s.due_minutes ?? 60) + '"> minutes</div>';
            case 'note': return '<textarea class="form-control form-control-sm" rows="2" data-f="text" placeholder="Asked for the price list on WhatsApp">' + esc(s.text || '') + '</textarea>';
            case 'goto': return '<div class="row-inline">Jump to ' + targetSelect('to', s.to || 'end', i, false) + '</div>';
            default: return '<div class="bot-hint">The bot stops here.</div>';
        }
    }
    function render() {
        $('steps').innerHTML = steps.map((s, i) => '<div class="wls-card bot-step" data-i="' + i + '" data-type="' + s.type + '"><div class="bot-step-head"><span class="bot-num">' + (i + 1) + '</span><span class="bot-step-title">' + esc(TYPES[s.type] || s.type) + '</span>'
            + '<span class="bot-step-tools"><button type="button" data-up title="Move up" aria-label="Move up">↑</button><button type="button" data-down title="Move down" aria-label="Move down">↓</button><button type="button" data-rm title="Remove step" aria-label="Remove step">×</button></span></div>'
            + '<div class="bot-step-body">' + body(s, i) + '</div></div>').join('') || '<div class="wls-card wls-empty">Add the first step below.</div>';
    }
    function sync(card) {
        const i = +card.dataset.i, s = steps[i];
        card.querySelectorAll('[data-f]').forEach((el) => { s[el.dataset.f] = el.value; });
        if (s.type === 'question') s.branches = [...card.querySelectorAll('[data-branch]')].map((row) => ({ keywords: row.querySelector('[data-b="keywords"]').value, to: row.querySelector('[data-b="to"]').value }));
    }
    $('steps').addEventListener('input', (e) => { const c = e.target.closest('.bot-step'); if (c) sync(c); });
    $('steps').addEventListener('change', (e) => {
        const c = e.target.closest('.bot-step'); if (!c) return; sync(c);
        if (e.target.dataset.f === 'template_id') { const ta = c.querySelector('[data-f="text"]'); if (ta) ta.hidden = !!e.target.value; }
    });
    $('steps').addEventListener('click', (e) => {
        const c = e.target.closest('.bot-step'); if (!c) return; const i = +c.dataset.i;
        if (e.target.closest('[data-rm]')) { steps.splice(i, 1); render(); }
        if (e.target.closest('[data-up]') && i > 0) { [steps[i - 1], steps[i]] = [steps[i], steps[i - 1]]; render(); }
        if (e.target.closest('[data-down]') && i < steps.length - 1) { [steps[i + 1], steps[i]] = [steps[i], steps[i + 1]]; render(); }
        if (e.target.closest('[data-add-branch]')) { sync(c); (steps[i].branches = steps[i].branches || []).push({ keywords: '', to: 'next' }); render(); }
        const rb = e.target.closest('[data-rm-branch]'); if (rb) { sync(c); steps[i].branches.splice(+rb.dataset.rmBranch, 1); render(); }
    });
    document.querySelectorAll('[data-add]').forEach((b) => b.addEventListener('click', () => {
        const t = b.dataset.add; const s = { type: t };
        if (t === 'question') Object.assign(s, { branches: [{ keywords: '', to: 'next' }], else_to: 'next', timeout_minutes: 1440, timeout_to: 'end' });
        steps.push(s); render();
        const last = $('steps').lastElementChild; if (last && last.scrollIntoView) last.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }));
    render();

    // ---- save / delete ----
    $('botSave').addEventListener('click', async () => {
        document.querySelectorAll('.bot-step').forEach(sync);
        const payload = {
            name: $('bName').value, trigger: $('bTrigger').value, is_active: $('bActive').checked, stop_on_human_reply: $('bHuman').checked,
            trigger_config: { keywords: $('bKeywords').value, match: $('bMatch').value, cooldown_hours: +$('bCooldown').value || 24, stage_ids: [...$('bStages').selectedOptions].map((o) => +o.value) },
            account_ids: [...document.querySelectorAll('[data-acc]:checked')].map((c) => +c.value),
            steps,
        };
        const url = BOT.id ? @json(url('walite/bots')) + '/' + BOT.id : @json(route('walite.bots.store'));
        const res = await fetch(url, { method: BOT.id ? 'PUT' : 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
        const d = await res.json().catch(() => ({}));
        if (!res.ok) { $('botErr').textContent = d.message || (d.errors && Object.values(d.errors)[0][0]) || 'Could not save'; window.scrollTo({ top: 0 }); return; }
        location.href = @json(route('walite.bots.index'));
    });
    const del = $('botDelete');
    if (del) del.addEventListener('click', async () => {
        const r = await Swal.fire({ title: 'Delete this Salesbot?', text: 'Conversations it is running now are stopped.', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545' });
        if (!r.isConfirmed) return;
        await fetch(@json(url('walite/bots')) + '/' + BOT.id, { method: 'DELETE', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
        location.href = @json(route('walite.bots.index'));
    });
});
</script>
@endsection
