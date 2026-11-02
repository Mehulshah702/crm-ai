@php
    use App\Support\WebsiteEventCatalogue;
@endphp

<div class="mb-3">
    <h6 class="fw-bold mb-1">Events &rarr; Stages</h6>
    <p class="text-muted small mb-2" style="max-width:70ch;">
        Each row is something your website can tell the CRM. Point it at a stage of
        <strong>{{ $integration->pipeline->name ?? 'your pipeline' }}</strong>, then copy that row&rsquo;s code and
        have your developer call it at that moment on the site. A lead is created for a shopper who has none, and
        moved for one who does &mdash; along with every WhatsApp, email and reminder rule already set on that stage.
    </p>

    {{-- The three rules that decide whether an event actually moves the lead.
         Worth stating on the screen: they are the difference between a board
         that reflects the furthest thing a shopper did and one that jitters. --}}
    <div class="border rounded p-3 bg-light-subtle small" style="max-width:78ch;">
        <div class="fw-semibold mb-2">How far a lead moves</div>
        <ul class="mb-0 ps-3 text-muted" style="line-height:1.7;">
            <li>
                <strong>Only forward.</strong> A shopper with a full cart who goes back to browsing stays in the
                cart stage &mdash; the furthest thing they have done is what the stage means. The extra products
                are still written to the lead&rsquo;s timeline and details.
            </li>
            <li>
                <strong>A person outranks the website.</strong> Once somebody moves a lead by hand, no website
                event pulls it back &mdash; not even a failed payment or an abandoned cart.
            </li>
            <li>
                <strong>Delivery ends the run.</strong> When a lead reaches the stage
                @if ($cycleEndStage = $integration->events->firstWhere('event', \App\Support\WebsiteEventCatalogue::cycleEndKey())?->stage)
                    <strong>&ldquo;{{ $cycleEndStage->name }}&rdquo;</strong>
                @else
                    the <span class="font-monospace">order.delivered</span> event points at
                @endif
                it is finished. The shopper&rsquo;s next visit starts a fresh lead at the top of the funnel instead
                of dragging the delivered one back.
            </li>
        </ul>
    </div>
</div>

