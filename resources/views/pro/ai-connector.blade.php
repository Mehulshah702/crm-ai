@extends(config('setupro.layout'))

@section(config('setupro.layout_section'))
<div class="pro-page" style="max-width:1100px">
    <div class="pro-page-head">
        <span class="pro-ai-logo" style="width:40px;height:40px;border-radius:12px">✨</span>
        <div><h3>Setu AI connector</h3><div class="pro-muted">Connect the AI that powers the assistant, reply suggestions, call summaries and daily nudges.</div></div>
        <div class="ms-auto">
            <span class="pro-pill {{ $ready ? 'is-mine' : '' }}" id="aiState">{{ $ready ? 'Connected' : ($enabled ? 'Not connected' : 'Switched off') }}</span>
        </div>
    </div>
    @unless ($canEdit)<div class="alert alert-info small">Only an admin can change these settings.</div>@endunless

    <form id="aiForm" autocomplete="off">
    <div class="pro-grid2">
        <div>
            <div class="pro-card">
                <h5>1. AI model <span class="pro-muted fw-normal">— for the assistant, replies and summaries</span></h5>
                <div class="pro-card-body">
                    <div class="pro-form">
                        <label style="grid-column:1/-1">Provider
                            <select class="form-select form-select-sm" name="provider" id="aiProvider">
                                @foreach ($providers as $k => $p)<option value="{{ $k }}" data-endpoint="{{ $p[1] }}" data-model="{{ $p[2] }}" @selected($provider === $k)>{{ $p[0] }}</option>@endforeach
                            </select></label>
                        <label style="grid-column:1/-1">API key
                            <input class="form-control form-control-sm" type="password" name="key" placeholder="{{ $keyMask ? 'Saved: '.$keyMask.' — leave empty to keep' : 'Paste the key from your provider' }}" autocomplete="new-password">
                            @if ($keyFromEnv)<span class="pro-muted">A key from the server's .env file is in use.</span>@endif</label>
                        <label>Model<input class="form-control form-control-sm" name="model" id="aiModel" value="{{ $model }}" placeholder="model name"></label>
                        <label>Endpoint<input class="form-control form-control-sm" name="endpoint" id="aiEndpoint" value="{{ $endpoint }}" placeholder="https://…/chat/completions"></label>
                    </div>
                    <div class="d-flex align-items-center gap-2 mt-3 flex-wrap">
                        <label class="sx-check mb-0"><input type="checkbox" name="enabled" value="1" @checked($enabled)> AI is on for the company</label>
                        @if ($keyMask)<label class="sx-check mb-0 ms-auto"><input type="checkbox" name="clear_key" value="1"> Remove saved key</label>@endif
                    </div>
                    <p class="pro-muted mt-2 mb-0">Where to get a key: OpenRouter → openrouter.ai/keys · OpenAI → platform.openai.com/api-keys · Claude → console.anthropic.com · Gemini → aistudio.google.com · Groq → console.groq.com.
                        The key is stored encrypted and only used by your SetuCRM server.</p>
                </div>
            </div>

            <div class="pro-card">
                <h5>2. Call recordings to text <span class="pro-muted fw-normal">— for the telecaller app</span></h5>
                <div class="pro-card-body">
                    <div class="pro-form">
                        <label style="grid-column:1/-1">Provider
                            <select class="form-select form-select-sm" name="stt_provider" id="sttProvider">
                                @foreach ($sttProviders as $k => $p)<option value="{{ $k }}" data-endpoint="{{ $p[1] }}" data-model="{{ $p[2] }}" @selected($sttProvider === $k)>{{ $p[0] }}</option>@endforeach
                            </select></label>
                        <label style="grid-column:1/-1">API key
                            <input class="form-control form-control-sm" type="password" name="stt_key" placeholder="{{ $sttKeyMask ? 'Saved: '.$sttKeyMask.' — leave empty to keep' : 'OpenAI or Groq key' }}" autocomplete="new-password"></label>
                        <label>Model<input class="form-control form-control-sm" name="stt_model" id="sttModel" value="{{ $sttModel }}"></label>
                        <label>Language <span class="pro-muted fw-normal">(empty = auto)</span><input class="form-control form-control-sm" name="stt_language" value="{{ $sttLanguage }}" placeholder="hi, gu, en"></label>
                        <label style="grid-column:1/-1">Endpoint<input class="form-control form-control-sm" name="stt_endpoint" id="sttEndpoint" value="{{ $sttEndpoint }}"></label>
                    </div>
                    @if ($sttKeyMask)<label class="sx-check mt-2 mb-0"><input type="checkbox" name="stt_clear_key" value="1"> Remove saved key</label>@endif
                    <p class="pro-muted mt-2 mb-0">Status: <b>{{ $sttReady ? 'connected' : 'not connected' }}</b>. Without it, recordings are still saved and playable on the lead.</p>
                </div>
            </div>
        </div>

        <div>
            <div class="pro-card">
                <h5>3. What AI does</h5>
                <div class="pro-card-body d-flex flex-column gap-2">
                    <label class="sx-check mb-0"><input type="checkbox" name="f_assistant" value="1" @checked($features['assistant'])> <b>Assistant</b> — the ✨ AI panel and “Ask AI” in every lead</label>
                    <label class="sx-check mb-0"><input type="checkbox" name="f_call_summary" value="1" @checked($features['call_summary'])> <b>Call summaries</b> — summary + next steps under each recorded call</label>
                    <label class="sx-check mb-0"><input type="checkbox" name="f_nudges" value="1" @checked($features['nudges'])> <b>Morning nudges</b> — at {{ $nudgeTime }} each person gets their quiet leads</label>
                    <label class="mt-2" style="font-size:12px;font-weight:700">A lead is “quiet” after
                        <span class="d-flex align-items-center gap-2 mt-1"><input class="form-control form-control-sm" type="number" min="1" max="60" name="stale_days" value="{{ $staleDays }}" style="width:90px"> days without a call, message or note</span></label>
                    <p class="pro-muted mb-0 mt-2">Reply suggestions in the WhatsApp inbox follow the Assistant switch. AI never sends messages or changes leads by itself: every action waits for a person to press it.</p>
                </div>
            </div>
            <div class="pro-card">
                <h5>Check</h5>
                <div class="pro-card-body">
                    <div class="d-flex gap-2 flex-wrap">
                        @if ($canEdit)<button class="btn btn-sm btn-primary">Save</button>
                        <button type="button" class="btn btn-sm btn-light border" id="aiTest">Save and test connection</button>@endif
                    </div>
                    <div id="aiOut" class="mt-2 small"></div>
                    <p class="pro-muted mt-3 mb-0">Last 30 days: {{ $usage }} assistant answers, {{ $callsDone }} call summaries.</p>
                </div>
            </div>
            <div class="pro-card">
                <h5>Connected to AI</h5>
                <div class="pro-card-body p-0">
                    <a class="pro-link-row" href="{{ route('pro.telecaller') }}"><b>Telecaller app</b><span class="pro-muted">API keys, call routing, call simulator</span></a>
                    <a class="pro-link-row" href="{{ route('pro.insights') }}"><b>Sales insights</b><span class="pro-muted">Team numbers and AI coach</span></a>
                    @if (Route::has('social.chats'))<a class="pro-link-row" href="{{ route('social.chats') }}"><b>WhatsApp inbox</b><span class="pro-muted">✨ reply suggestions</span></a>@endif
                </div>
            </div>
        </div>
    </div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const preset = (sel, ep, md) => {
        sel.addEventListener('change', () => {
            const o = sel.selectedOptions[0];
            if (o.dataset.endpoint || sel.value !== 'custom') document.getElementById(ep).value = o.dataset.endpoint;
            if (o.dataset.model) document.getElementById(md).value = o.dataset.model;
        });
    };
    preset(document.getElementById('aiProvider'), 'aiEndpoint', 'aiModel');
    preset(document.getElementById('sttProvider'), 'sttEndpoint', 'sttModel');
    const form = document.getElementById('aiForm');
    const out = document.getElementById('aiOut');
    async function save() {
        const fd = new FormData(form);
        const body = Object.fromEntries(fd);
        ['enabled', 'clear_key', 'stt_clear_key', 'f_assistant', 'f_nudges', 'f_call_summary'].forEach((k) => { body[k] = fd.has(k); });
        const r = await fetch(@json(route('pro.ai-connector.save')), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
        const d = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(d.message || (d.errors ? Object.values(d.errors)[0][0] : 'Not saved'));
        document.getElementById('aiState').textContent = d.ready ? 'Connected' : 'Not connected';
        form.querySelectorAll('input[type=password]').forEach((i) => { if (i.value) { i.value = ''; i.placeholder = 'Saved — leave empty to keep'; } });
        return d;
    }
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        try { await save(); out.innerHTML = '<span class="pro-done">✓ Saved</span>'; } catch (err) { out.innerHTML = `<span class="pro-ai-err">${esc(err.message)}</span>`; }
    });
    const t = document.getElementById('aiTest');
    if (t) t.addEventListener('click', async () => {
        t.disabled = true; out.textContent = 'Testing…';
        try {
            await save();
            const r = await fetch(@json(route('pro.ai-connector.test')), { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            const d = await r.json();
            out.innerHTML = d.ok ? `<span class="pro-done">✓ ${esc(d.message)}</span>` : `<span class="pro-ai-err">${esc(d.message)}</span>`;
            if (window.SetuPro) delete window.SetuPro._status;
        } catch (err) { out.innerHTML = `<span class="pro-ai-err">${esc(err.message)}</span>`; }
        t.disabled = false;
    });
});
</script>
@endsection
