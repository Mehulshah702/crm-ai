@extends('admin.layouts.admin')

@section('title', 'Automation Overview')

@push('css')
<style>
/* ================================================
   AUTOMATION OVERVIEW PAGE
================================================ */
.automation-overview-page {
    display: flex;
    flex-direction: column;
    height: calc(100vh - 70px);
    overflow: hidden;
}

/* ================================================
   KANBAN BOARD
================================================ */
.kanban-board-scroll {
    display: flex;
    flex-wrap: nowrap;
    overflow-x: auto;
    gap: 1.2rem;
    padding: 0.5rem 0 0.5rem;
    height: 100%;
    scrollbar-width: thin;
    scrollbar-color: rgba(100,100,200,0.25) transparent;
    cursor: grab;
    user-select: none;
}
.kanban-board-scroll:active { cursor: grabbing; }
.kanban-board-scroll::-webkit-scrollbar { height: 6px; }
.kanban-board-scroll::-webkit-scrollbar-thumb { background: rgba(100,100,220,0.18); border-radius: 10px; }

.kanban-col { min-width: 300px; width: 300px; flex-shrink: 0; height: 100%; }

.kanban-card {
    background: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 14px;
    height: 100%;
    display: flex; flex-direction: column; overflow: hidden;
}
.kanban-card-header {
    display: flex; align-items: center; justify-content: space-between;
    padding: 0.8rem 1rem;
    border-bottom: 1px solid var(--bs-border-color);
    gap: 0.5rem;
}
.kanban-col-title {
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--bs-body-color);
    margin: 0;
    flex: 1;
    min-width: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Automation count badge on each column header */
.automation-count-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    background: rgba(245,166,35,0.12);
    border: 1px solid rgba(245,166,35,0.28);
    color: rgba(213,138,10,0.95);
    border-radius: 20px;
    padding: 0.18rem 0.6rem;
    font-size: 0.7rem;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
}
.automation-count-badge i { font-size: 0.65rem; }
.automation-count-badge.has-automations {
    background: rgba(var(--bs-primary-rgb),0.1);
    border-color: rgba(var(--bs-primary-rgb),0.25);
    color: var(--bs-primary);
}

/* ── Add Automation square dots button ── */
.ao-add-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px; height: 28px;
    border-radius: 8px;
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    background: var(--bs-body-bg);
    font-size: 0.65rem;
    cursor: pointer;
    transition: background 0.18s, border-color 0.18s, color 0.18s;
    flex-shrink: 0;
    line-height: 1;
    padding: 0;
    letter-spacing: 1px;
}
.ao-add-btn:hover {
    background: rgba(var(--bs-primary-rgb),0.1);
    border-color: rgba(var(--bs-primary-rgb),0.4);
    color: var(--bs-primary);
}

