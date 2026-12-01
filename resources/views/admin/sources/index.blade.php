@extends('admin.layouts.admin')

@section('content')

@push('css')
<style>
    .sources-page {
        display: flex;
        flex-direction: column;
        height: calc(100vh - 70px);
        overflow: hidden;
    }

    /* ── View Toggle ── */
    .view-toggle-group {
        display: flex;
        align-items: center;
        background: var(--bs-tertiary-bg);
        border: 1px solid var(--bs-border-color);
        border-radius: 8px;
        padding: 3px;
        gap: 2px;
    }

    .view-toggle-btn {
        width: 30px;
        height: 30px;
        border-radius: 6px;
        border: none;
        background: transparent;
        color: var(--bs-secondary-color);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 14px;
        cursor: pointer;
        transition: background 0.18s, color 0.18s;
    }

    .view-toggle-btn.active {
        background: var(--bs-primary);
        color: #fff;
        box-shadow: 0 1px 4px rgba(var(--bs-primary-rgb),0.18);
    }

    .view-toggle-btn:not(.active):hover {
        background: var(--bs-secondary-bg);
        color: var(--bs-body-color);
    }

    /* ── Kanban Board ── */
    #srcBoardView {
        flex: 1;
        overflow: hidden;
    }

    .kanban-board-scroll {
        display: flex;
        flex-wrap: nowrap;
        overflow-x: auto;
        gap: 0.5rem;
        padding: 0.5rem 0 0.5rem;
        height: 100%;
        scrollbar-width: thin;
        scrollbar-color: rgba(100,100,200,0.25) transparent;
        cursor: grab;
        user-select: none;
    }

    .kanban-board-scroll:active { cursor: grabbing; }

    .kanban-board-scroll::-webkit-scrollbar { height: 6px; }
    .kanban-board-scroll::-webkit-scrollbar-thumb {
        background: rgba(100,100,220,0.18);
        border-radius: 10px;
    }

    .kanban-col {
        min-width: 220px;
        width: 260px;
        flex-shrink: 0;
        height: 100%;
    }

    .kanban-card {
        background: var(--bs-secondary-bg);
        border: 1px solid var(--bs-border-color);
        border-radius: 14px;
        height: 100%;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }

    .kanban-card-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0.5rem 0.75rem;
        border-bottom: 1px solid var(--bs-border-color);
    }

    .kanban-col-title {
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--bs-body-color);
        margin: 0;
    }

    .kanban-col-actions {
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }

    .btn-col-automation {
        width: 22px; height: 22px;
        border-radius: 6px;
        background: rgba(245,166,35,0.12);
        border: 1px solid rgba(245,166,35,0.28);
        color: rgba(213,138,10,0.9);
        display: flex; align-items: center; justify-content: center;
        font-size: 13px; cursor: pointer;
        transition: background 0.2s, transform 0.15s;
        padding: 0; line-height: 1;
    }

    .btn-col-automation:hover {
        background: rgba(245,166,35,0.25);
        transform: scale(1.08);
        color: #c47f00;
    }

    .btn-col-add {
        width: 22px; height: 22px;
        border-radius: 6px;
        background: rgba(140,110,255,0.15);
        border: 1px solid rgba(140,110,255,0.25);
        color: rgba(140,110,255,0.9);
        display: flex; align-items: center; justify-content: center;
        font-size: 14px; cursor: pointer;
        transition: background 0.2s, transform 0.15s;
        padding: 0; line-height: 1;
    }

    .btn-col-add:hover {
        background: rgba(140,110,255,0.3);
        transform: scale(1.08);
        color: var(--bs-primary);
    }

    .btn-col-settings {
        width: 22px; height: 22px;
        border-radius: 6px;
        background: rgba(100,100,200,0.12);
        border: 1px solid rgba(100,100,200,0.28);
        color: rgba(100,100,200,0.9);
        display: flex; align-items: center; justify-content: center;
        font-size: 13px; cursor: pointer;
        transition: background 0.2s, transform 0.15s;
        padding: 0; line-height: 1;
    }

    .btn-col-settings:hover {
        background: rgba(100,100,200,0.25);
        transform: scale(1.08);
        color: var(--bs-primary);
    }

    .btn-col-connection {
        width: 22px; height: 22px;
        border-radius: 6px;
        background: rgba(var(--bs-primary-rgb), 0.12);
        border: 1px solid rgba(var(--bs-primary-rgb), 0.28);
        color: rgba(var(--bs-primary-rgb), 0.9);
        display: flex; align-items: center; justify-content: center;
        font-size: 13px; cursor: pointer;
        transition: background 0.2s, transform 0.15s;
        padding: 0; line-height: 1;
    }

    .btn-col-connection:hover {
        background: rgba(var(--bs-primary-rgb), 0.25);
        transform: scale(1.08);
        color: var(--bs-primary);
    }

    .btn-col-connection.active {
        background: rgba(231, 76, 60, 0.12);
        border: 1px solid rgba(231, 76, 60, 0.28);
        color: rgba(231, 76, 60, 0.9);
    }

    .btn-col-connection.active:hover {
        background: rgba(231, 76, 60, 0.25);
        color: #e74c3c;
    }

    .connection-option-card {
        transition: all 0.3s ease;
        border-radius: 12px;
    }

    .connection-option-card:hover {
        border-color: var(--bs-primary) !important;
        background-color: rgba(var(--bs-primary-rgb), 0.02);
        transform: translateY(-5px);
        box-shadow: 0 10px 20px rgba(0,0,0,0.05) !important;
    }

    .extra-small {
        font-size: 0.7rem;
    }

    .kanban-col-body {
        flex: 1;
        padding: 0.4rem;
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
        min-height: 60px;
        overflow-y: auto;
        scrollbar-width: thin;
        scrollbar-color: rgba(100, 100, 200, 0.25) transparent;
    }

    .kanban-col-body::-webkit-scrollbar {
        width: 4px;
    }

    .kanban-col-body::-webkit-scrollbar-thumb {
        background: rgba(100, 100, 220, 0.18);
        border-radius: 10px;
    }

    .contact-card {
        background: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color);
        border-radius: 10px;
        padding: 0.75rem;
        cursor: pointer;
        transition: transform 0.2s, box-shadow 0.2s;
    }

    .contact-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    }

    .contact-card:active { cursor: grabbing; }

    .contact-name {
        font-size: 0.85rem;
        font-weight: 600;
        color: var(--bs-body-color);
        margin-bottom: 0.25rem;
        display: block;
    }

    .contact-source-badge {
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        padding: 2px 8px;
        border-radius: 4px;
        background: rgba(var(--bs-primary-rgb), 0.1);
        color: var(--bs-primary);
    }

    .contact-meta {
        font-size: 0.75rem;
        color: var(--bs-secondary-color);
        margin-top: 0.4rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    /* ── List View ── */
    #srcListView {
        display: none;
        flex: 1;
        overflow: hidden;
    }

    #srcListView.is-active {
        display: flex;
        flex-direction: column;
    }

    .src-list-scroll {
        flex: 1;
        overflow-y: auto;
        overflow-x: auto;
        scrollbar-width: thin;
        scrollbar-color: rgba(100, 100, 200, 0.25) transparent;
    }

    .src-list-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        min-width: 500px;
    }

    .src-list-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: var(--bs-secondary-bg);
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--bs-secondary-color);
        padding: 0.55rem 0.9rem;
        border-bottom: 1px solid var(--bs-border-color);
        white-space: nowrap;
    }

    .src-list-table tbody tr {
        transition: background 0.15s;
    }

    .src-list-table tbody tr:hover td {
        background: rgba(140, 110, 255, 0.06);
    }

    .src-list-table tbody td {
        font-size: 0.8rem;
        padding: 0.5rem 0.9rem;
        border-bottom: 1px solid var(--bs-border-color);
        vertical-align: middle;
        color: var(--bs-body-color);
    }

    .src-name-cell {
        font-weight: 600;
        color: var(--bs-primary);
    }

    .src-date-cell {
        color: var(--bs-secondary-color);
        font-size: 0.78rem;
    }

    .src-search-wrap {
        padding: 0.5rem 0.9rem;
        display: flex;
        justify-content: flex-end;
    }

    .src-search-input {
        border: 1px solid var(--bs-border-color);
        border-radius: 8px;
        padding: 0.3rem 0.7rem;
        font-size: 0.8rem;
        background: var(--bs-body-bg);
        color: var(--bs-body-color);
        outline: none;
        width: 200px;
        transition: border-color 0.15s;
    }

    .src-search-input:focus {
        border-color: var(--bs-primary);
    }

    .src-checkbox {
        width: 15px;
        height: 15px;
        cursor: pointer;
        accent-color: var(--bs-primary);
    }

    .src-row.is-selected td {
        background: rgba(var(--bs-primary-rgb), 0.06);
    }

    /* Kanban Delete Zone */
    .kanban-delete-zone {
        position: fixed;
        bottom: -100px;
        left: 50%;
        transform: translateX(-50%);
        width: 300px;
        height: 80px;
        background: #fff;
        border: 2px dashed #e74c3c;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 1080;
        transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
        box-shadow: 0 8px 32px rgba(231, 76, 60, 0.15);
    }

    .kanban-delete-zone.is-visible {
        bottom: 30px;
    }

    .kanban-delete-zone.drag-over {
        background: rgba(231, 76, 60, 0.1);
        border-style: solid;
        transform: translateX(-50%) scale(1.05);
    }

    .delete-zone-content {
        display: flex;
        align-items: center;
        gap: 10px;
        color: #e74c3c;
        font-weight: 600;
        pointer-events: none;
    }

    .delete-zone-content i {
        font-size: 1.4rem;
    }

    /* Bulk Action Bar */
    #srcBulkBar {
        position: fixed;
        bottom: -72px;
        left: 50%;
        transform: translateX(-50%);
        display: flex;
        align-items: center;
        gap: 0.75rem;
        background: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color);
        border-radius: 14px;
        padding: 0.55rem 0.9rem;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.18);
        z-index: 1060;
        transition: bottom 0.28s cubic-bezier(0.34, 1.56, 0.64, 1);
        white-space: nowrap;
    }

    #srcBulkBar.is-visible {
        bottom: 24px;
    }

    .src-bulk-count {
        font-size: 0.78rem;
        font-weight: 700;
        color: var(--bs-body-color);
        min-width: 90px;
    }

    .src-bulk-actions {
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }

    .src-bulk-btn {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.76rem;
        font-weight: 600;
        padding: 0.3rem 0.75rem;
        border-radius: 8px;
        border: 1px solid transparent;
        cursor: pointer;
        transition: background 0.15s, transform 0.1s;
        background: none;
    }

    .src-bulk-btn:hover { transform: translateY(-1px); }

    .src-bulk-delete {
        background: rgba(231, 76, 60, 0.1);
        color: #e74c3c;
        border-color: rgba(231, 76, 60, 0.25);
    }

    .src-bulk-delete:hover { background: rgba(231, 76, 60, 0.2); }

    .src-bulk-reassign {
        background: rgba(var(--bs-primary-rgb), 0.1);
        color: var(--bs-primary);
        border-color: rgba(var(--bs-primary-rgb), 0.25);
    }

    .src-bulk-reassign:hover {
        background: rgba(var(--bs-primary-rgb), 0.2);
    }

    /* Pipeline Dropdown */
    .reassign-dropdown {
        position: absolute;
        bottom: calc(100% + 12px);
        left: 50%;
        transform: translateX(-50%) translateY(10px);
        background: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color);
        border-radius: 12px;
        box-shadow: 0 10px 40px rgba(0,0,0,0.15);
        padding: 0.6rem;
        min-width: 180px;
        visibility: hidden;
        opacity: 0;
        transition: all 0.2s;
        z-index: 1070;
    }

    .reassign-dropdown.is-open {
        visibility: visible;
        opacity: 1;
        transform: translateX(-50%) translateY(0);
    }

    .reassign-option {
        display: block;
        width: 100%;
        text-align: left;
        padding: 0.45rem 0.75rem;
        font-size: 0.8rem;
        color: var(--bs-body-color);
        background: none;
        border: none;
        border-radius: 6px;
        transition: background 0.15s;
        cursor: pointer;
    }

    .reassign-option:hover {
        background: rgba(var(--bs-primary-rgb), 0.08);
        color: var(--bs-primary);
    }

    .reassign-header {
        font-size: 0.68rem;
        text-transform: uppercase;
        font-weight: 700;
        color: var(--bs-secondary-color);
        padding: 0.3rem 0.75rem 0.5rem;
        letter-spacing: 0.04em;
    }

    .src-bulk-close {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        border: 1px solid var(--bs-border-color);
        background: var(--bs-tertiary-bg);
        color: var(--bs-secondary-color);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        cursor: pointer;
        transition: background 0.15s;
        padding: 0;
    }

    .btn-meatballs {
        width: 36px;
        height: 36px;
        padding: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        background: var(--bs-primary);
        color: #fff;
        border: none;
    }

    .btn-meatballs:hover {
        background: #4a46b8;
        color: #fff;
    }

    .btn-meatballs::after { display: none; }
    /* DataTables Custom Styling */
    .dataTables_wrapper .dataTables_paginate {
        padding: 1rem;
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 0.5rem;
    }

    .dataTables_wrapper .dataTables_paginate .paginate_button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 8px;
        border: 1px solid var(--bs-border-color) !important;
        background: var(--bs-body-bg) !important;
        color: var(--bs-body-color) !important;
        cursor: pointer;
        font-size: 0.85rem;
        transition: all 0.2s;
        margin: 0 2px;
        padding: 0 !important;
    }

    .dataTables_wrapper .dataTables_paginate .paginate_button.current {
        background: var(--bs-primary) !important;
        color: #fff !important;
        border-color: var(--bs-primary) !important;
    }

    .dataTables_wrapper .dataTables_paginate .paginate_button:hover:not(.current):not(.disabled) {
        background: var(--bs-tertiary-bg) !important;
        border-color: var(--bs-border-color) !important;
        color: var(--bs-primary) !important;
    }

    .dataTables_wrapper .dataTables_paginate .paginate_button.disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .dataTables_wrapper .dataTables_info {
        padding: 1rem;
        font-size: 0.8rem;
        color: var(--bs-secondary-color);
    }

    .dataTables_wrapper .dataTables_length {
        display: none; /* Hide default length select as we use custom search/layout */
    }

    /* ── List-view "Refine Audience" filters ─────────────────────── */
    .pl-filter-panel {
        border: 1px solid var(--bs-border-color);
        border-radius: 10px;
        background: var(--bs-body-bg);
        margin: 0 0 0.9rem;
        overflow: hidden;
    }
    .pl-filter-head {
        display: flex; align-items: center; gap: 0.5rem;
        padding: 0.6rem 0.85rem; cursor: pointer;
        border-bottom: 1px solid var(--bs-border-color); user-select: none;
    }
    .pl-filter-head > i:first-child { color: var(--bs-primary); }
    .pl-filter-title { font-weight: 600; font-size: 0.82rem; color: var(--bs-heading-color, var(--bs-body-color)); }
    .pl-filter-optional { font-size: 0.7rem; color: var(--bs-secondary-color); }
    .pl-filter-badge {
        min-width: 18px; height: 18px; padding: 0 5px;
        display: inline-flex; align-items: center; justify-content: center;
        font-size: 0.65rem; font-weight: 700; color: #fff; background: var(--bs-primary);
        border-radius: 999px; line-height: 1;
    }
    .pl-filter-chevron { margin-left: auto; transition: transform 0.2s ease; color: var(--bs-secondary-color); font-size: 0.8rem; }
    .pl-filter-panel.is-collapsed .pl-filter-chevron { transform: rotate(-90deg); }
    .pl-filter-panel.is-collapsed .pl-filter-body { display: none; }
    .pl-filter-body { padding: 0.85rem; }
    .pl-filter-hint { font-size: 0.72rem; color: var(--bs-secondary-color); margin: 0 0 0.6rem; }
    .pl-filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
        gap: 0.55rem 0.85rem;
    }
    .pl-filter-field { display: flex; flex-direction: column; gap: 0.2rem; }
    .pl-filter-label {
        font-size: 0.66rem; font-weight: 600; text-transform: uppercase;
        letter-spacing: 0.02em; color: var(--bs-secondary-color); margin: 0;
    }
    .pl-filter-field .form-select-sm, .pl-filter-field .form-control-sm { font-size: 0.78rem; padding-top: 0.28rem; padding-bottom: 0.28rem; }
    .pl-filter-actions { margin-top: 0.75rem; display: flex; align-items: center; justify-content: flex-end; gap: 0.85rem; }
    .pl-filter-count { font-size: 0.72rem; color: var(--bs-secondary-color); }
    .pl-filter-clear { font-size: 0.74rem; color: #e05656; text-decoration: none; display: inline-flex; align-items: center; gap: 2px; }
    .pl-filter-clear:hover { text-decoration: underline; }
    .pl-filter-export {
        margin-right: auto; font-size: 0.74rem; font-weight: 600; color: #fff;
        background: #16a34a; border: 0; border-radius: 6px; padding: 0.32rem 0.7rem;
        display: inline-flex; align-items: center; gap: 4px; cursor: pointer;
    }
    .pl-filter-export:hover { background: #15803d; }
    .pl-filter-export:disabled { opacity: 0.6; cursor: not-allowed; }
    .pl-filter-length { display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.74rem; color: var(--bs-secondary-color); }
    .pl-filter-length select { width: auto; padding-right: 1.6rem; font-size: 0.74rem; }

    /* select2 location dropdowns sized to match the native .form-select-sm */
    .pl-filter-field .select2-container { width: 100% !important; }
    .pl-filter-field .select2-container--default .select2-selection--single {
        height: 31px; border: 1px solid var(--bs-border-color); border-radius: 0.375rem; background: var(--bs-body-bg);
    }
    .pl-filter-field .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 29px; font-size: 0.78rem; color: var(--bs-body-color); padding-left: 0.5rem;
    }
    .pl-filter-field .select2-container--default .select2-selection--single .select2-selection__arrow { height: 29px; }
    .pl-filter-field .select2-container--default .select2-selection--single .select2-selection__placeholder { color: var(--bs-secondary-color); }
</style>
@endpush

<div class="sources-page">

    {{-- Page Head --}}
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between mb-2">
        <div class="clearfix">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item">
                        <a href="{{ route('admin.dashboard') }}">
                            <i class="fi fi-rr-home"></i> Home
                        </a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">Data Source</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex align-items-center gap-2">
            @if($dsPipelines->count() > 1)
                <div class="dropdown">
                    <button class="btn btn-white btn-sm dropdown-toggle border shadow-sm" type="button" data-bs-toggle="dropdown">
                        <i class="fi fi-rr-filter me-1"></i> {{ $activeDsPipeline->name ?? 'Select Pipeline' }}
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        @foreach($dsPipelines as $dp)
                            <li>
                                <a class="dropdown-menu-item dropdown-item {{ $activeDsPipelineId == $dp->id ? 'active' : '' }}"
                                   href="{{ route('admin.sources.index', ['ds_pipeline_id' => $dp->id]) }}">
                                    {{ $dp->name }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="view-toggle-group">
                <button class="view-toggle-btn active" id="btnBoardView" title="Board View" type="button">
                    <i class="fi fi-rr-square-kanban"></i>
                </button>
                <button class="view-toggle-btn" id="btnListView" title="List View" type="button">
                    <i class="fi fi-rr-list"></i>
                </button>
            </div>
            <div class="dropdown">
                <button type="button" class="btn btn-meatballs dropdown-toggle shadow-sm" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fi fi-rr-menu-dots"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0" style="border-radius: 12px;">
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="javascript:void(0);" id="dsExportMenu">
                            <i class="fi fi-rr-upload" style="color: #48BB78;"></i>
                            <span>Export</span>
                        </a>
                    </li>
                    @if($dsStages->isNotEmpty())
                        @can('contact.create')
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#importContactsModal">
                                    <i class="fi fi-rr-download" style="color: #F56565;"></i>
                                    <span>Import</span>
                                </a>
                            </li>
                        @endcan
                    @endif
                    <li>
                        <hr class="dropdown-divider">
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 py-2 manage-pipeline-btn"
                           href="javascript:void(0);"
                           data-id="{{ $activeDsPipeline->id ?? '' }}">
                            <i class="fi fi-rr-settings-sliders text-muted"></i>
                            <span>Datasource Manage Pipeline</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show mb-2" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show mb-2" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- Rows the importer could not use, so the user can fix them and re-upload. --}}
    @if (session('import_issues') && count(session('import_issues')))
        <div class="alert alert-warning alert-dismissible fade show mb-2" role="alert">
            <div class="fw-semibold mb-1">Skipped rows</div>
            <ul class="mb-0 ps-3 small" style="max-height: 140px; overflow-y: auto;">
                @foreach (session('import_issues') as $issue)
                    <li>Row {{ $issue['row'] }} — {{ $issue['reason'] }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- ======== BOARD VIEW ======== --}}
    <div id="srcBoardView">
        <div class="kanban-board-scroll">
            @forelse ($dsStages as $stage)
                <div class="kanban-col">
                    <div class="kanban-card shadow-sm">
                        <div class="kanban-card-header">
                            <h6 class="kanban-col-title">{{ $stage->name }}</h6>
                            <div class="kanban-col-actions">
                                @if($stage->target_stage_id && $stage->targetPipeline && $stage->targetStage)
                                    <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle me-1 open-connection-modal"
                                          style="font-size: 0.6rem; cursor: pointer; max-width: 110px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"
                                          title="New contacts go to: {{ $stage->targetPipeline->name }} › {{ $stage->targetStage->name }}"
                                          data-stage-id="{{ $stage->id }}"
                                          data-stage-name="{{ $stage->name }}">
                                        <i class="fi fi-rr-arrow-right"></i> {{ $stage->targetStage->name }}
                                    </span>
                                @endif
                                <button type="button" class="btn-col-connection me-1 open-connection-modal {{ $stage->connection_type ? 'active' : '' }}"
                                        title="Connection Options"
                                        data-stage-id="{{ $stage->id }}"
                                        data-stage-name="{{ $stage->name }}">
                                    <i class="fi fi-rr-link"></i>
                                </button>
                                <span class="badge rounded-pill bg-light text-dark border" style="font-size: 0.65rem;">
                                    {{ isset($unconvertedContacts[$stage->id]) ? $unconvertedContacts[$stage->id]->count() : 0 }}
                                </span>
                            </div>
                        </div>
                        <div class="kanban-col-body" data-stage-id="{{ $stage->id }}">
                            @if(isset($unconvertedContacts[$stage->id]))
                                @foreach($unconvertedContacts[$stage->id] as $contact)
                                    <div class="contact-card shadow-sm" data-contact-id="{{ $contact->id }}">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <span class="contact-name">{{ $contact->name == "Unknown" ? ($contact->phones->first()?->phone ?? 'Unknown') : $contact->name }}</span>
                                            <button class="btn btn-xs btn-light border-0 p-0 convert-to-lead-btn"
                                                    title="Convert to Lead"
                                                    data-id="{{ $contact->id }}"
                                                    data-name="{{ $contact->name }}">
                                                <i class="fi fi-rr-plus-small text-primary fs-5"></i>
                                            </button>
                                        </div>
                                        @if($contact->source)
                                            <span class="contact-source-badge">{{ $contact->source->name }}</span>
                                        @endif
                                        <div class="contact-meta">
                                            <i class="fi fi-rr-calendar"></i>
                                            {{ $contact->created_at->format('d M, h:i A') }}
                                        </div>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="d-flex align-items-center justify-content-center w-100 text-muted" style="font-size:0.9rem;">
                    No stages found for this pipeline.
                </div>
            @endforelse
        </div>
    </div>

    {{-- ======== LIST VIEW ======== --}}
    <div id="srcListView">
        <div class="src-search-wrap">
            <input type="text" id="srcSearchInput" class="src-search-input" placeholder="Search Sources...">
        </div>

        {{-- ======== REFINE AUDIENCE FILTERS ======== --}}
        <div class="pl-filter-panel" id="dsFilterPanel">
            <div class="pl-filter-head" id="dsFilterHead">
                <i class="fi fi-rr-filter"></i>
                <span class="pl-filter-title">Refine Audience</span>
                <span class="pl-filter-optional">optional</span>
                <span class="pl-filter-badge" id="dsFilterBadge" style="display:none;">0</span>
                <i class="fi fi-rr-angle-down pl-filter-chevron"></i>
            </div>
            <div class="pl-filter-body">
                <p class="pl-filter-hint">Narrow the list to contacts matching these details.</p>
                <div class="pl-filter-grid">
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">Source</label>
                        <select class="pl-filter form-select form-select-sm" data-filter-key="source">
                            <option value="">Any</option>
                            @foreach ($sources as $s)
                                <option value="{{ $s->id }}">{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">Contact Type</label>
                        <select class="pl-filter form-select form-select-sm" data-filter-key="contacttype">
                            <option value="">Any</option>
                            @foreach ($contactTypes as $ct)
                                <option value="{{ $ct->id }}">{{ $ct->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">Country</label>
                        <select id="ds_country_select" class="pl-loc-select"></select>
                        <input type="hidden" id="ds_country" class="pl-filter" data-filter-key="country">
                    </div>
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">State</label>
                        <select id="ds_state_select" class="pl-loc-select"></select>
                        <input type="hidden" id="ds_state" class="pl-filter" data-filter-key="state">
                    </div>
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">City</label>
                        <select id="ds_city_select" class="pl-loc-select"></select>
                        <input type="hidden" id="ds_city" class="pl-filter" data-filter-key="city">
                    </div>
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">Taluka</label>
                        <input type="text" class="pl-filter form-control form-control-sm" data-filter-key="taluka" placeholder="Any" autocomplete="off">
                    </div>
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">District</label>
                        <input type="text" class="pl-filter form-control form-control-sm" data-filter-key="district" placeholder="Any" autocomplete="off">
                    </div>
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">Zip Code</label>
                        <input type="text" class="pl-filter form-control form-control-sm" data-filter-key="zip" placeholder="Any" autocomplete="off">
                    </div>
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">Transport</label>
                        <select class="pl-filter form-select form-select-sm" data-filter-key="transport">
                            <option value="">Any</option>
                            @foreach ($transports as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">Destination</label>
                        <input type="text" class="pl-filter form-control form-control-sm" data-filter-key="destination" placeholder="Any" autocomplete="off">
                    </div>
                    <div class="pl-filter-field">
                        <label class="pl-filter-label">Branding</label>
                        <select class="pl-filter form-select form-select-sm" data-filter-key="branding">
                            <option value="">Any</option>
                            @foreach ($brandings as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="pl-filter-actions">
                    <button type="button" id="dsExportBtn" class="pl-filter-export">
                        <i class="fi fi-rr-file-download"></i> Export to Excel
                    </button>
                    <div class="pl-filter-length">
                        <label for="srcPageLength">Show</label>
                        <select id="srcPageLength" class="form-select form-select-sm">
                            <option value="20">20</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                            <option value="-1">All</option>
                        </select>
                    </div>
                    <span class="pl-filter-count" id="dsFilterResultCount"></span>
                    <a href="javascript:void(0)" id="dsClearFilters" class="pl-filter-clear">
                        <i class="fi fi-rr-cross-small"></i> Clear filters
                    </a>
                </div>
            </div>
        </div>

        <div class="src-list-scroll">
            <table class="src-list-table" id="srcDataTable">
                <thead>
                    <tr>
                        <th style="width:40px; padding-left:1rem;">
                            <input type="checkbox" class="src-checkbox" id="srcSelectAll" title="Select all">
                        </th>
                        <th style="width:60px">#</th>
                        <th>Contact Name</th>
                        <th>Source</th>
                        <th>Stage</th>
                        <th>Created At</th>
                        <th style="text-align:right; padding-right:1.2rem;">Action</th>
                    </tr>
                </thead>
                <tbody id="srcTableBody">
                    @php
                        $allUnconverted = collect($unconvertedContacts)->flatten();
                    @endphp
                    @foreach ($allUnconverted as $index => $contact)
                        <tr class="src-row" data-name="{{ strtolower($contact->name) }}" data-id="{{ $contact->id }}"
                            data-f-source="{{ $contact->source_id }}"
                            data-f-contacttype="{{ $contact->contact_type_id }}"
                            data-f-country="{{ strtolower(trim((string) $contact->country)) }}"
                            data-f-state="{{ strtolower(trim((string) $contact->state)) }}"
                            data-f-city="{{ strtolower(trim((string) $contact->city)) }}"
                            data-f-taluka="{{ strtolower(trim((string) $contact->taluka)) }}"
                            data-f-district="{{ strtolower(trim((string) $contact->district)) }}"
                            data-f-zip="{{ strtolower(trim((string) $contact->zip_code)) }}"
                            data-f-transport="{{ $contact->transport_id }}"
                            data-f-destination="{{ strtolower(trim((string) $contact->destination)) }}"
                            data-f-branding="{{ $contact->brandings->pluck('id')->implode(',') }}">
                            <td style="padding-left:1rem;">
                                <input type="checkbox" class="src-checkbox src-row-check" value="{{ $contact->id }}">
                            </td>
                            <td>{{ $index + 1 }}</td>
                            <td><span class="src-name-cell">{{ $contact->name }}</span></td>
                            <td>
                                @if($contact->source)
                                    <span class="badge bg-light text-dark border">{{ $contact->source->name }}</span>
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ $contact->datasourceStage->name ?? '-' }}</td>
                            <td class="src-date-cell">{{ $contact->created_at ? $contact->created_at->format('d M Y, h:i A') : '-' }}</td>
                            <td>
                                <div class="d-flex align-items-center justify-content-end gap-2" style="padding-right:0.3rem;">
                                    <a href="{{ route('admin.contact.edit', $contact->id) }}"
                                        class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                        title="Edit Contact">
                                        <i class="fi fi-rr-pencil"></i>
                                    </a>
                                    <form action="{{ route('admin.contact.destroy', $contact->id) }}" method="POST" class="d-inline delete-form">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                            class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger"
                                            title="Delete Contact">
                                            <i class="fi fi-rr-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Bulk Action Bar --}}
    <div id="srcBulkBar">
        <span class="src-bulk-count" id="srcBulkCount">0 selected</span>
        <div class="src-bulk-actions">
            <div style="position: relative;">
                <button type="button" class="src-bulk-btn src-bulk-reassign" id="srcBulkReassign">
                    <i class="fi fi-rr-shuffle"></i> Reassign
                </button>
                <div class="reassign-dropdown" id="reassignDropdown">
                    <div class="reassign-header">Select Pipeline</div>
                    @foreach($pipelines as $pipeline)
                        <button type="button" class="reassign-option" data-id="{{ $pipeline->id }}">
                            {{ $pipeline->name }}
                        </button>
                    @endforeach
                    @if($pipelines->isEmpty())
                        <div class="p-2 text-center text-muted" style="font-size:0.75rem;">No pipelines found</div>
                    @endif
                </div>
            </div>

            <button type="button" class="src-bulk-btn src-bulk-delete" id="srcBulkDelete">
                <i class="fi fi-rr-trash"></i> Delete
            </button>
        </div>
        <button type="button" class="src-bulk-close" id="srcBulkClose" title="Clear selection">
            <i class="fi fi-rr-cross-small"></i>
        </button>
    </div>

    {{-- Kanban Delete Zone --}}
    <div id="kanbanDeleteZone" class="kanban-delete-zone">
        <div class="delete-zone-content">
            <i class="fi fi-rr-trash"></i>
            <span>Drop here to delete</span>
        </div>
    </div>

</div>{{-- end .sources-page --}}

{{-- Add Source Modal --}}
<div class="modal fade" id="addSourceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Add Data Source</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="{{ route('admin.sources.store') }}" method="POST">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Source Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                            placeholder="e.g. Facebook" value="{{ old('name') }}" required maxlength="255">
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Save Source</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit Source Modal --}}
<div class="modal fade" id="editSourceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Edit Data Source</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="editSourceForm" method="POST">
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Source Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="editSourceName" class="form-control"
                            placeholder="e.g. Facebook" required maxlength="255">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Update Source</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Manage Pipeline Modal --}}
