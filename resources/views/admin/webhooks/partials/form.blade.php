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

@if (! empty($v2Allowed))
    {{-- Webhooks v2 (bulk gate): only shown when v2 is switched on for this account. --}}
    @php
        $isV2 = (int) old('api_version', $endpoint->api_version ?? 1) === 2;
        $selectedV2 = old('events_v2', $isV2 ? ($endpoint->events ?? []) : []);
    @endphp
    <div class="border rounded p-3 mt-3" id="webhooks-v2">
        <div class="fw-semibold mb-2">Webhooks v2 <span class="badge bg-info text-dark">beta</span></div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Format</label>
                <select name="api_version" class="form-select" id="api_version">
                    <option value="1" @selected(! $isV2)>Classic (v1): one event per request, as today</option>
                    <option value="2" @selected($isV2)>v2: full records, fair delivery, batching</option>
                </select>
            </div>
            <div class="col-md-4 v2-only">
                <label class="form-label">Delivery</label>
                <select name="delivery_mode" class="form-select">
                    <option value="single" @selected(old('delivery_mode', $endpoint->delivery_mode ?? 'single') === 'single')>One event per request</option>
                    <option value="batch" @selected(old('delivery_mode', $endpoint->delivery_mode ?? 'single') === 'batch')>Batches of up to 50 events</option>
                </select>
            </div>
            <div class="col-md-2 v2-only">
                <label class="form-label">Batch every (s)</label>
                <input type="number" name="batch_interval_seconds" class="form-control" min="5" max="30"
                       value="{{ old('batch_interval_seconds', $endpoint->batch_interval_seconds ?? 10) }}">
            </div>
            <div class="col-md-2 v2-only">
                <label class="form-label">Max per batch</label>
                <input type="number" name="batch_max" class="form-control" min="1" max="50"
                       value="{{ old('batch_max', $endpoint->batch_max ?? 50) }}">
            </div>
            <div class="col-md-6 v2-only">
                <label class="form-label">Imports, syncs and bulk actions</label>
                <select name="bulk_events" class="form-select">
                    <option value="per_record" @selected(old('bulk_events', $endpoint->bulk_events ?? 'per_record') === 'per_record')>Send every record (per_record)</option>
                    <option value="summary" @selected(old('bulk_events', $endpoint->bulk_events ?? 'per_record') === 'summary')>One bulk.completed summary with a download link (summary)</option>
                </select>
            </div>
            <div class="col-md-6 v2-only">
                <label class="form-label">Signature header</label>
                <select name="signature_scheme" class="form-select">
                    <option value="v2" @selected(old('signature_scheme', $endpoint->signature_scheme ?? 'v2') === 'v2')>X-Setu-Signature: t=…,v1=… (plus X-Setu-Signature-Legacy)</option>
                    <option value="legacy" @selected(old('signature_scheme', $endpoint->signature_scheme ?? 'v2') === 'legacy')>X-Setu-Signature: sha256=… (as v1)</option>
                </select>
            </div>
            <div class="col-12 v2-only">
                <label class="form-label d-block">v2 events</label>
                <div class="row g-1" id="event-list-v2">
                    @foreach (\App\BulkGate\Changes\Catalogue::EVENTS as $key => $label)
                        <div class="col-md-6 col-lg-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="events_v2[]" value="{{ $key }}"
                                       id="ev2_{{ $key }}" @checked(in_array($key, $selectedV2, true))>
                                <label class="form-check-label small" for="ev2_{{ $key }}" title="{{ $label }}"><code>{{ $key }}</code></label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    <script>
        (function () {
            const version = document.getElementById('api_version');
            const v1List = document.getElementById('event-list');
            const sync = () => {
                const v2 = version.value === '2';
                document.querySelectorAll('#webhooks-v2 .v2-only').forEach(el => el.style.display = v2 ? '' : 'none');
                v1List.closest('.col-12').style.display = v2 ? 'none' : '';
                // "All events" stays shared: move it above whichever list is shown.
                const all = document.getElementById('all_events').closest('.form-check');
                (v2 ? document.getElementById('event-list-v2') : v1List).before(all);
            };
            version.addEventListener('change', sync);
            sync();
        })();
    </script>
@endif
