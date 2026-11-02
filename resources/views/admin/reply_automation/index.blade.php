@extends('admin.layouts.admin')

@section('title', 'WhatsApp Reply Automation')

@push('css')
<style>
.ra-card {
    border: 1px solid var(--bs-border-color);
    border-radius: 14px;
    background: var(--bs-secondary-bg);
    transition: box-shadow .2s, border-color .2s;
}
.ra-card:hover {
    box-shadow: 0 4px 20px rgba(37,211,102,.10);
    border-color: rgba(37,211,102,.25);
}
.ra-flow {
    display: flex;
    align-items: stretch;
    flex-wrap: wrap;
    margin-top: 10px;
}
.ra-node {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 7px 14px;
    border-radius: 10px;
    font-size: .72rem;
    border: 1px solid transparent;
    min-width: 0;
}
.ra-node-label {
    font-size: .62rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
    opacity: .7;
}
.ra-node-value {
    font-weight: 600;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 190px;
}
.ra-node-sub {
    font-size: .65rem;
    opacity: .75;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 190px;
}
.ra-node.trigger   { background: rgba(245,166,35,.10); border-color: rgba(245,166,35,.3); color: #8a5700; }
.ra-node.condition { background: rgba(37,211,102,.10); border-color: rgba(37,211,102,.35); color: #12794a; }
.ra-node.action    { background: rgba(var(--bs-primary-rgb),.09);  border-color: rgba(var(--bs-primary-rgb),.3);  color: var(--bs-primary); }
.ra-arrow {
    display: flex;
    align-items: center;
    padding: 0 6px;
    color: var(--bs-secondary-color);
    font-size: .75rem;
}
.ra-branches {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 8px;
}
.ra-branch {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border: 1px solid var(--bs-border-color);
    border-radius: 20px;
    background: var(--bs-body-bg);
    font-size: .68rem;
    color: var(--bs-body-color);
}
.ra-branch i { font-size: .62rem; color: #25d366; }
.ra-branch.dead {
    opacity: .6;
    border-style: dashed;
    text-decoration: line-through;
}
.ra-branch.fallback { border-style: dashed; color: var(--bs-secondary-color); }
.ra-branch.fallback i { color: var(--bs-secondary-color); }
/* Only rendered where two rules share a name, so it stays quiet by default. */
.ra-id-chip {
    padding: 1px 6px;
    border: 1px solid var(--bs-border-color);
    border-radius: 5px;
    font-size: .6rem;
    font-weight: 600;
    color: var(--bs-secondary-color);
    font-variant-numeric: tabular-nums;
}
.status-toggle-ra {
    width: 38px;
    height: 22px;
    border: none;
    border-radius: 11px;
    position: relative;
    flex-shrink: 0;
    cursor: pointer;
    transition: background .2s;
}
.status-toggle-ra::after {
    content: "";
    position: absolute;
    top: 3px;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: #fff;
    box-shadow: 0 1px 3px rgba(0,0,0,.25);
    transition: left .2s;
}
.status-toggle-ra.active { background: #25d366; }
.status-toggle-ra.active::after { left: 19px; }
.status-toggle-ra.draft  { background: #adb5bd; }
.status-toggle-ra.draft::after  { left: 3px; }
.ra-stats {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.ra-stat {
    flex: 1 1 150px;
    padding: 12px 16px;
    border: 1px solid var(--bs-border-color);
    border-radius: 12px;
    background: var(--bs-secondary-bg);
}
.ra-stat-value { font-size: 1.35rem; font-weight: 700; line-height: 1.1; }
.ra-stat-label { font-size: .7rem; color: var(--bs-secondary-color); margin-top: 2px; }
.empty-state-ra {
    padding: 60px 20px;
    text-align: center;
    border: 1px dashed var(--bs-border-color);
    border-radius: 14px;
    color: var(--bs-secondary-color);
}
.empty-icon-ra {
    margin-bottom: 18px;
    font-size: 2rem;
    color: #25d366;
}
@media (max-width: 900px) {
    .ra-flow { gap: 6px; }
    .ra-arrow { display: none; }
}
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
                <li class="breadcrumb-item active">WhatsApp Reply Automation</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        @if($automations->isNotEmpty())
            <a href="{{ route('admin.reply-automations.logs') }}" class="btn btn-white btn-sm btn-shadow waves-effect">
                <i class="fi fi-rr-list-check me-1"></i> Replies We Sent
            </a>
        @endif
        <a href="{{ route('admin.reply-automations.create') }}" class="btn btn-primary btn-sm waves-effect waves-light">
            <i class="fi fi-rr-plus me-1"></i> Add Reply Rule
        </a>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if(!$hasWhatsappAccount)
    <div class="alert alert-warning d-flex align-items-start gap-2 mb-3" role="alert">
        <i class="fi fi-rr-triangle-warning mt-1"></i>
        <div style="font-size:.83rem;">
            No active WhatsApp account is configured, so nothing can be sent yet.
            Add your credentials from <strong>Connect Website &rsaquo; WhatsApp Accounts</strong> first.
        </div>
    </div>
@endif

@if($automations->isNotEmpty())
<div class="ra-stats">
    <div class="ra-stat">
        <div class="ra-stat-value">{{ $stats['replies_handled'] }}</div>
        <div class="ra-stat-label">Replies seen (last 24h)</div>
    </div>
    <div class="ra-stat">
        <div class="ra-stat-value text-success">{{ $stats['answers_sent'] }}</div>
        <div class="ra-stat-label">Answered automatically</div>
    </div>
    <div class="ra-stat">
        <div class="ra-stat-value {{ $stats['unmatched'] ? 'text-warning' : '' }}">{{ $stats['unmatched'] }}</div>
        <div class="ra-stat-label">
            Nothing matched
            @if($stats['unmatched'])
                — <a href="{{ route('admin.reply-automations.logs', ['status' => 'skipped']) }}">see what they wrote</a>
            @endif
        </div>
    </div>
</div>
@endif

@if($automations->isEmpty())
    <div class="empty-state-ra">
        <div class="empty-icon-ra"><i class="fab fa-whatsapp"></i></div>
        <h6 class="fw-semibold mb-1">No reply rules yet</h6>
        <p class="mb-3" style="font-size:.85rem;">
            When a customer replies to one of your WhatsApp templates, a reply rule reads what they
            wrote and answers automatically.
        </p>
        <a href="{{ route('admin.reply-automations.create') }}" class="btn btn-primary btn-sm waves-effect waves-light">
            <i class="fi fi-rr-plus me-1"></i> Create First Reply Rule
        </a>
    </div>
@else
    @php
        // Rules may legitimately share a name — an untouched "Untitled Reply Rule"
        // is the usual case. Ids are shown only where a name alone would not tell
        // two cards apart, so the shadow warning below can point at a real one.
        $duplicateNames = $automations->groupBy('name')->filter(fn ($g) => $g->count() > 1)->keys()->all();
    @endphp
    <div class="d-flex flex-column gap-3" id="raList">
        @foreach($automations as $automation)
        @php
            $isAi        = $automation->match_mode === 'ai';
            $branchCount = $automation->rules->count();

            // An AI rule answers from the shared library, so its own fallback only
            // matters when the model cannot decide.
            $fallbackLabel = match ($automation->fallback_action) {
                'template' => 'Fallback: ' . ($automation->fallbackTemplate?->name ?? 'template'),
                'text'     => 'Fallback: ' . ($automation->fallbackMessage?->name ?? 'message'),
                default    => null,
            };
        @endphp
        <div class="ra-card p-3" id="ra-card-{{ $automation->id }}">
            <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">

                <div class="flex-grow-1 min-w-0">
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                        <span class="fw-bold" style="font-size:.92rem;">{{ $automation->name }}</span>
                        @if(in_array($automation->name, $duplicateNames, true))
                            <span class="ra-id-chip">#{{ $automation->id }}</span>
                        @endif
                        <span class="badge {{ $automation->status === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}"
                              style="font-size:.62rem;" id="ra-status-badge-{{ $automation->id }}">
                            {{ ucfirst($automation->status) }}
                        </span>
                        @if($automation->match_mode === 'ai')
                            <span class="badge bg-primary-subtle text-primary" style="font-size:.62rem;">AI</span>
                        @endif
                    </div>


                    <div class="ra-flow">
                        <div class="ra-node trigger">
                            <span class="ra-node-label"><i class="fi fi-rr-comment-alt me-1"></i>They reply to</span>
                            <span class="ra-node-value">
                                {{ $automation->triggerTemplate?->name ?? '— Any message —' }}
                            </span>
                            <span class="ra-node-sub">
                                {{ $automation->triggerTemplate ? 'Template' : 'Including customers who message first' }}
                            </span>
                            @if($automation->pipeline_id)
                                @php $scopeWho = $automation->isDataSourceScoped() ? 'contacts' : 'leads'; @endphp
                                <span class="ra-node-sub" title="Only {{ $scopeWho }} in this pipeline{{ !empty($automation->stage_ids) ? ', in the selected stages,' : '' }} get an answer">
                                    <i class="fi fi-rr-filter"></i>
                                    {{ $automation->scopedPipelineName() ?? 'Deleted pipeline' }}
                                    @if($automation->isDataSourceScoped())
                                        (Data Source)
                                    @endif
                                    @if(!empty($automation->stage_ids))
                                        · {{ count($automation->stage_ids) }} {{ Illuminate\Support\Str::plural('stage', count($automation->stage_ids)) }}
                                    @endif
                                </span>
                            @endif
                        </div>

                        <div class="ra-arrow"><i class="fi fi-rr-arrow-right"></i></div>

                        <div class="ra-node condition">
                            <span class="ra-node-label"><i class="fi fi-rr-equals me-1"></i>We check</span>
                            <span class="ra-node-value">
                                {{ $automation->match_mode === 'ai' ? 'AI reads the reply' : 'Keywords' }}
                            </span>
                            <span class="ra-node-sub">
                                @if($isAi)
                                    Chooses from your library
                                @else
                                    {{ $branchCount }} branch{{ $branchCount === 1 ? '' : 'es' }}
                                @endif
                            </span>
                        </div>

                        <div class="ra-arrow"><i class="fi fi-rr-arrow-right"></i></div>

                        <div class="ra-node action">
                            <span class="ra-node-label"><i class="fi fi-rr-paper-plane me-1"></i>We answer</span>
                            @if($isAi)
                                @php $libTotal = $libraryCounts['messages'] + $libraryCounts['templates']; @endphp
                                @if($libTotal)
                                    <span class="ra-node-value">1 of {{ $libTotal }} library answers</span>
                                    <span class="ra-node-sub">
                                        {{ $libraryCounts['messages'] }} {{ \Illuminate\Support\Str::plural('message', $libraryCounts['messages']) }},
                                        {{ $libraryCounts['templates'] }} {{ \Illuminate\Support\Str::plural('template', $libraryCounts['templates']) }}
                                    </span>
                                @else
                                    <span class="ra-node-value text-warning">Library is empty</span>
                                    <span class="ra-node-sub">Add a message before this can reply</span>
                                @endif
                            @elseif($branchCount)
                                <span class="ra-node-value">{{ $branchCount }} answer{{ $branchCount === 1 ? '' : 's' }} configured</span>
                                <span class="ra-node-sub">{{ $fallbackLabel ?? 'No fallback — silent if nothing matches' }}</span>
                            @else
                                <span class="ra-node-value text-muted">No branches set</span>
                                <span class="ra-node-sub">{{ $fallbackLabel ?? 'Nothing will be sent' }}</span>
                            @endif
                        </div>
                    </div>

                    @if($isAi)
                        <div class="ra-branches">
                            <span class="ra-branch">
                                <i class="fi fi-rr-brain"></i>
                                AI picks one answer from the library
                            </span>
                            @if($fallbackLabel)
                                <span class="ra-branch fallback">
                                    <i class="fi fi-rr-shuffle"></i> If it cannot decide: {{ $fallbackLabel }}
                                </span>
                            @elseif($defaultMessage)
                                <span class="ra-branch fallback">
                                    <i class="fi fi-rr-star"></i> If it cannot decide: {{ $defaultMessage->name }}
                                </span>
                            @else
                                <span class="ra-branch fallback">
                                    <i class="fi fi-rr-shuffle"></i> If it cannot decide: nothing is sent
                                </span>
                            @endif
                        </div>
                    @elseif($branchCount || $fallbackLabel)
                    <div class="ra-branches">
                        @php $caughtAll = false; @endphp
                        @foreach($automation->rules as $rule)
                            @php
                                // Everything after a branch that matches anything is
                                // unreachable — first match wins inside an automation too.
                                $dead      = $caughtAll || !$rule->is_active;
                                $caughtAll = $caughtAll || ($rule->is_active && $rule->match_type === 'any');
                                $sends     = $rule->action_type === 'template'
                                    ? ($rule->replyTemplate?->name ?? 'template')
                                    : ($rule->replyMessage?->name ?? \Illuminate\Support\Str::limit($rule->resolvedText(), 32));
                            @endphp
                            <span class="ra-branch {{ $dead ? 'dead' : '' }}"
                                  title="{{ $dead ? 'This branch is never reached.' : $rule->matchSummary() . ' → ' . $sends }}">
                                <i class="fi fi-rr-arrow-turn-down-right"></i>
                                {{ $rule->label ?: $rule->matchSummary() }} → {{ $sends }}
                            </span>
                        @endforeach

                        @if($fallbackLabel)
                            <span class="ra-branch fallback">
                                <i class="fi fi-rr-shuffle"></i> {{ $fallbackLabel }}
                            </span>
                        @endif
                    </div>
                    @endif

                    <div class="d-flex flex-wrap gap-3 mt-2" style="font-size:.68rem;color:var(--bs-secondary-color);">
                        <span>
                            <i class="fi fi-rr-time-past me-1"></i>
                            {{ $automation->cooldown_minutes ? 'Cooldown ' . $automation->cooldown_minutes . ' min' : 'No cooldown' }}
                        </span>
                        <span>
                            <i class="fi fi-rr-user me-1"></i>
                            {{ $automation->max_replies_per_contact ? 'Max ' . $automation->max_replies_per_contact . ' replies / contact / day' : 'Unlimited replies / contact' }}
                        </span>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <button class="status-toggle-ra {{ $automation->status }}"
                            title="{{ $automation->status === 'active' ? 'Click to deactivate' : 'Click to activate' }}"
                            data-id="{{ $automation->id }}"
                            data-status="{{ $automation->status }}">
                    </button>
                    <a href="{{ route('admin.reply-automations.edit', $automation) }}"
                       class="btn btn-white btn-sm btn-shadow btn-icon waves-effect" title="Edit">
                        <i class="fi fi-rr-pencil"></i>
                    </a>
                    <form method="POST" action="{{ route('admin.reply-automations.destroy', $automation) }}"
                          class="d-inline ra-delete-form" data-name="{{ $automation->name }}">
                        @csrf @method('DELETE')
                        <button type="button" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger ra-delete-btn" title="Delete">
                            <i class="fi fi-rr-trash"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        @endforeach
    </div>
@endif
@endsection

@push('scripts')
<script>
document.querySelectorAll('.ra-delete-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const form = this.closest('.ra-delete-form');
        const name = form.dataset.name;
        Swal.fire({
            icon: 'warning',
            title: 'Delete Reply Rule?',
            text: `"${name}" will be deleted. Replies already sent stay in the log.`,
            showCancelButton: true,
            confirmButtonText: 'Yes, Delete',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
        }).then(function (result) {
            if (result.isConfirmed) form.submit();
        });
    });
});

document.querySelectorAll('.status-toggle-ra').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const id        = this.dataset.id;
        const self      = this;
        const badge     = document.getElementById('ra-status-badge-' + id);
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        const url = `{{ route('admin.reply-automations.toggle-status', ':id') }}`.replace(':id', id);

        fetch(url, {
            method: 'PATCH',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            const newStatus = data.status;
            self.dataset.status = newStatus;
            self.className = 'status-toggle-ra ' + newStatus;
            self.title = newStatus === 'active' ? 'Click to deactivate' : 'Click to activate';
            if (badge) {
                badge.textContent = newStatus.charAt(0).toUpperCase() + newStatus.slice(1);
                badge.className = newStatus === 'active'
                    ? 'badge bg-success-subtle text-success'
                    : 'badge bg-secondary-subtle text-secondary';
                badge.style.fontSize = '0.62rem';
            }
        })
        .catch(function () {
            Swal.fire({ icon: 'error', title: 'Error', text: 'Could not toggle this reply rule.' });
        });
    });
});
</script>
@endpush
