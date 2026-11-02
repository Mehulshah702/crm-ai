@extends('admin.layouts.admin')

@push('css')
<style>
    /* ───── Movable Popup ───── */
    .movable-popup {
        position: fixed;
        top: 150px;
        right: 50px;
        width: 350px;
        background: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color);
        border-radius: 14px;
        box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        z-index: 2000;
        display: none;
        flex-direction: column;
        overflow: hidden;
    }
    .popup-header {
        padding: 0.8rem 1rem;
        background: var(--bs-primary);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        cursor: move;
    }
    .popup-title { color: #fff; font-size: 0.9rem; font-weight: 600; margin: 0; }
    .popup-actions { display: flex; gap: 0.5rem; }
    .popup-btn {
        background: transparent; border: none; color: #fff;
        padding: 0; cursor: pointer; opacity: 0.8; transition: opacity 0.2s;
    }
    .popup-btn:hover { opacity: 1; }
    .popup-body {
        padding: 1rem;
        max-height: 450px;
        overflow-y: auto;
    }
    .popup-minimized .popup-body { display: none; }

    .lead-mini-card {
        background: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color);
        border-radius: 12px;
        padding: 0.75rem 0.85rem 0.75rem 1.2rem;
        margin-bottom: 0.8rem;
        transition: all 0.2s ease;
        position: relative;
        overflow: hidden;
        box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        cursor: pointer;
        text-decoration: none;
        display: block;
    }
    .lead-mini-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        background: var(--bs-secondary-bg);
    }
    .lmc-priority-ribbon {
        position: absolute; left: 0; top: 0; bottom: 0; width: 5px; opacity: 0.9;
    }
    .lmc-contact { font-size: 0.8rem; font-weight: 700; color: var(--bs-body-color); margin-bottom: 0.25rem; }
    .lmc-followup-title {
        font-size: 0.85rem; font-weight: 600; color: var(--bs-primary); margin-bottom: 0.2rem;
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
        overflow: hidden; text-overflow: ellipsis; line-height: 1.35;
    }
    .lmc-description {
        font-size: 0.76rem; color: var(--bs-secondary-color); margin-bottom: 0.4rem;
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
        overflow: hidden; text-overflow: ellipsis; line-height: 1.3;
    }
    .lmc-footer { display: flex; align-items: center; justify-content: space-between; margin-top: 0.2rem; }
    .lmc-value { font-size: 0.75rem; color: var(--bs-secondary-color); font-weight: 500; }
    .lmc-tasks { font-size: 0.7rem; font-weight: 800; text-transform: lowercase; max-width: 60px; text-align: right; line-height: 1.1; }
    .lmc-completed { opacity: 0.75; background: rgba(16,185,129,0.04) !important; border-color: rgba(16,185,129,0.2) !important; }
    .lmc-completed:hover { opacity: 0.9; background: rgba(16,185,129,0.08) !important; }

    /* ───── Custom Calendar ───── */
    #calendar { font-family: 'Instrument Sans', sans-serif; }

    .cal-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 1rem 1.25rem 0.75rem;
        flex-wrap: wrap;
        gap: 0.5rem;
        border-bottom: 1px solid var(--bs-border-color);
    }
    .cal-toolbar-left { display: flex; align-items: center; gap: 0.35rem; }
    .cal-toolbar-center { flex: 1; text-align: center; }
    .cal-toolbar-right { display: flex; align-items: center; }

    .cal-title {
        font-size: 1.15rem;
        font-weight: 700;
        color: var(--bs-body-color);
        white-space: nowrap;
    }

    .cal-btn {
        background: var(--bs-secondary-bg);
        border: 1px solid var(--bs-border-color);
        border-radius: 8px;
        color: var(--bs-body-color);
        padding: 0.35rem 0.7rem;
        font-size: 1rem;
        cursor: pointer;
        line-height: 1;
        transition: background 0.15s, color 0.15s;
    }
    .cal-btn:hover { background: var(--bs-primary); color: #fff; border-color: var(--bs-primary); }
    .cal-btn-today { font-size: 0.82rem; font-weight: 600; padding: 0.35rem 0.85rem; }

    .cal-view-tabs {
        display: flex;
        border: 1px solid var(--bs-border-color);
        border-radius: 8px;
        overflow: hidden;
    }
    .cal-tab {
        background: var(--bs-body-bg);
        border: none;
        border-left: 1px solid var(--bs-border-color);
        color: var(--bs-body-color);
        padding: 0.35rem 0.9rem;
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
        transition: background 0.15s, color 0.15s;
    }
    .cal-tab:first-child { border-left: none; }
    .cal-tab.active { background: var(--bs-primary); color: #fff; }
    .cal-tab:hover:not(.active) { background: var(--bs-secondary-bg); }

    /* Month View */
    .cal-month-grid { width: 100%; }
    .cal-month-header {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        border-bottom: 1px solid var(--bs-border-color);
    }
    .cal-month-day-name {
        text-align: center;
        font-size: 0.76rem;
        font-weight: 700;
        color: var(--bs-secondary-color);
        padding: 0.65rem 0;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    .cal-month-body {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
    }
    .cal-day-cell {
        min-height: 100px;
        padding: 0.45rem 0.55rem;
        border-right: 1px solid var(--bs-border-color);
        border-bottom: 1px solid var(--bs-border-color);
        cursor: pointer;
        transition: background 0.12s;
        position: relative;
        vertical-align: top;
    }
    .cal-day-cell:nth-child(7n) { border-right: none; }
    .cal-day-cell:hover { background: var(--bs-secondary-bg); }
    .cal-day-cell.cal-day-empty { background: var(--bs-secondary-bg); opacity: 0.4; cursor: default; }
    .cal-day-cell.cal-today { background: rgba(var(--bs-primary-rgb),0.04); }

    .cal-day-num {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        font-size: 0.82rem;
        font-weight: 600;
        color: var(--bs-body-color);
        margin-bottom: 0.25rem;
    }
    .cal-today-num {
        background: var(--bs-primary);
        color: #fff;
    }

    .cal-event-pill {
        display: flex;
        align-items: center;
        gap: 0.3rem;
        background: rgba(var(--bs-primary-rgb),0.12);
        border: 1px solid rgba(var(--bs-primary-rgb),0.25);
        border-radius: 6px;
        padding: 0.18rem 0.5rem;
        margin-top: 0.2rem;
        cursor: pointer;
        transition: background 0.12s;
        text-decoration: none;
    }
    .cal-event-pill:hover { background: rgba(var(--bs-primary-rgb),0.22); }
    .cal-event-dot-circle {
        width: 7px; height: 7px; border-radius: 50%;
        background: var(--bs-primary); flex-shrink: 0;
    }
    .cal-event-label {
        font-size: 0.72rem;
        font-weight: 600;
        color: var(--bs-primary);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Week View */
    .cal-week-grid {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        min-height: 320px;
    }
    .cal-week-cell {
        border-right: 1px solid var(--bs-border-color);
        padding: 0.75rem 0.5rem;
        cursor: pointer;
        transition: background 0.12s;
        text-align: center;
    }
    .cal-week-cell:last-child { border-right: none; }
    .cal-week-cell:hover { background: var(--bs-secondary-bg); }
    .cal-week-cell.cal-today { background: rgba(var(--bs-primary-rgb),0.04); }
    .cal-week-day-name {
        font-size: 0.72rem; font-weight: 700; text-transform: uppercase;
        letter-spacing: 0.04em; color: var(--bs-secondary-color); margin-bottom: 0.4rem;
    }
    .cal-week-day-num {
        display: inline-flex; align-items: center; justify-content: center;
        width: 32px; height: 32px; border-radius: 50%;
        font-size: 0.95rem; font-weight: 700; color: var(--bs-body-color);
        margin: 0 auto 0.5rem; display: flex;
    }
    .cal-week-event {
        background: rgba(var(--bs-primary-rgb),0.12);
        border: 1px solid rgba(var(--bs-primary-rgb),0.25);
        border-radius: 6px;
        padding: 0.3rem 0.4rem;
        font-size: 0.7rem;
        font-weight: 600;
        color: var(--bs-primary);
        margin-top: 0.3rem;
        cursor: pointer;
        transition: background 0.12s;
    }
    .cal-week-event:hover { background: rgba(var(--bs-primary-rgb),0.22); }

    /* Day View */
    .cal-day-view {
        padding: 1.5rem 1.25rem;
        min-height: 220px;
    }
    .cal-day-event-item {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        background: rgba(var(--bs-primary-rgb),0.08);
        border: 1px solid rgba(var(--bs-primary-rgb),0.2);
        border-radius: 10px;
        padding: 1rem 1.25rem;
        cursor: pointer;
        margin-bottom: 0.75rem;
        transition: background 0.12s;
        font-weight: 600;
        color: var(--bs-primary);
        font-size: 0.92rem;
    }
    .cal-day-event-item:hover { background: rgba(var(--bs-primary-rgb),0.15); }
    .cal-day-event-item .cal-event-dot-circle { width: 10px; height: 10px; }
    .cal-day-empty-msg {
        text-align: center;
        color: var(--bs-secondary-color);
        font-size: 0.9rem;
        padding: 3rem 0;
    }

    /* Body wrapper */
    .cal-body { overflow: hidden; }

    @media (max-width: 600px) {
        .cal-toolbar { flex-direction: column; align-items: stretch; }
        .cal-toolbar-center { order: -1; text-align: center; }
        .cal-month-day-name, .cal-day-num { font-size: 0.68rem; }
        .cal-day-cell { min-height: 60px; padding: 0.3rem; }
        .cal-event-label { display: none; }
        .cal-week-grid { grid-template-columns: repeat(7, 1fr); }
        .cal-week-day-name { font-size: 0.62rem; }
    }
</style>
@endpush

@section('content')
<div class="app-page-head d-flex align-items-center justify-content-between">
    <div class="clearfix">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.dashboard') }}">
                        <i class="fi fi-rr-home"></i> Home
                    </a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">Scheduled Follow Ups</li>
            </ol>
        </nav>
    </div>
</div>

@include('admin.followup.modals.followup_modal')

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-body p-0">
                <div id="calendar"></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.scheduledFollowups = @json($followups);
    window.scheduledFollowupDataRoute = "{{ route('admin.followup.scheduled.data') }}";
</script>
<script src="{{ asset('assets/js/plugins/fullcalendar.js') }}"></script>
@endpush
