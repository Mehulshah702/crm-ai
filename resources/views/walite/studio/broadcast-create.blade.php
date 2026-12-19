@extends(config('walite.layout'))

@section(config('walite.layout_section'))
@include('walite.studio._style')
<style>
.bc-wrap { display: grid; grid-template-columns: 1fr 340px; gap: 18px; align-items: start; }
.bc-sec { padding: 16px 18px; margin-bottom: 14px; }
.bc-sec h6 { font-size: 14px; font-weight: 700; margin: 0 0 12px; display: flex; gap: 8px; align-items: center; }
.bc-sec h6 span { width: 22px; height: 22px; border-radius: 50%; background: var(--bs-primary); color: #fff; font-size: 12px; display: inline-flex; align-items: center; justify-content: center; }
.bc-sec label.small { font-weight: 700; color: var(--bs-secondary-color); }
.bc-side { position: sticky; top: 72px; }
.bc-count { font-size: 28px; font-weight: 700; line-height: 1; }
.bc-checks { max-height: 168px; overflow: auto; border: 1px solid var(--bs-border-color); border-radius: 6px; padding: 6px 8px; background: var(--bs-body-bg); }
.bc-checks label { display: flex; gap: 6px; align-items: center; font-size: 13px; padding: 2px 0; cursor: pointer; }
.bc-filters { border-top: 1px dashed var(--bs-border-color); margin-top: 12px; padding-top: 12px; }
@media (max-width: 960px) { .bc-wrap { grid-template-columns: 1fr; } .bc-side { position: static; } }
</style>
<div class="container-fluid wls">
    @include('walite.studio._tabs')
    <div class="wls-head"><div><h4>New broadcast</h4><p>Choose who gets it, write the message, and set how fast it goes out.</p></div></div>

    <form id="bcForm" class="bc-wrap" enctype="multipart/form-data" onsubmit="return false">
        <div>
            {{-- 1. audience (numbered: these are the steps of the form, in order) --}}
            <div class="wls-card bc-sec">
                <h6><span>1</span>Who should get it</h6>
                @if ($leadIds)
                    <input type="hidden" name="lead_ids_csv" value="{{ implode(',', $leadIds) }}">
                    <div class="small">{{ count($leadIds) }} leads you selected in the list.</div>
                @else
                    <div class="row g-2">
                        <div class="col-sm-6"><label class="small" for="bcPipe">Pipeline</label>
                            <select class="form-select form-select-sm" id="bcPipe" name="pipeline_id">
                                <option value="">Choose…</option>
                                <option value="all" @selected($pipelineId === 'all')>All pipelines</option>
                                @foreach ($pipelines as $id => $name)<option value="{{ $id }}" @selected($pipelineId == $id)>{{ $name }}</option>@endforeach
                            </select></div>
                        <div class="col-sm-6"><label class="small" for="bcSaved">Leads matching</label>
                            <select class="form-select form-select-sm" id="bcSaved">
                                <option value="">Every lead in the pipeline</option>
                                @if ($filters)<option value="current" selected>The search you had open on the pipeline</option>@endif
                                @foreach ($saved as $s)<option value="{{ $s->id }}" data-params="{{ $s->params }}" data-pipeline="{{ $s->pipeline_id }}">Saved search: {{ $s->name }}</option>@endforeach
                            </select></div>
                    </div>
                    <div class="bc-filters">
                        <div class="row g-3">
                            <div class="col-sm-6"><label class="small">Stages <span class="fw-normal">(none ticked = every stage)</span></label>
                                <div class="bc-checks" id="bcStages"><div class="small text-muted">Choose a pipeline first.</div></div></div>
                            <div class="col-sm-6"><label class="small" for="bcTagMode">Tags</label>
                                <select class="form-select form-select-sm mb-1" id="bcTagMode">
                                    <option value="">No tag filter</option>
                                    <option value="any">Has any of the ticked tags</option>
                                    <option value="all">Has all of the ticked tags</option>
                                    <option value="exclude">Does not have the ticked tags</option>
                                    <option value="none">Has no tag at all</option>
                                </select>
                                <input class="form-control form-control-sm mb-1" id="bcTagFind" placeholder="Find a tag…" @disabled($tags->isEmpty())>
                                <div class="bc-checks" id="bcTags">
                                    @forelse ($tags as $t)<label data-name="{{ mb_strtolower($t->name) }}"><input type="checkbox" value="{{ $t->id }}"> {{ $t->name }}</label>@empty<div class="small text-muted">No tags yet.</div>@endforelse
                                </div></div>
                            <div class="col-sm-4"><label class="small" for="bcStatus">Lead status</label>
                                <select class="form-select form-select-sm" id="bcStatus"><option value="">Any</option><option value="open">Open</option><option value="won">Won</option><option value="lost">Lost</option></select></div>
                            <div class="col-sm-4"><label class="small" for="bcLimit">How many leads</label>
                                <input type="number" class="form-control form-control-sm" id="bcLimit" min="1" placeholder="All that match"></div>
                            <div class="col-sm-4"><label class="small" for="bcOrder">Which ones first</label>
                                <select class="form-select form-select-sm" id="bcOrder"><option value="newest">Newest leads first</option><option value="oldest">Oldest leads first</option><option value="random">Random</option></select></div>
                        </div>
                    </div>
                    <div class="small text-muted mt-2">These filters work on one pipeline or on all pipelines together, and on top of a saved search. A saved search from the pipeline page (city, source, owner…) shows up under "Leads matching".</div>
                @endif
                <div class="small text-muted mt-2">Leads tagged <b>{{ $optOut }}</b> are always left out. Anyone who replies <b>STOP</b> gets that tag.</div>
            </div>

            {{-- 2. message --}}
            <div class="wls-card bc-sec">
                <h6><span>2</span>Message</h6>
                <div class="row g-2 mb-2">
                    <div class="col-sm-6"><label class="small" for="bcName">Broadcast name <span class="fw-normal">(only you see this)</span></label><input class="form-control form-control-sm" id="bcName" name="name" maxlength="120" required placeholder="Diwali offer — Gujarat dealers"></div>
                    <div class="col-sm-6"><label class="small" for="bcTpl">Template</label>
                        <select class="form-select form-select-sm" id="bcTpl" name="template_id"><option value="">No template — write below</option>
                            @foreach ($templates as $t)<option value="{{ $t->id }}" data-body="{{ $t->body }}" data-media="{{ $t->media_name }}">{{ $t->name }}</option>@endforeach</select></div>
                </div>
                <textarea class="form-control" rows="7" name="body" id="bcBody" maxlength="4096" placeholder="Hi {first_name} 🙏&#10;Our new season price list is ready…"></textarea>
                <div class="small text-muted mt-1">Placeholders: @foreach ($placeholders as $k => $v)<code>{{ '{'.$k.'}' }}</code> @endforeach</div>
                <label class="small mt-3" for="bcFile">Attachments <span class="fw-normal">(optional, up to {{ \App\WaLite\Automation\Models\Broadcast::MAX_FILES }}: photos, videos, PDF, Word, Excel)</span></label>
                <input class="form-control form-control-sm" type="file" id="bcFile" name="files[]" multiple accept="image/*,video/*,application/pdf,.doc,.docx,.xls,.xlsx">
                <div class="small text-muted mt-1">The first file goes with the message; the others follow it, one message each.</div>
            </div>

            {{-- 3. sending --}}
            <div class="wls-card bc-sec">
                <h6><span>3</span>Sending</h6>
                <div class="row g-2">
                    <div class="col-sm-6"><label class="small" for="bcAcc">From WhatsApp number</label>
                        <select class="form-select form-select-sm" id="bcAcc" name="account_id" required>
                            @foreach ($accounts as $a)<option value="{{ $a->id }}" @disabled(! $a->isConnected())>{{ $a->name }}{{ $a->phone ? ' +'.$a->phone : '' }}{{ $a->isConnected() ? '' : ' — not connected' }}</option>@endforeach
                        </select></div>
                    <div class="col-sm-3"><label class="small" for="bcPm">Per minute</label><input type="number" class="form-control form-control-sm" id="bcPm" name="per_minute" min="1" max="{{ $limits['minute'] }}" value="4"></div>
                    <div class="col-sm-3"><label class="small" for="bcDay">Per day</label><input type="number" class="form-control form-control-sm" id="bcDay" name="daily_cap" min="1" max="{{ $limits['day'] }}" value="150"></div>
                </div>
                <div class="d-flex gap-3 mt-3 small">
                    <label class="d-flex gap-2 align-items-center"><input type="radio" name="when" value="now" checked> Start now</label>
                    <label class="d-flex gap-2 align-items-center"><input type="radio" name="when" value="later"> Schedule for</label>
                    <input type="datetime-local" class="form-control form-control-sm" name="scheduled_at" style="width:auto" disabled>
                </div>
                <div class="wls-warn mt-3">
                    <b>Keep your number safe.</b> These are linked WhatsApp numbers, not the official WhatsApp Business API. WhatsApp can block numbers that message many people who don't know them.
                    Send only to leads who contacted you or agreed to hear from you, keep it personal with placeholders, and stay at a few messages a minute
                    (hard limit {{ $limits['minute'] }} a minute and {{ $limits['day'] }} a day per number). For large campaigns, use SetuCRM's WhatsApp API bulk messages instead.
                </div>
                <label class="d-flex gap-2 align-items-start small mt-3"><input type="checkbox" name="confirm" value="1" class="mt-1"> These leads have contacted us or agreed to get WhatsApp messages from us.</label>
            </div>
        </div>

        <div class="bc-side">
            <div class="wls-card p-3 mb-3">
                <div class="small text-muted">Will be sent to</div>
                <div class="bc-count" id="bcNumbers">—</div>
                <div class="small text-muted" id="bcLeads">Choose a pipeline</div>
            </div>
            <div class="small fw-bold text-muted mb-2">Preview</div>
            <div class="wls-phone"><div class="wls-bubble" data-time="now" id="bcPreview"><span class="text-muted">Your message…</span></div></div>
            <div class="text-danger small mt-3" id="bcErr" role="alert"></div>
            <button class="btn btn-primary w-100 mt-2" id="bcGo">Start broadcast</button>
            <a href="{{ route('walite.broadcasts.index') }}" class="btn btn-link w-100">Cancel</a>
        </div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('bcForm');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const current = @json((object) $filters);
    const esc = (s) => String(s || '').replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));
    const sample = { first_name: 'Ramesh', contact_name: 'Ramesh Patel', company_name: 'Patel Agro', lead_title: '50 kg order', stage: 'Discussion', owner_name: 'Employee 1', my_name: 'Akshay', my_phone: '+91 98765 43210', today: new Date().toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) };
    const tplSel = document.getElementById('bcTpl'), body = document.getElementById('bcBody');

    function audienceBody() {
        const fd = new FormData();
        const ids = form.querySelector('[name=lead_ids_csv]');
        if (ids) { ids.value.split(',').forEach((i) => fd.append('lead_ids[]', i)); return fd; }
        const pipe = document.getElementById('bcPipe').value;
        if (!pipe) return null;
        fd.append('pipeline_id', pipe);
        const opt = document.getElementById('bcSaved').selectedOptions[0];
        let params = {};
        if (opt && opt.value === 'current') params = Object.assign({}, current);
        else if (opt && opt.dataset.params) params = JSON.parse(opt.dataset.params);
        const ticked = (id) => [...document.querySelectorAll('#' + id + ' input:checked')].map((i) => i.value);
        const stages = ticked('bcStages');
        if (stages.length) { if (pipe === 'all') { params.x_stage_names = stages; delete params.x_stages; } else { params.x_stages = stages.join(','); } }
        const mode = document.getElementById('bcTagMode').value, tags = ticked('bcTags');
        if (mode === 'none') params.x_no_tags = '1';
        else if (mode === 'exclude' && tags.length) params.x_exclude_tags = tags.join(',');
        else if ((mode === 'any' || mode === 'all') && tags.length) { params.x_tags = tags.join(','); params.x_tag_mode = mode; }
        const status = document.getElementById('bcStatus').value;
        if (status) params.x_status = status;
        const limit = parseInt(document.getElementById('bcLimit').value, 10);
        if (limit > 0) params.limit = limit;
        params.order = document.getElementById('bcOrder').value;
        fd.append('filters', JSON.stringify(params));
        return fd;
    }
    async function count() {
        const fd = audienceBody();
        if (!fd) { document.getElementById('bcNumbers').textContent = '—'; document.getElementById('bcLeads').textContent = 'Choose a pipeline'; return; }
        document.getElementById('bcLeads').textContent = 'Counting…';
        const res = await fetch(@json(route('walite.broadcasts.audience')), { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body: fd });
        const d = await res.json().catch(() => ({}));
        document.getElementById('bcNumbers').textContent = (d.numbers ?? 0) + ' numbers';
        document.getElementById('bcLeads').textContent = (d.leads ?? 0) + ' leads' + (d.numbers > d.max ? ' — only the first ' + d.max + ' are sent' : '');
    }
    function preview() {
        const opt = tplSel.selectedOptions[0];
        const text = body.value || (opt && opt.dataset.body) || '';
        const names = [...document.getElementById('bcFile').files].map((f) => f.name);
        const file = names[0] || (opt && opt.dataset.media) || '';
        let t = esc(text).replace(/\{([a-z_]+)\}/g, (m, k) => sample[k] !== undefined ? '<u>' + esc(sample[k]) + '</u>' : m)
            .replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/_([^_\n]+)_/g, '<i>$1</i>');
        document.getElementById('bcPreview').innerHTML = (file ? '<div class="wls-attach"><i class="fi fi-rr-document"></i>' + esc(file) + '</div>' : '') + (t || '<span class="text-muted">Your message…</span>')
            + names.slice(1).map((n) => '<div class="wls-attach mt-2"><i class="fi fi-rr-document"></i>' + esc(n) + '</div>').join('');
    }
    tplSel.addEventListener('change', () => { const o = tplSel.selectedOptions[0]; if (o && o.dataset.body && !body.value) body.placeholder = o.dataset.body; preview(); });
    body.addEventListener('input', preview);
    document.getElementById('bcFile').addEventListener('change', preview);
    const stagesBy = @json((object) $stagesByPipeline);
    function drawStages() {
        const box = document.getElementById('bcStages'); if (!box) return;
        const pipe = document.getElementById('bcPipe').value;
        let rows = [];
        if (pipe === 'all') {
            const seen = {};
            Object.values(stagesBy).forEach((st) => Object.values(st).forEach((n) => { const k = String(n).trim().toLowerCase(); if (!seen[k]) { seen[k] = 1; rows.push([String(n).trim(), String(n).trim()]); } }));
        } else if (pipe && stagesBy[pipe]) {
            rows = Object.entries(stagesBy[pipe]).map(([id, n]) => [id, n]);
        }
        box.innerHTML = rows.length ? rows.map(([v, n]) => '<label><input type="checkbox" value="' + esc(v) + '"> ' + esc(n) + '</label>').join('')
            : '<div class="small text-muted">' + (pipe ? 'This pipeline has no stages.' : 'Choose a pipeline first.') + '</div>';
    }
    let timer = null;
    const recount = () => { clearTimeout(timer); timer = setTimeout(count, 300); };
    ['bcPipe', 'bcSaved'].forEach((id) => { const el = document.getElementById(id); if (el) el.addEventListener('change', () => {
        if (id === 'bcSaved') { const o = el.selectedOptions[0]; if (o && o.dataset.pipeline) document.getElementById('bcPipe').value = o.dataset.pipeline; }
        drawStages(); count();
    }); });
    ['bcStages', 'bcTags'].forEach((id) => { const el = document.getElementById(id); if (el) el.addEventListener('change', recount); });
    ['bcTagMode', 'bcStatus', 'bcOrder'].forEach((id) => { const el = document.getElementById(id); if (el) el.addEventListener('change', recount); });
    const lim = document.getElementById('bcLimit'); if (lim) lim.addEventListener('input', recount);
    const find = document.getElementById('bcTagFind');
    if (find) find.addEventListener('input', () => { const q = find.value.trim().toLowerCase(); document.querySelectorAll('#bcTags label').forEach((l) => { l.style.display = !q || (l.dataset.name || '').includes(q) ? '' : 'none'; }); });
    drawStages();
    form.querySelectorAll('[name=when]').forEach((r) => r.addEventListener('change', () => { form.scheduled_at.disabled = form.querySelector('[name=when]:checked').value !== 'later'; }));
    count(); preview();

    document.getElementById('bcGo').addEventListener('click', async () => {
        const err = document.getElementById('bcErr'); err.textContent = '';
        const aud = audienceBody();
        if (!aud) { err.textContent = 'Choose a pipeline, or All pipelines.'; return; }
        const fd = new FormData(form);
        fd.delete('lead_ids_csv');
        for (const [k, v] of aud.entries()) fd.append(k, v);
        if (!fd.get('confirm')) fd.set('confirm', '0');
        if (document.getElementById('bcFile').files.length > {{ \App\WaLite\Automation\Models\Broadcast::MAX_FILES }}) { err.textContent = 'Attach at most {{ \App\WaLite\Automation\Models\Broadcast::MAX_FILES }} files.'; return; }
        const btn = document.getElementById('bcGo'); btn.disabled = true; btn.textContent = 'Preparing…';
        const res = await fetch(@json(route('walite.broadcasts.store')), { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body: fd });
        const d = await res.json().catch(() => ({}));
        btn.disabled = false; btn.textContent = 'Start broadcast';
        if (!res.ok) { err.textContent = d.message && !d.errors ? d.message : (d.errors ? Object.values(d.errors)[0][0] : 'Could not start'); return; }
        location.href = d.redirect;
    });
});
</script>
@endsection