/* ── Add Automation popup dropdown ── */
.ao-add-popup {
    position: fixed;
    z-index: 1055;
    background: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 10px;
    box-shadow: 0 8px 24px rgba(0,0,0,0.12);
    min-width: 180px;
    padding: 0.3rem 0;
    display: none;
}
.ao-add-popup.show { display: block; }
.ao-add-popup-item {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    padding: 0.55rem 1rem;
    font-size: 0.82rem;
    font-weight: 500;
    color: var(--bs-body-color);
    cursor: pointer;
    transition: background 0.15s;
    border: none;
    background: transparent;
    width: 100%;
    text-align: left;
}
.ao-add-popup-item:hover { background: var(--bs-tertiary-bg); }
.ao-add-popup-item .ao-popup-icon {
    width: 28px; height: 28px;
    border-radius: 7px;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.85rem;
    flex-shrink: 0;
}
.ao-add-popup-item.call .ao-popup-icon  { background: rgba(13,110,253,0.1);  color: #0d6efd; }
.ao-add-popup-item.wa   .ao-popup-icon  { background: rgba(37,211,102,0.12); color: #25d366; }

/* Automation Steps (Stage Settings Modal) */
.automation-step {
    position: relative;
    padding: 1.25rem;
    background: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 12px;
    margin-bottom: 1rem;
    border-left: 4px solid var(--bs-primary);
    transition: transform 0.2s, box-shadow 0.2s;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}
.automation-step.is-whatsapp { border-left-color: #28a745; }
.automation-step:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
.automation-step-badge {
    position: absolute; left: -12px; top: -10px;
    width: 26px; height: 26px;
    background: var(--bs-primary); color: #fff;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 12px; font-weight: 700;
    box-shadow: 0 2px 4px rgba(var(--bs-primary-rgb),0.3);
}
.btn-remove-step {
    position: absolute; top: 10px; right: 10px;
    width: 20px; height: 20px;
    background: #ef4444; border-radius: 4px; border: none;
    cursor: pointer; display: flex; align-items: center; justify-content: center; padding: 0;
}
.automation-step label { font-size: 0.75rem; color: #64748b; margin-bottom: 0.25rem; }

.kanban-col-body {
    flex: 1;
    padding: 0.9rem 1rem;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    overflow-y: auto;
    scrollbar-width: thin;
    scrollbar-color: rgba(100,100,200,0.15) transparent;
}

.kanban-col-body::-webkit-scrollbar {
    width: 4px;
}

.kanban-col-body::-webkit-scrollbar-thumb {
    background: rgba(100,100,220,0.18);
    border-radius: 10px;
}

/* ── Automation step card inside the column ── */
.ao-step-card {
    background: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 10px;
    padding: 0.7rem 0.85rem;
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    transition: background 0.18s, border-color 0.18s;
}
.ao-step-card:hover {
    background: rgba(var(--bs-primary-rgb),0.04);
    border-color: rgba(var(--bs-primary-rgb),0.18);
}
.ao-step-num {
    width: 22px; height: 22px;
    border-radius: 50%;
    background: rgba(var(--bs-primary-rgb),0.12);
    color: var(--bs-primary);
    display: flex; align-items: center; justify-content: center;
    font-size: 0.65rem; font-weight: 700;
    flex-shrink: 0;
    margin-top: 1px;
}
.ao-step-body { flex: 1; min-width: 0; }
.ao-step-type {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--bs-body-color);
    margin-bottom: 0.1rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ao-step-meta {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
    margin-top: 0.15rem;
}
.ao-step-delay {
    font-size: 0.68rem;
    color: var(--bs-secondary-color);
}
.ao-step-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    font-size: 0.62rem;
    font-weight: 600;
    padding: 0.1rem 0.45rem;
    border-radius: 20px;
}
.ao-step-badge.call    { background: rgba(13,110,253,0.1);  color: #0d6efd; }
.ao-step-badge.whatsapp { background: rgba(37,211,102,0.12); color: #198754; }
.ao-step-card-actions {
    display: flex;
    gap: 0.3rem;
    margin-left: auto;
    flex-shrink: 0;
}
.ao-step-action-btn {
    width: 20px; height: 20px;
    border-radius: 4px;
    border: 1px solid var(--bs-border-color);
    background: transparent;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.6rem;
    color: var(--bs-secondary-color);
    cursor: pointer;
    transition: background 0.15s, color 0.15s;
    padding: 0; line-height: 1;
}
.ao-step-action-btn:hover { background: rgba(var(--bs-primary-rgb),0.1); color: var(--bs-primary); }
.ao-step-action-btn.danger:hover { background: rgba(220,53,69,0.1); color: #dc3545; border-color: rgba(220,53,69,0.3); }

/* ── Automation type shortcut cards (empty state) ── */
.ao-type-cards {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    width: 100%;
}
.ao-type-card {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    background: var(--bs-body-bg);
    border: 1.5px dashed var(--bs-border-color);
    border-radius: 10px;
    padding: 0.65rem 0.85rem;
    cursor: pointer;
    transition: background 0.18s, border-color 0.18s;
    text-decoration: none;
}
.ao-type-card:hover { border-style: solid; text-decoration: none; }
.ao-type-card.call:hover     { background: rgba(13,110,253,0.05);  border-color: rgba(13,110,253,0.35); }
.ao-type-card.whatsapp:hover { background: rgba(37,211,102,0.05); border-color: rgba(37,211,102,0.4); }
.ao-type-card.formula:hover  { background: rgba(245,166,35,0.05); border-color: rgba(245,166,35,0.4); }
.ao-type-icon {
    width: 34px; height: 34px;
    border-radius: 8px;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.95rem;
    flex-shrink: 0;
}
.ao-type-icon.call     { background: rgba(13,110,253,0.1);  color: #0d6efd; }
.ao-type-icon.whatsapp { background: rgba(37,211,102,0.12); color: #25d366; }
.ao-type-icon.formula  { background: rgba(245,166,35,0.12); color: #b36a00; }
.ao-type-label { flex: 1; min-width: 0; }
.ao-type-label strong {
    display: block;
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--bs-body-color);
    line-height: 1.2;
}
.ao-type-label span {
    font-size: 0.66rem;
    color: var(--bs-secondary-color);
    display: block;
    margin-top: 1px;
}
.ao-type-card .ao-type-arrow { font-size: 0.6rem; color: var(--bs-secondary-color); opacity: 0.5; }
.ao-hint-text {
    font-size: 0.68rem;
    color: var(--bs-secondary-color);
    text-align: center;
    opacity: 0.6;
    margin-bottom: 0.25rem;
}

/* Empty state inside column */
.ao-empty-col {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    flex: 1;
    padding: 1.5rem 0.5rem;
    text-align: center;
    opacity: 0.45;
}
.ao-empty-col i { font-size: 1.6rem; color: rgba(140,110,255,0.35); margin-bottom: 0.4rem; }
.ao-empty-col p { font-size: 0.72rem; color: var(--bs-secondary-color); margin: 0; }

/* ── Page-level empty state ── */
.ao-page-empty {
    display: flex; flex-direction: column;
    align-items: center; justify-content: center;
    width: 100%; padding: 5rem 1rem; text-align: center;
}
.ao-page-empty i { font-size: 3rem; color: rgba(140,110,255,0.2); margin-bottom: 1rem; }

/* ── Pipeline switcher tabs ── */
.ao-pipeline-tabs { display: flex; align-items: center; gap: 0.3rem; flex-wrap: wrap; }
.ao-pipeline-tab {
    display: inline-flex; align-items: center; gap: 0.3rem;
    padding: 0.28rem 0.75rem; border-radius: 20px;
    font-size: 0.78rem; font-weight: 600;
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    background: var(--bs-tertiary-bg);
    cursor: pointer; text-decoration: none;
    transition: background 0.18s, color 0.18s, border-color 0.18s;
}
.ao-pipeline-tab:hover { background: rgba(var(--bs-primary-rgb),0.08); color: var(--bs-primary); border-color: rgba(var(--bs-primary-rgb),0.2); }
.ao-pipeline-tab.active { background: rgba(var(--bs-primary-rgb),0.12); color: var(--bs-primary); border-color: rgba(var(--bs-primary-rgb),0.28); }

/* ── Summary stat bar ── */
.ao-stat-bar { display: flex; align-items: center; gap: 1.2rem; font-size: 0.78rem; color: var(--bs-secondary-color); }
.ao-stat-item strong { color: var(--bs-body-color); font-weight: 700; }

.ao-add-step-btn {
    display: flex; align-items: center; justify-content: center; gap: 0.35rem;
    width: 100%; padding: 0.4rem;
    border-radius: 8px; border: 1.5px dashed rgba(var(--bs-primary-rgb),0.3);
    background: transparent; color: rgba(var(--bs-primary-rgb),0.7);
    font-size: 0.72rem; font-weight: 600;
    cursor: pointer; transition: background 0.18s, border-color 0.18s;
}
.ao-add-step-btn:hover { background: rgba(var(--bs-primary-rgb),0.06); border-color: rgba(var(--bs-primary-rgb),0.5); }

/* ── Grouped followup card (all steps inside one card) ── */
.ao-group-card {
    background: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 10px;
    overflow: hidden;
}
.ao-group-header {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.6rem 0.75rem;
    border-bottom: 1px solid var(--bs-border-color);
    background: var(--bs-body-bg);
}
.ao-group-body {
    display: flex;
    flex-direction: column;
}
.ao-inline-step {
    display: flex;
    align-items: flex-start;
    gap: 0.55rem;
    padding: 0.5rem 0.75rem;
    border-bottom: 1px solid var(--bs-border-color);
    transition: background 0.15s;
}
.ao-inline-step:last-child { border-bottom: none; }
.ao-inline-step:hover { background: rgba(var(--bs-primary-rgb),0.03); }
/* reuse .ao-step-num, .ao-step-body, .ao-step-type, .ao-step-meta from above */

/* legacy block header kept for badge/name/edit reuse */
.ao-block-header {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.4rem 0.1rem 0.25rem;
    border-bottom: 1px dashed var(--bs-border-color);
    margin-bottom: 0.1rem;
}
.ao-block-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.75rem;
    font-weight: 700;
    padding: 0.25rem 0.75rem;
    border-radius: 20px;
    white-space: nowrap;
    flex-shrink: 0;
}
.ao-block-badge.call     { background: rgba(13,110,253,0.1);  color: #0d6efd; }
.ao-block-badge.whatsapp { background: rgba(37,211,102,0.12); color: #198754; }
.ao-block-badge.formula  { background: rgba(245,166,35,0.12); color: #b36a00; }
.ao-block-name {
    flex: 1;
    font-size: 0.8rem;
    color: var(--bs-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    min-width: 0;
}
.ao-block-edit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px; height: 26px;
    border-radius: 6px;
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    font-size: 0.75rem;
    flex-shrink: 0;
    transition: background 0.15s, color 0.15s;
    text-decoration: none;
    background: transparent;
}
.ao-block-edit:hover { background: rgba(var(--bs-primary-rgb),0.1); color: var(--bs-primary); border-color: rgba(var(--bs-primary-rgb),0.3); }
.ao-block-delete {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px; height: 26px;
    border-radius: 6px;
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    font-size: 0.75rem;
    flex-shrink: 0;
    transition: background 0.15s, color 0.15s, border-color 0.15s;
    text-decoration: none;
    background: transparent;
    cursor: pointer;
    padding: 0;
    line-height: 1;
}
.ao-block-delete:hover { background: rgba(220,53,69,0.1); color: #dc3545; border-color: rgba(220,53,69,0.3); }

/* Better card accent borders */
.ao-group-card.ao-card-call   { border-left: 3px solid rgba(13,110,253,0.45); }
.ao-group-card.ao-card-whatsapp { border-left: 3px solid rgba(37,211,102,0.55); }
.ao-group-card.ao-card-formula  { border-left: 3px solid rgba(245,166,35,0.55); }

/* Card footer with step count */
.ao-group-footer {
    padding: 0.3rem 0.75rem;
    border-top: 1px solid var(--bs-border-color);
    display: flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.65rem;
    color: var(--bs-secondary-color);
    background: var(--bs-tertiary-bg);
}
.ao-group-footer i { font-size: 0.6rem; }
.ao-default-pill {
    font-size: 0.6rem;
    font-weight: 700;
    padding: 0.1rem 0.4rem;
    border-radius: 20px;
    background: rgba(var(--bs-primary-rgb),0.1);
    color: var(--bs-primary);
    border: 1px solid rgba(var(--bs-primary-rgb),0.2);
    white-space: nowrap;
    flex-shrink: 0;
}
.ao-step-priority {
    font-size: 0.6rem;
    color: var(--bs-secondary-color);
    background: var(--bs-tertiary-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 4px;
    padding: 0.05rem 0.3rem;
    white-space: nowrap;
}
</style>
@endpush

@section('content')

<div class="automation-overview-page">

    {{-- Page Head --}}
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between mb-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">Automation Overview</li>
            </ol>
        </nav>

        <div class="d-flex align-items-center gap-3 flex-wrap">
            @if($pipelines->count() > 1)
            <div class="ao-pipeline-tabs">
                @foreach($pipelines as $p)
                @php $isActivePipeline = $pipeline && $pipeline->id === $p->id; @endphp
                <a class="ao-pipeline-tab {{ $isActivePipeline ? 'active' : '' }}"
                   href="{{ route('admin.automation-overview.index', ['pipeline_id' => $p->id]) }}">
                    <i class="fi fi-rr-list"></i> {{ $p->name }}
                </a>
                @endforeach
            </div>
            @endif

            @if($pipeline)
            @php
                $totalStages = $pipeline->stages->count();
                // The same count each column's badge shows: its two ladders plus its active Submission Rules.
                $totalAutomations = $pipeline->stages->sum(fn ($s) => ($s->followupSetting?->callTemplate ? 1 : 0)
                    + ($s->followupSetting?->whatsappTemplate ? 1 : 0)
                    + $s->formulaRules->count());
            @endphp
            <div class="ao-stat-bar">
                <span class="ao-stat-item"><strong>{{ $totalStages }}</strong> Stages</span>
                <span class="ao-stat-item"><strong>{{ $totalAutomations }}</strong> Active Automations</span>
            </div>
            @endif
        </div>
    </div>

    {{-- ======== KANBAN BOARD ======== --}}
    <div id="aoKanbanView" style="flex:1;overflow:hidden;">
        <div class="kanban-board-scroll" id="aoKanbanBoard">

            @if($pipeline && $pipeline->stages->count() > 0)
                @foreach($pipeline->stages as $stage)
                @php
                    $stageSetting    = $stage->followupSetting;
                    $stageCallTpl    = $stageSetting?->callTemplate;
                    $stageWaTpl      = $stageSetting?->whatsappTemplate;
                    $stageFormulae   = $stage->formulaRules;
                    $callIsDefault   = $stageCallTpl?->is_default ?? false;
                    $waIsDefault     = $stageWaTpl?->is_default   ?? false;
                    $automationCount = (($stageCallTpl ? 1 : 0) + ($stageWaTpl ? 1 : 0) + $stageFormulae->count());
                @endphp
                <div class="kanban-col">
                    <div class="kanban-card shadow-sm">

                        {{-- Column Header --}}
                        <div class="kanban-card-header">
                            <h6 class="kanban-col-title">{{ $stage->name }}</h6>
                            <span class="automation-count-badge {{ $automationCount > 0 ? 'has-automations' : '' }}">
                                <i class="fi fi-rr-bolt"></i>
                                {{ $automationCount }} Automation{{ $automationCount !== 1 ? 's' : '' }}
                            </span>
                            <button class="ao-add-btn"
                                    data-stage-id="{{ $stage->id }}"
                                    data-stage-name="{{ $stage->name }}"
                                    title="Add Automation">
                                <i class="fi fi-rr-menu-dots"></i>
                            </button>
                        </div>

                        {{-- Column Body --}}
                        @php
                            $callTemplate = $stageCallTpl;
                            $waTemplate   = $stageWaTpl;
                            $formulaRules = $stageFormulae;
                            $hasCall      = $callTemplate !== null;
                            $hasWa        = $waTemplate   !== null;
                            $hasFormula   = $formulaRules->count() > 0;
                            $hasAny       = $hasCall || $hasWa || $hasFormula;
                        @endphp
                        <div class="kanban-col-body">
                            @if($hasAny)

                                {{-- ── Call Follow-up card ── --}}
                                @if($hasCall)
                                <div class="ao-group-card ao-card-call">
                                    <div class="ao-group-header">
                                        <span class="ao-block-badge call">
                                            <i class="fi fi-rr-phone-call"></i> Call
                                        </span>
                                        @if($callIsDefault)
                                            <span class="ao-default-pill">Default</span>
                                        @endif
                                        <span class="ao-block-name">{{ $callTemplate->name }}</span>
                                        <a href="#collapseCall{{ $stage->id }}_{{ $callTemplate->id }}" class="ao-block-edit" data-bs-toggle="collapse" title="Toggle Steps" aria-expanded="false">
                                            <i class="fi fi-rr-angle-down"></i>
                                        </a>
                                        @if (config('features.call_followup_pages'))
                                        <a href="{{ route('admin.followup.setup.edit', $callTemplate->id) }}"
                                           class="ao-block-edit ms-1" title="Edit">
                                            <i class="fi fi-rr-pencil"></i>
                                        </a>
                                        @endif
                                        <button class="ao-block-delete ms-1"
                                                title="Remove followup"
                                                data-delete-type="call"
                                                data-stage-id="{{ $stage->id }}"
                                                data-stage-name="{{ $stage->name }}">
                                            <i class="fi fi-rr-trash"></i>
                                        </button>
                                    </div>
                                    <div class="collapse" id="collapseCall{{ $stage->id }}_{{ $callTemplate->id }}">
                                        <div class="ao-group-body">
                                            @foreach($callTemplate->items->sortBy('day_offset') as $idx => $item)
                                            <div class="ao-inline-step">
                                                <div class="ao-step-num">{{ $idx + 1 }}</div>
                                                <div class="ao-step-body">
                                                    <div class="ao-step-type">{{ $item->title }}</div>
                                                    <div class="ao-step-meta">
                                                        <span class="ao-step-delay">
                                                            <i class="fi fi-rr-clock-three"></i> Day {{ $item->day_offset }}
                                                        </span>
                                                        @if($item->priority)
                                                        <span class="ao-step-priority">{{ ucfirst(str_replace('_', ' ', $item->priority)) }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                            @endforeach
                                        </div>
                                    </div>
                                    <div class="ao-group-footer">
                                        <i class="fi fi-rr-list"></i>
                                        {{ $callTemplate->items->count() }} step{{ $callTemplate->items->count() !== 1 ? 's' : '' }}
                                    </div>
                                </div>
                                @endif

                                {{-- ── WhatsApp Follow-up card ── --}}
                                @if($hasWa)
                                <div class="ao-group-card ao-card-whatsapp">
                                    <div class="ao-group-header">
                                        <span class="ao-block-badge whatsapp">
                                            <i class="fa-brands fa-whatsapp"></i> WhatsApp
                                        </span>
                                        @if($waIsDefault)
                                            <span class="ao-default-pill">Default</span>
                                        @endif
                                        <span class="ao-block-name">{{ $waTemplate->name }}</span>
                                        <a href="#collapseWa{{ $stage->id }}_{{ $waTemplate->id }}" class="ao-block-edit" data-bs-toggle="collapse" title="Toggle Steps" aria-expanded="false">
                                            <i class="fi fi-rr-angle-down"></i>
                                        </a>
                                        <a href="{{ route('admin.whatsapp.followup.setup.edit', $waTemplate->id) }}"
                                           class="ao-block-edit ms-1" title="Edit">
                                            <i class="fi fi-rr-pencil"></i>
                                        </a>
                                        <button class="ao-block-delete ms-1"
                                                title="Remove followup"
                                                data-delete-type="whatsapp"
                                                data-stage-id="{{ $stage->id }}"
                                                data-stage-name="{{ $stage->name }}">
                                            <i class="fi fi-rr-trash"></i>
                                        </button>
                                    </div>
                                    <div class="collapse" id="collapseWa{{ $stage->id }}_{{ $waTemplate->id }}">
                                        <div class="ao-group-body">
                                            @foreach($waTemplate->items->sortBy('day_offset') as $idx => $item)
                                            <div class="ao-inline-step">
                                                <div class="ao-step-num">{{ $idx + 1 }}</div>
                                                <div class="ao-step-body">
                                                    <div class="ao-step-type">{{ $item->title }}</div>
                                                    <div class="ao-step-meta">
                                                        <span class="ao-step-delay">
                                                            <i class="fi fi-rr-clock-three"></i> Day {{ $item->day_offset }}
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                            @endforeach
                                        </div>
                                    </div>
                                    <div class="ao-group-footer">
                                        <i class="fi fi-rr-list"></i>
                                        {{ $waTemplate->items->count() }} step{{ $waTemplate->items->count() !== 1 ? 's' : '' }}
                                    </div>
                                </div>
                                @endif

                                {{-- ── Formula Rules card ── --}}
                                @if($hasFormula)
                                    @foreach($formulaRules as $rule)
                                    @php
                                        $ruleActions = [];
                                        if ($rule->action_true_pipeline_id) {
                                            $ruleActions[] = [
                                                'icon'  => 'fi fi-rr-recycle',
                                                'label' => 'Move to ' . ($rule->actionTruePipeline->name ?? '?') . ' / ' . ($rule->actionTrueStage->name ?? '?'),
                                            ];
                                        }
                                        if ($rule->action_true_label_id) {
                                            $ruleActions[] = [
                                                'icon'  => 'fi fi-rr-tags',
                                                'label' => 'Label: ' . ($rule->actionTrueLabel->name ?? '?'),
                                            ];
                                        }
                                        if ($rule->action_true_user_id) {
                                            $ruleActions[] = [
                                                'icon'  => 'fi fi-rr-user',
                                                'label' => 'Assign: ' . ($rule->actionTrueUser->name ?? '?'),
                                            ];
                                        }
                                        if ($rule->action_true_priority) {
                                            $ruleActions[] = [
                                                'icon'  => 'fi fi-rr-flag',
                                                'label' => 'Priority: ' . ucfirst(str_replace('_', ' ', $rule->action_true_priority)),
                                            ];
                                        }
                                        if ($rule->action_true_priority_shift) {
                                            $ruleActions[] = [
                                                'icon'  => 'fi fi-rr-arrows-repeat',
                                                'label' => 'Priority Shift: ' . ucfirst($rule->action_true_priority_shift),
                                            ];
                                        }
                                        if ($rule->action_true_email_marketing_template_id) {
                                            $ruleActions[] = [
                                                'icon'  => 'fi fi-rr-envelope',
                                                'label' => 'Email: ' . ($rule->actionTrueEmailTemplate->name ?? '?'),
                                            ];
                                        }
                                    @endphp
                                    <div class="ao-group-card ao-card-formula">
                                        <div class="ao-group-header">
                                            <span class="ao-block-badge formula">
                                                <i class="fi fi-rr-bolt"></i> Formula Rule
                                            </span>
                                            <span class="ao-block-name">{{ $rule->name ?: 'Untitled Rule' }}</span>
                                            <a href="#collapseFormula{{ $stage->id }}_{{ $rule->id }}" class="ao-block-edit" data-bs-toggle="collapse" title="Toggle Details" aria-expanded="false">
                                                <i class="fi fi-rr-angle-down"></i>
                                            </a>
                                            <a href="{{ route('admin.formula-rules.edit', $rule->id) }}"
                                               class="ao-block-edit ms-1" title="Edit">
                                                <i class="fi fi-rr-pencil"></i>
                                            </a>
                                            <button class="ao-block-delete ms-1"
                                                    title="Delete formula rule"
                                                    data-delete-type="formula"
                                                    data-formula-id="{{ $rule->id }}"
                                                    data-formula-name="{{ $rule->name }}">
                                                <i class="fi fi-rr-trash"></i>
                                            </button>
                                        </div>
                                        <div class="collapse" id="collapseFormula{{ $stage->id }}_{{ $rule->id }}">
                                            <div class="ao-group-body">
                                                <div class="ao-inline-step">
                                                    <div class="ao-step-num"><i class="fi fi-rr-equals" style="font-size:0.6rem;"></i></div>
                                                    <div class="ao-step-body">
                                                        <div class="ao-step-type" style="font-size:0.7rem;">
                                                            "{{ $rule->condition_followup_type }}" × {{ $rule->condition_count }}
                                                        </div>
                                                        <div class="ao-step-meta">
                                                            @if(!empty($ruleActions))
                                                                @foreach($ruleActions as $act)
                                                                <span class="ao-step-delay">
                                                                    <i class="{{ $act['icon'] }}"></i> {{ $act['label'] }}
                                                                </span>
                                                                @endforeach
                                                            @else
                                                                <span class="ao-step-delay">
                                                                    <i class="fi fi-rr-info"></i> No actions configured
                                                                </span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="ao-group-footer">
                                            @if(!empty($ruleActions))
                                                <i class="{{ $ruleActions[0]['icon'] }}"></i>
                                                <span class="text-truncate">
                                                    {{ $ruleActions[0]['label'] }}@if(count($ruleActions) > 1) <span class="ms-1">+{{ count($ruleActions) - 1 }} more</span>@endif
                                                </span>
                                            @else
                                                <i class="fi fi-rr-info"></i>
                                                No actions configured
                                            @endif
                                        </div>
                                    </div>
                                    @endforeach
                                @endif

                            @else
                                {{-- Empty state: show type shortcut cards --}}
                                <p class="ao-hint-text mb-1">Choose automation type to set up</p>
                                <div class="ao-type-cards">
                                    <button class="ao-type-card call">
                                        <div class="ao-type-icon call">
                                            <i class="fi fi-rr-phone-call"></i>
                                        </div>
                                        <div class="ao-type-label">
                                            <strong>Call Follow-up</strong>
                                            <span>Schedule call reminders for this stage</span>
                                        </div>
                                        <i class="fi fi-rr-angle-right ao-type-arrow"></i>
                                    </button>

                                    <button class="ao-type-card whatsapp">
                                        <div class="ao-type-icon whatsapp">
                                            <i class="fa-brands fa-whatsapp"></i>
                                        </div>
                                        <div class="ao-type-label">
                                            <strong>WhatsApp Follow-up</strong>
                                            <span>Send automated WhatsApp messages</span>
                                        </div>
                                        <i class="fi fi-rr-angle-right ao-type-arrow"></i>
                                    </button>

                                    <a href="{{ route('admin.formula-rules.create', ['pipeline_id' => $pipeline->id, 'stage_id' => $stage->id]) }}" class="ao-type-card formula">
                                        <div class="ao-type-icon formula">
                                            <i class="fi fi-rr-bolt"></i>
                                        </div>
                                        <div class="ao-type-label">
                                            <strong>Formula Rule</strong>
                                            <span>Move lead based on report count</span>
                                        </div>
                                        <i class="fi fi-rr-angle-right ao-type-arrow"></i>
                                    </a>
                                </div>
                            @endif
                        </div>

                    </div>
                </div>
                @endforeach
            @else
                <div class="ao-page-empty">
                    <i class="fi fi-rr-bolt"></i>
                    <h5 style="color:var(--bs-secondary-color);font-weight:500;">
                        {{ $pipeline ? 'No stages found in this pipeline.' : 'No pipeline available.' }}
                    </h5>
                    <p style="color:var(--bs-secondary-color);font-size:0.85rem;opacity:0.6;">
                        {{ $pipeline ? 'Add stages from the Pipeline page to configure automations.' : 'Create a pipeline first.' }}
                    </p>
                    @can('pipeline.view')
                    <a href="{{ route('admin.pipelines.index') }}" class="btn btn-primary btn-sm mt-2">
                        <i class="fi fi-rr-arrow-left me-1"></i> Go to Pipeline
                    </a>
                    @endcan
                </div>
            @endif

        </div>
    </div>

</div>
{{-- end automation-overview-page --}}

{{-- ── Add Automation Popup ── --}}
<div id="aoAddPopup" class="ao-add-popup">
    <button class="ao-add-popup-item call" data-type="call">
        <span class="ao-popup-icon"><i class="fi fi-rr-phone-call"></i></span>
        Call Followup
    </button>
    <button class="ao-add-popup-item wa" data-type="whatsapp">
        <span class="ao-popup-icon"><i class="fa-brands fa-whatsapp"></i></span>
        WhatsApp Followup
    </button>
</div>

{{-- Cloned into each follow-up step's "Insert:" row by the step builder below. --}}
<template id="productVariableTemplate">@include('admin.partials.product_variable_select')</template>

{{-- ── Stage Settings Modal (same as pipeline page) ── --}}
<div class="modal fade" id="aoStageSettingsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-3">
                <h5 class="modal-title" id="aoStageModalTitle">Stage Settings: <span id="aoSettingStageName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="aoStageSettingsForm">
                    <input type="hidden" id="aoSettingStageId">

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="aoLeadLimit" class="form-label">Lead Limit</label>
                            <input type="number" class="form-control" id="aoLeadLimit" value="50" placeholder="Enter lead limit">
                            <div id="ao-error-lead_limit" class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="aoFollowupType" class="form-label">Followup Type</label>
                            <select class="form-select" id="aoFollowupType" disabled>
                                <option value="">Select Followup Type</option>
                                <option value="call">Call Followup</option>
                                <option value="whatsapp">WhatsApp Followup</option>
                            </select>
                            <div id="ao-error-followup_type" class="invalid-feedback"></div>
                        </div>
                    </div>

                    <div class="mb-3 d-flex align-items-center gap-3">
                        <div class="form-check form-switch custom-switch-primary">
                            <input class="form-check-input" type="checkbox" id="aoUseDefaultTemplate" checked>
                            <label class="form-check-label fw-bold" for="aoUseDefaultTemplate">Use Default Template</label>
                        </div>
                    </div>

                    <div class="mb-3" id="aoTemplateSelectionGroup">
                        <label for="aoFollowupTemplate" class="form-label">Templates</label>
                        <select class="form-select" id="aoFollowupTemplate">
                            <option value="">Select a template</option>
                            @foreach ($callTemplates as $template)
                                <option class="ao-call-tmpl-opt" value="call_{{ $template->id }}">{{ $template->name }}</option>
                            @endforeach
                            @foreach ($whatsappTemplates as $template)
                                <option class="ao-whatsapp-tmpl-opt" value="whatsapp_{{ $template->id }}">{{ $template->name }}</option>
                            @endforeach
                        </select>
                        <div id="ao-error-template_id" class="invalid-feedback"></div>
                    </div>

                    <div id="aoCustomTemplateGroup" style="display:none;">
                        <div class="mb-3">
                            <label for="aoCustomTemplateName" class="form-label">Followup Template Name</label>
                            <input type="text" class="form-control" id="aoCustomTemplateName" placeholder="Enter template name">
                            <div id="ao-error-custom_template_name" class="invalid-feedback"></div>
                        </div>
                        <div id="aoAdditionalSettingsFields">
                            <div class="alert alert-info py-2 px-3 mb-3" style="font-size:0.78rem;">
                                <i class="fi fi-rr-info me-2"></i>
                                Existing steps are read-only to maintain template consistency. To modify follow-ups, please clear all steps and create new ones.
                            </div>
                            <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                                <h6 class="mb-0">Follow-up Steps</h6>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-sm btn-subtle-danger" id="aoBtnClearAllSteps" style="display:none;">
                                        <i class="fi fi-rr-trash me-1"></i> Clear All Steps
                                    </button>
                                    <button type="button" class="btn btn-sm btn-subtle-primary" id="aoBtnAddStep">
                                        <i class="fi fi-rr-plus me-1"></i> Add Step
                                    </button>
                                </div>
                            </div>
                            <div id="aoAutomationStepsContainer"></div>
                            <div id="ao-error-steps" class="invalid-feedback d-block mb-3"></div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary ms-2" id="aoSaveStageSettingsBtn">Save Settings</button>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
$(function () {
    if (window.setAppSettings) {
        window.setAppSettings({ appSidebar: 'full' });
    }

    /* ── Kanban drag-to-scroll ── */
    var board = document.getElementById('aoKanbanBoard');
    if (board) {
        var isDown = false, startX, scrollLeft;
        board.addEventListener('mousedown', function (e) {
            if (e.target.closest('button') || e.target.closest('a')) return;
            isDown = true;
            startX = e.pageX - board.offsetLeft;
            scrollLeft = board.scrollLeft;
            board.style.cursor = 'grabbing';
        });
        board.addEventListener('mouseleave', function () { isDown = false; board.style.cursor = 'grab'; });
        board.addEventListener('mouseup',    function () { isDown = false; board.style.cursor = 'grab'; });
        board.addEventListener('mousemove',  function (e) {
            if (!isDown) return;
            e.preventDefault();
            board.scrollLeft = scrollLeft - (e.pageX - board.offsetLeft - startX) * 1.5;
        });
    }

    /* ── Add Automation dot-button popup ── */
    var $popup = $('#aoAddPopup');
    var $activeBtn = null;

    $(document).on('click', '.ao-add-btn', function (e) {
        e.stopPropagation();
        var $btn = $(this);
        if ($activeBtn && $activeBtn[0] === $btn[0] && $popup.hasClass('show')) {
            $popup.removeClass('show');
            $activeBtn = null;
            return;
        }
        $activeBtn = $btn;
        $popup.data('stage-id', $btn.data('stage-id'));
        $popup.data('stage-name', $btn.data('stage-name'));
        var rect = $btn[0].getBoundingClientRect();
        $popup.css({ top: rect.bottom + 4, left: rect.left });
        $popup.addClass('show');
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('#aoAddPopup').length) {
            $popup.removeClass('show');
            $activeBtn = null;
        }
    });

    /* ── Popup item click → open modal ── */
    $(document).on('click', '.ao-add-popup-item', function () {
        var type      = $(this).data('type');
        var stageId   = $popup.data('stage-id');
        var stageName = $popup.data('stage-name');
        $popup.removeClass('show');
        $activeBtn = null;
        openAoStageSettings(stageId, stageName, type);
    });

    /* ── Stage Settings Modal ── */
    const aoPriorities = @json($priorities ?? []);

    const aoFollowupVariables = [
        { key: 'name', label: 'Contact Name' },
        { key: 'business_name', label: 'Business Name' },
        { key: 'phone', label: 'Phone' },
        { key: 'email', label: 'Email' },
    ];

    // Steps are built in JS, so the product picker is stamped out from a hidden
    // template rendered once with the admin's products.
    function aoProductVariableSelectHtml() {
        var tpl = document.getElementById('productVariableTemplate');
        return tpl ? tpl.innerHTML : '';
    }

    $(document).on('click', '.ao-insert-variable', function (e) {
        e.preventDefault();
        var variable = $(this).data('variable');
        var textarea = $(this).closest('.automation-step').find('.step-description').get(0);
        if (!textarea) return;
        var start = textarea.selectionStart !== undefined ? textarea.selectionStart : textarea.value.length;
        var end = textarea.selectionEnd !== undefined ? textarea.selectionEnd : textarea.value.length;
        var value = textarea.value;
        textarea.value = value.slice(0, start) + variable + value.slice(end);
        var cursor = start + variable.length;
        textarea.focus();
        textarea.setSelectionRange(cursor, cursor);
    });

    function createAoAutomationStep(number, data, type, isReadOnly) {
        data = data || {};
        type = type || 'call';
        isReadOnly = isReadOnly || false;
        var title       = data.title || '';
        var description = data.description || '';
        var dayOffset   = data.day_offset !== undefined ? data.day_offset : '';
        var priority    = data.priority || 'medium';
        var link        = data.link || '';
        var aiNotes     = String(data.ai_notes || '').replace(/&/g, '&amp;').replace(/</g, '&lt;');

        var priorityOptions = '';
        $.each(aoPriorities, function (value, label) {
            priorityOptions += '<option value="' + value + '"' + (priority === value ? ' selected' : '') + '>' + label + '</option>';
        });

        var ro = isReadOnly ? 'readonly' : '';
        var dis = isReadOnly ? 'disabled' : '';
        var removeBtn = !isReadOnly ? '<button type="button" class="btn-remove-step"><i class="fi fi-rr-trash text-white" style="font-size:10px;"></i></button>' : '';

        var waLink = type === 'whatsapp' ? `
            <div class="row g-2 mb-2">
                <div class="col-12">
                    <label class="form-label small mb-1 text-success">WhatsApp Link (Optional)</label>
                    <input type="text" class="form-control form-control-sm step-link" placeholder="Enter WhatsApp URL" value="${link}" ${ro}>
                    <div id="ao-error-steps.${number - 1}.link" class="invalid-feedback"></div>
                </div>
            </div>` : '';

        return `
        <div class="automation-step mb-3 ${type === 'whatsapp' ? 'is-whatsapp' : ''}" data-step-index="${number - 1}">
            <div class="automation-step-badge ${type === 'whatsapp' ? 'bg-success' : ''}">${number}</div>
            ${removeBtn}
            <div class="row g-2 mb-2">
                <div class="col-md-3">
                    <label class="form-label small mb-1">Day Offset</label>
                    <input type="number" class="form-control form-control-sm step-offset" placeholder="Days" value="${dayOffset}" ${ro}>
                    <div id="ao-error-steps.${number - 1}.day_offset" class="invalid-feedback"></div>
                </div>
                <div class="col-md-5">
                    <label class="form-label small mb-1">Followup Title</label>
                    <input type="text" class="form-control form-control-sm step-title" placeholder="Enter title" value="${title}" ${ro}>
                    <div id="ao-error-steps.${number - 1}.title" class="invalid-feedback"></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1">Followup Priority</label>
                    <select class="form-select form-select-sm step-priority" ${dis}>${priorityOptions}</select>
                    <div id="ao-error-steps.${number - 1}.priority" class="invalid-feedback"></div>
                </div>
            </div>
            ${waLink}
            <div class="row">
                <div class="col-12">
                    <label class="form-label small mb-1">Description (Template)</label>
                    ${!isReadOnly ? `
                    <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
                        <span class="small text-muted me-1">Insert:</span>
                        ${aoFollowupVariables.map(function (v) { return '<button type="button" class="btn btn-outline-primary btn-sm ao-insert-variable py-0 px-2" data-variable="@{{' + v.key + '}}" style="font-size: 11px;">+ ' + v.label + '</button>'; }).join('')}
                        ${aoProductVariableSelectHtml()}
                    </div>
                    ` : ''}
                    <textarea class="form-control form-control-sm step-description" rows="5" placeholder="Enter description (template)" ${ro}>${description}</textarea>
                    <div class="form-text small">Use variables like <code>@{{name}}</code>, <code>@{{business_name}}</code>, <code>@{{phone}}</code>, <code>@{{email}}</code> — they're replaced with the lead's details when the follow-up is created. Products picked from <strong>+ Product</strong> insert tags like <code>@{{product_name:12}}</code> (also <code>@{{product_price:12}}</code>, <code>@{{product_sku:12}}</code>) and always resolve to the product's current details.</div>
                    <div id="ao-error-steps.${number - 1}.description" class="invalid-feedback"></div>
                    <label class="form-label small mb-1 mt-2">AI Notes</label>
                    <textarea class="form-control form-control-sm step-ai-notes" rows="3" placeholder="Notes for the AI handling this follow-up (not sent to the lead)" ${ro}>${aiNotes}</textarea>
                    <div id="ao-error-steps.${number - 1}.ai_notes" class="invalid-feedback"></div>
                </div>
            </div>
        </div>`;
    }

    function openAoStageSettings(stageId, stageName, followupType) {
        $('#aoSettingStageId').val(stageId);
        $('#aoSettingStageName').text(stageName);
        $('#aoStageModalTitle').html('Stage Settings: <span id="aoSettingStageName">' + stageName + '</span>');

        $('#aoStageSettingsForm')[0].reset();
        $('#aoStageSettingsForm .form-control, #aoStageSettingsForm .form-select').removeClass('is-invalid');
        $('#aoStageSettingsForm .invalid-feedback').text('');
        $('#aoAutomationStepsContainer').empty();
        $('#aoLeadLimit').val(50);

        $('#aoFollowupType').val(followupType);
        $('#aoUseDefaultTemplate').prop('checked', true).trigger('change');

        if (followupType === 'call') {
            $('.ao-call-tmpl-opt').show();
            $('.ao-whatsapp-tmpl-opt').hide();
            $('#aoBtnAddStep').removeClass('btn-subtle-success').addClass('btn-subtle-primary');
        } else {
            $('.ao-call-tmpl-opt').hide();
            $('.ao-whatsapp-tmpl-opt').show();
            $('#aoBtnAddStep').removeClass('btn-subtle-primary').addClass('btn-subtle-success');
        }

        $.ajax({
            url: '/stages/' + stageId + '/settings?type=' + followupType,
            type: 'GET',
            success: function (res) {
                if (res.success && res.settings) {
                    $('#aoLeadLimit').val(res.settings.lead_limit);
                    if (res.template) {
                        if (res.template.is_default == 1) {
                            $('#aoFollowupTemplate').val(followupType + '_' + res.template.id);
                            $('#aoUseDefaultTemplate').prop('checked', true).trigger('change');
                        } else {
                            $('#aoUseDefaultTemplate').prop('checked', false).trigger('change');
                            $('#aoFollowupTemplate').val('');
                            $('#aoCustomTemplateName').val(res.template.name);
                            if (res.template_items && res.template_items.length > 0) {
                                $('#aoAutomationStepsContainer').empty();
                                res.template_items.forEach(function (item, index) {
                                    $('#aoAutomationStepsContainer').append(createAoAutomationStep(index + 1, item, followupType, true));
                                });
                                $('#aoBtnClearAllSteps').show();
                            } else {
                                $('#aoBtnClearAllSteps').hide();
                            }
                        }
                    }
                }
            }
        });

        var modal = new bootstrap.Modal(document.getElementById('aoStageSettingsModal'));
        modal.show();
    }

    $(document).on('change', '#aoUseDefaultTemplate', function () {
        if ($(this).is(':checked')) {
            $('#aoTemplateSelectionGroup').slideDown(200);
            $('#aoCustomTemplateGroup').slideUp(200);
        } else {
            $('#aoTemplateSelectionGroup').slideUp(200);
            $('#aoCustomTemplateGroup').slideDown(200);
            if ($('#aoAutomationStepsContainer .automation-step').length === 0) {
                var type = $('#aoFollowupType').val();
                $('#aoAutomationStepsContainer').append(createAoAutomationStep(1, {}, type, false));
                $('#aoBtnClearAllSteps').show();
            }
        }
    });

    $(document).on('click', '#aoBtnAddStep', function () {
        var type = $('#aoFollowupType').val();
        var nextNum = $('#aoAutomationStepsContainer .automation-step').length + 1;
        $('#aoAutomationStepsContainer').append(createAoAutomationStep(nextNum, {}, type, false));
        $('#aoBtnClearAllSteps').show();
    });

    $(document).on('click', '#aoBtnClearAllSteps', function () {
        Swal.fire({
            title: 'Are you sure?',
            text: 'This will remove all follow-up steps.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, clear all'
        }).then(function (result) {
            if (result.isConfirmed) {
                $('#aoAutomationStepsContainer').empty();
                $('#aoBtnClearAllSteps').hide();
            }
        });
    });

    $(document).on('click', '.btn-remove-step', function () {
        $(this).closest('.automation-step').remove();
        $('#aoAutomationStepsContainer .automation-step').each(function (index) {
            $(this).find('.automation-step-badge').text(index + 1);
            $(this).attr('data-step-index', index);
        });
    });

    /* ── Delete followup from stage (call / whatsapp) ── */
    $(document).on('click', '.ao-block-delete', function () {
        var $btn       = $(this);
        var deleteType = $btn.data('delete-type');

        if (deleteType === 'formula') {
            var formulaId   = $btn.data('formula-id');
            var formulaName = $btn.data('formula-name');
            Swal.fire({
                title: 'Delete Formula Rule?',
                html: 'This will permanently delete <strong>' + formulaName + '</strong>.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, delete it'
            }).then(function (result) {
                if (!result.isConfirmed) return;
                $.ajax({
                    url: '/formula-rules/' + formulaId,
                    type: 'DELETE',
                    data: { _token: '{{ csrf_token() }}' },
                    success: function (res) {
                        Swal.fire({ icon: 'success', title: 'Deleted', text: 'Formula rule deleted.', timer: 1500, showConfirmButton: false })
                            .then(function () { window.location.reload(); });
                    },
                    error: function () {
                        Swal.fire({ icon: 'error', title: 'Error', text: 'Failed to delete formula rule.' });
                    }
                });
            });
        } else {
            var stageId   = $btn.data('stage-id');
            var stageName = $btn.data('stage-name');
            var label     = deleteType === 'call' ? 'Call Follow-up' : 'WhatsApp Follow-up';
            Swal.fire({
                title: 'Remove ' + label + '?',
                html: 'This will remove the <strong>' + label + '</strong> automation from <strong>' + stageName + '</strong> stage.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, remove it'
            }).then(function (result) {
                if (!result.isConfirmed) return;
                $.ajax({
                    url: '/stages/' + stageId + '/followup/' + deleteType,
                    type: 'DELETE',
                    data: { _token: '{{ csrf_token() }}' },
                    success: function (res) {
                        if (res.success) {
                            Swal.fire({ icon: 'success', title: 'Removed', text: res.message, timer: 1500, showConfirmButton: false })
                                .then(function () { window.location.reload(); });
                        } else {
                            Swal.fire({ icon: 'error', title: 'Error', text: res.message });
                        }
                    },
                    error: function () {
                        Swal.fire({ icon: 'error', title: 'Error', text: 'Failed to remove followup.' });
                    }
                });
            });
        }
    });

    $('#aoSaveStageSettingsBtn').on('click', function () {
        var stageId      = $('#aoSettingStageId').val();
        var followupType = $('#aoFollowupType').val();
        var steps = [];

        $('#aoAutomationStepsContainer .automation-step').each(function () {
            var step = {
                day_offset:  $(this).find('.step-offset').val(),
                title:       $(this).find('.step-title').val(),
                priority:    $(this).find('.step-priority').val(),
                description: $(this).find('.step-description').val(),
                ai_notes:    $(this).find('.step-ai-notes').val()
            };
            if (followupType === 'whatsapp') {
                step.link = $(this).find('.step-link').val();
            }
            steps.push(step);
        });

        $('#aoStageSettingsForm .form-control, #aoStageSettingsForm .form-select').removeClass('is-invalid');
        $('.invalid-feedback').text('');

        var formData = {
            _token:               '{{ csrf_token() }}',
            lead_limit:           $('#aoLeadLimit').val(),
            use_default:          $('#aoUseDefaultTemplate').is(':checked') ? 1 : 0,
            followup_type:        followupType,
            template_id:          $('#aoFollowupTemplate').val(),
            custom_template_name: $('#aoCustomTemplateName').val(),
            steps:                steps,
            sync_mode:            'replace'
        };

        $.ajax({
            url: '/stages/' + stageId + '/settings',
            type: 'POST',
            data: formData,
            success: function (res) {
                if (res.success) {
                    Swal.fire({ icon: 'success', title: 'Settings Saved', text: res.message, timer: 1500, showConfirmButton: false })
                        .then(function () { window.location.reload(); });
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: res.message });
                }
            },
            error: function (xhr) {
                var e = xhr.responseJSON;
                if (xhr.status === 422 && e.errors) {
                    Object.keys(e.errors).forEach(function (key) {
                        var fieldId = key;
                        if (key === 'template_id')          fieldId = 'aoFollowupTemplate';
                        if (key === 'custom_template_name') fieldId = 'aoCustomTemplateName';
                        if (key === 'lead_limit')           fieldId = 'aoLeadLimit';
                        if (key === 'followup_type')        fieldId = 'aoFollowupType';
                        var $field = $('#' + fieldId);
                        if ($field.length) {
                            $field.addClass('is-invalid');
                            $('#ao-error-' + key).text(e.errors[key][0]);
                        } else if (key.startsWith('steps.')) {
                            var parts = key.split('.'), idx = parts[1], field = parts[2];
                            var $step = $('.automation-step[data-step-index="' + idx + '"]');
                            if (field === 'day_offset')  $step.find('.step-offset').addClass('is-invalid');
                            if (field === 'title')       $step.find('.step-title').addClass('is-invalid');
                            if (field === 'priority')    $step.find('.step-priority').addClass('is-invalid');
                            if (field === 'description') $step.find('.step-description').addClass('is-invalid');
                            if (field === 'ai_notes')    $step.find('.step-ai-notes').addClass('is-invalid');
                            if (field === 'link')        $step.find('.step-link').addClass('is-invalid');
                        } else if (key === 'steps') {
                            $('#ao-error-steps').text(e.errors[key][0]);
                        }
                    });
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: 'An unexpected error occurred.' });
                }
            }
        });
    });
});
</script>
@endpush
