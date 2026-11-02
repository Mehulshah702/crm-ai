@extends(config('walite.layout'))

@section(config('walite.layout_section'))
@include('walite.studio._style')
<div class="container-fluid wls">
    @include('walite.studio._tabs')
    <div class="wls-head">
        <div>
            <h4>Message templates</h4>
            <p>Ready-made WhatsApp messages for your team, the Salesbot and broadcasts. Placeholders like <code>{first_name}</code> are filled for each lead.</p>
        </div>
        @if ($isAdmin)
            <button class="btn btn-primary btn-sm ms-auto" data-new><i class="fi fi-rr-plus"></i> New template</button>
        @endif
    </div>

    @if ($templates->isEmpty())
        <div class="wls-card wls-empty">
            <b>No templates yet</b>
            Create your greeting, price-list and follow-up messages once, then send them from any chat in two clicks.
            @if ($isAdmin)<div class="mt-3"><button class="btn btn-primary btn-sm" data-new>Create the first template</button></div>@endif
        </div>
    @else
        <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Filter by category">
            <button class="btn btn-sm btn-light border is-cat active" data-cat="">All <span class="text-muted">{{ $templates->count() }}</span></button>
            @foreach ($templates->groupBy('category') as $cat => $group)
                <button class="btn btn-sm btn-light border is-cat" data-cat="{{ $cat }}">{{ $categories[$cat] ?? 'Other' }} <span class="text-muted">{{ $group->count() }}</span></button>
            @endforeach
        </div>
        <div class="wls-grid" id="tplGrid">
            @foreach ($templates as $t)
                <button type="button" class="wls-card wls-tpl" data-cat="{{ $t->category }}" data-edit="{{ json_encode(['id' => $t->id, 'name' => $t->name, 'category' => $t->category, 'body' => $t->body, 'media_name' => $t->media_name, 'media_url' => $t->media_path ? route('walite.templates.media', $t) : null]) }}" @unless($isAdmin) disabled @endunless>
                    <div class="d-flex align-items-center gap-2 w-100"><h6 class="text-truncate">{{ $t->name }}</h6><span class="wls-pill ms-auto">{{ $t->categoryLabel() }}</span></div>
                    <div class="wls-body">{{ $t->body ?: '(attachment only)' }}</div>
                    <div class="wls-meta">
                        @if ($t->media_name)<span title="{{ $t->media_name }}"><i class="fi fi-rr-clip"></i> {{ \Illuminate\Support\Str::limit($t->media_name, 22) }}</span>@endif
                        <span class="ms-auto">Used {{ $t->used_count }}×</span>
                    </div>
                </button>
            @endforeach
        </div>
    @endif
</div>