<div class="modal fade" id="managePipelineModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Datasource Manage Pipeline</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="managePipelineForm">
                @csrf
                <input type="hidden" id="managePipelineId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Pipeline Name <span class="text-danger">*</span></label>
                        <input type="text" id="managePipelineName" class="form-control" required>
                    </div>
                    <div class="mb-2 d-flex justify-content-between align-items-center">
                        <label class="form-label mb-0">Stages</label>
                        <button type="button" class="btn btn-link text-primary btn-sm p-0" id="addManageStageBtn">
                            <i class="fi fi-rr-plus me-1"></i> Add Stage
                        </button>
                    </div>
                    <div id="manageStagesContainer" class="d-flex flex-column gap-2">
                        <!-- Stages will be loaded here -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Convert to Lead Modal --}}
<div class="modal fade" id="convertLeadModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Convert Contact to Lead</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="convertLeadForm">
                @csrf
                <input type="hidden" id="convertContactId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Lead Title <span class="text-danger">*</span></label>
                        <input type="text" id="leadTitle" class="form-control" required placeholder="e.g. New Project Query">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Sales Pipeline <span class="text-danger">*</span></label>
                        <select id="leadPipeline" class="form-select" required>
                            <option value="">Select Pipeline</option>
                            @foreach($pipelines as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Pipeline Stage <span class="text-danger">*</span></label>
                        <select id="leadStage" class="form-select" required disabled>
                            <option value="">Select Stage</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Create Lead</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Bulk Convert Modal --}}
