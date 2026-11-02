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
                                @foreach ($pipelines as $id => $name)<option value="{{ $id }}" @selected($pipelineId == $id)>{{ $name }}</option>@endforeach
                            </select></div>
                        <div class="col-sm-6"><label class="small" for="bcSaved">Leads matching</label>
                            <select class="form-select form-select-sm" id="bcSaved">
                                <option value="">Every lead in the pipeline</option>
                                @if ($filters)<option value="current" selected>The search you had open on the pipeline</option>@endif
                                @foreach ($saved as $s)<option value="{{ $s->id }}" data-params="{{ $s->params }}" data-pipeline="{{ $s->pipeline_id }}">Saved search: {{ $s->name }}</option>@endforeach
                            </select></div>
                    </div>
                    <div class="small text-muted mt-2">Tip: on the pipeline, open the search, set filters (tags, stage, city…) and save the search — it shows up here.</div>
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
                <label class="small mt-3" for="bcFile">Attachment <span class="fw-normal">(optional)</span></label>
                <input class="form-control form-control-sm" type="file" id="bcFile" name="file" accept="image/*,video/*,application/pdf,.doc,.docx,.xls,.xlsx">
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
        if (opt && opt.value === 'current') params = current;
        else if (opt && opt.dataset.params) params = JSON.parse(opt.dataset.params);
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
        document.getElementById('bcLeads').textContent = (d.leads ?? 0) + ' leads match' + (d.numbers > d.max ? ' — only the first ' + d.max + ' are sent' : '');
    }
    function preview() {
        const opt = tplSel.selectedOptions[0];
        const text = body.value || (opt && opt.dataset.body) || '';
        const file = (document.getElementById('bcFile').files[0] || {}).name || (opt && opt.dataset.media) || '';
        let t = esc(text).replace(/\{([a-z_]+)\}/g, (m, k) => sample[k] !== undefined ? '<u>' + esc(sample[k]) + '</u>' : m)
            .replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/_([^_\n]+)_/g, '<i>$1</i>');
        document.getElementById('bcPreview').innerHTML = (file ? '<div class="wls-attach"><i class="fi fi-rr-document"></i>' + esc(file) + '</div>' : '') + (t || '<span class="text-muted">Your message…</span>');
    }
    tplSel.addEventListener('change', () => { const o = tplSel.selectedOptions[0]; if (o && o.dataset.body && !body.value) body.placeholder = o.dataset.body; preview(); });
    body.addEventListener('input', preview);
    document.getElementById('bcFile').addEventListener('change', preview);
    ['bcPipe', 'bcSaved'].forEach((id) => { const el = document.getElementById(id); if (el) el.addEventListener('change', () => {
        if (id === 'bcSaved') { const o = el.selectedOptions[0]; if (o && o.dataset.pipeline) document.getElementById('bcPipe').value = o.dataset.pipeline; }
        count();
    }); });
    form.querySelectorAll('[name=when]').forEach((r) => r.addEventListener('change', () => { form.scheduled_at.disabled = form.querySelector('[name=when]:checked').value !== 'later'; }));
    count(); preview();

    document.getElementById('bcGo').addEventListener('click', async () => {
        const err = document.getElementById('bcErr'); err.textContent = '';
        const aud = audienceBody();
        if (!aud) { err.textContent = 'Choose a pipeline.'; return; }
        const fd = new FormData(form);
        fd.delete('lead_ids_csv');
        for (const [k, v] of aud.entries()) fd.append(k, v);
        if (!fd.get('confirm')) fd.set('confirm', '0');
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
