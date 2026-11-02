@extends('admin.layouts.admin')

@section('title', 'Replies We Sent')

@push('css')
<style>
.ra-log-table { font-size: .8rem; }
.ra-log-table th {
    font-size: .68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: var(--bs-secondary-color);
    white-space: nowrap;
}
.ra-log-table td { vertical-align: top; }
.ra-said {
    display: block;
    max-width: 420px;
    color: var(--bs-body-color);
    overflow-wrap: anywhere;
}
.ra-meta { font-size: .68rem; color: var(--bs-secondary-color); }
.ra-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border-radius: 20px;
    font-size: .66rem;
    font-weight: 600;
}
.ra-pill.keyword  { background: rgba(37,211,102,.12);  color: #12794a; }
.ra-pill.ai       { background: rgba(13,110,253,.12);  color: #0d6efd; }
.ra-pill.fallback { background: rgba(108,117,125,.14); color: #6c757d; }
.ra-pill.none     { background: rgba(255,193,7,.16);   color: #8a6100; }
.ra-pill.followup { background: rgba(var(--bs-primary-rgb),.12);   color: var(--bs-primary); margin-left: 5px; }
.empty-state-ra {
    padding: 60px 20px;
    text-align: center;
    border: 1px dashed var(--bs-border-color);
    border-radius: 14px;
    color: var(--bs-secondary-color);
}
.empty-icon-ra { margin-bottom: 18px; font-size: 2rem; color: #25d366; }
</style>
@endpush

@section('content')
<div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a>
                </li>
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.reply-automations.index') }}">Reply Automation</a>
                </li>
                <li class="breadcrumb-item active">Replies We Sent</li>
            </ol>
        </nav>
    </div>
    <a href="{{ route('admin.reply-automations.index') }}" class="btn btn-white btn-sm btn-shadow waves-effect">
        <i class="fi fi-rr-arrow-left me-1"></i> Back to Rules
    </a>
</div>

<div class="alert alert-light border d-flex align-items-start gap-2 mb-3" role="alert" style="font-size:.8rem;">
    <i class="fi fi-rr-bulb mt-1"></i>
    <div>
        This is the page to open when a rule "isn't working". Every reply that reached the engine is
        here, including the ones nothing matched — each of those is a keyword worth adding.
    </div>
</div>

<form method="GET" class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <select name="automation" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
        <option value="">All reply rules</option>
        @foreach($automations as $a)
            <option value="{{ $a->id }}" {{ request('automation') == $a->id ? 'selected' : '' }}>
                {{ $a->name }}
            </option>
        @endforeach
    </select>

    <select name="status" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
        <option value="">Any outcome</option>
        @foreach(['sent' => 'Answered', 'queued' => 'Waiting to send', 'skipped' => 'Not answered', 'failed' => 'Failed'] as $value => $label)
            <option value="{{ $value }}" {{ request('status') === $value ? 'selected' : '' }}>{{ $label }}</option>
        @endforeach
    </select>

    @if(request('automation') || request('status'))
        <a href="{{ route('admin.reply-automations.logs') }}" class="btn btn-white btn-sm btn-shadow waves-effect">Clear</a>
    @endif
</form>

@if($logs->isEmpty())
    <div class="empty-state-ra">
        <div class="empty-icon-ra"><i class="fi fi-rr-list-check"></i></div>
        <h6 class="fw-semibold mb-1">Nothing here yet</h6>
        <p class="mb-0" style="font-size:.85rem;">
            Once a customer replies to one of your templates, the decision the engine made shows up here.
        </p>
    </div>
@else
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0 ra-log-table">
                <thead>
                    <tr>
                        <th style="width:130px;">When</th>
                        <th>Customer said</th>
                        <th style="width:180px;">Automation</th>
                        <th style="width:190px;">Matched</th>
                        <th style="width:150px;">Outcome</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($logs as $log)
                    <tr>
                        <td>
                            <div>{{ $log->created_at?->format('d M, H:i') }}</div>
                            <div class="ra-meta">{{ $log->created_at?->diffForHumans() }}</div>
                        </td>
                        <td>
                            <span class="ra-said">{{ $log->inbound_body ?: '—' }}</span>
                            <span class="ra-meta">
                                {{ $log->phone }}
                                @if($log->lead_id)
                                    · <a href="{{ route('admin.pipelines.index', ['lead_id' => $log->lead_id]) }}">view lead</a>
                                @endif
                            </span>
                        </td>
                        <td>
                            <div>{{ $log->automation?->name ?? '—' }}</div>
                            @if($log->rule)
                                <div class="ra-meta">
                                    {{ $log->rule->label ?: $log->rule->matchSummary() }}
                                    @if($log->step)
                                        <span class="ra-pill followup">Follow-up {{ $log->step->sort_order + 1 }}</span>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td>
                            @if($log->matched_by === 'keyword')
                                <span class="ra-pill keyword"><i class="fi fi-rr-check"></i> Keyword branch</span>
                            @elseif($log->matched_by === 'ai')
                                <span class="ra-pill ai"><i class="fi fi-rr-brain"></i> AI chose</span>
                            @elseif($log->matched_by === 'fallback')
                                <span class="ra-pill fallback"><i class="fi fi-rr-shuffle"></i> Fallback</span>
                            @else
                                <span class="ra-pill none"><i class="fi fi-rr-cross-small"></i> Nothing matched</span>
                            @endif
                            @if($log->action_type)
                                <div class="ra-meta mt-1">
                                    sent {{ $log->action_type === 'template' ? 'a template' : 'a message' }}
                                </div>
                            @endif
                        </td>
                        <td>
                            @if($log->status === 'sent')
                                <span class="badge bg-success-subtle text-success">Answered</span>
                                @if($log->sent_at)
                                    <div class="ra-meta mt-1">{{ $log->sent_at->format('d M, H:i') }}</div>
                                @endif
                            @elseif($log->status === 'queued')
                                <span class="badge bg-info-subtle text-info">Waiting to send</span>
                            @elseif($log->status === 'skipped')
                                <span class="badge bg-secondary-subtle text-secondary">Not answered</span>
                                <div class="ra-meta mt-1">{{ $log->reasonLabel() }}</div>
                            @else
                                <span class="badge bg-danger-subtle text-danger">Failed</span>
                                @if($log->error)
                                    <div class="ra-meta mt-1" title="{{ $log->error }}">
                                        {{ \Illuminate\Support\Str::limit($log->error, 60) }}
                                    </div>
                                @endif
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">
        {{ $logs->links() }}
    </div>
@endif
@endsection
