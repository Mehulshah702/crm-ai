@extends('admin.layouts.admin')

@section('content')
<div class="app-page-head">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
            <li class="breadcrumb-item active" aria-current="page">Night calls</li>
        </ol>
    </nav>
</div>

<div class="card mb-3 h-auto">
    <div class="card-header d-flex align-items-center gap-2 flex-wrap">
        <h6 class="card-title mb-0">Night calls</h6>
        <span class="small text-muted">Calls a Telecaller phone answered with the recorded greeting. Call these customers back first.</span>
        <form method="GET" class="ms-auto d-flex gap-2 align-items-center flex-wrap">
            <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm" style="width:9.5rem" aria-label="From">
            <input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm" style="width:9.5rem" aria-label="To">
            <input type="search" name="q" value="{{ $q }}" placeholder="Number or name" class="form-control form-control-sm" style="width:10rem">
            <button class="btn btn-sm btn-light border">Show</button>
        </form>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle small">
            <thead><tr><th>Time</th><th>Number</th><th>Caller</th><th>Lead</th><th>What the caller said</th><th>Call</th><th>Recording</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($r['at'])->format('d M, h:i A') }}</td>
                    <td class="text-nowrap">{{ $r['number'] }}</td>
                    <td>{{ $r['caller_name'] ?? '—' }} @if ($r['urgent'])<span class="badge bg-danger">Urgent</span>@endif</td>
                    <td>@if ($r['lead_id'])@if ($r['lead_url'])<a href="{{ $r['lead_url'] }}">#{{ $r['lead_id'] }}</a>@else #{{ $r['lead_id'] }}@endif @endif</td>
                    <td style="min-width:16rem">
                        {{ $r['said'] }}
                        @if ($r['message_captured'])
                            <div class="text-muted">
                                {{ collect([$r['town'] ? 'Town: '.$r['town'] : null, $r['best_time'] ? 'Best time: '.$r['best_time'] : null])->filter()->implode(' · ') }}
                            </div>
                        @endif
                    </td>
                    <td class="text-muted">{{ $r['outcome'] ?? '—' }}</td>
                    <td>
                        @if ($r['recording_url'])<audio controls preload="none" src="{{ $r['recording_url'] }}" style="height:28px;max-width:200px"></audio>
                        @elseif ($r['recording_page'])<a href="{{ $r['recording_page'] }}" target="_blank" rel="noopener">Open</a>
                        @else<span class="text-muted">None</span>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">No night calls between {{ $from }} and {{ $to }}.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>
    @if ($page->hasPages())<div class="card-footer">{{ $page->links() }}</div>@endif
</div>
@endsection
