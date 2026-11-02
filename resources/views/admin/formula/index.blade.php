@extends('admin.layouts.admin')

@section('title', 'Formula Rules')

@push('css')
<style>
.formula-rule-card {
    border: 1px solid var(--bs-border-color);
    border-radius: 14px;
    background: var(--bs-secondary-bg);
    transition: box-shadow 0.2s, border-color 0.2s;
}
.formula-rule-card:hover {
    box-shadow: 0 4px 20px rgba(var(--bs-primary-rgb),0.10);
    border-color: rgba(var(--bs-primary-rgb),0.2);
}
.formula-flow-mini {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
    margin-top: 8px;
}
.fmn {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 11px;
    border-radius: 20px;
    font-size: 0.72rem;
    font-weight: 600;
    white-space: nowrap;
}
.fmn-trigger   { background: rgba(245,166,35,0.12); color: #b36a00; border: 1px solid rgba(245,166,35,0.3); }
.fmn-condition { background: rgba(40,167,69,0.10);  color: #1a7a30; border: 1px solid rgba(40,167,69,0.3); }
.fmn-action    { background: rgba(var(--bs-primary-rgb),0.10);  color: var(--bs-primary); border: 1px solid rgba(var(--bs-primary-rgb),0.3); }
.fmn-arrow     { color: var(--bs-secondary-color); font-size: 0.75rem; }

.status-toggle {
    width: 38px; height: 20px;
    border-radius: 10px;
    border: none;
    cursor: pointer;
    position: relative;
    transition: background 0.25s;
    flex-shrink: 0;
}
.status-toggle::after {
    content: '';
    position: absolute;
    width: 14px; height: 14px;
    border-radius: 50%;
    background: #fff;
    top: 3px;
    transition: left 0.25s;
}
.status-toggle.active  { background: #1a7a30; }
.status-toggle.active::after  { left: 21px; }
.status-toggle.draft   { background: #adb5bd; }
.status-toggle.draft::after   { left: 3px; }

.empty-state {
    display: flex; flex-direction: column; align-items: center;
    justify-content: center; padding: 80px 20px;
    color: var(--bs-secondary-color);
}
.empty-icon {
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
                <li class="breadcrumb-item active">Formula Rules</li>
            </ol>
        </nav>
    </div>
    <a href="{{ route('admin.formula-rules.create') }}" class="btn btn-primary btn-sm waves-effect waves-light">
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
    <div class="empty-state">
        <div class="empty-icon"><i class="fi fi-rr-diagram-project"></i></div>
        <h6 class="fw-semibold mb-1">No formula rules yet</h6>
        <p class="mb-3" style="font-size:0.85rem;">Create rules to automatically move leads when a report type repeats.</p>
        <a href="{{ route('admin.formula-rules.create') }}" class="btn btn-primary btn-sm waves-effect waves-light">
            <i class="fi fi-rr-plus me-1"></i> Create First Rule
        </a>
    </div>
@else
    <div class="d-flex flex-column gap-3" id="rulesList">
        @foreach($rules as $rule)
        <div class="formula-rule-card p-3 d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3"
             id="rule-card-{{ $rule->id }}">

            <div class="flex-grow-1 min-w-0">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="fw-semibold" style="font-size:0.95rem;">{{ $rule->name }}</span>
                    <span class="badge {{ $rule->status === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}"
                          style="font-size:0.65rem;" id="status-badge-{{ $rule->id }}">
                        {{ ucfirst($rule->status) }}
                    </span>
                </div>
                <div class="formula-flow-mini">
                    <span class="fmn fmn-trigger">
                        <i class="fi fi-rr-bolt"></i>
                        {{ $rule->triggerPipeline->name ?? '?' }} / {{ $rule->triggerStage->name ?? '?' }}
                    </span>
                    <span class="fmn-arrow"><i class="fi fi-rr-arrow-right"></i></span>
                    <span class="fmn fmn-condition">
                        <i class="fi fi-rr-equals"></i>
                        "{{ $rule->condition_followup_type }}" × {{ $rule->condition_count }}
                    </span>
                    <span class="fmn-arrow"><i class="fi fi-rr-arrow-right"></i></span>
                    @php
                        $actions = [];
                        if ($rule->action_true_pipeline_id) {
                            $actions[] = ($rule->actionTruePipeline->name ?? '?') . ' / ' . ($rule->actionTrueStage->name ?? '?');
                        }
                        if ($rule->action_true_label_id) {
                            $actions[] = 'Label: ' . ($rule->actionTrueLabel->name ?? '?');
                        }
                        if ($rule->action_true_user_id) {
                            $actions[] = 'Assign: ' . ($rule->actionTrueUser->name ?? '?');
                        }
                        if ($rule->action_true_priority) {
                            $actions[] = 'Priority: ' . ucfirst(str_replace('_', ' ', $rule->action_true_priority));
                        }
                        if ($rule->action_true_priority_shift) {
                            $actions[] = 'Shift: ' . ucfirst($rule->action_true_priority_shift);
                        }
                        if ($rule->action_true_email_marketing_template_id) {
                            $actions[] = 'Email: ' . ($rule->actionTrueEmailTemplate->name ?? '?');
                        }
                    @endphp
                    <span class="fmn fmn-action">
                        <i class="fi fi-rr-recycle"></i>
                        {{ !empty($actions) ? implode(' • ', $actions) : 'No actions' }}
                    </span>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <button class="status-toggle {{ $rule->status }}"
                        title="{{ $rule->status === 'active' ? 'Click to deactivate' : 'Click to activate' }}"
                        onclick="toggleStatus({{ $rule->id }}, this)"
                        data-status="{{ $rule->status }}">
                </button>
                <a href="{{ route('admin.formula-rules.edit', $rule) }}"
                   class="btn btn-white btn-sm btn-shadow btn-icon waves-effect" title="Edit">
                    <i class="fi fi-rr-pencil"></i>
                </a>
                <button class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger"
                        title="Delete" onclick="deleteRule({{ $rule->id }})">
                    <i class="fi fi-rr-trash"></i>
                </button>
            </div>
        </div>
        @endforeach
    </div>
@endif
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const CSRF = '{{ csrf_token() }}';

function toggleStatus(id, btn) {
    fetch(`/formula-rules/${id}/toggle-status`, {
        method: 'PATCH',
        headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const isActive = data.status === 'active';
            btn.className = 'status-toggle ' + data.status;
            btn.dataset.status = data.status;
            btn.title = isActive ? 'Click to deactivate' : 'Click to activate';
            const badge = document.getElementById('status-badge-' + id);
            badge.textContent = isActive ? 'Active' : 'Draft';
            badge.className = 'badge ' + (isActive ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary');
            badge.style.fontSize = '0.65rem';
        }
    });
}

function deleteRule(id) {
    Swal.fire({
        title: 'Delete Rule?',
        text: 'This action cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e74c3c',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Yes, delete it!'
    }).then(result => {
        if (result.isConfirmed) {
            fetch(`/formula-rules/${id}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' }
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const card = document.getElementById('rule-card-' + id);
                    card.style.transition = 'opacity 0.3s, transform 0.3s';
                    card.style.opacity = '0';
                    card.style.transform = 'translateX(20px)';
                    setTimeout(() => card.remove(), 300);
                    Swal.fire({ title: 'Deleted!', icon: 'success', timer: 1500, showConfirmButton: false });
                }
            });
        }
    });
}
</script>
@endpush
