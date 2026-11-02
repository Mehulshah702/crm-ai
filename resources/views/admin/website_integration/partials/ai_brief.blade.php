@php
    $mapped = $integration->events->filter(fn ($e) => $e->stage_id);
    $blocks = $integration->briefEventBlocks();
@endphp

<div class="mb-3">
    <h6 class="fw-bold mb-1">Instructions for your website developer &mdash; or their AI</h6>
    <p class="text-muted small mb-0" style="max-width:72ch;">
        Tick only the events you want built now, then copy. Paste it into whatever builds your website:
        ChatGPT, Claude, Cursor, or a human developer. It already contains your webhook address, your secret
        and the exact rules &mdash; there is nothing to fill in.
    </p>
</div>

@if ($mapped->isEmpty())
    <div class="alert alert-danger small mb-0">
        <strong>No event is pointed at a stage yet.</strong> Map at least one on the Events tab first &mdash;
        until then there is nothing for a developer to build.
    </div>
@else
    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
            <strong class="small">Include these events</strong>
            <div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" id="briefAll">Select all</button>
                <button type="button" class="btn btn-outline-secondary" id="briefNone">Clear</button>
            </div>
        </div>
        <div class="card-body py-2">
            <div class="row g-2">
                @foreach ($mapped as $event)
                    <div class="col-md-6 col-lg-4">
                        <div class="form-check">
                            <input class="form-check-input brief-event" type="checkbox" checked
                                   value="{{ $event->event }}" id="brief_{{ $event->id }}">
                            <label class="form-check-label small" for="brief_{{ $event->id }}">
                                <span class="font-monospace">{{ $event->event }}</span>
                                <span class="text-muted d-block">&rarr; {{ $event->stage->name }}</span>
                            </label>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
            <span class="small text-muted"><span id="briefCount">{{ $mapped->count() }}</span> selected</span>
            <button type="button" class="btn btn-primary btn-sm" id="briefCopy">
                <i class="fi fi-rr-copy me-1"></i> Copy Instructions
            </button>
        </div>
    </div>

    <div class="alert alert-warning small">
        <strong>This text contains your secret key.</strong> Send it only to the person or tool building your
        website. Anyone holding it can post events into this CRM. If it leaks, delete this website here and add
        it again for a fresh key.
    </div>

    <div class="position-relative">
        <pre class="bg-dark text-light p-3 rounded small mb-0" style="max-height:520px; overflow:auto;"><code id="briefText"></code></pre>
        <button type="button" class="btn btn-sm btn-outline-light position-absolute top-0 end-0 m-2" id="briefCopy2">
            <i class="fi fi-rr-copy"></i>
        </button>
    </div>

    <p class="text-muted small mt-3 mb-0">
        Re-copy this after changing any event&rsquo;s stage &mdash; the list is generated from your current mapping.
    </p>

    <script>
        (function () {
            {{-- HEX flags so angle brackets in the text can never close this script tag --}}
            const intro  = @json($integration->briefIntro(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            const outro  = @json($integration->briefOutro(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            const blocks = @json($blocks, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

            const boxes  = Array.from(document.querySelectorAll('.brief-event'));
            const output = document.getElementById('briefText');
            const count  = document.getElementById('briefCount');

            function build() {
                const chosen = boxes.filter(b => b.checked).map(b => b.value);
                const body = chosen.length
                    ? chosen.map(key => blocks[key]).join('\n')
                    : '  (none selected yet)';

                count.textContent = chosen.length;
                output.textContent = intro + '\n' + body + '\n' + outro;
            }

            function copy(btn) {
                navigator.clipboard.writeText(output.textContent).then(function () {
                    const original = btn.innerHTML;
                    btn.innerHTML = 'Copied';
                    setTimeout(() => { btn.innerHTML = original; }, 1500);
                });
            }

            boxes.forEach(b => b.addEventListener('change', build));
            document.getElementById('briefAll').addEventListener('click', function () {
                boxes.forEach(b => { b.checked = true; }); build();
            });
            document.getElementById('briefNone').addEventListener('click', function () {
                boxes.forEach(b => { b.checked = false; }); build();
            });
            document.getElementById('briefCopy').addEventListener('click', function () { copy(this); });
            document.getElementById('briefCopy2').addEventListener('click', function () { copy(this); });

            build();
        })();
    </script>
@endif
