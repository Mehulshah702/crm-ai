@extends('admin.layouts.admin')

@section('content')
<div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
    <div class="clearfix">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a>
                </li>
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.team-notes.index') }}">Team Notes</a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">All History</li>
            </ol>
        </nav>
    </div>
    <a href="{{ route('admin.team-notes.index') }}" class="btn btn-light"><i class="fi fi-rr-angle-left me-1"></i> Back</a>
</div>

<div class="card">
    <div class="card-header">
        <h6 class="card-title mb-0">All Team Note History</h6>
    </div>
    <div class="card-body">
        @forelse($histories as $h)
            <div class="d-flex gap-3 pb-3 mb-3 border-bottom">
                <div class="avatar bg-primary-subtle text-primary rounded-circle">
                    {{ strtoupper(substr($h->changedBy->name ?? 'U', 0, 1)) }}
                </div>
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ $h->changedBy->name ?? 'Unknown' }}</strong>
                            <span class="badge bg-light text-dark ms-1">{{ ucfirst($h->action) }}</span>
                            @if($h->teamNote)
                                <a href="{{ route('admin.team-notes.history', $h->teamNote->id) }}" class="ms-2 small">View note history</a>
                            @endif
                        </div>
                        <small class="text-muted">{{ $h->created_at->format('d M Y, H:i') }}</small>
                    </div>
                    <div class="mt-2" style="white-space:pre-wrap;word-break:break-word;">{!! nl2br(e($h->content)) !!}</div>
                    @if(!empty($h->attachments))
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            @foreach($h->attachments as $att)
                                <a href="{{ $att['url'] ?? asset($att['path']) }}" target="_blank">
                                    <img src="{{ $att['url'] ?? asset($att['path']) }}" alt="" style="width:60px;height:60px;object-fit:cover;border-radius:6px;border:1px solid var(--bs-border-color);">
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-muted text-center mb-0">No history found.</p>
        @endforelse
    </div>
</div>

<div class="mt-3">
    {{ $histories->links() }}
</div>
@endsection
