@extends(config('walite.layout'))

@section(config('walite.layout_section'))
<div class="container-fluid py-3" style="max-width: 720px">
    <h4 class="mb-3">{{ $account->exists ? 'Edit WhatsApp Lite account' : 'Add WhatsApp Lite account' }}</h4>

    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ $account->exists ? route('walite.accounts.update', $account) : route('walite.accounts.store') }}" class="card card-body">
        @csrf
        @if ($account->exists) @method('PUT') @endif

        <div class="mb-3">
            <label class="form-label">Account name</label>
            <input type="text" name="name" class="form-control" required maxlength="120" value="{{ old('name', $account->name) }}" placeholder="e.g. Pallavi – Sales WhatsApp">
        </div>

        <div class="mb-3">
            <label class="form-label">Employee</label>
            <select name="user_id" class="form-select">
                <option value="">— Not assigned (admins only) —</option>
                @foreach ($users as $id => $name)
                    <option value="{{ $id }}" {{ (string) old('user_id', $account->user_id) === (string) $id ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
            <div class="form-text">Only this employee (and admins) can see these chats and reply from this number.</div>
        </div>

        <div class="mb-3">
            <label class="form-label">Pipeline</label>
            <select name="pipeline_id" class="form-select" id="wl-pipeline">
                <option value="">— Company default (Linked numbers → Leads from new chats) —</option>
                @foreach ($pipelines as $id => $name)
                    <option value="{{ $id }}" {{ (string) old('pipeline_id', $account->pipeline_id) === (string) $id ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
            <div class="form-text">New numbers that message this WhatsApp become leads in this pipeline. When a number has leads in several pipelines, the chat links to the lead in this pipeline first.</div>
        </div>

        @if (! empty($stages))
        <div class="mb-3">
            <label class="form-label">Stage for new leads</label>
            <select name="new_lead_stage_id" class="form-select" id="wl-stage"></select>
            <div class="form-text">New leads created from unknown WhatsApp numbers start in this stage.</div>
        </div>
        @endif

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="wl-active" {{ old('is_active', $account->is_active ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="wl-active">Active (allow sending from the CRM)</label>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary">{{ $account->exists ? 'Save' : 'Create & connect' }}</button>
            <a href="{{ route('walite.accounts.index') }}" class="btn btn-light border">Cancel</a>
        </div>
    </form>
</div>

@if (! empty($stages))
@php $stageLists = collect($stages)->map(fn ($list) => collect($list)->map(fn ($n, $sid) => [(string) $sid, $n])->values()); @endphp
<script>
(function () {
    // [[stage_id, name], ...] per pipeline: a plain object would list the stages by id, not in pipeline order
    const stages = @json($stageLists);
    const current = @json((string) old('new_lead_stage_id', $account->new_lead_stage_id));
    const p = document.getElementById('wl-pipeline'), s = document.getElementById('wl-stage');
    const fill = () => {
        s.innerHTML = '<option value="">— First stage / default —</option>' + (stages[p.value] || [])
            .map(([id, name]) => `<option value="${id}" ${id === current ? 'selected' : ''}>${String(name).replace(/</g, '&lt;')}</option>`).join('');
    };
    p.addEventListener('change', fill);
    fill();
})();
</script>
@endif
@endsection
