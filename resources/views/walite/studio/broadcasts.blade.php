@extends(config('walite.layout'))

@section(config('walite.layout_section'))
@include('walite.studio._style')
@php($st = \App\WaLite\Automation\Models\Broadcast::STATUS)
<div class="container-fluid wls">
    @include('walite.studio._tabs')
    <div class="wls-head">
        <div>
            <h4>Broadcasts</h4>
            <p>Send one message to many leads from a linked number — slowly and safely, with replies landing in each lead's chat.</p>
        </div>
        @if (\App\WaLite\Services\Access::canBroadcast())<a href="{{ route('walite.broadcasts.create') }}" class="btn btn-primary btn-sm ms-auto"><i class="fi fi-rr-plus"></i> New broadcast</a>@endif
    </div>
    @if ($broadcasts->isEmpty())
        <div class="wls-card wls-empty"><b>No broadcasts yet</b>Pick leads with the pipeline search (for example "Hot lead" tag in Gujarat), then send them your new price list.</div>
    @else
        <div class="wls-card">
            <table class="wls-table">
                <thead><tr><th>Broadcast</th><th>From</th><th>Status</th><th>Progress</th><th class="text-end">Sent</th><th class="text-end">Replies</th><th class="text-end">Failed</th></tr></thead>
                <tbody>
                @foreach ($broadcasts as $b)
                    @php([$label, $tone] = $st[$b->status] ?? [$b->status, 'secondary'])
                    <tr style="cursor:pointer" onclick="location.href='{{ route('walite.broadcasts.show', $b) }}'">
                        <td><a href="{{ route('walite.broadcasts.show', $b) }}" class="fw-bold text-decoration-none">{{ $b->name }}</a>
                            <div class="small text-muted">{{ ($b->scheduled_at ?: $b->created_at)->format('d M Y, h:i A') }}</div></td>
                        <td>{{ $b->account ? $b->account->displayName() : '—' }}</td>
                        <td><span class="wls-pill {{ ['success' => 'is-green', 'warning' => 'is-amber', 'secondary' => 'is-grey', 'info' => '', 'primary' => ''][$tone] ?? '' }}">{{ $label }}</span></td>
                        <td><div class="wls-progress" title="{{ $b->progress() }}%"><i style="width:{{ $b->progress() }}%"></i></div><div class="small text-muted mt-1">{{ $b->sent + $b->failed }} of {{ $b->total }}</div></td>
                        <td class="text-end">{{ $b->sent }}</td>
                        <td class="text-end">{{ $b->replied }} @if ($b->sent)<span class="text-muted small">({{ round($b->replied * 100 / max(1, $b->sent)) }}%)</span>@endif</td>
                        <td class="text-end">{{ $b->failed }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