<div class="modal fade" id="bulkConvertModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Bulk Convert to Lead</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="bulkConvertForm">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Sales Pipeline <span class="text-danger">*</span></label>
                        <select id="bulkLeadPipeline" class="form-select" required>
                            <option value="">Select Pipeline</option>
                            @foreach($pipelines as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Pipeline Stage <span class="text-danger">*</span></label>
                        <select id="bulkLeadStage" class="form-select" required disabled>
                            <option value="">Select Stage</option>
                        </select>
                    </div>
                    <div class="alert alert-info py-2" style="font-size: 0.8rem;">
                        <i class="fi fi-rr-info me-1"></i> Selected contacts will be converted to leads in the chosen stage.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Convert Selected</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Connection Modal --}}
<div class="modal fade" id="connectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold">Connection Options</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-4">Choose a connection method for <span id="targetStageName" class="fw-bold text-primary"></span></p>
                <div class="row g-3">
                    <div class="col-6">
                        <div class="card h-100 border border-light-subtle shadow-sm connection-option-card cursor-pointer" id="btnConnectGoogleSheet">
                            <div class="card-body text-center p-4">
                                <div class="icon-box bg-success-subtle text-success mx-auto mb-3" style="width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center;">
                                    <i class="fi fi-rr-table-rows fs-4"></i>
                                </div>
                                <h6 class="fw-bold mb-1">Google Sheet</h6>
                                <p class="text-muted extra-small mb-0">Import from sheets</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="card h-100 border border-light-subtle shadow-sm connection-option-card cursor-pointer" id="btnConnectWebhook">
                            <div class="card-body text-center p-4">
                                <div class="icon-box bg-warning-subtle text-warning mx-auto mb-3" style="width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center;">
                                    <i class="fi fi-rr-pulse fs-4"></i>
                                </div>
                                <h6 class="fw-bold mb-1">Webhook</h6>
                                <p class="text-muted extra-small mb-0">Real-time callbacks</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Google Sheet Connection Modal --}}