@if ($isAdmin)
<div class="modal fade" id="tplModal" tabindex="-1" aria-labelledby="tplTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="tplForm" enctype="multipart/form-data">
            <div class="modal-header"><h5 class="modal-title" id="tplTitle">New template</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-lg-7">
                        <input type="hidden" name="id">
                        <div class="row g-2 mb-3">
                            <div class="col-sm-7"><label class="form-label small fw-bold">Template name</label><input class="form-control" name="name" required maxlength="120" placeholder="e.g. Price list — first reply"></div>
                            <div class="col-sm-5"><label class="form-label small fw-bold">Category</label>
                                <select class="form-select" name="category">@foreach ($categories as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                        </div>
                        <label class="form-label small fw-bold" for="tplBody">Message</label>
                        <div class="wls-toolbar">
                            <button type="button" class="btn btn-light border" data-wrap="*" title="Bold"><b>B</b></button>
                            <button type="button" class="btn btn-light border" data-wrap="_" title="Italic"><i>I</i></button>
                            <button type="button" class="btn btn-light border" data-wrap="~" title="Strikethrough"><s>S</s></button>
                            <select class="form-select form-select-sm" style="width:auto" data-ph aria-label="Insert placeholder">
                                <option value="">+ Placeholder</option>
                                @foreach ($placeholders as $k => $v)<option value="{{ '{'.$k.'}' }}">{{ $v }}</option>@endforeach
                            </select>
                            @if ($aiReady)
                                <button type="button" class="btn btn-light border ms-auto" data-ai><i class="fi fi-rr-magic-wand"></i> Write with AI</button>
                            @endif
                        </div>
                        <textarea class="form-control" id="tplBody" name="body" rows="9" maxlength="4096" placeholder="Hi {first_name} 🙏&#10;Thank you for your interest in {company_name}…"></textarea>
                        <div class="d-flex justify-content-between small text-muted mt-1"><span>*bold* &nbsp;_italic_ &nbsp;~strike~</span><span data-len>0 / 4096</span></div>

                        <label class="form-label small fw-bold mt-3">Attachment <span class="fw-normal text-muted">(optional — catalogue PDF, product photo…)</span></label>
                        <div class="d-flex align-items-center gap-2">
                            <input type="file" class="form-control" name="file" accept="image/*,video/*,application/pdf,.doc,.docx,.xls,.xlsx">
                            <span class="small text-nowrap" data-current hidden></span>
                        </div>
                        <input type="hidden" name="remove_file" value="0">
                        <div class="text-danger small mt-2" data-err role="alert"></div>
                    </div>
                    <div class="col-lg-5">
                        <div class="small fw-bold text-muted mb-2">Preview <span class="fw-normal">(sample lead)</span></div>
                        <div class="wls-phone"><div class="wls-bubble" data-time="11:24" id="tplPreview"></div></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-link text-danger me-auto" data-del hidden>Delete template</button>
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Save template</button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const urls = { store: @json(route('walite.templates.store')), base: @json(url('walite/templates')), ai: @json(route('walite.templates.ai')) };
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const modalEl = document.getElementById('tplModal');
    const modal = new bootstrap.Modal(modalEl);
    const form = document.getElementById('tplForm');
    const body = form.body;
    const sample = { first_name: 'Ramesh', contact_name: 'Ramesh Patel', company_name: 'Patel Agro', lead_title: '50 kg order', stage: 'Discussion', owner_name: 'Employee 1', my_name: 'Akshay', my_phone: '+91 98765 43210', today: new Date().toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) };
    const esc = (s) => s.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));
    let current = null;

    function preview() {
        let t = esc(body.value || '').replace(/\{([a-z_]+)\}/g, (m, k) => sample[k] !== undefined ? '<u>' + esc(sample[k]) + '</u>' : m);
        t = t.replace(/\*([^*\n]+)\*/g, '<b>$1</b>').replace(/_([^_\n]+)_/g, '<i>$1</i>').replace(/~([^~\n]+)~/g, '<s>$1</s>');
        const file = form.file.files[0] ? form.file.files[0].name : (current && current.media_name && form.remove_file.value !== '1' ? current.media_name : '');
        document.getElementById('tplPreview').innerHTML = (file ? '<div class="wls-attach"><i class="fi fi-rr-document"></i>' + esc(file) + '</div>' : '') + (t || '<span class="text-muted">Your message…</span>');
        form.querySelector('[data-len]').textContent = body.value.length + ' / 4096';
    }
    function open(t) {
        current = t; form.reset(); form.querySelector('[data-err]').textContent = '';
        form.id.value = t ? t.id : ''; form.name.value = t ? t.name : ''; form.category.value = t ? (t.category || 'other') : 'greeting';
        body.value = t ? (t.body || '') : ''; form.remove_file.value = '0';
        const cur = form.querySelector('[data-current]');
        cur.hidden = !(t && t.media_name);
        if (t && t.media_name) cur.innerHTML = '<a href="' + t.media_url + '" target="_blank" rel="noopener">' + esc(t.media_name) + '</a> · <a href="#" data-rm>remove</a>';
        form.querySelector('[data-del]').hidden = !t;
        document.getElementById('tplTitle').textContent = t ? 'Edit template' : 'New template';
        preview(); modal.show();
    }
    document.querySelectorAll('[data-new]').forEach((b) => b.addEventListener('click', () => open(null)));
    document.querySelectorAll('[data-edit]').forEach((b) => b.addEventListener('click', () => open(JSON.parse(b.dataset.edit))));
    document.querySelectorAll('.is-cat').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('.is-cat').forEach((x) => x.classList.toggle('active', x === b));
        document.querySelectorAll('#tplGrid [data-cat]').forEach((c) => { c.hidden = !!b.dataset.cat && c.dataset.cat !== b.dataset.cat; });
    }));
    body.addEventListener('input', preview);
    form.file.addEventListener('change', preview);
    form.addEventListener('click', (e) => {
        if (e.target.closest('[data-rm]')) { e.preventDefault(); form.remove_file.value = '1'; form.querySelector('[data-current]').hidden = true; preview(); }
    });
    form.querySelectorAll('[data-wrap]').forEach((b) => b.addEventListener('click', () => {
        const w = b.dataset.wrap, s = body.selectionStart, e = body.selectionEnd, v = body.value;
        body.value = v.slice(0, s) + w + (v.slice(s, e) || 'text') + w + v.slice(e);
        body.focus(); body.setSelectionRange(s + 1, s + 1 + ((e - s) || 4)); preview();
    }));
    form.querySelector('[data-ph]').addEventListener('change', (e) => {
        const v = e.target.value; if (!v) return;
        const s = body.selectionStart; body.value = body.value.slice(0, s) + v + body.value.slice(body.selectionEnd);
        body.focus(); body.setSelectionRange(s + v.length, s + v.length); e.target.value = ''; preview();
    });
    const aiBtn = form.querySelector('[data-ai]');
    if (aiBtn) aiBtn.addEventListener('click', async () => {
        const r = await Swal.fire({ title: 'Write with AI', input: 'textarea', inputLabel: 'What should the message say?', inputPlaceholder: 'e.g. Thank a farmer for asking about bio-fertilizers and offer to send the price list', showCancelButton: true, confirmButtonText: 'Write it' });
        if (!r.isConfirmed || !r.value) return;
        aiBtn.disabled = true; aiBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Writing…';
        try {
            const res = await fetch(urls.ai, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ brief: r.value }) });
            const d = await res.json(); if (!res.ok) throw new Error(d.message || 'AI failed');
            body.value = d.text; preview();
        } catch (err) { form.querySelector('[data-err]').textContent = err.message; }
        aiBtn.disabled = false; aiBtn.innerHTML = '<i class="fi fi-rr-magic-wand"></i> Write with AI';
    });
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(form);
        const url = form.id.value ? urls.base + '/' + form.id.value : urls.store;
        const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body: fd });
        const d = await res.json().catch(() => ({}));
        if (!res.ok) { form.querySelector('[data-err]').textContent = d.message || (d.errors && Object.values(d.errors)[0][0]) || 'Could not save'; return; }
        location.reload();
    });
    form.querySelector('[data-del]').addEventListener('click', async () => {
        const r = await Swal.fire({ title: 'Delete "' + current.name + '"?', text: 'Salesbot steps and broadcasts that use it will stop sending it.', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545' });
        if (!r.isConfirmed) return;
        await fetch(urls.base + '/' + current.id, { method: 'DELETE', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
        location.reload();
    });
});
</script>
@endif
@endsection
