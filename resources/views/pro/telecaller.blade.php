@extends(config('setupro.layout'))

@section(config('setupro.layout_section'))
@php
    $stagesJson = $stages->map(fn ($g) => $g->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values());
@endphp
<div class="pro-page">
    <div class="pro-page-head">
        <h3>Telecaller app connector</h3>
        <span class="pro-pill">AI call logging</span>
        <div class="ms-auto">
            <a class="pro-pill {{ $aiReady ? 'is-mine' : '' }}" href="{{ route('pro.ai-connector') }}" style="text-decoration:none">AI summary: {{ $aiReady ? 'on' : 'connect AI' }}</a>
            <a class="pro-pill {{ $transcribeReady ? 'is-mine' : '' }}" href="{{ route('pro.ai-connector') }}" style="text-decoration:none">Recording to text: {{ $transcribeReady ? 'on' : 'connect' }}</a>
        </div>
    </div>
    <p class="pro-muted" style="max-width:820px">Every call made or received in the telecaller app is logged on the lead. A number that is not in SetuCRM becomes a new lead in the employee's incoming stage.
        Recordings play in the lead's timeline; AI turns them into text, writes a summary under the call and asks you about the next step.</p>

    <div class="pro-grid2">
        <div>
            <div class="pro-card">
                <h5>Where new callers go</h5>
                <div class="pro-card-body p-0">
                    <table class="pro-table">
                        <thead><tr><th>Employee</th><th>Pipeline</th><th>Stage</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($routes as $uid => $r)
                            <tr data-route="{{ $uid }}">
                                <td><b>{{ $r['name'] }}</b>@if (! $r['custom'])<div class="pro-muted">automatic</div>@endif</td>
                                <td><select class="form-select form-select-sm" data-pipe>@foreach ($pipelines as $p)<option value="{{ $p->id }}" @selected($r['pipeline_id'] == $p->id)>{{ $p->name }}</option>@endforeach</select></td>
                                <td><select class="form-select form-select-sm" data-stage data-current="{{ $r['stage_id'] }}"></select></td>
                                <td><button type="button" class="btn btn-sm btn-light border" data-save-route>Save</button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <p class="pro-muted px-3 py-2 mb-0">Automatic = the employee's own pipeline, in a stage named "Incoming…" if there is one, else its first stage. Tip: add a stage called "Incoming leads" at the start of each pipeline.</p>
                </div>
            </div>

            <div class="pro-card">
                <h5>Try it: simulate a call</h5>
                <div class="pro-card-body">
                    <form id="proSim" class="pro-form">
                        <label>Mobile number<input class="form-control form-control-sm" name="phone" required placeholder="98765 43210"></label>
                        <label>Caller name (optional)<input class="form-control form-control-sm" name="name" placeholder="From the phone's contacts"></label>
                        <label>Direction<select class="form-select form-select-sm" name="direction"><option value="in">Incoming</option><option value="out">Outgoing</option></select></label>
                        <label>Result<select class="form-select form-select-sm" name="status"><option value="answered">Answered</option><option value="missed">Missed</option></select></label>
                        <label>Length (seconds)<input class="form-control form-control-sm" type="number" name="duration" value="95" min="0"></label>
                        <label>Recording (optional)<input class="form-control form-control-sm" type="file" name="recording" accept="audio/*"></label>
                        <label style="grid-column:1/-1">What was said (optional — tests the AI summary without a recording)
                            <textarea class="form-control form-control-sm" name="transcript" rows="4" placeholder="Customer: Namaste, I saw your seaweed extract on IndiaMART. I need 200 litres for my farm in Rajkot. Can you send price and a sample?&#10;Salesperson: Yes sir, I will send the price list on WhatsApp today and the sample by Friday."></textarea></label>
                        <div style="grid-column:1/-1;display:flex;gap:8px;align-items:center"><button class="btn btn-sm btn-primary">Log this call</button><span class="pro-muted">Test calls are marked "Test" on the lead.</span></div>
                    </form>
                    <div id="proSimOut" class="mt-2"></div>
                </div>
            </div>
        </div>

        <div>
            <div class="pro-card">
                <h5>App connection (API keys)</h5>
                <div class="pro-card-body">
                    <form id="proTok" class="pro-form mb-2">
                        <label>Key name<input class="form-control form-control-sm" name="name" required placeholder="e.g. Ravi's phone"></label>
                        @if ($manager)
                        <label>For employee<select class="form-select form-select-sm" name="user_id">@foreach ($routes as $uid => $r)<option value="{{ $uid }}">{{ $r['name'] }}</option>@endforeach</select></label>
                        @endif
                        <div><button class="btn btn-sm btn-primary">Create key</button></div>
                    </form>
                    <div id="proTokOut"></div>
                    <table class="pro-table">
                        <thead><tr><th>Key</th><th>Employee</th><th>Last used</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($tokens as $t)
                            <tr><td>{{ $t->name }} <span class="pro-muted">…{{ $t->hint }}</span></td><td>{{ \App\SetuPro\Services\Pro::userName($t->user_id) }}</td>
                                <td class="pro-muted">{{ $t->last_used_at ? \Illuminate\Support\Carbon::parse($t->last_used_at)->diffForHumans() : 'never' }}</td>
                                <td><button type="button" class="btn btn-sm btn-link text-danger p-0" data-del-token="{{ $t->id }}">Remove</button></td></tr>
                        @empty
                            <tr><td colspan="4" class="pro-empty">No keys yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                    <details class="mt-3"><summary class="fw-bold" style="cursor:pointer;font-size:13px">API for the app developer</summary>
