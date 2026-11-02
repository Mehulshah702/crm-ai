@php $site = $integration ?? null; @endphp

<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">Website Name <span class="text-danger">*</span></label>
        <input type="text" name="name" class="form-control" required maxlength="120"
               placeholder="Urjiva" value="{{ old('name', $site->name ?? '') }}">
        <div class="form-text">Shown on the lead timeline whenever this site moves a lead.</div>
    </div>

    <div class="col-md-6">
        <label class="form-label">Pipeline <span class="text-danger">*</span></label>
        <select name="pipeline_id" class="form-select" required>
            <option value="">— choose a pipeline —</option>
            @foreach ($pipelines as $pipeline)
                <option value="{{ $pipeline->id }}" @selected(old('pipeline_id', $site->pipeline_id ?? null) == $pipeline->id)>
                    {{ $pipeline->name }}{{ $pipeline->is_master ? ' (master)' : '' }}
                </option>
            @endforeach
        </select>
        <div class="form-text">Website events are matched to this pipeline&rsquo;s stages on the next screen.</div>
    </div>

    <div class="col-md-6">
        <label class="form-label">Lead Source</label>
        <select name="source_id" class="form-select">
            <option value="">— none —</option>
            @foreach ($sources as $source)
                <option value="{{ $source->id }}" @selected(old('source_id', $site->source_id ?? null) == $source->id)>
                    {{ $source->name }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="col-md-6">
        <label class="form-label">Assign New Leads To</label>
        <select name="default_assignee_id" class="form-select">
            <option value="">— the pipeline&rsquo;s responsible person —</option>
            @foreach ($users as $user)
                <option value="{{ $user->id }}" @selected(old('default_assignee_id', $site->default_assignee_id ?? null) == $user->id)>
                    {{ $user->name }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="col-12">
        <div class="form-check form-switch">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="isActive"
                @checked(old('is_active', $site->is_active ?? true))>
            <label class="form-check-label" for="isActive">
                <strong>Active</strong>
                <span class="text-muted d-block small">When off, incoming events are rejected and nothing is processed.</span>
            </label>
        </div>
    </div>
</div>
