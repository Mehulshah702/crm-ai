@extends('admin.layouts.admin')

@section('title', 'Stage Change Rules')

@push('css')
<style>
.stage-rule-card {
    border: 1px solid var(--bs-border-color);
    border-radius: 14px;
    background: var(--bs-secondary-bg);
    transition: box-shadow 0.2s, border-color 0.2s;
}
.stage-rule-card:hover {
    box-shadow: 0 4px 20px rgba(var(--bs-primary-rgb),0.10);
    border-color: rgba(var(--bs-primary-rgb),0.2);
}
.sr-flow {
    display: flex;
    align-items: stretch;
    gap: 0;
    flex-wrap: wrap;
    margin-top: 10px;
}
.sr-node {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 7px 14px;
    border-radius: 10px;
    font-size: 0.72rem;
    border: 1px solid transparent;
    min-width: 0;
}
.sr-node-label {
    font-size: 0.62rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
    opacity: .7;
}
.sr-node-value {
    font-weight: 600;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 180px;
}
.sr-node-sub {
    font-size: 0.65rem;
    opacity: .75;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 180px;
}
.sr-node.trigger   { background: rgba(245,166,35,0.10); border-color: rgba(245,166,35,0.3); color: #8a5700; }
.sr-node.condition { background: rgba(40,167,69,0.09);  border-color: rgba(40,167,69,0.3);  color: #1a7a30; }
.sr-node.action    { background: rgba(var(--bs-primary-rgb),0.09);  border-color: rgba(var(--bs-primary-rgb),0.3);  color: var(--bs-primary); }
.sr-arrow {
    display: flex;
    align-items: center;
    padding: 0 6px;
    color: var(--bs-secondary-color);
    font-size: .75rem;
}
.sr-action-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 8px;
}
.sr-action-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 9px;
    border-radius: 20px;
    font-size: 0.67rem;
    font-weight: 600;
    background: rgba(var(--bs-primary-rgb),0.08);
    color: var(--bs-primary);
    border: 1px solid rgba(var(--bs-primary-rgb),0.2);
}
.sr-action-pill.danger {
    background: rgba(220,53,69,0.08);
    color: #dc3545;
    border-color: rgba(220,53,69,0.2);
}
.status-toggle-sr {
    width: 38px; height: 20px;
    border-radius: 10px;
    border: none;
    cursor: pointer;
    position: relative;
    transition: background 0.25s;
    flex-shrink: 0;
}
.status-toggle-sr::after {
    content: '';
    position: absolute;
    width: 14px; height: 14px;
    border-radius: 50%;
    background: #fff;
    top: 3px;
    transition: left 0.25s;
}
.status-toggle-sr.active  { background: var(--bs-primary); }
.status-toggle-sr.active::after  { left: 21px; }
.status-toggle-sr.draft   { background: #adb5bd; }
.status-toggle-sr.draft::after   { left: 3px; }
.empty-state-sr {
    display: flex; flex-direction: column; align-items: center;
    justify-content: center; padding: 80px 20px;
    color: var(--bs-secondary-color);
}
.empty-icon-sr {
    width: 80px; height: 80px; border-radius: 50%;
    background: rgba(var(--bs-primary-rgb),0.08);
    display: flex; align-items: center; justify-content: center;
    margin-bottom: 18px; font-size: 2rem; color: var(--bs-primary);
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
                <li class="breadcrumb-item active">Stage Change Rules</li>
            </ol>
        </nav>
    </div>
    <a href="{{ route('admin.stage-change-rules.create') }}" class="btn btn-primary btn-sm waves-effect waves-light">
        <i class="fi fi-rr-plus me-1"></i> Add Rule
    </a>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if($rules->isEmpty())
    <div class="empty-state-sr">
        <div class="empty-icon-sr"><i class="fi fi-rr-shuffle"></i></div>
        <h6 class="fw-semibold mb-1">No stage change rules yet</h6>
        <p class="mb-3" style="font-size:0.85rem;">Create rules to automatically trigger actions when a lead moves between stages.</p>
        <a href="{{ route('admin.stage-change-rules.create') }}" class="btn btn-primary btn-sm waves-effect waves-light">
            <i class="fi fi-rr-plus me-1"></i> Create First Rule
        </a>
    </div>
@else
    <div class="d-flex flex-column gap-3" id="stageRulesList">
        @foreach($rules as $rule)
        @php
            $pipelineMap = $rule->trigger_pipeline_type === 'datasource' ? $dsPipelines : $salesPipelines;
            $triggerPipeline = $rule->trigger_pipeline_id ? ($pipelineMap[$rule->trigger_pipeline_id] ?? null) : null;
            $triggerStage    = $rule->trigger_stage_id    ? ($stagesMap[$rule->trigger_stage_id] ?? null)    : null;
            $movePipeline    = $rule->action_move_pipeline_id ? ($salesPipelines[$rule->action_move_pipeline_id] ?? null) : null;
            $moveStage       = $rule->action_move_stage_id   ? ($stagesMap[$rule->action_move_stage_id] ?? null)          : null;

            $hasSendEmail = $rule->action_send_email || $rule->emailSteps->isNotEmpty();
            $hasSms       = $rule->action_sms || $rule->smsSteps->isNotEmpty();
            $activeActions = collect([
                $rule->action_move_lead         ? ['icon'=>'fi-rr-recycle',        'label'=>'Move Lead',          'danger'=>false] : null,
                $rule->action_label_change      ? ['icon'=>'fi-rr-tag',            'label'=>'Label Change',       'danger'=>false] : null,
                $rule->action_transfer_user     ? ['icon'=>'fi-rr-user-add',       'label'=>'Transfer User',      'danger'=>false] : null,
                $rule->action_reminder          ? ['icon'=>'fi-rr-alarm-clock',    'label'=>'Reminder Call',      'danger'=>false] : null,
                $rule->action_priority_change   ? ['icon'=>'fi-rr-flag',           'label'=>'Priority Change',    'danger'=>false] : null,
                $hasSendEmail                   ? ['icon'=>'fi-rr-envelope',       'label'=>'Send Email',         'danger'=>false] : null,
                $rule->action_courier           ? ['icon'=>'fi-rr-box',            'label'=>'Courier',            'danger'=>false] : null,
                $rule->action_whatsapp_followup ? ['icon'=>'fi-brands-whatsapp',   'label'=>'WA Follow-up',       'danger'=>false] : null,
                $rule->action_whatsapp_api      ? ['icon'=>'fi-brands-whatsapp',   'label'=>'WA API Automation',  'danger'=>false] : null,
                $hasSms                         ? ['icon'=>'fi-rr-comment-alt',    'label'=>'SMS Automation',     'danger'=>false] : null,
                $rule->action_delete_contact    ? ['icon'=>'fi-rr-trash',          'label'=>'Delete Contact',     'danger'=>true]  : null,
            ])->filter()->values();
        @endphp
        <div class="stage-rule-card p-3" id="stage-rule-card-{{ $rule->id }}">
            <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">

                <div class="flex-grow-1 min-w-0">
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                        <span class="fw-bold" style="font-size:.92rem;">{{ $rule->name }}</span>
                        <span class="badge {{ $rule->status === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}"
                              style="font-size:0.62rem;" id="sr-status-badge-{{ $rule->id }}">
                            {{ ucfirst($rule->status) }}
                        </span>
                    </div>

                    <div class="sr-flow">
                        <div class="sr-node trigger">
                            <span class="sr-node-label"><i class="fi fi-rr-bolt me-1"></i>Trigger</span>
                            <span class="sr-node-value">{{ $triggerPipeline ? $triggerPipeline->name : '— Any Pipeline —' }}</span>
                            @if($triggerStage)
                                <span class="sr-node-sub">Stage: {{ $triggerStage->name }}</span>
                            @else
                                <span class="sr-node-sub">Stage: Any</span>
                            @endif
                        </div>

                        <div class="sr-arrow"><i class="fi fi-rr-arrow-right"></i></div>

                        <div class="sr-node condition">
                            <span class="sr-node-label"><i class="fi fi-rr-equals me-1"></i>Condition</span>
                            <span class="sr-node-value">On Stage</span>
                            <span class="sr-node-sub">{{ $triggerStage ? $triggerStage->name : '— Any —' }}</span>
                        </div>

                        <div class="sr-arrow"><i class="fi fi-rr-arrow-right"></i></div>

                        <div class="sr-node action">
                            <span class="sr-node-label"><i class="fi fi-rr-recycle me-1"></i>Action (True)</span>
                            @if($activeActions->isNotEmpty())
                                <span class="sr-node-value">{{ $activeActions->count() }} action{{ $activeActions->count() > 1 ? 's' : '' }} configured</span>
                                @if($rule->action_move_lead && $movePipeline)
                                    <span class="sr-node-sub">Move → {{ $movePipeline->name }}{{ $moveStage ? ' / '.$moveStage->name : '' }}</span>
                                @else
                                    <span class="sr-node-sub">{{ $activeActions->pluck('label')->take(2)->implode(', ') }}{{ $activeActions->count() > 2 ? '…' : '' }}</span>
                                @endif
                            @else
                                <span class="sr-node-value text-muted">No actions set</span>
                            @endif
                        </div>
                    </div>

                    @if($activeActions->isNotEmpty())
                    <div class="sr-action-pills">
                        @foreach($activeActions as $act)
                            <span class="sr-action-pill {{ $act['danger'] ? 'danger' : '' }}">
                                <i class="fi {{ $act['icon'] }}"></i>
                                {{ $act['label'] }}
                            </span>
                        @endforeach
                    </div>
                    @endif
                </div>

                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <button class="status-toggle-sr {{ $rule->status }}"
                            title="{{ $rule->status === 'active' ? 'Click to deactivate' : 'Click to activate' }}"
                            data-id="{{ $rule->id }}"
                            data-status="{{ $rule->status }}">
                    </button>
                    <a href="{{ route('admin.stage-change-rules.edit', $rule) }}"
                       class="btn btn-white btn-sm btn-shadow btn-icon waves-effect" title="Edit">
                        <i class="fi fi-rr-pencil"></i>
                    </a>
                    <form method="POST" action="{{ route('admin.stage-change-rules.destroy', $rule) }}"
                          class="d-inline sr-delete-form" data-name="{{ $rule->name }}">
                        @csrf @method('DELETE')
                        <button type="button" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger sr-delete-btn" title="Delete">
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
document.querySelectorAll('.sr-delete-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const form = this.closest('.sr-delete-form');
        const name = form.dataset.name;
        Swal.fire({
            icon: 'warning',
            title: 'Delete Rule?',
            text: `"${name}" will be permanently deleted.`,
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

document.querySelectorAll('.status-toggle-sr').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const id     = this.dataset.id;
        const self   = this;
        const badge  = document.getElementById('sr-status-badge-' + id);
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        const url = `{{ route('admin.stage-change-rules.toggle-status', ':id') }}`.replace(':id', id);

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
            self.className = 'status-toggle-sr ' + newStatus;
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
            Swal.fire({ icon: 'error', title: 'Error', text: 'Could not toggle rule status.' });
        });
    });
});
</script>
@endpush
