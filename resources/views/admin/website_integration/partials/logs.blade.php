<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h6 class="fw-bold mb-1">Recent Activity</h6>
        <p class="text-muted small mb-0">
            Every event this website has sent, and exactly what the CRM did with it. The last 100 are shown.
        </p>
    </div>
    @can('website_integration.edit')
        @if ($logs->isNotEmpty())
            <form action="{{ route('admin.website-integrations.logs.clear', $integration->id) }}" method="POST"
                  onsubmit="return confirm('Clear the activity log? Leads and contacts are not affected.');">
                @csrf
                <button class="btn btn-outline-secondary btn-sm"><i class="fi fi-rr-trash me-1"></i> Clear Log</button>
            </form>
        @endif
    @endcan
</div>

@if ($logs->isEmpty())
    <div class="text-center text-muted py-5">
        <i class="fi fi-rr-inbox" style="font-size:2rem;"></i>
        <p class="mt-2 mb-1">Nothing received yet.</p>
        <p class="small mb-0">Ask your developer to run the connection test above &mdash; it will show up here.</p>
    </div>
@else
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th style="min-width:130px">When</th>
                    <th style="min-width:150px">Event</th>
                    <th style="min-width:100px">Status</th>
                    <th style="min-width:150px">Who</th>
                    <th>What happened</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td class="small text-nowrap" title="{{ $log->created_at }}">
                            {{ $log->created_at->diffForHumans(null, true) }} ago
                        </td>
                        <td class="small font-monospace">{{ $log->event }}</td>
                        <td><span class="badge bg-{{ $log->statusColor() }}">{{ $log->status }}</span></td>
                        <td class="small">
                            @if ($log->contact)
                                {{ $log->contact->name }}
                            @elseif ($log->customer_id)
                                <span class="text-muted font-monospace">cust {{ $log->customer_id }}</span>
                            @else
                                <span class="text-muted">&mdash;</span>
                            @endif
                        </td>
                        <td class="small">{{ $log->outcome ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <p class="text-muted small mb-0">
        <strong>ignored</strong> is not a failure &mdash; it means the CRM deliberately did nothing, and the reason is
        in the last column. Common ones: the event is not pointed at a stage, the lead is already further along, or
        the payload had no phone and no email.
    </p>
@endif