<form action="{{ route('admin.website-integrations.mapping.save', $integration->id) }}" method="POST">
    @csrf
    <div class="table-responsive">
        <table class="table table-bordered align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="min-width:230px">Event</th>
                    <th style="min-width:240px">Moves the lead to</th>
                    <th style="min-width:140px">Received</th>
                    <th style="min-width:110px" class="text-end">Code</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($integration->events as $event)
                    @php
                        $snippet = "curl -X POST \"{$webhookUrl}\" \\\n"
                            . "  -H \"Content-Type: application/json\" \\\n"
                            . "  -H \"X-Webhook-Secret: {$integration->webhook_secret}\" \\\n"
                            . "  -d '" . $event->sampleJson() . "'";
                    @endphp
                    <tr>
                        <td>
                            <div class="fw-semibold font-monospace small">{{ $event->event }}</div>
                            <div class="text-muted small">{{ $event->label() }}</div>
                            @if ($event->isSetback())
                                <span class="badge bg-light text-secondary border mt-1" title="Failure and drop-off events are allowed to move a lead to an earlier stage — unless somebody moved the lead by hand, which always wins. Everything else only moves forward, so a late webhook cannot undo a later one.">
                                    may move back
                                </span>
                            @endif
                            @if ($event->event === WebsiteEventCatalogue::cycleEndKey())
                                <span class="badge bg-light text-secondary border mt-1" title="Reaching this stage finishes the lead. The shopper's next browse or cart starts a new lead instead of pulling this one back.">
                                    finishes the lead
                                </span>
                            @endif
                        </td>
                        <td>
                            <select name="stages[{{ $event->id }}]" class="form-select form-select-sm"
                                    @cannot('website_integration.edit') disabled @endcannot>
                                <option value="">— don't move the lead —</option>
                                @foreach ($stages as $stage)
                                    <option value="{{ $stage->id }}" @selected($event->stage_id == $stage->id)>
                                        {{ $stage->name }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td class="small">
                            @if ($event->last_received_at)
                                <div class="text-success fw-semibold">{{ $event->last_received_at->diffForHumans() }}</div>
                                <div class="text-muted">{{ number_format($event->received_count) }} total</div>
                            @else
                                <span class="text-muted">never</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-copy="{{ $snippet }}">Copy</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse"
                                    data-bs-target="#code{{ $event->id }}" title="Show the code">
                                <i class="fi fi-rr-angle-small-down"></i>
                            </button>
                        </td>
                    </tr>
                    <tr class="p-0">
                        <td colspan="4" class="p-0 border-0">
                            <div class="collapse" id="code{{ $event->id }}">
                                <pre class="bg-dark text-light p-3 mb-0 small" style="overflow-x:auto;"><code>{{ $snippet }}</code></pre>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @can('website_integration.edit')
        <div class="d-flex justify-content-end mt-3">
            <button type="submit" class="btn btn-primary"><i class="fi fi-rr-check me-1"></i> Save Events</button>
        </div>
    @endcan
</form>

<hr class="my-4">

<h6 class="fw-bold mb-2">What to send</h6>
<div class="table-responsive">
    <table class="table table-sm table-bordered align-middle small mb-3">
        <thead class="table-light"><tr><th style="width:170px">Field</th><th style="width:110px">Required</th><th>Notes</th></tr></thead>
        <tbody>
            <tr><td><code>event</code></td><td>Yes</td><td>Exactly one of the names above. Anything else is logged and ignored, never rejected.</td></tr>
            <tr><td><code>event_id</code></td><td>Recommended</td><td>Unique per event, identical on every retry &mdash; this is what makes retrying safe.</td></tr>
            <tr><td><code>data.phone</code></td><td rowspan="2" class="align-middle">One of the two</td><td>Preferred. Without it a lead cannot be called or WhatsApped.</td></tr>
            <tr><td><code>data.email</code></td><td>Used to match the shopper when there is no phone.</td></tr>
            <tr><td><code>data.name</code></td><td>No</td><td>Used when creating a new contact.</td></tr>
            <tr><td><code>data.value</code></td><td>No</td><td>Cart or order amount. Shown as the lead value on the board.</td></tr>
            <tr><td><code>customer_id</code></td><td>No</td><td>Your own user id. Recorded on the activity log so you can trace an event back.</td></tr>
            <tr><td><code>data.*</code></td><td>No</td><td>Anything else is stored on the contact and the lead timeline. Nothing sent is discarded.</td></tr>
        </tbody>
    </table>
</div>

<h6 class="fw-bold mb-2">Responses</h6>
<div class="table-responsive">
    <table class="table table-sm table-bordered align-middle small mb-0">
        <thead class="table-light"><tr><th style="width:110px">Code</th><th>Meaning</th></tr></thead>
        <tbody>
            <tr><td><span class="badge bg-success">202</span></td><td>Accepted and queued. Stop retrying.</td></tr>
            <tr><td><span class="badge bg-secondary">200</span></td><td><code>duplicate</code> &mdash; this <code>event_id</code> was already handled.</td></tr>
            <tr><td><span class="badge bg-danger">401</span></td><td>Wrong or missing <code>X-Webhook-Secret</code>.</td></tr>
            <tr><td><span class="badge bg-danger">403</span></td><td>This website is switched off in SetuCRM.</td></tr>
            <tr><td><span class="badge bg-danger">404</span></td><td>Wrong URL, or the website was removed.</td></tr>
            <tr><td><span class="badge bg-warning text-dark">422</span></td><td>Missing <code>event</code>.</td></tr>
            <tr><td><span class="badge bg-dark">5xx</span></td><td>Retry with backoff, reusing the same <code>event_id</code>.</td></tr>
        </tbody>
    </table>
</div>
