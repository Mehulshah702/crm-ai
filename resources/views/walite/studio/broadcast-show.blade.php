@extends(config('walite.layout'))

@section(config('walite.layout_section'))
@include('walite.studio._style')
@php([$label, $tone] = \App\WaLite\Automation\Models\Broadcast::STATUS[$b->status] ?? [$b->status, 'secondary'])
<div class="container-fluid wls">
    @include('walite.studio._tabs')
    <div class="wls-head">
        <div>
            <h4>{{ $b->name }}</h4>
            <p>From <b>{{ $b->account ? $b->account->displayName() : '—' }}</b> · up to {{ $b->per_minute }} a minute, {{ $b->daily_cap }} a day
                @if ($b->status === 'scheduled') · starts {{ $b->scheduled_at->format('d M, h:i A') }}@endif</p>
        </div>
        @if (\App\WaLite\Services\Access::canBroadcast())
        <div class="ms-auto d-flex gap-2">
            @if (in_array($b->status, ['sending', 'scheduled']))<button class="btn btn-sm btn-light border" data-act="pause"><i class="fi fi-rr-pause"></i> Pause</button>@endif
            @if ($b->status === 'paused')<button class="btn btn-sm btn-primary" data-act="resume"><i class="fi fi-rr-play"></i> Resume</button>@endif
            @if (in_array($b->status, ['sending', 'scheduled', 'paused', 'draft']))<button class="btn btn-sm btn-link text-danger" data-act="cancel">Cancel broadcast</button>@endif
        </div>
        @endif
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="wls-card p-3">
                <div class="d-flex align-items-center gap-2 mb-2"><span class="wls-pill" id="bStatus">{{ $label }}</span><span class="small text-muted" id="bCount">{{ $b->sent + $b->failed }} of {{ $b->total }} processed</span></div>
                <div class="wls-progress" style="height:8px"><i id="bBar" style="width:{{ $b->progress() }}%"></i></div>
                <div class="d-flex gap-4 mt-3">
                    <div><div class="small text-muted">Sent</div><div class="fs-5 fw-bold" id="bSent">{{ $b->sent }}</div></div>
                    <div><div class="small text-muted">Replies</div><div class="fs-5 fw-bold" id="bReplied">{{ $b->replied }}</div></div>
                    <div><div class="small text-muted">Failed</div><div class="fs-5 fw-bold" id="bFailed">{{ $b->failed }}</div></div>
                    <div><div class="small text-muted">Recipients</div><div class="fs-5 fw-bold">{{ $b->total }}</div></div>
                </div>
                <div class="wls-warn mt-3" id="bErr" @unless($b->last_error) hidden @endunless>{{ $b->last_error }}</div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="wls-phone" style="min-height:0">
                <div class="wls-bubble" data-time="">@if ($b->media_name ?: optional($template)->media_name)<div class="wls-attach"><i class="fi fi-rr-document"></i>{{ $b->media_name ?: $template->media_name }}</div>@endif{{ $b->body ?: optional($template)->body }}</div>
            </div>
        </div>
    </div>

    <div class="wls-card">
        <table class="wls-table">
            <thead><tr><th>Lead</th><th>Number</th><th>Status</th><th>Sent</th><th>Replied</th></tr></thead>
            <tbody>
            @foreach ($recipients as $r)
                <tr>
                    <td>{{ $r->lead_id ? ($leadTitles[$r->lead_id] ?? 'Lead #'.$r->lead_id) : ($r->name ?: '—') }}</td>
                    <td class="text-nowrap">+{{ $r->phone }}</td>
                    <td>
                        <span class="wls-pill {{ ['sent' => 'is-green', 'failed' => 'is-red', 'skipped' => 'is-grey', 'pending' => 'is-amber'][$r->status] ?? '' }}">{{ ucfirst($r->status) }}</span>
                        @if ($r->error)<div class="small text-muted">{{ $r->error }}</div>@endif
                    </td>
                    <td class="small text-muted text-nowrap">{{ $r->sent_at ? $r->sent_at->format('d M, h:i A') : '' }}</td>
                    <td class="small text-nowrap">@if ($r->replied_at)<span class="wls-pill is-green">Replied</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-2">{{ $recipients->links() }}</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    document.querySelectorAll('[data-act]').forEach((b) => b.addEventListener('click', async () => {
        if (b.dataset.act === 'cancel') { const r = await Swal.fire({ title: 'Cancel this broadcast?', text: 'Messages already sent stay sent. The rest are not sent.', showCancelButton: true, confirmButtonText: 'Cancel broadcast', cancelButtonText: 'Keep it', confirmButtonColor: '#dc3545' }); if (!r.isConfirmed) return; }
        await fetch(@json(route('walite.broadcasts.action', $b)), { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ action: b.dataset.act }) });
        location.reload();
    }));
    const labels = {!! json_encode(array_map(fn ($v) => $v[0], \App\WaLite\Automation\Models\Broadcast::STATUS)) !!};
    let last = @json($b->status);
    if (['sending', 'scheduled'].includes(last)) setInterval(async () => {
        if (document.hidden) return;
        const d = await fetch(@json(route('walite.broadcasts.status', $b)), { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).catch(() => null);
        if (!d) return;
        ['sent', 'replied', 'failed'].forEach((k) => { document.getElementById('b' + k[0].toUpperCase() + k.slice(1)).textContent = d[k]; });
        document.getElementById('bBar').style.width = d.progress + '%';
        document.getElementById('bCount').textContent = (d.sent + d.failed) + ' of ' + d.total + ' processed';
        document.getElementById('bStatus').textContent = labels[d.status] || d.status;
        const e = document.getElementById('bErr'); e.hidden = !d.last_error; e.textContent = d.last_error || '';
        if (d.status !== last) { last = d.status; if (!['sending', 'scheduled'].includes(d.status)) location.reload(); }
    }, 5000);
});
</script>
@endsection
