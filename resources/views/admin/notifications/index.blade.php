@extends('admin.layouts.admin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div class="clearfix">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item">
                        <a href="{{ route('admin.dashboard') }}">
                            <i class="fi fi-rr-home"></i> Home
                        </a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">Notifications</li>
                </ol>
            </nav>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-12">
            <div class="card overflow-hidden">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h6 class="card-title mb-0">All Notifications</h6>
                </div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        @forelse ($notifications as $n)
                            @php
                                $url    = $n->deepLinkUrl();
                                $isRead = $n->reads->isNotEmpty();
                                $icon   = match ($n->channel) {
                                    'whatsapp' => '<i class="fa-brands fa-whatsapp" style="color:#25D366;"></i>',
                                    'sms'      => '<i class="fi fi-rr-comment-alt" style="color:var(--bs-primary);"></i>',
                                    'email'    => '<i class="fi fi-rr-envelope" style="color:#f39c12;"></i>',
                                    default    => '<i class="fi fi-rr-bell" style="color:#888;"></i>',
                                };
                            @endphp
                            <li class="list-group-item d-flex align-items-start gap-3 py-3 {{ $isRead ? '' : 'bg-light' }}">
                                <div class="pt-1" style="width:24px; text-align:center; font-size:1.1rem;">{!! $icon !!}</div>
                                <div class="flex-grow-1" style="min-width:0;">
                                    <div class="fw-semibold text-dark">
                                        @if ($url)
                                            <a href="{{ $url }}" class="text-dark text-decoration-none">{{ $n->title }}</a>
                                        @else
                                            {{ $n->title }}
                                        @endif
                                        @unless ($isRead)
                                            <span class="badge bg-primary rounded-pill ms-1" style="font-size:.6rem;">New</span>
                                        @endunless
                                    </div>
                                    @if ($n->body)
                                        <div class="text-body small">{{ $n->body }}</div>
                                    @endif
                                    <div class="text-muted" style="font-size:.72rem;">
                                        <span class="text-uppercase">{{ $n->channel }}</span> · {{ $n->created_at?->diffForHumans() }}
                                    </div>
                                </div>
                                @if ($url)
                                    <a href="{{ $url }}" class="btn btn-sm btn-outline-primary align-self-center">Open</a>
                                @endif
                            </li>
                        @empty
                            <li class="list-group-item text-center text-muted py-5">
                                <i class="fi fi-rr-bell" style="font-size:2rem; opacity:.35; display:block; margin-bottom:.5rem;"></i>
                                No notifications yet.
                            </li>
                        @endforelse
                    </ul>
                </div>
                @if ($notifications->hasPages())
                    <div class="card-footer">
                        {{ $notifications->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