<div class="pro-code mt-2">Base: {{ $apiBase }}
Header: Authorization: Bearer &lt;key&gt;

GET  /me                      who the key belongs to, where new leads go
GET  /lookup?phone=98…        caller ID: lead, owner, stage
POST /calls                   JSON: phone*, direction* (in|out), status (answered|missed|rejected|busy),
                              started_at (ISO 8601), duration (seconds), external_id (app's id; resend = update),
                              name (from phone contacts), transcript (optional)
                              → {call_id, lead_id, lead: matched|created|none}
POST /calls/{call_id}/recording   multipart "file" (mp3, m4a, aac, wav, ogg, amr; max {{ config('setupro.recording_max_mb') }} MB)

curl -X POST {{ $apiBase }}/calls -H "Authorization: Bearer setu_…" -H "Content-Type: application/json" \
  -d '{"phone":"+919876543210","direction":"in","status":"answered","duration":95,"external_id":"call-123"}'</div></details>
                </div>
            </div>

            <div class="pro-card">
                <h5>Latest calls</h5>
                <div class="pro-card-body p-0">
                    <table class="pro-table">
                        <tbody>
                        @forelse ($recent as $c)
                            <tr><td>{{ $c->direction === 'in' ? '↙︎' : '↗︎' }} {{ $c->phone }}@if ($c->is_test) <span class="pro-pill">Test</span>@endif
                                    <div class="pro-muted">{{ \App\SetuPro\Services\Pro::userName($c->user_id) }} · {{ $c->status }} · {{ gmdate('i:s', (int) $c->duration_sec) }} · {{ \Illuminate\Support\Carbon::parse($c->started_at)->diffForHumans() }}</div></td>
                                <td>@if ($c->lead_id)<a href="{{ \App\SetuPro\Services\Pro::leadUrl($c->lead_id) }}">Lead #{{ $c->lead_id }}</a>@endif</td>
                                <td class="pro-muted">{{ ['done' => 'AI summary', 'pending' => 'AI working', 'failed' => 'AI failed', 'off' => 'AI off', 'none' => ''][$c->ai_status] ?? '' }}</td></tr>
                        @empty
                            <tr><td class="pro-empty">No calls yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const STAGES = {!! json_encode($stagesJson, JSON_HEX_TAG) !!};
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    async function call(url, method, body, isForm) {
        const r = await fetch(url, { method, credentials: 'same-origin', headers: Object.assign({ Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, isForm ? {} : { 'Content-Type': 'application/json' }), body: isForm ? body : JSON.stringify(body || {}) });
        const d = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(d.error || d.message || (d.errors ? Object.values(d.errors)[0][0] : 'Failed'));
        return d;
    }
    document.querySelectorAll('[data-route]').forEach((tr) => {
        const pipe = tr.querySelector('[data-pipe]'), st = tr.querySelector('[data-stage]');
        const fill = () => { st.innerHTML = (STAGES[pipe.value] || []).map((s) => `<option value="${s.id}">${esc(s.name)}</option>`).join(''); if (st.dataset.current) st.value = st.dataset.current; };
        fill(); pipe.addEventListener('change', () => { st.dataset.current = ''; fill(); });
        tr.querySelector('[data-save-route]').addEventListener('click', async () => {
            try { await call(@json(route('pro.routes.save')), 'POST', { user_id: +tr.dataset.route, pipeline_id: +pipe.value, stage_id: +st.value }); Swal.fire({ toast: true, position: 'bottom-end', icon: 'success', title: 'Saved', timer: 1500, showConfirmButton: false }); }
            catch (e) { Swal.fire({ icon: 'error', title: e.message }); }
        });
    });
    document.getElementById('proTok').addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            const d = await call(@json(route('pro.tokens.store')), 'POST', Object.fromEntries(new FormData(e.target)));
            document.getElementById('proTokOut').innerHTML = `<div class="alert alert-success small">Copy this key into the app now — it is shown only once:<div class="pro-code mt-1">${esc(d.token)}</div></div>`;
        } catch (err) { Swal.fire({ icon: 'error', title: err.message }); }
    });
    document.querySelectorAll('[data-del-token]').forEach((b) => b.addEventListener('click', async () => {
        const ok = await Swal.fire({ icon: 'warning', title: 'Remove this key?', text: 'The app using it stops logging calls.', showCancelButton: true, confirmButtonText: 'Remove' });
        if (!ok.isConfirmed) return;
        await call(@json(url('pro/tokens')) + '/' + b.dataset.delToken, 'DELETE'); location.reload();
    }));
    document.getElementById('proSim').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = e.target.querySelector('button'); btn.disabled = true; btn.textContent = 'Logging…';
        const out = document.getElementById('proSimOut');
        try {
            const d = await call(@json(route('pro.simulate')), 'POST', new FormData(e.target), true);
            const what = { created: 'A new lead was created', matched: 'Matched the existing lead', none: 'No lead (no pipeline for this employee)' }[d.result];
            out.innerHTML = `<div class="alert alert-success small mb-0"><b>${what}.</b> ${d.call.summary ? '<div class="mt-1"><b>AI summary:</b> ' + esc(d.call.summary) + '</div>' : (d.call.ai_error ? '<div class="mt-1">' + esc(d.call.ai_error) + '</div>' : '')}
                ${d.url ? `<a class="btn btn-sm btn-primary mt-2" href="${esc(d.url)}">Open the lead</a>` : ''}</div>`;
        } catch (err) { out.innerHTML = `<div class="alert alert-danger small mb-0">${esc(err.message)}</div>`; }
        btn.disabled = false; btn.textContent = 'Log this call';
    });
});
</script>
@endsection
