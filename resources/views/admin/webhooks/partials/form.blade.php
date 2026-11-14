{{-- Shared by create.blade.php and edit.blade.php --}}
@php
    $selected = old('events', $endpoint->events ?? []);
    $allEvents = old('all_events', in_array('*', $endpoint->events ?? [], true));
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">Name <span class="text-danger">*</span></label>
        <input type="text" name="name" class="form-control" maxlength="100" required
               value="{{ old('name', $endpoint->name) }}" placeholder="e.g. Zapier - new leads">
    </div>
    <div class="col-md-6">
        <label class="form-label">URL <span class="text-danger">*</span></label>
        <input type="url" name="url" class="form-control" maxlength="2000" required
               value="{{ old('url', $endpoint->url) }}" placeholder="https://example.com/webhooks/setu">
        <small class="text-muted">Must start with https://. Events are sent here as JSON (POST).</small>
    </div>
    <div class="col-12">
        <label class="form-label">Description</label>
        <input type="text" name="description" class="form-control" maxlength="500"
               value="{{ old('description', $endpoint->description) }}" placeholder="What this webhook is for (optional)">
    </div>

    <div class="col-12">
        <label class="form-label d-block">Events to send <span class="text-danger">*</span></label>
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" name="all_events" value="1" id="all_events" @checked($allEvents)>
            <label class="form-check-label fw-semibold" for="all_events">All events (including ones added later)</label>
        </div>

        <div class="row g-3" id="event-list">
            @foreach ($groups as $group => $events)
                <div class="col-md-6 col-lg-4">
                    <div class="border rounded p-2 h-100">
                        <div class="fw-semibold small text-uppercase text-muted mb-1">{{ $group }}</div>
                        @if ($note = \App\Support\WebhookEventCatalogue::groupNote($events))
                            <div class="small text-muted fst-italic mb-1">{{ $note }}</div>
                        @endif
                        @foreach ($events as $key => $meta)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="events[]" value="{{ $key }}"
                                       id="ev_{{ $key }}" @checked(in_array($key, $selected, true))>
                                <label class="form-check-label" for="ev_{{ $key }}" title="{{ $meta['description'] }}">
                                    {{ $meta['label'] }} <code class="small">{{ $key }}</code>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="col-12">
        <div class="form-check form-switch">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active"
                   @checked(old('is_active', $endpoint->is_active ?? true))>
            <label class="form-check-label" for="is_active">Active (send events to this URL)</label>
        </div>
    </div>
</div>

<script>
    (function () {
        const all = document.getElementById('all_events');
        const list = document.getElementById('event-list');
        const sync = () => list.querySelectorAll('input').forEach(i => i.disabled = all.checked);
        all.addEventListener('change', sync);
        sync();
    })();
</script>
