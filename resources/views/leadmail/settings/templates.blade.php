@extends('admin.layouts.admin')

@section('content')
<div class="py-3" style="max-width: 1100px">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h4 class="mb-0"><i class="fi fi-rr-document me-1"></i> Email Templates</h4>
        <a href="{{ route('leadmail.accounts.index') }}" class="btn btn-sm btn-outline-secondary ms-auto"><i class="fi fi-rr-envelope"></i> Email Accounts</a>
        <button class="btn btn-sm btn-primary" data-lm-new><i class="fi fi-rr-plus"></i> New template</button>
    </div>
    <div class="alert alert-light border small">
        Templates appear in the lead email window (Timeline → <b>Email</b> → <b>Templates…</b>). You can also save any email you write as a template from there.
        Placeholders are filled in for each lead when the email is sent:
        @foreach ($placeholders as $key => $label) <code>{{ '{'.$key.'}' }}</code> {{ $label }}@if (! $loop->last), @endif @endforeach
    </div>
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Name</th><th>Subject</th><th>Preview</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                @forelse ($templates as $t)
                    <tr>
                        <td class="fw-semibold">{{ $t->name }}</td>
                        <td>{{ $t->subject }}</td>
                        <td class="small text-muted" style="max-width:380px">{{ \App\LeadMail\Services\HtmlSanitizer::text($t->body, 110) }}</td>
                        <td class="text-end text-nowrap">
                            @if ($isAdmin || (int) $t->created_by === (int) auth()->id())
                                <button class="btn btn-sm btn-light border" data-lm-edit="{{ json_encode($t->only(['id', 'name', 'subject', 'body'])) }}"><i class="fi fi-rr-pencil"></i></button>
                                <button class="btn btn-sm btn-light border text-danger" data-lm-del="{{ $t->id }}"><i class="fi fi-rr-trash"></i></button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">No templates yet. Click <b>New template</b>, or save one from the lead email window.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="lmTplModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" id="lmTplForm">
            <div class="modal-header"><h5 class="modal-title" data-title>New template</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="id">
                <div class="mb-3"><label class="form-label">Template name</label><input class="form-control" name="name" required placeholder="e.g. Price list follow-up"></div>
                <div class="mb-3"><label class="form-label">Subject</label><input class="form-control" name="subject" placeholder="e.g. Price list for {company_name}"></div>
                <label class="form-label">Message</label>
                <div class="d-flex flex-wrap gap-1 mb-1">
                    <button type="button" class="btn btn-sm btn-light border" data-cmd="bold"><b>B</b></button>
                    <button type="button" class="btn btn-sm btn-light border" data-cmd="italic"><i>I</i></button>
                    <button type="button" class="btn btn-sm btn-light border" data-cmd="underline"><u>U</u></button>
                    <button type="button" class="btn btn-sm btn-light border" data-cmd="insertUnorderedList">• List</button>
                    <button type="button" class="btn btn-sm btn-light border" data-cmd="insertOrderedList">1. List</button>
                    <select class="form-select form-select-sm" style="width:auto" data-ph>
                        <option value="">+ Placeholder</option>
                        @foreach ($placeholders as $key => $label)<option value="{{ '{'.$key.'}' }}">{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="form-control" contenteditable="true" data-body style="min-height:220px"></div>
                <div class="text-danger small mt-2" data-err></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
        </form>
    </div>
</div>
<script>
// runs after SetuCRM loads Bootstrap at the end of the page
document.addEventListener('DOMContentLoaded', function () {
    const base = @json(url('lead-mail/templates'));
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const modalEl = document.getElementById('lmTplModal');
    const modal = new bootstrap.Modal(modalEl);
    const form = document.getElementById('lmTplForm');
    const body = form.querySelector('[data-body]');
    form.addEventListener('mousedown', (e) => { if (e.target.closest('[data-cmd]')) e.preventDefault(); });
    form.querySelectorAll('[data-cmd]').forEach((b) => b.addEventListener('click', () => { body.focus(); document.execCommand(b.dataset.cmd, false, null); }));
    form.querySelector('[data-ph]').addEventListener('change', (e) => { body.focus(); document.execCommand('insertText', false, e.target.value); e.target.value = ''; });
    const call = async (url, method, data) => {
        const res = await fetch(url, { method, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, body: data ? JSON.stringify(data) : undefined });
        const d = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(d.error || (d.errors && Object.values(d.errors)[0][0]) || d.message || 'Failed');
        return d;
    };
    const open = (t) => {
        form.reset(); form.querySelector('[data-err]').textContent = '';
        modalEl.querySelector('[data-title]').textContent = t ? 'Edit template' : 'New template';
        form.id.value = t ? t.id : ''; form.name.value = t ? t.name : ''; form.subject.value = t ? (t.subject || '') : '';
        body.innerHTML = t ? (t.body || '') : '';
        modal.show();
    };
    document.querySelector('[data-lm-new]').addEventListener('click', () => open(null));
    document.querySelectorAll('[data-lm-edit]').forEach((b) => b.addEventListener('click', () => open(JSON.parse(b.dataset.lmEdit))));
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const data = { name: form.name.value, subject: form.subject.value, body: body.innerHTML };
        try { await call(form.id.value ? base + '/' + form.id.value : base, form.id.value ? 'PUT' : 'POST', data); location.reload(); }
        catch (err) { form.querySelector('[data-err]').textContent = err.message; }
    });
    document.querySelectorAll('[data-lm-del]').forEach((b) => b.addEventListener('click', async () => {
        const r = await Swal.fire({ title: 'Delete this template?', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545' });
        if (!r.isConfirmed) return;
        try { await call(base + '/' + b.dataset.lmDel, 'DELETE'); location.reload(); } catch (err) { Swal.fire({ icon: 'error', title: err.message }); }
    }));
});
</script>
@endsection