<div class="modal fade" id="googleSheetModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom-0">
                <div class="d-flex align-items-center gap-3">
                    <div class="icon-box bg-success-subtle text-success" style="width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                        <i class="fi fi-rr-table-rows fs-5"></i>
                    </div>
                    <h5 class="modal-title fw-bold">Google Sheet Connection</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="googleSheetForm">
                @csrf
                <input type="hidden" name="connection_type" value="google_sheet">
                <input type="hidden" name="stage_id" class="target-stage-id">
                <div class="modal-body p-4 pt-0">
                    <p class="text-muted small mb-4">Connect <span id="gsTargetStageName" class="fw-bold text-primary"></span> to a Google Spreadsheet.</p>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Spreadsheet ID <span class="text-danger">*</span></label>
                        <div class="input-group input-group-merge">
                            <span class="input-group-text bg-light border-end-0"><i class="fi fi-rr-id-badge text-muted"></i></span>
                            <input type="text" name="google_spreadsheet_id" id="gsSpreadsheetId" class="form-control bg-light border-start-0" placeholder="e.g. 1aBcDeFgHiJkLmNoPqRsTuVwXyZ" required>
                        </div>
                        <div class="form-text extra-small">Found in your spreadsheet URL after /d/</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Sheet Name <span class="text-danger">*</span></label>
                        <div class="input-group input-group-merge">
                            <span class="input-group-text bg-light border-end-0"><i class="fi fi-rr-document text-muted"></i></span>
                            <input type="text" name="google_sheet_name" id="gsSheetName" class="form-control bg-light border-start-0" placeholder="e.g. Sheet1" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Service Account JSON (Key) <span class="text-danger">*</span></label>
                        <textarea name="google_service_account_json" id="gsServiceAccountJson" class="form-control bg-light" rows="5" placeholder='Paste your Google Service Account JSON content here...' required style="font-family: monospace; font-size: 0.75rem;"></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Source</label>
                        <select name="source_id" id="gsSourceId" class="form-select bg-light">
                            <option value="">-- Select Source --</option>
                            @foreach($sources as $source)
                                <option value="{{ $source->id }}">{{ $source->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-4 border rounded p-2 bg-light target-stage-block">
                        <label class="form-label fw-semibold small mb-1"><i class="fi fi-rr-arrow-right me-1"></i>Send to Pipeline Stage <span class="text-muted fw-normal">(optional)</span></label>
                        <div class="form-text extra-small mb-2">Every contact this connection brings in becomes a lead in the chosen stage. Leave empty to keep contacts here on the Data Source board.</div>
                        <div class="row g-2">
                            <div class="col-6">
                                <select name="target_pipeline_id" id="gsTargetPipeline" class="form-select form-select-sm target-pipeline-select" data-stage-select="#gsTargetStage">
                                    <option value="">-- Not connected --</option>
                                    @foreach($pipelines as $p)
                                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <select name="target_stage_id" id="gsTargetStage" class="form-select form-select-sm target-stage-select" disabled>
                                    <option value="">Select Stage</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Column Field Mapping</label>
                        <div class="form-text extra-small mb-2">Select which contact fields to import and specify the exact column header name in your sheet.</div>
                        <div id="gsFieldMappingList" class="border rounded p-2" style="max-height: 220px; overflow-y: auto;">
                            <!-- rows injected by JS -->
                        </div>
                    </div>

                    <div class="alert alert-info border-0 bg-info-subtle p-3 mb-0" style="border-radius: 12px;">
                        <div class="d-flex gap-2">
                            <i class="fi fi-rr-info text-info mt-1"></i>
                            <div class="extra-small text-info">
                                <strong>Tip:</strong> Ensure you've shared the spreadsheet with the service account email address with <strong>Editor</strong> access.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-4 pt-0">
                    <button type="button" class="btn btn-light btn-sm fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#connectionModal">Back</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-semibold px-4">Save Connection</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Webhook Connection Modal --}}
<div class="modal fade" id="webhookModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom-0">
                <div class="d-flex align-items-center gap-3">
                    <div class="icon-box bg-warning-subtle text-warning" style="width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                        <i class="fi fi-rr-pulse fs-5"></i>
                    </div>
                    <h5 class="modal-title fw-bold">Webhook Connection</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="webhookForm">
                @csrf
                <input type="hidden" name="connection_type" value="webhook">
                <input type="hidden" name="stage_id" class="target-stage-id">
                <div class="modal-body p-4 pt-0">
                    <p class="text-muted small mb-4">Receive real-time data for <span id="webhookTargetStageName" class="fw-bold text-primary"></span>.</p>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Your Webhook URL</label>
                        <div class="input-group input-group-merge">
                            <input type="text" name="webhook_url" class="form-control bg-light border-end-0" id="webhookUrlInput" value="" readonly>
                            <button class="btn btn-outline-secondary border-start-0" type="button" onclick="copyToClipboard('#webhookUrlInput')">
                                <i class="fi fi-rr-copy"></i>
                            </button>
                        </div>
                        <div class="form-text extra-small">Paste this URL into your website's webhook settings.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Secret Key (X-Webhook-Secret)</label>
                        <div class="input-group input-group-merge">
                            <input type="text" name="webhook_secret" id="webhookSecretInput" class="form-control bg-light border-end-0" value="" readonly>
                            <span class="input-group-text bg-light border-start-0"><i class="fi fi-rr-lock text-muted"></i></span>
                        </div>
                        <div class="form-text extra-small">Use this key to sign and verify your requests.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Source</label>
                        <select name="source_id" id="webhookSourceId" class="form-select bg-light">
                            <option value="">-- Select Source --</option>
                            @foreach($sources as $source)
                                <option value="{{ $source->id }}">{{ $source->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-4 border rounded p-2 bg-light target-stage-block">
                        <label class="form-label fw-semibold small mb-1"><i class="fi fi-rr-arrow-right me-1"></i>Send to Pipeline Stage <span class="text-muted fw-normal">(optional)</span></label>
                        <div class="form-text extra-small mb-2">Every contact this connection brings in becomes a lead in the chosen stage. Leave empty to keep contacts here on the Data Source board.</div>
                        <div class="row g-2">
                            <div class="col-6">
                                <select name="target_pipeline_id" id="webhookTargetPipeline" class="form-select form-select-sm target-pipeline-select" data-stage-select="#webhookTargetStage">
                                    <option value="">-- Not connected --</option>
                                    @foreach($pipelines as $p)
                                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <select name="target_stage_id" id="webhookTargetStage" class="form-select form-select-sm target-stage-select" disabled>
                                    <option value="">Select Stage</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Payload Field Mapping</label>
                        <div class="form-text extra-small mb-2">Select which contact fields to import and specify the exact JSON key in your payload.</div>
                        <div id="webhookFieldMappingList" class="border rounded p-2" style="max-height: 220px; overflow-y: auto;">
                            <!-- rows injected by JS -->
                        </div>
                    </div>

                    {{-- ── Meta Detail Row ── --}}
                    <div class="mb-4 border rounded p-2 bg-light">
                        <div class="d-flex align-items-center gap-2 py-1">
                            <input type="checkbox" name="meta_detail_enabled" id="webhookMetaDetailEnabled" class="form-check-input" style="width:15px;height:15px;">
                            <label class="form-check-label small fw-semibold flex-shrink-0" style="min-width:110px;">Meta Detail</label>
                            <input type="text" name="meta_detail_key" id="webhookMetaDetailKey" class="form-control form-control-sm bg-white col-input" placeholder="JSON key for extra fields (e.g. meta_detail)" value="meta_detail" style="font-family:monospace;font-size:0.72rem;" disabled>
                        </div>
                        <div class="form-text extra-small mt-1 ms-4 text-muted">Optional: Map a payload key to store any extra JSON data.</div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-semibold small d-flex justify-content-between">
                            <span>Expected Form Data Payload</span>
                            <span class="badge bg-secondary-subtle text-secondary fw-normal">POST Method</span>
                        </label>
                        <div class="form-text extra-small mb-2">The structure of your form data should match your mapping above. Default fields are:</div>
                        <pre class="bg-dark text-light p-3 mb-0" style="border-radius: 10px; font-size: 0.7rem; font-family: monospace;">full_name: John Doe
email: john@example.com
phone: +1234567890
meta_detail: {"zip_code": "400001", "campaign": "summer_sale"}</pre>
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-4 pt-0">
                    <button type="button" class="btn btn-light btn-sm fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#connectionModal">Back</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-semibold px-4">Activate Webhook</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Import Contacts — the Contacts page's dialog, importing into a stage of this pipeline --}}
@include('admin.contact.partials.import_modal', [
    'datasourceStages' => $dsStages,
    'datasourcePipelineId' => $activeDsPipeline->id,
])

@push('scripts')
<script src="{{ asset('assets/libs/sortable/Sortable.min.js') }}"></script>
<script>
    $(document).ready(function () {

        /* ── Google Sheet Field Mapping ── */
        var gsContactFields = [
            { key: 'name',        label: 'Full Name',   default: 'full_name' },
            { key: 'email',       label: 'Email',       default: 'email' },
            { key: 'phone',       label: 'Phone',       default: 'phone' },
            { key: 'pan_no',      label: 'PAN No',      default: 'pan_no' },
            { key: 'adhaar_no',   label: 'Aadhaar No',  default: 'adhaar_no' },
            { key: 'address',     label: 'Address',     default: 'address' },
            { key: 'taluka',      label: 'Taluka',      default: 'taluka' },
            { key: 'district',    label: 'District',    default: 'district' },
            { key: 'zip_code',    label: 'ZIP Code',    default: 'zip_code' },
            { key: 'destination', label: 'Destination', default: 'destination' },
        ];

        var gsDefaultFields = ['name', 'email', 'phone'];

        function renderFieldMapping(containerId, savedMapping, type) {
            var $list = $(containerId);
            $list.off('change', '.field-check').empty();
            gsContactFields.forEach(function(f) {
                var isChecked = savedMapping
                    ? savedMapping.hasOwnProperty(f.key)
                    : gsDefaultFields.indexOf(f.key) !== -1;

                var colName = (savedMapping && savedMapping[f.key]) ? savedMapping[f.key] : f.default;

                var row = '<div class="d-flex align-items-center gap-2 py-1 border-bottom">' +
                    '<input type="checkbox" class="form-check-input field-check flex-shrink-0" ' +
                        'id="' + type + '_' + f.key + '" data-field="' + f.key + '" ' + (isChecked ? 'checked' : '') + ' style="width:15px;height:15px;accent-color:var(--bs-primary);">' +
                    '<label class="form-check-label small fw-semibold flex-shrink-0" for="' + type + '_' + f.key + '" style="min-width:110px;">' + f.label + '</label>' +
                    '<input type="text" ' + (isChecked ? 'name="column_mapping[' + f.key + ']"' : '') + ' class="form-control form-control-sm bg-light col-input" ' +
                        'placeholder="' + (type === 'gs' ? 'Sheet column header' : 'JSON key') + '" value="' + colName + '" ' + (isChecked ? '' : 'disabled') + ' style="font-family:monospace;font-size:0.72rem;">' +
                '</div>';
                $list.append(row);
            });

            $list.on('change', '.field-check', function() {
                var $inp = $(this).closest('.d-flex').find('.col-input');
                if ($(this).is(':checked')) {
                    $inp.prop('disabled', false).attr('name', 'column_mapping[' + $(this).data('field') + ']');
                } else {
                    $inp.prop('disabled', true).removeAttr('name');
                }
            });

            $list.on('input', '.col-input', function() {
                var $check = $(this).closest('.d-flex').find('.field-check');
                if ($(this).val().trim() !== '' && !$check.is(':checked')) {
                    $check.prop('checked', true).trigger('change');
                }
            });
        }

        function renderGsFieldMapping(savedMapping) {
            renderFieldMapping('#gsFieldMappingList', savedMapping, 'gs');
        }

        function renderWebhookFieldMapping(savedMapping) {
            renderFieldMapping('#webhookFieldMappingList', savedMapping, 'webhook');
        }

        renderGsFieldMapping(null);
        renderWebhookFieldMapping(null);

        $('#webhookMetaDetailEnabled').on('change', function() {
            if ($(this).is(':checked')) {
                $('#webhookMetaDetailKey').prop('disabled', false);
            } else {
                $('#webhookMetaDetailKey').prop('disabled', true);
            }
        });

        /* ── Connected pipeline stage (Send to Pipeline Stage) ── */
        function loadTargetStages($pipelineSelect, selectedStageId) {
            var $stageSelect = $($pipelineSelect.data('stage-select'));
            var pId = $pipelineSelect.val();
            $stageSelect.empty().append('<option value="">Select Stage</option>').prop('disabled', true).prop('required', false);
            if (!pId) return;
            $.get('{{ url("pipelines") }}/' + pId + '/stages', function(stages) {
                $.each(stages, function(i, st) {
                    $stageSelect.append($('<option>').val(st.id).text(st.name));
                });
                if (selectedStageId) $stageSelect.val(String(selectedStageId));
                $stageSelect.prop('disabled', false).prop('required', true);
            });
        }

        $(document).on('change', '.target-pipeline-select', function() {
            loadTargetStages($(this), null);
        });

        function prefillTarget(conn) {
            $('.target-pipeline-select').each(function() {
                var $sel = $(this);
                $sel.val(conn && conn.target_pipeline_id ? String(conn.target_pipeline_id) : '');
                if ($sel.val() === null) $sel.val('');   // pipeline no longer exists
                loadTargetStages($sel, conn ? conn.target_stage_id : null);
            });
        }

        /* ── Connection Modal Logic ── */
        $(document).on('click', '.open-connection-modal', function() {
            var stageName = $(this).data('stage-name');
            var stageId = $(this).data('stage-id');

            // Clear previous values first
            $('#googleSheetForm')[0].reset();
            $('#webhookForm')[0].reset();
            renderGsFieldMapping(null);
            renderWebhookFieldMapping(null);
            $('.connection-option-card').removeClass('border-primary bg-primary-subtle').addClass('border-light-subtle');
            $('.connection-status-badge').remove();

            $('#targetStageName').text(stageName);
            $('#gsTargetStageName').text(stageName);
            $('#webhookTargetStageName').text(stageName);
            $('.target-stage-id').val(stageId);

            // Fetch existing settings
            var getUrl = '{{ route("admin.datasource.get_connection", ["stage" => ":id"]) }}'.replace(':id', stageId);
            $.get(getUrl, function(res) {
                // Generate a default secret just in case we need it
                var defaultSecret = Math.random().toString(36).substring(2, 15);
                var baseUrl = '{{ url("api/v1/webhooks/receive") }}';

                if (res.success && res.connection) {
                    var conn = res.connection;

                    // Prefill common fields
                    $('#gsSourceId').val(conn.source_id || '');
                    $('#webhookSourceId').val(conn.source_id || '');
                    prefillTarget(conn);

                    // Prefill Webhook fields (always prefill even if not active type)
                    $('#webhookUrlInput').val(conn.webhook_url || (baseUrl + '/' + defaultSecret));
                    $('#webhookSecretInput').val(conn.webhook_secret || defaultSecret);

                    if (conn.connection_type === 'google_sheet') {
                        $('#gsSpreadsheetId').val(conn.google_spreadsheet_id);
                        $('#gsSheetName').val(conn.google_sheet_name);
                        $('#gsServiceAccountJson').val(conn.google_service_account_json);
                        renderGsFieldMapping(conn.google_column_mapping || null);

                        // Highlight active option
                        $('#btnConnectGoogleSheet').removeClass('border-light-subtle').addClass('border-primary bg-primary-subtle');
                        if ($('#btnConnectGoogleSheet .connection-status-badge').length === 0) {
                            $('#btnConnectGoogleSheet .card-body').append('<span class="badge bg-primary connection-status-badge position-absolute top-0 end-0 m-2">Active</span>');
                        }
                    } else if (conn.connection_type === 'webhook') {
                        renderWebhookFieldMapping(conn.webhook_column_mapping || null);
                        if (conn.meta_detail_key) {
                            $('#webhookMetaDetailEnabled').prop('checked', true);
                            $('#webhookMetaDetailKey').val(conn.meta_detail_key).prop('disabled', false);
                        } else {
                            $('#webhookMetaDetailEnabled').prop('checked', false);
                            $('#webhookMetaDetailKey').val('meta_detail').prop('disabled', true);
                        }

                        // Highlight active option
                        $('#btnConnectWebhook').removeClass('border-light-subtle').addClass('border-primary bg-primary-subtle');
                        if ($('#btnConnectWebhook .connection-status-badge').length === 0) {
                            $('#btnConnectWebhook .card-body').append('<span class="badge bg-warning text-dark connection-status-badge position-absolute top-0 end-0 m-2">Active</span>');
                        }
                    }
                } else {
                    // If no response, set defaults
                    prefillTarget(null);
                    $('#webhookUrlInput').val(baseUrl + '/' + defaultSecret);
                    $('#webhookSecretInput').val(defaultSecret);
                }
            }).fail(function(xhr) {
                console.error("Failed to fetch connection settings:", xhr.statusText);
            });

            var modal = new bootstrap.Modal(document.getElementById('connectionModal'));
            modal.show();
        });

        $('#btnConnectGoogleSheet').on('click', function() {
            bootstrap.Modal.getInstance(document.getElementById('connectionModal')).hide();
            var gsModal = new bootstrap.Modal(document.getElementById('googleSheetModal'));
            gsModal.show();
        });

        $('#btnConnectWebhook').on('click', function() {
            bootstrap.Modal.getInstance(document.getElementById('connectionModal')).hide();
            var whModal = new bootstrap.Modal(document.getElementById('webhookModal'));
            whModal.show();
        });

        $('#googleSheetForm, #webhookForm').on('submit', function(e) {
            e.preventDefault();
            var form = $(this);
            var stageId = form.find('.target-stage-id').val();
            var data = form.serialize();
            var postUrl = '{{ route("admin.datasource.update_connection", ["stage" => ":id"]) }}'.replace(':id', stageId);

            $.post(postUrl, data, function(res) {
                if (res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: res.message,
                        timer: 1500,
                        showConfirmButton: false
                    });
                    bootstrap.Modal.getInstance(form.closest('.modal')[0]).hide();
                    setTimeout(function() { location.reload(); }, 1500);   // refresh the column's connected-stage badge
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: res.message
                    });
                }
            }).fail(function(xhr) {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: xhr.responseJSON?.message || 'Something went wrong'
                });
            });
        });

        window.copyToClipboard = function(element) {
            var $temp = $("<input>");
            $("body").append($temp);
            $temp.val($(element).val()).select();
            document.execCommand("copy");
            $temp.remove();
            Swal.fire({
                icon: 'success',
                title: 'URL Copied to clipboard!',
                timer: 1500,
                showConfirmButton: false
            });
        };

    var $board   = $('#srcBoardView');
    var $list    = $('#srcListView');
    var $btnB    = $('#btnBoardView');
    var $btnL    = $('#btnListView');

    function showBoard() {
        $board.show();
        $list.removeClass('is-active');
        $btnB.addClass('active');
        $btnL.removeClass('active');
        localStorage.setItem('srcView', 'board');
    }

    function showList() {
        $board.hide();
        $list.addClass('is-active');
        $btnL.addClass('active');
        $btnB.removeClass('active');
        localStorage.setItem('srcView', 'list');
        // Init the location select2 now that the panel is visible (select2 renders
        // broken when initialised on a hidden element).
        if (window.__dsInitLocationCascade) window.__dsInitLocationCascade();
    }

    var srcTable = $('#srcDataTable').DataTable({
        dom: 'rtip',
        pageLength: 20,
        lengthChange: true,
        lengthMenu: [[20, 50, 100, -1], [20, 50, 100, 'All']],
        order: [[5, 'desc']],
        columnDefs: [
            { orderable: false, targets: [0, 6] },
            { searchable: false, targets: [0, 1, 6] }
        ],
        language: {
            paginate: {
                previous: '<i class="fi fi-rr-arrow-small-left"></i>',
                next: '<i class="fi fi-rr-arrow-small-right"></i>'
            }
        }
    });

    $('#srcSearchInput').on('input', function () {
        // Drop the selection: the header checkbox selects the whole filtered set,
        // so a stale selection could act on rows the user can no longer see.
        clearSrcSelection();
        srcTable.search($(this).val()).draw();
    });

    // Custom "Show X entries" control (dom: 'rtip' hides DataTables' own length
    // menu, so this select drives srcTable.page.len() directly).
    $('#srcPageLength').on('change', function () {
        clearSrcSelection();
        srcTable.page.len(parseInt(this.value, 10)).draw();
    });

    /* ── List View: "Refine Audience" filters ───────────────────────
       Client-side filtering of the contact list by contact attributes. Each row
       carries data-f-* attributes; a DataTables custom search AND-combines every
       active filter. Library-backed City/State/Country are exact matches; the
       free-text Taluka/District/Zip/Destination inputs match by substring. ----- */
    (function initDsRefineFilters() {
        if (!$('#dsFilterPanel').length || typeof srcTable === 'undefined' || !srcTable) return;

        var TEXT_KEYS     = { country: 1, state: 1, city: 1 };
        var CONTAINS_KEYS = { taluka: 1, district: 1, zip: 1, destination: 1 };
        var activeFilters = {};

        function rebuildActive() {
            activeFilters = {};
            var n = 0;
            $('.pl-filter').each(function () {
                var key = $(this).attr('data-filter-key');
                var val = ($(this).val() || '').toString().trim();
                if (val !== '') { activeFilters[key] = val; n++; }
            });
            var $badge = $('#dsFilterBadge');
            if (n > 0) { $badge.text(n).show(); } else { $badge.hide(); }
        }

        function updateResultCount() {
            var $c = $('#dsFilterResultCount');
            if ($.isEmptyObject(activeFilters)) { $c.text(''); return; }
            var shown = srcTable.rows({ search: 'applied' }).count();
            var total = srcTable.rows().count();
            $c.text(shown + ' of ' + total + ' contacts');
        }

        $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
            if (settings.nTable.id !== 'srcDataTable') return true;
            if ($.isEmptyObject(activeFilters)) return true;
            var node = srcTable.row(dataIndex).node();
            if (!node) return true;
            var $r = $(node);
            for (var key in activeFilters) {
                var want = activeFilters[key];
                var have = ($r.attr('data-f-' + key) || '').toString();
                if (key === 'branding') {
                    if (have.split(',').indexOf(want) === -1) return false;
                } else if (CONTAINS_KEYS[key]) {
                    if (have.toLowerCase().indexOf(want.toLowerCase()) === -1) return false;
                } else if (TEXT_KEYS[key]) {
                    if (have.toLowerCase() !== want.toLowerCase()) return false;
                } else {
                    if (have !== want) return false;
                }
            }
            return true;
        });

        // Any filter change resets the selection — the header checkbox selects the
        // whole filtered set, so keeping ticks across a filter change would let a
        // bulk action hit rows that are no longer on screen.
        function applyFilters() {
            clearSrcSelection();
            rebuildActive(); srcTable.draw(); updateResultCount();
        }

        $('.pl-filter').on('change', applyFilters);

        var dsInputTimer;
        $('input.pl-filter').on('input', function () {
            clearTimeout(dsInputTimer);
            dsInputTimer = setTimeout(applyFilters, 250);
        });

        $('#dsClearFilters').on('click', function () {
            $('.pl-filter').val('');
            applyFilters();
        });

        $('#dsFilterHead').on('click', function () {
            $('#dsFilterPanel').toggleClass('is-collapsed');
        });

        /* Export to Excel (CSV) what is on screen: the list view's filtered and
           searched rows, or — on the board, which ignores those filters — every
           contact in the pipeline. Used by the filter panel's button and the
           header menu's Export. */
        function exportDsContacts() {
            var listActive = $('#srcListView').hasClass('is-active');
            var ids = [];
            srcTable.rows(listActive ? { search: 'applied' } : {}).nodes().to$().each(function () {
                var id = $(this).attr('data-id');
                if (id) ids.push(id);
            });
            if (!ids.length) { alert('No contacts to export.'); return; }
            var $form = $('<form>', { method: 'POST', action: '{{ route('admin.datasource.export') }}' });
            $form.append($('<input>', { type: 'hidden', name: '_token', value: '{{ csrf_token() }}' }));
            $form.append($('<input>', { type: 'hidden', name: 'ids', value: ids.join(',') }));
            $('body').append($form);
            $form.trigger('submit');
            $form.remove();
        }

        $('#dsExportBtn, #dsExportMenu').on('click', exportDsContacts);
    })();

    /* ── List filters: Country → State → City cascade (lazy) ─────────
       Same shared location JSON as the contact form (admin.location.*). Lazily
       initialised the first time the list view is shown, because select2 renders
       with a broken width when initialised on a hidden element. ---------------- */
    window.__dsInitLocationCascade = (function () {
        var initialized = false;
        return function () {
            if (initialized) return;
            if (!$('#ds_country_select').length || typeof $.fn.select2 === 'undefined') return;
            initialized = true;

            var ROUTES = {
                countries: '{{ route('admin.location.countries') }}',
                states:    '{{ route('admin.location.states') }}',
                cities:    '{{ route('admin.location.cities') }}',
            };
            var INDIA_COUNTRY_ID = 101;
            var $country = $('#ds_country_select');
            var $state   = $('#ds_state_select');
            var $city    = $('#ds_city_select');

            function setHidden(id, val) { var el = document.getElementById(id); if (el) el.value = val || ''; }
            function apply() { $('#ds_country').trigger('change'); }

            $country.select2({ placeholder: 'Any', allowClear: true, width: '100%' });
            $state.select2({ placeholder: 'Any', allowClear: true, width: '100%' });
            $city.select2({
                placeholder: 'Any', allowClear: true, width: '100%', minimumInputLength: 0,
                ajax: {
                    url: ROUTES.cities, dataType: 'json', delay: 300,
                    data: function (params) { return { state_id: $state.val(), q: params.term || '' }; },
                    processResults: function (data) { return { results: data.map(function (c) { return { id: c.name, text: c.name }; }) }; },
                    cache: false,
                },
            });

            var countriesCache = null;
            function loadCountries() {
                var fill = function (data) {
                    $country.empty().append(new Option('Any', '', false, false));
                    data.forEach(function (c) { $country.append(new Option(c.name, c.id, false, false)); });
                    $country.val('').trigger('change.select2');
                    loadStates(INDIA_COUNTRY_ID);
                };
                if (countriesCache) { fill(countriesCache); return; }
                $.getJSON(ROUTES.countries, function (data) { countriesCache = data; fill(data); });
            }
            function loadStates(countryId) {
                $state.empty().append(new Option('Any', '', false, false));
                if (!countryId) { $state.trigger('change.select2'); return; }
                $.getJSON(ROUTES.states, { country_id: countryId }, function (data) {
                    data.forEach(function (s) { $state.append(new Option(s.name, s.id, false, false)); });
                    $state.trigger('change.select2');
                });
            }

            $country.on('change', function () {
                var id = $(this).val();
                var name = $(this).find('option:selected').text();
                setHidden('ds_country', id && name !== 'Any' ? name : '');
                setHidden('ds_state', ''); setHidden('ds_city', '');
                $city.empty().val(null).trigger('change.select2');
                loadStates(id || INDIA_COUNTRY_ID);
                apply();
            });
            $state.on('change', function () {
                var name = $(this).find('option:selected').text();
                setHidden('ds_state', name && name !== 'Any' ? name : '');
                setHidden('ds_city', '');
                $city.empty().val(null).trigger('change.select2');
                apply();
            });
            $city.on('change', function () { setHidden('ds_city', $(this).val() || ''); apply(); });

            $('#dsClearFilters').on('click', function () {
                $country.val('').trigger('change.select2');
                $city.empty().val(null).trigger('change.select2');
                loadStates(INDIA_COUNTRY_ID);
            });

            loadCountries();
        };
    })();

    // If the list view is the saved/initial view, its select2 must init now.
    if (localStorage.getItem('srcView') === 'list' && window.__dsInitLocationCascade) {
        window.__dsInitLocationCascade();
    }

    /* ── Multi-select ─────────────────────────────────────────────────
       Selection is read off the DataTables row nodes rather than the document,
       because rows paged out of view are detached from the DOM. The header
       checkbox only ticks rows on the current page (page: 'current'), so
       bulk actions apply only to what's actually shown, not the whole
       filtered set across every page. --- */
    function srcFilteredRows() {
        return srcTable.rows({ page: 'current', search: 'applied' }).nodes().to$();
    }

    function srcSelectedIds() {
        return srcFilteredRows().find('.src-row-check:checked')
            .map(function () { return $(this).val(); }).get();
    }

    function clearSrcSelection() {
        var $all = srcTable.rows().nodes().to$();
        $all.find('.src-row-check').prop('checked', false);
        $all.removeClass('is-selected');
        $('#srcSelectAll').prop('checked', false).prop('indeterminate', false);
        $('#srcBulkBar').removeClass('is-visible');
    }

    function updateBulkBar() {
        var $rows = srcFilteredRows();
        var checkedCount = $rows.find('.src-row-check:checked').length;
        if (checkedCount > 0) {
            $('#srcBulkCount').text(checkedCount + ' source' + (checkedCount > 1 ? 's' : '') + ' selected');
            $('#srcBulkBar').addClass('is-visible');
        } else {
            $('#srcBulkBar').removeClass('is-visible');
        }

        var totalFiltered = $rows.find('.src-row-check').length;
        if (checkedCount === 0) {
            $('#srcSelectAll').prop('indeterminate', false).prop('checked', false);
        } else if (checkedCount === totalFiltered) {
            $('#srcSelectAll').prop('indeterminate', false).prop('checked', true);
        } else {
            $('#srcSelectAll').prop('indeterminate', true);
        }
    }

    $('#srcSelectAll').on('change', function () {
        var isChecked = $(this).is(':checked');
        var $rows = srcFilteredRows();
        $rows.find('.src-row-check').prop('checked', isChecked);
        $rows.toggleClass('is-selected', isChecked);
        updateBulkBar();
    });

    $(document).on('change', '.src-row-check', function () {
        $(this).closest('.src-row').toggleClass('is-selected', $(this).is(':checked'));
        updateBulkBar();
    });

    // Re-sync the header checkbox / counter after paging, sorting or filtering.
    srcTable.on('draw', function() {
        updateBulkBar();
    });

    $('#srcBulkClose').on('click', clearSrcSelection);

    $('#srcBulkDelete').on('click', function () {
        var ids = srcSelectedIds();
        if (!ids.length) return;

        Swal.fire({
            title: 'Are you sure?',
            text: ids.length + " contact" + (ids.length > 1 ? 's' : '') + " will be deleted. You won't be able to revert this!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#5955D1',
            cancelButtonColor: '#f34e4e',
            confirmButtonText: 'Yes, delete it!',
            cancelButtonText: 'No, cancel!',
            reverseButtons: true,
            customClass: {
                confirmButton: 'btn btn-primary px-4 py-2 ms-2',
                cancelButton: 'btn btn-danger px-4 py-2'
            },
            buttonsStyling: false
        }).then((result) => {
            if (result.isConfirmed) {
                var $btn = $(this);
                var originalText = $btn.html();
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

                $.ajax({
                    url: '{{ route("admin.datasource.bulk_delete") }}',
                    type: 'DELETE',
                    data: {
                        _token: '{{ csrf_token() }}',
                        // Sent joined: one input var, so large selections are not
                        // truncated by PHP's max_input_vars (default 1000).
                        contact_ids: ids.join(',')
                    },
                    success: function(res) {
                        if (res.success) {
                            location.reload();
                        } else {
                            Swal.fire('Error!', res.message || 'Bulk delete failed.', 'error');
                            $btn.prop('disabled', false).html(originalText);
                        }
                    },
                    error: function(xhr) {
                        Swal.fire('Error!', 'Error: ' + (xhr.responseJSON?.message || xhr.statusText), 'error');
                        $btn.prop('disabled', false).html(originalText);
                    }
                });
            }
        });
    });

    $('#srcBulkReassign').on('click', function (e) {
        e.stopPropagation();
        var ids = srcSelectedIds();
        if (ids.length === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'No contacts selected',
                text: 'Please select at least one contact.'
            });
            return;
        }
        new bootstrap.Modal(document.getElementById('bulkConvertModal')).show();
    });

    $('#bulkLeadPipeline').on('change', function() {
        var pId = $(this).val();
        var $stageSelect = $('#bulkLeadStage');
        $stageSelect.empty().append('<option value="">Select Stage</option>').prop('disabled', true);

        if (pId) {
            $.get('{{ url("pipelines") }}/' + pId + '/stages', function(stages) {
                $.each(stages, function(index, stage) {
                    $stageSelect.append('<option value="' + stage.id + '">' + stage.name + '</option>');
                });
                $stageSelect.prop('disabled', false);
            });
        }
    });

    $('#bulkConvertForm').on('submit', function(e) {
        e.preventDefault();
        var ids = srcSelectedIds();
        var data = {
            _token: '{{ csrf_token() }}',
            contact_ids: ids.join(','),
            pipeline_id: $('#bulkLeadPipeline').val(),
            stage_id: $('#bulkLeadStage').val()
        };

        var $btn = $(this).find('button[type="submit"]');
        $btn.prop('disabled', true).text('Converting...');

        $.post('{{ url("datasource/contacts/bulk-convert") }}', data, function(res) {
            if (res.success) {
                location.reload();
            } else {
                Swal.fire('Error!', res.message || 'Bulk conversion failed.', 'error');
                $btn.prop('disabled', false).text('Convert Selected');
            }
        }).fail(function(xhr) {
            Swal.fire('Error!', 'Error: ' + (xhr.responseJSON?.message || xhr.statusText), 'error');
            $btn.prop('disabled', false).text('Convert Selected');
        });
    });

    var savedView = localStorage.getItem('srcView');
    if (savedView === 'list') { showList(); } else { showBoard(); }

    $btnB.on('click', showBoard);
    $btnL.on('click', showList);

    /* ── Kanban Drag & Drop ── */
    var $deleteZone = $('#kanbanDeleteZone');

    $('.kanban-col-body').each(function () {
        new Sortable(this, {
            group: 'contacts',
            animation: 150,
            ghostClass: 'bg-light',
            onStart: function() {
                $deleteZone.addClass('is-visible');
            },
            onMove: function(evt) {
                if ($(evt.to).attr('id') === 'kanbanDeleteZone') {
                    $deleteZone.addClass('drag-over');
                } else {
                    $deleteZone.removeClass('drag-over');
                }
            },
            onEnd: function (evt) {
                $deleteZone.removeClass('is-visible').removeClass('drag-over');

                var contactId = $(evt.item).data('contact-id');
                var stageId   = $(evt.to).data('stage-id');

                if ($(evt.to).attr('id') === 'kanbanDeleteZone') {
                    return;
                }
                if (!contactId || !stageId) return;

                $.ajax({
                    url: '{{ url("datasource/contacts") }}/' + contactId + '/move',
                    type: 'PATCH',
                    data: {
                        _token: '{{ csrf_token() }}',
                        stage_id: stageId
                    },
                    success: function() {
                        console.log('Contact moved successfully');
                    }
                });
            }
        });
    });

    if (document.getElementById('kanbanDeleteZone')) {
        new Sortable(document.getElementById('kanbanDeleteZone'), {
            group: 'contacts',
            onAdd: function (evt) {
                var contactId = $(evt.item).data('contact-id');
                if (!contactId) return;

                Swal.fire({
                    title: 'Are you sure?',
                    text: "You won't be able to revert this!",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#5955D1',
                    cancelButtonColor: '#f34e4e',
                    confirmButtonText: 'Yes, delete it!',
                    cancelButtonText: 'No, cancel!',
                    reverseButtons: true,
                    customClass: {
                        confirmButton: 'btn btn-primary px-4 py-2 ms-2',
                        cancelButton: 'btn btn-danger px-4 py-2'
                    },
                    buttonsStyling: false
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: '{{ route("admin.datasource.bulk_delete") }}',
                            type: 'DELETE',
                            data: {
                                _token: '{{ csrf_token() }}',
                                contact_ids: [contactId]
                            },
                            success: function(res) {
                                if (res.success) {
                                    $(evt.item).remove();

                                    Swal.fire({
                                        title: 'Deleted!',
                                        text: 'Contact has been deleted.',
                                        icon: 'success',
                                        timer: 1500,
                                        showConfirmButton: false
                                    });
                                } else {
                                    Swal.fire('Error!', res.message || 'Delete failed.', 'error').then(() => {
                                        location.reload();
                                    });
                                }
                            },
                            error: function() {
                                Swal.fire('Error!', 'Error deleting contact.', 'error').then(() => {
                                    location.reload();
                                });
                            }
                        });
                    } else {
                        location.reload();
                    }
                });
            }
        });
    }

    /* ── Convert to Lead ── */
    $(document).on('click', '.convert-to-lead-btn', function() {
        var id = $(this).data('id');
        var name = $(this).data('name');
        $('#convertContactId').val(id);
        $('#leadTitle').val('Lead: ' + name);
        new bootstrap.Modal(document.getElementById('convertLeadModal')).show();
    });

    $('#leadPipeline').on('change', function() {
        var pId = $(this).val();
        var $stageSelect = $('#leadStage');
        $stageSelect.empty().append('<option value="">Select Stage</option>').prop('disabled', true);

        if (pId) {
            $.get('{{ url("pipelines") }}/' + pId + '/stages', function(stages) {
                $.each(stages, function(index, stage) {
                    $stageSelect.append('<option value="' + stage.id + '">' + stage.name + '</option>');
                });
                $stageSelect.prop('disabled', false);
            });
        }
    });

    $('#convertLeadForm').on('submit', function(e) {
        e.preventDefault();
        var contactId = $('#convertContactId').val();
        var data = {
            _token: '{{ csrf_token() }}',
            title: $('#leadTitle').val(),
            pipeline_id: $('#leadPipeline').val(),
            stage_id: $('#leadStage').val()
        };

        $.post('{{ url("datasource/contacts") }}/' + contactId + '/convert', data, function(res) {
            if (res.success) {
                location.reload(); // Refresh to hide the converted contact
            } else {
                Swal.fire('Error!', res.message || 'Failed to convert contact.', 'error');
            }
        }).fail(function(xhr) {
            Swal.fire('Error!', 'Error converting contact: ' + (xhr.responseJSON?.message || xhr.statusText), 'error');
        });
    });

    /* ── Manage Pipeline Logic ── */
    var manageSortable;
    $(document).on('click', '.manage-pipeline-btn', function(e) {
        e.preventDefault();
        var id = $(this).data('id');
        console.log('Manage Pipeline Clicked, ID:', id);

        if (!id) {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'No active pipeline found.'
            });
            return;
        }

        $.get('{{ url("datasource/pipelines") }}/' + id, function(res) {
            if (res.success) {
                $('#managePipelineId').val(res.pipeline.id);
                $('#managePipelineName').val(res.pipeline.name);
                var $container = $('#manageStagesContainer');
                $container.empty();

                if (res.pipeline.stages && res.pipeline.stages.length > 0) {
                    res.pipeline.stages.forEach(function(stage) {
                        $container.append(createStageRow(stage.id, stage.name));
                    });
                } else {
                    $container.append(createStageRow('', ''));
                }

                if (manageSortable) manageSortable.destroy();
                manageSortable = new Sortable($container[0], {
                    animation: 150,
                    handle: '.drag-handle',
                    ghostClass: 'bg-light'
                });

                var modalEl = document.getElementById('managePipelineModal');
                if (modalEl) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: res.message || 'Failed to load pipeline data.'
                });
            }
        }).fail(function(xhr) {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'Error loading pipeline: ' + (xhr.responseJSON?.message || xhr.statusText)
            });
        });
    });

    function createStageRow(id, name) {
        return `
            <div class="d-flex align-items-center gap-2 stage-row" data-id="${id || ''}">
                <div class="drag-handle" style="cursor: grab;">
                    <i class="fi fi-rr-menu-burger text-muted"></i>
                </div>
                <input type="text" class="form-control form-control-sm stage-name-input" value="${name}" placeholder="Stage Name">
                <button type="button" class="btn btn-link text-danger p-0 remove-stage-row">
                    <i class="fi fi-rr-cross-small"></i>
                </button>
            </div>
        `;
    }

    $('#addManageStageBtn').on('click', function() {
        $('#manageStagesContainer').append(createStageRow('', ''));
    });

    $(document).on('click', '.remove-stage-row', function() {
        $(this).closest('.stage-row').remove();
    });

    $('#managePipelineForm').on('submit', function(e) {
        e.preventDefault();
        var id = $('#managePipelineId').val();
        var stages = [];
        $('#manageStagesContainer .stage-row').each(function() {
            stages.push({
                id: $(this).attr('data-id'),
                name: $(this).find('.stage-name-input').val()
            });
        });

        var data = {
            _token: '{{ csrf_token() }}',
            name: $('#managePipelineName').val(),
            stages: stages
        };

        $.post('{{ url("datasource/pipelines") }}/' + id + '/update', data, function(res) {
            if (res.success) {
                location.reload();
            } else {
                Swal.fire('Error!', res.message, 'error');
            }
        }).fail(function(xhr) {
            Swal.fire('Error!', 'Error saving pipeline: ' + (xhr.responseJSON?.message || xhr.statusText), 'error');
        });
    });

    $(document).on('click', '.edit-source-btn', function () {
        var id   = $(this).data('id');
        var name = $(this).data('name');
        $('#editSourceForm').attr('action', '{{ route("admin.sources.index") }}/' + id);
        $('#editSourceName').val(name);
        var modal = new bootstrap.Modal(document.getElementById('editSourceModal'));
        modal.show();
    });

    $(document).on('submit', '.delete-form', function (e) {
        e.preventDefault();
        var form = this;

        Swal.fire({
            title: 'Are you sure?',
            text: "You won't be able to revert this!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#5955D1',
            cancelButtonColor: '#f34e4e',
            confirmButtonText: 'Yes, delete it!',
            cancelButtonText: 'No, cancel!',
            reverseButtons: true,
            customClass: {
                confirmButton: 'btn btn-primary px-4 py-2 ms-2',
                cancelButton: 'btn btn-danger px-4 py-2'
            },
            buttonsStyling: false
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });

    @if ($errors->any())
        var modal = new bootstrap.Modal(document.getElementById('addSourceModal'));
        modal.show();
    @endif

    /* Kanban drag-to-scroll */
    var $scroll = $('.kanban-board-scroll');
    var isDown = false, startX, scrollLeft;
    $scroll.on('mousedown', function (e) {
        isDown = true;
        startX = e.pageX - this.offsetLeft;
        scrollLeft = this.scrollLeft;
    });
    $(document).on('mouseup', function () { isDown = false; });
    $scroll.on('mousemove', function (e) {
        if (!isDown) return;
        e.preventDefault();
        var x    = e.pageX - this.offsetLeft;
        var walk = (x - startX) * 1.5;
        this.scrollLeft = scrollLeft - walk;
    });
});
</script>
@endpush

@include('admin.sources.partials.contact_panel')
@include('admin.sources.partials.ds_lead_panel')

@endsection
