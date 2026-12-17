@extends('admin.layouts.admin')

@section('title', 'Pipeline Management')

@push('css')
    <style>
        /* A card that just moved to the top of its stage because of new activity */
        .lead-mini-card.lmc-activity-flash { animation: lmcActivityFlash 2.4s ease; }
        @keyframes lmcActivityFlash { 0%, 50% { box-shadow: 0 0 0 2px var(--bs-primary), 0 4px 14px rgba(0,0,0,.12); } 100% { box-shadow: none; } }

        /* The lead just saved in the panel (?highlight_lead=): a ring that pulses, then fades out */
        .lead-mini-card.lmc-just-saved { animation: lmcJustSaved 6s ease-out forwards; position: relative; z-index: 2; }
        @keyframes lmcJustSaved {
            0%, 70% { box-shadow: 0 0 0 3px var(--bs-primary), 0 6px 20px rgba(0,0,0,.18); transform: scale(1.015); }
            15%, 45% { box-shadow: 0 0 0 5px var(--bs-primary), 0 6px 22px rgba(0,0,0,.22); transform: scale(1.015); }
            100% { box-shadow: none; transform: none; }
        }
        .lv-row.lmc-just-saved > td { animation: lvJustSaved 6s ease-out forwards; }
        @keyframes lvJustSaved { 0%, 70% { background-color: rgba(var(--bs-primary-rgb, 13, 110, 253), .18); } 100% { background-color: transparent; } }

        /* ================================================
                           PIPELINE PAGE
                        ================================================ */
        .pipeline-page {
            display: flex;
            flex-direction: column;
            height: calc(100vh - 70px);
            overflow: hidden;
        }

        /* ================================================
                           KANBAN BOARD
                        ================================================ */
        #kanbanView {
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
            scrollbar-color: rgba(100, 100, 200, 0.25) transparent;
            cursor: grab;
            user-select: none;
        }

        .kanban-board-scroll:active {
            cursor: grabbing;
        }

        .kanban-board-scroll::-webkit-scrollbar {
            height: 6px;
        }

        .kanban-board-scroll::-webkit-scrollbar-thumb {
            background: rgba(100, 100, 220, 0.18);
            border-radius: 10px;
        }

        .kanban-col {
            min-width: 220px;
            width: 220px;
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
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--bs-body-color);
            margin: 0;
        }

        .kanban-col-actions {
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        .btn-col-add {
            width: 22px;
            height: 22px;
            border-radius: 6px;
            background: rgba(140, 110, 255, 0.15);
            border: 1px solid rgba(140, 110, 255, 0.25);
            color: rgba(140, 110, 255, 0.9);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.2s, transform 0.15s;
            padding: 0;
            line-height: 1;
        }

        .btn-col-add:hover {
            background: rgba(140, 110, 255, 0.3);
            transform: scale(1.08);
            color: var(--bs-primary);
        }

        .btn-col-automation {
            width: 22px;
            height: 22px;
            border-radius: 6px;
            background: rgba(245, 166, 35, 0.12);
            border: 1px solid rgba(245, 166, 35, 0.28);
            color: rgba(213, 138, 10, 0.9);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            cursor: pointer;
            transition: background 0.2s, transform 0.15s;
            padding: 0;
            line-height: 1;
        }

        .btn-col-automation:hover {
            background: rgba(245, 166, 35, 0.25);
            transform: scale(1.08);
            color: #c47f00;
        }

        .lead-count-badge {
            /* Holds a stage total, not a rendered-card count, so it has to grow
               past three digits instead of clipping. */
            min-width: 22px;
            padding: 0 5px;
            height: 22px;
            border-radius: 6px;
            background: rgba(245, 166, 35, 0.12);
            border: 1px solid rgba(245, 166, 35, 0.28);
            color: rgba(213, 138, 10, 0.9);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
        }

        .vacation-banner {
            background: rgba(245, 158, 11, 0.10);
            border: 1px solid rgba(245, 158, 11, 0.35);
            color: #92400e;
            border-radius: 10px;
            padding: 12px 16px;
        }

        .vacation-banner .fi {
            color: #f59e0b;
        }

        .btn-col-settings {
            width: 22px;
            height: 22px;
            border-radius: 6px;
            background: rgba(100, 100, 200, 0.12);
            border: 1px solid rgba(100, 100, 200, 0.28);
            color: rgba(100, 100, 200, 0.9);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            cursor: pointer;
            transition: background 0.2s, transform 0.15s;
            padding: 0;
            line-height: 1;
        }

        .btn-col-settings:hover {
            background: rgba(100, 100, 200, 0.25);
            transform: scale(1.08);
            color: var(--bs-primary);
        }

        .form-control[readonly] {
            background-color: var(--bs-secondary-bg) !important;
            opacity: 0.8;
        }

        .btn-col-dots {
            width: 26px;
            height: 26px;
            border-radius: 6px;
            background: var(--bs-tertiary-bg);
            border: 1px solid var(--bs-border-color);
            color: var(--bs-secondary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            cursor: pointer;
            transition: background 0.2s;
            padding: 0;
        }

        .btn-col-dots:hover {
            background: var(--bs-secondary-bg);
            color: var(--bs-body-color);
        }

        /* "Load more" — the last item inside the column's scroller, so it is
           reached by scrolling to the end of the loaded cards. flex-shrink is
           pinned off so a full column can't squash it. */
        .kanban-col-more {
            flex: 0 0 auto;
            padding: 0.1rem 0 0.2rem;
            text-align: center;
        }

        .kanban-load-more-btn {
            width: 100%;
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), 0.08);
            border: 1px solid rgba(var(--bs-primary-rgb), 0.3);
            border-radius: 8px;
            padding: 5px 10px;
            cursor: pointer;
            transition: background 0.12s, border-color 0.12s;
        }

        .kanban-load-more-btn:hover:not(:disabled) {
            background: rgba(var(--bs-primary-rgb), 0.16);
            border-color: var(--bs-primary);
        }

        .kanban-load-more-btn:disabled {
            opacity: 0.55;
            cursor: default;
        }

        .kanban-col-body {
            flex: 1;
            padding: 0.4rem;
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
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

        .lead-mini-card {
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            padding: 0.4rem 0.5rem;
            cursor: pointer;
            transition: background 0.2s, border-color 0.2s, transform 0.15s;
        }

        .lead-mini-card:hover {
            background: rgba(140, 110, 255, 0.06);
            border-color: rgba(140, 110, 255, 0.3);
            transform: translateY(-1px);
        }

        /* Fresh lead nobody has worked yet: yellow. Once a team member takes
           any action on it (note, call, follow-up, message, stage move…):
           orange, and the activity moves it to the top of its stage
           (App\Services\LeadActioned). An unread WhatsApp / SMS reply
           (below) still wins, so a reply is never hidden. */
        .lead-mini-card.is-fresh {
            border-color: rgba(234, 179, 8, 0.55);
            border-left: 3px solid #eab308;
            background: rgba(250, 204, 21, 0.10);
        }

        .lead-mini-card.is-fresh:hover {
            background: rgba(250, 204, 21, 0.16);
            border-color: rgba(234, 179, 8, 0.75);
        }

        .lead-mini-card.is-actioned {
            border-color: rgba(249, 115, 22, 0.55);
            border-left: 3px solid #f97316;
            background: rgba(249, 115, 22, 0.08);
        }

        .lead-mini-card.is-actioned:hover {
            background: rgba(249, 115, 22, 0.14);
            border-color: rgba(249, 115, 22, 0.75);
        }

        /* Lead has an unread WhatsApp reply: green accent so it stands out on the
           board. Cleared once the user opens that lead's WhatsApp tab. */
        .lead-mini-card.has-unread-wa {
            border-color: rgba(37, 211, 102, 0.55);
            border-left: 3px solid #25d366;
            background: rgba(37, 211, 102, 0.06);
        }

        .lead-mini-card.has-unread-wa:hover {
            background: rgba(37, 211, 102, 0.1);
            border-color: rgba(37, 211, 102, 0.7);
        }

        .lv-row.has-unread-wa > td {
            background: rgba(37, 211, 102, 0.06);
        }

        /* Lead has an unread SMS reply (Messenger tab): indigo accent, so it is told apart from the green WhatsApp one. */
        .lead-mini-card.has-unread-sms {
            border-color: rgba(79, 70, 229, 0.55);
            border-left: 3px solid #4f46e5;
            background: rgba(79, 70, 229, 0.06);
        }

        .lead-mini-card.has-unread-sms:hover {
            background: rgba(79, 70, 229, 0.1);
            border-color: rgba(79, 70, 229, 0.7);
        }

        .lv-row.has-unread-sms > td {
            background: rgba(79, 70, 229, 0.06);
        }

        .lmc-sms-dot {
            display: inline-flex;
            align-items: center;
            color: #4f46e5;
            font-size: 0.8rem;
            line-height: 1;
            animation: lmcWaPulse 1.6s ease-in-out infinite;
        }

        /* Small pulsing WhatsApp glyph shown on flagged cards/rows. */
        .lmc-wa-dot {
            display: inline-flex;
            align-items: center;
            color: #25d366;
            font-size: 0.8rem;
            line-height: 1;
            animation: lmcWaPulse 1.6s ease-in-out infinite;
        }

        @keyframes lmcWaPulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.4; }
        }

        /* ── "Refine Audience" filters (board + list) ───────────────── */
        .pl-filter-toggle {
            position: relative;
            width: 40px;
            height: 40px;
            flex-shrink: 0;
            border-radius: 8px;
            border: 1px solid var(--bs-border-color);
            background: var(--bs-body-bg);
            color: var(--bs-secondary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 .125rem .25rem rgba(0, 0, 0, .075);
            transition: all 0.2s ease;
        }

        .pl-filter-toggle:hover,
        .pl-filter-toggle.active {
            border-color: var(--bs-primary);
            color: var(--bs-primary);
            background: rgba(140, 110, 255, 0.12);
        }

        .pl-filter-toggle .pl-filter-badge {
            position: absolute;
            top: -6px;
            right: -6px;
        }

        .pl-filter-panel {
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            background: var(--bs-body-bg);
            margin-bottom: 0.9rem;
            overflow: hidden;
        }

        .pl-filter-head {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.6rem 0.85rem;
            border-bottom: 1px solid var(--bs-border-color);
        }

        .pl-filter-head > i:first-child { color: var(--bs-primary); }

        .pl-filter-title {
            font-weight: 600;
            font-size: 0.82rem;
            color: var(--bs-heading-color, var(--bs-body-color));
        }

        .pl-filter-optional { font-size: 0.7rem; color: var(--bs-secondary-color); }

        .pl-filter-badge {
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
            font-weight: 700;
            color: #fff;
            background: var(--bs-primary);
            border-radius: 999px;
            line-height: 1;
        }

        .pl-filter-close {
            margin-left: auto;
            border: 0;
            background: transparent;
            color: var(--bs-secondary-color);
            font-size: 1rem;
            line-height: 1;
            padding: 2px;
            display: flex;
        }

        .pl-filter-close:hover { color: #e05656; }

        .pl-filter-body { padding: 0.85rem; }

        .pl-filter-hint {
            font-size: 0.72rem;
            color: var(--bs-secondary-color);
            margin: 0 0 0.6rem;
        }

        .pl-filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
            gap: 0.55rem 0.85rem;
        }

        .pl-filter-field { display: flex; flex-direction: column; gap: 0.2rem; }

        .pl-filter-label {
            font-size: 0.66rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            color: var(--bs-secondary-color);
            margin: 0;
        }

        .pl-filter-field .form-select-sm {
            font-size: 0.78rem;
            padding-top: 0.28rem;
            padding-bottom: 0.28rem;
        }

        .pl-filter-actions {
            margin-top: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.85rem;
        }

        .pl-filter-count { font-size: 0.72rem; color: var(--bs-secondary-color); }

        .pl-filter-clear {
            font-size: 0.74rem;
            color: #e05656;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 2px;
        }

        .pl-filter-clear:hover { text-decoration: underline; }

        .pl-filter-export {
            margin-right: auto;
            font-size: 0.74rem;
            font-weight: 600;
            color: #fff;
            background: #16a34a;
            border: 0;
            border-radius: 6px;
            padding: 0.32rem 0.7rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            cursor: pointer;
        }

        .pl-filter-export:hover { background: #15803d; }
        .pl-filter-export:disabled { opacity: 0.6; cursor: not-allowed; }

        .pl-filter-apply {
            min-width: 108px;
            font-size: 0.78rem;
            font-weight: 600;
            color: #fff;
            background: var(--bs-primary);
            border: 0;
            border-radius: 6px;
            padding: 0.4rem 0.9rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            cursor: pointer;
        }

        .pl-filter-apply:hover { background: #4844b8; }
        .pl-filter-apply:disabled { opacity: 0.85; cursor: progress; }
        .pl-filter-apply .spinner-border { display: none; width: 0.85rem; height: 0.85rem; border-width: 0.15em; }
        .pl-filter-apply.is-loading .spinner-border { display: inline-block; }
        .pl-filter-apply.is-loading .fi { display: none; }

        /* Search box: a spinner stands in for the icon while results load. */
        .search-sm .search-sm-spinner {
            display: none;
            position: absolute;
            left: 12px;
            top: 50%;
            margin-top: -0.4rem;
            width: 0.8rem;
            height: 0.8rem;
            border-width: 0.15em;
            color: var(--bs-primary);
            z-index: 4;
        }

        .search-sm.is-loading .search-sm-spinner { display: inline-block; }
        .search-sm.is-loading > i { display: none; }

        /* select2 location dropdowns sized to match the native .form-select-sm */
        .pl-filter-field .select2-container { width: 100% !important; }
        .pl-filter-field .select2-container--default .select2-selection--single {
            height: 31px;
            border: 1px solid var(--bs-border-color);
            border-radius: 0.375rem;
            background: var(--bs-body-bg);
        }
        .pl-filter-field .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 29px;
            font-size: 0.78rem;
            color: var(--bs-body-color);
            padding-left: 0.5rem;
        }
        .pl-filter-field .select2-container--default .select2-selection--single .select2-selection__arrow { height: 29px; }
        .pl-filter-field .select2-container--default .select2-selection--single .select2-selection__placeholder { color: var(--bs-secondary-color); }


        .lmc-contact {
            font-size: 0.7rem;
            font-weight: 600;
            color: var(--bs-body-color);
            margin-bottom: 0.18rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* Phone line with its one-click copy button. */
        .lmc-phone {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .lmc-phone small {
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .lmc-copy-phone {
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 1px 4px;
            border: 0;
            border-radius: 4px;
            background: transparent;
            color: var(--bs-secondary-color);
            font-size: 0.68rem;
            line-height: 1;
            cursor: pointer;
        }

        .lmc-copy-phone:hover {
            color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), 0.12);
        }

        .lmc-copy-phone.is-copied,
        .lmc-copy-phone.is-copied:hover {
            color: #28a745;
            background: rgba(40, 167, 69, 0.12);
            font-weight: 700;
        }

        .lmc-company {
            font-size: 0.65rem;
            color: var(--bs-secondary-color);
            margin-bottom: 0.18rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .lmc-lead-title {
            font-size: 0.68rem;
            font-weight: 600;
            color: var(--bs-primary);
            margin-bottom: 0.3rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .lmc-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.3rem;
        }

        .lmc-value {
            font-size: 0.65rem;
            color: var(--bs-secondary-color);
        }

        .lmc-tasks {
            font-size: 0.65rem;
            color: #f5a623;
        }

        /* Sortable drag ghost */
        .lead-mini-card.sortable-ghost {
            opacity: 0.35;
            border: 2px dashed var(--bs-primary);
        }

        .lead-mini-card.sortable-drag {
            opacity: 0.95;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
        }

        /* ================================================
                           VIEW TOGGLE
                        ================================================ */
        .view-toggle-group {
            display: flex;
            align-items: center;
            background: var(--bs-tertiary-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            padding: 4px;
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
            box-shadow: 0 2px 6px rgba(var(--bs-primary-rgb), 0.35);
        }

        .view-toggle-btn:not(.active):hover {
            background: rgba(140, 110, 255, 0.12);
            color: var(--bs-primary);
        }

        /* Priority Highlights - Removed side border as requested */
        .badge-sm-priority {
            font-size: 0.6rem !important;
            padding: 2px 4px !important;
            border-radius: 4px !important;
            font-weight: 700 !important;
            letter-spacing: 0.02em;
            white-space: nowrap;
            flex-shrink: 0;
            height: 16px;
            line-height: 12px;
            display: inline-flex;
            align-items: center;
            border: 1px solid transparent;
        }

        /* ================================================
                           LIST VIEW
                        ================================================ */
        #listView {
            flex: 1;
            overflow: hidden;
            display: none;
        }

        #listView.is-active {
            display: flex;
            flex-direction: column;
        }

        .list-view-scroll {
            flex: 1;
            overflow-y: auto;
            overflow-x: auto;
            scrollbar-width: thin;
            scrollbar-color: rgba(100, 100, 200, 0.25) transparent;
        }

        .list-view-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 700px;
        }

        .list-view-table thead th {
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

        .list-view-table tbody tr {
            cursor: pointer;
            transition: background 0.15s;
        }

        .list-view-table tbody tr:hover td {
            background: rgba(140, 110, 255, 0.06);
        }

        .list-view-table tbody td {
            font-size: 0.8rem;
            padding: 0.5rem 0.9rem;
            border-bottom: 1px solid var(--bs-border-color);
            vertical-align: middle;
            color: var(--bs-body-color);
        }

        .list-view-table .lv-lead-title {
            color: var(--bs-primary);
            font-weight: 600;
        }

        /* Checkbox column — cells are generated by DataTables now, so the width
           and padding that used to sit inline on the <td> live here. */
        .list-view-table td.lv-check-cell {
            padding-right: 0;
            width: 36px;
        }

        .list-view-table .lv-stage-badge {
            display: inline-block;
            padding: 0.18rem 0.55rem;
            border-radius: 20px;
            font-size: 0.68rem;
            font-weight: 600;
            background: rgba(140, 110, 255, 0.12);
            color: var(--bs-primary);
            white-space: nowrap;
        }

        /* Search Input Styling */
        .search-sm {
            position: relative;
            display: flex;
            align-items: center;
        }

        .search-sm .form-control {
            padding-left: 35px !important;
            border-radius: 8px !important;
            height: 40px;
        }

        .search-sm i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--bs-secondary-color);
            pointer-events: none;
            z-index: 4;
            font-size: 14px;
        }

        .list-view-table .lv-tasks-none {
            color: #f5a623;
        }

        .list-view-empty {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 3rem 1rem;
            text-align: center;
        }

        /*  List view checkbox  */
        .lv-checkbox {
            width: 15px;
            height: 15px;
            cursor: pointer;
            accent-color: var(--bs-primary);
        }

        .lv-row.is-selected td {
            background: rgba(var(--bs-primary-rgb), 0.06);
        }

        /*  Bulk Action Bar  */
        #lvBulkBar {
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

        #lvBulkBar.is-visible {
            bottom: 24px;
        }

        .lv-bulk-count {
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--bs-body-color);
            min-width: 70px;
        }

        .lv-bulk-actions {
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        .lv-bulk-btn {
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
        }

        .lv-bulk-btn:hover {
            transform: translateY(-1px);
        }

        .lv-bulk-done {
            background: rgba(39, 174, 96, 0.12);
            color: #27ae60;
            border-color: rgba(39, 174, 96, 0.25);
        }

        .lv-bulk-done:hover {
            background: rgba(39, 174, 96, 0.22);
        }

        .lv-bulk-reassign {
            background: rgba(var(--bs-primary-rgb), 0.1);
            color: var(--bs-primary);
            border-color: rgba(var(--bs-primary-rgb), 0.25);
        }

        .lv-bulk-reassign:hover {
            background: rgba(var(--bs-primary-rgb), 0.2);
        }

        .lv-bulk-stage {
            background: rgba(245, 166, 35, 0.1);
            color: #d4890a;
            border-color: rgba(245, 166, 35, 0.25);
        }

        .lv-bulk-stage:hover {
            background: rgba(245, 166, 35, 0.2);
        }

        .lv-bulk-pipeline {
            background: rgba(23, 162, 184, 0.1);
            color: #138496;
            border-color: rgba(23, 162, 184, 0.25);
        }

        .lv-bulk-pipeline:hover {
            background: rgba(23, 162, 184, 0.2);
        }

        .lv-bulk-delete {
            background: rgba(231, 76, 60, 0.1);
            color: #e74c3c;
            border-color: rgba(231, 76, 60, 0.25);
        }

        .lv-bulk-delete:hover {
            background: rgba(231, 76, 60, 0.22);
        }

        .lv-bulk-clear {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            border: 1px solid var(--bs-border-color);
            background: var(--bs-tertiary-bg);
            color: var(--bs-secondary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            cursor: pointer;
            margin-left: 0.2rem;
            transition: background 0.15s;
        }

        .lv-bulk-clear:hover {
            background: var(--bs-secondary-bg);
        }


        .dropdown-menu-dark-kanban {
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            padding: 0.3rem 0;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15);
            min-width: 150px;
        }

        .dropdown-menu-dark-kanban .dropdown-item {
            color: var(--bs-body-color);
            font-size: 0.8rem;
            padding: 0.4rem 1rem;
            transition: background 0.15s;
        }

        .dropdown-menu-dark-kanban .dropdown-item:hover {
            background: rgba(140, 110, 255, 0.15);
            color: var(--bs-body-color);
        }

        .dropdown-menu-dark-kanban .dropdown-divider {
            border-color: var(--bs-border-color);
        }

        .btn-col-settings::after {
            display: none !important;
        }

        /* Automation Steps Styling */
        .automation-step {
            position: relative;
            padding: 1.25rem;
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 12px;
            margin-bottom: 1rem;
            border-left: 4px solid var(--bs-primary);
            transition: transform 0.2s, box-shadow 0.2s;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .automation-step.is-whatsapp {
            border-left-color: #28a745;
        }

        .automation-step:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .automation-step-badge {
            position: absolute;
            left: -12px;
            top: -10px;
            width: 26px;
            height: 26px;
            background: var(--bs-primary);
            color: #fff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 700;
            box-shadow: 0 2px 4px rgba(var(--bs-primary-rgb), 0.3);
        }

        .btn-remove-step {
            position: absolute;
            top: 10px;
            right: 10px;
            width: 20px;
            height: 20px;
            background: #ef4444;
            border-radius: 4px;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
        }

        .automation-step label {
            font-size: 0.75rem;
            color: #64748b;
            margin-bottom: 0.25rem;
        }

        /* The "loading" indicator shown while a page of leads is fetched.
           DataTables 2's Bootstrap 5 integration tags it `dt-processing card`,
           and this theme's .card carries `height: calc(100% - gutter)` — on an
           absolutely-positioned element that resolves against the scroll
           container, so the indicator became a full-height opaque white band
           straight down the middle of the table on every page change.

           Overriding height/display is the part that actually matters; the
           rest just makes it read as a loading pill. The loader dots need a
           colour too: theirs is `rgb(var(--dt-row-selected))`, a variable this
           theme never defines, which invalidates the declaration and leaves
           them invisible — which is why the band looked blank rather than
           like something in progress. */
        div.dt-processing.card {
            height: auto;
            min-height: 0;
            display: block;
            width: 132px;
            margin: -26px 0 0 -66px;
            padding: 9px 16px 4px;
            border-radius: 999px;
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.14);
            color: var(--bs-secondary-color);
            font-size: 0.72rem;
            font-weight: 600;
            line-height: 1.2;
        }

        div.dt-processing.card > div:last-child {
            height: 13px;
            margin: 0.45em auto 0;
        }

        div.dt-processing.card > div:last-child > div {
            background: var(--bs-primary);
        }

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
            display: none;
        }

        /* Lead Tags */
        .lead-tag-badge {
            font-size: 0.62rem;
            font-weight: 600;
            padding: 1px 6px;
            border-radius: 4px;
            margin-right: 4px;
            display: inline-block;
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }

        /*  Split View Modal  */
        /*  Follow-up Feed Modal  */
        .followup-feed-container {
            background-color: var(--bs-body-bg);
            height: 70vh;
            /* Fixed height for modal content */
            display: flex;
            flex-direction: column;
            overflow: hidden;
            /* Container itself doesn't scroll, inner area does */
            padding: 0;
        }

        .fc-scroll-area {
            flex: 1;
            overflow-y: auto;
            padding: 1.5rem;
        }

        .fc-sticky-bottom {
            position: sticky;
            bottom: 0;
            background: var(--bs-body-bg);
            border-top: 1px solid var(--bs-border-color);
            padding: 1rem 1.5rem;
            box-shadow: 0 -4px 12px rgba(0, 0, 0, 0.05);
            z-index: 10;
        }

        .fc-card {
            display: flex;
            gap: 1rem;
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 4px;
            padding: 1.25rem;
            margin-bottom: 1rem;
            position: relative;
        }

        [data-bs-theme="dark"] .fc-card {
            background: var(--bs-secondary-bg);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
        }

        .fc-icon-col {
            flex-shrink: 0;
            padding-top: 2px;
        }

        .fc-icon {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            background: transparent;
        }

        .fc-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .fc-meta {
            font-size: 0.75rem;
            color: #8c9096;
            margin-bottom: 4px;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .fc-title {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--bs-body-color);
            display: flex;
            align-items: center;
            gap: 5px;
            flex-wrap: wrap;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .fc-desc {
            font-size: 0.85rem;
            color: var(--bs-secondary-color);
            overflow-wrap: anywhere;
            word-break: break-all;
            max-height: 70px;
            overflow-y: auto;
            scrollbar-width: thin;
            padding-right: 4px;
        }

        .fc-desc::-webkit-scrollbar {
            width: 4px;
        }

        .fc-desc::-webkit-scrollbar-track {
            background: transparent;
        }

        .fc-desc::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.1);
            border-radius: 10px;
        }

        .fc-desc::-webkit-scrollbar-thumb:hover {
            background: rgba(0, 0, 0, 0.2);
        }

        .fc-strikethrough {
            text-decoration: line-through;
            color: #8c9096;
            font-weight: normal;
        }

        #leadDetailPopupModal .modal-xl {
            max-width: 1300px;
            width: 95%;
        }

        .fc-desc-wrapper {
            position: relative;
            margin-top: 5px;
        }

        .fc-copy-btn {
            position: absolute;
            top: 5px;
            right: 5px;
            z-index: 10;
            color: var(--bs-primary);
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 4px;
            padding: 3px 7px;
            cursor: pointer;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
        }

        [data-bs-theme="dark"] .fc-copy-btn {
            background: var(--bs-secondary-bg);
            color: #a78bfa;
        }

        .fc-copy-btn:hover {
            background: var(--bs-primary);
            color: #fff;
            border-color: var(--bs-primary);
        }

        /* Copy confirmation lives on the button itself, then reverts */
        .fc-copy-btn.is-copied {
            width: auto;
            padding: 3px 8px;
            gap: 4px;
            background: #e8f7ee;
            border-color: #28a745;
            color: #28a745;
            cursor: default;
        }

        .fc-copy-btn.is-copied:hover {
            background: #e8f7ee;
            border-color: #28a745;
            color: #28a745;
        }

        .fc-copy-btn .fc-copy-label {
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: .2px;
            white-space: nowrap;
        }

        [data-bs-theme="dark"] .fc-copy-btn.is-copied,
        [data-bs-theme="dark"] .fc-copy-btn.is-copied:hover {
            background: rgba(40, 167, 69, .15);
            border-color: #28a745;
            color: #4ade80;
        }

        /* Statuses */
        .fc-card.is-completed .fc-icon {
            border: 1px solid #28a745;
        }

        /* Kanji Kanban Drop Zones */
        #kanbanDropZones {
            position: fixed;
            bottom: -110px;
            left: 0;
            width: 100%;
            height: 90px;
            background: var(--bs-body-bg);
            border-top: 1px solid var(--bs-border-color);
            display: flex;
            align-items: stretch;
            justify-content: center;
            z-index: 2000;
            transition: bottom 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
            box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.1);
        }

        #kanbanDropZones.is-visible {
            bottom: 0;
        }

        .kanban-drop-zone {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 5px;
            font-weight: 700;
            font-size: 0.85rem;
            letter-spacing: 0.05em;
            transition: background 0.2s, transform 0.2s;
            position: relative;
            cursor: pointer;
        }

        .kanban-drop-zone::before {
            content: '';
            position: absolute;
            top: 0;
            left: 10%;
            right: 10%;
            height: 4px;
            border-radius: 0 0 4px 4px;
        }

        .kdz-delete {
            color: #e74c3c;
        }

        .kdz-delete::before {
            background: #e74c3c;
        }

        .kdz-delete.drag-over {
            background: rgba(231, 76, 60, 0.1) !important;
        }

        .kdz-lost {
            color: #6c757d;
        }

        .kdz-lost::before {
            background: #6c757d;
        }

        .kdz-lost.drag-over {
            background: rgba(108, 117, 125, 0.1) !important;
        }

        .kdz-won {
            color: #27ae60;
        }

        .kdz-won::before {
            background: #27ae60;
        }

        .kdz-won.drag-over {
            background: rgba(39, 174, 96, 0.1) !important;
        }

        .kanban-drop-zone i {
            font-size: 1.3rem;
            margin-bottom: 2px;
        }

        color: #28a745;
        }

        /* Overdue - Grey */
        .fc-card.is-overdue {
            border: 1px solid #adb5bd;
            background-color: rgba(173, 181, 189, 0.05);
            opacity: 0.9;
        }

        [data-bs-theme="dark"] .fc-card.is-overdue {
            background-color: rgba(173, 181, 189, 0.1);
        }

        .fc-card.is-overdue .fc-icon {
            border: 1px solid #adb5bd;
            color: #adb5bd;
        }

        /* Today - Strong Green Highlight */
        .fc-card.is-today-highlight {
            border: 2px solid #28a745;
            background-color: rgba(40, 167, 69, 0.03);
            box-shadow: 0 4px 15px rgba(40, 167, 69, 0.1);
            transform: scale(1.01);
            z-index: 2;
        }

        [data-bs-theme="dark"] .fc-card.is-today-highlight {
            background-color: rgba(40, 167, 69, 0.1);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
        }

        .fc-card.is-today-highlight .fc-icon {
            background: #28a745;
            color: #fff;
            border: 1px solid #28a745;
        }

        /* Future - Blue/Purple */
        .fc-card.is-future {
            border: 1px solid var(--bs-primary);
            background-color: rgba(var(--bs-primary-rgb), 0.03);
        }

        [data-bs-theme="dark"] .fc-card.is-future {
            background-color: rgba(var(--bs-primary-rgb), 0.1);
        }

        .fc-card.is-future .fc-icon {
            border: 1px solid var(--bs-primary);
            color: var(--bs-primary);
        }

        .fc-card .fc-badge-today {
            position: absolute;
            top: -10px;
            right: 20px;
            background: #28a745;
            color: #fff;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
        }

        /* Action Row inside Pending/Today */
        .fc-action-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 8px;
        }

        .fc-input {
            flex: 1;
            padding: 8px 12px;
            border: 1px solid var(--bs-border-color);
            border-radius: 4px;
            font-size: 0.85rem;
            background: var(--bs-body-bg);
            color: var(--bs-body-color);
        }

        .fc-input:focus {
            outline: none;
            border-color: var(--bs-primary);
        }

        .btn-fc-complete {
            background-color: var(--bs-primary);
            color: #fff;
            border: none;
            border-radius: 4px;
            padding: 8px 16px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }

        .btn-fc-complete:hover {
            background-color: #4a46b5;
        }

        /* Options Row */
        .fc-options-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 10px;
            font-size: 0.8rem;
            color: var(--bs-secondary-color);
            flex-wrap: wrap;
        }

        .fc-options-row select {
            border: 1px solid var(--bs-border-color);
            padding: 4px 8px;
            border-radius: 4px;
            background: var(--bs-body-bg);
            color: var(--bs-body-color);
            outline: none;
            font-size: 0.75rem;
        }

        .fc-btn-link {
            border: none;
            background: transparent;
            color: var(--bs-primary);
            cursor: pointer;
            padding: 0;
            font-weight: 500;
            transition: opacity 0.2s;
        }

        .fc-btn-link:hover {
            opacity: 0.8;
            text-decoration: underline;
        }

        .fc-delete {
            margin-left: auto;
            /* push to the right */
        }

        /* ============ Manage Pipeline Responsibles multi-select ============ */
        .edit-pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple {
            min-height: 40px;
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            background: var(--bs-body-bg);
            padding: 3px 6px;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .edit-pipeline-responsibles-wrap .select2-container--default.select2-container--focus .select2-selection--multiple,
        .edit-pipeline-responsibles-wrap .select2-container--default.select2-container--open .select2-selection--multiple {
            border-color: var(--bs-primary);
            box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.15);
        }
        .edit-pipeline-responsibles-wrap .select2-container .select2-selection--multiple .select2-selection__rendered {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            padding: 2px 4px;
        }
        .edit-pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: linear-gradient(135deg, rgba(var(--bs-primary-rgb), 0.12), rgba(140, 110, 255, 0.12));
            border: 1px solid rgba(var(--bs-primary-rgb), 0.25);
            color: var(--bs-body-color);
            border-radius: 999px;
            padding: 3px 26px 3px 6px;
            margin: 0;
            font-size: 0.78rem;
            line-height: 1.3;
            max-width: 100%;
        }
        .edit-pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__display {
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        .edit-pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
            position: absolute !important;
            left: auto !important;
            right: 4px !important;
            top: 50% !important;
            transform: translateY(-50%);
            width: 18px;
            height: 18px;
            border: none !important;
            border-radius: 50%;
            background: transparent !important;
            color: var(--bs-secondary-color);
            font-size: 14px;
            line-height: 1;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 !important;
            margin: 0 !important;
            cursor: pointer;
            transition: background-color .15s ease, color .15s ease;
        }
        .edit-pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove > span {
            display: inline-block;
            line-height: 1;
            margin-top: -2px;
        }
        .edit-pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
            color: #fff !important;
            background-color: var(--bs-danger) !important;
        }
        .edit-pipeline-responsibles-wrap .pr-avatar {
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--bs-primary), #8c6eff);
            color: #fff;
            font-size: 0.66rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            text-transform: uppercase;
        }
        .edit-pipeline-responsibles-wrap .pr-name {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            max-width: 180px;
        }

        .select2-container--edit-pipeline-responsibles .select2-dropdown {
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
            overflow: hidden;
            background: var(--bs-body-bg);
            z-index: 1060;
        }
        .select2-container--edit-pipeline-responsibles .select2-search--dropdown {
            padding: 8px;
            border-bottom: 1px solid var(--bs-border-color);
        }
        .select2-container--edit-pipeline-responsibles .select2-search--dropdown .select2-search__field {
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 0.85rem;
            outline: none;
            background: var(--bs-secondary-bg);
            color: var(--bs-body-color);
        }
        .select2-container--edit-pipeline-responsibles .select2-search--dropdown .select2-search__field:focus {
            border-color: var(--bs-primary);
            box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.15);
        }
        .select2-container--edit-pipeline-responsibles .select2-results__options {
            max-height: 240px;
        }
        .select2-container--edit-pipeline-responsibles .select2-results__option {
            padding: 8px 12px;
            font-size: 0.85rem;
            color: var(--bs-body-color);
        }
        .select2-container--edit-pipeline-responsibles .select2-results__option--highlighted[aria-selected] {
            background-color: rgba(var(--bs-primary-rgb), 0.1);
            color: var(--bs-body-color);
        }
        .select2-container--edit-pipeline-responsibles .select2-results__option[aria-selected=true] {
            background-color: rgba(var(--bs-primary-rgb), 0.18);
            color: var(--bs-body-color);
            font-weight: 600;
        }
        .select2-container--edit-pipeline-responsibles .pr-result {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            min-width: 0;
        }
        .select2-container--edit-pipeline-responsibles .pr-result .pr-avatar {
            width: 30px;
            height: 30px;
            font-size: 0.76rem;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--bs-primary), #8c6eff);
            color: #fff;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            text-transform: uppercase;
        }
        .select2-container--edit-pipeline-responsibles .pr-result .pr-meta {
            display: flex;
            flex-direction: column;
            min-width: 0;
            line-height: 1.2;
        }
        .select2-container--edit-pipeline-responsibles .pr-result .pr-meta .pr-name {
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--bs-body-color);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .select2-container--edit-pipeline-responsibles .pr-result .pr-meta .pr-email {
            font-size: 0.72rem;
            color: var(--bs-secondary-color);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
    </style>
@endpush

@section('content')

    {{-- ===================== MANAGE PIPELINE MODAL ===================== --}}
    @if (auth()->user()->can('pipeline.manage') ||
            auth()->user()->can('pipeline.edit'))
        <div class="modal fade" id="managePipelineModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header py-3">
                        <h5 class="modal-title">Manage Pipeline</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form id="managePipelineForm">
                            @can('pipeline.edit')
                                <div class="mb-3">
                                    <label for="editPipelineName" class="form-label">Pipeline Name</label>
                                    <input type="text" class="form-control" id="editPipelineName"
                                        value="{{ $pipeline->name ?? '' }}" required>
                                    <div id="editPipelineNameError" class="invalid-feedback d-block mb-2"></div>
                                </div>
                            @else
                                <div class="mb-3">
                                    <label class="form-label">Pipeline Name</label>
                                    <input type="text" class="form-control bg-light" value="{{ $pipeline->name ?? '' }}"
                                        readonly>
                                    <input type="hidden" id="editPipelineName" value="{{ $pipeline->name ?? '' }}">
                                </div>
                            @endcan
                            @canany(['pipeline.stage.create', 'pipeline.stage.update', 'pipeline.stage.delete',
                                'pipeline.stage.change-position'])
                                <hr>
                                <h6>Stages</h6>
                                @if ($pipeline && $pipeline->is_master)
                                    <div id="editStagesContainer" class="mb-2">
                                        @if ($pipeline)
                                            @foreach ($pipeline->stages as $stage)
                                                <div class="d-flex align-items-center gap-2 mb-2 edit-stage-row"
                                                    data-stage-id="{{ $stage->id }}">
                                                    @can('pipeline.stage.change-position')
                                                        <div class="drag-handle cursor-move"><i
                                                                class="fi fi-rr-menu-burger text-muted"></i></div>
                                                    @endcan
                                                    <input type="text" class="form-control form-control-sm edit-stage-name"
                                                        value="{{ $stage->name }}"
                                                        @cannot('pipeline.stage.update') readonly @endcannot>
                                                    @can('pipeline.stage.delete')
                                                        <a href="javascript:void(0);" class="text-danger remove-edit-stage-btn"><i
                                                                class="fi fi-rr-cross-small"></i></a>
                                                    @endcan
                                                </div>
                                            @endforeach
                                        @endif
                                    </div>
                                    <div id="editStagesError" class="invalid-feedback d-block mb-2"></div>
                                    @can('pipeline.stage.create')
                                        <button type="button" class="btn btn-sm btn-subtle-primary w-100" id="addEditStageBtn">
                                            <i class="fi fi-rr-plus me-1"></i> Add Stage
                                        </button>
                                    @endcan
                                @else
                                    <div id="editStagesContainer" class="mb-2">
                                        @if ($pipeline)
                                            @foreach ($pipeline->stages as $stage)
                                                <div class="d-flex align-items-center gap-2 mb-2 edit-stage-row"
                                                    data-stage-id="{{ $stage->id }}">
                                                    @can('pipeline.stage.change-position')
                                                        <div class="drag-handle cursor-move"><i
                                                                class="fi fi-rr-menu-burger text-muted"></i></div>
                                                    @endcan
                                                    <input type="text" class="form-control form-control-sm edit-stage-name"
                                                        value="{{ $stage->name }}"
                                                        @cannot('pipeline.stage.update') readonly @endcannot>
                                                    @can('pipeline.stage.delete')
                                                        <a href="javascript:void(0);" class="text-danger remove-edit-stage-btn"><i
                                                                class="fi fi-rr-cross-small"></i></a>
                                                    @endcan
                                                </div>
                                            @endforeach
                                        @endif
                                    </div>
                                    <div id="editStagesError" class="invalid-feedback d-block mb-2"></div>
                                    @can('pipeline.stage.create')
                                        <button type="button" class="btn btn-sm btn-subtle-primary w-100" id="addEditStageBtn">
                                            <i class="fi fi-rr-plus me-1"></i> Add Stage
                                        </button>
                                    @endcan
                                @endif
                            @endcanany

                            @can('pipeline.edit')
                                @if ($pipeline)
                                    @php
                                        $currentResponsibleIds = $pipeline->responsibleUsers
                                            ? $pipeline->responsibleUsers->pluck('id')->toArray()
                                            : [];
                                    @endphp
                                    <hr>
                                    <div class="mb-2 edit-pipeline-responsibles-wrap">
                                        <label class="form-label d-flex align-items-center gap-1" for="editPipelineResponsibles">
                                            <i class="fi fi-rr-users text-primary"></i>
                                            <span>Responsible Users</span>
                                            @if ($pipeline->is_master)
                                                <span class="badge bg-subtle-secondary text-secondary ms-1">Disabled for Master Pipeline</span>
                                            @endif
                                        </label>
                                        <select id="editPipelineResponsibles" class="edit-pipeline-responsibles-select" multiple="multiple" data-placeholder="Search & select users..." @if ($pipeline->is_master) disabled @endif>
                                            @isset($users)
                                                @foreach ($users as $u)
                                                    <option value="{{ $u->id }}"
                                                        data-name="{{ $u->name }}"
                                                        data-email="{{ $u->email }}"
                                                        @if(in_array($u->id, $currentResponsibleIds)) selected @endif>{{ $u->name }}</option>
                                                @endforeach
                                            @endisset
                                        </select>
                                        <div id="editPipelineResponsiblesError" class="invalid-feedback d-block"></div>
                                    </div>
                                @endif
                            @endcan
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary ms-2" id="savePipelineChangesBtn">Save
                            Changes</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ===================== ADD SUB PIPELINE MODAL ===================== --}}
    @can('pipeline.create')
        <div class="modal fade" id="addSubPipelineModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header py-3">
                        <h5 class="modal-title">Add Sub Pipeline</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form id="addSubPipelineForm">
                            <div class="mb-3">
                                <label for="subPipelineName" class="form-label">Pipeline Name</label>
                                <input type="text" class="form-control" id="subPipelineName" required>
                                <div id="subPipelineNameError" class="invalid-feedback d-block mb-2"></div>
                            </div>
                            <div class="mb-2 sub-pipeline-responsibles-wrap">
                                <label class="form-label d-flex align-items-center gap-1" for="subPipelineResponsibles">
                                    <i class="fi fi-rr-users text-primary"></i>
                                    <span>Assign Employee</span>
                                </label>
                                <select id="subPipelineResponsibles" class="edit-pipeline-responsibles-select" multiple="multiple" data-placeholder="Search & select users...">
                                    @isset($users)
                                        @foreach ($users as $u)
                                            <option value="{{ $u->id }}" data-name="{{ $u->name }}" data-email="{{ $u->email }}">{{ $u->name }}</option>
                                        @endforeach
                                    @endisset
                                </select>
                                <div id="subPipelineResponsiblesError" class="invalid-feedback d-block"></div>
                            </div>
                            <hr>
                            <div class="mb-2">
                                <label class="form-label">Stages</label>
                                <div id="subPipelineStagesContainer" class="mb-2"></div>
                                <div id="subPipelineStagesError" class="invalid-feedback d-block mb-2"></div>
                                <button type="button" class="btn btn-sm btn-subtle-primary w-100" id="addSubPipelineStageBtn">
                                    <i class="fi fi-rr-plus me-1"></i> Add Stage
                                </button>
                                <div class="form-text mt-1">Leave empty to copy the Master Pipeline's stages instead.</div>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary ms-2" id="createSubPipelineBtn">Create</button>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    {{-- Cloned into each follow-up step's "Insert:" row by createAutomationStep(). --}}
    <template id="productVariableTemplate">@include('admin.partials.product_variable_select')</template>

    {{-- ===================== STAGE SETTINGS MODAL ===================== --}}
    <div class="modal fade" id="stageSettingsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-3">
                    <h5 class="modal-title" id="stageModalTitle">Stage Settings: <span id="settingStageName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="stageSettingsForm">
                        <input type="hidden" id="settingStageId">

                        <div class="row">
                            <div class="col-md-6 mb-3" id="leadLimitGroup">
                                <label for="leadLimit" class="form-label">Lead Limit</label>
                                <input type="number" class="form-control" id="leadLimit" value="50"
                                    placeholder="Enter lead limit">
                                <div id="error-lead_limit" class="invalid-feedback"></div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label for="followupType" class="form-label">Followup Type</label>
                                <select class="form-select" id="followupType" disabled>
                                    <option value="">Select Followup Type</option>
                                    <option value="call">Call Followup</option>
                                    <option value="whatsapp">WhatsApp Followup</option>
                                </select>
                                <div id="error-followup_type" class="invalid-feedback"></div>
                            </div>
                        </div>

                        <div class="mb-3 d-flex align-items-center gap-3">
                            <div class="form-check form-switch custom-switch-primary">
                                <input class="form-check-input" type="checkbox" id="useDefaultTemplate" checked>
                                <label class="form-check-label fw-bold" for="useDefaultTemplate">Use Default
                                    Template</label>
                            </div>
                        </div>

                        <div class="mb-3" id="templateSelectionGroup">
                            <label for="followupTemplate" class="form-label">Templates</label>
                            <select class="form-select" id="followupTemplate">
                                <option value="">Select a template</option>
                                @foreach ($callTemplates as $template)
                                    <option class="call-tmpl-opt" value="call_{{ $template->id }}">
                                        {{ $template->name }}</option>
                                @endforeach
                                @foreach ($whatsappTemplates as $template)
                                    <option class="whatsapp-tmpl-opt" value="whatsapp_{{ $template->id }}">
                                        {{ $template->name }}</option>
                                @endforeach
                            </select>
                            <div id="error-template_id" class="invalid-feedback"></div>
                        </div>


                        <div id="customTemplateGroup" style="display: none;">
                            {{-- Custom Template Name --}}
                            <div class="mb-3">
                                <label for="customTemplateName" class="form-label">Followup Template Name</label>
                                <input type="text" class="form-control" id="customTemplateName"
                                    placeholder="Enter template name">
                                <div id="error-custom_template_name" class="invalid-feedback"></div>
                            </div>

                            <div id="additionalSettingsFields">
                                <div class="alert alert-info py-2 px-3 mb-3" style="font-size: 0.78rem;">
                                    <i class="fi fi-rr-info me-2"></i>
                                    Existing steps are read-only to maintain template consistency. To modify follow-ups,
                                    please clear all steps and create new ones.
                                </div>
                                <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                                    <h6 class="mb-0">Follow-up Steps</h6>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-subtle-danger" id="btnClearAllSteps"
                                            style="display: none;">
                                            <i class="fi fi-rr-trash me-1"></i> Clear All Steps
                                        </button>
                                        <button type="button" class="btn btn-sm btn-subtle-primary" id="btnAddStep">
                                            <i class="fi fi-rr-plus me-1"></i> Add Step
                                        </button>
                                    </div>
                                </div>
                                <div id="automationStepsContainer">
                                    <!-- Steps will be injected here -->
                                </div>
                                <div id="error-steps" class="invalid-feedback d-block mb-3"></div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary ms-2" id="saveStageSettingsBtn">Save Settings</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ===================== STAGE TIPS MODAL ===================== --}}
    @can('tip.view')
        <div class="modal fade" id="stageTipsModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header py-3">
                        <h5 class="modal-title">
                            <i class="fi fi-rr-bulb me-2" style="color:#f1c40f;"></i>
                            Tips for Stage: <span id="tipsStageName"></span>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="tipsStageId">
                        <input type="hidden" id="editingTipId">

                        @canany(['tip.create', 'tip.edit'])
                            <form id="tipForm" class="border rounded p-3 mb-3 bg-light-subtle">
                                <div class="mb-2">
                                    <label for="tipTitle" class="form-label fw-bold mb-1">Title</label>
                                    <input type="text" class="form-control" id="tipTitle"
                                        placeholder="Enter tip title" maxlength="255">
                                    <div id="error-tip-title" class="invalid-feedback"></div>
                                </div>
                                <div class="mb-2">
                                    <label for="tipContent" class="form-label fw-bold mb-1">Content</label>
                                    <textarea class="form-control" id="tipContent" rows="3" placeholder="Enter tip description"></textarea>
                                    <div id="error-tip-content" class="invalid-feedback"></div>
                                </div>
                                <div class="d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-sm btn-light d-none" id="cancelEditTipBtn">
                                        Cancel
                                    </button>
                                    <button type="button" class="btn btn-sm btn-primary" id="saveTipBtn">
                                        <i class="fi fi-rr-plus me-1"></i> <span id="saveTipBtnText">Add Tip</span>
                                    </button>
                                </div>
                            </form>
                        @endcanany

                        <h6 class="mb-2">Existing Tips</h6>
                        <div id="tipsList" style="max-height: 55vh; overflow-y: auto;">
                            <div class="text-center py-4 text-muted small">Loading tips...</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    {{-- ===================== LEAD DETAIL POPUP (DBL CLICK) ===================== --}}
    <div class="modal fade" id="leadDetailPopupModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content overflow-hidden">
                <div class="modal-header py-2">
                    <h6 class="modal-title" id="leadDetailPopupTitle">Lead followup</h6>
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        @can('tip.view')
                            <button type="button"
                                class="btn btn-sm btn-light d-flex align-items-center gap-1 view-lead-stage-tips"
                                title="View Stage Tips">
                                <i class="fi fi-rr-bulb" style="color:#f1c40f;"></i>
                                <span class="d-none d-sm-inline small">Tips</span>
                            </button>
                        @endcan
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-0">
                    <div class="followup-feed-container" id="popupFollowupFeed">
                        <div class="text-center py-5 text-muted">
                            <i class="fi fi-rr-time-past"
                                style="font-size:2rem; opacity:0.2; display:block; margin-bottom:10px;"></i>
                            Loading follow-up feed...
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 border-top-0 d-none">
                    <!-- Footer elements removed as the UI is now fully contained within the feed cards -->
                </div>
            </div>
        </div>
    </div>

    {{-- ===================== PAGE ===================== --}}
    <div class="pipeline-page">

        {{-- Page head --}}
        <div id="pipelinePageHead" class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between mb-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item">
                        <a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">Pipeline</li>
                </ol>
            </nav>
            <div class="d-flex align-items-center gap-2">
                <div class="view-toggle-group">
                    <button class="view-toggle-btn active" id="btnPipelineView" title="Pipeline View" type="button">
                        <i class="fi fi-rr-square-kanban"></i>
                    </button>
                    <button class="view-toggle-btn" id="btnListView" title="List View" type="button">
                        <i class="fi fi-rr-list"></i>
                    </button>
                </div>
                <div class="search-sm" style="width:250px;">
                    <i class="fi fi-rr-search"></i>
                    <span class="spinner-border spinner-border-sm search-sm-spinner" aria-hidden="true"></span>
                    <input type="text" class="form-control shadow-sm" id="pipelineSearchInput" placeholder="Search leads...">
                </div>
                @if ($totalLeads > 0)
                    <button type="button" class="pl-filter-toggle" id="plFilterToggle" title="Filters"
                        aria-controls="plFilterPanel" aria-expanded="false">
                        <i class="fi fi-rr-filter"></i>
                        <span class="pl-filter-badge" id="plFilterBadge" style="display:none;">0</span>
                    </button>
                @endif
                <div class="btn-group">
                    <button class="btn btn-primary btn-icon waves-effect dropdown-toggle" type="button"
                        data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fi fi-rr-menu-dots"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        @if (auth()->user()->can('pipeline.manage') ||
                                auth()->user()->can('pipeline.edit'))
                            <li><a class="dropdown-item" href="javascript:void(0);" data-bs-toggle="modal"
                                    data-bs-target="#managePipelineModal">
                                    <i class="fi fi-rr-settings-sliders me-2"></i>
                                    {{ $pipeline && !$pipeline->is_master ? 'Manage Sub Pipeline' : 'Manage Pipeline' }}</a></li>
                        @endif
                        @can('pipeline.create')
                            <li><a class="dropdown-item" href="javascript:void(0);" data-bs-toggle="modal"
                                    data-bs-target="#addSubPipelineModal">
                                    <i class="fi fi-rr-layers me-2"></i> Add Sub Pipeline</a></li>
                        @endcan
                        @can('pipeline.manage')
                            @if($pipeline && $pipeline->is_master)
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2"
                                   href="{{ route('admin.pipelines.form_customize', $pipeline->id) }}">
                                    <i class="fi fi-rr-form" style="color: var(--bs-primary);"></i> Lead Add Form Customize
                                </a>
                            </li>
                            @endif
                        @endcan
                        @can('pipeline.customize-columns')
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#pipelineCustomizeColumnsModal">
                                <i class="fi fi-rr-table-columns" style="color: var(--bs-primary);"></i> Customize Columns
                            </a>
                        </li>
                        @endcan
                        @can('pipeline.manage')
                            {{-- Vacation mode is a sub-pipeline affair: those are the ones
                                 that map to a person or team. The master pipeline is the
                                 tenant's backbone and stays always-on. --}}
                            @if ($pipeline && !$pipeline->is_master)
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="javascript:void(0);"
                                        id="toggleVacationBtn">
                                        <i class="fi fi-rr-umbrella-beach" style="color: {{ $pipeline->is_paused ? '#f59e0b' : '#5955D1' }};"></i>
                                        {{ $pipeline->is_paused ? 'Turn Off Vacation Mode' : 'Turn On Vacation Mode' }}
                                    </a>
                                </li>
                            @endif
                        @endcan
                        @can('pipeline.delete')
                            @if ($pipeline && !$pipeline->is_master)
                                <li>
                                    <hr class="dropdown-divider">
                                </li>
                                <li><a class="dropdown-item text-danger" href="javascript:void(0);" id="deletePipelineBtn">
                                        <i class="fi fi-rr-trash me-2"></i> Delete Pipeline</a></li>
                            @endif
                        @endcan
                    </ul>
                </div>
            </div>
        </div>

        {{-- ======== VACATION MODE BANNER ========
             Shown to everyone who can see the board, not just whoever can flip
             it — a rep wondering why no follow-ups came through this morning
             should find the answer on the page rather than have to ask. --}}
        @if ($pipeline && $pipeline->is_paused)
            @php $currentVacation = $pipeline->currentVacation(); @endphp
            <div class="alert d-flex align-items-center gap-3 mb-3 vacation-banner" role="status">
                <i class="fi fi-rr-umbrella-beach" style="font-size:20px;line-height:1;"></i>
                <div class="flex-grow-1">
                    <strong>Vacation mode is on for this pipeline.</strong>
                    <div class="small mt-1">
                        Follow-ups are frozen — nothing is being marked missed or rescheduled, and new
                        leads are not being given follow-ups.
                        @if ($currentVacation)
                            Paused {{ $currentVacation->paused_at->format('j M Y, g:i A') }}
                            ({{ $currentVacation->daysElapsed() }} day(s) ago).
                        @endif
                        Turning it off moves everything forward by the length of the break.
                    </div>
                </div>
                @can('pipeline.manage')
                    <button class="btn btn-sm btn-warning flex-shrink-0" id="vacationBannerResumeBtn">
                        Turn Off
                    </button>
                @endcan
            </div>
        @endif

        {{-- Country / State / City are wired to the shared location JSON
             library (select2 below); Taluka / District / Zip / Destination are
             free-text inputs — both match the contact form, so nothing here is
             derived from the data. --}}
        @if ($totalLeads > 0)
            {{-- ======== REFINE AUDIENCE FILTERS ========
                 Shared by the board and the list; hidden until the filter
                 button beside the search box opens it. --}}
            <div class="pl-filter-panel" id="plFilterPanel" style="display:none;">
                <div class="pl-filter-head">
                    <i class="fi fi-rr-filter"></i>
                    <span class="pl-filter-title">Refine Audience</span>
                    <span class="pl-filter-optional">optional</span>
                    <button type="button" class="pl-filter-close" id="plFilterClose" title="Hide filters">
                        <i class="fi fi-rr-cross-small"></i>
                    </button>
                </div>
                <div class="pl-filter-body">
                    <p class="pl-filter-hint">Narrow the board and the list to leads matching these details, then press Search.</p>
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
                                @foreach ($contact_types as $ct)
                                    <option value="{{ $ct->id }}">{{ $ct->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        {{-- Country → State → City: cascading dropdowns from the shared
                             location JSON (same source as the contact form / bulk actions),
                             so the options are the full library — not just values already
                             present in this pipeline. The visible select2 holds the location
                             id; the hidden .pl-filter carries the NAME stored on the contact,
                             which is what the row filter matches against. --}}
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Country</label>
                            <select id="pl_country_select" class="pl-loc-select"></select>
                            <input type="hidden" id="pl_country" class="pl-filter" data-filter-key="country">
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">State</label>
                            <select id="pl_state_select" class="pl-loc-select"></select>
                            <input type="hidden" id="pl_state" class="pl-filter" data-filter-key="state">
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">City</label>
                            <select id="pl_city_select" class="pl-loc-select"></select>
                            <input type="hidden" id="pl_city" class="pl-filter" data-filter-key="city">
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
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Stage</label>
                            <select class="pl-filter form-select form-select-sm" data-filter-key="stage">
                                <option value="">Any</option>
                                @foreach ($pipeline->stages as $filterStage)
                                    <option value="{{ $filterStage->id }}">{{ $filterStage->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="pl-filter-actions">
                        <button type="button" id="plExportBtn" class="pl-filter-export">
                            <i class="fi fi-rr-file-download"></i> Export to Excel
                        </button>
                        <span class="pl-filter-count" id="plFilterResultCount"></span>
                        <a href="javascript:void(0)" id="plClearFilters" class="pl-filter-clear">
                            <i class="fi fi-rr-cross-small"></i> Clear filters
                        </a>
                        <button type="button" id="plFilterApply" class="pl-filter-apply">
                            <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                            <i class="fi fi-rr-search"></i>
                            <span class="pl-filter-apply-label">Search</span>
                        </button>
                    </div>
                </div>
            </div>
        @endif

        @include('setu-ui.pipeline-search')

        {{-- ======== KANBAN VIEW ======== --}}
        <div id="kanbanView">
            <div class="kanban-board-scroll" id="kanbanBoard" data-pipeline-id="{{ $pipeline->id ?? '' }}">
                @if ($pipeline && $pipeline->stages->count() > 0)
                    @foreach ($pipeline->stages as $stage)
                        <div class="kanban-col">
                            <div class="kanban-card shadow-sm">
                                <div class="kanban-card-header" data-stage-id="{{ $stage->id }}">
                                    <h6 class="kanban-col-title">{{ $stage->name }}</h6>
                                    <div class="kanban-col-actions">
                                        {{-- Lead Count — the stage total, not the
                                             number of cards currently rendered. --}}
                                        <span class="lead-count-badge" title="Total Leads"
                                            data-stage-id="{{ $stage->id }}">
                                            {{ $stageTotals[$stage->id] ?? 0 }}
                                        </span>
                                        {{-- + Add Lead --}}
                                        <button class="btn-col-add" data-stage-id="{{ $stage->id }}"
                                            data-stage-name="{{ $stage->name }}" data-action="open-lead" type="button"
                                            title="Add Lead">+</button>
                                        @if ($pipeline && is_null($stage->master_stage_id) && auth()->user()->hasRole('Admin'))
                                            {{-- Settings Dropdown: available on the master pipeline's own
                                                 stages, and on a Sub Pipeline's own (non-inherited) stages --}}
                                            <div class="dropdown">
                                                <button class="btn-col-settings dropdown-toggle"
                                                    id="dropdownStageSettings{{ $stage->id }}" data-bs-toggle="dropdown"
                                                    aria-expanded="false" type="button" title="Settings">
                                                    <i class="fi fi-rr-menu-dots"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0"
                                                    aria-labelledby="dropdownStageSettings{{ $stage->id }}">
                                                    <li>
                                                        <a class="dropdown-item d-flex align-items-center gap-2 open-stage-settings"
                                                            href="javascript:void(0);" data-stage-id="{{ $stage->id }}"
                                                            data-stage-name="{{ $stage->name }}" data-followup-type="call">
                                                            <i class="fi fi-rr-phone-call" style="color: var(--bs-primary);"></i> Call
                                                            Followup
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item d-flex align-items-center gap-2 open-stage-settings"
                                                            href="javascript:void(0);" data-stage-id="{{ $stage->id }}"
                                                            data-stage-name="{{ $stage->name }}"
                                                            data-followup-type="whatsapp">
                                                            <i class="fa-brands fa-whatsapp" style="color: #25D366;"></i>
                                                            WhatsApp
                                                            Followup
                                                        </a>
                                                    </li>
                                                    @can('tip.view')
                                                        <li>
                                                            <a class="dropdown-item d-flex align-items-center gap-2 open-stage-tips"
                                                                href="javascript:void(0);"
                                                                data-stage-id="{{ $stage->id }}"
                                                                data-stage-name="{{ $stage->name }}">
                                                                <i class="fi fi-rr-bulb" style="color: #f1c40f;"></i>
                                                                Add Tips
                                                            </a>
                                                        </li>
                                                    @endcan
                                                </ul>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                <div class="kanban-col-body" data-stage-id="{{ $stage->id }}">
                                    @foreach ($stageLeads[$stage->id] ?? [] as $lead)
                                        @include('admin.pipeline.partials.kanban_card', [
                                            'lead' => $lead,
                                            'stage' => $stage,
                                            'unreadWaLeadIds' => $unreadWaLeadIds,
                                        ])
                                    @endforeach
                                    {{-- Last item *inside* the scroller, so it is
                                         reached by scrolling past the loaded cards
                                         rather than sitting pinned under them.
                                         SortableJS is told to drag only
                                         .lead-mini-card so this never picks up. --}}
                                    <div class="kanban-col-more" data-stage-id="{{ $stage->id }}"
                                        @if (($stageTotals[$stage->id] ?? 0) <= $boardPageSize) style="display:none;" @endif>
                                        <button type="button" class="kanban-load-more-btn"
                                            data-stage-id="{{ $stage->id }}">Load more</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                @else
                    <div class="d-flex flex-column align-items-center justify-content-center w-100 py-5 text-center">
                        <div style="font-size:3rem;color:rgba(255,255,255,0.15);margin-bottom:1rem;">
                            <i class="fi fi-rr-layers"></i>
                        </div>
                        <h5 style="color:rgba(200,205,230,0.45);font-weight:500;">No pipeline stages found.</h5>
                        <p style="color:rgba(180,185,210,0.3);font-size:0.85rem;">Add stages using Manage Pipeline.</p>
                        @can('pipeline.stage.create')
                            <button class="btn btn-primary btn-sm mt-2" data-bs-toggle="modal"
                                data-bs-target="#managePipelineModal">
                                <i class="fi fi-rr-plus me-1"></i> Add Stage
                            </button>
                        @endcan
                    </div>
                @endif
            </div>
        </div>

        <div id="kanbanDropZones">
            <div class="kanban-drop-zone kdz-delete" data-action="delete">
                <i class="fi fi-rr-trash"></i>
            </div>
            <div class="kanban-drop-zone kdz-lost" data-action="lost">
                <span>LOST</span>
            </div>
            <div class="kanban-drop-zone kdz-won" data-action="won">
                <span>WON</span>
            </div>
        </div>

        {{-- ======== LIST VIEW ======== --}}
        <div id="listView">
            <div class="list-view-scroll">
                @if ($totalLeads > 0)
                    <table class="list-view-table" id="pipelineDataTable">
                        <thead>
                            <tr>
                                <th style="width:36px;padding-right:0;">
                                    <input type="checkbox" id="lvSelectAll" class="lv-checkbox">
                                </th>
                                <th>Lead</th>
                                <th>Contact</th>
                                <th>Company</th>
                                <th>Stage</th>
                                {{-- <th>Value</th> --}}
                                <th>Created</th>
                                <th>Tasks</th>
                                <th>Source</th>
                                <th>Phone</th>
                                <th>Email</th>
                                <th>Pan No</th>
                                <th>Adhaar No</th>
                                <th>Contact Type</th>
                                <th>Address</th>
                                <th>Responsible</th>
                            </tr>
                        </thead>
                        {{-- Rows arrive a page at a time from
                             PipelineController::listLeads — see the DataTable
                             init below. Rendering all of them here is what used
                             to sink the page. --}}
                        <tbody></tbody>
                    </table>
                @else
                    <div class="list-view-empty">
                        <div style="font-size:2.5rem;color:rgba(140,110,255,0.2);margin-bottom:0.8rem;"><i
                                class="fi fi-rr-list"></i></div>
                        <h6 style="color:var(--bs-secondary-color);font-weight:500;">No leads found.</h6>
                        <p style="color:var(--bs-secondary-color);font-size:0.8rem;opacity:0.6;">Add leads from the
                            Pipeline view.</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- ======== BULK ACTION BAR ======== --}}
        <div id="lvBulkBar">
            <span id="lvBulkCount" class="lv-bulk-count"></span>
            <div class="lv-bulk-actions">
                <button class="lv-bulk-btn lv-bulk-done" id="lvBtnDone" type="button">
                    <i class="fi fi-rr-check"></i> Done
                </button>
                @can('lead.assign')
                    <button class="lv-bulk-btn lv-bulk-reassign" id="lvBtnReassign" type="button">
                        <i class="fi fi-rr-user-pen"></i> Reassign
                    </button>
                @endcan
                <button class="lv-bulk-btn lv-bulk-stage" id="lvBtnStage" type="button">
                    <i class="fi fi-rr-layers"></i> Change Stage
                </button>
                @if ($pipelines->count() > 1)
                    <button class="lv-bulk-btn lv-bulk-pipeline" id="lvBtnPipeline" type="button">
                        <i class="fi fi-rr-shuffle"></i> Change Pipeline
                    </button>
                @endif
                <button class="lv-bulk-btn lv-bulk-delete" id="lvBtnDelete" type="button">
                    <i class="fi fi-rr-trash"></i> Delete
                </button>
            </div>
            <button class="lv-bulk-clear" id="lvBtnClearSel" type="button" title="Clear selection">
                <i class="fi fi-rr-cross-small"></i>
            </button>
        </div>

        {{-- ======== REASSIGN MODAL ======== --}}
        <div class="modal fade" id="lvReassignModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" style="max-width:360px;">
                <div class="modal-content">
                    <div class="modal-header py-2">
                        <h6 class="modal-title mb-0">Reassign Leads</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label" style="font-size:0.8rem;">Assign to</label>
                        <select id="lvReassignUser" class="form-select form-select-sm">
                            @foreach ($users as $u)
                                <option value="{{ $u->id }}">{{ $u->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="modal-footer py-2">
                        <button class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-sm btn-primary" id="lvReassignConfirm">Reassign</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- ======== CHANGE STAGE MODAL ======== --}}
        <div class="modal fade" id="lvStageModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" style="max-width:360px;">
                <div class="modal-content">
                    <div class="modal-header py-2">
                        <h6 class="modal-title mb-0">Change Stage</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label" style="font-size:0.8rem;">Move to stage</label>
                        <select id="lvStageSelect" class="form-select form-select-sm">
                            @if ($pipeline)
                                @foreach ($pipeline->stages as $st)
                                    <option value="{{ $st->id }}">{{ $st->name }}</option>
                                @endforeach
                            @endif
                        </select>
                    </div>
                    <div class="modal-footer py-2">
                        <button class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-sm btn-primary" id="lvStageConfirm">Apply</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- ======== CHANGE PIPELINE MODAL ======== --}}
        @php
            // Each pipeline's stages, and the responsible user a sub-pipeline
            // belongs to — preset as the assignee when it is picked.
            $lvPipelineOptions = $pipelines->mapWithKeys(fn ($p) => [$p->id => [
                'stages'         => $p->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
                'responsible_id' => $p->is_master ? null : $p->responsibles->first()?->responsible_id,
            ]]);
        @endphp
        @if ($pipelines->count() > 1)
            <div class="modal fade" id="lvPipelineModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered" style="max-width:380px;">
                    <div class="modal-content">
                        <div class="modal-header py-2">
                            <h6 class="modal-title mb-0">Change Pipeline</h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <label class="form-label" style="font-size:0.8rem;">Move to pipeline</label>
                            <select id="lvPipelineSelect" class="form-select form-select-sm mb-3">
                                @foreach ($pipelines as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }}{{ $pipeline && $p->id === $pipeline->id ? ' (current)' : '' }}</option>
                                @endforeach
                            </select>

                            <label class="form-label" style="font-size:0.8rem;">Stage</label>
                            <select id="lvPipelineStageSelect" class="form-select form-select-sm"></select>

                            @can('lead.assign')
                                <label class="form-label mt-3" style="font-size:0.8rem;">Responsible user</label>
                                <select id="lvPipelineUserSelect" class="form-select form-select-sm">
                                    <option value="">Keep current responsible user</option>
                                    @foreach ($users as $u)
                                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text" style="font-size:0.72rem;">Preset to the pipeline's responsible user.</div>
                            @endcan
                        </div>
                        <div class="modal-footer py-2">
                            <button class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button class="btn btn-sm btn-primary" id="lvPipelineConfirm">Move</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- ======== LEAD SPLIT PANEL (separate partial) ======== --}}
        @include('admin.pipeline.partials.lead_panel')
        @include('walite.partials.lead-panel')
        @include('setusms.partials.lead-panel')
        @include('leadmail.partials.lead-panel')

        {{-- ======== CUSTOMIZE COLUMNS MODAL ======== --}}
        <div class="modal fade" id="pipelineCustomizeColumnsModal" tabindex="-1" aria-labelledby="pipelineCustomizeColumnsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-sm">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header border-0 pb-0">
                        <h6 class="modal-title fw-bold" id="pipelineCustomizeColumnsModalLabel">Customize Columns</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small mb-3">Select columns to display in the list.</p>
                        <div class="d-flex flex-column gap-2">
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="1" id="plcol_lead" checked disabled>
                                <label class="form-check-label small fw-medium" for="plcol_lead">Lead</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="2" id="plcol_contact">
                                <label class="form-check-label small fw-medium" for="plcol_contact">Contact</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="3" id="plcol_company">
                                <label class="form-check-label small fw-medium" for="plcol_company">Company</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="4" id="plcol_stage">
                                <label class="form-check-label small fw-medium" for="plcol_stage">Stage</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="5" id="plcol_created">
                                <label class="form-check-label small fw-medium" for="plcol_created">Created</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="6" id="plcol_tasks">
                                <label class="form-check-label small fw-medium" for="plcol_tasks">Tasks</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="7" id="plcol_source">
                                <label class="form-check-label small fw-medium" for="plcol_source">Source</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="8" id="plcol_phone">
                                <label class="form-check-label small fw-medium" for="plcol_phone">Phone</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="9" id="plcol_email">
                                <label class="form-check-label small fw-medium" for="plcol_email">Email</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="10" id="plcol_pan">
                                <label class="form-check-label small fw-medium" for="plcol_pan">Pan No</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="11" id="plcol_adhaar">
                                <label class="form-check-label small fw-medium" for="plcol_adhaar">Adhaar No</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="12" id="plcol_ctype">
                                <label class="form-check-label small fw-medium" for="plcol_ctype">Contact Type</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="13" id="plcol_address">
                                <label class="form-check-label small fw-medium" for="plcol_address">Address</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input pipeline-col-toggle" type="checkbox" data-column="14" id="plcol_responsible">
                                <label class="form-check-label small fw-medium" for="plcol_responsible">Responsible User</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-primary w-100" data-bs-dismiss="modal">Done</button>
                    </div>
                </div>
            </div>
        </div>

    </div>
    {{-- end pipeline-page --}}


@endsection

@push('scripts')
    <script>
        /* Card colour: orange = a person acted on the lead in the last 15 minutes
           (data-orange-until), otherwise yellow (never worked, or last action older). A lead opened
           in this browser shows no colour for 15 minutes (localStorage, set by
           openLeadPanel); after that, a new action turns it orange again.
           Re-applied when cards are redrawn and every 30 s. */
        (function () {
            var SEEN_MS = 15 * 60 * 1000;
            function seenMap() {
                var m = {};
                try { m = JSON.parse(localStorage.getItem('setu.leadSeen') || '{}') || {}; } catch (e) {}
                var now = Date.now(), changed = false;
                Object.keys(m).forEach(function (k) { if (now - m[k] > SEEN_MS) { delete m[k]; changed = true; } });
                if (changed) { try { localStorage.setItem('setu.leadSeen', JSON.stringify(m)); } catch (e) {} }
                return m;
            }
            function paint() {
                var seen = seenMap(), nowS = Date.now() / 1000;
                document.querySelectorAll('.lead-mini-card[data-lead-id]').forEach(function (c) {
                    var colour = c.dataset.colour || '';
                    if (colour === 'actioned' && c.dataset.orangeUntil && +c.dataset.orangeUntil <= nowS) colour = 'fresh';
                    var isSeen = !!seen[c.dataset.leadId];
                    if (isSeen) colour = '';
                    c.classList.toggle('is-fresh', colour === 'fresh');
                    c.classList.toggle('is-actioned', colour === 'actioned');
                    c.classList.toggle('is-seen', isSeen);
                });
            }
            window.setuPaintLeadColours = paint;
            var t = null;
            function boot() {
                paint();
                var board = document.querySelector('.kanban-board-scroll, .kanban-board');
                if (board) new MutationObserver(function (list) {
                    // only when cards were added / replaced, not on our own class changes
                    if (list.some(function (r) { return r.type === 'childList'; })) { clearTimeout(t); t = setTimeout(paint, 50); }
                }).observe(board, { childList: true, subtree: true });
                setInterval(paint, 30000);
                window.addEventListener('storage', function (e) { if (e.key === 'setu.leadSeen') paint(); });
            }
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
        })();
    </script>
    <script src="{{ asset('assets/libs/sortable/Sortable.min.js') }}"></script>
    <script src="{{ asset('assets/js/plugins/task.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (window.setAppSettings) {
                window.setAppSettings({
                    appSidebar: 'full'
                });
            }
        });
    </script>

    @php
        $__waHlUser = auth()->user();
        $__waHlCanView = $__waHlUser && ($__waHlUser->id === ($__waHlUser->admin_id ?? $__waHlUser->id) || $__waHlUser->can('notification.view'));
    @endphp
    @if ($__waHlCanView)
    <script>
        /* Live WhatsApp-reply highlight: polls for leads with an unread WhatsApp
           reply and flags their kanban card / list row without a page reload, so
           a reply that lands while you're on the board lights the card up (in step
           with the navbar bell). Cleared server-side once the lead's WhatsApp tab
           is opened, which the next poll reflects. */
        (function () {
            var WA_HL_URL = @json(route('admin.notifications.wa_unread_leads'));

            function waFlag($el, want, isCard) {
                var has = $el.hasClass('has-unread-wa');
                if (want && !has) {
                    $el.addClass('has-unread-wa');
                    if (isCard) {
                        var $slot = $el.find('.lmc-lead-title > .d-inline-flex').first();
                        if ($slot.length && $slot.find('.lmc-wa-dot').length === 0) {
                            $slot.prepend('<span class="lmc-wa-dot" title="New WhatsApp reply"><i class="fab fa-whatsapp"></i></span>');
                        }
                    } else {
                        var $cell = $el.find('.lv-lead-title').first();
                        if ($cell.length && $cell.find('.lmc-wa-dot').length === 0) {
                            $cell.append(' <span class="lmc-wa-dot" title="New WhatsApp reply"><i class="fab fa-whatsapp"></i></span>');
                        }
                    }
                } else if (!want && has) {
                    $el.removeClass('has-unread-wa').find('.lmc-wa-dot').remove();
                }
            }

            function syncWhatsappHighlights() {
                jQuery.ajax({
                    url: WA_HL_URL,
                    type: 'GET',
                    headers: { 'Accept': 'application/json' },
                    success: function (res) {
                        if (!res || !res.success) return;
                        var ids = {};
                        (res.lead_ids || []).forEach(function (id) { ids[String(id)] = true; });
                        jQuery('.lead-mini-card[data-lead-id]').each(function () {
                            var $c = jQuery(this);
                            waFlag($c, !!ids[String($c.attr('data-lead-id'))], true);
                        });
                        jQuery('.lv-row[data-lead-id]').each(function () {
                            var $r = jQuery(this);
                            waFlag($r, !!ids[String($r.attr('data-lead-id'))], false);
                        });
                    }
                });
            }

            /* The same for unread SMS replies (Messenger tab): indigo card, cleared when the lead's Messenger tab is opened. */
            var SMS_HL_URL = @json(route('admin.notifications.sms_unread_leads'));

            function smsFlag($el, want, isCard) {
                var has = $el.hasClass('has-unread-sms');
                if (want && !has) {
                    $el.addClass('has-unread-sms');
                    var dot = '<span class="lmc-sms-dot" title="New SMS reply (Messenger tab)"><i class="fi fi-rr-comment-sms"></i></span>';
                    if (isCard) {
                        var $slot = $el.find('.lmc-lead-title > .d-inline-flex').first();
                        if ($slot.length && $slot.find('.lmc-sms-dot').length === 0) { $slot.prepend(dot); }
                    } else {
                        var $cell = $el.find('.lv-lead-title').first();
                        if ($cell.length && $cell.find('.lmc-sms-dot').length === 0) { $cell.append(' ' + dot); }
                    }
                } else if (!want && has) {
                    $el.removeClass('has-unread-sms').find('.lmc-sms-dot').remove();
                }
            }

            function syncSmsHighlights() {
                jQuery.ajax({
                    url: SMS_HL_URL,
                    type: 'GET',
                    headers: { 'Accept': 'application/json' },
                    success: function (res) {
                        if (!res || !res.success) return;
                        var ids = {};
                        (res.lead_ids || []).forEach(function (id) { ids[String(id)] = true; });
                        jQuery('.lead-mini-card[data-lead-id]').each(function () {
                            var $c = jQuery(this);
                            smsFlag($c, !!ids[String($c.attr('data-lead-id'))], true);
                        });
                        jQuery('.lv-row[data-lead-id]').each(function () {
                            var $r = jQuery(this);
                            smsFlag($r, !!ids[String($r.attr('data-lead-id'))], false);
                        });
                    }
                });
            }
            window.syncSmsHighlights = syncSmsHighlights;
            @if (\App\SetuSms\SetuSms::enabled())
            jQuery(function () { setTimeout(syncSmsHighlights, 2500); });
            setInterval(syncSmsHighlights, 25000);
            @endif

            // Expose so other flows (e.g. after opening a WhatsApp tab) can force a resync.
            window.syncWhatsappHighlights = syncWhatsappHighlights;

            jQuery(function () { setTimeout(syncWhatsappHighlights, 2000); });
            setInterval(syncWhatsappHighlights, 25000);
        })();
    </script>
    @endif

    <script>
        $(document).ready(function() {
            /* ── Paged lead loading ───────────────────────────────────────
               Both views read leads a page at a time. Nothing holds the full
               set client-side any more, so anything that used to walk the DOM
               for "all leads" (select-all, export) now asks the server. */
            var PIPELINE_ID   = {{ $pipeline->id ?? 'null' }};
            var BOARD_PAGE    = {{ $boardPageSize }};
            var LIST_PAGE     = {{ $listPageSize }};
            var URL_BOARD     = '{{ url('pipelines') }}/' + PIPELINE_ID + '/board-leads';
            var URL_COLUMNS   = '{{ url('pipelines') }}/' + PIPELINE_ID + '/board-columns';
            var URL_LIST      = '{{ url('pipelines') }}/' + PIPELINE_ID + '/list-leads';
            var URL_LEAD_IDS  = '{{ url('pipelines') }}/' + PIPELINE_ID + '/lead-ids';

            var VIEW_STORAGE_KEY = 'pipeline_view_mode';
            var initialView = 'pipeline';
            try {
                initialView = localStorage.getItem(VIEW_STORAGE_KEY) || 'pipeline';
            } catch (e) {}

            /* The "Refine Audience" values last applied with the Search button.
               The panel can hold edits nobody has searched for yet, and those
               must not leak into "Load more", paging, select-all or export. */
            var appliedFilters = {};

            function readFilterForm() {
                var values = {};
                $('.pl-filter').each(function() {
                    var key = $(this).attr('data-filter-key');
                    var val = ($(this).val() || '').toString().trim();
                    if (key && val !== '') values[key] = val;
                });
                return values;
            }

            /* What the server needs to reproduce the current result set: the
               search term plus the applied filters. The board, the list,
               select-all and the export all send the same set and therefore
               always describe the same leads. */
            function leadQueryParams() {
                return $.extend({ q: ($('#pipelineSearchInput').val() || '').trim() }, appliedFilters, window.SetuSearch ? window.SetuSearch.params() : {});
            }

            /*  DataTables Initialization  */
            var pipelineTable = $('#pipelineDataTable').DataTable({
                dom: 'rtip',
                pageLength: LIST_PAGE,
                serverSide: true,
                processing: true,
                // Opening on the board: don't fetch a list nobody is looking at.
                // It loads the first time the list view is shown (staleViews).
                deferLoading: initialView === 'list' ? null : 0,
                searching: false, // the page's own search box drives ajax.data
                ajax: {
                    url: URL_LIST,
                    data: function(d) { return $.extend(d, leadQueryParams()); }
                },
                columns: [
                    { data: 'check' },
                    { data: 'lead', className: 'lv-lead-title' },
                    { data: 'contact' },
                    { data: 'company' },
                    { data: 'stage' },
                    { data: 'created' },
                    { data: 'tasks', className: 'lv-tasks-none' },
                    { data: 'source' },
                    { data: 'phone' },
                    { data: 'email' },
                    { data: 'pan' },
                    { data: 'adhaar' },
                    { data: 'type' },
                    { data: 'address' },
                    { data: 'responsible' }
                ],
                order: [], // Default: latest activity first (same as the board); click a header to sort by it
                columnDefs: [
                    // Only the columns the server can order on stay sortable —
                    // the rest would need joins that clash with the visibility
                    // scope, so they are not offered rather than silently ignored.
                    { orderable: false, targets: [0, 3, 6, 7, 8, 9, 10, 11, 12, 13] },
                    { visible: false, targets: [7, 8, 9, 10, 11, 12, 13, 14] },
                    { targets: 0, width: '36px', className: 'lv-check-cell' }
                ],
                language: {
                    paginate: {
                        previous: '<i class="fi fi-rr-arrow-small-left"></i>',
                        next: '<i class="fi fi-rr-arrow-small-right"></i>'
                    }
                }
            });

            /* Reloading either view always restarts at page one — a narrowed
               result set makes whatever page you were on meaningless. Both
               reloads return a promise so the caller can show progress. */
            function reloadList() {
                var done = $.Deferred();
                if (!$('#pipelineDataTable').length) return done.resolve().promise();
                // xhr.dt fires on success and on error alike.
                pipelineTable.one('xhr.dt', function() { done.resolve(); });
                pipelineTable.ajax.reload(null, true);
                return done.promise();
            }

            /* Only the view on screen reloads; the hidden one is marked stale
               and redraws when the user switches to it, so a search pays for
               one result set rather than two. */
            var staleViews = { pipeline: false, list: initialView !== 'list' };

            function currentView() {
                return $('#btnListView').hasClass('active') ? 'list' : 'pipeline';
            }

            function reloadView(mode) {
                staleViews[mode] = false;
                return mode === 'list' ? reloadList() : reloadBoard();
            }

            function reloadViews() {
                var visible = currentView();
                staleViews[visible === 'list' ? 'pipeline' : 'list'] = true;
                return reloadView(visible);
            }

            /* Every search / filter reload goes through here: it clears the
               selection (leads that drop out of the result set must not stay
               ticked behind the user's back) and shows the loader on the
               Search button and in the search box until the newest reload
               lands. An older reload finishing late must not clear it. */
            var reloadSeq = 0;

            function setSearching(on) {
                var $btn = $('#plFilterApply');
                $btn.prop('disabled', on).toggleClass('is-loading', on);
                $btn.find('.pl-filter-apply-label').text(on ? 'Searching…' : 'Search');
                $('#pipelineSearchInput').closest('.search-sm').toggleClass('is-loading', on);
            }

            function runSearch() {
                var seq = ++reloadSeq;
                if (window.lvClearSelection) window.lvClearSelection();
                setSearching(true);
                return reloadViews().always(function() {
                    if (seq === reloadSeq) setSearching(false);
                });
            }

            window.plRunSearch = runSearch;            // advanced search (setu-pipeline.js)
            window.plLeadQueryParams = leadQueryParams;

            /* ── Kanban columns ───────────────────────────────────────────
               Each column starts at one page and grows through "Load more".
               The per-column page cursor lives here; the badge shows the
               server's total for the stage, not the number of cards drawn. */
            var boardPages  = {};   // stage id → highest page loaded
            var boardTotals = {};   // stage id → matching leads on the server

            @if ($pipeline && $pipeline->stages->count())
                @foreach ($pipeline->stages as $s)
                    boardPages[{{ $s->id }}] = 1;
                    boardTotals[{{ $s->id }}] = {{ $stageTotals[$s->id] ?? 0 }};
                @endforeach
            @endif

            function setStageTotal(stageId, total) {
                boardTotals[stageId] = total;
                $('.lead-count-badge[data-stage-id="' + stageId + '"]').text(total);
            }

            function updateStageLoadMore(stageId, hasMore) {
                var $wrap = $('.kanban-col-more[data-stage-id="' + stageId + '"]');
                $wrap.toggle(!!hasMore);
                $wrap.find('.kanban-load-more-btn').prop('disabled', false).text('Load more');
            }

            /* The button is a child of the scroller, so a card dropped at the
               very end of a column can land after it. Put it back last. */
            function keepLoadMoreLast() {
                $('.kanban-col-body').each(function() {
                    var $more = $(this).children('.kanban-col-more');
                    if ($more.length && !$more.is(':last-child')) $(this).append($more);
                });
            }

            /* mode 'replace' redraws the column from page one (search/filter
               change); mode 'append' adds the next page underneath. */
            function loadStagePage(stageId, page, mode) {
                var $body = $('.kanban-col-body[data-stage-id="' + stageId + '"]');
                if (!$body.length) return;

                var $btn = $('.kanban-col-more[data-stage-id="' + stageId + '"] .kanban-load-more-btn');
                if (mode === 'append') $btn.prop('disabled', true).text('Loading…');

                $.ajax({
                    url: URL_BOARD,
                    type: 'GET',
                    data: $.extend({ stage_id: stageId, page: page }, leadQueryParams()),
                    success: function(res) {
                        if (!res || !res.success) return;
                        // Insert around the button rather than through it: it
                        // lives inside the scroller and has to stay last.
                        var $more = $body.children('.kanban-col-more');
                        var pageHtml = res.html;
                        if (mode !== 'append') {
                            $body.children('.lead-mini-card').remove();
                            $body.scrollTop(0);
                        } else {
                            // A card already on the board out of order (a lead just saved is shown at the top
                            // whatever its age) must not be drawn a second time when its own page arrives.
                            var $incoming = $('<div></div>').html(pageHtml);
                            $incoming.children('.lead-mini-card[data-lead-id]').each(function() {
                                if ($body.children('.lead-mini-card[data-lead-id="' + $(this).attr('data-lead-id') + '"]').length) $(this).remove();
                            });
                            pageHtml = $incoming.html();
                        }
                        if ($more.length) $more.before(pageHtml);
                        else $body.append(pageHtml);

                        boardPages[stageId] = page;
                        setStageTotal(stageId, res.total);
                        updateStageLoadMore(stageId, res.has_more);
                    },
                    error: function() {
                        $btn.prop('disabled', false).text('Load more');
                    }
                });
            }

            /* The whole board from page one in a single request (one ranked
               query on the server) rather than a request per column. A newer
               reload aborts an older one still in flight, so a slow response
               can never paint over a fresher result. */
            var boardXhr = null;

            function reloadBoard() {
                if (!$('.kanban-col-body[data-stage-id]').length) return $.Deferred().resolve().promise();
                if (boardXhr) boardXhr.abort();

                var xhr = boardXhr = $.ajax({ url: URL_COLUMNS, type: 'GET', data: leadQueryParams() });
                xhr.done(function(res) {
                    if (!res || !res.success) return;
                    res.columns.forEach(function(col) {
                        var $body = $('.kanban-col-body[data-stage-id="' + col.stage_id + '"]');
                        if (!$body.length) return;
                        // Insert around the button rather than through it: it
                        // lives inside the scroller and has to stay last.
                        var $more = $body.children('.kanban-col-more');
                        $body.children('.lead-mini-card').remove();
                        $body.scrollTop(0);
                        if ($more.length) $more.before(col.html);
                        else $body.append(col.html);

                        boardPages[col.stage_id] = 1;
                        setStageTotal(col.stage_id, col.total);
                        updateStageLoadMore(col.stage_id, col.has_more);
                    });
                    if (window.__plUpdateFilterUi) window.__plUpdateFilterUi(res.total, null);
                }).always(function() {
                    if (boardXhr === xhr) boardXhr = null;
                });
                return xhr;
            }

            /* ── Latest activity on top ──────────────────────────────────
               Any update on a lead (WhatsApp in or out, call, email, note,
               report, stage move — anything that lands in its timeline) moves
               its card to the top of its stage. The board is drawn in that
               order; this keeps it true while the board stays open. */
            var URL_ACTIVITY  = '{{ url('pipelines') }}/' + PIPELINE_ID + '/recent-activity';
            var activitySince = @json(now()->toIso8601String());
            var activityBusy  = false;

            function pollLeadActivity() {
                if (activityBusy || document.hidden || !PIPELINE_ID) return;
                if (!$('.kanban-col-body[data-stage-id]').length) return;
                if (document.querySelector('.sortable-chosen, .sortable-drag')) return;   // a card is being dragged
                activityBusy = true;
                $.ajax({ url: URL_ACTIVITY, type: 'GET', data: $.extend({ since: activitySince }, leadQueryParams()) })
                    .done(function(res) {
                        if (!res || !res.success) return;
                        activitySince = res.server_time || activitySince;
                        // Oldest first, so the newest activity ends up on top.
                        (res.leads || []).forEach(function(l) {
                            var $body = $('.kanban-col-body[data-stage-id="' + l.column_id + '"]');
                            if (!$body.length) return;
                            var $old = $('.lead-mini-card[data-lead-id="' + l.id + '"]');
                            var fromCol = $old.length ? String($old.closest('.kanban-col-body').attr('data-stage-id')) : null;
                            $old.remove();
                            $body.prepend(l.html);
                            var $card = $body.children('.lead-mini-card[data-lead-id="' + l.id + '"]').first();
                            $card.addClass('lmc-activity-flash');
                            setTimeout(function() { $card.removeClass('lmc-activity-flash'); }, 2500);
                            // Moved to another stage elsewhere: keep both column counts right.
                            if (fromCol && fromCol !== String(l.column_id)) {
                                setStageTotal(fromCol, Math.max(0, (boardTotals[fromCol] || 0) - 1));
                                setStageTotal(l.column_id, (boardTotals[l.column_id] || 0) + 1);
                            }
                        });
                        if ((res.leads || []).length && window.syncWhatsappHighlights) window.syncWhatsappHighlights();
                    })
                    .always(function() { activityBusy = false; });
            }
            setInterval(pollLeadActivity, 15000);
            document.addEventListener('visibilitychange', function() { if (!document.hidden) pollLeadActivity(); });

            $(document).on('click', '.kanban-load-more-btn', function() {
                var stageId = $(this).data('stage-id');
                loadStagePage(stageId, (boardPages[stageId] || 1) + 1, 'append');
            });

            /* Every lead id matching the current search + filters. Backs both
               the header select-all and the export — neither can be answered
               from the DOM once only one page of rows exists. */
            function fetchFilteredLeadIds(onDone, onError) {
                $.ajax({
                    url: URL_LEAD_IDS,
                    type: 'GET',
                    data: leadQueryParams(),
                    success: function(res) {
                        if (res && res.success) onDone(res.ids || []);
                        else if (onError) onError();
                    },
                    error: function() { if (onError) onError(); }
                });
            }

            /* Pipeline List View: Column Visibility */
            var plDefaultColumns = ['1', '2', '3', '4', '5', '6'];
            var plSavedColumns = JSON.parse(localStorage.getItem('pipeline_list_columns')) || plDefaultColumns;

            pipelineTable.columns().every(function(index) {
                if (index === 0 || index === 1) {
                    this.visible(true);
                    return;
                }
                var visible = plSavedColumns.includes(index.toString());
                this.visible(visible);
                $('.pipeline-col-toggle[data-column="' + index + '"]').prop('checked', visible);
            });

            $('#pipelineCustomizeColumnsModal').on('show.bs.modal', function() {
                pipelineTable.columns().every(function(index) {
                    if (index === 0 || index === 1) return;
                    $('.pipeline-col-toggle[data-column="' + index + '"]').prop('checked', this.visible());
                });
            });

            $(document).on('change', '.pipeline-col-toggle', function() {
                var columnIdx = parseInt($(this).data('column'));
                var visible = $(this).is(':checked');
                pipelineTable.column(columnIdx).visible(visible);
                var currentVisible = [];
                $('.pipeline-col-toggle:checked').each(function() {
                    currentVisible.push($(this).data('column').toString());
                });
                localStorage.setItem('pipeline_list_columns', JSON.stringify(currentVisible));
            });

            function debounce(func, wait) {
                var timeout;
                return function() {
                    var context = this, args = arguments;
                    clearTimeout(timeout);
                    timeout = setTimeout(function() {
                        func.apply(context, args);
                    }, wait);
                };
            }

            /* Search runs on the server now — the client only ever holds one
               page, so filtering the loaded cards would hide matches instead of
               finding them. The view on screen reloads from page one. */
            var performSearch = debounce(runSearch, 400);

            $('#pipelineSearchInput').on('input', performSearch);

            /* ── "Refine Audience" filters (board + list) ─────────────────
               The filters run on the server: the applied set goes up with
               every paged read (see leadQueryParams), so a filter narrows the
               whole result set rather than only the page on screen. Nothing
               runs while the user is still picking values; the Search button
               (or Enter in a text field) applies the whole form at once, so a
               large pipeline is queried once per search, not once per
               dropdown change or keystroke. ------- */
            (function initRefineFilters() {
                if (!$('#plFilterPanel').length) return;

                // Badge = filters applied; count = what the view on screen
                // last reported (the list knows its unfiltered total too).
                window.__plUpdateFilterUi = function (matched, total) {
                    var n = Object.keys(appliedFilters).length;
                    var $badge = $('#plFilterBadge');
                    if (n > 0) { $badge.text(n).show(); } else { $badge.hide(); }

                    var $count = $('#plFilterResultCount');
                    if (n === 0 || matched === undefined || matched === null) { $count.text(''); return; }
                    $count.text(matched + (total !== null && total !== undefined ? ' of ' + total : '') + ' leads');
                };

                function applyFilters() {
                    appliedFilters = readFilterForm();
                    window.__plUpdateFilterUi();
                    runSearch();
                }

                $('#plFilterApply').on('click', applyFilters);

                $('#plFilterPanel').on('keydown', 'input.pl-filter', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        applyFilters();
                    }
                });

                // Clearing the form also clears what was applied — but only
                // costs a search when something was actually applied.
                $('#plClearFilters').on('click', function () {
                    $('.pl-filter').val('');
                    var hadApplied = Object.keys(appliedFilters).length > 0;
                    appliedFilters = {};
                    window.__plUpdateFilterUi();
                    if (hadApplied) runSearch();
                });

                // The filter button beside the search box shows / hides the
                // panel; the badge on it keeps active filters visible while the
                // panel is closed. Location select2s are built on first open,
                // since they size wrongly when initialised on a hidden element.
                function setPanelOpen(open) {
                    $('#plFilterPanel').toggle(open);
                    $('#plFilterToggle').toggleClass('active', open).attr('aria-expanded', open);
                    if (open && window.__plInitLocationCascade) window.__plInitLocationCascade();
                }

                $('#plFilterToggle').on('click', function () {
                    setPanelOpen(!$('#plFilterPanel').is(':visible'));
                });

                $('#plFilterClose').on('click', function () {
                    setPanelOpen(false);
                });

                /* Export every lead matching the active filters + search — not
                   just the drawn page, so the file matches what the count says. */
                $('#plExportBtn').on('click', function () {
                    var $btn = $(this).prop('disabled', true);
                    fetchFilteredLeadIds(function (ids) {
                        $btn.prop('disabled', false);
                        if (!ids.length) { alert('No leads to export.'); return; }
                        var $form = $('<form>', { method: 'POST', action: '{{ route('setu-ui.leads.export') }}' });
                        $form.append($('<input>', { type: 'hidden', name: '_token', value: '{{ csrf_token() }}' }));
                        $form.append($('<input>', { type: 'hidden', name: 'ids', value: ids.join(',') }));
                        $('body').append($form);
                        $form.trigger('submit');
                        $form.remove();
                    }, function () {
                        $btn.prop('disabled', false);
                        alert('Could not prepare the export. Try again.');
                    });
                });
            })();

            /* ── List filters: Country → State → City cascade ─────────────
               Uses the SAME shared location JSON as the contact form / bulk
               actions (admin.location.* → public/assets/json/*.json), so the
               dropdowns offer the full library. The hidden .pl-filter inputs
               carry the selected NAME, which the row filter matches on. ------- */
            // Lazily initialised the first time the filter panel is opened.
            // select2 renders with a broken (zero) width when initialised on a
            // hidden element, and the panel starts hidden — so we defer this
            // until it is actually visible.
            window.__plInitLocationCascade = (function () {
                var initialized = false;
                return function () {
                if (initialized) return;
                if (!$('#pl_country_select').length || typeof $.fn.select2 === 'undefined') return;
                initialized = true;

                var ROUTES = {
                    countries: '{{ route('admin.location.countries') }}',
                    states:    '{{ route('admin.location.states') }}',
                    cities:    '{{ route('admin.location.cities') }}',
                };
                // Most data is India-based; preload its states/cities so State/City
                // stay searchable even while Country is left on "Any".
                var INDIA_COUNTRY_ID = 101;

                var $country = $('#pl_country_select');
                var $state   = $('#pl_state_select');
                var $city    = $('#pl_city_select');

                // The hidden .pl-filter inputs are what the Search button reads;
                // picking a location only fills them, it doesn't search.
                function setHidden(id, val) {
                    var el = document.getElementById(id);
                    if (el) el.value = val || '';
                }

                $country.select2({ placeholder: 'Any', allowClear: true, width: '100%' });
                $state.select2({ placeholder: 'Any', allowClear: true, width: '100%' });
                $city.select2({
                    placeholder: 'Any',
                    allowClear: true,
                    width: '100%',
                    minimumInputLength: 0,
                    ajax: {
                        url: ROUTES.cities,
                        dataType: 'json',
                        delay: 300,
                        data: function (params) { return { state_id: $state.val(), q: params.term || '' }; },
                        // Contact stores the city NAME, so the option value IS the name.
                        processResults: function (data) {
                            return { results: data.map(function (c) { return { id: c.name, text: c.name }; }) };
                        },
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

                // change.select2 updates the widget WITHOUT firing these handlers,
                // so cascading resets never loop back into each other.
                $country.on('change', function () {
                    var id = $(this).val();
                    var name = $(this).find('option:selected').text();
                    setHidden('pl_country', id && name !== 'Any' ? name : '');
                    setHidden('pl_state', '');
                    setHidden('pl_city', '');
                    $city.empty().val(null).trigger('change.select2');
                    loadStates(id || INDIA_COUNTRY_ID);
                });
                $state.on('change', function () {
                    var name = $(this).find('option:selected').text();
                    setHidden('pl_state', name && name !== 'Any' ? name : '');
                    setHidden('pl_city', '');
                    $city.empty().val(null).trigger('change.select2');
                });
                $city.on('change', function () {
                    setHidden('pl_city', $(this).val() || '');
                });

                // Reset the select2 widgets when the panel's "Clear filters" is used
                // (that handler already empties the hidden .pl-filter inputs).
                $('#plClearFilters').on('click', function () {
                    $country.val('').trigger('change.select2');
                    $city.empty().val(null).trigger('change.select2');
                    loadStates(INDIA_COUNTRY_ID);
                });

                loadCountries();
                };
            })();

            /* A column badge is the stage's total on the server, not the number
               of cards rendered — only one page is on screen. Moves in and out
               of a column adjust the running total by hand. */
            window.adjustStageTotal = function(stageId, delta) {
                if (stageId === undefined || stageId === null || stageId === '') return;
                setStageTotal(stageId, Math.max(0, (parseInt(boardTotals[stageId], 10) || 0) + delta));
            };

            // Counts are maintained by adjustStageTotal; search runs server-side.
            // Both kept as no-ops so existing callers stay valid.
            window.refreshKanbanSearchCache = function() {};
            window.updateLeadCounts = function() {};


            /*  View Toggle  */
            var $kanban = $('#kanbanView');
            var $list = $('#listView');
            var $btnPipeline = $('#btnPipelineView');
            var $btnList = $('#btnListView');

            function activateView(mode) {
                $kanban[0].style.display = '';
                $list[0].style.display = '';
                if (mode === 'list') {
                    $kanban.hide();
                    $list.addClass('is-active');
                    $btnPipeline.removeClass('active');
                    $btnList.addClass('active');
                    // The table's first draw happens while it is hidden, so its
                    // columns size against a zero-width layout; re-measure now
                    // that it is on screen.
                    if ($('#pipelineDataTable').length) pipelineTable.columns.adjust();
                } else {
                    $list.removeClass('is-active');
                    $kanban.show();
                    $btnPipeline.addClass('active');
                    $btnList.removeClass('active');
                }
                // A search made while this view was hidden only marked it stale.
                if (staleViews[mode]) reloadView(mode);
                try {
                    localStorage.setItem(VIEW_STORAGE_KEY, mode);
                } catch (e) {}
            }

            activateView(initialView);

            $btnPipeline.on('click', function() {
                activateView('pipeline');
            });
            $btnList.on('click', function() {
                activateView('list');
            });

            /*  List View: Row open-lead (delegate to non-checkbox cells)  */
            $(document).on('click', '.lv-open-lead', function(e) {
                e.stopPropagation();
                var $row = $(this).closest('.lv-row');
                if (typeof window.openLeadPanel === 'function') {
                    window.openLeadPanel(
                        $row.data('stage-id'),
                        $row.data('stage-name'),
                        $row.data('lead-id') || null
                    );
                }
            });

            /*  Bulk Selection  */
            var $bulkBar = $('#lvBulkBar');
            var $bulkCount = $('#lvBulkCount');
            var BULK_URL = '{{ route('admin.leads.bulk_action') }}';

            /* Selection is a set of lead ids held here, NOT the ticked
               checkboxes on screen: with server-side paging the rows are thrown
               away and rebuilt on every draw, so anything read from the DOM
               would silently lose whatever the user picked on another page.

               The header checkbox means "every lead matching the current search
               + filters" — it asks the server for the full id list rather than
               ticking the twenty rows that happen to be drawn. */
            var lvSelected = {};      // lead id → true
            var lvSelectedCount = 0;
            var lvSelectAllBusy = false;

            function lvSelectedIds() {
                return Object.keys(lvSelected);
            }

            function lvSetSelected(id, on) {
                id = String(id);
                if (on && !lvSelected[id]) { lvSelected[id] = true; lvSelectedCount++; }
                else if (!on && lvSelected[id]) { delete lvSelected[id]; lvSelectedCount--; }
            }

            /* Re-tick the drawn rows from the selection set, and put the header
               checkbox into the right one of its three states. */
            function syncSelectionUi() {
                var drawn = 0, drawnSelected = 0;
                $('#pipelineDataTable tbody .lv-row-check').each(function() {
                    var on = !!lvSelected[String($(this).val())];
                    drawn++;
                    if (on) drawnSelected++;
                    $(this).prop('checked', on).closest('tr').toggleClass('is-selected', on);
                });

                if (lvSelectedCount > 0) {
                    $bulkCount.text(lvSelectedCount + ' lead' + (lvSelectedCount > 1 ? 's' : '') + ' selected');
                    $bulkBar.addClass('is-visible');
                } else {
                    $bulkBar.removeClass('is-visible');
                }

                var info = $('#pipelineDataTable').length ? pipelineTable.page.info() : null;
                var matching = info ? info.recordsDisplay : 0;
                var all = matching > 0 && lvSelectedCount >= matching;
                $('#lvSelectAll')
                    .prop('checked', all)
                    .prop('indeterminate', !all && (drawnSelected > 0 || lvSelectedCount > 0) && drawn > 0);
            }

            function clearSelection() {
                lvSelected = {};
                lvSelectedCount = 0;
                syncSelectionUi();
            }
            // Filter changes clear the selection — see initListRefineFilters.
            window.lvClearSelection = clearSelection;

            $(document).on('change', '#lvSelectAll', function() {
                var $box = $(this);
                if (lvSelectAllBusy) return;

                if (!$box.is(':checked')) {
                    clearSelection();
                    return;
                }

                // Tick everything that matches, across every page.
                lvSelectAllBusy = true;
                $box.prop('disabled', true);
                fetchFilteredLeadIds(function(ids) {
                    lvSelected = {};
                    lvSelectedCount = 0;
                    ids.forEach(function(id) { lvSetSelected(id, true); });
                    lvSelectAllBusy = false;
                    $box.prop('disabled', false);
                    syncSelectionUi();
                }, function() {
                    lvSelectAllBusy = false;
                    $box.prop('disabled', false).prop('checked', false);
                    Swal.fire({ icon: 'error', title: 'Error', text: 'Could not select all leads. Try again.' });
                });
            });

            $(document).on('change', '.lv-row-check', function() {
                lvSetSelected($(this).val(), $(this).is(':checked'));
                syncSelectionUi();
            });

            // Rows are rebuilt on every page/sort/filter draw, so restore their
            // ticks — and refresh the filter panel's "x of y" from the same draw.
            pipelineTable.on('draw', function() {
                syncSelectionUi();
                var info = pipelineTable.page.info();
                if (window.__plUpdateFilterUi && info) window.__plUpdateFilterUi(info.recordsDisplay, info.recordsTotal);
            });

            $('#lvBtnClearSel').on('click', clearSelection);

            /* Bulk actions run on the selection set, which may be far larger
               than the drawn page. The views reload afterwards (the hidden
               one when next shown) rather than being patched in place — the
               rows that changed are mostly not on screen, and the stage
               totals move too. */
            function refreshAfterBulk() {
                reloadViews();
            }

            function doBulkRequest(action, extra, successMsg) {
                var ids = lvSelectedIds();
                if (!ids.length) return;
                var data = $.extend({
                    _token: '{{ csrf_token() }}',
                    action: action,
                    // Joined into ONE field: a select-all can run into thousands of
                    // ids, and lead_ids[] would blow past PHP's max_input_vars and
                    // be silently truncated. The request splits it back apart.
                    lead_ids: ids.join(',')
                }, extra);
                $.ajax({
                    url: BULK_URL,
                    type: 'POST',
                    data: data,
                    success: function(res) {
                        if (res.success) {
                            Swal.fire({
                                icon: 'success',
                                title: successMsg,
                                timer: 1400,
                                showConfirmButton: false
                            });
                            clearSelection();
                            refreshAfterBulk();
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: res.message
                            });
                        }
                    },
                    error: function(xhr) {
                        var e = xhr.responseJSON;
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: e ? e.message : 'Request failed.'
                        });
                    }
                });
            }

            /* Done */
            $('#lvBtnDone').on('click', function() {
                var ids = lvSelectedIds();
                Swal.fire({
                    title: 'Mark as Done?',
                    text: ids.length + ' lead(s) will be marked as Won.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#27ae60',
                    confirmButtonText: 'Mark Done'
                }).then(function(r) {
                    if (!r.isConfirmed) return;
                    doBulkRequest('done', {}, 'Marked as Done!');
                });
            });

            /* Reassign */
            $('#lvBtnReassign').on('click', function() {
                var modal = new bootstrap.Modal(document.getElementById('lvReassignModal'));
                modal.show();
            });
            $('#lvReassignConfirm').on('click', function() {
                var userId = $('#lvReassignUser').val();
                bootstrap.Modal.getInstance(document.getElementById('lvReassignModal')).hide();
                doBulkRequest('reassign', {
                    assigned_to: userId
                }, 'Leads Reassigned!');
            });

            /* Change Stage */
            $('#lvBtnStage').on('click', function() {
                var modal = new bootstrap.Modal(document.getElementById('lvStageModal'));
                modal.show();
            });
            $('#lvStageConfirm').on('click', function() {
                var stageId = $('#lvStageSelect').val();
                bootstrap.Modal.getInstance(document.getElementById('lvStageModal')).hide();
                doBulkRequest('change_stage', {
                    stage_id: stageId
                }, 'Stage Updated!');
            });

            /* Change Pipeline */
            var LV_PIPELINES = @json($lvPipelineOptions);
            var $lvPipelineSelect = $('#lvPipelineSelect');
            var $lvPipelineStage = $('#lvPipelineStageSelect');
            var $lvPipelineUser = $('#lvPipelineUserSelect');

            // Stages follow the chosen pipeline, and the assignee is preset to
            // its responsible user (master pipelines have none: keep current).
            function fillPipelineStages() {
                var opts = LV_PIPELINES[$lvPipelineSelect.val()] || { stages: [], responsible_id: null };
                $lvPipelineStage.empty();
                opts.stages.forEach(function(s) {
                    $lvPipelineStage.append($('<option>').val(s.id).text(s.name));
                });
                var userId = opts.responsible_id ? String(opts.responsible_id) : '';
                $lvPipelineUser.val($lvPipelineUser.find('option[value="' + userId + '"]').length ? userId : '');
            }
            $lvPipelineSelect.on('change', fillPipelineStages);

            $('#lvBtnPipeline').on('click', function() {
                // Start on a pipeline other than the one on screen.
                var current = '{{ $pipeline->id ?? '' }}';
                $lvPipelineSelect.val($lvPipelineSelect.find('option').filter(function() {
                    return this.value !== current;
                }).first().val());
                fillPipelineStages();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('lvPipelineModal')).show();
            });

            $('#lvPipelineConfirm').on('click', function() {
                var stageId = $lvPipelineStage.val();
                if (!stageId) {
                    Swal.fire({ icon: 'warning', title: 'This pipeline has no stages yet.' });
                    return;
                }
                bootstrap.Modal.getInstance(document.getElementById('lvPipelineModal')).hide();
                doBulkRequest('change_pipeline', {
                    pipeline_id: $lvPipelineSelect.val(),
                    stage_id: stageId,
                    assigned_to: $lvPipelineUser.val() || ''
                }, 'Pipeline Changed!');
            });

            /* Delete */
            $('#lvBtnDelete').on('click', function() {
                var ids = lvSelectedIds();
                Swal.fire({
                    title: 'Delete ' + ids.length + ' lead(s)?',
                    text: 'This cannot be undone.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e74c3c',
                    confirmButtonText: 'Delete'
                }).then(function(r) {
                    if (!r.isConfirmed) return;
                    doBulkRequest('delete', {}, 'Deleted!');
                });
            });

            /*  Open lead panel on + / title click  */
            $(document).on('click', '[data-action="open-lead"]', function(e) {
                e.stopPropagation();
                var $el = $(this);
                // Find data attributes from the element itself or its nearest relevant parent
                var stageId = $el.data('stage-id') || $el.closest('.lead-mini-card, .lv-row').data(
                    'stage-id');
                var stageName = $el.data('stage-name') || $el.closest('.lead-mini-card, .lv-row').data(
                    'stage-name');
                var leadId = $el.data('lead-id') || $el.closest('.lead-mini-card, .lv-row').data(
                    'lead-id') || null;

                if (typeof window.openLeadPanel === 'function') {
                    window.openLeadPanel(stageId, stageName, leadId);
                } else {
                    console.error(
                        '[Pipeline] openLeadPanel is not defined. Check lead_panel.blade.php is included.'
                    );
                }
            });

            /*  Single Click Highlight & Double Click Popup  */
            $(document).on('click', '.lead-mini-card', function(e) {
                // Toggle highlight class on single click
                $('.lead-mini-card').not(this).removeClass('is-highlighted');
                $(this).toggleClass('is-highlighted');
            });

            $(document).on('dblclick', '.lead-mini-card', function(e) {
                var $card = $(this);
                var leadId = $card.data('lead-id');
                var leadTitle = $card.data('lead-title');
                var stageId = $card.data('stage-id');
                var stageName = $card.data('stage-name');
                window._currentLeadId = leadId;
                window._currentLeadStageId = stageId;
                window._currentLeadStageName = stageName;

                // Show loading state
                $('#popupFollowupFeed').html(`
                    <div class="text-center py-5 text-muted">
                        <div class="spinner-border spinner-border-sm mb-2" role="status"></div>
                        <div>Loading follow-up feed for ${leadTitle}...</div>
                    </div>
                `);

                // Show the modal first so user sees loading
                var modalEl = document.getElementById('leadDetailPopupModal');
                var myModal = bootstrap.Modal.getOrCreateInstance(modalEl);
                myModal.show();

                // Fetch feed via AJAX
                $.ajax({
                    url: `{{ url('leads') }}/${leadId}/followup-feed`,
                    type: 'GET',
                    success: function(html) {
                        $('#popupFollowupFeed').html(html);
                    },
                    error: function() {
                        $('#popupFollowupFeed').html(`
                            <div class="text-center py-5 text-danger">
                                <i class="fi fi-rr-cross-circle mb-2" style="font-size:2rem;"></i>
                                <div>Error loading follow-up feed.</div>
                            </div>
                        `);
                    }
                });
            });

            // Refresh feed helper
            function refreshFollowupFeed() {
                if (!window._currentLeadId) return;
                $.ajax({
                    url: `{{ url('leads') }}/${window._currentLeadId}/followup-feed`,
                    type: 'GET',
                    success: function(html) {
                        $('#popupFollowupFeed').html(html);
                    }
                });
            }

            window.toggleSubtype = function(el) {
                var $el = $(el);
                var $subtype = $el.closest('.fc-options-row').find('.fc-subtype-select');
                if ($el.val() === 'call' || $el.val() === 'whatsapp') {
                    $subtype.show();
                } else {
                    $subtype.hide();
                }
            };

            // Handle Complete To-do
            $(document).on('click', '.fc-btn-complete', function() {
                var $btn = $(this);
                var followupId = $btn.data('id');
                var $container = $btn.closest('.fc-card, .accordion-item');
                var result = $container.find('.fc-input-result').val();
                if (result) result = result.trim();

                var followupType = $container.find('.fc-subtype-select').val();
                var nextDate = $container.find('.fc-datepicker-hidden').val();

                // Validation
                var isValid = true;
                $container.find('.fc-error').hide();

                if (!result) {
                    $container.find('.fc-error-result').show();
                    isValid = false;
                }
                if ($container.find('.fc-subtype-select').is(':visible') && !followupType) {
                    $container.find('.fc-error-type').show();
                    isValid = false;
                }

                if (!isValid) return;

                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

                $.ajax({
                    url: `{{ url('followups') }}/${followupId}/complete`,
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        result: result,
                        followup_type: followupType,
                        next_followup_date: nextDate
                    },
                    success: function(res) {
                        if (typeof refreshUnifiedTimelineFeeds === 'function') {
                            refreshUnifiedTimelineFeeds();
                        } else {
                            refreshFollowupFeed();
                        }
                    },
                    error: function() {
                        $btn.prop('disabled', false).text('Complete task');
                    }
                });
            });

            window.triggerCalendar = function(el, id) {
                var $trigger = $(el);
                var $container = $trigger.closest('.fc-options-row');
                var $input = $container.find('.fc-datepicker-hidden');
                var $display = $container.find('.fc-selected-date-display');

                if (!$input[0]._flatpickr) {
                    $input.flatpickr({
                        disableMobile: "true",
                        minDate: "today",
                        onChange: function(selectedDates, dateStr) {
                            $display.text('Scheduled: ' + dateStr);
                            $trigger.closest('.fc-options-row').find('.fc-reschedule-btn').css(
                                'font-weight', 'normal').css('color', '');
                        }
                    });
                }
                $input[0]._flatpickr.open();
            };

            // Handle Delete Followup
            $(document).on('click', '.fc-delete', function() {
                var followupId = $(this).data('id');
                Swal.fire({
                    title: 'Delete follow-up?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    confirmButtonText: 'Delete'
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: `{{ url('followups') }}/${followupId}`,
                            type: 'DELETE',
                            data: {
                                _token: '{{ csrf_token() }}'
                            },
                            success: function() {
                                if (typeof refreshUnifiedTimelineFeeds === 'function') {
                                    refreshUnifiedTimelineFeeds();
                                } else {
                                    refreshFollowupFeed();
                                }
                            }
                        });
                    }
                });
            });

            // Handle Calendar Trigger (Icon click)
            $(document).on('click', '.fc-calendar-trigger', function() {
                var $trigger = $(this);
                var id = $trigger.data('id');
                window.triggerCalendar($trigger[0], id);
            });

            // Handle Reschedule Button Click (Shortcuts for single calendar)
            $(document).on('click', '.fc-reschedule-btn', function() {
                var $btn = $(this);
                var id = $btn.data('id');
                var defaultDays = $btn.data('default-days');
                var $container = $btn.closest('.fc-options-row');
                var $input = $container.find('.fc-datepicker-hidden');
                var $display = $container.find('.fc-selected-date-display');

                var newDate = new Date();
                newDate.setDate(newDate.getDate() + parseInt(defaultDays));
                var dateStr = newDate.toISOString().split('T')[0];

                if (!$input[0]._flatpickr) {
                    $input.flatpickr({
                        disableMobile: "true",
                        minDate: "today",
                        defaultDate: newDate,
                        onChange: function(selectedDates, dStr) {
                            $display.text('Scheduled: ' + dStr);
                            $container.find('.fc-reschedule-btn').css('font-weight', 'normal')
                                .css('color', '');
                        }
                    });
                } else {
                    $input[0]._flatpickr.setDate(newDate);
                }

                $display.text('Scheduled: ' + $input.val());
                $container.find('.fc-reschedule-btn').css('font-weight', 'normal').css('color', '');
                $btn.css('font-weight', 'bold').css('color', '#5955D1');
            });

            // Handle Type Change
            $(document).on('change', '.fc-type-select', function() {
                var followupId = $(this).data('id');
                var type = $(this).val();

                $.ajax({
                    url: `{{ url('followups') }}/${followupId}/type`,
                    type: 'PATCH',
                    data: {
                        _token: '{{ csrf_token() }}',
                        type: type
                    },
                    success: function() {
                        if (typeof refreshUnifiedTimelineFeeds === 'function') {
                            refreshUnifiedTimelineFeeds();
                        } else {
                            refreshFollowupFeed();
                        }
                    }
                });
            });

            // Confirms on the button, then restores it. Shared with lead_panel's
            // copyToClipboard(). The original markup is cached so a second click
            // mid-animation can't lock the button into the "Copied" state.
            window.flashCopied = function(btn) {
                var $btn = $(btn);
                if (!$btn.length) return;

                if (!$btn.data('copyOriginal')) {
                    $btn.data('copyOriginal', $btn.html());
                }
                clearTimeout($btn.data('copyTimer'));

                $btn.addClass('is-copied')
                    .html('<i class="fi fi-rr-check"></i><span class="fc-copy-label">Copied</span>');

                $btn.data('copyTimer', setTimeout(function() {
                    $btn.removeClass('is-copied').html($btn.data('copyOriginal'));
                    $btn.removeData('copyOriginal copyTimer');
                }, 1400));
            };

            // Older browsers / non-HTTPS origins have no navigator.clipboard.
            window.writeToClipboard = function(text) {
                if (navigator.clipboard && window.isSecureContext) {
                    return navigator.clipboard.writeText(text);
                }
                var $tmp = $('<textarea>').css({
                    position: 'fixed',
                    opacity: 0
                }).val(text).appendTo('body');
                $tmp[0].select();
                var ok = document.execCommand('copy');
                $tmp.remove();
                return ok ? $.Deferred().resolve().promise() : $.Deferred().reject().promise();
            };

            // Handle Copy Description
            $(document).on('click', '.fc-copy-btn', function() {
                var $btn = $(this);
                var id = $btn.data('id');
                var text = $('#desc-' + id).text().trim();

                if (!text) return;

                $.when(window.writeToClipboard(text)).then(function() {
                    window.flashCopied($btn);
                });
            });

            // One-click copy of a card's phone number. The click stops here so
            // it doesn't also highlight the card, and a quick double click
            // doesn't open the lead.
            $(document).on('click', '.lmc-copy-phone', function(e) {
                e.stopPropagation();
                var $btn = $(this);
                var phone = ($btn.attr('data-phone') || '').trim();
                if (!phone) return;

                $.when(window.writeToClipboard(phone)).then(function() {
                    clearTimeout($btn.data('copyTimer'));
                    $btn.addClass('is-copied').html('<i class="fi fi-rr-check"></i><span>Copied</span>');
                    $btn.data('copyTimer', setTimeout(function() {
                        $btn.removeClass('is-copied').html('<i class="fi fi-rr-copy"></i>');
                    }, 1400));
                });
            });

            $(document).on('dblclick', '.lmc-copy-phone', function(e) {
                e.stopPropagation();
            });

            var $dropZones = $('#kanbanDropZones');
            var _draggedLeadId = null;
            var _draggedItem = null;

            /*  Drag & Drop (SortableJS)  */
            var isDragging = false;
            document.querySelectorAll('.kanban-col-body').forEach(function(colBody) {
                new Sortable(colBody, {
                    group: 'leads',
                    // The column scroller also holds the "Load more" button;
                    // without this it would be draggable like a card.
                    draggable: '.lead-mini-card',
                    animation: 180,
                    ghostClass: 'sortable-ghost',
                    dragClass: 'sortable-drag',
                    delay: 80,
                    delayOnTouchOnly: true,
                    onStart: function(evt) {
                        isDragging = true;
                        _draggedLeadId = evt.item.dataset.leadId;
                        _draggedItem = evt.item;
                        $dropZones.addClass('is-visible');
                    },
                    onEnd: function(evt) {
                        isDragging = false;
                        $dropZones.removeClass('is-visible');
                        $('.kanban-drop-zone').removeClass('drag-over');

                        var leadId = _draggedLeadId;
                        var toStageId = evt.to.dataset.stageId;
                        var fromStageId = evt.from.dataset.stageId;

                        // If dropped outside any stage but on a drop zone, handeled by drop events
                        // But Sortable might have moved the item if it was dropped on another stage
                        // v5: a shared lead's card is this person's own place for it — move the share, not the lead
                        if (evt.item.dataset.shareId && toStageId) {
                            if (toStageId !== fromStageId) {
                                $.ajax({
                                    url: '{{ url('shares') }}/' + evt.item.dataset.shareId + '/stage',
                                    type: 'POST',
                                    data: { _token: '{{ csrf_token() }}', stage_id: toStageId },
                                    error: function(x) {
                                        Swal.fire({ icon: 'error', title: 'Not moved', text: (x.responseJSON && x.responseJSON.message) || 'Could not move the shared lead.' });
                                    }
                                });
                                evt.item.dataset.stageId = toStageId;
                                window.adjustStageTotal(fromStageId, -1);
                                window.adjustStageTotal(toStageId, 1);
                            }
                            _draggedLeadId = null;
                            _draggedItem = null;
                            keepLoadMoreLast();
                            return;
                        }
                        if (toStageId && (toStageId !== fromStageId || evt.newIndex !== evt
                                .oldIndex)) {
                            var priority = evt.newIndex;
                            $.ajax({
                                url: '{{ url('leads') }}/' + leadId + '/stage',
                                type: 'PATCH',
                                data: {
                                    _token: '{{ csrf_token() }}',
                                    stage_id: toStageId,
                                    priority: priority
                                },
                                error: function() {
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'Error',
                                        text: 'Could not move lead. Try again.'
                                    });
                                }
                            });
                            evt.item.dataset.stageId = toStageId;

                            // Badges show server totals, so a move has to be
                            // booked against both columns by hand.
                            if (toStageId !== fromStageId) {
                                window.adjustStageTotal(fromStageId, -1);
                                window.adjustStageTotal(toStageId, 1);
                            }
                        }

                        _draggedLeadId = null;
                        _draggedItem = null;
                        keepLoadMoreLast();
                    }
                });
            });

            // Handle Drop Zones with SortableJS for better reliability
            document.querySelectorAll('.kanban-drop-zone').forEach(function(zone) {
                new Sortable(zone, {
                    group: 'leads',
                    onAdd: function(evt) {
                        var leadId = evt.item.dataset.leadId;
                        var action = zone.dataset.action;
                        var $item = $(evt.item);
                        if (evt.item.dataset.shareId) {
                            // shared with you: won / lost / delete belong to the lead's owner
                            evt.from.insertBefore(evt.item, evt.from.children[evt.oldIndex] || null);
                            Swal.fire({ toast: true, position: 'bottom-end', icon: 'info', title: 'Shared lead: only its owner can close or delete it.', timer: 3000, showConfirmButton: false });
                            return;
                        }

                        // Don't actually move the item in DOM, we'll handle success/removal manually
                        // But Sortable has already moved it here, so we might want to hide it immediately
                        $item.hide();
                        // The column it came from — needed to book the count
                        // change once the action is confirmed.
                        var fromStageId = evt.from.dataset.stageId;

                        var title = '';
                        var text = '';
                        var confirmBtn = '';
                        var confirmColor = '';
                        var successMsg = '';

                        if (action === 'won') {
                            title = 'Mark as Won?';
                            text = 'This lead will be marked as WON.';
                            confirmBtn = 'Yes, Won!';
                            confirmColor = '#27ae60';
                            successMsg = 'Marked as Won!';
                        } else if (action === 'lost') {
                            title = 'Mark as Lost?';
                            text = 'This lead will be marked as LOST.';
                            confirmBtn = 'Yes, Lost';
                            confirmColor = '#6c757d';
                            successMsg = 'Marked as Lost!';
                        } else if (action === 'delete') {
                            title = 'Delete Lead?';
                            text = 'This lead will be moved to trash (Soft Delete).';
                            confirmBtn = 'Yes, Delete';
                            confirmColor = '#e74c3c';
                            successMsg = 'Lead Deleted!';
                        }

                        Swal.fire({
                            title: title,
                            text: text,
                            icon: 'question',
                            showCancelButton: true,
                            confirmButtonColor: confirmColor,
                            confirmButtonText: confirmBtn,
                            cancelButtonText: 'Cancel'
                        }).then((result) => {
                            if (result.isConfirmed) {
                                $.ajax({
                                    url: '{{ route('admin.leads.bulk_action') }}',
                                    type: 'POST',
                                    data: {
                                        _token: '{{ csrf_token() }}',
                                        action: action === 'won' ? 'done' :
                                            action,
                                        lead_ids: [leadId]
                                    },
                                    success: function(res) {
                                        if (res.success) {
                                            Swal.fire({
                                                icon: 'success',
                                                title: successMsg,
                                                timer: 1500,
                                                showConfirmButton: false
                                            });
                                            $item.remove();
                                            window.adjustStageTotal(
                                                fromStageId, -1);
                                        } else {
                                            $item.show();
                                            evt.from.appendChild(evt
                                            .item); // Move back
                                            keepLoadMoreLast();
                                            Swal.fire('Error', res.message,
                                                'error');
                                        }
                                    },
                                    error: function() {
                                        $item.show();
                                        evt.from.appendChild(evt
                                        .item); // Move back
                                        keepLoadMoreLast();
                                        Swal.fire('Error',
                                            'Request failed.', 'error');
                                    }
                                });
                            } else {
                                $item.show();
                                evt.from.appendChild(evt.item); // Move back
                                keepLoadMoreLast();
                            }
                        });
                    }
                });
            });

            /*  Kanban drag-to-scroll (disabled while card-dragging)  */
            var board = document.getElementById('kanbanBoard');
            if (board) {
                var isDown = false,
                    startX, scrollLeft;
                board.addEventListener('mousedown', function(e) {
                    if (isDragging || e.target.closest('button') || e.target.closest('a') || e.target
                        .closest('.lead-mini-card')) return;
                    isDown = true;
                    startX = e.pageX - board.offsetLeft;
                    scrollLeft = board.scrollLeft;
                });
                board.addEventListener('mouseleave', function() {
                    isDown = false;
                });
                board.addEventListener('mouseup', function() {
                    isDown = false;
                });
                board.addEventListener('mousemove', function(e) {
                    if (!isDown) return;
                    e.preventDefault();
                    board.scrollLeft = scrollLeft - (e.pageX - board.offsetLeft - startX) * 1.5;
                });
            }

            @if ($pipeline && !$pipeline->is_master)
                /*  Vacation mode
                 *
                 *  Both entry points — the dropdown item and the banner's Turn
                 *  Off button — run the same flow: ask the server what the flip
                 *  would do, show those numbers in the confirm, then flip it.
                 *  The preview matters most on resume, where the admin is about
                 *  to move every follow-up date in the pipeline and deserves to
                 *  see how many and how far before saying yes.
                 */
                var vacationBusy = false;

                function runVacationToggle() {
                    if (vacationBusy) return;
                    vacationBusy = true;

                    $.ajax({
                        url: '{{ route('admin.pipelines.vacation_preview', $pipeline->id) }}',
                        type: 'GET',
                        success: function(res) {
                            if (!res.success) {
                                vacationBusy = false;
                                return;
                            }

                            var p = res.preview || {};
                            var title, html, confirmText;

                            if (res.is_paused) {
                                title = 'Turn off vacation mode?';
                                html = '<div style="text-align:left;font-size:14px;line-height:1.7;">' +
                                    'Paused for <strong>' + (p.days || 0) + ' day(s)</strong>' +
                                    (res.paused_at ? ' (since ' + res.paused_at + ')' : '') + '.<br><br>' +
                                    'Resuming will:<br>' +
                                    '&bull; move <strong>' + (p.followups || 0) + '</strong> follow-up(s) forward ' +
                                        (p.days || 0) + ' day(s)<br>' +
                                    '&bull; move <strong>' + (p.reminders || 0) + '</strong> reminder(s) by the same<br>' +
                                    '&bull; create follow-ups for <strong>' + (p.leads_awaiting_followups || 0) +
                                        '</strong> lead(s) that arrived during the break' +
                                    '</div>';
                                confirmText = 'Yes, resume';
                            } else {
                                title = 'Turn on vacation mode?';
                                html = '<div style="text-align:left;font-size:14px;line-height:1.7;">' +
                                    '<strong>' + (p.followups || 0) + '</strong> follow-up(s) and <strong>' +
                                        (p.reminders || 0) + '</strong> reminder(s) will be frozen where they are.<br><br>' +
                                    'While paused, nothing in this pipeline is marked missed or rescheduled, ' +
                                    'and leads entering a stage get no follow-ups. This affects every ' +
                                    'responsible user on the pipeline.' +
                                    '</div>';
                                confirmText = 'Yes, pause';
                            }

                            Swal.fire({
                                title: title,
                                html: html,
                                icon: 'question',
                                showCancelButton: true,
                                confirmButtonColor: '#5955d1',
                                cancelButtonColor: '#6c757d',
                                confirmButtonText: confirmText
                            }).then(function(result) {
                                if (!result.isConfirmed) {
                                    vacationBusy = false;
                                    return;
                                }

                                $.ajax({
                                    url: '{{ route('admin.pipelines.toggle_vacation', $pipeline->id) }}',
                                    type: 'PUT',
                                    data: {
                                        _token: '{{ csrf_token() }}'
                                    },
                                    success: function(res2) {
                                        if (res2.success) {
                                            Swal.fire('Done', res2.message, 'success')
                                                .then(function() {
                                                    window.location.reload();
                                                });
                                        } else {
                                            vacationBusy = false;
                                            Swal.fire('Failed', res2.message ||
                                                'Could not change vacation mode.', 'error');
                                        }
                                    },
                                    error: function(xhr) {
                                        vacationBusy = false;
                                        var msg = (xhr.responseJSON && xhr.responseJSON.message) ||
                                            'Could not change vacation mode.';
                                        Swal.fire('Failed', msg, 'error');
                                    }
                                });
                            });
                        },
                        error: function() {
                            vacationBusy = false;
                            Swal.fire('Failed', 'Could not read vacation status.', 'error');
                        }
                    });
                }

                $('#toggleVacationBtn, #vacationBannerResumeBtn').on('click', runVacationToggle);
            @endif

            @if ($pipeline)
                /*  Delete pipeline  */
                $('#deletePipelineBtn').on('click', function() {
                    Swal.fire({
                        title: 'Are you sure?',
                        text: 'All stages and leads will be deleted.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#5955d1',
                        cancelButtonColor: '#d33',
                        confirmButtonText: 'Yes, delete it!'
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            $.ajax({
                                url: '{{ route('admin.pipelines.destroy', $pipeline->id) }}',
                                type: 'DELETE',
                                data: {
                                    _token: '{{ csrf_token() }}'
                                },
                                success: function(res) {
                                    if (res.success) {
                                        Swal.fire('Deleted!', 'Pipeline deleted.',
                                            'success').then(function() {
                                            window.location.href = res
                                                .redirect_url;
                                        });
                                    }
                                }
                            });
                        }
                    });
                });

                /*  Stage sortable  */
                if ($('#editStagesContainer').length && typeof Sortable !== 'undefined') {
                    new Sortable(document.getElementById('editStagesContainer'), {
                        animation: 150,
                        handle: '.drag-handle',
                        ghostClass: 'bg-light'
                    });
                }

                /*  Responsibles multi-select inside Manage Pipeline modal  */
                var $editResponsibles = $('#editPipelineResponsibles');
                var initialResponsibleIds = $editResponsibles.length
                    ? ($editResponsibles.val() || []).map(function(v){ return String(v); })
                    : [];

                function escapeHtmlER(s) {
                    return String(s == null ? '' : s)
                        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                }
                function getInitialsER(name) {
                    var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
                    if (parts.length === 0) return '?';
                    if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
                    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
                }
                function formatResultER(state) {
                    if (!state.id) return state.text;
                    var el = state.element;
                    var name = (el && el.getAttribute('data-name')) || state.text;
                    var email = (el && el.getAttribute('data-email')) || '';
                    var emailHtml = email ? '<span class="pr-email">' + escapeHtmlER(email) + '</span>' : '';
                    return $(
                        '<span class="pr-result">' +
                            '<span class="pr-avatar">' + escapeHtmlER(getInitialsER(name)) + '</span>' +
                            '<span class="pr-meta">' +
                                '<span class="pr-name">' + escapeHtmlER(name) + '</span>' +
                                emailHtml +
                            '</span>' +
                        '</span>'
                    );
                }
                function formatSelectionER(state) {
                    if (!state.id) return state.text;
                    var el = state.element;
                    var name = (el && el.getAttribute('data-name')) || state.text;
                    return $(
                        '<span class="d-inline-flex align-items-center gap-1">' +
                            '<span class="pr-avatar">' + escapeHtmlER(getInitialsER(name)) + '</span>' +
                            '<span class="pr-name">' + escapeHtmlER(name) + '</span>' +
                        '</span>'
                    );
                }
                function matcherER(params, data) {
                    if ($.trim(params.term) === '') return data;
                    if (typeof data.text === 'undefined') return null;
                    var term = params.term.toLowerCase();
                    var el = data.element;
                    var name = ((el && el.getAttribute('data-name')) || data.text || '').toLowerCase();
                    var email = ((el && el.getAttribute('data-email')) || '').toLowerCase();
                    if (name.indexOf(term) > -1 || email.indexOf(term) > -1) return data;
                    return null;
                }

                function initEditResponsiblesSelect() {
                    if (!$editResponsibles.length || typeof $editResponsibles.select2 !== 'function') return;
                    if ($editResponsibles.hasClass('select2-hidden-accessible')) return;
                    $editResponsibles.select2({
                        placeholder: 'Search & select users...',
                        width: '100%',
                        allowClear: true,
                        closeOnSelect: false,
                        dropdownParent: $('#managePipelineModal'),
                        dropdownCssClass: 'select2-container--edit-pipeline-responsibles',
                        containerCssClass: 'select2-container--edit-pipeline-responsibles',
                        templateResult: formatResultER,
                        templateSelection: formatSelectionER,
                        matcher: matcherER,
                        escapeMarkup: function(m){ return m; }
                    });
                }

                $('#managePipelineModal').on('shown.bs.modal', function() {
                    initEditResponsiblesSelect();
                });
                $('#managePipelineModal').on('hidden.bs.modal', function() {
                    $('#editPipelineResponsiblesError').text('');
                    if ($editResponsibles.length) {
                        $editResponsibles.val(initialResponsibleIds).trigger('change');
                    }
                });

                /*  Add Sub Pipeline modal  */
                var $subPipelineResponsibles = $('#subPipelineResponsibles');

                function initSubPipelineResponsiblesSelect() {
                    if (!$subPipelineResponsibles.length || typeof $subPipelineResponsibles.select2 !== 'function') return;
                    if ($subPipelineResponsibles.hasClass('select2-hidden-accessible')) return;
                    $subPipelineResponsibles.select2({
                        placeholder: 'Search & select users...',
                        width: '100%',
                        allowClear: true,
                        closeOnSelect: false,
                        dropdownParent: $('#addSubPipelineModal'),
                        dropdownCssClass: 'select2-container--edit-pipeline-responsibles',
                        containerCssClass: 'select2-container--edit-pipeline-responsibles',
                        templateResult: formatResultER,
                        templateSelection: formatSelectionER,
                        matcher: matcherER,
                        escapeMarkup: function(m){ return m; }
                    });
                }

                $('#addSubPipelineModal').on('shown.bs.modal', function() {
                    initSubPipelineResponsiblesSelect();
                });

                if (new URLSearchParams(window.location.search).get('open_sub_pipeline') === '1') {
                    var subPipelineModalEl = document.getElementById('addSubPipelineModal');
                    if (subPipelineModalEl && window.bootstrap && window.bootstrap.Modal) {
                        window.bootstrap.Modal.getOrCreateInstance(subPipelineModalEl).show();
                    }
                    var cleanUrl = new URL(window.location.href);
                    cleanUrl.searchParams.delete('open_sub_pipeline');
                    window.history.replaceState({}, '', cleanUrl);
                }
                $('#addSubPipelineModal').on('hidden.bs.modal', function() {
                    $('#subPipelineNameError, #subPipelineResponsiblesError, #subPipelineStagesError').text('');
                    $('#subPipelineName').val('').removeClass('is-invalid');
                    $('#subPipelineStagesContainer').empty();
                    if ($subPipelineResponsibles.length) {
                        $subPipelineResponsibles.val(null).trigger('change');
                    }
                });

                function addSubPipelineStageRow(value) {
                    $('#subPipelineStagesContainer').append(
                        '<div class="d-flex align-items-center gap-2 mb-2 sub-pipeline-stage-row">' +
                        '<input type="text" class="form-control form-control-sm sub-pipeline-stage-name" placeholder="Stage Name" value="' +
                        (value ? $('<div>').text(value).html() : '') + '">' +
                        '<a href="javascript:void(0);" class="text-danger remove-sub-pipeline-stage-btn"><i class="fi fi-rr-cross-small"></i></a>' +
                        '</div>'
                    );
                }

                $('#addSubPipelineStageBtn').on('click', function() {
                    addSubPipelineStageRow();
                });
                $(document).on('click', '.remove-sub-pipeline-stage-btn', function() {
                    $(this).closest('.sub-pipeline-stage-row').remove();
                });

                function createSubPipeline() {
                    var name = $('#subPipelineName').val();
                    $('#subPipelineNameError, #subPipelineResponsiblesError, #subPipelineStagesError').text('');
                    $('#subPipelineName').removeClass('is-invalid');

                    if (!name || !name.trim()) {
                        $('#subPipelineNameError').text('Pipeline name is required');
                        $('#subPipelineName').addClass('is-invalid');
                        return;
                    }

                    var responsibleIds = $subPipelineResponsibles.length
                        ? ($subPipelineResponsibles.val() || []).map(function(v){ return parseInt(v, 10); })
                        : [];

                    var stageNames = [];
                    $('.sub-pipeline-stage-name').each(function() {
                        var n = $(this).val();
                        if (n && n.trim()) stageNames.push(n.trim());
                    });

                    $.ajax({
                        url: '{{ route('admin.pipelines.store') }}',
                        type: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}',
                            name: name,
                            is_master: 0,
                            responsibles: responsibleIds,
                            stages: stageNames
                        },
                        success: function(res) {
                            if (res && res.success) {
                                window.location.href = res.redirect_url;
                            } else {
                                $('#subPipelineNameError').text((res && res.message) || 'Failed to create pipeline');
                            }
                        },
                        error: function(xhr) {
                            var e = xhr.responseJSON;
                            $('#subPipelineNameError').text(
                                e && e.errors && e.errors.name ? e.errors.name[0] : (e ? e.message : 'Error')
                            );
                            $('#subPipelineName').addClass('is-invalid');
                        }
                    });
                }

                $('#createSubPipelineBtn').on('click', createSubPipeline);
                $('#addSubPipelineForm').on('submit', function(e) {
                    e.preventDefault();
                    createSubPipeline();
                });

                /*  Add / remove stage rows  */
                $('#addEditStageBtn').on('click', function() {
                    $('#editStagesContainer').append(
                        '<div class="d-flex align-items-center gap-2 mb-2 edit-stage-row">' +
                        '<div class="drag-handle cursor-move"><i class="fi fi-rr-menu-burger text-muted"></i></div>' +
                        '<input type="text" class="form-control form-control-sm edit-stage-name" placeholder="Stage Name">' +
                        '<a href="javascript:void(0);" class="text-danger remove-edit-stage-btn"><i class="fi fi-rr-cross-small"></i></a>' +
                        '</div>'
                    );
                });
                $(document).on('click', '.remove-edit-stage-btn', function() {
                    $(this).closest('.edit-stage-row').remove();
                });

                /*  Save pipeline changes  */
                function syncResponsibles(done) {
                    if (!$editResponsibles.length) {
                        done();
                        return;
                    }
                    var ids = ($editResponsibles.val() || []).map(function(v){ return parseInt(v, 10); })
                        .filter(function(v){ return !isNaN(v); });
                    $.ajax({
                        url: '{{ route('admin.pipelines.update_responsibles', $pipeline->id) }}',
                        type: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}',
                            _method: 'PUT',
                            responsibles: ids
                        },
                        success: function(res) {
                            if (res && res.success) done();
                            else $('#editPipelineResponsiblesError').text(
                                (res && res.message) || 'Failed to update responsibles'
                            );
                        },
                        error: function(xhr) {
                            var e = xhr.responseJSON;
                            if (e && e.errors && e.errors.responsibles) {
                                $('#editPipelineResponsiblesError').text(e.errors.responsibles[0]);
                            } else {
                                var other = null;
                                if (e && e.errors) {
                                    Object.keys(e.errors).forEach(function(k){
                                        if (k.indexOf('responsibles.') === 0) {
                                            other = 'Please select valid users.';
                                        }
                                    });
                                }
                                $('#editPipelineResponsiblesError').text(other || (e && e.message) || 'Error');
                            }
                        }
                    });
                }

                function savePipelineChanges() {
                    var name = $('#editPipelineName').val();
                    var stages = [];
                    var hasStages = $('#editStagesContainer').length > 0;
                    $('#editPipelineNameError, #editStagesError, #editPipelineResponsiblesError').text('');
                    $('#editPipelineName').removeClass('is-invalid');

                    if (hasStages) {
                        $('.edit-stage-row').each(function() {
                            var n = $(this).find('.edit-stage-name').val();
                            if (n.trim()) stages.push({
                                id: $(this).data('stage-id') || null,
                                name: n
                            });
                        });
                        if (!stages.length) {
                            $('#editStagesError').text('At least one stage is required');
                            return;
                        }
                    }
                    if (!name) {
                        $('#editPipelineNameError').text('Pipeline name is required');
                        $('#editPipelineName').addClass('is-invalid');
                        return;
                    }

                    $.ajax({
                        url: '{{ route('admin.pipelines.update', $pipeline->id) }}',
                        type: 'PUT',
                        data: {
                            _token: '{{ csrf_token() }}',
                            name: name
                        },
                        success: function() {
                            var isMasterPipeline = {{ $pipeline && $pipeline->is_master ? 'true' : 'false' }};
                            var afterStages = function() {
                                if (isMasterPipeline) {
                                    window.location.reload();
                                } else {
                                    syncResponsibles(function(){ window.location.reload(); });
                                }
                            };
                            if (!hasStages) {
                                afterStages();
                                return;
                            }
                            $.ajax({
                                url: '{{ route('admin.pipelines.update_stages', $pipeline->id) }}',
                                type: 'POST',
                                data: {
                                    _token: '{{ csrf_token() }}',
                                    stages: stages
                                },
                                success: function(res) {
                                    if (res.success) afterStages();
                                    else $('#editStagesError').text(res.message ||
                                        'Failed to update stages');
                                },
                                error: function(xhr) {
                                    var e = xhr.responseJSON;
                                    $('#editStagesError').text(e && e.errors && e.errors
                                        .stages ? e.errors.stages[0] : (e ? e.message :
                                            'Error'));
                                }
                            });
                        },
                        error: function(xhr) {
                            var e = xhr.responseJSON;
                            $('#editPipelineNameError').text(e && e.errors && e.errors.name ? e.errors
                                .name[0] : (e ? e.message : 'Error'));
                            $('#editPipelineName').addClass('is-invalid');
                        }
                    });
                }

                $('#savePipelineChangesBtn').on('click', savePipelineChanges);
                $('#managePipelineForm').on('submit', function(e) {
                    e.preventDefault();
                    savePipelineChanges();
                });
            @endif

            const followupPriorities = @json($priorities ?? []);

            const followupVariables = [
                { key: 'name', label: 'Contact Name' },
                { key: 'business_name', label: 'Business Name' },
                { key: 'phone', label: 'Phone' },
                { key: 'email', label: 'Email' },
            ];

            // Steps are built in JS, so the product picker is stamped out from a
            // hidden template rendered once with the admin's products.
            function productVariableSelectHtml() {
                const tpl = document.getElementById('productVariableTemplate');
                return tpl ? tpl.innerHTML : '';
            }

            $(document).on('click', '.insert-variable', function(e) {
                e.preventDefault();
                const variable = $(this).data('variable');
                const textarea = $(this).closest('.automation-step').find('.step-description').get(0);
                if (!textarea) return;
                const start = textarea.selectionStart ?? textarea.value.length;
                const end = textarea.selectionEnd ?? textarea.value.length;
                const value = textarea.value;
                textarea.value = value.slice(0, start) + variable + value.slice(end);
                const cursor = start + variable.length;
                textarea.focus();
                textarea.setSelectionRange(cursor, cursor);
            });

            /*  Stage Settings  */
            function createAutomationStep(number, data = {}, type = 'call', isReadOnly = false) {
                const title = data.title || '';
                const description = data.description || '';
                const dayOffset = data.day_offset !== undefined ? data.day_offset : '';
                const priority = data.priority || 'medium';
                const link = data.link || '';
                const aiNotes = String(data.ai_notes || '').replace(/&/g, '&amp;').replace(/</g, '&lt;');

                let priorityOptions = '';
                Object.entries(followupPriorities).forEach(([value, label]) => {
                    priorityOptions +=
                        `<option value="${value}" ${priority === value ? 'selected' : ''}>${label}</option>`;
                });

                let stepHtml = `
            <div class="automation-step mb-3 ${type === 'whatsapp' ? 'is-whatsapp' : ''}" data-step-index="${number - 1}">
                <div class="automation-step-badge ${type === 'whatsapp' ? 'bg-success' : ''}">${number}</div>
                ${!isReadOnly ? `<button type="button" class="btn-remove-step"><i class="fi fi-rr-trash text-white" style="font-size: 10px;"></i></button>` : ''}
                <div class="row g-2 mb-2">
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Day Offset</label>
                        <input type="number" class="form-control form-control-sm step-offset" placeholder="Days" value="${dayOffset}" ${isReadOnly ? 'readonly' : ''}>
                        <div id="error-steps.${number - 1}.day_offset" class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small mb-1">Followup Title</label>
                        <input type="text" class="form-control form-control-sm step-title" placeholder="Enter title" value="${title}" ${isReadOnly ? 'readonly' : ''}>
                        <div id="error-steps.${number - 1}.title" class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Followup Priority</label>
                        <select class="form-select form-select-sm step-priority" ${isReadOnly ? 'disabled' : ''}>
                            ${priorityOptions}
                        </select>
                        <div id="error-steps.${number - 1}.priority" class="invalid-feedback"></div>
                    </div>
                </div>

                ${type === 'whatsapp' ? `
                        <div class="row g-2 mb-2">
                            <div class="col-12">
                                <label class="form-label small mb-1 text-success">WhatsApp Link (Optional)</label>
                                <input type="text" class="form-control form-control-sm step-link" placeholder="Enter WhatsApp URL or shortcut link" value="${link}" ${isReadOnly ? 'readonly' : ''}>
                                <div id="error-steps.${number - 1}.link" class="invalid-feedback"></div>
                            </div>
                        </div>
                        ` : ''}

                <div class="row">
                    <div class="col-12">
                        <label class="form-label small mb-1">Description (Template)</label>
                        ${!isReadOnly ? `
                        <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
                            <span class="small text-muted me-1">Insert:</span>
                            ${followupVariables.map(v => `<button type="button" class="btn btn-outline-primary btn-sm insert-variable py-0 px-2" data-variable="@{{${v.key}}}" style="font-size: 11px;">+ ${v.label}</button>`).join('')}
                            ${productVariableSelectHtml()}
                        </div>
                        ` : ''}
                        <textarea class="form-control form-control-sm step-description" rows="5" placeholder="Enter description (template)" ${isReadOnly ? 'readonly' : ''}>${description}</textarea>
                        <div class="form-text small">Use variables like <code>@{{name}}</code>, <code>@{{business_name}}</code>, <code>@{{phone}}</code>, <code>@{{email}}</code> — they're replaced with the lead's details when the follow-up is created. Products picked from <strong>+ Product</strong> insert tags like <code>@{{product_name:12}}</code> (also <code>@{{product_price:12}}</code>, <code>@{{product_sku:12}}</code>) and always resolve to the product's current details.</div>
                        <div id="error-steps.${number - 1}.description" class="invalid-feedback"></div>
                        <label class="form-label small mb-1 mt-2">AI Notes</label>
                        <textarea class="form-control form-control-sm step-ai-notes" rows="3" placeholder="Notes for the AI handling this follow-up (not sent to the lead)" ${isReadOnly ? 'readonly' : ''}>${aiNotes}</textarea>
                        <div id="error-steps.${number - 1}.ai_notes" class="invalid-feedback"></div>
                    </div>
                </div>
            </div>
        `;
                return stepHtml;
            }

            $(document).on('click', '#btnAddStep', function() {
                const type = $('#followupType').val();
                let nextNum = $('#automationStepsContainer .automation-step').length + 1;
                $('#automationStepsContainer').append(createAutomationStep(nextNum, {}, type, false));
                $('#btnClearAllSteps').show();
            });

            $(document).on('click', '#btnClearAllSteps', function() {
                Swal.fire({
                    title: 'Are you sure?',
                    text: "This will remove all follow-up steps. You will need to create new ones if you want to save.",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Yes, clear all'
                }).then((result) => {
                    if (result.isConfirmed) {
                        $('#automationStepsContainer').empty();
                        $(this).hide();
                    }
                });
            });

            $(document).on('click', '.btn-remove-step', function() {
                $(this).closest('.automation-step').remove();
                // Renumber steps
                $('#automationStepsContainer .automation-step').each(function(index) {
                    $(this).find('.automation-step-badge').text(index + 1);
                });
            });

            // Template selection visibility logic
            $(document).on('change', '#useDefaultTemplate', function() {
                const isChecked = $(this).is(':checked');
                const type = $('#followupType').val();

                if (isChecked) {
                    $('#templateSelectionGroup').slideDown(200);
                    $('#customTemplateGroup').slideUp(200);
                    $('#additionalSettingsFields').slideUp(200);
                } else {
                    $('#templateSelectionGroup').slideUp(200);
                    $('#customTemplateGroup').slideDown(200);
                    $('#additionalSettingsFields').slideDown(200);
                    if ($('#automationStepsContainer .automation-step').length === 0) {
                        $('#automationStepsContainer').append(createAutomationStep(1, {}, type, false));
                        $('#btnClearAllSteps').show();
                    }
                }
            });

            $(document).on('click', '.open-stage-settings', function() {
                var stageId = $(this).data('stage-id');
                var stageName = $(this).data('stage-name');
                var followupType = $(this).data('followup-type') || 'call';

                $('#settingStageId').val(stageId);
                $('#settingStageName').text(stageName);

                // Reset form and errors
                $('#stageSettingsForm')[0].reset();
                $('#stageSettingsForm .form-control, #stageSettingsForm .form-select').removeClass(
                    'is-invalid');
                $('#stageSettingsForm .invalid-feedback').text('');

                $('#followupType').val(followupType);
                $('#useDefaultTemplate').prop('checked', true).trigger('change');

                // UI setup based on type
                if (followupType === 'call') {
                    $('.call-tmpl-opt').show();
                    $('.whatsapp-tmpl-opt').hide();
                    $('#btnAddStep').removeClass('btn-subtle-success').addClass('btn-subtle-primary');
                } else {
                    $('.call-tmpl-opt').hide();
                    $('.whatsapp-tmpl-opt').show();
                    $('#btnAddStep').removeClass('btn-subtle-primary').addClass('btn-subtle-success');
                }

                $('#automationStepsContainer').empty();
                $('#stageModalTitle').html(
                    `Stage Settings: <span id="settingStageName">${stageName}</span>`);

                // Fetch existing settings
                $.ajax({
                    url: `{{ url('stages') }}/${stageId}/settings?type=${followupType}`,
                    type: 'GET',
                    success: function(res) {
                        if (res.success && res.settings) {
                            $('#leadLimit').val(res.settings.lead_limit);

                            if (res.template) {
                                if (res.template.is_default == 1) {
                                    $('#followupTemplate').val(followupType + '_' + res.template
                                        .id);
                                    $('#useDefaultTemplate').prop('checked', true).trigger(
                                        'change');
                                } else {
                                    $('#useDefaultTemplate').prop('checked', false).trigger(
                                        'change');
                                    $('#followupTemplate').val('');
                                    $('#customTemplateName').val(res.template.name);

                                    if (res.template_items && res.template_items.length > 0) {
                                        $('#automationStepsContainer').empty();
                                        res.template_items.forEach((item, index) => {
                                            $('#automationStepsContainer').append(
                                                createAutomationStep(index + 1,
                                                    item, followupType, true));
                                        });
                                        $('#btnClearAllSteps').show();
                                    } else {
                                        $('#btnClearAllSteps').hide();
                                    }
                                }
                            }
                        }
                    }
                });

                $('#stageSettingsModal').modal('show');
            });

            $('#saveStageSettingsBtn').on('click', function() {
                var stageId = $('#settingStageId').val();
                var followupType = $('#followupType').val();
                var steps = [];

                $('#automationStepsContainer .automation-step').each(function() {
                    let step = {
                        day_offset: $(this).find('.step-offset').val(),
                        title: $(this).find('.step-title').val(),
                        priority: $(this).find('.step-priority').val(),
                        description: $(this).find('.step-description').val(),
                        ai_notes: $(this).find('.step-ai-notes').val()
                    };
                    if (followupType === 'whatsapp') {
                        step.link = $(this).find('.step-link').val();
                    }
                    steps.push(step);
                });

                // Clear errors
                $('#stageSettingsForm .form-control, #stageSettingsForm .form-select').removeClass(
                    'is-invalid');
                $('.invalid-feedback').text('');

                var formData = {
                    _token: '{{ csrf_token() }}',
                    lead_limit: $('#leadLimit').val(),
                    use_default: $('#useDefaultTemplate').is(':checked') ? 1 : 0,
                    followup_type: followupType,
                    template_id: $('#followupTemplate').val(),
                    custom_template_name: $('#customTemplateName').val(),
                    steps: steps,
                    sync_mode: 'replace'
                };

                $.ajax({
                    url: `{{ url('stages') }}/${stageId}/settings`,
                    type: 'POST',
                    data: formData,
                    success: function(res) {
                        if (res.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Settings Saved',
                                text: res.message,
                                timer: 1500,
                                showConfirmButton: false
                            }).then(() => window.location.reload());
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: res.message
                            });
                        }
                    },
                    error: function(xhr) {
                        var e = xhr.responseJSON;
                        if (xhr.status === 422 && e.errors) {
                            Object.keys(e.errors).forEach(function(key) {
                                let fieldId = key;
                                if (key === 'template_id') fieldId = 'followupTemplate';
                                if (key === 'custom_template_name') fieldId =
                                    'customTemplateName';
                                if (key === 'lead_limit') fieldId = 'leadLimit';
                                if (key === 'followup_type') fieldId = 'followupType';

                                let $field = $('#' + fieldId);
                                if ($field.length) {
                                    $field.addClass('is-invalid');
                                    $('#error-' + key).text(e.errors[key][0]);
                                } else if (key.startsWith('steps.')) {
                                    $('#error-' + key.replace(/\./g, '\\.')).text(e
                                        .errors[key][0]);
                                    let parts = key.split('.'),
                                        index = parts[1],
                                        field = parts[2];
                                    let $step = $(
                                        `.automation-step[data-step-index="${index}"]`
                                    );
                                    if (field === 'day_offset') $step.find(
                                        '.step-offset').addClass('is-invalid');
                                    if (field === 'title') $step.find('.step-title')
                                        .addClass('is-invalid');
                                    if (field === 'priority') $step.find(
                                        '.step-priority').addClass('is-invalid');
                                    if (field === 'description') $step.find(
                                        '.step-description').addClass('is-invalid');
                                    if (field === 'ai_notes') $step.find(
                                        '.step-ai-notes').addClass('is-invalid');
                                    if (field === 'link') $step.find('.step-link')
                                        .addClass('is-invalid');
                                } else if (key === 'steps') {
                                    $('#error-steps').text(e.errors[key][0]);
                                }
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: e ? e.message : 'Something went wrong'
                            });
                        }
                    }
                });
            });

            /* ===================== STAGE TIPS ===================== */
            function escapeHtml(str) {
                if (str === null || str === undefined) return '';
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            var tipsCan = {
                create: false,
                edit: false,
                delete: false
            };
            var tipsReadOnly = false;

            function resetTipForm() {
                $('#editingTipId').val('');
                $('#tipTitle').val('').removeClass('is-invalid');
                $('#tipContent').val('').removeClass('is-invalid');
                $('#error-tip-title').text('');
                $('#error-tip-content').text('');
                $('#saveTipBtnText').text('Add Tip');
                $('#cancelEditTipBtn').addClass('d-none');
            }

            function renderTips(tips) {
                if (!tips || tips.length === 0) {
                    $('#tipsList').html(
                        '<div class="text-center py-4 text-muted small">No tips added yet.</div>');
                    return;
                }
                var html = '<ul class="list-group list-group-flush">';
                tips.forEach(function(tip) {
                    var creator = tip.creator ? escapeHtml(tip.creator.name) : '';
                    var actions = '';
                    if (!tipsReadOnly && tipsCan.edit) {
                        actions +=
                            '<button type="button" class="btn btn-sm btn-link p-0 me-2 edit-tip-btn" ' +
                            'data-tip-id="' + tip.id + '" ' +
                            'data-tip-title="' + escapeHtml(tip.title) + '" ' +
                            'data-tip-content="' + escapeHtml(tip.content || '') + '" ' +
                            'title="Edit"><i class="fi fi-rr-pencil"></i></button>';
                    }
                    if (!tipsReadOnly && tipsCan.delete) {
                        actions +=
                            '<button type="button" class="btn btn-sm btn-link p-0 text-danger delete-tip-btn" ' +
                            'data-tip-id="' + tip.id + '" title="Delete">' +
                            '<i class="fi fi-rr-trash"></i></button>';
                    }
                    html += '<li class="list-group-item px-2 py-2">' +
                        '<div class="d-flex justify-content-between align-items-start">' +
                        '<div class="me-2 flex-grow-1">' +
                        '<div class="fw-bold">' + escapeHtml(tip.title) + '</div>' +
                        (tip.content ?
                            '<div class="small text-muted" style="white-space:pre-wrap;">' +
                            escapeHtml(tip.content) + '</div>' : '') +
                        (creator ? '<div class="small text-secondary mt-1">by ' + creator + '</div>' :
                            '') +
                        '</div>' +
                        '<div class="text-nowrap">' + actions + '</div>' +
                        '</div></li>';
                });
                html += '</ul>';
                $('#tipsList').html(html);
            }

            function loadTips(stageId) {
                $('#tipsList').html(
                    '<div class="text-center py-4 text-muted small">Loading tips...</div>');
                $.ajax({
                    url: `{{ url('stages') }}/${stageId}/tips`,
                    type: 'GET',
                    success: function(res) {
                        if (res.success) {
                            tipsCan = res.can || tipsCan;
                            renderTips(res.tips || []);
                        } else {
                            $('#tipsList').html(
                                '<div class="text-center py-4 text-danger small">Failed to load tips.</div>'
                            );
                        }
                    },
                    error: function(xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) ||
                            'Failed to load tips.';
                        $('#tipsList').html(
                            '<div class="text-center py-4 text-danger small">' + escapeHtml(msg) +
                            '</div>');
                    }
                });
            }

            $('#stageTipsModal').on('show.bs.modal', function() {
                var zIndex = 1080;
                $(this).css('z-index', zIndex);
                setTimeout(function() {
                    $('.modal-backdrop').not('.tips-stack')
                        .last()
                        .css('z-index', zIndex - 1)
                        .addClass('tips-stack');
                }, 0);
            });

            $('#stageTipsModal').on('hidden.bs.modal', function() {
                $('.modal-backdrop.tips-stack').removeClass('tips-stack').css('z-index', '');
                if ($('.modal.show').length) {
                    $('body').addClass('modal-open');
                }
            });

            $(document).on('click', '.open-stage-tips', function() {
                var stageId = $(this).data('stage-id');
                var stageName = $(this).data('stage-name');

                tipsReadOnly = false;
                $('#tipForm').show();
                $('#tipsStageId').val(stageId);
                $('#tipsStageName').text(stageName);
                resetTipForm();
                loadTips(stageId);
                $('#stageTipsModal').modal('show');
            });

            $(document).on('click', '.view-lead-stage-tips', function() {
                var stageId = window._currentLeadStageId;
                var stageName = window._currentLeadStageName || '';

                if (!stageId) {
                    alert('Stage information not available for this lead.');
                    return;
                }

                tipsReadOnly = true;
                $('#tipForm').hide();
                $('#tipsStageId').val(stageId);
                $('#tipsStageName').text(stageName);
                resetTipForm();
                loadTips(stageId);
                $('#stageTipsModal').modal('show');
            });

            $(document).on('click', '#saveTipBtn', function() {
                var stageId = $('#tipsStageId').val();
                var tipId = $('#editingTipId').val();
                var title = $('#tipTitle').val();
                var content = $('#tipContent').val();

                $('#tipTitle, #tipContent').removeClass('is-invalid');
                $('#error-tip-title, #error-tip-content').text('');

                if (!title || !title.trim()) {
                    $('#tipTitle').addClass('is-invalid');
                    $('#error-tip-title').text('Title is required.');
                    return;
                }

                var url = tipId ? `{{ url('tips') }}/${tipId}` : `{{ url('stages') }}/${stageId}/tips`;
                var method = tipId ? 'PUT' : 'POST';

                $('#saveTipBtn').prop('disabled', true);

                $.ajax({
                    url: url,
                    type: method,
                    data: {
                        _token: '{{ csrf_token() }}',
                        title: title,
                        content: content
                    },
                    success: function(res) {
                        $('#saveTipBtn').prop('disabled', false);
                        if (res.success) {
                            resetTipForm();
                            loadTips(stageId);
                        }
                    },
                    error: function(xhr) {
                        $('#saveTipBtn').prop('disabled', false);
                        if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                            var errs = xhr.responseJSON.errors;
                            if (errs.title) {
                                $('#tipTitle').addClass('is-invalid');
                                $('#error-tip-title').text(errs.title[0]);
                            }
                            if (errs.content) {
                                $('#tipContent').addClass('is-invalid');
                                $('#error-tip-content').text(errs.content[0]);
                            }
                        } else {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ||
                                'Failed to save tip.';
                            alert(msg);
                        }
                    }
                });
            });

            $(document).on('click', '.edit-tip-btn', function() {
                $('#editingTipId').val($(this).data('tip-id'));
                $('#tipTitle').val($(this).data('tip-title'));
                $('#tipContent').val($(this).data('tip-content'));
                $('#saveTipBtnText').text('Update Tip');
                $('#cancelEditTipBtn').removeClass('d-none');
                $('#tipTitle').focus();
            });

            $(document).on('click', '#cancelEditTipBtn', function() {
                resetTipForm();
            });

            $(document).on('click', '.delete-tip-btn', function() {
                var tipId = $(this).data('tip-id');
                var stageId = $('#tipsStageId').val();

                Swal.fire({
                    title: 'Delete this tip?',
                    text: 'This action cannot be undone.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e74c3c',
                    confirmButtonText: 'Delete',
                    target: document.getElementById('stageTipsModal'),
                    heightAuto: false
                }).then(function(r) {
                    if (!r.isConfirmed) return;

                    $.ajax({
                        url: `{{ url('tips') }}/${tipId}`,
                        type: 'DELETE',
                        data: {
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(res) {
                            if (res.success) {
                                if ($('#editingTipId').val() == tipId) {
                                    resetTipForm();
                                }
                                loadTips(stageId);
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Deleted!',
                                    timer: 1400,
                                    showConfirmButton: false,
                                    target: document.getElementById('stageTipsModal'),
                                    heightAuto: false
                                });
                            }
                        },
                        error: function(xhr) {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ||
                                'Failed to delete tip.';
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: msg,
                                target: document.getElementById('stageTipsModal'),
                                heightAuto: false
                            });
                        }
                    });
                });
            });

            /*  Open the lead named in the URL  */
            var urlParams = new URLSearchParams(window.location.search);
            var leadIdParam = urlParams.get('lead_id');
            var openTabParam = urlParams.get('open_tab');
            if (leadIdParam) {
                setTimeout(function() {
                    // Find in Kanban
                    var $targetCard = $('.lead-mini-card[data-lead-id="' + leadIdParam + '"]');
                    // Find in List
                    var $targetRow = $('.lv-row[data-lead-id="' + leadIdParam + '"]');
                    if ($targetRow.length) {
                        $targetRow[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                    // A link to a lead (a follow-up or reminder card, a notification, "Open lead"…) means "show me this
                    // lead": open its panel, on the tab open_tab names (the timeline when it names none). The lead's card
                    // does not have to be on the page: a column only renders its first page of leads, and the panel loads
                    // the lead by id and takes its stage from the server.
                    if (typeof window.openLeadPanel === 'function') {
                        var stageId   = $targetCard.data('stage-id')   || $targetRow.data('stage-id')   || null;
                        var stageName = $targetCard.data('stage-name') || $targetRow.data('stage-name') || '';
                        window.openLeadPanel(stageId, stageName, leadIdParam);
                        if (openTabParam) {
                            setTimeout(function() {
                                if (typeof window.switchRightTab === 'function') {
                                    window.switchRightTab(openTabParam);
                                }
                            }, 600);
                        }
                    }
                }, 600);
            }

            /*  Highlight the lead just saved  */
            // The lead panel's Save sends the user back here with ?highlight_lead=ID (and no lead_id, so no panel is
            // open). Scroll that lead's card (or list row) into view and pulse it, so the user sees where it landed.
            var savedLeadId = urlParams.get('highlight_lead');
            if (savedLeadId && /^\d+$/.test(savedLeadId)) {
                // A refresh of the page must not do it again.
                try {
                    var savedClean = new URL(window.location.href);
                    savedClean.searchParams.delete('highlight_lead');
                    window.history.replaceState({}, '', savedClean);
                } catch (e) {}

                var savedCardSel = '.lead-mini-card[data-lead-id="' + savedLeadId + '"]';
                var savedRowSel  = '.lv-row[data-lead-id="' + savedLeadId + '"]';

                var pulseSaved = function($el) {
                    if (!$el.length) return false;
                    var el = $el[0];
                    $el.removeClass('lmc-just-saved');
                    void el.offsetWidth;   // restart the animation
                    $el.addClass('lmc-just-saved');
                    setTimeout(function() { $el.removeClass('lmc-just-saved'); }, 6500);

                    // Centre it in its column and bring that column into view. Done by hand: scrollIntoView
                    // would also scroll the page's own overflow:hidden frame.
                    var r = el.getBoundingClientRect();
                    var colBody = el.closest('.kanban-col-body');
                    var board   = document.getElementById('kanbanBoard');
                    if (colBody) {
                        var cb = colBody.getBoundingClientRect();
                        colBody.scrollTo({ top: colBody.scrollTop + (r.top - cb.top) - (cb.height - r.height) / 2, behavior: 'smooth' });
                    }
                    if (board && colBody) {
                        var bb = board.getBoundingClientRect();
                        board.scrollTo({ left: board.scrollLeft + (r.left - bb.left) - (bb.width - r.width) / 2, behavior: 'smooth' });
                    }
                    if (!colBody && el.scrollIntoView) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    return true;
                };

                if (initialView === 'list') {
                    // The list is drawn by the server: wait for its first page.
                    pipelineTable.one('draw.dt', function() { pulseSaved($(savedRowSel)); });
                } else {
                    setTimeout(function() {
                        if (pulseSaved($(savedCardSel))) return;
                        // Not among the first cards of its column: ask for just this one and show it at the top.
                        $.ajax({ url: URL_ACTIVITY, type: 'GET', data: { only_lead: savedLeadId } }).done(function(res) {
                            var l = res && res.success && res.leads && res.leads[0];
                            if (!l) return;
                            var $body = $('.kanban-col-body[data-stage-id="' + l.column_id + '"]');
                            if (!$body.length) return;
                            $body.children(savedCardSel).remove();
                            $body.prepend(l.html);
                            if (window.syncWhatsappHighlights) window.syncWhatsappHighlights();
                            pulseSaved($body.children(savedCardSel).first());
                        });
                    }, 300);
                }
            }

        });
    </script>
@endpush
