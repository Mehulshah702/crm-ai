{{--  CSS  --}}
@push('css')
    <style>
        /* Professional Followup Accordion */
        .followup-accordion .accordion-item {
            border: 1px solid var(--bs-border-color);
            border-radius: 8px !important;
            overflow: hidden;
            background: var(--bs-body-bg);
            margin-bottom: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
            transition: all 0.2s ease;
        }

        .followup-accordion .accordion-item.is-today-highlight {
            border-color: #28a745;
        }

        .followup-accordion .accordion-button {
            padding: 12px 16px;
            background-color: #f8f9fa;
            color: var(--bs-body-color);
            font-weight: 600;
            box-shadow: none !important;
            border: none !important;
            display: flex;
            align-items: center;
        }

        [data-bs-theme="dark"] .followup-accordion .accordion-button {
            background-color: rgba(255, 255, 255, 0.03);
        }

        .followup-accordion .accordion-button:not(.collapsed) {
            background-color: #f0f7f1;
            /* Very light green tint for active today */
            color: #155724 !important;
            border-bottom: 1px solid rgba(40, 167, 69, 0.1);
        }

        [data-bs-theme="dark"] .followup-accordion .accordion-button:not(.collapsed) {
            background-color: rgba(40, 167, 69, 0.1);
            color: #9fefb0 !important;
        }

        .followup-accordion .accordion-button::after {
            width: 1rem;
            height: 1rem;
            background-size: 1rem;
        }

        .followup-accordion .task-header-info {
            display: flex;
            align-items: center;
            gap: 12px;
            width: 100%;
        }

        .followup-accordion .task-type-badge {
            font-size: 0.7rem;
            padding: 3px 8px;
            border-radius: 4px;
            font-weight: 700;
            text-transform: uppercase;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .followup-accordion .badge-call {
            background-color: rgba(var(--bs-primary-rgb), 0.1);
            color: var(--bs-primary);
        }

        .followup-accordion .badge-whatsapp {
            background-color: rgba(37, 211, 102, 0.1);
            color: #128c7e;
        }

        .followup-accordion .task-title-text {
            font-size: 0.85rem;
            color: var(--bs-body-color);
            font-weight: 500;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            flex: 1;
        }

        .followup-accordion .accordion-button:not(.collapsed) .task-title-text {
            color: inherit;
        }

        .followup-accordion .active-now-indicator {
            font-size: 0.65rem;
            background: #28a745;
            color: #fff;
            padding: 1px 6px;
            border-radius: 3px;
            margin-left: auto;
            margin-right: 8px;
            font-weight: 800;
            letter-spacing: 0.5px;
        }

        /* ================================================
                           LEAD PANEL SPLIT VIEW
                        ================================================ */
        /* Hide page breadcrumb bar when lead panel is open */
        body.lead-panel-open #pipelinePageHead {
            display: none !important;
        }

        #leadDetailView {
            flex: 1;
            /* Lets the panel shrink to the space actually available instead of
               being floored by its content, so .lead-split-layout's height:100%
               always resolves to something that fits on screen. */
            min-height: 0;
            overflow: hidden;
            display: none;
        }

        /* Spring slide-in animation (right  left) */
        @keyframes leadSlideIn {
            0% {
                transform: translateX(100%);
                opacity: 0;
            }

            55% {
                opacity: 1;
            }

            80% {
                transform: translateX(-6px);
            }

            100% {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @keyframes bgFadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        .lead-split-layout {
            display: flex;
            /* Fills #leadDetailView, which is a flex item of .pipeline-page and
               so already has a definite height.
               There used to be a `min-height: calc(100vh - 200px)` here — a
               hard-coded guess at the toolbar above. Whenever that toolbar was
               taller than the guess, the floor forced this box past the bottom
               of its parent and #leadDetailView's overflow:hidden simply cut it
               off — which is what clipped the WhatsApp composer. Inheriting the
               real height instead means no guess to get wrong. */
            height: 100%;
            overflow: hidden;
        }

        /*  LEFT PANE  */
        .lead-left-pane {
            width: 400px;
            min-width: 400px;
            flex-shrink: 0;
            display: flex;
            flex-direction: column;
            background: var(--bs-body-bg);
            border-right: 1px solid var(--bs-border-color);
            position: relative;
            overflow: hidden;
            z-index: 2;
            transform: translateX(100%);
            opacity: 0;
            border-radius: 10px;
            zoom: 0.75;
        }

        .lead-left-pane.is-open {
            animation: leadSlideIn 0.46s cubic-bezier(0.175, 0.885, 0.32, 1.05) forwards;
        }

        [data-bs-theme="dark"] .lead-left-pane {
            box-shadow: 6px 0 32px rgba(0, 0, 0, 0.4);
        }

        [data-bs-theme="light"] .lead-left-pane {
            box-shadow: 6px 0 28px rgba(0, 0, 0, 0.1);
        }

        /* Dark header (always dark) */
        .lead-pane-header {
            background: #111e2e;
            flex-shrink: 0;
            padding: 0.8rem 1rem 0;
        }

        .lead-pane-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 0.5rem;
        }

        .lead-header-left-wrap {
            display: flex;
            align-items: center;
            gap: 0.7rem;
        }

        .lead-back-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            color: rgba(210, 225, 240, 0.85);
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.12);
            padding: 2px;
            border-radius: 6px;
            width: 28px;
            height: 28px;
            cursor: pointer;
            transition: color 0.2s, background 0.2s;
        }

        .lead-back-btn:hover {
            color: #fff;
            background: rgba(255, 255, 255, 0.15);
        }

        .lead-back-btn i {
            font-size: 0.8rem;
        }

        /* Editable Title */
        .lead-title-input {
            background: transparent;
            border: none;
            color: #fff;
            font-size: 0.875rem;
            font-weight: 600;
            padding: 0;
            margin: 0;
            width: 240px;
            outline: none;
        }

        .lead-title-input::placeholder {
            color: rgba(255, 255, 255, 0.3);
        }

        .lead-header-right {
            display: flex;
            align-items: center;
            gap: 0.35rem;
        }

        .btn-dots-header {
            background: none;
            border: none;
            color: rgba(210, 225, 240, 0.5);
            font-size: 1rem;
            cursor: pointer;
            padding: 2px 8px;
            border-radius: 5px;
            letter-spacing: 1px;
            line-height: 1.2;
            transition: background 0.2s, color 0.2s;
        }

        .btn-dots-header:hover {
            background: rgba(255, 255, 255, 0.1);
            color: #fff;
        }

        .btn-lead-close {
            width: 28px;
            height: 28px;
            border-radius: 7px;
            background: rgba(255, 255, 255, 0.07);
            border: 1px solid rgba(255, 255, 255, 0.12);
            color: rgba(210, 225, 240, 0.55);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            cursor: pointer;
            transition: background 0.2s, border-color 0.2s, color 0.2s;
            padding: 0;
            line-height: 1;
            flex-shrink: 0;
        }

        .btn-lead-close:hover {
            background: rgba(231, 76, 60, 0.22);
            border-color: rgba(231, 76, 60, 0.45);
            color: #ff6b6b;
        }

        /* Header Styles Refined */
        .lead-pane-header {
            background: var(--bs-primary);
            padding: 0.6rem 1rem 0.2rem;
            flex-shrink: 0;
        }

        .lead-pane-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .lead-header-left-wrap {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            flex: 1;
        }

        .lead-title-input {
            border-bottom: 2px solid rgba(255, 255, 255, 0.05) !important;
            padding-bottom: 2px !important;
            transition: border-color 0.2s;
        }

        .lead-title-input:focus {
            border-color: #3b7fd4 !important;
        }

        /* Tags Searchable Toggle */
        .lead-tags-bar-wrap {
            padding: 0 1rem;
            padding-top: 2px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            transition: border-color 0.2s;
            margin-bottom: 0.6rem;
        }

        .lead-pane-header.is-tags-focused .lead-tags-bar-wrap {
            border-color: #3b7fd4;
        }

        /* Select2 Dark Theme Overrides */
        .lead-tags-bar-wrap .select2-container--default .select2-selection--multiple {
            background-color: transparent;
            border: none;
            min-height: 26px;
            display: flex;
            align-items: center;
        }

        .lead-tags-bar-wrap .select2-container .select2-selection--multiple .select2-selection__rendered {
            display: flex;
            flex-wrap: nowrap;
            overflow-x: auto;
            gap: 5px;
            padding: 0 0 1px 0;
            width: 100%;
        }

        .lead-tags-bar-wrap .select2-container .select2-selection--multiple .select2-selection__rendered::-webkit-scrollbar {
            height: 0px;
        }

        .lead-tags-bar-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.12);
            color: #fff;
            border-radius: 4px;
            font-size: 0.65rem;
            padding: 1px 6px;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 5px;
            height: 18px;
            flex-shrink: 0;
        }

        .lead-tags-bar-wrap .select2-container--default .select2-search--inline {
            margin: 0;
            flex: 1;
        }

        .lead-tags-bar-wrap .select2-container--default .select2-search--inline .select2-search__field {
            color: #fff;
            font-size: 0.75rem;
            margin: 0;
            height: 22px;
            width: 100% !important;
            background: transparent !important;
        }

        .lead-tags-bar-wrap .select2-container--default .select2-search--inline .select2-search__field::placeholder {
            color: rgba(255, 255, 255, 0.6);
            opacity: 1;
        }

        .lead-tags-bar-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
            color: rgba(255, 255, 255, 0.4) !important;
            border: none;
            background: none;
            margin: 0 !important;
            padding: 0 !important;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            height: 100%;
            order: 2;
            line-height: 1;
        }

        .lead-tags-bar-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
            color: #fff !important;
            background: none;
        }

        /* Dropdown */
        .select2-dropdown {
            background-color: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            color: var(--bs-body-color);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2);
        }

        .select2-results__option {
            font-size: 0.8rem;
            color: var(--bs-body-color);
            padding: 8px 12px !important;
        }

        .lead-title-input.is-placeholder {
            color: rgba(255, 255, 255, 0.25) !important;
        }

        .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background-color: var(--bs-primary) !important;
            color: #fff !important;
        }

        .select2-container--default .select2-results__option[aria-selected="true"] {
            background-color: rgba(var(--bs-primary-rgb), 0.1) !important;
            color: var(--bs-primary) !important;
        }

        /* Simple Select2 for values */
        .lf-value .select2-container--default .select2-selection--single {
            background: transparent;
            border: none;
            height: auto;
        }

        .lf-value .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: var(--bs-body-color);
            padding: 0;
            line-height: 1.5;
        }

        .lf-value .select2-container--default .select2-selection--single .select2-selection__arrow {
            display: none;
        }

        /* Form body */
        .lead-pane-body {
            flex: 1;
            overflow-y: auto;
            background: var(--bs-body-bg);
            display: flex;
            flex-direction: column;
        }

        .lead-pane-body::-webkit-scrollbar {
            width: 4px;
        }

        .lead-pane-body::-webkit-scrollbar-thumb {
            background: var(--bs-border-color);
            border-radius: 10px;
        }

        .lead-form-wrap {
            padding: 0.8rem 1.1rem;
        }

        .lf-row {
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            padding: 0.45rem 0;
            border-bottom: 1px solid var(--bs-border-color);
        }

        .lf-row:last-child {
            border-bottom: none;
        }

        .lf-label {
            font-size: 0.775rem;
            font-weight: 500;
            color: var(--bs-secondary-color, #7a8aa0);
            min-width: 130px;
            flex-shrink: 0;
            padding-top: 2px;
        }

        .lf-value {
            font-size: 0.8rem;
            font-weight: 500;
            color: var(--bs-body-color);
            flex: 1;
        }

        .lf-value input,
        .lf-value select {
            border: none;
            background: transparent;
            color: var(--bs-body-color);
            font-size: 0.8rem;
            padding: 0;
            width: 100%;
            outline: none;
        }

        .lf-value select {
            cursor: pointer;
        }

        .lf-value input::placeholder {
            color: var(--bs-secondary-color, #b0bec8);
            opacity: 0.55;
        }

        /* Dynamic Sub-sections */
        .lf-sub-section {
            display: none;
            border-left: 2px solid var(--bs-border-color);
            margin-left: 10px;
            padding-left: 15px;
            margin-bottom: 0.8rem;
        }

        .lf-sub-section.is-open {
            display: block;
        }

        .lf-add-row {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.52rem 0;
            cursor: pointer;
        }

        .lf-add-circle {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            border: 1.5px dashed var(--bs-secondary-color, #aab4bf);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--bs-secondary-color, #8090a0);
            font-size: 0.8rem;
            flex-shrink: 0;
            transition: border-color 0.18s, color 0.18s;
        }

        .lf-add-row:hover .lf-add-circle {
            border-color: var(--bs-primary);
            color: var(--bs-primary);
        }

        .lf-add-label {
            font-size: 0.78rem;
            color: var(--bs-secondary-color, #8090a0);
            font-weight: 500;
            transition: color 0.18s;
        }

        .lf-add-row:hover .lf-add-label {
            color: var(--bs-primary);
        }

        .lf-multi-row {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.3rem;
        }

        .btn-row-remove {
            color: #e74c3c;
            cursor: pointer;
            font-size: 0.75rem;
            opacity: 0.6;
        }

        .btn-row-remove:hover {
            opacity: 1;
        }

        /* Footer */
        .lead-pane-footer {
            padding: 0.8rem 1rem;
            background: var(--bs-body-bg);
            border-top: 1px solid var(--bs-border-color);
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.7rem;
            flex-shrink: 0;
        }

        .btn-lead-save {
            background: var(--bs-primary);
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 6px 24px;
            font-size: 0.8rem;
            font-weight: 600;
            transition: background 0.2s;
        }

        .btn-lead-save:hover {
            background: #4a46b5;
        }

        .btn-lead-cancel {
            background: transparent;
            color: var(--bs-secondary-color, #7a8aa0);
            border: 1px solid var(--bs-border-color);
            border-radius: 6px;
            padding: 6px 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .btn-lead-cancel:hover {
            background: rgba(0, 0, 0, 0.05);
        }

        /*  RIGHT PANE  */
        .lead-right-pane {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: var(--bs-tertiary-bg, #f0f2f7);
            position: relative;
            overflow: hidden;
            /* Without this a flex item refuses to shrink below its content, so
               a long chat would stretch the pane instead of scrolling inside it. */
            min-height: 0;
        }

        [data-bs-theme="dark"] .lead-right-pane {
            background: var(--bs-secondary-bg, #1c2332);
        }

        .lead-right-pane.is-open {
            animation: bgFadeIn 0.5s ease forwards;
        }

        /* Tab strip at the top of the right pane. Kept dark so it continues the
           left pane's header band, and because .lr-tab is styled for a dark
           background. The zoom matches the left pane's, so moving the row here
           did not change how big the tabs read. */
        .lead-right-tabs-bar {
            flex-shrink: 0;
            background: #111e2e;
            padding-top: 0.35rem;
            zoom: 0.75;
        }

        /* Tab bodies. One child visible at a time; each manages its own
           scrolling, so this never scrolls itself. */
        .lead-right-views {
            flex: 1;
            min-height: 0;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        /* Every tab body fills the pane; the timeline scrolls, the others lay
           themselves out as columns (see switchRightTab). */
        .lead-right-views > * {
            flex: 1;
            min-height: 0;
        }

        .lead-right-main {
            flex: 1;
            overflow-y: auto;
        }

        /* Activity Feed */
        .activity-feed-wrap {
            padding: 0.8rem 1rem 0.5rem;
        }

        .activity-feed-empty {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 2.5rem 1rem;
        }

        .activity-date-group {
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0.75rem 0 0.5rem;
        }

        .activity-date-label {
            font-size: 0.7rem;
            font-weight: 600;
            color: var(--bs-secondary-color);
            background: var(--bs-tertiary-bg, #f0f2f7);
            border: 1px solid var(--bs-border-color);
            border-radius: 20px;
            padding: 2px 12px;
            white-space: nowrap;
        }

        [data-bs-theme="dark"] .activity-date-label {
            background: var(--bs-secondary-bg);
        }

        .activity-item {
            display: flex;
            align-items: baseline;
            gap: 0;
            flex-wrap: wrap;
            font-size: 0.775rem;
            color: var(--bs-body-color);
            padding: 3px 0;
            line-height: 1.6;
        }

        .activity-time {
            font-size: 0.72rem;
            color: var(--bs-secondary-color);
            min-width: 90px;
            flex-shrink: 0;
            opacity: 0.8;
            white-space: nowrap;
        }

        .activity-user {
            font-weight: 700;
            color: var(--bs-body-color);
            margin-right: 8px;
            white-space: nowrap;
        }

        .activity-text {
            color: var(--bs-secondary-color);
            margin-right: 4px;
        }

        .activity-badge {
            display: inline-block;
            font-size: 0.68rem;
            font-weight: 700;
            padding: 2px 10px;
            border-radius: 4px;
            margin: 0 3px;
            white-space: nowrap;
            vertical-align: middle;
        }

        .badge-created {
            background: #ede9fe;
            color: #5b21b6;
        }

        .badge-stage {
            background: #ffedd5;
            color: #9a3412;
        }

        .badge-status {
            background: #dcfce7;
            color: #166534;
        }

        .badge-value {
            background: #dbeafe;
            color: #1e40af;
        }

        .badge-note {
            background: #e0f2fe;
            color: #0369a1;
        }

        /* ── Call Log Card ───────────────────────────────────────── */
        .call-log-card {
            display: flex;
            align-items: center;
            gap: 12px;
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            padding: 10px 14px;
            margin: 4px 0 4px 16px;
            width: calc(100% - 16px);
            position: relative;
            z-index: 1;
            box-shadow: 0 1px 4px rgba(0,0,0,0.04);
        }
        .clc-icon-wrap { flex-shrink:0; position:relative; }
        .clc-icon {
            width: 36px; height: 36px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem;
        }
        .call-log-card.clc-answered .clc-icon  { background:#dcfce7; color:#16a34a; border:1.5px solid #86efac; }
        .call-log-card.clc-missed .clc-icon    { background:#fee2e2; color:#dc2626; border:1.5px solid #fca5a5; }
        .call-log-card.clc-inc-missed .clc-icon { background:#fff7ed; color:#ea580c; border:1.5px solid #fdba74; }

        .clc-dir-dot {
            position:absolute; bottom:-2px; right:-2px;
            width:15px; height:15px; border-radius:50%;
            background:var(--bs-body-bg); border:1.5px solid var(--bs-border-color);
            display:flex; align-items:center; justify-content:center;
            font-size:0.6rem; font-weight:900; line-height:1;
        }
        .call-log-card.clc-answered .clc-dir-dot  { color:#16a34a; }
        .call-log-card.clc-missed .clc-dir-dot    { color:#dc2626; }
        .call-log-card.clc-inc-missed .clc-dir-dot { color:#ea580c; }

        .clc-body { flex:1; min-width:0; }
        .clc-row1 { display:flex; align-items:center; gap:7px; flex-wrap:wrap; }
        .clc-type { font-size:0.8rem; font-weight:700; color:var(--bs-body-color); }

        .clc-status-pill {
            font-size:0.62rem; font-weight:700; padding:2px 8px;
            border-radius:20px; text-transform:uppercase; letter-spacing:0.03em;
        }
        .clc-status-pill.answered   { background:#dcfce7; color:#15803d; }
        .clc-status-pill.missed     { background:#fee2e2; color:#b91c1c; }
        .clc-status-pill.busy       { background:#fff7ed; color:#c2410c; }

        .clc-duration {
            font-size:0.7rem; color:#6b7280;
            background:var(--bs-tertiary-bg); padding:1px 8px;
            border-radius:20px; white-space:nowrap; display:inline-flex;
            align-items:center; gap:4px;
        }
        .clc-row2 { display:flex; align-items:center; gap:8px; margin-top:4px; flex-wrap:wrap; }
        .clc-agent { font-size:0.71rem; color:var(--bs-secondary-color); display:inline-flex; align-items:center; gap:4px; }
        .clc-time  { font-size:0.68rem; color:var(--bs-secondary-color); opacity:0.7; margin-left:auto; white-space:nowrap; }

        .clc-recording {
            display:inline-flex; align-items:center; gap:4px;
            font-size:0.68rem; color:var(--bs-primary); text-decoration:none; margin-top:4px;
        }
        .clc-recording:hover { text-decoration:underline; }

        /* Calls from the Telecaller app: source, player, AI summary, transcript */
        .call-log-card.clc-rich { align-items:flex-start; }
        .clc-src { font-size:0.62rem; font-weight:700; padding:2px 7px; border-radius:20px; background:var(--bs-tertiary-bg); color:var(--bs-secondary-color); }
        .clc-src.wa { background:#dcfce7; color:#15803d; }
        .clc-audio { display:block; width:100%; max-width:340px; height:32px; margin-top:6px; }
        .clc-call-note { margin-top:4px; font-size:0.72rem; color:#64748b; white-space:pre-line; }
        .clc-ai { margin-top:8px; padding:8px 10px; border-radius:8px; background:var(--bs-tertiary-bg); border:1px solid var(--bs-border-color); font-size:0.74rem; }
        .clc-ai-head { display:flex; align-items:center; gap:6px; font-weight:700; font-size:0.68rem; text-transform:uppercase; letter-spacing:0.03em; color:#6c4cf5; }
        .clc-ai-head .clc-sent { margin-left:auto; text-transform:none; letter-spacing:0; font-weight:600; }
        .clc-sent.positive { color:#15803d; } .clc-sent.negative { color:#b91c1c; } .clc-sent.neutral { color:#64748b; }
        .clc-ai p { margin:4px 0 2px; }
        .clc-ai-sec { margin-top:4px; }
        .clc-ai-sec b { font-size:0.7rem; }
        .clc-ai-sec ul { margin:2px 0 0; padding-left:16px; }
        .clc-ai-pending { margin-top:6px; font-size:0.68rem; color:var(--bs-secondary-color); }
        .clc-tr-btn { margin-top:6px; padding:2px 9px; font-size:0.68rem; border-radius:20px; border:1px solid var(--bs-border-color); background:transparent; color:var(--bs-body-color); cursor:pointer; }
        .clc-tr { display:none; margin-top:6px; max-height:260px; overflow:auto; white-space:pre-wrap; font-size:0.72rem; background:var(--bs-body-bg); border:1px solid var(--bs-border-color); border-radius:6px; padding:8px; }
        .clc-tr.open { display:block; }

        [data-bs-theme="dark"] .call-log-card.clc-answered .clc-icon  { background:rgba(22,163,74,0.15);  border-color:rgba(134,239,172,0.3); }
        [data-bs-theme="dark"] .call-log-card.clc-missed .clc-icon    { background:rgba(220,38,38,0.15);  border-color:rgba(252,165,165,0.3); }
        [data-bs-theme="dark"] .call-log-card.clc-inc-missed .clc-icon { background:rgba(234,88,12,0.15); border-color:rgba(253,186,116,0.3); }
        [data-bs-theme="dark"] .clc-status-pill.answered { background:rgba(22,163,74,0.2);  color:#4ade80; }
        [data-bs-theme="dark"] .clc-status-pill.missed   { background:rgba(220,38,38,0.2);  color:#f87171; }
        [data-bs-theme="dark"] .clc-status-pill.busy     { background:rgba(234,88,12,0.2);  color:#fb923c; }

        /* ── Call Report Form ─────────────────────────────────────── */
        .clc-report-btn {
            display: inline-flex; align-items: center; gap: 4px;
            margin-top: 6px; padding: 3px 10px;
            font-size: 0.72rem; font-weight: 600; border-radius: 20px;
            border: 1.5px solid #6366f1; color: #6366f1; background: transparent;
            cursor: pointer; transition: background 0.15s, color 0.15s;
        }
        .clc-report-btn:hover { background: #6366f1; color: #fff; }
        .clc-report-btn.reported {
            border-color: #16a34a; color: #16a34a; cursor: default; pointer-events: none;
        }
        .clc-report-outcome {
            display: inline-block; margin-top: 6px; padding: 2px 8px;
            font-size: 0.7rem; font-weight: 600; border-radius: 12px;
            background: #f0fdf4; color: #16a34a; border: 1px solid #86efac;
        }
        .clc-report-note {
            margin-top: 3px; font-size: 0.72rem; color: #64748b; font-style: italic;
        }
        .clc-report-form {
            display: none; margin-top: 8px; padding: 10px 12px;
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;
        }
        .clc-report-form.open { display: block; }
        .clc-report-form select, .clc-report-form textarea {
            width: 100%; font-size: 0.8rem; border: 1px solid #cbd5e1;
            border-radius: 6px; padding: 5px 8px; margin-bottom: 6px;
            background: #fff; color: inherit;
        }
        .clc-report-form textarea { resize: none; height: 60px; }
        .clc-report-form-actions { display: flex; gap: 6px; }
        .clc-report-submit {
            padding: 4px 14px; font-size: 0.78rem; font-weight: 600;
            background: #6366f1; color: #fff; border: none; border-radius: 6px; cursor: pointer;
        }
        .clc-report-submit:hover { background: #4f46e5; }
        .clc-report-cancel {
            padding: 4px 10px; font-size: 0.78rem; background: transparent;
            border: 1px solid #cbd5e1; border-radius: 6px; cursor: pointer; color: inherit;
        }
        [data-bs-theme="dark"] .clc-report-form { background: rgba(255,255,255,0.04); border-color: rgba(255,255,255,0.1); }
        [data-bs-theme="dark"] .clc-report-form select,
        [data-bs-theme="dark"] .clc-report-form textarea { background: #1e293b; border-color: #334155; color: #e2e8f0; }
        [data-bs-theme="dark"] .clc-report-outcome { background: rgba(22,163,74,0.15); border-color: rgba(134,239,172,0.3); }

        /* Unified Timeline Styles */
        .activity-feed-wrap {
            padding: 1.5rem 1rem;
            position: relative;
        }

        /* "Load older activity", pinned above the feed — the timeline reads
           oldest-first, so everything it reveals is inserted above it. Sits over
           the vertical rail, hence the opaque background. */
        #timelineLoadMoreWrap {
            position: relative;
            z-index: 1;
            text-align: center;
            margin-bottom: 0.5rem;
        }

        .timeline-load-more-btn {
            font-size: 0.74rem; font-weight: 600; color: var(--bs-primary);
            background: var(--bs-body-bg); border: 1px solid rgba(var(--bs-primary-rgb), 0.35);
            border-radius: 999px; padding: 5px 16px; cursor: pointer;
            transition: background 0.12s, border-color 0.12s;
        }
        .timeline-load-more-btn:hover:not(:disabled) { background: rgba(var(--bs-primary-rgb), 0.12); border-color: var(--bs-primary); }
        .timeline-load-more-btn:disabled { opacity: 0.55; cursor: default; }

        .activity-feed-wrap::before {
            content: '';
            position: absolute;
            left: 36px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--bs-border-color);
            opacity: 0.5;
            z-index: 0;
        }

        .activity-date-group {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            margin: 1.5rem 0 1rem;
            position: relative;
            z-index: 1;
            padding-left: 12px;
        }

        .activity-date-label {
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--bs-secondary-color);
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 20px;
            padding: 3px 14px;
            white-space: nowrap;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .activity-item {
            display: flex;
            align-items: baseline;
            gap: 8px;
            font-size: 0.75rem;
            color: var(--bs-secondary-color);
            padding: 4px 0 4px 60px;
            line-height: 1.6;
            position: relative;
            z-index: 1;
        }

        /* Modified fc-card for lead panel */
        .lead-panel-card {
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 12px;
            display: flex;
            gap: 12px;
            position: relative;
            z-index: 1;
            margin-left: 16px;
            width: calc(100% - 16px);
            transition: all 0.2s;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.02);
        }

        .lpc-icon-col {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .lpc-icon {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid var(--bs-border-color);
            background: var(--bs-body-bg);
            color: var(--bs-secondary-color);
            font-size: 0.95rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }

        .lpc-content {
            flex: 1;
            position: relative;
            min-width: 0;
        }

        .lpc-meta {
            font-size: 0.72rem;
            color: #8c9096;
            margin-bottom: 4px;
        }

        .lpc-title {
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--bs-body-color);
            display: flex;
            align-items: center;
            gap: 6px;
            word-break: break-word;
            overflow-wrap: anywhere;
        }

        .lpc-desc,
        .fc-desc {
            font-size: 0.82rem;
            color: var(--bs-secondary-color);
            margin-top: 4px;
            word-break: break-word;
            overflow-wrap: anywhere;
            min-width: 0;
        }

        .is-completed-card {
            border-color: #28a745;
            background: rgba(40, 167, 69, 0.03);
        }

        [data-bs-theme="dark"] .is-completed-card {
            background: rgba(40, 167, 69, 0.1);
        }

        .is-completed-card .lpc-icon {
            border-color: #28a745;
            color: #28a745;
        }

        .is-overdue-card {
            border-color: #dc3545;
            background: rgba(220, 53, 69, 0.03);
        }

        [data-bs-theme="dark"] .is-overdue-card {
            background: rgba(220, 53, 69, 0.1);
        }

        .is-overdue-card .lpc-icon {
            border-color: #dc3545;
            color: #dc3545;
        }

        .is-future-card {
            border-color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), 0.03);
        }

        [data-bs-theme="dark"] .is-future-card {
            background: rgba(var(--bs-primary-rgb), 0.1);
        }

        .is-future-card .lpc-icon {
            border-color: var(--bs-primary);
            color: var(--bs-primary);
        }

        .is-cancelled-card {
            border-color: #94a3b8;
            background: var(--bs-tertiary-bg);
            opacity: 0.7;
        }

        .is-cancelled-card .lpc-icon {
            border-color: #94a3b8;
            color: #94a3b8;
            background: var(--bs-secondary-bg);
        }

        .is-cancelled-card .lpc-title {
            text-decoration: line-through;
            color: #64748b;
        }

        .is-cancelled-card .lpc-meta {
            color: #94a3b8;
        }

        .is-cancelled-card .lpc-desc {
            color: #94a3b8;
        }

        .is-active-card {
            border: 2px solid #28a745;
            background: var(--bs-body-bg);
        }

        .is-active-card .lpc-icon {
            border-color: #28a745;
            color: #fff;
            background: #28a745;
        }

        .lpc-active-badge {
            position: absolute;
            top: -10px;
            right: -10px;
            background: #28a745;
            color: #fff;
            font-size: 10px;
            font-weight: 800;
            padding: 2px 10px;
            border-radius: 20px;
            text-transform: uppercase;
        }

        /* Sticky Today Followup Container (replaces Note Panel) */
        .fc-sticky-bottom-container {
            flex-shrink: 0;
            border-top: 1px solid var(--bs-border-color);
            z-index: 100;
            max-height: 50vh;
            overflow-y: auto;
            box-shadow: 0 -4px 15px rgba(0, 0, 0, 0.05);
        }

        .fc-sticky-bottom-container .fc-sticky-bottom {
            position: relative;
            box-shadow: none;
            border-top: none;
            padding: 1.25rem;
            background: transparent;
        }

        .fc-sticky-bottom-container .section-title {
            color: #28a745;
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.75rem;
        }

        .fc-action-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 12px;
        }

        .fc-input-result {
            flex: 1;
            height: 36px;
            border-radius: 6px;
            border: 1px solid var(--bs-border-color);
            padding: 0 12px;
            font-size: 0.85rem;
        }

        .btn-fc-complete:hover {
            background: #94a3b8;
        }

        .btn-fc-complete.is-active {
            background: #28a745;
        }

        .fc-options-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 15px;
            padding-top: 12px;
            border-top: 1px dashed #e2e8f0;
        }

        .fc-type-select {
            height: 28px;
            border-radius: 4px;
            border: 1px solid #e2e8f0;
            font-size: 11px;
            color: #64748b;
            padding: 0 4px;
            background: var(--bs-body-bg);
            color: var(--bs-body-color);
        }

        .fc-btn-link {
            background: none;
            border: none;
            color: #94a3b8;
            font-size: 11px;
            cursor: pointer;
            padding: 0;
            text-decoration: none;
            transition: color 0.2s;
        }

        .fc-btn-link:hover {
            color: #64748b;
            text-decoration: underline;
        }

        .fc-copy-btn {
            background: #f1f0ff;
            color: var(--bs-primary);
            border: none;
            border-radius: 4px;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 11px;
            transition: all 0.2s;
        }

        .fc-copy-btn:hover {
            background: var(--bs-primary);
            color: #fff;
        }

        /* Sticky Today Followup Container (replaces Note Panel) */
        .fc-sticky-bottom-container {
            flex-shrink: 0;
            border-top: 1px solid var(--bs-border-color);
            z-index: 100;
            max-height: 50vh;
            overflow-y: auto;
            box-shadow: 0 -4px 15px rgba(0, 0, 0, 0.05);
        }

        .fc-sticky-bottom-container .fc-sticky-bottom {
            position: relative;
            box-shadow: none;
            border-top: none;
            padding: 1.25rem;
            background: transparent;
        }

        .fc-sticky-bottom-container .section-title {
            color: #28a745;
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.75rem;
        }

        .badge-value {
            background: #ede9fe;
            color: #5b21b6;
        }

        .badge-note {
            background: #e0f2fe;
            color: #0369a1;
        }

        .badge-created {
            background: #ede9fe;
            color: var(--bs-primary);
        }

        [data-bs-theme="dark"] .badge-stage {
            background: rgba(251, 191, 36, 0.2);
            color: #fbbf24;
        }

        [data-bs-theme="dark"] .badge-status {
            background: rgba(52, 211, 153, 0.2);
            color: #34d399;
        }

        [data-bs-theme="dark"] .badge-value {
            background: rgba(167, 139, 250, 0.2);
            color: #a78bfa;
        }

        [data-bs-theme="dark"] .badge-note {
            background: rgba(56, 189, 248, 0.2);
            color: #38bdf8;
        }

        [data-bs-theme="dark"] .badge-created {
            background: rgba(139, 92, 246, 0.2);
            color: #a78bfa;
        }

        /* Activity note/chat/task cards */
        .activity-note-card {
            display: flex;
            align-items: flex-start;
            gap: 0.65rem;
            padding: 0.65rem 0.75rem;
            margin: 0.35rem 0;
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            width: 100%;
        }

        .activity-note-card-icon {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid var(--bs-border-color);
            border-radius: 6px;
            font-size: 0.95rem;
            color: var(--bs-secondary-color);
        }

        .activity-note-card-body {
            flex: 1;
            min-width: 0;
        }

        .activity-note-card-meta {
            font-size: 0.7rem;
            color: var(--bs-secondary-color);
            margin-bottom: 3px;
        }

        .activity-note-card-text {
            font-size: 0.82rem;
            color: var(--bs-body-color);
            word-break: break-word;
            white-space: pre-wrap;
        }

        .activity-note-card-author {
            font-size: 0.7rem;
            color: var(--bs-primary);
            text-decoration: underline;
            cursor: pointer;
            white-space: nowrap;
            flex-shrink: 0;
            align-self: flex-start;
        }

        /* Activity item edit mode */
        .activity-note-card-actions {
            display: flex;
            gap: 12px;
            margin-top: 6px;
            opacity: 0;
            transition: opacity 0.2s;
        }

        .activity-note-card:hover .activity-note-card-actions {
            opacity: 1;
        }

        .activity-action-btn {
            font-size: 0.7rem;
            font-weight: 500;
            color: var(--bs-secondary-color);
            cursor: pointer;
        }

        .activity-action-btn:hover {
            color: var(--bs-primary);
            text-decoration: underline;
        }

        .activity-note-edit-area {
            margin-top: 8px;
            display: none;
            width: 100%;
        }

        .activity-edit-textarea {
            width: 100%;
            min-height: 80px;
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            padding: 0.65rem 0.75rem;
            font-size: 0.82rem;
            background: var(--bs-body-bg);
            color: var(--bs-body-color);
            outline: none;
            resize: vertical;
        }

        .activity-edit-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: 10px;
        }

        .activity-edit-btns {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .btn-activity-save {
            background: var(--bs-primary);
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 6px 16px;
            font-size: 0.78rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }

        .btn-activity-save:hover {
            background: #4240b0;
        }

        .btn-activity-cancel {
            background: none;
            border: none;
            font-size: 0.78rem;
            color: var(--bs-secondary-color);
            cursor: pointer;
            padding: 0;
        }

        .btn-activity-cancel:hover {
            color: var(--bs-body-color);
        }

        .activity-edit-tools {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.78rem;
            color: var(--bs-secondary-color);
            cursor: pointer;
        }

        .activity-edit-tools:hover {
            color: var(--bs-body-color);
        }

        /* Note panel */
        .lead-note-panel {
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            padding: 0.75rem 1rem 0.75rem;
            margin: 0 1rem 1rem;
            border-radius: 14px;
            box-shadow: 0 6px 24px rgba(17, 24, 39, 0.06), 0 1px 2px rgba(17, 24, 39, 0.04);
            flex-shrink: 0;
            position: relative;
            display: block;
            transition: box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .lead-note-panel:focus-within {
            border-color: rgba(var(--bs-primary-rgb), 0.45);
            box-shadow: 0 8px 28px rgba(var(--bs-primary-rgb), 0.12), 0 0 0 3px rgba(var(--bs-primary-rgb), 0.08);
        }


        [data-bs-theme="dark"] .lead-note-panel {
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
        }

        /* Note panel header row */
        .note-panel-header-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 4px;
            margin-bottom: 6px;
        }

        .note-type-wrap {
            position: relative;
            display: inline-block;
        }

        .note-type-btn {
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), 0.08);
            border: 1px solid rgba(var(--bs-primary-rgb), 0.18);
            border-radius: 999px;
            padding: 3px 10px 3px 12px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            line-height: 1.2;
            transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .note-type-btn:hover {
            background: rgba(var(--bs-primary-rgb), 0.14);
            border-color: rgba(var(--bs-primary-rgb), 0.32);
            color: #4240b0;
        }

        .note-type-btn .note-type-arrow {
            width: 0;
            height: 0;
            border-left: 4px solid transparent;
            border-right: 4px solid transparent;
            border-top: 5px solid currentColor;
            display: inline-block;
            transition: transform 0.15s ease;
        }

        .note-type-btn[aria-expanded="true"] .note-type-arrow {
            transform: rotate(180deg);
        }

        .note-type-dropdown {
            position: fixed;
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(17, 24, 39, 0.12), 0 2px 6px rgba(17, 24, 39, 0.06);
            min-width: 140px;
            z-index: 9999;
            padding: 0.3rem 0;
            display: none;
        }

        .note-type-dropdown.show {
            display: block;
        }

        .note-type-option {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.45rem 0.9rem;
            font-size: 0.8rem;
            font-weight: 500;
            cursor: pointer;
            color: var(--bs-body-color);
            transition: background 0.15s, color 0.15s;
            gap: 0.5rem;
        }

        .note-type-option:hover {
            background: rgba(var(--bs-primary-rgb), 0.08);
            color: var(--bs-primary);
        }

        .note-type-option.active {
            color: var(--bs-primary);
            font-weight: 600;
        }

        .note-type-option .note-type-check {
            color: var(--bs-primary);
            font-size: 0.85rem;
            visibility: hidden;
            line-height: 1;
        }

        .note-type-option .note-type-check::before {
            content: "\2713";
        }

        .note-type-option.active .note-type-check {
            visibility: visible;
        }

        .note-header-suffix {
            display: none;
        }

        .chat-with-text {
            font-size: 0.78rem;
            color: var(--bs-secondary-color);
        }

        .chat-all-link {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--bs-primary);
            text-decoration: underline;
            cursor: pointer;
        }

        .note-participants {
            margin-left: auto;
            font-size: 0.72rem;
            color: var(--bs-secondary-color, #8090a0);
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 10px;
            background: var(--bs-tertiary-bg, #f4f6f9);
            border-radius: 999px;
        }

        .note-participants #noteParticipantsCount {
            color: var(--bs-primary);
            font-weight: 700;
            min-width: 14px;
            text-align: center;
        }

        /* Shared textarea */
        .note-textarea {
            width: 100%;
            border: none;
            outline: none;
            resize: none;
            font-size: 0.85rem;
            color: var(--bs-body-color);
            background: transparent;
            min-height: 32px;
            line-height: 1.55;
            display: block;
            padding: 2px 0;
        }

        .lead-note-panel:focus-within .note-textarea {
            min-height: 68px;
        }

        .note-textarea::placeholder {
            color: var(--bs-secondary-color, #b0bec8);
            opacity: 0.7;
        }

        .note-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-top: 0.55rem;
            padding-top: 0.55rem;
            border-top: 1px solid var(--bs-border-color);
        }

        .btn-note-add {
            background: linear-gradient(135deg, #6c63ff 0%, var(--bs-primary) 100%);
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 0.78rem;
            font-weight: 600;
            padding: 6px 20px;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(var(--bs-primary-rgb), 0.25);
            transition: box-shadow 0.2s, transform 0.15s, filter 0.2s;
        }

        .btn-note-add:hover {
            filter: brightness(1.05);
            box-shadow: 0 4px 14px rgba(var(--bs-primary-rgb), 0.32);
            transform: translateY(-1px);
        }

        .btn-note-add:active {
            transform: translateY(0);
        }

        .btn-note-cancel {
            background: none;
            border: none;
            color: var(--bs-secondary-color, #8090a0);
            font-size: 0.78rem;
            font-weight: 500;
            cursor: pointer;
            padding: 6px 10px;
            border-radius: 6px;
            transition: color 0.2s, background 0.2s;
        }

        .btn-note-cancel:hover {
            color: #e74c3c;
            background: rgba(231, 76, 60, 0.06);
        }

        .note-icon-btn {
            background: none;
            border: none;
            color: var(--bs-secondary-color, #b0bec8);
            font-size: 0.95rem;
            cursor: pointer;
            padding: 5px 7px;
            border-radius: 6px;
            transition: color 0.2s, background 0.2s;
        }

        .note-icon-btn:hover {
            color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), 0.08);
        }

        .note-icon-btn.has-file {
            color: var(--bs-primary);
        }

        .note-icons-right {
            margin-left: auto;
            display: flex;
            gap: 2px;
        }

        /* File preview strip */
        .note-file-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: var(--bs-tertiary-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            padding: 3px 8px;
            font-size: 0.72rem;
            color: var(--bs-body-color);
            max-width: 180px;
            position: relative;
        }

        .note-file-chip img {
            width: 28px;
            height: 28px;
            object-fit: cover;
            border-radius: 4px;
            flex-shrink: 0;
        }

        .note-file-chip-name {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            flex: 1;
            min-width: 0;
        }

        .note-file-chip-remove {
            flex-shrink: 0;
            cursor: pointer;
            color: var(--bs-secondary-color);
            font-size: 0.8rem;
            line-height: 1;
            background: none;
            border: none;
            padding: 0 0 0 2px;
            transition: color 0.15s;
        }

        .note-file-chip-remove:hover {
            color: #e74c3c;
        }

        .note-file-chip-icon {
            font-size: 1rem;
            flex-shrink: 0;
            color: var(--bs-primary);
        }

        /* File attachment display in activity feed */
        .note-file-attachment {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: var(--bs-tertiary-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            padding: 5px 10px;
            margin-top: 4px;
            font-size: 0.75rem;
            color: var(--bs-body-color);
            text-decoration: none;
            transition: background 0.15s;
        }

        .note-file-attachment:hover {
            background: rgba(var(--bs-primary-rgb), 0.08);
            color: var(--bs-primary);
        }

        /* Reminder list cards */
        .reminder-list-card {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 10px;
            transition: border-color 0.15s;
        }
        .reminder-list-card:not(.reminder-done) {
            border-left: 3px solid var(--bs-primary);
        }
        .reminder-done {
            opacity: 0.55;
        }
        .rlc-left { flex-shrink: 0; padding-top: 2px; }
        .rlc-check-btn {
            width: 22px; height: 22px; border-radius: 50%;
            border: 2px solid var(--bs-primary); background: transparent;
            color: var(--bs-primary); display: flex; align-items: center; justify-content: center;
            font-size: 0.7rem; cursor: pointer; transition: all 0.15s;
        }
        .rlc-check-btn.is-done {
            background: #28a745; border-color: #28a745; color: #fff;
        }
        .rlc-check-btn:not(.is-done):hover { background: var(--bs-primary); color: #fff; }
        .rlc-body { flex: 1; min-width: 0; }
        .rlc-date {
            font-size: 0.8rem; font-weight: 700; color: var(--bs-primary);
            display: flex; align-items: center;
        }
        .rlc-date-done { color: #28a745 !important; }
        .rlc-details {
            font-size: 0.78rem; color: var(--bs-secondary-color);
            margin-top: 3px; word-break: break-word;
        }
        .rlc-del-btn {
            background: none; border: none; color: var(--bs-secondary-color);
            font-size: 0.8rem; cursor: pointer; padding: 2px 4px;
            border-radius: 4px; opacity: 0.5; transition: opacity 0.15s, color 0.15s;
            flex-shrink: 0;
        }
        .rlc-del-btn:hover { opacity: 1; color: #e74c3c; }

        /* Followups tab */
        .upcoming-head {
            display: flex; align-items: center; gap: 7px;
            font-size: 0.8rem; font-weight: 700; color: var(--bs-body-color);
            margin-bottom: 12px;
        }
        .upcoming-head > i { color: var(--bs-primary); }
        .upcoming-date-chip {
            margin-left: auto; font-size: 0.72rem; font-weight: 600;
            color: var(--bs-primary); background: rgba(var(--bs-primary-rgb), 0.1);
            border-radius: 999px; padding: 2px 9px; white-space: nowrap;
        }
        .followups-load-more-btn {
            font-size: 0.74rem; font-weight: 600; color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), 0.08); border: 1px solid rgba(var(--bs-primary-rgb), 0.35);
            border-radius: 999px; padding: 5px 16px; cursor: pointer;
            transition: background 0.12s, border-color 0.12s;
        }
        .followups-load-more-btn:hover { background: rgba(var(--bs-primary-rgb), 0.16); border-color: var(--bs-primary); }
        .followups-load-more-btn:disabled { opacity: 0.55; cursor: default; }

        /* Reminder fields */
        .reminder-fields {
            display: none;
            flex-direction: column;
            gap: 0.6rem;
            padding: 0.1rem 0 0.3rem;
        }

        .reminder-fields.visible {
            display: flex;
        }

        .reminder-date-row {
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
        }

        .reminder-date-label {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--bs-secondary-color, #8090a0);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .reminder-shortcuts {
            display: flex;
            flex-wrap: wrap;
            gap: 0.35rem;
        }

        .reminder-shortcut-btn {
            font-size: 0.73rem;
            font-weight: 500;
            color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), 0.08);
            border: 1px solid rgba(var(--bs-primary-rgb), 0.2);
            border-radius: 999px;
            padding: 3px 11px;
            cursor: pointer;
            transition: background 0.15s, border-color 0.15s, color 0.15s;
            white-space: nowrap;
        }

        .reminder-shortcut-btn:hover {
            background: rgba(var(--bs-primary-rgb), 0.16);
            border-color: rgba(var(--bs-primary-rgb), 0.38);
        }

        .reminder-shortcut-btn.active {
            background: var(--bs-primary);
            color: #fff;
            border-color: var(--bs-primary);
        }

        .reminder-datetime-input {
            width: 100%;
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 0.82rem;
            color: var(--bs-body-color);
            background: var(--bs-body-bg);
            outline: none;
            transition: border-color 0.15s, box-shadow 0.15s;
        }

        .reminder-datetime-input:focus {
            border-color: rgba(var(--bs-primary-rgb), 0.45);
            box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.08);
        }

        .reminder-divider {
            height: 1px;
            background: var(--bs-border-color);
            margin: 0.1rem 0;
        }

        .reminder-details-label {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--bs-secondary-color, #8090a0);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .reminder-details-input {
            width: 100%;
            border: none;
            outline: none;
            resize: none;
            font-size: 0.85rem;
            color: var(--bs-body-color);
            background: transparent;
            min-height: 52px;
            line-height: 1.55;
            display: block;
            padding: 2px 0;
        }

        .reminder-details-input::placeholder {
            color: var(--bs-secondary-color, #b0bec8);
            opacity: 0.7;
        }

        [data-bs-theme="dark"] .reminder-datetime-input {
            color-scheme: dark;
        }

        /* Report fields — reuses the reminder label/divider/textarea styles */
        .report-fields {
            display: none;
            flex-direction: column;
            gap: 0.6rem;
            padding: 0.1rem 0 0.3rem;
        }

        .report-fields.visible {
            display: flex;
        }

        .report-row {
            display: flex;
            flex-wrap: wrap;
            gap: 0.6rem;
        }

        .report-field {
            display: flex;
            flex-direction: column;
            gap: 0.3rem;
            flex: 1 1 140px;
            min-width: 0;
        }

        .report-select {
            width: 100%;
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 0.82rem;
            color: var(--bs-body-color);
            background: var(--bs-body-bg);
            outline: none;
            transition: border-color 0.15s, box-shadow 0.15s;
        }

        .report-select:focus {
            border-color: rgba(var(--bs-primary-rgb), 0.45);
            box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.08);
        }

        .report-error {
            font-size: 0.73rem;
            color: #dc3545;
        }

        /* Report card in the timeline */
        .report-card-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            margin-bottom: 4px;
        }

        .report-chip {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            border-radius: 4px;
            padding: 2px 7px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .report-chip-call {
            background: rgba(var(--bs-primary-rgb), 0.1);
            color: var(--bs-primary);
        }

        .report-chip-whatsapp {
            background: rgba(37, 211, 102, 0.12);
            color: #128c7e;
        }

        .report-chip-outcome {
            background: rgba(240, 173, 78, 0.14);
            color: #b26a00;
        }

        /* Reports tab */
        .reports-filter-row {
            display: flex;
            flex-wrap: wrap;
            gap: 0.35rem;
            margin-bottom: 12px;
        }

        .reports-filter-btn {
            font-size: 0.73rem;
            font-weight: 600;
            color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), 0.08);
            border: 1px solid rgba(var(--bs-primary-rgb), 0.2);
            border-radius: 999px;
            padding: 3px 11px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
            transition: background 0.15s, border-color 0.15s, color 0.15s;
        }

        .reports-filter-btn:hover {
            background: rgba(var(--bs-primary-rgb), 0.16);
            border-color: rgba(var(--bs-primary-rgb), 0.38);
        }

        .reports-filter-btn.is-active {
            background: var(--bs-primary);
            color: #fff;
            border-color: var(--bs-primary);
        }

        .report-list-card {
            display: flex;
            gap: 10px;
            border: 1px solid var(--bs-border-color);
            border-left-width: 3px;
            border-radius: 8px;
            padding: 10px 12px;
            margin-bottom: 10px;
            background: var(--bs-body-bg);
        }

        .report-list-card.is-call {
            border-left-color: var(--bs-primary);
        }

        .report-list-card.is-whatsapp {
            border-left-color: #25d366;
        }

        .report-list-card-icon {
            font-size: 0.95rem;
            line-height: 1.4;
            flex-shrink: 0;
        }

        .report-list-card-body {
            flex: 1;
            min-width: 0;
        }

        .report-list-card-meta {
            font-size: 0.7rem;
            color: var(--bs-secondary-color);
            margin-bottom: 4px;
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
        }

        .report-source-tag {
            font-size: 0.63rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            border-radius: 3px;
            padding: 1px 5px;
            border: 1px solid var(--bs-border-color);
            color: var(--bs-secondary-color);
        }

        .report-list-card-note {
            font-size: 0.82rem;
            color: var(--bs-body-color);
            line-height: 1.5;
            word-break: break-word;
        }

        .report-list-card-source-line {
            font-size: 0.72rem;
            color: var(--bs-secondary-color);
            margin-top: 4px;
        }

        .report-no-outcome {
            font-style: italic;
            opacity: 0.7;
        }

        .note-file-attachment img {
            width: 36px;
            height: 36px;
            object-fit: cover;
            border-radius: 4px;
        }

        .note-file-attachment-info {
            display: flex;
            flex-direction: column;
        }

        .note-file-attachment-name {
            font-weight: 600;
            max-width: 180px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .note-file-attachment-size {
            font-size: 0.68rem;
            color: var(--bs-secondary-color);
        }

        .badge-chat {
            background: #d1fae5;
            color: #065f46;
        }

        [data-bs-theme="dark"] .badge-chat {
            background: rgba(52, 211, 153, 0.2);
            color: #34d399;
        }

        .dropdown-menu-lead-dots {
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            padding: 0.3rem 0;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2);
            min-width: 150px;
        }

        .dropdown-menu-lead-dots .dropdown-item {
            color: var(--bs-body-color);
            font-size: 0.8rem;
            padding: 0.4rem 1rem;
            transition: background 0.15s;
        }

        .dropdown-menu-lead-dots .dropdown-item:hover {
            background: rgba(140, 110, 255, 0.15);
            color: var(--bs-body-color);
        }

        .dropdown-menu-lead-dots .dropdown-divider {
            border-color: var(--bs-border-color);
        }

        /* Lead Right Pane Tabs */
        /* Tab row + scroll arrows. 5+ tabs no longer fit the narrow pane, so the
           row scrolls horizontally and ‹ › buttons flank it for easy paging. */
        .lead-right-tabs-wrap {
            display: flex;
            align-items: stretch;
            padding: 0 0.55rem;
            flex-shrink: 0;
            z-index: 10;
        }

        .lead-right-tabs {
            display: flex;
            align-items: center;
            gap: 18px;
            padding: 0.5rem 0.55rem 10px;
            background: transparent;
            border-bottom: none;
            flex: 1;
            min-width: 0;
            /* scroll horizontally instead of clipping, scrollbar hidden. */
            flex-wrap: nowrap;
            overflow-x: auto;
            overflow-y: hidden;
            scroll-behavior: smooth;
            scrollbar-width: none;
            -ms-overflow-style: none;
            -webkit-overflow-scrolling: touch;
        }

        .lead-right-tabs::-webkit-scrollbar {
            height: 0;
            display: none;
        }

        .lr-tab-arrow {
            flex-shrink: 0;
            display: none;
            align-items: center;
            justify-content: center;
            width: 22px;
            align-self: center;
            margin-bottom: 6px;
            padding: 0;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 6px;
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.6rem;
            height: 22px;
            cursor: pointer;
            transition: background 0.15s, color 0.15s;
        }

        .lr-tab-arrow.is-visible {
            display: flex;
        }

        .lr-tab-arrow:hover {
            background: rgba(255, 255, 255, 0.2);
            color: #fff;
        }

        /* Copies the lead's tracking link. Pinned to the right end of the tab
           strip (outside the scrolling row) so it never scrolls out of view. */
        .lr-tracking-link-btn {
            flex-shrink: 0;
            align-self: center;
            align-items: center;
            gap: 6px;
            margin: 0 0 6px 0.6rem;
            padding: 5px 12px;
            background: var(--bs-primary);
            border: 1px solid var(--bs-primary);
            border-radius: 6px;
            color: #fff;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.4px;
            white-space: nowrap;
            cursor: pointer;
            transition: background 0.15s, border-color 0.15s;
        }

        .lr-tracking-link-btn:hover {
            background: #6d69e0;
            border-color: #6d69e0;
        }

        .lr-tab {
            font-size: 0.72rem;
            font-weight: 800;
            color: rgba(255, 255, 255, 0.45);
            text-transform: uppercase;
            letter-spacing: 0.8px;
            cursor: pointer;
            padding: 4px 0;
            position: relative;
            transition: all 0.2s;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .lr-tab:hover {
            color: #fff;
        }

        .lr-tab.is-active {
            color: #fff;
        }

        .lr-tab.is-active::after {
            content: '';
            position: absolute;
            bottom: -6px;
            left: 0;
            right: 0;
            height: 2px;
            background: var(--bs-primary);
            border-radius: 2px;
        }

        /* Notes View Styles */
        .lead-notes-view {
            flex: 1;
            overflow-y: auto;
            padding: 1.25rem;
            background: var(--bs-body-bg);
            display: flex;
            flex-direction: column;
        }

        .notes-section-label {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--bs-secondary-color);
            margin-bottom: 0.75rem;
            margin-top: 0.25rem;
            opacity: 0.7;
        }

        .notes-section-divider {
            border: none;
            border-top: 1px solid var(--bs-border-color);
            margin: 1rem 0;
            opacity: 0.5;
        }

        .contact-note-add-wrap {
            margin-top: auto;
            padding-top: 1rem;
            border-top: 1px solid var(--bs-border-color);
        }

        .contact-note-textarea {
            width: 100%;
            min-height: 70px;
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            padding: 10px;
            font-size: 0.85rem;
            background: var(--bs-body-bg);
            color: var(--bs-body-color);
            outline: none;
            resize: none;
            transition: border-color 0.2s;
        }

        .contact-note-textarea:focus {
            border-color: var(--bs-primary);
        }

        .contact-note-add-footer {
            display: flex;
            justify-content: flex-end;
            margin-top: 8px;
        }

        .btn-contact-note-add {
            background: var(--bs-primary);
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 6px 18px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }

        .btn-contact-note-add:hover {
            background: #4744b8;
        }

        .btn-contact-note-add:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        [data-bs-theme="dark"] .lead-notes-view {
            background: var(--bs-body-bg);
        }

        /* Order View Styles */
        .lead-order-view {
            flex: 1;
            overflow-y: auto;
            padding: 1.25rem;
            background: var(--bs-body-bg);
            display: flex;
            flex-direction: column;
        }

        [data-bs-theme="dark"] .lead-order-view {
            background: var(--bs-body-bg);
        }

        .order-section-label {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: var(--bs-secondary-color);
            margin-bottom: 1rem;
        }

        .order-form-body {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .order-field-row {
            display: flex;
            flex-direction: column;
            gap: 0.3rem;
        }

        .order-field-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--bs-body-color);
        }

        .order-field-input {
            width: 100%;
            font-size: 0.82rem;
            padding: 0.45rem 0.75rem;
            border: 1px solid var(--bs-border-color);
            border-radius: 7px;
            background: var(--bs-body-bg);
            color: var(--bs-body-color);
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .order-field-input:focus {
            border-color: var(--bs-primary);
            box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.12);
        }

        .order-field-input::placeholder {
            color: var(--bs-secondary-color);
            opacity: 0.6;
        }

        .order-form-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 0.5rem;
        }

        .btn-order-save {
            font-size: 0.78rem;
            font-weight: 600;
            padding: 0.45rem 1.2rem;
            background: var(--bs-primary);
            color: #fff;
            border: none;
            border-radius: 7px;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s;
        }

        .btn-order-save:hover {
            background: #4340b8;
        }

        .btn-order-save:active {
            transform: scale(0.97);
        }

        .order-total-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(var(--bs-primary-rgb), 0.07);
            border: 1px solid rgba(var(--bs-primary-rgb), 0.18);
            border-radius: 8px;
            padding: 0.6rem 1rem;
            margin-bottom: 1.1rem;
        }

        .order-total-label {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            color: var(--bs-primary);
        }

        .order-total-value {
            font-size: 1rem;
            font-weight: 700;
            color: var(--bs-primary);
        }

        .order-list-section-label {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: var(--bs-secondary-color);
            margin-bottom: 0.6rem;
            margin-top: 1.4rem;
        }

        .order-list-wrap {
            display: flex;
            flex-direction: column;
            gap: 0.6rem;
        }

        .order-list-empty {
            text-align: center;
            font-size: 0.78rem;
            color: var(--bs-secondary-color);
            opacity: 0.6;
            padding: 1rem 0;
        }

        .order-list-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            padding: 0.6rem 0.85rem;
            background: var(--bs-body-bg);
            gap: 0.5rem;
        }

        .order-list-item-info {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
            flex: 1;
            min-width: 0;
        }

        .order-list-item-invoice {
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--bs-body-color);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .order-list-item-date {
            font-size: 0.7rem;
            color: var(--bs-secondary-color);
        }

        .order-list-item-value {
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--bs-primary);
            white-space: nowrap;
        }

        .order-list-item-delete {
            background: none;
            border: none;
            cursor: pointer;
            color: var(--bs-secondary-color);
            padding: 0.2rem 0.3rem;
            border-radius: 4px;
            font-size: 0.78rem;
            line-height: 1;
            transition: color 0.15s, background 0.15s;
            flex-shrink: 0;
        }

        .order-list-item-delete:hover {
            color: #e74c3c;
            background: rgba(231, 76, 60, 0.08);
        }

        .note-card {
            background: var(--bs-body-bg);
            border: 1px solid var(--bs-border-color);
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.02);
            transition: box-shadow 0.2s, border-color 0.2s;
        }

        .note-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            border-color: rgba(var(--bs-primary-rgb), 0.2);
        }

        .note-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .note-card-meta {
            font-size: 0.72rem;
            color: var(--bs-secondary-color);
            font-weight: 500;
        }

        .note-card-actions {
            display: flex;
            gap: 10px;
        }

        .note-action-btn {
            font-size: 0.75rem;
            color: var(--bs-secondary-color);
            cursor: pointer;
            transition: color 0.2s;
        }

        .note-action-btn:hover {
            color: var(--bs-primary);
        }

        .note-card-body {
            font-size: 0.85rem;
            color: var(--bs-body-color);
            line-height: 1.6;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .note-edit-area {
            display: none;
            margin-top: 10px;
        }

        .note-edit-textarea {
            width: 100%;
            min-height: 100px;
            border: 1px solid var(--bs-border-color);
            border-radius: 8px;
            padding: 10px;
            font-size: 0.85rem;
            background: var(--bs-body-bg);
            color: var(--bs-body-color);
            outline: none;
            resize: vertical;
        }

        .note-edit-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 10px;
        }

        /* ================================================
                        WHATSAPP CHAT TIMELINE
           ================================================ */
        #leadWhatsappView {
            background: var(--bs-body-bg);
        }

        .wa-chat-head {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 0.7rem 1rem;
            background: #075e54;
            color: #fff;
            flex-shrink: 0;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .wa-chat-head i {
            font-size: 1.15rem;
            color: #25d366;
        }

        .wa-chat-head-sub {
            margin-left: auto;
            font-size: 0.7rem;
            font-weight: 500;
            opacity: 0.8;
            white-space: nowrap;
        }

        .wa-chat-refresh {
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            height: 26px;
            padding: 0;
            border-radius: 6px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.18);
            color: #fff;
            font-size: 0.8rem;
            cursor: pointer;
            transition: background 0.15s;
        }

        /* When there's no sub text, keep the button pinned right. */
        .wa-chat-head-sub:empty + .wa-chat-refresh {
            margin-left: auto;
        }

        .wa-chat-refresh:hover {
            background: rgba(255, 255, 255, 0.25);
        }

        .wa-chat-refresh i {
            display: inline-flex;
        }

        .wa-chat-refresh.is-spinning i {
            animation: waSpin 0.7s linear infinite;
        }

        @keyframes waSpin {
            to {
                transform: rotate(360deg);
            }
        }

        .wa-chat-scroll {
            flex: 1;
            /* The head above and the session strip + composer below are all
               flex-shrink:0, so they stay pinned and this is the only part that
               moves. min-height:0 is what actually lets it scroll rather than
               grow the column. */
            min-height: 0;
            overflow-y: auto;
            padding: 0.9rem 0.85rem 1.2rem;
            /* Authentic WhatsApp paper tint */
            background-color: #efeae2;
            background-image:
                radial-gradient(rgba(0, 0, 0, 0.035) 1px, transparent 1px);
            background-size: 22px 22px;
        }

        [data-bs-theme="dark"] .wa-chat-scroll {
            background-color: #0b141a;
            background-image:
                radial-gradient(rgba(255, 255, 255, 0.03) 1px, transparent 1px);
        }

        .wa-chat-scroll::-webkit-scrollbar {
            width: 5px;
        }

        .wa-chat-scroll::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.18);
            border-radius: 10px;
        }

        /* "Load older messages", pinned above the thread. Styled as a chip so it
           reads as part of the chat paper rather than a page control. */
        #waLoadMoreWrap {
            text-align: center;
            margin-bottom: 10px;
        }

        .wa-load-more-btn {
            border: none;
            border-radius: 999px;
            padding: 5px 14px;
            font-size: 0.7rem;
            font-weight: 600;
            color: #075e54;
            background: rgba(255, 255, 255, 0.9);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.12);
            cursor: pointer;
            transition: background 0.15s, opacity 0.15s;
        }

        .wa-load-more-btn:hover:not(:disabled) {
            background: #fff;
        }

        .wa-load-more-btn:disabled {
            opacity: 0.65;
            cursor: default;
        }

        [data-bs-theme="dark"] .wa-load-more-btn {
            color: #7fe3c4;
            background: #202c33;
        }

        [data-bs-theme="dark"] .wa-load-more-btn:hover:not(:disabled) {
            background: #2a3942;
        }

        .wa-chat-state {
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            color: #667781;
            padding: 3rem 1rem;
        }

        [data-bs-theme="dark"] .wa-chat-state {
            color: #8696a0;
        }

        .wa-date-sep {
            display: flex;
            justify-content: center;
            margin: 0.6rem 0 0.9rem;
        }

        .wa-date-sep span {
            background: #ffffff;
            color: #54656f;
            font-size: 0.68rem;
            font-weight: 600;
            padding: 4px 12px;
            border-radius: 8px;
            box-shadow: 0 1px 1px rgba(0, 0, 0, 0.08);
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        [data-bs-theme="dark"] .wa-date-sep span {
            background: #182229;
            color: #8696a0;
        }

        .wa-msg-row {
            display: flex;
            margin-bottom: 8px;
        }

        .wa-msg-row.wa-out {
            justify-content: flex-end;
        }

        .wa-msg-row.wa-in {
            justify-content: flex-start;
        }

        .wa-bubble {
            /* The 82% was tuned for the old ~300px column. Now that the chat
               fills the wide right pane, cap it so long messages stay readable
               instead of running the full width of the screen. */
            max-width: min(82%, 560px);
            padding: 7px 10px 5px;
            border-radius: 10px;
            position: relative;
            box-shadow: 0 1px 1px rgba(0, 0, 0, 0.13);
            font-size: 0.83rem;
            line-height: 1.4;
        }

        .wa-out .wa-bubble {
            background: #d9fdd3;
            border-top-right-radius: 3px;
            color: #111b21;
        }

        .wa-in .wa-bubble {
            background: #ffffff;
            border-top-left-radius: 3px;
            color: #111b21;
        }

        [data-bs-theme="dark"] .wa-out .wa-bubble {
            background: #005c4b;
            color: #e9edef;
        }

        [data-bs-theme="dark"] .wa-in .wa-bubble {
            background: #202c33;
            color: #e9edef;
        }

        .wa-bubble-top {
            display: flex;
            align-items: center;
            margin-bottom: 3px;
        }

        .wa-source-chip {
            font-size: 0.6rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #075e54;
            background: rgba(7, 94, 84, 0.1);
            padding: 1px 7px;
            border-radius: 6px;
        }

        [data-bs-theme="dark"] .wa-source-chip {
            color: #7fe3c4;
            background: rgba(37, 211, 102, 0.15);
        }

        /* Inbound (customer reply) chip — neutral, distinct from send-source. */
        .wa-source-chip.wa-source-chip-in {
            color: #475569;
            background: rgba(71, 85, 105, 0.12);
            text-transform: none;
            letter-spacing: 0;
        }

        [data-bs-theme="dark"] .wa-source-chip.wa-source-chip-in {
            color: #cbd5e1;
            background: rgba(203, 213, 225, 0.14);
        }

        .wa-tpl {
            font-size: 0.67rem;
            font-weight: 600;
            color: #667781;
            display: flex;
            align-items: center;
            gap: 4px;
            margin-bottom: 3px;
        }

        [data-bs-theme="dark"] .wa-tpl {
            color: #8696a0;
        }

        .wa-tpl i {
            font-size: 0.7rem;
        }

        .wa-body {
            white-space: pre-wrap;
            word-break: break-word;
            overflow-wrap: anywhere;
        }

        .wa-body-empty {
            font-style: italic;
            opacity: 0.6;
        }

        .wa-meta {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 5px;
            margin-top: 3px;
        }

        .wa-time {
            font-size: 0.62rem;
            color: #667781;
            opacity: 0.85;
            white-space: nowrap;
        }

        [data-bs-theme="dark"] .wa-time {
            color: #8696a0;
        }

        .wa-status {
            font-size: 0.66rem;
            display: inline-flex;
            align-items: center;
            gap: 3px;
            white-space: nowrap;
        }

        .wa-ticks {
            color: #667781;
            letter-spacing: -2px;
            font-weight: 700;
        }

        .wa-ticks-read {
            color: #53bdeb;
        }

        .wa-status-failed {
            color: #e02e2e;
            font-weight: 600;
            letter-spacing: 0;
            cursor: help;
        }

        .wa-status-failed i {
            font-size: 0.7rem;
        }

        /* ── 24-hour session window: strip + free-form composer ───── */
        .wa-session-strip {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            font-size: 0.7rem;
            font-weight: 600;
            flex-shrink: 0;
            border-top: 1px solid rgba(0, 0, 0, 0.06);
        }

        .wa-session-strip i {
            font-size: 0.78rem;
        }

        .wa-session-strip.is-open {
            background: #e7f7ec;
            color: #10794a;
        }

        .wa-session-strip.is-closed {
            background: #fdf3e3;
            color: #9a6413;
        }

        [data-bs-theme="dark"] .wa-session-strip {
            border-top-color: rgba(255, 255, 255, 0.07);
        }

        [data-bs-theme="dark"] .wa-session-strip.is-open {
            background: rgba(37, 211, 102, 0.12);
            color: #6ee7a8;
        }

        [data-bs-theme="dark"] .wa-session-strip.is-closed {
            background: rgba(234, 179, 8, 0.12);
            color: #e8c46a;
        }

        .wa-session-timer {
            margin-left: auto;
            font-variant-numeric: tabular-nums;
            font-weight: 700;
            white-space: nowrap;
        }

        .wa-composer {
            flex-shrink: 0;
            background: #f0f2f5;
        }

        [data-bs-theme="dark"] .wa-composer {
            background: #202c33;
        }

        .wa-composer-row {
            display: flex;
            align-items: flex-end;
            gap: 8px;
            padding: 8px 10px;
        }

        .wa-composer-input {
            flex: 1;
            resize: none;
            border: 1px solid transparent;
            border-radius: 18px;
            padding: 9px 13px;
            font-size: 0.83rem;
            line-height: 1.4;
            max-height: 110px;
            min-height: 38px;
            background: #fff;
            color: #111b21;
            outline: none;
            transition: border-color 0.15s;
        }

        .wa-composer-input:focus {
            border-color: #25d366;
        }

        .wa-composer-input:disabled {
            background: rgba(0, 0, 0, 0.04);
            cursor: not-allowed;
        }

        [data-bs-theme="dark"] .wa-composer-input {
            background: #2a3942;
            color: #e9edef;
        }

        [data-bs-theme="dark"] .wa-composer-input:disabled {
            background: rgba(255, 255, 255, 0.04);
        }

        .wa-composer-send {
            flex-shrink: 0;
            width: 38px;
            height: 38px;
            border: none;
            border-radius: 50%;
            background: #25d366;
            color: #fff;
            font-size: 0.95rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.15s, opacity 0.15s;
        }

        .wa-composer-send:hover:not(:disabled) {
            background: #1da851;
        }

        .wa-composer-send:disabled {
            background: #b9c3c9;
            cursor: not-allowed;
        }

        /* Send in flight: keep the button looking alive (green, spinning)
           instead of the same flat grey as "nothing to send yet". */
        .wa-composer-send.is-sending {
            background: #25d366;
            cursor: wait;
        }

        .wa-composer-send.is-sending i {
            display: none;
        }

        .wa-composer-send-spinner {
            display: none;
            width: 15px;
            height: 15px;
            border: 2px solid rgba(255, 255, 255, 0.4);
            border-top-color: #fff;
            border-radius: 50%;
            animation: wa-composer-spin 0.7s linear infinite;
        }

        .wa-composer-send.is-sending .wa-composer-send-spinner {
            display: inline-block;
        }

        @keyframes wa-composer-spin {
            to {
                transform: rotate(360deg);
            }
        }

        .wa-composer-error {
            padding: 0 12px 8px;
            font-size: 0.72rem;
            color: #e02e2e;
            font-weight: 500;
        }

        .wa-composer-hint {
            padding: 0 12px 8px;
            font-size: 0.68rem;
            color: #667781;
        }

        [data-bs-theme="dark"] .wa-composer-hint {
            color: #8696a0;
        }

        /* Attach-an-image button, matching the send button's footprint. */
        .wa-composer-attach {
            flex-shrink: 0;
            width: 38px;
            height: 38px;
            border: none;
            border-radius: 50%;
            background: transparent;
            color: #54656f;
            font-size: 1rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.15s, color 0.15s;
        }

        .wa-composer-attach:hover:not(:disabled) {
            background: rgba(0, 0, 0, 0.06);
            color: #25d366;
        }

        .wa-composer-attach:disabled {
            opacity: 0.4;
            cursor: not-allowed;
        }

        [data-bs-theme="dark"] .wa-composer-attach {
            color: #8696a0;
        }

        [data-bs-theme="dark"] .wa-composer-attach:hover:not(:disabled) {
            background: rgba(255, 255, 255, 0.08);
        }

        /* Staged attachment, shown above the input until it's sent or removed. */
        .wa-attach-preview {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 8px 10px 0;
        }

        .wa-attach-preview img {
            width: 42px;
            height: 42px;
            object-fit: cover;
            border-radius: 6px;
            flex-shrink: 0;
        }

        .wa-attach-file-icon {
            width: 42px;
            height: 42px;
            flex-shrink: 0;
            border-radius: 6px;
            background: rgba(224, 46, 46, 0.1);
            color: #e02e2e;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }

        [data-bs-theme="dark"] .wa-attach-file-icon {
            background: rgba(224, 46, 46, 0.18);
        }

        /* Wraps the thumbnail/icon so an "uploading" overlay can sit on top
           of it instead of the whole composer just going flat grey. */
        .wa-attach-thumb-wrap {
            position: relative;
            width: 42px;
            height: 42px;
            flex-shrink: 0;
        }

        .wa-attach-thumb-spinner {
            display: none;
            position: absolute;
            inset: 0;
            align-items: center;
            justify-content: center;
            background: rgba(0, 0, 0, 0.4);
            border-radius: 6px;
        }

        .wa-attach-thumb-spinner::after {
            content: '';
            width: 18px;
            height: 18px;
            border: 2px solid rgba(255, 255, 255, 0.45);
            border-top-color: #fff;
            border-radius: 50%;
            animation: wa-composer-spin 0.7s linear infinite;
        }

        .wa-attach-preview.is-sending .wa-attach-thumb-spinner {
            display: flex;
        }

        .wa-attach-info {
            min-width: 0;
            display: flex;
            flex-direction: column;
            line-height: 1.3;
        }

        .wa-attach-name {
            font-size: 0.72rem;
            font-weight: 600;
            color: #111b21;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .wa-attach-size {
            font-size: 0.65rem;
            color: #667781;
        }

        [data-bs-theme="dark"] .wa-attach-name {
            color: #e9edef;
        }

        [data-bs-theme="dark"] .wa-attach-size {
            color: #8696a0;
        }

        .wa-attach-remove {
            margin-left: auto;
            flex-shrink: 0;
            width: 24px;
            height: 24px;
            border: none;
            border-radius: 50%;
            background: rgba(0, 0, 0, 0.07);
            color: #54656f;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .wa-attach-remove:hover {
            background: rgba(224, 46, 46, 0.14);
            color: #e02e2e;
        }

        .wa-attach-remove:disabled {
            opacity: 0.4;
            cursor: not-allowed;
        }

        [data-bs-theme="dark"] .wa-attach-remove {
            background: rgba(255, 255, 255, 0.09);
            color: #8696a0;
        }

        /* Attach menu: upload a file, or point at one already on the web. */
        .wa-attach-wrap {
            position: relative;
            flex-shrink: 0;
        }

        .wa-attach-menu {
            position: absolute;
            bottom: calc(100% + 6px);
            left: 0;
            z-index: 20;
            min-width: 178px;
            padding: 5px;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 6px 22px rgba(0, 0, 0, 0.16);
            display: none;
        }

        .wa-attach-menu.is-open {
            display: block;
        }

        [data-bs-theme="dark"] .wa-attach-menu {
            background: #233138;
            box-shadow: 0 6px 22px rgba(0, 0, 0, 0.5);
        }

        .wa-attach-menu button {
            display: flex;
            align-items: center;
            gap: 8px;
            width: 100%;
            padding: 8px 10px;
            border: none;
            border-radius: 7px;
            background: transparent;
            color: #111b21;
            font-size: 0.76rem;
            font-weight: 500;
            text-align: left;
            cursor: pointer;
        }

        .wa-attach-menu button:hover {
            background: rgba(37, 211, 102, 0.12);
            color: #10794a;
        }

        [data-bs-theme="dark"] .wa-attach-menu button {
            color: #e9edef;
        }

        [data-bs-theme="dark"] .wa-attach-menu button:hover {
            color: #6ee7a8;
        }

        /* Row for pasting a link to an already-hosted image. */
        .wa-url-row {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 8px 10px 0;
        }

        .wa-url-input {
            flex: 1;
            min-width: 0;
            border: 1px solid rgba(0, 0, 0, 0.12);
            border-radius: 8px;
            padding: 7px 10px;
            font-size: 0.76rem;
            background: #fff;
            color: #111b21;
            outline: none;
        }

        .wa-url-input:focus {
            border-color: #25d366;
        }

        [data-bs-theme="dark"] .wa-url-input {
            background: #2a3942;
            color: #e9edef;
            border-color: rgba(255, 255, 255, 0.12);
        }

        .wa-url-row button {
            flex-shrink: 0;
            border: none;
            border-radius: 8px;
            padding: 7px 11px;
            font-size: 0.72rem;
            font-weight: 600;
            cursor: pointer;
        }

        .wa-url-add {
            background: #25d366;
            color: #fff;
        }

        .wa-url-add:hover {
            background: #1da851;
        }

        .wa-url-cancel {
            background: transparent;
            color: #667781;
        }

        [data-bs-theme="dark"] .wa-url-cancel {
            color: #8696a0;
        }

        /* Image inside a sent/received bubble. */
        .wa-media {
            display: block;
            margin-bottom: 4px;
            border-radius: 8px;
            overflow: hidden;
            max-width: 220px;
        }

        .wa-media img {
            display: block;
            width: 100%;
            height: auto;
            max-height: 260px;
            object-fit: cover;
            cursor: zoom-in;
        }

        /* Video keeps its own aspect ratio — cropping a clip to a square the way
           the image thumbnail does would hide half the frame. */
        .wa-media video {
            display: block;
            width: 100%;
            height: auto;
            max-height: 280px;
            background: #000;
        }

        .wa-media-audio {
            display: block;
            width: 220px;
            max-width: 100%;
            margin-bottom: 4px;
        }

        /* Documents and anything else with no inline preview. */
        .wa-media-file {
            display: flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 4px;
            padding: 7px 10px;
            border-radius: 8px;
            background: rgba(0, 0, 0, 0.05);
            color: inherit;
            text-decoration: none;
            font-size: 0.78rem;
            font-weight: 600;
            word-break: break-word;
        }

        .wa-media-file:hover { background: rgba(0, 0, 0, 0.09); }
        [data-bs-theme="dark"] .wa-media-file { background: rgba(255, 255, 255, 0.08); }
        [data-bs-theme="dark"] .wa-media-file:hover { background: rgba(255, 255, 255, 0.14); }

        /* A media reply whose file could not be fetched (or predates media
           capture): say what arrived instead of rendering an empty bubble. */
        .wa-media-missing {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 4px;
            padding: 6px 9px;
            border-radius: 8px;
            border: 1px dashed rgba(0, 0, 0, 0.18);
            font-size: 0.75rem;
            font-style: italic;
            opacity: 0.75;
        }

        [data-bs-theme="dark"] .wa-media-missing { border-color: rgba(255, 255, 255, 0.22); }
    
        /* ── Extra tabs: Summary / Call Record / Ai Lead Card ── */
        .lx-view { flex: 1; overflow: hidden; }
        .lx-head { display:flex; align-items:center; gap:.5rem; padding:.65rem 1rem; border-bottom:1px solid var(--bs-border-color); font-weight:600; font-size:.85rem; }
        .lx-head .lx-sub { font-weight:400; color:var(--bs-secondary-color); font-size:.75rem; }
        .lx-refresh { margin-left:auto; border:0; background:transparent; color:var(--bs-secondary-color); cursor:pointer; padding:.2rem .4rem; border-radius:6px; }
        .lx-refresh:hover { background:var(--bs-tertiary-bg); color:var(--bs-body-color); }
        .lx-body { flex:1; overflow-y:auto; padding:1rem; display:flex; flex-direction:column; gap:.75rem; }
        .lx-state { text-align:center; padding:2.5rem 1rem; color:var(--bs-secondary-color); }
        .lx-state i { font-size:2rem; opacity:.3; }
        .lx-state p { margin-top:.5rem; font-size:.85rem; }
        .lx-card { border:1px solid var(--bs-border-color); border-radius:10px; padding:.75rem .9rem; background:var(--bs-body-bg); }
        .lx-card-t { font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--bs-secondary-color); margin-bottom:.45rem; display:flex; align-items:center; gap:.35rem; }
        .lx-narrative { display:flex; gap:.6rem; background:var(--bs-primary-bg-subtle); border-color:transparent; }
        .lx-narrative i { color:var(--bs-primary); margin-top:2px; }
        .lx-narrative p, .lx-p { margin:0; font-size:.83rem; line-height:1.5; white-space:pre-wrap; }
        .lx-stats { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:.5rem; }
        @media (max-width: 640px) { .lx-stats { grid-template-columns:repeat(2, minmax(0,1fr)); } }
        .lx-stat { border:1px solid var(--bs-border-color); border-radius:10px; padding:.6rem .7rem; }
        .lx-stat-v { font-size:1.15rem; font-weight:700; line-height:1.1; }
        .lx-stat-l { font-size:.72rem; font-weight:600; color:var(--bs-secondary-color); text-transform:uppercase; letter-spacing:.03em; margin-top:.15rem; }
        .lx-stat-s { font-size:.7rem; color:var(--bs-secondary-color); margin-top:.1rem; }
        .lx-row { display:flex; gap:.75rem; font-size:.82rem; padding:.22rem 0; border-bottom:1px dashed var(--bs-border-color-translucent); }
        .lx-row:last-child { border-bottom:0; }
        .lx-row-l { flex:0 0 38%; color:var(--bs-secondary-color); }
        .lx-row-v { flex:1; min-width:0; word-break:break-word; }
        .lx-dim { color:var(--bs-secondary-color); opacity:.7; }
        .lx-muted { font-size:.75rem; color:var(--bs-secondary-color); margin-top:.35rem; }
        .lx-call { margin-bottom:.25rem; }
        .lx-call-extra { margin:-.25rem 0 .75rem 2.6rem; }
        .lx-transcript { border:1px solid var(--bs-border-color); border-radius:8px; padding:.4rem .6rem; margin-top:.35rem; font-size:.8rem; }
        .lx-transcript summary { cursor:pointer; font-weight:600; }
        .lx-transcript-text { white-space:pre-wrap; max-height:320px; overflow-y:auto; margin-top:.4rem; line-height:1.5; }
        .lx-aic-header { font-size:.75rem; color:var(--bs-secondary-color); }
        .lead-ai-toggle { display:inline-flex; align-items:center; gap:.35rem; border:1px solid rgba(255,255,255,.35); background:rgba(255,255,255,.12);
            color:#fff; border-radius:999px; padding:.2rem .5rem .2rem .6rem; font-size:.72rem; font-weight:700; cursor:pointer; margin:0 .4rem 0 .5rem; line-height:1.4; flex-shrink:0; white-space:nowrap; }
        .lead-ai-toggle:hover { background:rgba(255,255,255,.2); }
        .lead-ai-toggle .lead-ai-switch { width:26px; height:14px; border-radius:999px; background:rgba(255,255,255,.35); position:relative; transition:background .2s; }
        .lead-ai-toggle .lead-ai-switch span { position:absolute; top:2px; left:2px; width:10px; height:10px; border-radius:50%; background:#fff; transition:left .2s; }
        .lead-ai-toggle.is-on .lead-ai-switch { background:#22c55e; }
        .lead-ai-toggle.is-on .lead-ai-switch span { left:14px; }
        .lead-ai-toggle:not(.is-on) { opacity:.85; }
        .lead-ai-toggle:not(.is-on) { border-color:#f5a623; }
        .lead-ai-toggle[disabled] { opacity:.5; cursor:wait; }
        #leadPipelineRow.lx-pipeline-changed .select2-selection { border-color: var(--bs-warning) !important; box-shadow: 0 0 0 .15rem rgba(255,193,7,.25); }
        .lx-aic-sub { font-size:.75rem; font-weight:700; margin:.35rem 0 .15rem; }
        .lx-aic-list { margin:.2rem 0 .3rem 1rem; padding:0; font-size:.82rem; }
        .lx-aic-judgement { border-color:var(--bs-primary-border-subtle); background:var(--bs-primary-bg-subtle); }
        .lx-btn { display:inline-flex; align-items:center; gap:.3rem; border:1px solid var(--bs-border-color); background:var(--bs-body-bg); color:var(--bs-body-color); font-size:.75rem; font-weight:600; padding:.25rem .6rem; border-radius:6px; cursor:pointer; }
        .lx-btn:hover { background:var(--bs-tertiary-bg); }
        .lx-btn:disabled { opacity:.6; cursor:default; }
        .lx-btn-primary { background:var(--bs-primary); border-color:var(--bs-primary); color:#fff; }
        .lx-btn-primary:hover { background:var(--bs-primary); filter:brightness(.92); }
        .lx-btn-danger { color:var(--bs-danger); border-color:var(--bs-danger-border-subtle); }
        .lx-btn-danger:hover { background:var(--bs-danger-bg-subtle); }
        .lx-aic-actions { display:flex; align-items:center; gap:.4rem; }
        .lx-aic-actions .lx-aic-header { flex:1; }
        .lx-aic-editor { width:100%; min-height:380px; font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size:.78rem; line-height:1.5; border:1px solid var(--bs-border-color); border-radius:8px; padding:.6rem; background:var(--bs-body-bg); color:var(--bs-body-color); resize:vertical; }
        .lx-aic-hint { font-size:.72rem; color:var(--bs-secondary-color); }
        .lx-raw summary { cursor:pointer; font-size:.75rem; color:var(--bs-secondary-color); }
        .lx-raw pre { white-space:pre-wrap; font-size:.75rem; background:var(--bs-tertiary-bg); padding:.6rem; border-radius:8px; margin-top:.4rem; }
</style>
@endpush

{{--  HTML  --}}
<div id="leadDetailView">
    <div class="lead-split-layout">

        {{-- LEFT PANE --}}
        <div class="lead-left-pane" id="leadLeftPane">

            {{-- Dark Header --}}
            <div class="lead-pane-header" id="leadPaneHeader">
                <div class="lead-pane-topbar">
                    <div class="lead-header-left-wrap">
                        <button class="lead-back-btn" id="leadBackBtn" type="button">
                            <i class="fi fi-rr-angle-left"></i>
                        </button>
                        <input type="text" class="lead-title-input" id="leadTitleInput" placeholder="Lead #XXXXX">
                    </div>
                    <div class="lead-header-right">
                        <div class="dropdown">
                            <button class="btn-dots-header" type="button" data-bs-toggle="dropdown"></button>
                            <ul class="dropdown-menu dropdown-menu-end dropdown-menu-lead-dots">
                                <li><a class="dropdown-item" href="javascript:void(0);"><i
                                            class="fi fi-rr-pencil me-2"></i>Edit Lead</a></li>
                                <li><a class="dropdown-item" href="javascript:void(0);"><i
                                            class="fi fi-rr-duplicate me-2"></i>Duplicate</a></li>
                                <li>
                                    <hr class="dropdown-divider">
                                </li>
                                <li><a class="dropdown-item text-danger" href="javascript:void(0);"><i
                                            class="fi fi-rr-trash me-2"></i>Delete</a></li>
                            </ul>
                        </div>
                        <button class="btn-lead-close" id="leadCloseBtn" type="button" title="Close">
                            <i class="fi fi-rr-cross"></i>
                        </button>
                    </div>
                </div>
                <div class="lead-tags-bar-wrap">
                    <select class="form-control" id="leadTagsInput" name="tags[]" multiple="multiple">
                        <option value=""></option>
                        @if (isset($tags))
                            @foreach ($tags as $tag)
                                <option value="{{ $tag->name }}">{{ $tag->name }}</option>
                            @endforeach
                        @endif
                    </select>
                </div>
            </div>

            {{-- Scrollable Body --}}
            <div class="lead-pane-body" id="leadPaneBody">
                <div class="lead-form-wrap">

                    @php $hiddenFormFields = $hiddenFormFields ?? []; @endphp
                    {{-- Main Info --}}
                    {{-- Search Contact --}}
                    @if(!in_array('search_contact', $hiddenFormFields))
                    <div class="lf-row">
                        <span class="lf-label">Search Contact</span>
                        <span class="lf-value">
                            <select id="leadContactSearchSelect" class="form-control select2-contact-search">
                                <option value="">Start typing name or phone...</option>
                            </select>
                        </span>
                    </div>
                    @endif

                    @if(!in_array('responsible_user', $hiddenFormFields))
                    <div class="lf-row">
                        <span class="lf-label">Responsible user</span>
                        <span class="lf-value">
                            @php
                                $defaultAssignedId = $pipeline?->responsibleUsers->first()?->id ?? auth()->id();
                                $defaultAssignedName = $pipeline?->responsibleUsers->first()?->name ?? auth()->user()->name;
                            @endphp
                            @if ((isset($isAdmin) && $isAdmin) || auth()->user()->can('lead.assign'))
                                <select id="leadUserSelect" name="assigned_to" class="form-control select2-simple">
                                    @if (isset($users))
                                        @foreach ($users as $user)
                                            <option value="{{ $user->id }}"
                                                {{ $user->id == $defaultAssignedId ? 'selected' : '' }}>{{ $user->name }}
                                            </option>
                                        @endforeach
                                    @endif
                                </select>
                            @else
                                {{-- Non-admin without lead.assign: display only, value set via JS when lead is loaded --}}
                                <span id="leadAssigneeName"
                                    style="font-size:0.8rem;font-weight:500;color:var(--bs-body-color);"></span>
                                <input type="hidden" id="leadUserSelect" name="assigned_to">
                            @endif
                        </span>
                    </div>
                    @endif

                    @if(!in_array('pipeline_stage', $hiddenFormFields))
                    @php
                        // Pipelines this user may move a lead into (same list as the
                        // bulk "Change Pipeline" picker), each with its stages.
                        $transferPipelines = ($panelPipelines ?? ((isset($pipelines) && $pipelines) ? $pipelines : \App\Models\Pipeline::visibleTo(auth()->user())->with('stages')->get()))
                            ->map(fn ($tp) => [
                                'id' => $tp->id,
                                'name' => $tp->name,
                                'stages' => $tp->stages->sortBy('position')->map(fn ($st) => ['id' => $st->id, 'name' => $st->name])->values(),
                            ])->values();
                    @endphp
                    <div class="lf-row" id="leadPipelineRow">
                        <span class="lf-label">Pipeline</span>
                        <span class="lf-value">
                            <select id="leadPipelineSelect" class="form-control select2-simple">
                                @foreach ($transferPipelines as $tp)
                                    <option value="{{ $tp['id'] }}" @selected(isset($pipeline) && $pipeline && $pipeline->id == $tp['id'])>{{ $tp['name'] }}</option>
                                @endforeach
                            </select>
                        </span>
                    </div>
                    <div class="lf-row">
                        <span class="lf-label">Pipeline Stage</span>
                        <span class="lf-value">
                            <select id="leadStageSelect" class="form-control select2-simple">
                                @if (isset($pipeline) && $pipeline->stages)
                                    @foreach ($pipeline->stages as $stage)
                                        <option value="{{ $stage->id }}">{{ $stage->name }}</option>
                                    @endforeach
                                @endif
                            </select>
                        </span>
                    </div>
                    @endif

                    <div class="lf-row">
                        <span class="lf-label">Sale</span>
                        <span class="lf-value">
                            <input type="number" id="leadValueInput" name="value" value="0" min="0"
                                style="width:calc(100% - 20px);display:inline-block;">
                        </span>
                    </div>

                    <div class="lf-row" id="contactTabOrderTotalRow" style="display:none;">
                        <span class="lf-label">Total Orders</span>
                        <span class="lf-value" style="font-weight:700;color:var(--bs-primary);" id="contactTabOrderTotal">₹0.00</span>
                    </div>

                    {{-- CONTACT SECTION --}}
                    <div class="lf-add-row" onclick="toggleSubSection('contactSubSection')">
                        <div class="lf-add-circle">+</div>
                        <span class="lf-add-label">Add contact</span>
                    </div>

                    <div id="contactSubSection" class="lf-sub-section">
                        @if(!in_array('full_name', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Full Name</span>
                            <span class="lf-value"><input type="text" name="contact_name" id="leadContactName"
                                    placeholder="Contact name"></span>
                        </div>
                        @endif
                        @if(!in_array('pan_no', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Pan No</span>
                            <span class="lf-value"><input type="text" name="pan_no" id="leadContactPan"
                                    placeholder="Enter Pan No"></span>
                        </div>
                        @endif
                        @if(!in_array('adhaar_no', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Adhaar No</span>
                            <span class="lf-value"><input type="text" name="adhaar_no" id="leadContactAdhaar"
                                    placeholder="Enter Adhaar No"></span>
                        </div>
                        @endif
                        @if(!in_array('source', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Source</span>
                            <span class="lf-value">
                                <select name="source_id" id="leadContactSource" class="form-control select2-simple">
                                    <option value="">Select Source</option>
                                    @if (isset($sources))
                                        @foreach ($sources as $source)
                                            <option value="{{ $source->id }}">{{ $source->name }}</option>
                                        @endforeach
                                    @endif
                                </select>
                            </span>
                        </div>
                        @endif
                        @if(!in_array('contact_type', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Contact Type</span>
                            <span class="lf-value">
                                <select name="contact_type_id" id="leadContactType"
                                    class="form-control select2-simple">
                                    <option value="">Select Type</option>
                                    @if (isset($contact_types))
                                        @foreach ($contact_types as $type)
                                            <option value="{{ $type->id }}">{{ $type->name }}</option>
                                        @endforeach
                                    @endif
                                </select>
                            </span>
                        </div>
                        @endif
                        @if(!in_array('address', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Address</span>
                            <span class="lf-value">
                                <textarea name="address" id="leadContactAddress" placeholder="Enter address"
                                    style="width: 100%; border: none; background: transparent; outline: none; resize: none; color: var(--bs-body-color); font-size: 0.8rem; overflow: hidden; min-height: 1.4em; height: auto;"
                                    oninput="this.style.height='auto'; this.style.height=this.scrollHeight+'px';"></textarea>
                            </span>
                        </div>
                        @endif

                        @if(in_array('more_details', $hiddenFormFields))
                        <div id="leadContactMoreDetails" style="display:none;"></div>
                        @else
                        <div class="lf-add-row" onclick="toggleMoreDetails()">
                            <span class="lf-add-label" style="font-size: 0.72rem; color: var(--bs-primary);"><i
                                    class="fi fi-rr-angle-small-down me-1"></i> More Details</span>
                        </div>
                        <div id="leadContactMoreDetails"
                            style="display: none; border-top: 1px dashed var(--bs-border-color); margin-top: 5px; padding-top: 5px;">
                            <div class="lf-row">
                                <span class="lf-label">City</span>
                                <span class="lf-value">
                                    <select name="city" id="leadContactCity" class="form-control" style="width:100%"></select>
                                </span>
                            </div>
                            <div class="lf-row">
                                <span class="lf-label">Taluka</span>
                                <span class="lf-value"><input type="text" name="taluka" id="leadContactTaluka"
                                        placeholder="Taluka"></span>
                            </div>
                            <div class="lf-row">
                                <span class="lf-label">District</span>
                                <span class="lf-value"><input type="text" name="district"
                                        id="leadContactDistrict" placeholder="District"></span>
                            </div>
                            <div class="lf-row">
                                <span class="lf-label">State</span>
                                <span class="lf-value">
                                    <select id="leadContactStateSelect" class="form-control" style="width:100%"></select>
                                    <input type="hidden" name="state" id="leadContactState" value="">
                                </span>
                            </div>
                            <div class="lf-row">
                                <span class="lf-label">Country</span>
                                <span class="lf-value">
                                    <select id="leadContactCountrySelect" class="form-control" style="width:100%"></select>
                                    <input type="hidden" name="country" id="leadContactCountry" value="India">
                                </span>
                            </div>
                            <div class="lf-row">
                                <span class="lf-label">Zip Code</span>
                                <span class="lf-value"><input type="text" name="zip_code" id="leadContactZip"
                                        placeholder="Zip Code"></span>
                            </div>
                            <div class="lf-row">
                                <span class="lf-label">Transport</span>
                                <span class="lf-value">
                                    <select name="transport_id" id="leadContactTransport"
                                        class="form-control select2-simple">
                                        <option value="">Select Transport</option>
                                        @if (isset($transports))
                                            @foreach ($transports as $transport)
                                                <option value="{{ $transport->id }}">{{ $transport->name }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </span>
                            </div>
                            <div class="lf-row">
                                <span class="lf-label">Destination</span>
                                <span class="lf-value"><input type="text" name="destination"
                                        id="leadContactDestination" placeholder="Destination"></span>
                            </div>
                            <div class="lf-row">
                                <span class="lf-label">Branding</span>
                                <span class="lf-value">
                                    <select name="branding_ids[]" id="leadContactBranding"
                                        class="form-control select2-branding-multi" multiple>
                                        @if (isset($brandings))
                                            @foreach ($brandings as $branding)
                                                <option value="{{ $branding->id }}">{{ $branding->name }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </span>
                            </div>
                        </div>
                        @endif
                        @if(!in_array('phone', $hiddenFormFields))
                        <div id="phoneRows">
                            <div class="lf-row">
                                <span class="lf-label">Phone</span>
                                <div class="lf-value">
                                    <div class="lf-multi-row">
                                        <input type="text" name="phones[]" placeholder="Number"
                                            class="lead-phone-input" id="primaryPhoneInput" autocomplete="off">
                                        <i class="fi fi-rr-plus-small text-primary cursor-pointer"
                                            onclick="addRow('phoneRows', 'Phone', 'phones[]')"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @else
                        <div id="phoneRows" style="display:none;"></div>
                        @endif
                        <div id="contactSuggestionBox"
                            style="display:none;margin:0 0 0.5rem 0;padding:0.5rem 0.7rem;background:var(--bs-body-bg);border:1px solid var(--bs-primary);border-radius:8px;cursor:pointer;transition:background 0.15s;">
                            <div style="font-size:0.72rem;color:var(--bs-primary);font-weight:600;margin-bottom:2px;">Contact
                                found click to fill</div>
                            <div id="contactSuggestionName"
                                style="font-size:0.8rem;font-weight:600;color:var(--bs-body-color);"></div>
                            <div id="contactSuggestionPhone"
                                style="font-size:0.72rem;color:var(--bs-secondary-color);"></div>
                        </div>
                        @if(!in_array('email', $hiddenFormFields))
                        <div id="emailRows">
                            <div class="lf-row">
                                <span class="lf-label">Email</span>
                                <div class="lf-value">
                                    <div class="lf-multi-row">
                                        <input type="text" name="emails[]" placeholder="Email address"
                                            class="lead-email-input">
                                        <i class="fi fi-rr-plus-small text-primary cursor-pointer"
                                            onclick="addRow('emailRows', 'Email', 'emails[]')"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @else
                        <div id="emailRows" style="display:none;"></div>
                        @endif
                    </div>

                    {{-- COMPANY SECTION --}}
                    @if(!in_array('add_company', $hiddenFormFields))
                    <div class="lf-add-row" onclick="toggleSubSection('companySubSection')">
                        <div class="lf-add-circle">+</div>
                        <span class="lf-add-label">Add company</span>
                    </div>

                    <div id="companySubSection" class="lf-sub-section">
                        @if(!in_array('company_name', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Company Name</span>
                            <span class="lf-value"><input type="text" name="company_name" id="leadCompanyName"
                                    placeholder="Company name"></span>
                        </div>
                        @endif
                        @if(!in_array('company_position', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Position</span>
                            <span class="lf-value"><input type="text" name="position" id="leadPosition"
                                    placeholder="Job position"></span>
                        </div>
                        @endif
                        @if(!in_array('company_website', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Website</span>
                            <span class="lf-value"><input type="text" name="website" id="leadCompanyWebsite"
                                    placeholder="https://"></span>
                        </div>
                        @endif
                        @if(!in_array('company_address', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Address</span>
                            <span class="lf-value"><input type="text" name="company_address"
                                    id="leadCompanyAddress" placeholder="Full address"></span>
                        </div>
                        @endif
                        @if(!in_array('company_city', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">City</span>
                            <span class="lf-value"><input type="text" name="company_city" id="leadCompanyCity"
                                    placeholder="City"></span>
                        </div>
                        @endif
                        @if(!in_array('company_state', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">State</span>
                            <span class="lf-value"><input type="text" name="company_state" id="leadCompanyState"
                                    placeholder="State"></span>
                        </div>
                        @endif
                        @if(!in_array('company_country', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Country</span>
                            <span class="lf-value"><input type="text" name="company_country"
                                    id="leadCompanyCountry" placeholder="Country" value="India"></span>
                        </div>
                        @endif
                        @if(!in_array('company_zip', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">Zip Code</span>
                            <span class="lf-value"><input type="text" name="company_zip_code" id="leadCompanyZip"
                                    placeholder="Zip code"></span>
                        </div>
                        @endif
                        @if(!in_array('company_gst', $hiddenFormFields))
                        <div class="lf-row">
                            <span class="lf-label">GST NO</span>
                            <span class="lf-value"><input type="text" name="gst_no" id="leadCompanyGst"
                                    placeholder="GST number"></span>
                        </div>
                        @endif
                        @if(!in_array('company_phone', $hiddenFormFields))
                        <div id="companyPhoneRows">
                            <div class="lf-row">
                                <span class="lf-label">Company Phone</span>
                                <div class="lf-value">
                                    <div class="lf-multi-row">
                                        <input type="text" name="company_phones[]" placeholder="Company number"
                                            id="primaryCompanyPhoneInput" autocomplete="off">
                                        <i class="fi fi-rr-plus-small text-primary cursor-pointer"
                                            onclick="addRow('companyPhoneRows', 'Comp. Phone', 'company_phones[]')"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @else
                        <div id="companyPhoneRows" style="display:none;"></div>
                        @endif
                        <div id="companySuggestionBox"
                            style="display:none;margin:0 0 0.5rem 0;padding:0.5rem 0.7rem;background:var(--bs-body-bg);border:1px solid var(--bs-primary);border-radius:8px;cursor:pointer;transition:background 0.15s;">
                            <div style="font-size:0.72rem;color:var(--bs-primary);font-weight:600;margin-bottom:2px;">Company
                                found click to fill</div>
                            <div id="companySuggestionName"
                                style="font-size:0.8rem;font-weight:600;color:var(--bs-body-color);"></div>
                            <div id="companySuggestionPhone"
                                style="font-size:0.72rem;color:var(--bs-secondary-color);"></div>
                        </div>
                        @if(!in_array('company_email', $hiddenFormFields))
                        <div id="companyEmailRows">
                            <div class="lf-row">
                                <span class="lf-label">Company Email</span>
                                <div class="lf-value">
                                    <div class="lf-multi-row">
                                        <input type="text" name="company_emails[]" placeholder="Company email">
                                        <i class="fi fi-rr-plus-small text-primary cursor-pointer"
                                            onclick="addRow('companyEmailRows', 'Comp. Email', 'company_emails[]')"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @else
                        <div id="companyEmailRows" style="display:none;"></div>
                        @endif
                    </div>
                    @endif

                    {{-- What the shopper's own website reported over the webhook.
                         Sits below the editable form on purpose: it is a record of
                         what happened on the site, not a CRM field to edit here. --}}
                    <div id="leadWebsiteActivity" style="display:none;"></div>

                </div>
            </div>
            {{-- end lead-pane-body --}}

            {{-- Sticky Footer --}}
            <div class="lead-pane-footer" id="leadPaneFooter">
                <button type="button" class="btn-lead-cancel" onclick="window.closeLeadPanel()">Cancel</button>
                <button type="button" class="btn-lead-save" id="btnSaveLead">Save</button>
            </div>

        </div>
        {{-- end lead-left-pane --}}

        {{-- RIGHT PANE --}}
        <div class="lead-right-pane" id="leadRightPane">

            {{-- Tab row. It drives this pane only — the lead form stays
                 permanently visible in the left pane, so there is no
                 Contact tab any more. Timeline is the default. --}}
            <div class="lead-right-tabs-bar">
                <div class="lead-right-tabs-wrap">
                    <button type="button" class="lr-tab-arrow" id="lrTabArrowLeft" onclick="scrollLeadTabs(-1)" aria-label="Scroll tabs left"><i class="fas fa-chevron-left"></i></button>
                    <div class="lead-right-tabs" id="leadRightTabs">
                        <div class="lr-tab is-active" id="tabTimeline" onclick="switchRightTab('timeline')"><i class="fi fi-rr-time-past" style="margin-right:3px;"></i>Timeline</div>
                        <div class="lr-tab" id="tabSummary" onclick="switchRightTab('summary')"><i class="fi fi-rr-document" style="margin-right:3px;"></i>Summary</div>
                        <div class="lr-tab" id="tabNotes" onclick="switchRightTab('notes')">Notes</div>
                        <div class="lr-tab" id="tabOrder" onclick="switchRightTab('order')">Order</div>
                        <div class="lr-tab" id="tabReminders" onclick="switchRightTab('reminders')">Reminder <span id="reminderTabBadge" style="display:none;background:var(--bs-primary);color:#fff;font-size:0.65rem;font-weight:700;border-radius:999px;padding:1px 6px;margin-left:3px;vertical-align:middle;"></span></div>
                        <div class="lr-tab" id="tabWhatsapp" onclick="switchRightTab('whatsapp')"><i class="fab fa-whatsapp" style="color:#25d366;margin-right:3px;"></i>WhatsApp <span id="whatsappTabBadge" style="display:none;background:#25d366;color:#fff;font-size:0.65rem;font-weight:700;border-radius:999px;padding:1px 6px;margin-left:3px;vertical-align:middle;"></span></div>
                        <div class="lr-tab" id="tabWaLite" onclick="switchRightTab('walite')"><i class="fab fa-whatsapp" style="color:#25d366;margin-right:3px;"></i>WA Lite</div>
                        {{-- Setu-SMS: hidden until its partial (setusms.partials.lead-panel) is on the page and the link + permission allow it --}}
                        <div class="lr-tab" id="tabSms" onclick="switchRightTab('sms')" style="display:none;" title="SMS conversation with this customer, from the employee's own phone (Setu-SMS)"><i class="fi fi-rr-comment-sms" style="margin-right:3px;"></i>Messenger <span id="smsTabBadge" style="display:none;background:#4f46e5;color:#fff;font-size:0.65rem;font-weight:700;border-radius:999px;padding:1px 6px;margin-left:3px;vertical-align:middle;"></span></div>
                        <div class="lr-tab" id="tabUpcoming" onclick="switchRightTab('upcoming')"><i class="fi fi-rr-calendar" style="margin-right:3px;"></i>Followups <span id="upcomingTabBadge" style="display:none;background:var(--bs-primary);color:#fff;font-size:0.65rem;font-weight:700;border-radius:999px;padding:1px 6px;margin-left:3px;vertical-align:middle;"></span></div>
                        <div class="lr-tab" id="tabReports" onclick="switchRightTab('reports')"><i class="fi fi-rr-clipboard-list" style="margin-right:3px;"></i>Reports <span id="reportsTabBadge" style="display:none;background:var(--bs-primary);color:#fff;font-size:0.65rem;font-weight:700;border-radius:999px;padding:1px 6px;margin-left:3px;vertical-align:middle;"></span></div>
                        <div class="lr-tab" id="tabCallRecords" onclick="switchRightTab('callrecords')"><i class="fi fi-rr-phone-call" style="margin-right:3px;"></i>Call Record <span id="callRecordsTabBadge" style="display:none;background:var(--bs-primary);color:#fff;font-size:0.65rem;font-weight:700;border-radius:999px;padding:1px 6px;margin-left:3px;vertical-align:middle;"></span></div>
                        <div class="lr-tab" id="tabAiCard" onclick="switchRightTab('aicard')"><i class="fi fi-rr-magic-wand" style="margin-right:3px;"></i>Ai Lead Card</div>
                    </div>
                    <button type="button" class="lr-tab-arrow" id="lrTabArrowRight" onclick="scrollLeadTabs(1)" aria-label="Scroll tabs right"><i class="fas fa-chevron-right"></i></button>
                    {{-- Per-lead AI switch: off = no AI auto-replies, Setu AI or AI agents act on this lead. --}}
                    <button type="button" class="lead-ai-toggle" id="leadAiToggle" role="switch" aria-checked="true"
                        title="AI is ON for this lead — click to switch it off" style="display:none;" onclick="toggleLeadAi()">
                        <i class="fi fi-rr-magic-wand"></i><span class="lead-ai-label">AI</span><span class="lead-ai-switch"><span></span></span>
                    </button>
                    {{-- Shown once an existing lead has loaded; see lead.share_link --}}
                    <button type="button" class="lr-tracking-link-btn" id="leadCopyLinkBtn" title="Copy this lead's tracking link" style="display:none;"><i class="fi fi-rr-link"></i>Tracking Link</button>
                </div>
            </div>

            {{-- Tab bodies — exactly one is visible at a time. --}}
            <div class="lead-right-views" id="leadRightViews">

                {{-- Timeline (default tab) --}}
                <div class="lead-right-main" id="leadActivityFeed">
                <div class="activity-feed-wrap" id="activityFeedWrap">
                    <div class="activity-feed-empty" id="activityFeedEmpty" style="display:none;">
                        <i class="fi fi-rr-time-past"
                            style="font-size:2rem;color:var(--bs-secondary-color);opacity:0.35;"></i>
                        <p style="margin-top:0.5rem;font-size:0.8rem;color:var(--bs-secondary-color);opacity:0.55;">No
                            activity yet</p>
                    </div>
                    <div id="leadFollowupFeed"></div>
                    {{-- Older entries are revealed above the current window, so
                         this sits at the top of the feed — same placement as the
                         WhatsApp and Followups tabs. --}}
                    <div id="timelineLoadMoreWrap" style="display:none;">
                        <button type="button" id="timelineLoadMoreBtn" class="timeline-load-more-btn"
                            onclick="loadMoreTimeline()">Load older activity</button>
                    </div>
                    <div id="activityFeedList"></div>
                </div>
                </div>

                {{-- Notes View (right pane, shown when Notes tab active) --}}
                <div class="lead-notes-view" id="leadNotesView" style="display: none;">

                    {{-- Hidden lead notes container (kept for JS compatibility) --}}
                    <div id="notesListContainer" style="display:none;"></div>
                    <div id="notesEmptyState" style="display:none;"></div>

                    {{-- Contact Notes --}}
                    <div class="notes-section-label">Contact Notes</div>
                    <div id="contactNotesListContainer"></div>
                    <div class="activity-feed-empty" id="contactNotesEmptyState" style="display:none;">
                        <i class="fi fi-rr-document"
                            style="font-size:2rem;color:var(--bs-secondary-color);opacity:0.25;"></i>
                        <p style="margin-top:0.5rem;font-size:0.8rem;color:var(--bs-secondary-color);opacity:0.45;">No
                            contact notes yet</p>
                    </div>

                    {{-- Add Contact Note --}}
                    <div class="contact-note-add-wrap" id="contactNoteAddWrap" style="display:none;">
                        <textarea class="contact-note-textarea" id="contactNoteTextarea" placeholder="Add a personal contact note..."></textarea>
                        <div class="contact-note-add-footer">
                            <button class="btn-contact-note-add" id="btnAddContactNote" type="button">Add</button>
                        </div>
                    </div>

                </div>

                {{-- Reminder View (right pane, shown when Reminder tab active) --}}
                <div id="leadReminderView" style="display:none; flex-direction:column; flex:1; overflow-y:auto;">
                    <div style="padding:1rem;">
                        <div id="reminderListContainer"></div>
                        <div id="reminderEmptyState" style="display:none; text-align:center; padding:2.5rem 1rem; color:var(--bs-secondary-color);">
                            <i class="fi fi-rr-bell" style="font-size:2rem; opacity:0.3;"></i>
                            <p style="margin-top:0.5rem; font-size:0.85rem;">No reminders set for this lead.</p>
                        </div>
                    </div>
                </div>

                {{-- Summary (one-screen overview of the lead) --}}
                <div id="leadSummaryView" class="lx-view" style="display:none;">
                    <div class="lx-head"><i class="fi fi-rr-document"></i><span>Lead Summary</span><span class="lx-sub" id="leadSummarySub"></span>
                        <button type="button" class="lx-btn lx-btn-primary" style="margin-left:auto;" onclick="LeadExtraTabs.sumNew()" title="Write a summary"><i class="fi fi-rr-plus"></i> New</button>
                        <button type="button" class="lx-refresh" style="margin-left:.25rem;" onclick="LeadExtraTabs.load('summary', true)" title="Refresh"><i class="fi fi-rr-refresh"></i></button></div>
                    <div class="lx-body" id="leadSummaryBody"></div>
                </div>

                {{-- Call Record (every call with recording, transcript and AI summary) --}}
                <div id="leadCallRecordsView" class="lx-view" style="display:none;">
                    <div class="lx-head"><i class="fi fi-rr-phone-call"></i><span>Call Record</span><span class="lx-sub" id="leadCallRecordsSub"></span>
                        <button type="button" class="lx-refresh" onclick="LeadExtraTabs.load('callrecords', true)" title="Refresh"><i class="fi fi-rr-refresh"></i></button></div>
                    <div class="lx-body" id="leadCallRecordsBody"></div>
                </div>

                {{-- AI Lead Card (the latest "[AI LEAD CARD]" note, kept out of the timeline) --}}
                <div id="leadAiCardView" class="lx-view" style="display:none;">
                    <div class="lx-head"><i class="fi fi-rr-magic-wand"></i><span>Ai Lead Card</span><span class="lx-sub" id="leadAiCardSub"></span>
                        <button type="button" class="lx-btn lx-btn-primary" style="margin-left:auto;" onclick="LeadExtraTabs.aiNew()" title="Write a new AI Lead Card"><i class="fi fi-rr-plus"></i> New</button>
                        <button type="button" class="lx-refresh" style="margin-left:.25rem;" onclick="LeadExtraTabs.load('aicard', true)" title="Refresh"><i class="fi fi-rr-refresh"></i></button></div>
                    <div class="lx-body" id="leadAiCardBody"></div>
                </div>

                {{-- WhatsApp Lite (linked employee WhatsApp) --}}
                <div id="leadWaLiteView" style="display:none; flex-direction:column; flex:1; overflow:hidden;"></div>

                {{-- SMS through Setu-SMS (the customer's SMS conversation) --}}
                <div id="leadSmsView" style="display:none; flex-direction:column; flex:1; overflow:hidden;"></div>

                {{-- WhatsApp View (right pane, shown when WhatsApp tab active) --}}
                <div id="leadWhatsappView" style="display:none; flex-direction:column; flex:1; overflow:hidden;">
                    <div class="wa-chat-head">
                        <i class="fab fa-whatsapp"></i>
                        <span>WhatsApp Messages</span>
                        <span class="wa-chat-head-sub" id="waChatHeadSub"></span>
                        <button type="button" class="wa-chat-refresh" id="waChatRefresh" onclick="refreshWhatsappMessages()" title="Refresh" aria-label="Refresh messages"><i class="fi fi-rr-refresh"></i></button>
                    </div>
                    <div class="wa-chat-scroll" id="waChatScroll">
                        <div id="waChatLoading" class="wa-chat-state" style="display:none;">
                            <span class="spinner-border spinner-border-sm text-success"></span>
                        </div>
                        <div id="waChatEmpty" class="wa-chat-state" style="display:none;">
                            <i class="fab fa-whatsapp" style="font-size:2.4rem; color:#25d366; opacity:0.35;"></i>
                            <p style="margin-top:0.6rem; font-size:0.85rem;">No WhatsApp messages for this lead yet.</p>
                        </div>
                        {{-- Older messages live above, so this sits at the top of
                             the thread — same placement as the Followups tab. --}}
                        <div id="waLoadMoreWrap" style="display:none;">
                            <button type="button" id="waLoadMoreBtn" class="wa-load-more-btn"
                                onclick="loadMoreWhatsappMessages()">Load older messages</button>
                        </div>
                        <div id="waChatThread"></div>
                    </div>

                    {{-- 24-hour session window. While the customer's last reply is
                         less than 24h old WhatsApp allows free-form messages, so the
                         composer unlocks; after that only approved templates are
                         accepted and it locks again. --}}
                    <div class="wa-session-strip is-closed" id="waSessionStrip">
                        <i class="fi fi-rr-lock"></i>
                        <span id="waSessionText">Checking session…</span>
                        <span class="wa-session-timer" id="waSessionTimer"></span>
                    </div>
                    <div class="wa-composer" id="waComposer">
                        {{-- Staged attachment, held here until it is sent or removed.
                             Any text typed alongside it is sent as its caption. An
                             image previews as a thumbnail; a PDF shows a file icon
                             instead since browsers can't render one inline. --}}
                        <div class="wa-attach-preview" id="waAttachPreview" style="display:none;">
                            <div class="wa-attach-thumb-wrap">
                                <img id="waAttachThumb" alt="Attached image preview">
                                <i class="fi fi-rr-file-pdf wa-attach-file-icon" id="waAttachIcon" style="display:none;"></i>
                                <div class="wa-attach-thumb-spinner" aria-hidden="true"></div>
                            </div>
                            <div class="wa-attach-info">
                                <span class="wa-attach-name" id="waAttachName"></span>
                                <span class="wa-attach-size" id="waAttachSize"></span>
                            </div>
                            <button type="button" class="wa-attach-remove" id="waAttachRemove" onclick="clearWhatsappAttachment()"
                                title="Remove attachment" aria-label="Remove attachment">
                                <i class="fi fi-rr-cross-small"></i>
                            </button>
                        </div>
                        {{-- Link to an image or PDF already hosted somewhere, as an
                             alternative to uploading one. --}}
                        <div class="wa-url-row" id="waUrlRow" style="display:none;">
                            <input type="url" class="wa-url-input" id="waUrlInput"
                                placeholder="https://example.com/photo.jpg or file.pdf">
                            <button type="button" class="wa-url-add" onclick="applyWhatsappAttachmentUrl()">Add</button>
                            <button type="button" class="wa-url-cancel" onclick="closeWhatsappAttachmentUrl()">Cancel</button>
                        </div>
                        <div class="wa-composer-row">
                            <input type="file" id="waComposerFile" accept="image/jpeg,image/png,application/pdf"
                                style="display:none;" onchange="onWhatsappAttachmentPicked(this)">
                            <div class="wa-attach-wrap">
                                <button type="button" class="wa-composer-attach" id="waComposerAttach"
                                    onclick="toggleWhatsappAttachMenu(event)"
                                    title="Attach a file" aria-label="Attach a file" disabled>
                                    <i class="fi fi-rr-picture"></i>
                                </button>
                                <div class="wa-attach-menu" id="waAttachMenu">
                                    <button type="button" onclick="pickWhatsappAttachmentFile()">
                                        <i class="fi fi-rr-picture"></i> Upload a photo or PDF
                                    </button>
                                    <button type="button" onclick="openWhatsappAttachmentUrl()">
                                        <i class="fi fi-rr-link"></i> Paste a link
                                    </button>
                                </div>
                            </div>
                            <textarea class="wa-composer-input" id="waComposerInput" rows="1"
                                placeholder="Type a message" maxlength="4096" disabled></textarea>
                            <button type="button" class="wa-composer-send" id="waComposerSend"
                                onclick="sendWhatsappChatMessage()" title="Send" disabled>
                                <i class="fi fi-rr-paper-plane"></i>
                                <span class="wa-composer-send-spinner" aria-hidden="true"></span>
                            </button>
                        </div>
                        <div class="wa-composer-error" id="waComposerError" style="display:none;"></div>
                        <div class="wa-composer-hint" id="waComposerHint" style="display:none;"></div>
                    </div>
                </div>

                {{-- Followups View (every call & WhatsApp followup for this lead, in
                     the same timeline sequence as the main activity feed) --}}
                <div id="leadUpcomingView" style="display:none; flex-direction:column; flex:1; overflow-y:auto;">
                    <div style="padding:1rem;">
                        <div class="upcoming-head">
                            <i class="fi fi-rr-calendar"></i>
                            <span>All Followups</span>
                            <span class="upcoming-date-chip" id="upcomingDateChip"></span>
                        </div>
                        <div id="followupsLoadMoreWrap" style="display:none; text-align:center; margin-bottom:12px;">
                            <button type="button" id="followupsLoadMoreBtn" class="followups-load-more-btn" onclick="loadMoreFollowups()">Load older followups</button>
                        </div>
                        <div id="upcomingListContainer"></div>
                        <div id="upcomingLoading" style="display:none; text-align:center; padding:2rem 1rem;">
                            <span class="spinner-border spinner-border-sm" style="color:var(--bs-primary);" role="status"></span>
                        </div>
                        <div id="upcomingEmptyState" style="display:none; text-align:center; padding:2.5rem 1rem; color:var(--bs-secondary-color);">
                            <i class="fi fi-rr-calendar" style="font-size:2rem; opacity:0.3;"></i>
                            <p style="margin-top:0.5rem; font-size:0.85rem;">No followups yet for this lead.</p>
                        </div>
                    </div>
                </div>

                {{-- Reports View — every outcome reported on this lead in one place:
                     call followups, WhatsApp followups, and reports logged straight
                     from the composer with no followup behind them. --}}
                <div id="leadReportsView" style="display:none; flex-direction:column; flex:1; overflow-y:auto;">
                    <div style="padding:1rem;">
                        <div class="upcoming-head">
                            <i class="fi fi-rr-clipboard-list"></i>
                            <span>All Reports</span>
                            <span class="upcoming-date-chip" id="reportsCountChip"></span>
                        </div>

                        {{-- Channel / source filters, applied over the loaded set --}}
                        <div class="reports-filter-row" id="reportsFilterRow">
                            <button type="button" class="reports-filter-btn is-active" data-report-filter="all">All</button>
                            <button type="button" class="reports-filter-btn" data-report-filter="call">
                                <i class="fi fi-rr-phone-call"></i> Call
                            </button>
                            <button type="button" class="reports-filter-btn" data-report-filter="whatsapp">
                                <i class="fa-brands fa-whatsapp"></i> WhatsApp
                            </button>
                            <button type="button" class="reports-filter-btn" data-report-filter="manual">
                                <i class="fi fi-rr-edit"></i> Standalone
                            </button>
                        </div>

                        <div id="reportsListContainer"></div>
                        <div id="reportsLoading" style="display:none; text-align:center; padding:2rem 1rem;">
                            <span class="spinner-border spinner-border-sm" style="color:var(--bs-primary);" role="status"></span>
                        </div>
                        <div id="reportsLoadMoreWrap" style="display:none; text-align:center; margin-top:4px;">
                            <button type="button" id="reportsLoadMoreBtn" class="followups-load-more-btn"
                                onclick="loadMoreReports()">Load older reports</button>
                        </div>
                        <div id="reportsEmptyState" style="display:none; text-align:center; padding:2.5rem 1rem; color:var(--bs-secondary-color);">
                            <i class="fi fi-rr-clipboard-list" style="font-size:2rem; opacity:0.3;"></i>
                            <p style="margin-top:0.5rem; font-size:0.85rem;" id="reportsEmptyText">No reports submitted for this lead yet.</p>
                        </div>
                    </div>
                </div>

                {{-- Order View (right pane, shown when Order tab active) --}}
                <div class="lead-order-view" id="leadOrderView" style="display: none;">

                    {{-- Total Order Value Bar --}}
                    <div class="order-total-bar" id="orderTotalBar">
                        <span class="order-total-label">Total Order Value</span>
                        <span class="order-total-value" id="orderTotalValue">₹0.00</span>
                    </div>

                    <div class="order-section-label">Order Details</div>
                    <div class="order-form-body">
                        <div class="order-field-row">
                            <label class="order-field-label">Invoice ID</label>
                            <input type="text" id="orderInvoiceId" name="order_invoice_id" class="order-field-input" placeholder="Enter Invoice ID">
                        </div>
                        <div class="order-field-row">
                            <label class="order-field-label">Order Value</label>
                            <input type="number" id="orderValue" name="order_value" class="order-field-input" placeholder="Enter Order Value" min="0" step="0.01">
                        </div>
                        <div class="order-field-row">
                            <label class="order-field-label">Date</label>
                            <input type="date" id="orderDate" name="order_date" class="order-field-input">
                        </div>
                        <div class="order-form-actions">
                            <button type="button" class="btn-order-save" id="btnSaveOrder">Save Order</button>
                        </div>
                    </div>

                    {{-- Orders List --}}
                    <div class="order-list-section-label">Orders</div>
                    <div class="order-list-wrap" id="orderListWrap">
                        <div class="order-list-empty" id="orderListEmpty">No orders added yet</div>
                    </div>

                </div>

            </div>
            {{-- end lead-right-views --}}

            <div id="todayFollowupSticky" class="fc-sticky-bottom-container" style="display:none; z-index: 10;">
            </div>

            <div class="lead-note-panel" id="leadNotePanel">

                {{-- Header row: type selector + context --}}
                <div class="note-panel-header-row" id="notePanelHeaderRow">
                    <div class="note-type-wrap">
                        <button class="note-type-btn" type="button" id="noteTypeBtn">
                            <span id="noteTypeLabel">Note</span>
                            <span class="note-type-arrow"></span>
                        </button>
                        <div class="note-type-dropdown" id="noteTypeDropdown">
                            <div class="note-type-option active" data-type="note">Note <span
                                    class="note-type-check"></span></div>
                            <div class="note-type-option" data-type="reminder">Reminder <span
                                    class="note-type-check"></span></div>
                            <div class="note-type-option" data-type="report">Report <span
                                    class="note-type-check"></span></div>
                            <div class="note-type-sep"></div>
                            <div class="note-type-option" data-type="whatsapp"><i class="fab fa-whatsapp" style="color:#25d366"></i>WhatsApp <span
                                    class="note-type-check"></span></div>
                            <div class="note-type-option" data-type="email"><i class="fi fi-rr-envelope"></i>Email <span
                                    class="note-type-check"></span></div>
                        </div>
                    </div>

                    {{-- Note suffix ": " --}}
                    <span class="note-header-suffix" id="noteHeaderSuffix">:</span>

                    {{-- Chat mode: " with all:" --}}
                    <span id="chatWithAllRow" style="display:none;">
                        <span class="chat-with-text"> with </span><span class="chat-all-link">all</span><span
                            class="note-header-suffix">:</span>
                    </span>

                    {{-- Participants indicator --}}
                    <span class="note-participants" id="noteParticipants">Participants: <span
                            id="noteParticipantsCount">0</span></span>

                </div>

                {{-- Textarea --}}
                <textarea class="note-textarea" id="noteTextarea" placeholder="type here" rows="1"></textarea>

                {{-- Reminder fields (shown only when reminder type is selected) --}}
                <div class="reminder-fields" id="reminderFields">
                    <div class="reminder-date-row">
                        <span class="reminder-date-label">Remind on</span>
                        <div class="reminder-shortcuts">
                            <button type="button" class="reminder-shortcut-btn" data-reminder-offset="1">Tomorrow</button>
                            <button type="button" class="reminder-shortcut-btn" data-reminder-offset="3">After 3 Days</button>
                            <button type="button" class="reminder-shortcut-btn" data-reminder-offset="7">After 7 Days</button>
                            <button type="button" class="reminder-shortcut-btn" data-reminder-offset="30">Next Month</button>
                        </div>
                        <input type="datetime-local" class="reminder-datetime-input" id="reminderDateInput">
                    </div>
                    <div class="reminder-divider"></div>
                    <div>
                        <span class="reminder-details-label">Details</span>
                        <textarea class="reminder-details-input" id="reminderDetailsInput" placeholder="Add a note about this reminder…" rows="2"></textarea>
                    </div>
                </div>

                {{-- Report fields (shown only when report type is selected).
                     Mirrors what completing a followup captures — channel, outcome
                     type, note, date — so a report can be logged with no followup. --}}
                <div class="report-fields" id="reportFields">
                    <div class="report-row">
                        <div class="report-field">
                            <span class="reminder-date-label">Channel</span>
                            <select class="report-select" id="reportChannelInput">
                                <option value="call">Call</option>
                                <option value="whatsapp">WhatsApp</option>
                            </select>
                        </div>
                        <div class="report-field">
                            <span class="reminder-date-label">Report Type</span>
                            <select class="report-select" id="reportTypeInput">
                                <option value="">— Select Type —</option>
                                @foreach ($followupTypes ?? [] as $ft)
                                    <option value="{{ $ft->name }}">{{ $ft->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="report-field">
                            <span class="reminder-date-label">Date</span>
                            <input type="datetime-local" class="reminder-datetime-input" id="reportDateInput">
                        </div>
                    </div>
                    <div class="reminder-divider"></div>
                    <div>
                        <span class="reminder-details-label">Report Message</span>
                        <textarea class="reminder-details-input" id="reportMessageInput"
                            placeholder="What happened on this call / chat?" rows="2"></textarea>
                    </div>
                    <div class="report-error" id="reportError" style="display:none;"></div>
                </div>

                {{-- File preview strip --}}
                <div id="noteFilePreviewStrip" style="display:none; flex-wrap:wrap; gap:6px; padding:6px 0 2px;">
                </div>

                {{-- Actions row --}}
                <div class="note-actions">
                    <button class="btn-note-add" type="button" id="btnNoteAdd">Add</button>
                    <button class="btn-note-cancel" type="button" id="btnNoteCancel">Cancel</button>
                    <div class="note-icons-right">
                        <button class="note-icon-btn" id="noteEmojiBtn" type="button" title="Emoji"><i
                                class="fi fi-rr-smile"></i></button>
                        <button class="note-icon-btn" type="button" title="Attach file" id="noteAttachBtn"><i
                                class="fi fi-rr-clip"></i></button>
                    </div>
                </div>
                <input type="file" id="leadNoteFileInput" multiple style="display:none;"
                    accept="image/*,application/pdf,.doc,.docx,.xls,.xlsx,.txt,.zip,.rar">
            </div>
        </div>
    </div>
    {{-- end lead-right-pane --}}

</div>
</div>
{{-- end leadDetailView --}}

{{--  JS (inline so it is always available before @stack('scripts') fires)  --}}
<script>
    (function() {
        'use strict';

        /*  Select2 Init  */
        function setupSelect2() {
            if (typeof jQuery === 'undefined' || !jQuery().select2) return;
            var $header = jQuery('#leadPaneHeader');

            // Tags Multi-select
            jQuery('#leadTagsInput').select2({
                placeholder: 'Select tags',
                tags: false,
                dropdownParent: jQuery('#leadDetailView')
            }).on('select2:open', function() {
                $header.addClass('is-tags-focused');
            }).on('select2:close', function() {
                $header.removeClass('is-tags-focused');
            });

            // Simple Selects
            jQuery('.select2-simple').select2({
                minimumResultsForSearch: Infinity,
                dropdownParent: jQuery('#leadDetailView')
            });

            // Branding Multi-select
            jQuery('.select2-branding-multi').select2({
                placeholder: 'Select Branding',
                allowClear: true,
                width: '100%',
                dropdownParent: jQuery('#leadDetailView')
            });

            // Location Select2 (Country / State / City)
            var LEAD_LOC = {
                countries: '{{ route('admin.location.countries') }}',
                states:    '{{ route('admin.location.states') }}',
                cities:    '{{ route('admin.location.cities') }}'
            };
            var LEAD_INDIA_ID = 101;
            var leadCountriesCache = null;

            function leadGetCountries(cb) {
                if (leadCountriesCache) { cb(leadCountriesCache); return; }
                jQuery.getJSON(LEAD_LOC.countries, function(d) { leadCountriesCache = d; cb(d); });
            }

            var $lCountry = jQuery('#leadContactCountrySelect');
            var $lState   = jQuery('#leadContactStateSelect');
            var $lCity    = jQuery('#leadContactCity');

            $lCountry.select2({ placeholder: 'Select Country', allowClear: true, width: '100%', dropdownParent: jQuery('#leadDetailView') });
            $lState.select2({ placeholder: 'Select State', allowClear: true, width: '100%', dropdownParent: jQuery('#leadDetailView') });
            $lCity.select2({
                placeholder: 'Select City',
                allowClear: true,
                width: '100%',
                dropdownParent: jQuery('#leadDetailView'),
                ajax: {
                    url: LEAD_LOC.cities,
                    dataType: 'json',
                    delay: 300,
                    data: function(p) { return { state_id: $lState.val(), q: p.term || '' }; },
                    processResults: function(d) { return { results: d.map(function(c) { return { id: c.name, text: c.name }; }) }; },
                    cache: false
                },
                minimumInputLength: 0
            });

            function leadLoadCountries(selectedName, afterLoad) {
                leadGetCountries(function(data) {
                    $lCountry.empty().append('<option value="">Select Country</option>');
                    var defaultId = null;
                    data.forEach(function(c) {
                        $lCountry.append(new Option(c.name, c.id, false, false));
                        if (c.id === LEAD_INDIA_ID && !selectedName) defaultId = c.id;
                    });
                    var toSelect = defaultId;
                    if (selectedName) {
                        var f = data.find(function(c) { return c.name === selectedName; });
                        if (f) toSelect = f.id;
                    }
                    if (toSelect) {
                        if (afterLoad) {
                            $lCountry.val(toSelect);
                            jQuery('#leadContactCountry').val(selectedName || '');
                        } else {
                            $lCountry.val(toSelect).trigger('change');
                        }
                    }
                    if (afterLoad) afterLoad();
                });
            }

            function leadLoadStates(countryId, selectedStateName, selectedCityName) {
                jQuery.getJSON(LEAD_LOC.states, { country_id: countryId }, function(data) {
                    $lState.empty().append('<option value="">Select State</option>');
                    data.forEach(function(s) { $lState.append(new Option(s.name, s.id, false, false)); });
                    if (selectedStateName) {
                        var f = data.find(function(s) { return s.name === selectedStateName; });
                        if (f) { $lState.val(f.id).trigger('change'); }
                    } else {
                        $lState.trigger('change');
                    }
                    if (selectedCityName) {
                        $lCity.empty();
                        $lCity.append(new Option(selectedCityName, selectedCityName, true, true));
                        $lCity.trigger('change');
                    }
                });
            }

            $lCountry.on('change', function() {
                var cId = jQuery(this).val();
                jQuery('#leadContactCountry').val(jQuery(this).find('option:selected').text() !== 'Select Country' ? jQuery(this).find('option:selected').text() : '');
                $lState.empty().append('<option value="">Select State</option>').trigger('change');
                jQuery('#leadContactState').val('');
                $lCity.empty().trigger('change');
                if (cId) { leadLoadStates(cId, null); }
            });

            $lState.on('change', function() {
                var name = jQuery(this).find('option:selected').text();
                jQuery('#leadContactState').val(name !== 'Select State' ? name : '');
                $lCity.empty().trigger('change');
            });

            // Expose to outer scope so openLeadPanel's AJAX success can call them
            window.leadLoadCountries = leadLoadCountries;
            window.leadLoadStates = leadLoadStates;

            leadLoadCountries('India', null);

            // Searchable User Select (Admin only)
            var $userSelect = jQuery('#leadUserSelect');
            if ($userSelect.is('select')) {
                $userSelect.select2({
                    placeholder: 'Select user',
                    dropdownParent: jQuery('#leadDetailView')
                });
            }

            // Contact Search Select2
            jQuery('#leadContactSearchSelect').select2({
                placeholder: 'Search by name or phone...',
                dropdownParent: jQuery('#leadDetailView'),
                ajax: {
                    url: '{{ route('admin.leads.ajax_search_contact') }}',
                    dataType: 'json',
                    delay: 250,
                    data: function(params) {
                        return {
                            q: params.term
                        };
                    },
                    processResults: function(data) {
                        return {
                            results: data.results
                        };
                    },
                    cache: true
                },
                minimumInputLength: 2
            }).on('select2:select', function(e) {
                var contact = e.params.data.contact;
                if (contact) {
                    fillFormFromContact(contact);
                    // Clear the selection after filling
                    jQuery(this).val(null).trigger('change');
                }
            });
        }

        /*  UI Helpers  */
        function checkTitlePlaceholder() {
            var el = document.getElementById('leadTitleInput');
            if (!el) return;
            if (el.value.includes('#XXXXX') || el.value === '') {
                el.classList.add('is-placeholder');
            } else {
                el.classList.remove('is-placeholder');
            }
        }

        /*  Reset Form  */
        window.toggleMoreDetails = function() {
            var div = document.getElementById('leadContactMoreDetails');
            if (div) {
                div.style.display = div.style.display === 'none' ? 'block' : 'none';
                var icon = div.previousElementSibling.querySelector('i');
                if (icon) {
                    icon.className = div.style.display === 'none' ? 'fi fi-rr-angle-small-down me-1' :
                        'fi fi-rr-angle-small-up me-1';
                }
            }
        };

        function resetLeadForm() {
            hideSuggestion();
            hideCompanySuggestion();
            var titleInput = document.getElementById('leadTitleInput');
            if (titleInput) titleInput.value = '';
            var valueInput = document.getElementById('leadValueInput');
            if (valueInput) valueInput.value = '0';
            var contactName = document.getElementById('leadContactName');
            if (contactName) contactName.value = '';
            var companyName = document.getElementById('leadCompanyName');
            if (companyName) companyName.value = '';

            document.querySelectorAll('#contactSubSection input, #companySubSection input').forEach(function(el) {
                if (el.id !== 'leadContactName' && el.id !== 'leadCompanyName') el.value = '';
            });

            var contactSub = document.getElementById('contactSubSection');
            var companySub = document.getElementById('companySubSection');
            if (contactSub) contactSub.classList.remove('is-open');
            if (companySub) companySub.classList.remove('is-open');

            var moreDetails = document.getElementById('leadContactMoreDetails');
            if (moreDetails) {
                moreDetails.style.display = 'none';
                var moreIcon = moreDetails.previousElementSibling.querySelector('i');
                if (moreIcon) moreIcon.className = 'fi fi-rr-angle-small-down me-1';
            }

            jQuery('#leadTagsInput').val(null).trigger('change');
            jQuery('#leadContactSource').val('').trigger('change');
            jQuery('#leadContactType').val('').trigger('change');
            jQuery('#leadContactTransport').val('').trigger('change');
            jQuery('#leadContactBranding').val(null).trigger('change');

            window._currentContactId = null;
            var contactNotesContainer = document.getElementById('contactNotesListContainer');
            if (contactNotesContainer) contactNotesContainer.innerHTML = '';
            var contactNoteAddWrap = document.getElementById('contactNoteAddWrap');
            if (contactNoteAddWrap) contactNoteAddWrap.style.display = 'none';
            var contactNoteTextarea = document.getElementById('contactNoteTextarea');
            if (contactNoteTextarea) contactNoteTextarea.value = '';
        }

        /*  Open Panel  */
        window.openLeadPanel = function(stageId, stageName, leadId) {
            resetLeadForm();
            if (typeof window._resetNotePanel === 'function') window._resetNotePanel();
            switchRightTab('timeline');

            window._currentLeadId = leadId || null;
            // Opened: the board drops this lead's yellow / orange colour for 15 minutes.
            if (leadId) {
                try {
                    var seen = JSON.parse(localStorage.getItem('setu.leadSeen') || '{}');
                    seen[leadId] = Date.now();
                    localStorage.setItem('setu.leadSeen', JSON.stringify(seen));
                } catch (e) {}
                if (typeof window.setuPaintLeadColours === 'function') window.setuPaintLeadColours();
            }
            window._currentPipelineId = '{{ isset($pipeline) ? $pipeline->id : '' }}';

            // Hidden until this lead's data (and its link) has loaded.
            window._currentLeadShareLink = null;
            var copyLinkBtn = document.getElementById('leadCopyLinkBtn');
            if (copyLinkBtn) copyLinkBtn.style.display = 'none';

            if (leadId) {
                var url = new URL(window.location);
                if (url.searchParams.get('lead_id') !== String(leadId)) {
                    url.searchParams.set('lead_id', leadId);
                    window.history.pushState({}, '', url);
                }
            }

            var titleInput = document.getElementById('leadTitleInput');
            if (titleInput) {
                titleInput.value = leadId ? 'Lead #' + String(leadId).padStart(5, '0') : '';
                checkTitlePlaceholder();
            }

            // Default assignee for new leads
            if (!leadId) {
                var userSelect = document.getElementById('leadUserSelect');
                var assigneeNameSpan = document.getElementById('leadAssigneeName');
                if (assigneeNameSpan) {
                    // Non-admin: set pipeline responsible as default
                    userSelect.value = '{{ $defaultAssignedId }}';
                    assigneeNameSpan.textContent = '{{ $defaultAssignedName }}';
                } else {
                    // Admin: select2 handles default via Blade 'selected' for new lead if we reset it
                    jQuery('#leadUserSelect').val('{{ $defaultAssignedId }}').trigger('change');
                }
            }

            // The AI switch shows once an existing lead has loaded.
            if (window.renderLeadAi) window.renderLeadAi(true, false);

            // Set Stage Select (and the Pipeline picker back to this page's pipeline)
            if (window.syncLeadPipelinePicker && window._currentPipelineId) {
                window.syncLeadPipelinePicker(window._currentPipelineId, stageId);
            }
            jQuery('#leadPipelineRow').removeClass('lx-pipeline-changed');
            var stageSelect = document.getElementById('leadStageSelect');
            if (stageSelect && stageId) {
                jQuery(stageSelect).val(stageId).trigger('change');
            }

            // Clear activity feed for new leads
            var feedList = document.getElementById('activityFeedList');
            var feedEmpty = document.getElementById('activityFeedEmpty');
            if (feedList) feedList.innerHTML = '';
            if (feedEmpty) feedEmpty.style.display = leadId ? 'none' : 'flex';
            if (window.resetTimelinePaging) window.resetTimelinePaging();

            // Reset WhatsApp tab state for the freshly-opened lead.
            var waBadge = document.getElementById('whatsappTabBadge');
            var waThread = document.getElementById('waChatThread');
            var waEmpty = document.getElementById('waChatEmpty');
            var waSub = document.getElementById('waChatHeadSub');
            if (waBadge) waBadge.style.display = 'none';
            if (waThread) waThread.innerHTML = '';
            if (waSub) waSub.textContent = '';
            if (waEmpty) waEmpty.style.display = leadId ? 'none' : 'flex';
            if (window.resetWhatsappPaging) window.resetWhatsappPaging();
            if (window.resetWhatsappComposer) window.resetWhatsappComposer();

            // Messenger (SMS) tab: forget the previous lead's unread badge, then ask for this lead's.
            var smsBadge = document.getElementById('smsTabBadge');
            if (smsBadge) smsBadge.style.display = 'none';
            if (leadId && window.SetuSmsLead) window.SetuSmsLead.refreshBadge(leadId);

            // Recompute tab scroll-arrow visibility once the pane is laid out.
            if (window.updateLeadTabArrows) {
                setTimeout(window.updateLeadTabArrows, 120);
            }

            // Always load activity feed when opening a lead
            if (leadId) {
                loadActivityFeed(leadId);
                loadFollowupFeed(leadId);
                loadLeadOrders(leadId);
                loadLeadReminders(leadId);
                if (window.resetReportsFilter) window.resetReportsFilter();
                loadLeadReports(leadId);
                loadLeadWhatsappMessages(leadId);
            }

            // Ensure Select2 is initialized BEFORE AJAX populates fields
            setupSelect2();

            // If editing existing lead, load its data
            if (leadId) {
                jQuery.ajax({
                    url: '{{ url('leads') }}/' + leadId,
                    type: 'GET',
                    success: function(res) {
                        if (res.success && res.lead) {
                            var lead = res.lead;
                            if (titleInput) {
                                titleInput.value = lead.title;
                                checkTitlePlaceholder();
                            }

                            window._currentLeadShareLink = lead.share_link || null;
                            if (copyLinkBtn) {
                                copyLinkBtn.style.display = 'inline-flex';
                                // The button narrows the tab row; re-check the scroll arrows.
                                if (window.updateLeadTabArrows) window.updateLeadTabArrows();
                            }
                            var valueInput = document.getElementById('leadValueInput');
                            if (valueInput) valueInput.value = lead.value || 0;

                            var userSelect = document.getElementById('leadUserSelect');
                            var assigneeNameSpan = document.getElementById('leadAssigneeName');
                            if (assigneeNameSpan) {
                                // Non-admin view: show name as text and store id in hidden input
                                userSelect.value = lead.assigned_to || '';
                                assigneeNameSpan.textContent = (lead.assignee && lead.assignee
                                    .name) ? lead.assignee.name : '';
                            } else {
                                // Admin view: use select2
                                jQuery('#leadUserSelect').val(lead.assigned_to).trigger('change');
                            }
                            if (window.syncLeadPipelinePicker) {
                                window.syncLeadPipelinePicker(lead.pipeline_id, lead.stage_id);
                            } else {
                                jQuery('#leadStageSelect').val(lead.stage_id).trigger('change');
                            }
                            jQuery('#leadPipelineRow').removeClass('lx-pipeline-changed');
                            renderLeadAi(lead.ai_enabled === undefined || lead.ai_enabled === null ? true : !!lead.ai_enabled, true);

                            if (lead.tags && lead.tags.length) {
                                var tagNames = lead.tags.map(function(t) {
                                    return t.name;
                                });
                                jQuery('#leadTagsInput').val(tagNames).trigger('change');
                            }

                            if (window.renderWebsiteActivity) {
                                window.renderWebsiteActivity(lead.website_activity);
                            }

                            if (lead.contact) {
                                var c = lead.contact;
                                window._currentContactId = c.id || null;
                                var contactName = document.getElementById('leadContactName');
                                if (contactName) contactName.value = c.name || '';

                                var contactSub = document.getElementById('contactSubSection');
                                if (contactSub) contactSub.classList.add('is-open');

                                if (c.phones && c.phones.length) {
                                    var firstPhone = document.querySelector(
                                        'input[name="phones[]"]');
                                    if (firstPhone) firstPhone.value = c.phones[0].phone;
                                    for (var i = 1; i < c.phones.length; i++) {
                                        addRow('phoneRows', 'Phone', 'phones[]');
                                        var allPhones = document.querySelectorAll(
                                            'input[name="phones[]"]');
                                        allPhones[allPhones.length - 1].value = c.phones[i].phone;
                                    }
                                }

                                if (c.emails && c.emails.length) {
                                    var firstEmail = document.querySelector(
                                        'input[name="emails[]"]');
                                    if (firstEmail) firstEmail.value = c.emails[0].email;
                                    for (var i = 1; i < c.emails.length; i++) {
                                        addRow('emailRows', 'Email', 'emails[]');
                                        var allEmails = document.querySelectorAll(
                                            'input[name="emails[]"]');
                                        allEmails[allEmails.length - 1].value = c.emails[i].email;
                                    }
                                }

                                if (c.companies && c.companies.length) {
                                    var comp = c.companies[0];
                                    var companySub = document.getElementById('companySubSection');
                                    if (companySub) companySub.classList.add('is-open');

                                    var companyNameInput = document.getElementById(
                                        'leadCompanyName');
                                    if (companyNameInput) companyNameInput.value = comp.name || '';

                                    if (document.getElementById('leadPosition')) document
                                        .getElementById('leadPosition').value = comp.pivot ? comp
                                        .pivot.position : (comp.position || '');
                                    if (document.getElementById('leadCompanyWebsite')) document
                                        .getElementById('leadCompanyWebsite').value = comp
                                        .website || '';
                                    if (document.getElementById('leadCompanyAddress')) document
                                        .getElementById('leadCompanyAddress').value = comp
                                        .address || '';
                                    if (document.getElementById('leadCompanyCity')) document
                                        .getElementById('leadCompanyCity').value = comp.city || '';
                                    if (document.getElementById('leadCompanyState')) document
                                        .getElementById('leadCompanyState').value = comp.state ||
                                        '';
                                    if (document.getElementById('leadCompanyCountry')) document
                                        .getElementById('leadCompanyCountry').value = comp
                                        .country || 'India';
                                    if (document.getElementById('leadCompanyZip')) document
                                        .getElementById('leadCompanyZip').value = comp.zip_code ||
                                        '';
                                    if (document.getElementById('leadCompanyGst')) document
                                        .getElementById('leadCompanyGst').value = comp.gst_no || '';

                                    if (comp.phones && comp.phones.length) {
                                        var firstCPhone = document.querySelector(
                                            'input[name="company_phones[]"]');
                                        if (firstCPhone) firstCPhone.value = comp.phones[0].phone;
                                        for (var i = 1; i < comp.phones.length; i++) {
                                            addRow('companyPhoneRows', 'Comp. Phone',
                                                'company_phones[]');
                                            var allCP = document.querySelectorAll(
                                                'input[name="company_phones[]"]');
                                            allCP[allCP.length - 1].value = comp.phones[i].phone;
                                        }
                                    }

                                    if (comp.emails && comp.emails.length) {
                                        var firstCEmail = document.querySelector(
                                            'input[name="company_emails[]"]');
                                        if (firstCEmail) firstCEmail.value = comp.emails[0].email;
                                        for (var i = 1; i < comp.emails.length; i++) {
                                            addRow('companyEmailRows', 'Comp. Email',
                                                'company_emails[]');
                                            var allCE = document.querySelectorAll(
                                                'input[name="company_emails[]"]');
                                            allCE[allCE.length - 1].value = comp.emails[i].email;
                                        }
                                    }
                                }

                                // Additional Contact Fields
                                if (document.getElementById('leadContactPan')) document
                                    .getElementById('leadContactPan').value = c.pan_no || '';
                                if (document.getElementById('leadContactAdhaar')) document
                                    .getElementById('leadContactAdhaar').value = c.adhaar_no || '';
                                if (document.getElementById('leadContactAddress')) {
                                    var addrEl = document.getElementById('leadContactAddress');
                                    addrEl.value = c.address || '';
                                    addrEl.style.height = 'auto';
                                    addrEl.style.height = addrEl.scrollHeight + 'px';
                                }
                                // City Select2
                                var cCity = c.city || '';
                                var $lcCity = jQuery('#leadContactCity');
                                $lcCity.empty();
                                if (cCity) { $lcCity.append(new Option(cCity, cCity, true, true)); }
                                $lcCity.trigger('change');

                                if (document.getElementById('leadContactTaluka')) document
                                    .getElementById('leadContactTaluka').value = c.taluka || '';
                                if (document.getElementById('leadContactDistrict')) document
                                    .getElementById('leadContactDistrict').value = c.district || '';

                                // Country + State Select2
                                var cCountry = c.country || 'India';
                                var cState   = c.state || '';
                                jQuery('#leadContactCountry').val(cCountry);
                                jQuery('#leadContactState').val(cState);
                                if (typeof window.leadLoadCountries === 'function') {
                                    window.leadLoadCountries(cCountry, function() {
                                        var cId = jQuery('#leadContactCountrySelect').val();
                                        if (cId && cState) { window.leadLoadStates(cId, cState, cCity); }
                                        else if (cId && cCity) { window.leadLoadStates(cId, null, cCity); }
                                    });
                                }
                                if (document.getElementById('leadContactZip')) document
                                    .getElementById('leadContactZip').value = c.zip_code || '';
                                if (document.getElementById('leadContactDestination')) document
                                    .getElementById('leadContactDestination').value = c
                                    .destination || '';

                                if (c.source_id) jQuery('#leadContactSource').val(c.source_id)
                                    .trigger('change');
                                if (c.contact_type_id) jQuery('#leadContactType').val(c
                                    .contact_type_id).trigger('change');
                                if (c.transport_id) jQuery('#leadContactTransport').val(c
                                    .transport_id).trigger('change');
                                if (c.branding_ids && c.branding_ids.length) jQuery('#leadContactBranding').val(c.branding_ids).trigger('change');
                            }
                        }
                    }
                });
            }

            // Show panel view, hide active view (kanban or list)
            var kanban = document.getElementById('kanbanView');
            var listV = document.getElementById('listView');
            var detail = document.getElementById('leadDetailView');
            if (kanban) kanban.style.display = 'none';
            if (listV) listV.style.display = 'none';
            if (detail) detail.style.display = 'block';

            // Hide page breadcrumb bar
            document.body.classList.add('lead-panel-open');

            // Re-trigger animation
            var $left = document.getElementById('leadLeftPane');
            var $right = document.getElementById('leadRightPane');

            $left.classList.remove('is-open');
            $right.classList.remove('is-open');
            void $left.offsetWidth; // force reflow
            $left.classList.add('is-open');
            $right.classList.add('is-open');

            // Ensure Select2 is ready
            setupSelect2();
        };

        /*  Close Panel  */
        window.closeLeadPanel = function() {
            console.log('[LeadPanel] Closing...');
            var $left = document.getElementById('leadLeftPane');
            var $right = document.getElementById('leadRightPane');
            var header = document.getElementById('leadPaneHeader');
            if (header) header.classList.remove('is-tags-focused');

            var url = new URL(window.location);
            url.searchParams.delete('lead_id');
            window.history.pushState({}, '', url);

            if ($left) {
                $left.style.transition = 'transform 0.3s ease, opacity 0.3s ease';
                $left.style.transform = 'translateX(100%)';
                $left.style.opacity = '0';
            }
            if ($right) {
                $right.style.transition = 'opacity 0.3s ease';
                $right.style.opacity = '0';
            }

            setTimeout(function() {
                console.log('[LeadPanel] Delay finished, hiding elements.');
                if ($left) {
                    $left.style.transition = $left.style.transform = $left.style.opacity = '';
                    $left.classList.remove('is-open');
                }
                if ($right) {
                    $right.style.transition = $right.style.opacity = '';
                    $right.classList.remove('is-open');
                }

                var detail = document.getElementById('leadDetailView');
                var kanban = document.getElementById('kanbanView');
                var listV = document.getElementById('listView');
                if (detail) {
                    detail.style.display = 'none';
                    console.log('[LeadPanel] detailView hidden.');
                }

                var savedMode = 'pipeline';
                try {
                    savedMode = localStorage.getItem('pipeline_view_mode') || 'pipeline';
                } catch (e) {}

                console.log('[LeadPanel] Restoring view mode:', savedMode);
                if (savedMode === 'list') {
                    if (listV) listV.style.display = 'flex';
                    if (kanban) kanban.style.display = 'none';
                } else {
                    if (kanban) kanban.style.display = 'flex';
                    if (listV) listV.style.display = 'none';
                }

                // Restore page breadcrumb bar
                document.body.classList.remove('lead-panel-open');
            }, 300);
        };

        /*  UI Helpers  */
        window.toggleSubSection = function(id) {
            var el = document.getElementById(id);
            if (el) el.classList.toggle('is-open');
        };

        window.addRow = function(containerId, label, inputName) {
            var container = document.getElementById(containerId);
            if (!container) return;

            var newRow = document.createElement('div');
            newRow.className = 'lf-row';
            newRow.innerHTML = `
            <span class="lf-label">${label}</span>
            <div class="lf-value">
                <div class="lf-multi-row">
                    <input type="text" name="${inputName || ''}" placeholder="Enter ${label.toLowerCase()}">
                    <i class="fi fi-rr-trash btn-row-remove" onclick="this.closest('.lf-row').remove()"></i>
                </div>
            </div>
        `;
            container.appendChild(newRow);
        };

        window._currentLeadId = null;
        window._currentPipelineId = null;
        window._currentContactId = null;

        /* ── Pipeline transfer ───────────────────────────────────────────
           The Pipeline picker defaults to the lead's own pipeline. Picking
           another one refills the Stage picker with that pipeline's stages and
           pops it open; Save then moves the lead (pipeline + stage together). */
        /* ── Per-lead AI switch ─────────────────────────────────────────── */
        function renderLeadAi(on, visible) {
            var b = document.getElementById('leadAiToggle');
            if (!b) return;
            b.style.display = visible ? '' : 'none';
            b.classList.toggle('is-on', !!on);
            b.setAttribute('aria-checked', on ? 'true' : 'false');
            b.title = on ? 'AI is ON for this lead — click to switch it off'
                         : 'AI is OFF for this lead: read-only. AI can read and summarise it and update the CRM, but writes no customer messages and sends no replies. Click to switch it on.';
            var label = b.querySelector('.lead-ai-label');
            if (label) label.textContent = on ? 'AI' : 'AI off · read-only';
        }
        window.renderLeadAi = renderLeadAi;

        window.toggleLeadAi = function() {
            var b = document.getElementById('leadAiToggle');
            var leadId = window._currentLeadId;
            if (!b || !leadId || b.disabled) return;
            var next = !b.classList.contains('is-on');
            b.disabled = true;
            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/ai',
                type: 'PATCH',
                data: { _token: '{{ csrf_token() }}', enabled: next ? 1 : 0 },
                success: function(res) {
                    renderLeadAi(res.ai_enabled, true);
                    if (typeof Swal !== 'undefined') Swal.fire({ icon: 'success', title: res.message, timer: 1200, showConfirmButton: false });
                    if (typeof loadActivityFeed === 'function') loadActivityFeed(leadId);
                },
                error: function(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not change the AI switch.';
                    if (typeof Swal !== 'undefined') Swal.fire({ icon: 'error', title: msg }); else alert(msg);
                },
                complete: function() { b.disabled = false; }
            });
        };

        window._transferPipelines = @json($transferPipelines ?? []);
        window._currentLeadPipelineId = null;

        function fillStageOptions(pipelineId, selectedStageId) {
            var sel = jQuery('#leadStageSelect');
            if (!sel.length) return;
            var p = (window._transferPipelines || []).find(function(x) { return String(x.id) === String(pipelineId); });
            if (!p) return;   // unknown pipeline: keep whatever is rendered
            sel.empty();
            p.stages.forEach(function(st) { sel.append(new Option(st.name, st.id, false, false)); });
            sel.val(selectedStageId && p.stages.some(function(st) { return String(st.id) === String(selectedStageId); })
                ? String(selectedStageId) : (p.stages[0] ? String(p.stages[0].id) : null)).trigger('change');
        }
        window.fillStageOptions = fillStageOptions;

        // Called when a lead is shown: picker back to the lead's pipeline.
        window.syncLeadPipelinePicker = function(pipelineId, stageId) {
            window._currentLeadPipelineId = pipelineId ? String(pipelineId) : null;
            var pSel = jQuery('#leadPipelineSelect');
            if (pSel.length && pipelineId) {
                if (!pSel.find('option[value="' + pipelineId + '"]').length) {
                    // e.g. a pipeline the user can see the lead in but not pick
                    pSel.append(new Option('Current pipeline', pipelineId, false, false));
                }
                pSel.data('lxSilent', true).val(String(pipelineId)).trigger('change');
                pSel.data('lxSilent', false);
            }
            fillStageOptions(pipelineId, stageId);
        };

        // This script runs before jQuery is loaded (it sits in the page body),
        // so the handler is bound once the document is ready.
        document.addEventListener('DOMContentLoaded', function() {
        jQuery(document).on('change', '#leadPipelineSelect', function() {
            var sel = jQuery(this);
            if (sel.data('lxSilent')) return;
            var pid = sel.val();
            var same = String(pid) === String(window._currentLeadPipelineId);
            fillStageOptions(pid, null);
            jQuery('#leadPipelineRow').toggleClass('lx-pipeline-changed', !same);
            if (!same) {
                // Pop the stage picker so the user chooses where in the new pipeline it lands.
                setTimeout(function() {
                    var st = jQuery('#leadStageSelect');
                    if (st.data('select2')) st.select2('open'); else st.trigger('focus');
                }, 50);
            }
        });
        });

        window.saveLead = function() {
            var title = document.getElementById('leadTitleInput').value;
            var stageId = jQuery('#leadStageSelect').val();
            var assignedTo = jQuery('#leadUserSelect').val();
            var valueEl = document.getElementById('leadValueInput');
            var value = valueEl ? valueEl.value : 0;
            var contactName = document.getElementById('leadContactName') ? document.getElementById(
                'leadContactName').value : '';
            var tags = jQuery('#leadTagsInput').val() || [];

            var phones = [];
            document.querySelectorAll('input[name="phones[]"]').forEach(function(el) {
                if (el.value.trim()) phones.push(el.value.trim());
            });

            var emails = [];
            document.querySelectorAll('input[name="emails[]"]').forEach(function(el) {
                if (el.value.trim()) emails.push(el.value.trim());
            });

            var companyName = document.getElementById('leadCompanyName') ? document.getElementById(
                'leadCompanyName').value : '';
            var companyAddress = document.querySelector('input[name="company_address"]') ? document
                .querySelector('input[name="company_address"]').value : '';
            var position = document.querySelector('input[name="position"]') ? document.querySelector(
                'input[name="position"]').value : '';

            var companyPhones = [];
            document.querySelectorAll('input[name="company_phones[]"]').forEach(function(el) {
                if (el.value.trim()) companyPhones.push(el.value.trim());
            });

            var companyEmails = [];
            document.querySelectorAll('input[name="company_emails[]"]').forEach(function(el) {
                if (el.value.trim()) companyEmails.push(el.value.trim());
            });

            // New Fields
            var panNo = document.getElementById('leadContactPan') ? document.getElementById('leadContactPan')
                .value : '';
            var adhaarNo = document.getElementById('leadContactAdhaar') ? document.getElementById(
                'leadContactAdhaar').value : '';
            var sourceId = jQuery('#leadContactSource').val();
            var contactTypeId = jQuery('#leadContactType').val();
            var contactAddress = document.getElementById('leadContactAddress') ? document.getElementById(
                'leadContactAddress').value : '';
            var contactCity    = jQuery('#leadContactCity').val() || '';
            var contactTaluka = document.getElementById('leadContactTaluka') ? document.getElementById(
                'leadContactTaluka').value : '';
            var contactDistrict = document.getElementById('leadContactDistrict') ? document.getElementById(
                'leadContactDistrict').value : '';
            var contactState   = jQuery('#leadContactState').val() || '';
            var contactCountry = jQuery('#leadContactCountry').val() || '';
            var contactZip = document.getElementById('leadContactZip') ? document.getElementById(
                'leadContactZip').value : '';
            var transportId = jQuery('#leadContactTransport').val();
            var brandingIds = jQuery('#leadContactBranding').val() || [];
            var contactDestination = document.getElementById('leadContactDestination') ? document
                .getElementById('leadContactDestination').value : '';

            var companyWebsite = document.getElementById('leadCompanyWebsite') ? document.getElementById(
                'leadCompanyWebsite').value : '';
            var companyCity = document.getElementById('leadCompanyCity') ? document.getElementById(
                'leadCompanyCity').value : '';
            var companyState = document.getElementById('leadCompanyState') ? document.getElementById(
                'leadCompanyState').value : '';
            var companyCountry = document.getElementById('leadCompanyCountry') ? document.getElementById(
                'leadCompanyCountry').value : '';
            var companyZip = document.getElementById('leadCompanyZip') ? document.getElementById(
                'leadCompanyZip').value : '';
            var companyGst = document.getElementById('leadCompanyGst') ? document.getElementById(
                'leadCompanyGst').value : '';

            var data = {
                _token: '{{ csrf_token() }}',
                title: title,
                // A new lead goes into the pipeline picked (default: this page's).
                pipeline_id: window._currentLeadId ? window._currentPipelineId : (jQuery('#leadPipelineSelect').val() || window._currentPipelineId),
                stage_id: stageId,
                // Pipeline picker: a different pipeline than the lead's moves it there.
                transfer_pipeline_id: jQuery('#leadPipelineSelect').val() || '',
                assigned_to: assignedTo,
                value: value,
                contact_name: contactName,
                phones: phones,
                emails: emails,
                company_name: companyName,
                company_address: companyAddress,
                company_phones: companyPhones,
                company_emails: companyEmails,
                position: position,
                tags: tags,

                // New Contact Info
                pan_no: panNo,
                adhaar_no: adhaarNo,
                source_id: sourceId,
                contact_type_id: contactTypeId,
                contact_address: contactAddress,
                city: contactCity,
                taluka: contactTaluka,
                district: contactDistrict,
                state: contactState,
                country: contactCountry,
                zip_code: contactZip,
                transport_id: transportId,
                branding_ids: brandingIds,
                destination: contactDestination,

                // New Company Info
                company_website: companyWebsite,
                company_city: companyCity,
                company_state: companyState,
                company_country: companyCountry,
                company_zip_code: companyZip,
                company_gst: companyGst,
            };

            var url, method;
            if (window._currentLeadId) {
                url = '{{ url('leads') }}/' + window._currentLeadId;
                method = 'PUT';
            } else {
                url = '{{ route('admin.leads.store') }}';
                method = 'POST';
            }

            jQuery.ajax({
                url: url,
                type: method,
                data: data,
                success: function(res) {
                    if (res.success) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'success',
                                title: res.message,
                                text: res.contact_matched ? 'Linked to existing contact' :
                                    '',
                                timer: 1500,
                                showConfirmButton: false
                            });
                        }
                        // On the pipeline page a save sends the user back to the board / list (no lead
                        // panel open) and the page highlights the lead just saved. Elsewhere this panel
                        // is embedded (the Data Source page): reload that page as before.
                        var savedId = res.lead && res.lead.id ? res.lead.id : null;
                        var backTo = null;
                        if (savedId && window._currentPipelineId && /\/pipelines\/?$/.test(window.location.pathname)) {
                            // A lead moved to another pipeline from the picker is shown where it now lives.
                            var picked = jQuery('#leadPipelineSelect').val();
                            var movedTo = window._currentLeadId && window._currentLeadPipelineId && picked && String(picked) !== String(window._currentLeadPipelineId)
                                ? picked : null;
                            backTo = '{{ url('pipelines') }}?pipeline_id=' + encodeURIComponent(movedTo || window._currentPipelineId) +
                                '&highlight_lead=' + encodeURIComponent(savedId);
                        }
                        setTimeout(function() {
                            if (backTo) window.location.href = backTo;
                            else window.location.reload();
                        }, 1600);
                    }
                },
                error: function(xhr) {
                    var errMsg = 'Error saving lead';
                    if (xhr.responseJSON) {
                        if (xhr.responseJSON.errors) {
                            var errors = xhr.responseJSON.errors;
                            errMsg = Object.values(errors).flat().join('\n');
                        } else if (xhr.responseJSON.message) {
                            errMsg = xhr.responseJSON.message;
                        }
                    }
                    var dupUrl = xhr.responseJSON && xhr.responseJSON.duplicate_lead_url;
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: dupUrl ? 'warning' : 'error',
                            title: dupUrl ? 'Lead already exists' : 'Error',
                            text: errMsg,
                            showCancelButton: !!dupUrl,
                            confirmButtonText: dupUrl ? 'Open existing lead' : 'OK',
                            cancelButtonText: 'Close'
                        }).then(function(r) {
                            if (dupUrl && r.isConfirmed) window.location.href = dupUrl;
                        });
                    } else {
                        alert(errMsg);
                    }
                }
            });
        };

        /*  Activity Feed  */
        var ACTION_BADGE_CLASS = {
            'created': 'badge-created',
            'contact_linked': 'badge-stage',
            'contact_updated': 'badge-stage',
            'stage_changed': 'badge-stage',
            'status_changed': 'badge-status',
            'value_changed': 'badge-value',
            'title_changed': 'badge-created',
            'note_added': 'badge-note',
            'chat_added': 'badge-chat',
            'task_added': 'badge-task',
            'reassigned': 'badge-created',
            'reassigned_bulk': 'badge-created',
            'call_answered': 'badge-call-answered',
            'call_missed': 'badge-call-missed',
            'incoming_missed': 'badge-call-missed',
            /* Something the shopper did on the website that did not move the
               lead — a further product, a second cart add. */
            'website_activity': 'badge-chat',
            /* The same person came in again through a Data Source webhook /
               Google Sheet; logged here instead of a duplicate card. */
            'datasource_submission': 'badge-chat',
        };

        function formatLogTime(fullDate) {
            if (!fullDate) return '';
            var d = new Date(fullDate);
            if (isNaN(d)) return fullDate;
            var h = d.getHours(),
                m = d.getMinutes();
            var ampm = h >= 12 ? 'PM' : 'AM';
            h = h % 12 || 12;
            return h + ':' + (m < 10 ? '0' + m : m) + ampm;
        }

        function formatLogDate(fullDate) {
            if (!fullDate) return '';
            var d = new Date(fullDate);
            if (isNaN(d)) return fullDate;
            var today = new Date();
            var yesterday = new Date();
            yesterday.setDate(yesterday.getDate() - 1);
            if (d.toDateString() === today.toDateString()) return 'Today';
            if (d.toDateString() === yesterday.toDateString()) return 'Yesterday';
            return d.toLocaleDateString('en-IN', {
                day: 'numeric',
                month: 'short',
                year: 'numeric'
            });
        }

        function buildLogLine(log) {
            var badgeClass = ACTION_BADGE_CLASS[log.action] || 'badge-created';
            var meta = log.meta || {};
            var dateLabel = formatLogDate(log.created_at_full);
            var timeLabel = formatLogTime(log.created_at_full);
            var fullTimePrefix = dateLabel + ' ' + timeLabel;

            if (log.action === 'reminder_added') {
                var remindAt = (meta && meta.remind_at) ? meta.remind_at : null;
                var remindLabel = '';
                if (remindAt) {
                    var rd = new Date(remindAt);
                    remindLabel = rd.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) + ' ' + rd.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
                }
                return '<div class="activity-note-card" data-log-id="' + log.id + '" style="border-color:var(--bs-primary);">' +
                    '<div class="activity-note-card-icon" style="color:var(--bs-primary);border-color:var(--bs-primary);"><i class="fi fi-rr-bell"></i></div>' +
                    '<div class="activity-note-card-body">' +
                    '<div class="activity-note-card-meta">' + escapeHtml(fullTimePrefix) + ' ' + escapeHtml(log.user) + '</div>' +
                    (remindLabel ? '<div style="font-size:0.78rem;font-weight:600;color:var(--bs-primary);margin-bottom:3px;"><i class="fi fi-rr-calendar" style="margin-right:4px;"></i>' + escapeHtml(remindLabel) + '</div>' : '') +
                    (log.description ? '<div class="activity-note-card-text">' + escapeHtml(log.description) + '</div>' : '') +
                    '<div class="activity-note-card-actions">' +
                    '<span class="activity-action-btn" onclick="deleteLog(' + log.id + ')">Delete</span>' +
                    '</div>' +
                    '</div>' +
                    '<span class="activity-note-card-author">' + escapeHtml(log.user) + '</span>' +
                    '</div>';
            }

            /* Standalone report — same outcome a completed followup produces,
               logged directly against the lead. */
            if (log.action === 'report_added') {
                var isWa = meta && meta.channel === 'whatsapp';
                var accent = isWa ? '#128c7e' : '#5955d1';
                var channelIcon = isWa ? 'fa-brands fa-whatsapp' : 'fi fi-rr-phone-call';
                var channelLabel = isWa ? 'WhatsApp' : 'Call';

                var reportedLabel = '';
                if (meta && meta.reported_at) {
                    var rpd = new Date(meta.reported_at);
                    if (!isNaN(rpd)) {
                        reportedLabel = formatLogDate(meta.reported_at) + ' ' + formatLogTime(meta.reported_at);
                    }
                }

                return '<div class="activity-note-card" data-log-id="' + log.id + '" style="border-color:' + accent + ';">' +
                    '<div class="activity-note-card-icon" style="color:' + accent + ';border-color:' + accent + ';"><i class="fi fi-rr-clipboard-list"></i></div>' +
                    '<div class="activity-note-card-body">' +
                    '<div class="activity-note-card-meta">' + escapeHtml(fullTimePrefix) + ' ' + escapeHtml(log.user) + '</div>' +
                    '<div class="report-card-chips">' +
                    '<span class="report-chip ' + (isWa ? 'report-chip-whatsapp' : 'report-chip-call') + '">' +
                    '<i class="' + channelIcon + '"></i> ' + channelLabel + ' Report</span>' +
                    ((meta && meta.outcome_type) ? '<span class="report-chip report-chip-outcome">' + escapeHtml(meta.outcome_type) + '</span>' : '') +
                    '</div>' +
                    (reportedLabel ? '<div style="font-size:0.75rem;font-weight:600;color:' + accent + ';margin-bottom:3px;"><i class="fi fi-rr-calendar" style="margin-right:4px;"></i>' + escapeHtml(reportedLabel) + '</div>' : '') +
                    (log.description ? '<div class="activity-note-card-text">' + escapeHtml(log.description) + '</div>' : '') +
                    '<div class="activity-note-card-actions">' +
                    '<span class="activity-action-btn" onclick="deleteLog(' + log.id + ')">Delete</span>' +
                    '</div>' +
                    '</div>' +
                    '<span class="activity-note-card-author">' + escapeHtml(log.user) + '</span>' +
                    '</div>';
            }

            if (log.action === 'note_added' || log.action === 'chat_added' || log.action === 'task_added') {
                var iconMap = {
                    note_added: 'fi-rr-document',
                    chat_added: 'fi-rr-comment',
                    task_added: 'fi-rr-check'
                };
                var iconClass = iconMap[log.action] || 'fi-rr-document';

                var fileHtml = '';
                if (meta && meta.file_url) {
                    var isImage = meta.file_mime && meta.file_mime.startsWith('image/');
                    var thumbHtml = isImage ?
                        '<img src="' + escapeHtml(meta.file_url) + '" alt="' + escapeHtml(meta.file_name || '') +
                        '">' :
                        '<i class="fi fi-rr-document" style="font-size:1.4rem;color:var(--bs-primary);"></i>';
                    fileHtml = '<a class="note-file-attachment" href="' + escapeHtml(meta.file_url) +
                        '" target="_blank" download="' + escapeHtml(meta.file_name || 'file') + '">' +
                        thumbHtml +
                        '<span class="note-file-attachment-info">' +
                        '<span class="note-file-attachment-name">' + escapeHtml(meta.file_name || 'Attachment') +
                        '</span>' +
                        '<span class="note-file-attachment-size">Click to download</span>' +
                        '</span></a>';
                }

                return '<div class="activity-note-card" data-log-id="' + log.id + '">' +
                    '<div class="activity-note-card-icon"><i class="fi ' + iconClass + '"></i></div>' +
                    '<div class="activity-note-card-body">' +
                    '<div class="activity-note-card-meta">' + escapeHtml(fullTimePrefix) + ' ' + escapeHtml(log
                        .user) + '</div>' +
                    '<div class="activity-note-card-display" id="logDisplay-' + log.id + '">' +
                    (meta && meta.file_url && !log.description || log.description === (meta && meta.file_name) ?
                        '' : '<div class="activity-note-card-text">' + escapeHtml(log.description) + '</div>') +
                    fileHtml +
                    '<div class="activity-note-card-actions">' +
                    '<span class="activity-action-btn" onclick="startEditLog(' + log.id + ')">Edit</span>' +
                    (log.action !== 'note_added' ? '<span class="activity-action-btn" onclick="deleteLog(' + log
                        .id + ')">Delete</span>' : '') +
                    '</div>' +
                    '</div>' +
                    '<div class="activity-note-edit-area" id="logEditArea-' + log.id + '">' +
                    '<textarea class="activity-edit-textarea" id="logTextarea-' + log.id + '">' + escapeHtml(log
                        .description) +
                    '</textarea>' +
                    '<div class="activity-edit-footer">' +
                    '<div class="activity-edit-btns">' +
                    '<button class="btn-activity-save" onclick="saveEditLog(' + log.id + ')">Save</button>' +
                    '<button class="btn-activity-cancel" onclick="cancelEditLog(' + log.id + ')">Cancel</button>' +
                    '</div>' +
                    '<div class="activity-edit-tools" onclick="document.getElementById(\'leadNoteFileInput\').click()">' +
                    '<i class="fi fi-rr-clip"></i> Attach file' +
                    '</div>' +
                    '</div>' +
                    '</div>' +
                    '</div>' +
                    '<span class="activity-note-card-author">' + escapeHtml(log.user) + '</span>' +
                    '</div>';
            }

            // ── Call Log Card ──────────────────────────────────────────────
            if (log.action === 'call_answered' || log.action === 'call_missed' || log.action === 'incoming_missed') {
                var meta = log.meta || {};
                var isAnswered     = log.action === 'call_answered';
                var isIncMissed    = log.action === 'incoming_missed';
                var direction      = ((meta.call_type || meta.direction || '')).toLowerCase();
                var isOutgoing     = direction === 'outgoing' || (direction !== 'incoming' && !isIncMissed);

                var cardClass      = isAnswered ? 'clc-answered' : (isIncMissed ? 'clc-inc-missed' : 'clc-missed');
                var dirLabel       = isOutgoing ? 'Outgoing' : 'Incoming';
                var dirArrow       = isOutgoing ? '↗' : '↙';
                var rawStatus      = (meta.call_status || '').toLowerCase();
                var statusText     = isAnswered ? 'Answered' : (rawStatus === 'busy' ? 'Busy' : 'No Answer');
                var statusClass    = isAnswered ? 'answered' : (rawStatus === 'busy' ? 'busy' : 'missed');

                var durHtml = '';
                if (isAnswered && meta.call_duration > 0) {
                    var totalSec = parseInt(meta.call_duration, 10);
                    var mm = Math.floor(totalSec / 60);
                    var ss = totalSec % 60;
                    var durStr = (mm > 0 ? mm + 'm ' : '') + ss + 's';
                    durHtml = '<span class="clc-duration"><i class="fi fi-rr-clock"></i> ' + durStr + '</span>';
                }

                var recHtml = '';
                var fromTelecaller = meta.source === 'telecaller';
                if (fromTelecaller && meta.audio_url) {
                    recHtml = '<audio class="clc-audio" controls preload="none" src="' + escapeHtml(meta.audio_url) + '"></audio>';
                }
                if (meta.recording_url) {
                    recHtml += '<a class="clc-recording" href="' + escapeHtml(meta.recording_url) + '" target="_blank" rel="noopener">' +
                        '<i class="fi fi-rr-play"></i> ' + (fromTelecaller ? 'Open recording page' : 'Play Recording') + '</a>';
                }
                var srcHtml = fromTelecaller
                    ? '<span class="clc-src' + (meta.call_source === 'whatsapp' ? ' wa' : '') + '">' + (meta.call_source === 'whatsapp' ? 'WhatsApp' : 'Phone') + '</span>'
                    : '';
                if (meta.answered_by === 'ai') {
                    // A night call: the phone answered with the recorded greeting (the caller's message is in the lead's notes).
                    srcHtml += '<span class="clc-src" style="background:#e0e7ff;color:#4338ca" title="' + escapeHtml(meta.night_ai_outcome || 'Answered by the Night AI greeting') + '">Night AI</span>';
                }
                var agentLabel = (log.user === 'System' && meta.agent_name) ? meta.agent_name : log.user;
                var tcHtml = fromTelecaller ? telecallerCallExtras(meta, log) : '';

                var callTimeLabel = formatLogTime(log.created_at_full);

                var reportHtml = '';
                if (log.call_report) {
                    var outcomeLabel = escapeHtml(log.call_report.outcome_type.replace(/_/g, ' ').replace(/\b\w/g, function(c){ return c.toUpperCase(); }));
                    reportHtml = '<div class="clc-report-area">' +
                        '<span class="clc-report-outcome"><i class="fi fi-rr-check"></i> ' + outcomeLabel + '</span>';
                    if (log.call_report.notes) {
                        reportHtml += '<div class="clc-report-note">' + escapeHtml(log.call_report.notes) + '</div>';
                    }
                    reportHtml += '</div>';
                } else {
                    reportHtml = '<div class="clc-report-area">' +
                        '<button class="clc-report-btn" onclick="toggleCallReportForm(' + log.id + ', this)">' +
                            '<i class="fi fi-rr-file-add"></i> Report' +
                        '</button>' +
                        '<div class="clc-report-form" id="clc-report-form-' + log.id + '">' +
                            '<select id="clc-outcome-' + log.id + '">' +
                                (function() {
                                    var opts = '<option value="">-- Select Outcome --</option>';
                                    if (_callOutcomeTypes && _callOutcomeTypes.length > 0) {
                                        _callOutcomeTypes.forEach(function(t) {
                                            opts += '<option value="' + escapeHtml(t.name) + '">' + escapeHtml(t.name) + '</option>';
                                        });
                                    } else {
                                        opts += '<option value="interested">Interested</option>' +
                                                '<option value="not_interested">Not Interested</option>' +
                                                '<option value="callback">Callback Requested</option>' +
                                                '<option value="wrong_number">Wrong Number</option>' +
                                                '<option value="no_response">No Response</option>' +
                                                '<option value="deal_closed">Deal Closed</option>';
                                    }
                                    return opts;
                                })() +
                            '</select>' +
                            '<textarea id="clc-notes-' + log.id + '" placeholder="Add notes (optional)..."></textarea>' +
                            '<div class="clc-report-form-actions">' +
                                '<button class="clc-report-submit" onclick="submitCallReport(' + log.id + ', ' + window._currentLeadId + ')">Submit</button>' +
                                '<button class="clc-report-cancel" onclick="toggleCallReportForm(' + log.id + ', null)">Cancel</button>' +
                            '</div>' +
                        '</div>' +
                    '</div>';
                }

                return '<div class="call-log-card ' + cardClass + (fromTelecaller ? ' clc-rich' : '') + '">' +
                    '<div class="clc-icon-wrap">' +
                        '<div class="clc-icon"><i class="fi fi-rr-phone-call"></i></div>' +
                        '<div class="clc-dir-dot">' + dirArrow + '</div>' +
                    '</div>' +
                    '<div class="clc-body">' +
                        '<div class="clc-row1">' +
                            '<span class="clc-type">' + dirLabel + ' Call</span>' +
                            '<span class="clc-status-pill ' + statusClass + '">' + statusText + '</span>' +
                            durHtml + srcHtml +
                        '</div>' +
                        '<div class="clc-row2">' +
                            '<span class="clc-agent"><i class="fi fi-rr-user"></i> ' + escapeHtml(agentLabel) + '</span>' +
                            '<span class="clc-time">' + escapeHtml(formatLogDate(log.created_at_full) + ' ' + callTimeLabel) + '</span>' +
                        '</div>' +
                        recHtml +
                        reportHtml +
                        tcHtml +
                    '</div>' +
                    '</div>';
            }

            var timeLabel = formatLogTime(log.created_at_full);
            var html = '<div class="activity-item">' +
                '<span class="activity-time">' + escapeHtml(timeLabel) + '</span> ' +
                '<span class="activity-user" style="min-width: 80px;">' + escapeHtml(log.user) + '</span> ';

            if (log.action === 'stage_changed') {
                var stageTo = escapeHtml(log.description).replace(/Stage changed to:\s*/i, '').split(' from')[0];
                html += '<span class="activity-text">Moved to:</span>' +
                    '<span class="activity-badge ' + badgeClass + '">' + stageTo + '</span>';
            } else if (log.action === 'status_changed') {
                var toStatus = meta.to ? escapeHtml(meta.to) : '';
                html += '<span class="activity-text">Status:</span>' +
                    '<span class="activity-badge ' + badgeClass + '">' + toStatus.toUpperCase() + '</span>';
            } else if (log.action === 'value_changed') {
                // html += '<span class="activity-text">Sale value set to</span>' +
                //     '<span class="activity-badge ' + badgeClass + '">' + escapeHtml(String(meta.to || '')) +
                //     '</span>';
            } else if (log.action === 'created') {
                html += '<span class="activity-badge ' + badgeClass + '">Lead created</span>';
            } else if (log.action === 'title_changed') {
                html += '<span class="activity-text">Title changed to</span>' +
                    '<span class="activity-badge ' + badgeClass + '">' + escapeHtml(log.description) + '</span>';
            } else if (log.action === 'contact_linked' || log.action === 'contact_updated') {
                html += '<span class="activity-text">Contact:</span>' +
                    '<span class="activity-badge ' + badgeClass + '">' + escapeHtml(log.description) + '</span>';
            } else if (log.action === 'reassigned' || log.action === 'reassigned_bulk') {
                html += '<span class="activity-text">Reassigned:</span>' +
                    '<span class="activity-badge ' + badgeClass + '">' + escapeHtml(log.description) + '</span>';
            } else if (log.action === 'datasource_submission') {
                html += '<span class="activity-text"><i class="fi fi-rr-database" style="margin-right:3px;"></i>Data Source:</span>' +
                    '<span class="activity-badge ' + badgeClass + '">' + escapeHtml(log.description) + '</span>';
            } else if (log.action === 'website_activity') {
                html += '<span class="activity-text"><i class="fi fi-rr-globe" style="margin-right:3px;"></i>Website:</span>' +
                    '<span class="activity-badge ' + badgeClass + '">' + escapeHtml(log.description) + '</span>';
            } else {
                html += '<span class="activity-badge ' + badgeClass + '">' + escapeHtml(log.description) +
                    '</span>';
            }

            html += '</div>';
            return html;
        }

        /* A Telecaller call's notes (when no report shows them), AI summary and transcript toggle. */
        function telecallerCallExtras(meta, log) {
            var html = '';
            var reportNotes = log.call_report && log.call_report.notes;
            if (meta.notes && meta.notes !== reportNotes) {
                html += '<div class="clc-call-note"><i class="fi fi-rr-comment-alt"></i> ' + escapeHtml(meta.notes) + '</div>';
            }
            var s = meta.summary;
            if (s && s.status === 'done') {
                html += '<div class="clc-ai"><div class="clc-ai-head"><i class="fi fi-rr-magic-wand"></i> AI call summary' +
                    (s.sentiment ? '<span class="clc-sent ' + escapeHtml(s.sentiment) + '">' + escapeHtml(s.sentiment) + '</span>' : '') + '</div>';
                if (s.overview) html += '<p>' + escapeHtml(s.overview) + '</p>';
                (s.sections || []).forEach(function(sec) {
                    if (!sec.items || !sec.items.length) return;
                    html += '<div class="clc-ai-sec"><b>' + escapeHtml(sec.label) + '</b><ul>' +
                        sec.items.map(function(i) { return '<li>' + escapeHtml(i) + '</li>'; }).join('') + '</ul></div>';
                });
                if (s.suggested_outcome && s.suggested_outcome.label) {
                    html += '<div class="clc-ai-sec"><b>Suggested result:</b> ' + escapeHtml(s.suggested_outcome.label) + '</div>';
                }
                html += '</div>';
            } else if (s && s.status_label && s.status !== 'skipped') {
                html += '<div class="clc-ai-pending"><i class="fi fi-rr-magic-wand"></i> AI summary: ' + escapeHtml(s.status_label) + '</div>';
            }
            if (meta.has_transcript && meta.telecaller_call_id) {
                html += '<button type="button" class="clc-tr-btn" onclick="toggleTelecallerTranscript(' + parseInt(meta.telecaller_call_id, 10) + ', this)">' +
                    '<i class="fi fi-rr-document"></i> Transcript</button><div class="clc-tr" id="clc-tr-' + parseInt(meta.telecaller_call_id, 10) + '"></div>';
            }
            return html;
        }

        window.toggleTelecallerTranscript = function(callId, btn) {
            var box = document.getElementById('clc-tr-' + callId);
            if (!box) return;
            if (box.dataset.loaded) { box.classList.toggle('open'); return; }
            box.textContent = 'Loading…';
            box.classList.add('open');
            fetch('{{ url('telecaller/calls') }}/' + callId + '/transcript', {headers: {'Accept': 'application/json'}})
                .then(function(r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function(d) { box.textContent = d.transcript || 'No transcript.'; box.dataset.loaded = '1'; })
                .catch(function() { box.textContent = 'Could not load the transcript.'; });
        };


        /* ── Extra tabs: Summary, Call Record, Ai Lead Card ─────────────────
           Each loads on demand from its own endpoint. The AI Lead Card is an
           ordinary lead note starting with "[AI LEAD CARD]" (written by the AI
           assistant through the MCP tools); it is hidden from the timeline and
           shown here instead, newest version only. */
        var AI_CARD_PREFIX = '[AI LEAD CARD]';
        function isAiLeadCardLog(l) {
            return l && l.action === 'note_added' && typeof l.description === 'string' &&
                (l.description.replace(/^\s+/, '').indexOf(AI_CARD_PREFIX) === 0 ||
                 l.description.replace(/^\s+/, '').indexOf('[LEAD SUMMARY]') === 0);
        }
        window.isAiLeadCardLog = isAiLeadCardLog;

        window.LeadExtraTabs = (function() {
            var loadedFor = {};   // tab -> lead id it was last rendered for
            var token = 0;

            var cfg = {
                summary:     { url: '/summary',      body: 'leadSummaryBody',     render: renderSummary },
                callrecords: { url: '/call-records', body: 'leadCallRecordsBody', render: renderCallRecords },
                aicard:      { url: '/ai-card',      body: 'leadAiCardBody',      render: renderAiCard }
            };

            function loading(el) {
                el.innerHTML = '<div class="lx-state"><span class="spinner-border spinner-border-sm text-primary"></span></div>';
            }
            function empty(icon, text) {
                return '<div class="lx-state"><i class="fi ' + icon + '"></i><p>' + escapeHtml(text) + '</p></div>';
            }
            function fmtDate(iso, withTime) {
                if (!iso) return '-';
                var d = new Date(iso);
                if (isNaN(d)) return '-';
                var s = d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
                if (withTime) s += ', ' + d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
                return s;
            }
            function title(s) { return String(s || '').replace(/_/g, ' ').replace(/\b\w/g, function(c) { return c.toUpperCase(); }); }

            function load(tab, force) {
                var c = cfg[tab];
                var leadId = window._currentLeadId;
                var el = document.getElementById(c && c.body);
                if (!c || !el) return;
                if (!leadId) { el.innerHTML = empty('fi-rr-info', 'Save the lead first.'); return; }
                if (!force && loadedFor[tab] === leadId) return;
                var my = ++token;
                loading(el);
                fetch('{{ url('leads') }}/' + leadId + c.url, { headers: { 'Accept': 'application/json' } })
                    .then(function(r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                    .then(function(res) {
                        if (my !== token || leadId !== window._currentLeadId) return;
                        loadedFor[tab] = leadId;
                        el.innerHTML = c.render(res);
                    })
                    .catch(function() { if (my === token) el.innerHTML = empty('fi-rr-exclamation', 'Could not load. Try refresh.'); });
            }

            /* ── Summary ── */
            function stat(label, value, sub) {
                return '<div class="lx-stat"><div class="lx-stat-v">' + escapeHtml(String(value)) + '</div>' +
                    '<div class="lx-stat-l">' + escapeHtml(label) + '</div>' + (sub ? '<div class="lx-stat-s">' + escapeHtml(sub) + '</div>' : '') + '</div>';
            }
            function row(label, value) {
                if (value === null || value === undefined || value === '' || (Array.isArray(value) && !value.length)) value = '-';
                if (Array.isArray(value)) value = value.join(', ');
                return '<div class="lx-row"><span class="lx-row-l">' + escapeHtml(label) + '</span><span class="lx-row-v">' + escapeHtml(String(value)) + '</span></div>';
            }
            function renderSummary(res) {
                var s = res.summary;
                if (!s) return empty('fi-rr-document', 'No summary available.');
                var h = '';
                sumCurrent = s.manual || null;
                var sub = document.getElementById('leadSummarySub');
                if (sub) sub.textContent = s.manual ? 'Updated ' + fmtDate(s.manual.updated_at, true) : '';
                if (s.manual) {
                    h += '<div class="lx-card"><div class="lx-card-t"><i class="fi fi-rr-document"></i> Summary' +
                        '<span style="margin-left:auto;display:flex;gap:.4rem;">' +
                        '<button type="button" class="lx-btn" onclick="LeadExtraTabs.sumEdit()"><i class="fi fi-rr-pencil"></i> Edit</button>' +
                        '<button type="button" class="lx-btn lx-btn-danger" onclick="LeadExtraTabs.sumDelete()"><i class="fi fi-rr-trash"></i> Delete</button></span></div>' +
                        '<p class="lx-p">' + escapeHtml(s.manual.text) + '</p></div>';
                } else {
                    h += empty('fi-rr-document', 'No summary for this lead yet. Write one to keep the key points in one place.') +
                        '<div style="text-align:center;"><button type="button" class="lx-btn lx-btn-primary" onclick="LeadExtraTabs.sumNew()"><i class="fi fi-rr-plus"></i> Create Summary</button></div>';
                }

                if (s.ai_judgement) {
                    h += '<div class="lx-card"><div class="lx-card-t"><i class="fi fi-rr-magic-wand"></i> AI judgement</div>';
                    Object.keys(s.ai_judgement).forEach(function(k) { h += row(k, s.ai_judgement[k]); });
                    h += '</div>';
                }

                if (s.calls.last_ai) {
                    h += '<div class="lx-card"><div class="lx-card-t"><i class="fi fi-rr-phone-call"></i> Last call — AI summary' +
                        (s.calls.last_ai.sentiment ? ' <span class="clc-sent ' + escapeHtml(s.calls.last_ai.sentiment) + '">' + escapeHtml(s.calls.last_ai.sentiment) + '</span>' : '') +
                        '</div><p class="lx-p">' + escapeHtml(s.calls.last_ai.overview) + '</p></div>';
                }
                if (s.sms && s.sms.last) {
                    h += '<div class="lx-card"><div class="lx-card-t"><i class="fi fi-rr-comment-sms"></i> Latest SMS · ' + escapeHtml(s.sms.last.direction === 'received' ? 'from the customer' : 'we sent (' + s.sms.last.by + ')') + ' · ' + escapeHtml(fmtDate(s.sms.last.at, true)) + '</div>' +
                        '<p class="lx-p">' + escapeHtml(s.sms.last.text) + '</p></div>';
                }
                if (s.notes.last) {
                    h += '<div class="lx-card"><div class="lx-card-t"><i class="fi fi-rr-comment-alt"></i> Latest note · ' + escapeHtml(fmtDate(s.notes.last.at, true)) + '</div>' +
                        '<p class="lx-p">' + escapeHtml(s.notes.last.text) + '</p></div>';
                }
                return h;
            }

            /* ── Call Record ── reuses the timeline's call card, transcript open. */
            function renderCallRecords(res) {
                var recs = res.records || [];
                var sub = document.getElementById('leadCallRecordsSub');
                if (sub) sub.textContent = res.counts ? (res.counts.total + ' calls · ' + res.counts.answered + ' answered · ' + res.counts.missed + ' missed') : '';
                var pro = [];
                (window.SetuTimelineSources || []).forEach(function(src) {
                    if (src.type === 'pro_call') src.items().forEach(function(it) { pro.push({ src: src, it: it }); });
                });
                if (!recs.length && !pro.length) return empty('fi-rr-phone-call', 'No call records for this lead yet.');

                var items = recs.map(function(r) { return { date: new Date(r.created_at_full), html: callRecordHtml(r) }; });
                pro.forEach(function(p) { items.push({ date: p.it.date, html: p.src.render(p.it.data) }); });
                items.sort(function(a, b) { return b.date - a.date; });

                var h = '', last = null;
                items.forEach(function(i) {
                    var lbl = formatLogDate(i.date);
                    if (lbl !== last) { h += '<div class="activity-date-group"><span class="activity-date-label">' + escapeHtml(lbl) + '</span></div>'; last = lbl; }
                    h += i.html;
                });
                return h;
            }
            function callRecordHtml(r) {
                var meta = r.meta || {};
                // The card shows the transcript itself, so drop the toggle button.
                var card = buildLogLine(Object.assign({}, r, { meta: Object.assign({}, meta, { has_transcript: false }) }));
                var extra = '';
                if (r.transcript) {
                    extra += '<details class="lx-transcript" open><summary><i class="fi fi-rr-document"></i> Transcript' +
                        (r.language ? ' <span class="lx-sub">(' + escapeHtml(r.language) + ')</span>' : '') + '</summary>' +
                        '<div class="lx-transcript-text">' + escapeHtml(r.transcript) + '</div></details>';
                }
                if (r.summary_text && !(meta.summary && meta.summary.status === 'done')) {
                    extra += '<div class="clc-ai"><div class="clc-ai-head"><i class="fi fi-rr-magic-wand"></i> AI call summary</div><p>' + escapeHtml(r.summary_text) + '</p></div>';
                }
                if (!meta.recording_url && !meta.audio_url) {
                    extra += '<div class="lx-muted"><i class="fi fi-rr-microphone-slash"></i> No recording received for this call.</div>';
                }
                return '<div class="lx-call">' + card + (extra ? '<div class="lx-call-extra">' + extra + '</div>' : '') + '</div>';
            }

            /* ── Ai Lead Card ── */
            function renderAiCard(res) {
                var c = res.card;
                var sub = document.getElementById('leadAiCardSub');
                aiCurrent = c || null;
                if (!c) {
                    if (sub) sub.textContent = '';
                    return empty('fi-rr-magic-wand', 'No AI Lead Card for this lead yet. It appears here when the AI assistant writes one, or you can write one yourself.') +
                        '<div style="text-align:center;"><button type="button" class="lx-btn lx-btn-primary" onclick="LeadExtraTabs.aiNew()"><i class="fi fi-rr-plus"></i> Create AI Lead Card</button></div>';
                }
                if (sub) sub.textContent = 'Updated ' + fmtDate(c.updated_at, true) + (c.versions > 1 ? ' · ' + c.versions + ' versions' : '');
                var p = c.parsed || {}, h = '';
                h += '<div class="lx-aic-actions"><div class="lx-aic-header">' + escapeHtml(p.header || '') + '</div>' +
                    '<button type="button" class="lx-btn" onclick="LeadExtraTabs.aiEdit()"><i class="fi fi-rr-pencil"></i> Edit</button>' +
                    '<button type="button" class="lx-btn lx-btn-danger" onclick="LeadExtraTabs.aiDelete()"><i class="fi fi-rr-trash"></i> Delete</button></div>';
                (p.sections || []).forEach(function(sec) {
                    h += '<div class="lx-card lx-aic-sec lx-aic-' + escapeHtml(sec.title.split(' ')[0].toLowerCase()) + '">' +
                        '<div class="lx-card-t">' + escapeHtml(title(sec.title.toLowerCase())) + '</div>';
                    var list = '';
                    sec.lines.forEach(function(ln) {
                        if (ln.type === 'item') { list += '<li>' + escapeHtml(ln.text) + '</li>'; return; }
                        if (list) { h += '<ul class="lx-aic-list">' + list + '</ul>'; list = ''; }
                        if (ln.type === 'sub') {
                            h += '<div class="lx-aic-sub">' + escapeHtml(ln.text) + '</div>';
                        } else if (ln.type === 'field') {
                            var v = ln.value;
                            var muted = !v || v === '-' || /^none$/i.test(v);
                            h += '<div class="lx-row"><span class="lx-row-l">' + escapeHtml(ln.label) + '</span>' +
                                '<span class="lx-row-v' + (muted ? ' lx-dim' : '') + '">' + escapeHtml(v || '-').replace(/ \| /g, ' · ') + '</span></div>';
                        } else {
                            h += '<div class="lx-p">' + escapeHtml(ln.text) + '</div>';
                        }
                    });
                    if (list) h += '<ul class="lx-aic-list">' + list + '</ul>';
                    h += '</div>';
                });
                h += '<details class="lx-raw"><summary>Raw card text</summary><pre>' + escapeHtml(c.text) + '</pre></details>';
                return h;
            }

            /* ── Ai Lead Card: create / edit / delete ── */
            var aiCurrent = null;   // the card being shown (null = none)
            var AI_CARD_TEMPLATE = AI_CARD_PREFIX + '\nFACTS\nStage: \nSource: \nProduct interest: \n\nCOMMUNICATION\n- \n\nJUDGEMENT\nWants: \nConcerns: \nNext step: \nTemperature: \nDiscussed: \n';

            function aiUrl(noteId) {
                return '{{ url('leads') }}/' + window._currentLeadId + '/ai-card' + (noteId ? '/' + noteId : '');
            }
            function aiRequest(method, noteId, text) {
                return fetch(aiUrl(noteId), {
                    method: method,
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: text === undefined ? undefined : JSON.stringify({ text: text })
                }).then(function(r) {
                    return r.json().catch(function() { return {}; }).then(function(j) {
                        if (!r.ok || j.success === false) throw new Error(j.message || (r.status === 403 ? 'You do not have permission to do that.' : 'Request failed (' + r.status + ').'));
                        return j;
                    });
                });
            }
            function aiOpenEditor(noteId, text) {
                var el = document.getElementById('leadAiCardBody');
                if (!el) return;
                el.innerHTML =
                    '<div class="lx-card">' +
                    '<div class="lx-card-t"><i class="fi fi-rr-pencil"></i> ' + (noteId ? 'Edit AI Lead Card' : 'New AI Lead Card') + '</div>' +
                    '<textarea class="lx-aic-editor" id="leadAiCardEditor" spellcheck="false"></textarea>' +
                    '<div class="lx-aic-hint" style="margin:.4rem 0 .6rem;">Section titles in CAPITALS (FACTS, COMMUNICATION, JUDGEMENT). Use <b>Label: value</b> for fields and <b>- text</b> for list items.</div>' +
                    '<div style="display:flex;gap:.4rem;">' +
                    '<button type="button" class="lx-btn lx-btn-primary" id="leadAiCardSave"><i class="fi fi-rr-disk"></i> Save</button>' +
                    '<button type="button" class="lx-btn" id="leadAiCardCancel">Cancel</button></div></div>';
                var ta = document.getElementById('leadAiCardEditor');
                ta.value = text;
                ta.focus();
                document.getElementById('leadAiCardCancel').onclick = function() { load('aicard', true); };
                document.getElementById('leadAiCardSave').onclick = function() {
                    var btn = this, val = ta.value.trim();
                    if (!val || val === AI_CARD_PREFIX) { ta.focus(); return; }
                    btn.disabled = true;
                    aiRequest(noteId ? 'PUT' : 'POST', noteId, val)
                        .then(function() { load('aicard', true); })
                        .catch(function(e) { btn.disabled = false; alert(e.message); });
                };
            }
            /* ── Summary: create / edit / delete (a "[LEAD SUMMARY]" note) ── */
            var sumCurrent = null;
            function sumUrl(noteId) {
                return '{{ url('leads') }}/' + window._currentLeadId + '/summary-note' + (noteId ? '/' + noteId : '');
            }
            function sumRequest(method, noteId, text) {
                return fetch(sumUrl(noteId), {
                    method: method,
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: text === undefined ? undefined : JSON.stringify({ text: text })
                }).then(function(r) {
                    return r.json().catch(function() { return {}; }).then(function(j) {
                        if (!r.ok || j.success === false) throw new Error(j.message || (r.status === 403 ? 'You do not have permission to do that.' : 'Request failed (' + r.status + ').'));
                        return j;
                    });
                });
            }
            function sumOpenEditor(noteId, text) {
                var el = document.getElementById('leadSummaryBody');
                if (!el) return;
                el.innerHTML =
                    '<div class="lx-card"><div class="lx-card-t"><i class="fi fi-rr-pencil"></i> ' + (noteId ? 'Edit Summary' : 'New Summary') + '</div>' +
                    '<textarea class="lx-aic-editor" id="leadSummaryEditor" style="min-height:220px;"></textarea>' +
                    '<div style="display:flex;gap:.4rem;margin-top:.6rem;">' +
                    '<button type="button" class="lx-btn lx-btn-primary" id="leadSummarySave"><i class="fi fi-rr-disk"></i> Save</button>' +
                    '<button type="button" class="lx-btn" id="leadSummaryCancel">Cancel</button></div></div>';
                var ta = document.getElementById('leadSummaryEditor');
                ta.value = text;
                ta.focus();
                document.getElementById('leadSummaryCancel').onclick = function() { load('summary', true); };
                document.getElementById('leadSummarySave').onclick = function() {
                    var btn = this, val = ta.value.trim();
                    if (!val) { ta.focus(); return; }
                    btn.disabled = true;
                    sumRequest(noteId ? 'PUT' : 'POST', noteId, val)
                        .then(function() { load('summary', true); })
                        .catch(function(e) { btn.disabled = false; alert(e.message); });
                };
            }
            function sumNew() { if (window._currentLeadId) sumOpenEditor(null, ''); }
            function sumEdit() { if (sumCurrent) sumOpenEditor(sumCurrent.id, sumCurrent.text); }
            function sumDelete() {
                if (!sumCurrent || !confirm('Delete this summary?')) return;
                sumRequest('DELETE', sumCurrent.id)
                    .then(function() { load('summary', true); })
                    .catch(function(e) { alert(e.message); });
            }

            function aiNew() {
                if (!window._currentLeadId) return;
                aiOpenEditor(null, AI_CARD_TEMPLATE);
            }
            function aiEdit() {
                if (aiCurrent) aiOpenEditor(aiCurrent.id, aiCurrent.text);
            }
            function aiDelete() {
                if (!aiCurrent) return;
                var older = aiCurrent.versions > 1;
                if (!confirm('Delete this AI Lead Card?' + (older ? ' The previous version will be shown instead.' : ''))) return;
                aiRequest('DELETE', aiCurrent.id)
                    .then(function() { load('aicard', true); })
                    .catch(function(e) { alert(e.message); });
            }

            /* Call Record badge — the timeline's logs already hold every call. */
            function onLogs(logs) {
                var badge = document.getElementById('callRecordsTabBadge');
                if (!badge) return;
                var n = (logs || []).filter(function(l) {
                    return l.action === 'call_answered' || l.action === 'call_missed' || l.action === 'incoming_missed';
                }).length;
                badge.textContent = n;
                badge.style.display = n ? '' : 'none';
                // A lead switch while one of these tabs is open: refresh it.
                ['summary', 'callrecords', 'aicard'].forEach(function(t) {
                    var tabEl = document.getElementById(cfg[t] && ({summary:'tabSummary',callrecords:'tabCallRecords',aicard:'tabAiCard'})[t]);
                    if (tabEl && tabEl.classList.contains('is-active') && loadedFor[t] !== window._currentLeadId) load(t, true);
                });
            }

            return { load: load, onLogs: onLogs, aiNew: aiNew, aiEdit: aiEdit, aiDelete: aiDelete, sumNew: sumNew, sumEdit: sumEdit, sumDelete: sumDelete };
        })();

        window.startEditLog = function(logId) {
            var display = document.getElementById('logDisplay-' + logId);
            var area = document.getElementById('logEditArea-' + logId);
            if (display) display.style.display = 'none';
            if (area) area.style.display = 'block';
        };

        window.cancelEditLog = function(logId) {
            var display = document.getElementById('logDisplay-' + logId);
            var area = document.getElementById('logEditArea-' + logId);
            if (display) display.style.display = 'block';
            if (area) area.style.display = 'none';
        };

        window.saveEditLog = function(logId) {
            var $textarea = jQuery('#logTextarea-' + logId);
            var text = $textarea.val();
            var leadId = window._currentLeadId;
            if (!leadId) return;
            if (!text.trim()) {
                $textarea.focus();
                return;
            }

            var $btn = jQuery('[onclick="saveEditLog(' + logId + ')"]');
            $btn.prop('disabled', true).text('Saving...');

            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/logs/' + logId,
                method: 'PUT',
                data: {
                    content: text,
                    _token: '{{ csrf_token() }}'
                },
                success: function(res) {
                    if (res.success) {
                        refreshUnifiedTimelineFeeds();
                    } else {
                        alert(res.message || 'Error saving changes');
                        $btn.prop('disabled', false).text('Save');
                    }
                },
                error: function(xhr) {
                    var msg = 'Error saving changes';
                    if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON
                    .message;
                    alert(msg);
                    $btn.prop('disabled', false).text('Save');
                }
            });
        };

        window.deleteLog = function(logId) {
            Swal.fire({
                title: 'Delete this entry?',
                text: 'This action cannot be undone.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, delete it!'
            }).then(function(result) {
                if (!result.isConfirmed) return;
                var leadId = window._currentLeadId;
                if (!leadId) return;
                jQuery.ajax({
                    url: '{{ url('leads') }}/' + leadId + '/logs/' + logId,
                    method: 'DELETE',
                    data: { _token: '{{ csrf_token() }}' },
                    success: function(res) {
                        if (res.success) {
                            Swal.fire({ icon: 'success', title: 'Deleted!', timer: 1200, showConfirmButton: false });
                            refreshUnifiedTimelineFeeds();
                            loadLeadReminders(window._currentLeadId);
                        } else {
                            Swal.fire({ icon: 'error', title: 'Error', text: res.message || 'Error deleting item' });
                        }
                    },
                    error: function(xhr) {
                        var msg = 'Error deleting item';
                        if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                        Swal.fire({ icon: 'error', title: 'Error', text: msg });
                    }
                });
            });
        };

        function renderActivityFeed(logs) {
            // This function is kept for backward compatibility if called elsewhere,
            // but the primary rendering is now in renderUnifiedTimeline.
            // ... (rest of old logic removed for brevity or kept if needed)
        }

        window.toggleCallReportForm = function(logId, btnEl) {
            var form = document.getElementById('clc-report-form-' + logId);
            if (!form) return;
            if (form.classList.contains('open')) {
                form.classList.remove('open');
            } else {
                form.classList.add('open');
                form.querySelector('select').focus();
            }
        };

        window.submitCallReport = function(logId, leadId) {
            var outcome = document.getElementById('clc-outcome-' + logId);
            var notes   = document.getElementById('clc-notes-' + logId);
            if (!outcome || !outcome.value) {
                alert('Please select an outcome.');
                return;
            }
            var submitBtn = document.querySelector('#clc-report-form-' + logId + ' .clc-report-submit');
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting...';

            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/call-report',
                method: 'POST',
                data: {
                    lead_history_id: logId,
                    outcome_type: outcome.value,
                    notes: notes ? notes.value : '',
                    _token: '{{ csrf_token() }}'
                },
                success: function(res) {
                    if (res.success) {
                        refreshUnifiedTimelineFeeds();
                    } else {
                        alert(res.message || 'Error submitting report');
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Submit';
                    }
                },
                error: function(xhr) {
                    var msg = 'Error submitting report';
                    if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                    alert(msg);
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Submit';
                }
            });
        };

        function escapeHtml(str) {
            if (!str) return '';
            return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g,
                '&quot;');
        }

        var _currentLogs = [];
        var _currentFollowups = [];
        var _currentFollowupTypes = [];
        var _callOutcomeTypes = @json($callOutcomeTypes ?? []);
        window.loadActivityFeed = loadActivityFeed;   // Setu Pro refreshes the timeline after an AI action

        function loadActivityFeed(leadId) {
            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/logs',
                type: 'GET',
                success: function(res) {
                    _currentLogs = res.logs || [];
                    renderUnifiedTimeline();
                    if (window.LeadExtraTabs) LeadExtraTabs.onLogs(_currentLogs);
                    if (window.WaLiteTimeline) WaLiteTimeline.load(leadId, renderUnifiedTimeline);
                    if (window.LeadMailTimeline) LeadMailTimeline.load(leadId, renderUnifiedTimeline);
                    (window.SetuTimelineSources || []).forEach(function(s) { s.load(leadId, renderUnifiedTimeline); });
                }
            });
        }

        function loadFollowupFeed(leadId) {
            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/followup-feed',
                type: 'GET',
                headers: {
                    'Accept': 'application/json'
                },
                success: function(res) {
                    _currentFollowups = res.followups || [];
                    _currentFollowupTypes = res.followupTypes || [];
                    renderUnifiedTimeline();
                    if (typeof updateUpcomingBadge === 'function') updateUpcomingBadge();
                    if (document.getElementById('tabUpcoming') &&
                        document.getElementById('tabUpcoming').classList.contains('is-active')) {
                        renderUpcomingFollowups();
                    }
                },
                error: function() {
                    _currentFollowups = [];
                    _currentFollowupTypes = [];
                    renderUnifiedTimeline();
                    if (typeof updateUpcomingBadge === 'function') updateUpcomingBadge();
                }
            });
        }

        /* ── Timeline paging ───────────────────────────────────────────
           A long-lived lead can carry hundreds of logs, so only the newest 30
           entries render; "Load older" reveals 30 more, the same way the
           WhatsApp tab widens its thread.

           The window is applied client-side rather than in the request because
           both the Followups tab and the today-sticky bar need the full
           followup set regardless of how far back the feed is scrolled. */
        var TIMELINE_PAGE_SIZE = 30;
        window._timelineLimit = TIMELINE_PAGE_SIZE;
        window._timelineHasMore = false;

        /* Back to a single page — called when a lead opens, so the timeline
           never starts wide, matching the WhatsApp and Followups tabs. */
        window.resetTimelinePaging = function() {
            window._timelineLimit = TIMELINE_PAGE_SIZE;
            window._timelineHasMore = false;
            updateTimelineLoadMore();
        };

        function updateTimelineLoadMore() {
            var wrap = document.getElementById('timelineLoadMoreWrap');
            if (wrap) wrap.style.display = window._timelineHasMore ? '' : 'none';
        }

        /* Widen the window and re-render, holding the reading position: the
           revealed entries are inserted above, so anchoring to the distance from
           the bottom keeps whatever the user was looking at exactly where it was. */
        window.loadMoreTimeline = function() {
            if (!window._timelineHasMore) return;

            var feed = document.getElementById('leadActivityFeed');
            var fromBottom = feed ? (feed.scrollHeight - feed.scrollTop) : 0;

            window._timelineLimit += TIMELINE_PAGE_SIZE;
            renderUnifiedTimeline({ keepScrollFromBottom: fromBottom });
        };

        function renderUnifiedTimeline(opts) {
            opts = opts || {};
            var list = document.getElementById('activityFeedList');
            var sticky = document.getElementById('todayFollowupSticky');
            if (!list || !sticky) return;

            list.innerHTML = '';
            sticky.innerHTML = '';
            sticky.style.display = 'none';

            var todayItems = [];
            var now = new Date();
            // Robust local today string (YYYY-MM-DD)
            var todayStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now
                .getDate()).padStart(2, '0');

            var allItems = [];
            _currentLogs.forEach(function(l) {
                // The AI Lead Card has its own tab; it never shows in the feed.
                if (isAiLeadCardLog(l)) return;
                allItems.push({
                    type: 'log',
                    date: new Date(l.created_at_full),
                    data: l
                });
            });
            if (window.WaLiteTimeline) WaLiteTimeline.items().forEach(function(it) { allItems.push(it); });
            if (window.LeadMailTimeline) LeadMailTimeline.items().forEach(function(it) { allItems.push(it); });
            (window.SetuTimelineSources || []).forEach(function(s) { s.items().forEach(function(it) { allItems.push(it); }); });

            /* Only today's open followup belongs in the timeline, and it lives in
               the sticky bar rather than the feed. Every other followup — past,
               future, completed, cancelled — is the Followups tab's job, so the
               activity feed stays a clean log of what actually happened. */
            _currentFollowups.forEach(function(f) {
                // substring(0,10) is safer for both "YYYY-MM-DD HH:MM:SS" and "YYYY-MM-DDTHH:MM:SS"
                var fDateStr = f.followup_date ? f.followup_date.substring(0, 10) : '';
                if (fDateStr === todayStr && (f.status === 'in_progress')) {
                    todayItems.push(f);
                }
            });

            if (allItems.length === 0 && todayItems.length === 0) {
                document.getElementById('activityFeedEmpty').style.display = 'flex';
                window._timelineHasMore = false;
                updateTimelineLoadMore();
                return;
            }
            document.getElementById('activityFeedEmpty').style.display = 'none';

            // Pure ASC Sort Logic: Oldest at Top
            allItems.sort(function(a, b) {
                var diff = a.date - b.date;
                if (diff === 0) {
                    // If times are identical (e.g. stage move + followups created):
                    // 1. Logs first (stage move log)
                    // 2. Then followups
                    if (a.type !== b.type) return a.type === 'log' ? -1 : 1;
                    // Secondary sort by ID for absolute sequence if same type and same date
                    return (a.data.id || 0) - (b.data.id || 0);
                }
                return diff;
            });

            // Newest page only, taken from the recent end because the feed reads
            // oldest-to-newest. Everything before it stays behind "Load older".
            var limit = window._timelineLimit || TIMELINE_PAGE_SIZE;
            window._timelineHasMore = allItems.length > limit;
            if (window._timelineHasMore) {
                allItems = allItems.slice(allItems.length - limit);
            }
            updateTimelineLoadMore();

            var lastDateLabel = null;
            allItems.forEach(function(item) {
                var dLabel = formatLogDate(item.date);
                if (dLabel !== lastDateLabel) {
                    list.insertAdjacentHTML('beforeend',
                        `<div class="activity-date-group"><span class="activity-date-label">${escapeHtml(dLabel)}</span></div>`
                        );
                    lastDateLabel = dLabel;
                }

                if (item.type === 'email') {
                    list.insertAdjacentHTML('beforeend', LeadMailTimeline.render(item.data));
                    return;
                }
                var _proSrc = (window.SetuTimelineSources || []).find(function(s) { return s.type === item.type; });
                if (_proSrc) {
                    list.insertAdjacentHTML('beforeend', _proSrc.render(item.data));
                    return;
                }
                if (item.type === 'walite') {
                    list.insertAdjacentHTML('beforeend', WaLiteTimeline.render(item.data));
                    return;
                }
                if (item.type === 'log') {
                    list.insertAdjacentHTML('beforeend', buildLogLine(item.data));
                } else {
                    list.insertAdjacentHTML('beforeend', buildFollowupCard(item.data));
                }
            });

            // The sticky bar belongs to the timeline. The feed can re-render
            // while another tab is open, so it must not reappear over that tab.
            var timelineTab = document.getElementById('tabTimeline');
            var onTimeline = !timelineTab || timelineTab.classList.contains('is-active');

            if (todayItems.length > 0) {
                sticky.style.display = onTimeline ? 'block' : 'none';
                var stickyHtml = `
                    <div class="fc-sticky-bottom">
                        <div class="accordion followup-accordion" id="todayTasksAccordion">`;

                todayItems.forEach(function(f, index) {
                    stickyHtml += buildFollowupCard(f, true, index === 0);
                });

                stickyHtml += `
                        </div>
                    </div>`;
                sticky.innerHTML = stickyHtml;
            }

            var feed = document.getElementById('leadActivityFeed');
            if (feed) {
                feed.scrollTop = opts.keepScrollFromBottom
                    ? feed.scrollHeight - opts.keepScrollFromBottom
                    : feed.scrollHeight;
            }
        }

        function buildFollowupCard(f, isToday, isFirst) {
            var isCompleted = f.status === 'completed';
            var isCancelled = f.status === 'cancelled';
            var fDate = new Date(f.followup_date);
            var now = new Date();
            var todayStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now
                .getDate()).padStart(2, '0');
            var isFuture = fDate > now && (f.followup_date ? f.followup_date.substring(0, 10) : '') !== todayStr;
            var isOverdue = fDate < now && (f.followup_date ? f.followup_date.substring(0, 10) : '') !== todayStr &&
                !isCompleted && !isCancelled;

            if (isToday && !isCompleted && !isCancelled) {
                var isExpanded = isFirst;
                try {
                    var saved = localStorage.getItem('followup_state_' + f.id);
                    if (saved !== null) isExpanded = (saved === 'expanded');
                } catch (e) {}

                var activeBadge = '';
                var typeBadgeClass = f.type === 'whatsapp' ? 'badge-whatsapp' : 'badge-call';
                var typeIcon = f.type === 'whatsapp' ? '<i class="fa-brands fa-whatsapp"></i>' :
                    '<i class="fi fi-rr-phone-call"></i>';
                var typeText = f.type === 'whatsapp' ? 'WhatsApp' : 'Call';

                var outcomeOptions = '<option value="">— Select Type —</option>';
                _currentFollowupTypes.forEach(function(type) {
                    outcomeOptions +=
                        `<option value="${escapeHtml(type.name)}">${escapeHtml(type.name)}</option>`;
                });

                return `
                <div class="accordion-item ${isToday ? 'is-today-highlight' : ''}" data-id="${f.id}">
                    <h2 class="accordion-header" id="heading-${f.id}">
                        <button class="accordion-button ${isExpanded ? '' : 'collapsed'}" type="button" data-bs-toggle="collapse" 
                                data-bs-target="#task-collapse-${f.id}" aria-expanded="${isExpanded ? 'true' : 'false'}" 
                                aria-controls="task-collapse-${f.id}">
                            <div class="task-header-info">
                                <span class="task-type-badge ${typeBadgeClass}">
                                    ${typeIcon} ${typeText}
                                </span>
                                <span class="task-title-text">
                                    ${escapeHtml(f.title || 'Follow-up')}
                                </span>
                                ${activeBadge}
                            </div>
                        </button>
                    </h2>
                    <div id="task-collapse-${f.id}" class="accordion-collapse collapse ${isExpanded ? 'show' : ''}" 
                         aria-labelledby="heading-${f.id}">
                        <div class="accordion-body" style="padding: 1.25rem;">
                            <div class="fc-content">
                                <div class="fc-meta">Today's Goal for ${escapeHtml(f.creator ? f.creator.name : 'Admin')}</div>
                                
                                ${f.description ? `
                                    <div class="fc-desc-wrapper">
                                        <div class="fc-desc" id="desc-${f.id}">${escapeHtml(f.description)}</div>
                                        <button class="fc-copy-btn" onclick="copyToClipboard(\`${escapeHtml(f.description).replace(/`/g, "\\`")}\`, this)" title="Copy">
                                            <i class="fi fi-rr-copy"></i>
                                        </button>
                                    </div>` : ''}

                                <div class="fc-action-row">
                                    <div style="flex: 1;">
                                        <input type="text" class="fc-input fc-input-result" placeholder="Add result"
                                            id="result-${f.id}" style="width: 100%;">
                                        <div class="fc-error fc-error-result text-danger mt-1" style="display:none; font-size: 0.7rem;">Please add a result</div>
                                    </div>
                                    <button class="btn-fc-complete fc-btn-complete" data-id="${f.id}">Complete task</button>
                                </div>

                                <div class="fc-options-row">
                                    <input type="checkbox" class="fc-check" data-id="${f.id}" ${ (f.type === 'call' || f.type === 'whatsapp') ? 'checked disabled' : '' }>
                                    <select class="fc-type-select" data-id="${f.id}" onchange="toggleSubtype(this)" ${ (f.type === 'call' || f.type === 'whatsapp') ? 'disabled' : '' }>
                                        <option value="call" ${f.type === 'call' ? 'selected' : ''}>Call</option>
                                        <option value="whatsapp" ${f.type === 'whatsapp' ? 'selected' : ''}>WhatsApp</option>
                                    </select>
                                    <div class="position-relative">
                                        <select class="fc-subtype-select" data-id="${f.id}"
                                                style="display: ${(f.type === 'call' || f.type === 'whatsapp') ? 'inline-block' : 'none'};">
                                            ${outcomeOptions}
                                        </select>
                                        <div class="fc-error fc-error-type text-danger mt-1" style="display:none; font-size: 0.7rem;">Please select a type</div>
                                    </div>
                                    <button type="button" class="fc-btn-link fc-calendar-trigger" data-id="${f.id}">
                                        <i class="fi fi-rr-calendar"></i> calendar
                                    </button>
                                    <button type="button" class="fc-btn-link fc-reschedule-btn" data-id="${f.id}" data-default-days="1">tomorrow</button>
                                    <button type="button" class="fc-btn-link fc-reschedule-btn" data-id="${f.id}" data-default-days="7">in 7 days</button>
                                    <span class="fc-selected-date-display text-primary fw-bold" style="font-size: 0.75rem;"></span>
                                    <input type="text" class="fc-datepicker-hidden" style="visibility: hidden; width: 0; height: 0; padding: 0; border: 0;" data-id="${f.id}">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>`;
            }

            var cardClass = 'is-future-card';
            if (isCompleted) cardClass = 'is-completed-card';
            else if (isCancelled) cardClass = 'is-cancelled-card';
            else if (isOverdue) cardClass = 'is-overdue-card';

            var icon = isCompleted ? 'fi-rr-check' : (isCancelled ? 'fi-rr-cross' : (isOverdue ? 'fi-rr-clock' :
                'fi-rr-calendar'));
            var dateStr = fDate.toLocaleDateString('en-GB').replace(/\//g, '.');

            var metaText = `${dateStr} for Unicrop Web`;
            if (isCancelled) {
                var cancelDate = new Date(f.updated_at);
                metaText = `CANCELLED on ${cancelDate.toLocaleDateString('en-GB')} ${formatLogTime(f.updated_at)}`;
            }

            var typeIcon = f.type === 'whatsapp' ?
                '<i class="fa-brands fa-whatsapp" style="color:#25D366; margin-right:5px;"></i>' :
                '<i class="fi fi-rr-phone-call" style="color:var(--bs-primary); margin-right:5px;"></i>';

            var cancelledBadge = isCancelled ?
                '<div class="lpc-active-badge" style="background:#64748b;">Cancelled</div>' : '';

            return `
                <div class="fc-card lead-panel-card ${cardClass}" data-id="${f.id}">
                    <div class="lpc-icon-col">
                        <div class="lpc-icon"><i class="fi ${icon}"></i></div>
                    </div>
                    <div class="lpc-content">
                        ${cancelledBadge}
                        <div class="lpc-meta">${escapeHtml(metaText)}</div>
                        <div class="lpc-title" style="display:flex; align-items:center;">${typeIcon} Follow-up: ${escapeHtml(f.title || 'Untitled')}</div>
                        ${f.description ? `<div class="lpc-desc-wrapper" style="display:flex; align-items:flex-start; gap:10px; min-width: 0;">
                            <div class="lpc-desc" style="flex:1; min-width: 0;">${escapeHtml(f.description)}</div>
                            <button class="fc-copy-btn" onclick="copyToClipboard(\`${escapeHtml(f.description).replace(/`/g, "\\`")}\`, this)" title="Copy description">
                                <i class="fi fi-rr-copy"></i>
                            </button>
                        </div>` : ''}
                    </div>
                </div>
            `;
        }

        window.completeFollowup = function(id) {
            var result = document.getElementById('result-' + id).value;
            var $btn = jQuery('[data-id="' + id + '"].btn-fc-complete');
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

            jQuery.ajax({
                url: '{{ url('followups') }}/' + id + '/complete',
                type: 'POST',
                data: {
                    result: result,
                    _token: '{{ csrf_token() }}'
                },
                success: function() {
                    refreshUnifiedTimelineFeeds();
                },
                error: function() {
                    $btn.prop('disabled', false).text('Complete task');
                }
            });
        };

        window.rescheduleFollowup = function(id, days) {
            jQuery.ajax({
                url: '{{ url('followups') }}/' + id + '/reschedule',
                type: 'PATCH',
                data: {
                    days: days,
                    _token: '{{ csrf_token() }}'
                },
                success: function() {
                    refreshUnifiedTimelineFeeds();
                }
            });
        };

        window.updateFollowupType = function(id, type) {
            jQuery.ajax({
                url: '{{ url('followups') }}/' + id + '/type',
                type: 'PATCH',
                data: {
                    type: type,
                    _token: '{{ csrf_token() }}'
                },
                success: function() {
                    refreshUnifiedTimelineFeeds();
                }
            });
        };

        window.copyToClipboard = function(text, btn) {
            if (!text) return;
            var write = window.writeToClipboard ?
                window.writeToClipboard(text) :
                navigator.clipboard.writeText(text);

            $.when(write).then(function() {
                if (btn && window.flashCopied) {
                    window.flashCopied(btn);
                }
            });
        };

        function refreshUnifiedTimelineFeeds() {
            if (window._currentLeadId) {
                loadActivityFeed(window._currentLeadId);
                loadFollowupFeed(window._currentLeadId);
                if (typeof loadLeadNotes === 'function') {
                    loadLeadNotes(window._currentLeadId);
                } else if (window.loadLeadNotes) {
                    window.loadLeadNotes(window._currentLeadId);
                }
                // Completing a followup writes a report too, so the Reports tab
                // and its badge move in step with everything else here.
                if (window.loadLeadReports) window.loadLeadReports(window._currentLeadId);
            }
        }

        // Handle "Complete task" button activation based on input
        function bindCompleteTaskInputHandler() {
            if (typeof jQuery === 'undefined') return;
            jQuery(document).on('input', '.fc-input-result', function() {
                var id = this.id.replace('result-', '');
                var btn = jQuery('[data-id="' + id + '"].btn-fc-complete');
                if (this.value.trim().length > 0) {
                    btn.addClass('is-active');
                } else {
                    btn.removeClass('is-active');
                }
            });
        }

        /*  Contact Phone Suggestion  */
        var _suggestionContact = null;
        var _phoneDebounce = null;

        function hideSuggestion() {
            var box = document.getElementById('contactSuggestionBox');
            if (box) box.style.display = 'none';
            _suggestionContact = null;
        }

        /*  Company Phone Suggestion  */
        var _suggestionCompany = null;
        var _companyPhoneDebounce = null;

        function hideCompanySuggestion() {
            var box = document.getElementById('companySuggestionBox');
            if (box) box.style.display = 'none';
            _suggestionCompany = null;
        }

        function showCompanySuggestion(company) {
            _suggestionCompany = company;
            var box = document.getElementById('companySuggestionBox');
            var name = document.getElementById('companySuggestionName');
            var ph = document.getElementById('companySuggestionPhone');
            if (!box) return;
            name.textContent = company.name || '';
            ph.textContent = company.phones && company.phones.length ? company.phones.map(function(p) {
                return p.phone;
            }).join(', ') : '';
            box.style.display = 'block';
        }

        function fillFormFromCompany(company) {
            var companySub = document.getElementById('companySubSection');
            if (companySub) companySub.classList.add('is-open');

            var compName = document.getElementById('leadCompanyName');
            if (compName) compName.value = company.name || '';

            var addr = document.querySelector('input[name="company_address"]');
            if (addr) addr.value = company.address || '';

            if (company.phones && company.phones.length) {
                var firstCP = document.getElementById('primaryCompanyPhoneInput');
                if (firstCP) firstCP.value = company.phones[0].phone;
                var cpContainer = document.getElementById('companyPhoneRows');
                for (var k = 1; k < company.phones.length; k++) {
                    window.addRow('companyPhoneRows', 'Comp. Phone', 'company_phones[]');
                    var allCP = cpContainer.querySelectorAll('input[name="company_phones[]"]');
                    allCP[allCP.length - 1].value = company.phones[k].phone;
                }
            }

            if (company.emails && company.emails.length) {
                var firstCE = document.querySelector('input[name="company_emails[]"]');
                if (firstCE) firstCE.value = company.emails[0].email;
                var ceContainer = document.getElementById('companyEmailRows');
                for (var l = 1; l < company.emails.length; l++) {
                    window.addRow('companyEmailRows', 'Comp. Email', 'company_emails[]');
                    var allCE = ceContainer.querySelectorAll('input[name="company_emails[]"]');
                    allCE[allCE.length - 1].value = company.emails[l].email;
                }
            }

            hideCompanySuggestion();
        }

        function initCompanyPhoneSuggestion() {
            var input = document.getElementById('primaryCompanyPhoneInput');
            if (!input) return;

            input.addEventListener('input', function() {
                clearTimeout(_companyPhoneDebounce);
                var val = this.value.trim();
                if (val.length < 3) {
                    hideCompanySuggestion();
                    return;
                }

                _companyPhoneDebounce = setTimeout(function() {
                    jQuery.ajax({
                        url: '{{ route('admin.leads.company_search') }}',
                        type: 'GET',
                        data: {
                            phone: val
                        },
                        success: function(res) {
                            if (res.company) {
                                showCompanySuggestion(res.company);
                            } else {
                                hideCompanySuggestion();
                            }
                        }
                    });
                }, 400);
            });

            var suggestionBox = document.getElementById('companySuggestionBox');
            if (suggestionBox) {
                suggestionBox.addEventListener('click', function() {
                    if (_suggestionCompany) fillFormFromCompany(_suggestionCompany);
                });
                suggestionBox.addEventListener('mouseenter', function() {
                    this.style.background = 'rgba(89,85,209,0.08)';
                });
                suggestionBox.addEventListener('mouseleave', function() {
                    this.style.background = '';
                });
            }
        }

        function showSuggestion(contact) {
            _suggestionContact = contact;
            var box = document.getElementById('contactSuggestionBox');
            var name = document.getElementById('contactSuggestionName');
            var ph = document.getElementById('contactSuggestionPhone');
            if (!box) return;
            name.textContent = contact.name || '';
            ph.textContent = contact.phones && contact.phones.length ? contact.phones.map(function(p) {
                return p.phone;
            }).join(', ') : '';
            box.style.display = 'block';
        }

        function fillFormFromContact(contact) {
            var contactName = document.getElementById('leadContactName');
            if (contactName) contactName.value = contact.name || '';

            var contactSub = document.getElementById('contactSubSection');
            if (contactSub) contactSub.classList.add('is-open');

            var phoneContainer = document.getElementById('phoneRows');
            if (phoneContainer && contact.phones && contact.phones.length) {
                // Clear existing extra rows
                var rows = phoneContainer.querySelectorAll('.lf-row');
                for (var r = 1; r < rows.length; r++) rows[r].remove();

                var first = phoneContainer.querySelector('input[name="phones[]"]');
                if (first) first.value = contact.phones[0].phone;
                for (var i = 1; i < contact.phones.length; i++) {
                    window.addRow('phoneRows', 'Phone', 'phones[]');
                    var all = phoneContainer.querySelectorAll('input[name="phones[]"]');
                    if (all.length > 0) all[all.length - 1].value = contact.phones[i].phone;
                }
            }

            var emailContainer = document.getElementById('emailRows');
            if (emailContainer && contact.emails && contact.emails.length) {
                // Clear existing extra rows
                var erows = emailContainer.querySelectorAll('.lf-row');
                for (var er = 1; er < erows.length; er++) erows[er].remove();

                var firstE = emailContainer.querySelector('input[name="emails[]"]');
                if (firstE) firstE.value = contact.emails[0].email;
                for (var j = 1; j < contact.emails.length; j++) {
                    window.addRow('emailRows', 'Email', 'emails[]');
                    var allE = emailContainer.querySelectorAll('input[name="emails[]"]');
                    if (allE.length > 0) allE[allE.length - 1].value = contact.emails[j].email;
                }
            }

            if (contact.companies && contact.companies.length) {
                var comp = contact.companies[0];
                var companySub = document.getElementById('companySubSection');
                if (companySub) companySub.classList.add('is-open');

                if (document.getElementById('leadCompanyName')) document.getElementById('leadCompanyName').value =
                    comp.name || '';
                if (document.getElementById('leadPosition')) document.getElementById('leadPosition').value = comp
                    .pivot ? comp.pivot.position : (comp.position || '');
                if (document.getElementById('leadCompanyWebsite')) document.getElementById('leadCompanyWebsite')
                    .value = comp.website || '';
                if (document.getElementById('leadCompanyAddress')) document.getElementById('leadCompanyAddress')
                    .value = comp.address || '';
                if (document.getElementById('leadCompanyCity')) document.getElementById('leadCompanyCity').value =
                    comp.city || '';
                if (document.getElementById('leadCompanyState')) document.getElementById('leadCompanyState').value =
                    comp.state || '';
                if (document.getElementById('leadCompanyCountry')) document.getElementById('leadCompanyCountry')
                    .value = comp.country || 'India';
                if (document.getElementById('leadCompanyZip')) document.getElementById('leadCompanyZip').value =
                    comp.zip_code || '';
                if (document.getElementById('leadCompanyGst')) document.getElementById('leadCompanyGst').value =
                    comp.gst_no || '';

                if (comp.phones && comp.phones.length) {
                    // Clear company phones
                    var cpContainer = document.getElementById('companyPhoneRows');
                    if (cpContainer) {
                        var cpRows = cpContainer.querySelectorAll('.lf-row');
                        for (var cpr = 1; cpr < cpRows.length; cpr++) cpRows[cpr].remove();
                    }

                    var firstCP = document.querySelector('input[name="company_phones[]"]');
                    if (firstCP) firstCP.value = comp.phones[0].phone;
                    for (var k = 1; k < comp.phones.length; k++) {
                        window.addRow('companyPhoneRows', 'Comp. Phone', 'company_phones[]');
                        var allCP = document.querySelectorAll('input[name="company_phones[]"]');
                        if (allCP.length > 0) allCP[allCP.length - 1].value = comp.phones[k].phone;
                    }
                }
                if (comp.emails && comp.emails.length) {
                    // Clear company emails
                    var ceContainer = document.getElementById('companyEmailRows');
                    if (ceContainer) {
                        var ceRows = ceContainer.querySelectorAll('.lf-row');
                        for (var cer = 1; cer < ceRows.length; cer++) ceRows[cer].remove();
                    }

                    var firstCE = document.querySelector('input[name="company_emails[]"]');
                    if (firstCE) firstCE.value = comp.emails[0].email;
                    for (var l = 1; l < comp.emails.length; l++) {
                        window.addRow('companyEmailRows', 'Comp. Email', 'company_emails[]');
                        var allCE = document.querySelectorAll('input[name="company_emails[]"]');
                        if (allCE.length > 0) allCE[allCE.length - 1].value = comp.emails[l].email;
                    }
                }
            }

            // Additional Contact Fields
            if (document.getElementById('leadContactPan')) document.getElementById('leadContactPan').value = contact
                .pan_no || '';
            if (document.getElementById('leadContactAdhaar')) document.getElementById('leadContactAdhaar').value =
                contact.adhaar_no || '';
            if (document.getElementById('leadContactAddress')) {
                var addrEl2 = document.getElementById('leadContactAddress');
                addrEl2.value = contact.address || '';
                addrEl2.style.height = 'auto';
                addrEl2.style.height = addrEl2.scrollHeight + 'px';
            }
            if (document.getElementById('leadContactCity')) document.getElementById('leadContactCity').value =
                contact.city || '';
            if (document.getElementById('leadContactTaluka')) document.getElementById('leadContactTaluka').value =
                contact.taluka || '';
            if (document.getElementById('leadContactDistrict')) document.getElementById('leadContactDistrict')
                .value = contact.district || '';
            if (document.getElementById('leadContactState')) document.getElementById('leadContactState').value =
                contact.state || '';
            if (document.getElementById('leadContactCountry')) document.getElementById('leadContactCountry').value =
                contact.country || 'India';
            if (document.getElementById('leadContactZip')) document.getElementById('leadContactZip').value = contact
                .zip_code || '';
            if (document.getElementById('leadContactDestination')) document.getElementById('leadContactDestination')
                .value = contact.destination || '';

            if (contact.source_id) jQuery('#leadContactSource').val(contact.source_id).trigger('change');
            if (contact.contact_type_id) jQuery('#leadContactType').val(contact.contact_type_id).trigger('change');
            if (contact.transport_id) jQuery('#leadContactTransport').val(contact.transport_id).trigger('change');

            hideSuggestion();
        }

        function initPhoneSuggestion() {
            var input = document.getElementById('primaryPhoneInput');
            if (!input) return;

            input.addEventListener('input', function() {
                clearTimeout(_phoneDebounce);
                var val = this.value.trim();
                if (val.length < 3) {
                    hideSuggestion();
                    return;
                }

                _phoneDebounce = setTimeout(function() {
                    jQuery.ajax({
                        url: '{{ route('admin.leads.contact_search') }}',
                        type: 'GET',
                        data: {
                            phone: val
                        },
                        success: function(res) {
                            if (res.contact) {
                                showSuggestion(res.contact);
                            } else {
                                hideSuggestion();
                            }
                        }
                    });
                }, 400);
            });

            var suggestionBox = document.getElementById('contactSuggestionBox');
            if (suggestionBox) {
                suggestionBox.addEventListener('click', function() {
                    if (_suggestionContact) fillFormFromContact(_suggestionContact);
                });
                suggestionBox.addEventListener('mouseenter', function() {
                    this.style.background = 'rgba(89,85,209,0.08)';
                });
                suggestionBox.addEventListener('mouseleave', function() {
                    this.style.background = '';
                });
            }
        }

        /*  Copy lead link  */
        // Built server-side (Lead::shareLink) and loaded with the lead; null
        // means the workspace owner hasn't set a website domain yet.
        function copyLeadShareLink() {
            var link = window._currentLeadShareLink;

            if (!link) {
                Swal.fire({
                    icon: 'info',
                    title: 'Website domain not set',
                    @if (auth()->user()->admin_id === null)
                        html: 'Add your website domain in <a href="{{ route('admin.profile.index') }}">Profile</a> to copy tracking links.'
                    @else
                        text: 'Ask your admin to add the website domain in their profile to copy tracking links.'
                    @endif
                });
                return;
            }

            var write = window.writeToClipboard ?
                window.writeToClipboard(link) :
                navigator.clipboard.writeText(link);

            $.when(write).then(function() {
                Swal.fire({
                    icon: 'success',
                    title: 'Tracking link copied',
                    timer: 1500,
                    showConfirmButton: false
                });
            }, function() {
                // Clipboard blocked by the browser: hand the link over to copy by hand.
                Swal.fire({
                    title: 'Copy this link',
                    input: 'text',
                    inputValue: link,
                    inputAttributes: { readonly: true }
                });
            });
        }

        /*  Init  */
        function initHandlers() {
            console.log('[LeadPanel] initHandlers starting...');
            bindCompleteTaskInputHandler();
            var backBtn = document.getElementById('leadBackBtn');
            var closeBtn = document.getElementById('leadCloseBtn');
            var copyLinkBtn = document.getElementById('leadCopyLinkBtn');
            if (backBtn) backBtn.addEventListener('click', window.closeLeadPanel);
            if (closeBtn) closeBtn.addEventListener('click', window.closeLeadPanel);
            if (copyLinkBtn) copyLinkBtn.addEventListener('click', copyLeadShareLink);

            var titleInput = document.getElementById('leadTitleInput');
            if (titleInput) {
                titleInput.addEventListener('input', checkTitlePlaceholder);
            }

            var saveBtn = document.getElementById('btnSaveLead');
            if (saveBtn) {
                saveBtn.addEventListener('click', window.saveLead);
            }

            initPhoneSuggestion();
            initCompanyPhoneSuggestion();

            /*  Note / Chat panel  */
            var _noteType = 'note';
            var noteTypeBtn = document.getElementById('noteTypeBtn');
            var noteTypeDropdown = document.getElementById('noteTypeDropdown');
            var noteTypeLabel = document.getElementById('noteTypeLabel');
            var noteTextarea = document.getElementById('noteTextarea');
            var btnNoteAdd = document.getElementById('btnNoteAdd');
            var btnNoteCancel = document.getElementById('btnNoteCancel');
            var noteHeaderSuffix = document.getElementById('noteHeaderSuffix');
            var chatWithAllRow = document.getElementById('chatWithAllRow');
            var noteEmojiBtn = document.getElementById('noteEmojiBtn');
            var reminderFields = document.getElementById('reminderFields');
            var reminderDateInput = document.getElementById('reminderDateInput');
            var reportFields = document.getElementById('reportFields');
            var reportChannelInput = document.getElementById('reportChannelInput');
            var reportTypeInput = document.getElementById('reportTypeInput');
            var reportDateInput = document.getElementById('reportDateInput');
            var reportMessageInput = document.getElementById('reportMessageInput');
            var reportError = document.getElementById('reportError');

            var _placeholders = {
                chat: 'Write a message...',
                note: 'type here',
                task: 'Add a task objective...',
                reminder: 'Set a reminder...'
            };

            /* datetime-local wants "YYYY-MM-DDTHH:MM" in local time */
            function toLocalDateTimeValue(d) {
                var pad = function(n) { return String(n).padStart(2, '0'); };
                return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) +
                    'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
            }

            function resetReportFields() {
                if (reportChannelInput) reportChannelInput.value = 'call';
                if (reportTypeInput) reportTypeInput.value = '';
                if (reportMessageInput) reportMessageInput.value = '';
                if (reportDateInput) reportDateInput.value = toLocalDateTimeValue(new Date());
                if (reportError) reportError.style.display = 'none';
            }

            function applyNoteMode(type) {
                console.log('[LeadPanel] Applying note mode:', type);
                _noteType = type;
                if (noteTypeLabel) {
                    noteTypeLabel.textContent = type.charAt(0).toUpperCase() + type.slice(1);
                }

                if (reminderFields) reminderFields.classList.remove('visible');
                if (reportFields) reportFields.classList.remove('visible');

                if (type === 'note') {
                    if (noteHeaderSuffix) noteHeaderSuffix.style.display = '';
                    if (chatWithAllRow) chatWithAllRow.style.display = 'none';
                    if (noteTextarea) {
                        noteTextarea.style.display = '';
                        noteTextarea.placeholder = _placeholders.note;
                    }
                    if (btnNoteAdd) btnNoteAdd.textContent = 'Add';
                    if (noteEmojiBtn) noteEmojiBtn.style.display = 'none';
                } else if (type === 'chat') {
                    if (noteHeaderSuffix) noteHeaderSuffix.style.display = 'none';
                    if (chatWithAllRow) chatWithAllRow.style.display = '';
                    if (noteTextarea) {
                        noteTextarea.style.display = '';
                        noteTextarea.placeholder = _placeholders.chat;
                    }
                    if (btnNoteAdd) btnNoteAdd.textContent = 'Send';
                    if (noteEmojiBtn) noteEmojiBtn.style.display = '';
                } else if (type === 'task') {
                    if (noteHeaderSuffix) noteHeaderSuffix.style.display = 'none';
                    if (chatWithAllRow) chatWithAllRow.style.display = 'none';
                    if (noteTextarea) {
                        noteTextarea.style.display = '';
                        noteTextarea.placeholder = _placeholders.task;
                    }
                    if (btnNoteAdd) btnNoteAdd.textContent = 'Add Task';
                    if (noteEmojiBtn) noteEmojiBtn.style.display = 'none';
                } else if (type === 'reminder') {
                    if (noteHeaderSuffix) noteHeaderSuffix.style.display = 'none';
                    if (chatWithAllRow) chatWithAllRow.style.display = 'none';
                    if (noteTextarea) {
                        noteTextarea.style.display = 'none';
                    }
                    if (reminderFields) reminderFields.classList.add('visible');
                    if (btnNoteAdd) btnNoteAdd.textContent = 'Set Reminder';
                    if (noteEmojiBtn) noteEmojiBtn.style.display = 'none';
                } else if (type === 'report') {
                    if (noteHeaderSuffix) noteHeaderSuffix.style.display = 'none';
                    if (chatWithAllRow) chatWithAllRow.style.display = 'none';
                    if (noteTextarea) noteTextarea.style.display = 'none';
                    if (reportFields) reportFields.classList.add('visible');
                    /* Default the date to now so submitting without touching it
                       records the report as having happened today. */
                    if (reportDateInput && !reportDateInput.value) {
                        reportDateInput.value = toLocalDateTimeValue(new Date());
                    }
                    if (btnNoteAdd) btnNoteAdd.textContent = 'Add Report';
                    if (noteEmojiBtn) noteEmojiBtn.style.display = 'none';
                }
            }

            document.addEventListener('click', function(e) {
                if (noteTypeDropdown) noteTypeDropdown.classList.remove('show');
            });

            window._resetNotePanel = function() {
                applyNoteMode('note');
                if (noteTypeDropdown) {
                    noteTypeDropdown.querySelectorAll('.note-type-option').forEach(function(o) {
                        o.classList.remove('active');
                    });
                    var firstOpt = noteTypeDropdown.querySelector('.note-type-option[data-type="note"]');
                    if (firstOpt) firstOpt.classList.add('active');
                }
                if (noteTextarea) noteTextarea.value = '';
                if (reminderDateInput) reminderDateInput.value = '';
                var reminderDetails = document.getElementById('reminderDetailsInput');
                if (reminderDetails) reminderDetails.value = '';
                document.querySelectorAll('.reminder-shortcut-btn').forEach(function(b) { b.classList.remove('active'); });
                resetReportFields();
            };

            if (noteTypeBtn) {
                noteTypeBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    var isShowing = noteTypeDropdown.classList.contains('show');
                    noteTypeDropdown.classList.toggle('show');
                    if (!isShowing) {
                        /* Position dropdown above the button using fixed coords */
                        noteTypeDropdown.style.left = '';
                        noteTypeDropdown.style.top = '';
                        var rect = noteTypeBtn.getBoundingClientRect();
                        var dropH = noteTypeDropdown.offsetHeight;
                        var top = rect.top - dropH - 6;
                        if (top < 4) top = rect.bottom + 6;
                        noteTypeDropdown.style.left = rect.left + 'px';
                        noteTypeDropdown.style.top = top + 'px';
                    }
                });
            }

            if (noteTypeDropdown) {
                noteTypeDropdown.querySelectorAll('.note-type-option').forEach(function(opt) {
                    opt.addEventListener('click', function(e) {
                        e.stopPropagation();
                        noteTypeDropdown.querySelectorAll('.note-type-option').forEach(function(o) {
                            o.classList.remove('active');
                        });
                        opt.classList.add('active');
                        noteTypeDropdown.classList.remove('show');
                        applyNoteMode(opt.getAttribute('data-type'));
                    });
                });
            }

            if (btnNoteAdd) {
                /*  File attach & preview  */
                var _pendingFiles = [];
                var previewStrip = document.getElementById('noteFilePreviewStrip');
                var fileInput = document.getElementById('leadNoteFileInput');
                var attachBtn = document.getElementById('noteAttachBtn');

                function fileIcon(mime) {
                    if (!mime) return 'fi-rr-document';
                    if (mime.startsWith('image/')) return null;
                    if (mime === 'application/pdf') return 'fi-rr-file-pdf';
                    if (mime.includes('word')) return 'fi-rr-file-word';
                    if (mime.includes('excel') || mime.includes('sheet')) return 'fi-rr-file-excel';
                    if (mime.includes('zip') || mime.includes('rar')) return 'fi-rr-file-zip';
                    return 'fi-rr-document';
                }

                function renderPreviewStrip() {
                    if (!previewStrip) return;
                    previewStrip.innerHTML = '';
                    if (_pendingFiles.length === 0) {
                        previewStrip.style.display = 'none';
                        if (attachBtn) attachBtn.classList.remove('has-file');
                        return;
                    }
                    previewStrip.style.display = 'flex';
                    if (attachBtn) attachBtn.classList.add('has-file');
                    _pendingFiles.forEach(function(f, idx) {
                        var chip = document.createElement('div');
                        chip.className = 'note-file-chip';
                        var icon = fileIcon(f.type);
                        var mediaHtml = icon ?
                            '<i class="fi ' + icon + ' note-file-chip-icon"></i>' :
                            '<img src="' + URL.createObjectURL(f) + '" alt="">';
                        chip.innerHTML = mediaHtml +
                            '<span class="note-file-chip-name" title="' + f.name + '">' + f.name +
                            '</span>' +
                            '<button class="note-file-chip-remove" data-idx="' + idx +
                            '" type="button" title="Remove"></button>';
                        previewStrip.appendChild(chip);
                    });
                    previewStrip.querySelectorAll('.note-file-chip-remove').forEach(function(btn) {
                        btn.addEventListener('click', function() {
                            _pendingFiles.splice(parseInt(this.dataset.idx), 1);
                            renderPreviewStrip();
                        });
                    });
                }

                if (attachBtn && fileInput) {
                    attachBtn.addEventListener('click', function() {
                        fileInput.click();
                    });
                    fileInput.addEventListener('change', function() {
                        Array.from(this.files).forEach(function(f) {
                            _pendingFiles.push(f);
                        });
                        fileInput.value = '';
                        renderPreviewStrip();
                    });
                }

                /* Reminder shortcut buttons */
                document.querySelectorAll('.reminder-shortcut-btn').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        document.querySelectorAll('.reminder-shortcut-btn').forEach(function(b) {
                            b.classList.remove('active');
                        });
                        btn.classList.add('active');
                        var offset = parseInt(btn.getAttribute('data-reminder-offset'), 10);
                        var d = new Date();
                        d.setDate(d.getDate() + offset);
                        d.setHours(9, 0, 0, 0);
                        var pad = function(n) { return String(n).padStart(2, '0'); };
                        var val = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
                        if (reminderDateInput) reminderDateInput.value = val;
                    });
                });

                btnNoteAdd.addEventListener('click', function() {
                    var leadId = window._currentLeadId;
                    if (!leadId) return;

                    /* Reminder type: read from reminder fields instead of textarea */
                    if (_noteType === 'reminder') {
                        var remindAt = reminderDateInput ? reminderDateInput.value : '';
                        if (!remindAt) {
                            if (reminderDateInput) reminderDateInput.focus();
                            return;
                        }
                        var reminderDetails = document.getElementById('reminderDetailsInput');
                        var remindContent = reminderDetails ? reminderDetails.value.trim() : '';
                        var fd = new FormData();
                        fd.append('_token', '{{ csrf_token() }}');
                        fd.append('type', 'reminder');
                        fd.append('content', remindContent || ('Reminder set for ' + remindAt));
                        fd.append('remind_at', remindAt);
                        btnNoteAdd.disabled = true;
                        jQuery.ajax({
                            url: '{{ url('leads') }}/' + leadId + '/note',
                            method: 'POST',
                            data: fd,
                            processData: false,
                            contentType: false,
                            success: function(res) {
                                if (res.success) {
                                    if (reminderDateInput) reminderDateInput.value = '';
                                    if (reminderDetails) reminderDetails.value = '';
                                    document.querySelectorAll('.reminder-shortcut-btn').forEach(function(b) { b.classList.remove('active'); });
                                    applyNoteMode('note');
                                    var opts = noteTypeDropdown ? noteTypeDropdown.querySelectorAll('.note-type-option') : [];
                                    opts.forEach(function(o) { o.classList.remove('active'); });
                                    if (opts[0]) opts[0].classList.add('active');
                                    refreshUnifiedTimelineFeeds();
                                    loadLeadReminders(leadId);
                                }
                            },
                            complete: function() { btnNoteAdd.disabled = false; }
                        });
                        return;
                    }

                    /* Report type: a standalone outcome, no followup behind it */
                    if (_noteType === 'report') {
                        var reportType = reportTypeInput ? reportTypeInput.value : '';
                        if (!reportType) {
                            if (reportError) {
                                reportError.textContent = 'Please select a report type';
                                reportError.style.display = '';
                            }
                            if (reportTypeInput) reportTypeInput.focus();
                            return;
                        }
                        if (reportError) reportError.style.display = 'none';

                        var reportFd = new FormData();
                        reportFd.append('_token', '{{ csrf_token() }}');
                        reportFd.append('channel', reportChannelInput ? reportChannelInput.value : 'call');
                        reportFd.append('outcome_type', reportType);
                        reportFd.append('report_note', reportMessageInput ? reportMessageInput.value.trim() : '');
                        if (reportDateInput && reportDateInput.value) {
                            reportFd.append('reported_at', reportDateInput.value);
                        }

                        btnNoteAdd.disabled = true;
                        jQuery.ajax({
                            url: '{{ url('leads') }}/' + leadId + '/reports',
                            method: 'POST',
                            data: reportFd,
                            processData: false,
                            contentType: false,
                            success: function(res) {
                                if (!res.success) return;
                                resetReportFields();
                                applyNoteMode('note');
                                var opts = noteTypeDropdown ? noteTypeDropdown.querySelectorAll('.note-type-option') : [];
                                opts.forEach(function(o) { o.classList.remove('active'); });
                                if (opts[0]) opts[0].classList.add('active');
                                refreshUnifiedTimelineFeeds();
                            },
                            error: function(xhr) {
                                if (reportError) {
                                    var msg = 'Could not save the report. Please try again.';
                                    if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                                    reportError.textContent = msg;
                                    reportError.style.display = '';
                                }
                            },
                            complete: function() { btnNoteAdd.disabled = false; }
                        });
                        return;
                    }

                    var content = noteTextarea ? noteTextarea.value.trim() : '';
                    if (!content && _pendingFiles.length === 0) {
                        if (noteTextarea) noteTextarea.focus();
                        return;
                    }

                    var filesToSend = _pendingFiles.slice();

                    function doSend(fileIndex) {
                        var fd = new FormData();
                        fd.append('_token', '{{ csrf_token() }}');
                        fd.append('type', _noteType);
                        if (content) fd.append('content', content);
                        if (fileIndex < filesToSend.length) fd.append('file', filesToSend[fileIndex]);

                        btnNoteAdd.disabled = true;
                        jQuery.ajax({
                            url: '{{ url('leads') }}/' + leadId + '/note',
                            method: 'POST',
                            data: fd,
                            processData: false,
                            contentType: false,
                            success: function(res) {
                                if (res.success) {
                                    var nextIdx = fileIndex + 1;
                                    if (nextIdx < filesToSend.length) {
                                        doSend(nextIdx);
                                    } else {
                                        if (noteTextarea) noteTextarea.value = '';
                                        _pendingFiles = [];
                                        renderPreviewStrip();
                                        refreshUnifiedTimelineFeeds();
                                    }
                                }
                            },
                            complete: function() {
                                btnNoteAdd.disabled = false;
                            }
                        });
                    }

                    if (filesToSend.length > 0) {
                        doSend(0);
                    } else {
                        var fd = new FormData();
                        fd.append('_token', '{{ csrf_token() }}');
                        fd.append('type', _noteType);
                        fd.append('content', content);
                        btnNoteAdd.disabled = true;
                        jQuery.ajax({
                            url: '{{ url('leads') }}/' + leadId + '/note',
                            method: 'POST',
                            data: fd,
                            processData: false,
                            contentType: false,
                            success: function(res) {
                                if (res.success) {
                                    if (noteTextarea) noteTextarea.value = '';
                                    refreshUnifiedTimelineFeeds();
                                }
                            },
                            complete: function() {
                                btnNoteAdd.disabled = false;
                            }
                        });
                    }
                });
            }

            if (btnNoteCancel) {
                btnNoteCancel.addEventListener('click', function() {
                    if (noteTextarea) noteTextarea.value = '';
                    var _pf = [];
                    if (typeof _pendingFiles !== 'undefined') {
                        _pendingFiles.length = 0;
                    }
                    var strip = document.getElementById('noteFilePreviewStrip');
                    if (strip) {
                        strip.innerHTML = '';
                        strip.style.display = 'none';
                    }
                    var ab = document.getElementById('noteAttachBtn');
                    if (ab) ab.classList.remove('has-file');
                });
            }

            /*  Task Actions in Lead Panel  */
            jQuery(document).on('click', '#leadRightPane .fc-btn-complete', function() {
                var $btn = jQuery(this);
                var followupId = $btn.data('id');
                var $container = $btn.closest('.fc-card, .accordion-item');
                var result = $container.find('.fc-input-result').val().trim();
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

                jQuery.ajax({
                    url: '{{ url('followups') }}/' + followupId + '/complete',
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        result: result,
                        followup_type: followupType,
                        next_followup_date: nextDate
                    },
                    success: function(res) {
                        // Success Swal removed per request
                        refreshUnifiedTimelineFeeds();
                    },
                    error: function() {
                        $btn.prop('disabled', false).text('Complete task');
                    }
                });
            });

            jQuery(document).on('click', '#leadRightPane .fc-calendar-trigger', function() {
                var $trigger = jQuery(this);
                var id = $trigger.data('id');
                var $input = $trigger.siblings('.fc-datepicker-hidden[data-id="' + id + '"]');
                var $display = $trigger.siblings('.fc-selected-date-display');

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
            });

            jQuery(document).on('click', '#leadRightPane .fc-reschedule-btn', function() {
                var $btn = jQuery(this);
                var id = $btn.data('id');
                var defaultDays = $btn.data('default-days');
                var $input = $btn.siblings('.fc-datepicker-hidden[data-id="' + id + '"]');
                var $display = $btn.siblings('.fc-selected-date-display');

                if (!$input[0]._flatpickr) {
                    $input.flatpickr({
                        disableMobile: "true",
                        minDate: "today",
                        defaultDate: new Date(Date.now() + defaultDays * 24 * 60 * 60 * 1000),
                        onChange: function(selectedDates, dateStr) {
                            $display.text('Scheduled: ' + dateStr);
                            $btn.closest('.fc-options-row').find('.fc-reschedule-btn').css(
                                'font-weight', 'normal').css('color', '');
                        }
                    });
                } else {
                    $input[0]._flatpickr.setDate(new Date(Date.now() + defaultDays * 24 * 60 * 60 * 1000));
                }

                $display.text('Scheduled: ' + $input.val());
                $btn.closest('.fc-options-row').find('.fc-reschedule-btn').css('font-weight', 'normal').css(
                    'color', '');
                $btn.css('font-weight', 'bold').css('color', '#5955D1');
            });

            jQuery(document).on('change', '#leadRightPane .fc-type-select', function() {
                var followupId = jQuery(this).data('id');
                var type = jQuery(this).val();

                jQuery.ajax({
                    url: '{{ url('followups') }}/' + followupId + '/type',
                    type: 'PATCH',
                    data: {
                        _token: '{{ csrf_token() }}',
                        type: type
                    },
                    success: function() {
                        refreshUnifiedTimelineFeeds();
                    }
                });
            });

            jQuery(document).on('shown.bs.collapse hidden.bs.collapse', '.followup-accordion .accordion-collapse', function(e) {
                var id = jQuery(this).attr('id').replace('task-collapse-', '');
                var state = e.type === 'shown.bs.collapse' ? 'expanded' : 'collapsed';
                localStorage.setItem('followup_state_' + id, state);
            });

            var btnAddContactNote = document.getElementById('btnAddContactNote');
            if (btnAddContactNote) {
                btnAddContactNote.addEventListener('click', function() {
                    var contactId = window._currentContactId;
                    var leadId = window._currentLeadId;
                    var textarea = document.getElementById('contactNoteTextarea');
                    var content = textarea ? textarea.value.trim() : '';
                    if (!contactId || !content) { if (textarea) textarea.focus(); return; }
                    btnAddContactNote.disabled = true;
                    btnAddContactNote.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                    jQuery.ajax({
                        url: '{{ url('contacts') }}/' + contactId + '/notes',
                        type: 'POST',
                        data: { note: content, lead_id: leadId || '', _token: '{{ csrf_token() }}' },
                        success: function(res) {
                            if (res.success) {
                                textarea.value = '';
                                loadContactNotes(contactId);
                            }
                            btnAddContactNote.disabled = false;
                            btnAddContactNote.textContent = 'Add';
                        },
                        error: function() {
                            btnAddContactNote.disabled = false;
                            btnAddContactNote.textContent = 'Add';
                            alert('Error adding note');
                        }
                    });
                });
            }

            console.log('[LeadPanel] initHandlers finished.');
        }

        /*  Right Pane Tab Switching  */
        /* The tab row drives the RIGHT pane only. The lead form lives in the
           left pane and is always on screen, so there is no Contact tab —
           'contact' is still accepted as an alias for the default so older
           links (?open_tab=contact) keep working. */
        var LEAD_RIGHT_TABS = {
            timeline: { tab: 'tabTimeline', view: 'leadActivityFeed' },
            notes:    { tab: 'tabNotes',    view: 'leadNotesView' },
            order:    { tab: 'tabOrder',    view: 'leadOrderView' },
            reminders:{ tab: 'tabReminders', view: 'leadReminderView' },
            whatsapp: { tab: 'tabWhatsapp', view: 'leadWhatsappView' },
            walite:   { tab: 'tabWaLite',   view: 'leadWaLiteView' },
            sms:      { tab: 'tabSms',      view: 'leadSmsView' },
            upcoming: { tab: 'tabUpcoming', view: 'leadUpcomingView' },
            reports:  { tab: 'tabReports',  view: 'leadReportsView' },
            summary:  { tab: 'tabSummary',  view: 'leadSummaryView' },
            callrecords: { tab: 'tabCallRecords', view: 'leadCallRecordsView' },
            aicard:   { tab: 'tabAiCard',   view: 'leadAiCardView' }
        };

        window.switchRightTab = function(tab) {
            if (tab === 'contact' || !LEAD_RIGHT_TABS[tab]) tab = 'timeline';

            const todayFollowupSticky = document.getElementById('todayFollowupSticky');
            const notePanel = document.getElementById('leadNotePanel');

            // Stop WhatsApp polling whenever the tab changes; it restarts below
            // only if the WhatsApp tab is the one being opened.
            if (typeof stopWhatsappPoll === 'function') stopWhatsappPoll();
            if (tab !== 'walite' && window.WaLiteLead) WaLiteLead.unmount();
            if (tab !== 'sms' && window.SetuSmsLead) SetuSmsLead.unmount();

            // Reset every tab + view, then light up the one being opened.
            Object.keys(LEAD_RIGHT_TABS).forEach(function(key) {
                var t = document.getElementById(LEAD_RIGHT_TABS[key].tab);
                var v = document.getElementById(LEAD_RIGHT_TABS[key].view);
                if (t) t.classList.remove('is-active');
                if (v) v.style.display = 'none';
            });
            if (todayFollowupSticky) todayFollowupSticky.style.display = 'none';

            const activeTab = document.getElementById(LEAD_RIGHT_TABS[tab].tab);
            const activeView = document.getElementById(LEAD_RIGHT_TABS[tab].view);
            if (activeTab) activeTab.classList.add('is-active');
            if (activeView) {
                // The timeline is a plain scroller; every other view lays its
                // own header/body/footer out as a column.
                activeView.style.display = tab === 'timeline' ? 'block' : 'flex';
                if (tab !== 'timeline') activeView.style.flexDirection = 'column';
            }

            // The note/reminder composer belongs to the timeline. WhatsApp has
            // its own composer, and the rest have their own inputs, so showing
            // it there would put two "add" boxes on screen at once.
            if (notePanel) notePanel.style.display = tab === 'timeline' ? '' : 'none';

            if (tab === 'notes') {
                if (window._currentContactId) {
                    loadContactNotes(window._currentContactId);
                    document.getElementById('contactNoteAddWrap').style.display = '';
                } else {
                    document.getElementById('contactNotesEmptyState').style.display = 'block';
                    document.getElementById('contactNoteAddWrap').style.display = 'none';
                }
            } else if (tab === 'order') {
                if (window._currentLeadId) loadLeadOrders(window._currentLeadId);
            } else if (tab === 'reminders') {
                if (window._currentLeadId) loadLeadReminders(window._currentLeadId);
            } else if (tab === 'whatsapp') {
                if (window._currentLeadId) {
                    if (window.resetWhatsappPaging) window.resetWhatsappPaging();
                    loadLeadWhatsappMessages(window._currentLeadId);
                    startWhatsappPoll(window._currentLeadId);
                }
            } else if (tab === 'walite') {
                if (window.WaLiteLead) WaLiteLead.mount(document.getElementById('leadWaLiteView'), window._currentLeadId);
            } else if (tab === 'sms') {
                if (window.SetuSmsLead) SetuSmsLead.mount(document.getElementById('leadSmsView'), window._currentLeadId);
            } else if (tab === 'upcoming') {
                renderUpcomingFollowups();
            } else if (tab === 'reports') {
                if (window._currentLeadId) loadLeadReports(window._currentLeadId);
            } else if (tab === 'summary' || tab === 'callrecords' || tab === 'aicard') {
                LeadExtraTabs.load(tab, true);
            }

            if (typeof window.updateLeadTabArrows === 'function') window.updateLeadTabArrows();
        };

        /* ── Followups tab (this lead — every call & WhatsApp followup, rendered
              in the same timeline sequence and styling as the main feed) ─── */

        // Action-datetime sequencing: terminal statuses sit at when they were
        // acted on (updated_at); everything else at when it was scheduled
        // (created_at). This tab is the only place followups are listed — the
        // activity feed carries logs plus today's sticky followup only.
        function followupSeqDate(f) {
            if (['completed', 'cancelled', 'rescheduled'].indexOf(f.status) !== -1) {
                return f.updated_at ? new Date(f.updated_at) : new Date(f.created_at);
            }
            return new Date(f.created_at);
        }

        // Badge = open followups still needing attention (pending / in progress).
        function updateUpcomingBadge() {
            var badge = document.getElementById('upcomingTabBadge');
            if (!badge) return;
            var count = (_currentFollowups || []).filter(function(f) {
                return ['pending', 'in_progress'].indexOf(f.status) !== -1;
            }).length;
            if (count > 0) {
                badge.textContent = count;
                badge.style.display = '';
            } else {
                badge.style.display = 'none';
            }
        }
        window.updateUpcomingBadge = updateUpcomingBadge;

        // The Followups tab loads on demand over AJAX — a lead can have thousands of
        // followups, so this tab never pulls them all at once. Page 1 is the newest
        // 30; "Load older" fetches the next page and prepends it. (The main activity
        // feed still loads the full set: it interleaves logs and needs the complete
        // history to sequence the timeline correctly.)
        var _followupsPageSize  = 30;
        var _followupsPage      = 0;      // highest page number loaded so far
        var _followupsHasMore   = false;
        var _followupsLoading   = false;
        var _followupsLeadId    = null;
        var _followupsReqToken  = 0;      // guards against stale responses (lead switch / reload)

        function followupDateGroupHtml(label) {
            return '<div class="activity-date-group"><span class="activity-date-label">' +
                escapeHtml(label) + '</span></div>';
        }

        // Date-grouped cards for an array of followups (oldest → newest), reusing the
        // main feed's buildFollowupCard so the two look identical.
        function buildFollowupRowsHtml(rows) {
            var html = '';
            var lastLabel = null;
            for (var i = 0; i < rows.length; i++) {
                var f = rows[i];
                var dLabel = formatLogDate(followupSeqDate(f));
                if (dLabel !== lastLabel) { html += followupDateGroupHtml(dLabel); lastLabel = dLabel; }
                html += buildFollowupCard(f);
            }
            return html;
        }

        function showFollowupsLoading(on) {
            var el = document.getElementById('upcomingLoading');
            if (el) el.style.display = on ? 'block' : 'none';
        }

        function updateFollowupsLoadMore() {
            var wrap = document.getElementById('followupsLoadMoreWrap');
            var btn  = document.getElementById('followupsLoadMoreBtn');
            if (!wrap) return;
            if (_followupsHasMore) {
                wrap.style.display = '';
                if (btn) {
                    btn.disabled = _followupsLoading;
                    btn.textContent = _followupsLoading ? 'Loading…' : 'Load older followups';
                }
            } else {
                wrap.style.display = 'none';
            }
        }

        // Opening (or refreshing) the tab: reset state and pull the newest page.
        function renderUpcomingFollowups() {
            var container = document.getElementById('upcomingListContainer');
            if (!container) return;

            updateUpcomingBadge();

            _followupsReqToken++;
            _followupsPage    = 0;
            _followupsHasMore = false;
            _followupsLoading = false;
            _followupsLeadId  = window._currentLeadId;
            container.innerHTML = '';

            fetchFollowupsPage(1, 'init');
        }
        window.renderUpcomingFollowups = renderUpcomingFollowups;

        // 'init'  → clear + render the newest page, then jump to the bottom (latest).
        // 'older' → prepend the next page above, keeping the viewport anchored.
        function fetchFollowupsPage(page, mode) {
            var leadId = _followupsLeadId || window._currentLeadId;
            if (!leadId) return;
            if (mode === 'older' && (_followupsLoading || !_followupsHasMore)) return;

            var token     = _followupsReqToken;
            var container = document.getElementById('upcomingListContainer');
            var empty     = document.getElementById('upcomingEmptyState');
            var chip      = document.getElementById('upcomingDateChip');
            var view      = document.getElementById('leadUpcomingView');

            _followupsLoading = true;
            if (mode === 'init') { showFollowupsLoading(true); if (empty) empty.style.display = 'none'; }
            updateFollowupsLoadMore();

            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/followups-paged',
                type: 'GET',
                data: { page: page },
                headers: { 'Accept': 'application/json' },
                success: function(res) {
                    if (token !== _followupsReqToken) return;   // stale: tab reloaded / lead changed

                    var rows = (res && res.followups) ? res.followups : [];
                    _followupsPage    = (res && res.page) ? res.page : page;
                    _followupsHasMore = !!(res && res.has_more);

                    // Server sends newest-first; this tab shows oldest → newest.
                    rows.reverse();

                    if (chip) {
                        var total = (res && typeof res.total === 'number') ? res.total : rows.length;
                        chip.textContent = total ? total + (total === 1 ? ' followup' : ' followups') : '';
                        chip.style.display = total ? '' : 'none';
                    }

                    if (mode === 'init') {
                        showFollowupsLoading(false);
                        if (rows.length === 0) {
                            if (empty) empty.style.display = 'block';
                            return;
                        }
                        if (empty) empty.style.display = 'none';
                        container.innerHTML = buildFollowupRowsHtml(rows);
                        scrollFollowupsToBottom();
                    } else {
                        // Drop a duplicate boundary date header when the batch's newest
                        // item shares a date with the current top group.
                        var existingTopHeader = container.querySelector('.activity-date-group');
                        var existingTopLabel  = existingTopHeader ?
                            existingTopHeader.querySelector('.activity-date-label').textContent : null;
                        var batchNewestLabel  = rows.length ?
                            formatLogDate(followupSeqDate(rows[rows.length - 1])) : null;

                        var prevFromBottom = view ? (view.scrollHeight - view.scrollTop) : 0;
                        container.insertAdjacentHTML('afterbegin', buildFollowupRowsHtml(rows));
                        if (existingTopHeader && batchNewestLabel === existingTopLabel) existingTopHeader.remove();
                        if (view) view.scrollTop = view.scrollHeight - prevFromBottom;
                    }
                },
                error: function() {
                    if (token !== _followupsReqToken) return;
                    if (mode === 'init') {
                        showFollowupsLoading(false);
                        if (empty) empty.style.display = 'block';
                    }
                },
                complete: function() {
                    if (token !== _followupsReqToken) return;
                    _followupsLoading = false;
                    updateFollowupsLoadMore();
                }
            });
        }

        function loadMoreFollowups() {
            if (_followupsLoading || !_followupsHasMore) return;
            fetchFollowupsPage(_followupsPage + 1, 'older');
        }
        window.loadMoreFollowups = loadMoreFollowups;

        // The tab is rendered in the same tick it flips from display:none to
        // visible, so a synchronous scroll gets reset to 0 once the browser lays
        // the view out. Deferring across two frames lets layout settle first, so
        // the user opens straight onto the latest followup without scrolling.
        function scrollFollowupsToBottom() {
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    var view = document.getElementById('leadUpcomingView');
                    if (view) view.scrollTop = view.scrollHeight;
                });
            });
        }

        /* ── WhatsApp message timeline ─────────────────────────────────
           A long-lived thread can hold thousands of messages, so only the
           newest 30 load; "Load older" widens the window by 30 more. Unlike the
           Followups tab, which prepends discrete pages, this refetches a
           growing window — the tab polls every 15s, and a window means one
           request refreshes the whole visible thread without collapsing what
           the user expanded or having to merge pages client-side. */
        var WA_PAGE_SIZE = 30;
        // How many of the newest messages to ask for. Reset per lead.
        window._waLimit = WA_PAGE_SIZE;
        window._waHasMore = false;
        window._waLoadingMore = false;

        /* Back to a single page. Called when a lead opens and when the tab is
           re-opened, so the thread never starts wide — same as the Followups
           tab, which resets its paging on every open. */
        window.resetWhatsappPaging = function() {
            window._waLimit = WA_PAGE_SIZE;
            window._waHasMore = false;
            window._waLoadingMore = false;
            updateWhatsappLoadMore();
        };

        function updateWhatsappLoadMore() {
            var wrap = document.getElementById('waLoadMoreWrap');
            var btn = document.getElementById('waLoadMoreBtn');
            if (!wrap) return;

            wrap.style.display = window._waHasMore ? '' : 'none';
            if (btn) {
                btn.disabled = !!window._waLoadingMore;
                btn.textContent = window._waLoadingMore ? 'Loading…' : 'Load older messages';
            }
        }

        /* Widen the window and refetch, holding the reading position: the new
           messages are inserted above, so anchoring to the distance from the
           bottom keeps whatever the user was looking at exactly where it was. */
        window.loadMoreWhatsappMessages = function() {
            if (window._waLoadingMore || !window._waHasMore || !window._currentLeadId) return;

            var scroll = document.getElementById('waChatScroll');
            var fromBottom = scroll ? (scroll.scrollHeight - scroll.scrollTop) : 0;

            window._waLoadingMore = true;
            window._waLimit += WA_PAGE_SIZE;
            updateWhatsappLoadMore();

            loadLeadWhatsappMessages(window._currentLeadId, {
                silent: true,
                keepScrollFromBottom: fromBottom
            });
        };

        function loadLeadWhatsappMessages(leadId, opts) {
            if (!leadId) return;
            opts = opts || {};

            // Opening the WhatsApp thread (a non-silent load) clears this lead's
            // "unread reply" highlight on the pipeline board immediately; the
            // server marks the matching notifications read in the same request.
            if (!opts.silent) {
                jQuery('.lead-mini-card[data-lead-id="' + leadId + '"], .lv-row[data-lead-id="' + leadId + '"]')
                    .removeClass('has-unread-wa')
                    .find('.lmc-wa-dot').remove();
            }

            var loading = document.getElementById('waChatLoading');
            var empty = document.getElementById('waChatEmpty');
            var thread = document.getElementById('waChatThread');
            // Silent refresh (polling) leaves the current thread in place to
            // avoid flicker; a normal load shows the spinner.
            if (!opts.silent) {
                if (loading) loading.style.display = 'flex';
                if (empty) empty.style.display = 'none';
                if (thread) thread.innerHTML = '';
            }

            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/whatsapp-messages',
                type: 'GET',
                data: {
                    limit: window._waLimit || WA_PAGE_SIZE
                },
                headers: {
                    'Accept': 'application/json'
                },
                success: function(res) {
                    res = res || {};
                    window._waHasMore = !!res.has_more;
                    renderWhatsappMessages(res.messages || [], res, opts);
                    applyWhatsappSession(res);
                },
                error: function() {
                    if (!opts.silent) {
                        window._waHasMore = false;
                        renderWhatsappMessages([], {}, opts);
                        applyWhatsappSession({});
                    }
                },
                complete: function() {
                    window._waLoadingMore = false;
                    updateWhatsappLoadMore();
                    var btn = document.getElementById('waChatRefresh');
                    if (btn) btn.classList.remove('is-spinning');
                }
            });
        }

        /* Manual refresh button in the WhatsApp header. */
        window.refreshWhatsappMessages = function() {
            if (!window._currentLeadId) return;
            var btn = document.getElementById('waChatRefresh');
            if (btn) btn.classList.add('is-spinning');
            loadLeadWhatsappMessages(window._currentLeadId, {
                silent: true
            });
        };

        /* Poll for new inbound replies while the WhatsApp tab is open. */
        function startWhatsappPoll(leadId) {
            stopWhatsappPoll();
            window._waPollTimer = setInterval(function() {
                var tab = document.getElementById('tabWhatsapp');
                var view = document.getElementById('leadWhatsappView');
                var active = tab && tab.classList.contains('is-active') && view && view.style
                    .display !== 'none';
                if (!active || window._currentLeadId != leadId) {
                    stopWhatsappPoll();
                    return;
                }
                loadLeadWhatsappMessages(leadId, {
                    silent: true
                });
            }, 15000);
        }

        function stopWhatsappPoll() {
            if (window._waPollTimer) {
                clearInterval(window._waPollTimer);
                window._waPollTimer = null;
            }
            stopWhatsappSessionTimer();
        }

        function updateWhatsappTabBadge(count) {
            var badge = document.getElementById('whatsappTabBadge');
            if (!badge) return;
            if (count > 0) {
                badge.textContent = count;
                badge.style.display = '';
            } else {
                badge.style.display = 'none';
            }
        }

        function whatsappStatusMarkup(status, error) {
            status = status || 'sent';
            if (status === 'failed') {
                var title = error ? ' title="' + escapeHtml(error) + '"' : '';
                return '<span class="wa-status wa-status-failed"' + title +
                    '><i class="fi fi-rr-cross-circle"></i> Failed</span>';
            }
            if (status === 'read') {
                return '<span class="wa-status wa-ticks wa-ticks-read">&#10003;&#10003;</span>';
            }
            if (status === 'delivered') {
                return '<span class="wa-status wa-ticks">&#10003;&#10003;</span>';
            }
            if (status === 'queued') {
                return '<span class="wa-status"><i class="fi fi-rr-clock"></i></span>';
            }
            // sent (default)
            return '<span class="wa-status wa-ticks">&#10003;</span>';
        }

        function whatsappSourceLabel(source) {
            var map = {
                'bulk': 'Campaign',
                'automation': 'Automation',
                'datasource_automation': 'Automation',
                'manual': 'Manual',
                'reply': 'Reply'
            };
            return map[source] || (source ? source : 'Message');
        }

        /* Body text a media reply gets when the customer sent no caption — see
           WhatsappWebhookController::extractBody. Suppressed once the file it
           stands in for is rendered. */
        var WA_MEDIA_PLACEHOLDER = /^\[(image|video|audio message|document[^\]]*|sticker|unsupported message)\]$/i;

        /* The media half of a bubble. Everything the customer can send that we
           can show gets its own treatment; anything we know arrived but could
           not be fetched says so rather than rendering nothing. */
        function buildWhatsappMedia(m) {
            var type = m.media_type || '';
            var url  = m.media_url || '';
            var name = m.media_name || (type ? type.charAt(0).toUpperCase() + type.slice(1) : 'File');

            if (!url) {
                // Known to be a media reply, but the file is not in hand. Older
                // replies received before media was captured land here.
                if (/^(image|video|audio|document|sticker)$/i.test(type)) {
                    return '<div class="wa-media-missing"><i class="fi fi-rr-picture"></i>' +
                        escapeHtml(name) + ' — not available</div>';
                }
                return '';
            }

            var safe = escapeHtml(url);

            if (type === 'image' || type === 'sticker') {
                return '<a class="wa-media" href="' + safe + '" target="_blank" rel="noopener">' +
                    '<img src="' + safe + '" alt="' + escapeHtml(name) + '" loading="lazy"></a>';
            }
            if (type === 'video') {
                return '<div class="wa-media"><video src="' + safe +
                    '" controls preload="metadata"></video></div>';
            }
            if (type === 'audio') {
                return '<audio class="wa-media-audio" src="' + safe + '" controls preload="metadata"></audio>';
            }

            return '<a class="wa-media-file" href="' + safe + '" target="_blank" rel="noopener" download>' +
                '<i class="fi fi-rr-document"></i><span>' + escapeHtml(name) + '</span></a>';
        }

        function renderWhatsappMessages(messages, meta, opts) {
            var loading = document.getElementById('waChatLoading');
            var empty = document.getElementById('waChatEmpty');
            var thread = document.getElementById('waChatThread');
            var sub = document.getElementById('waChatHeadSub');
            var scroll = document.getElementById('waChatScroll');
            if (loading) loading.style.display = 'none';
            if (!thread) return;

            messages = messages || [];
            meta = meta || {};
            opts = opts || {};

            // Captured before the thread is replaced, while the scroller still
            // holds the old content: a background poll must not yank someone who
            // has scrolled up to read history back down to the newest message.
            var wasAtBottom = scroll ?
                (scroll.scrollHeight - scroll.scrollTop - scroll.clientHeight) < 60 : true;

            // The badge and header count the whole conversation, not the slice
            // currently loaded — otherwise they'd read "30 messages" forever.
            var total = (typeof meta.total === 'number') ? meta.total : messages.length;
            updateWhatsappTabBadge(total);

            if (sub) sub.textContent = total ?
                (total + (total === 1 ? ' message' : ' messages')) : '';

            updateWhatsappLoadMore();

            if (!messages.length) {
                thread.innerHTML = '';
                if (empty) empty.style.display = 'flex';
                return;
            }
            if (empty) empty.style.display = 'none';

            var html = '';
            var lastDate = null;
            messages.forEach(function(m) {
                if (m.date !== lastDate) {
                    lastDate = m.date;
                    html += '<div class="wa-date-sep"><span>' + escapeHtml(m.date_label) +
                        '</span></div>';
                }

                var inbound = m.direction === 'inbound';

                // Attached media renders above the text, which is its caption.
                // With media present an empty caption is normal, so the
                // "no preview" placeholder is suppressed.
                var media = buildWhatsappMedia(m);

                // A media message with no caption carries a "[image]"-style
                // stand-in as its body, written when the reply was received so
                // the notification bell has something to say. Once the file
                // itself is on screen that line is just noise.
                var body = m.body || '';
                if (media && WA_MEDIA_PLACEHOLDER.test(body.trim())) body = '';

                var bodyText = body.trim() ?
                    '<div class="wa-body">' + escapeHtml(body).replace(/\n/g, '<br>') + '</div>' :
                    (media ? '' :
                        '<div class="wa-body"><span class="wa-body-empty">(no preview available)</span></div>');

                // Outbound: show the template name. Inbound: the customer's own
                // message, so no template line.
                var tpl = (!inbound && m.template_name) ?
                    '<div class="wa-tpl"><i class="fi fi-rr-document"></i>' + escapeHtml(m.template_name) +
                    '</div>' : '';

                // Chip: outbound → who/what sent it; inbound → the customer's name.
                var chipText = inbound ?
                    (m.customer_name ? m.customer_name : 'Customer') :
                    ((m.source === 'manual' && m.sent_by_name) ? m.sent_by_name :
                        whatsappSourceLabel(m.source));
                var chipClass = 'wa-source-chip' + (inbound ? ' wa-source-chip-in' : '');

                html += '' +
                    '<div class="wa-msg-row ' + (inbound ? 'wa-in' : 'wa-out') + '">' +
                    '<div class="wa-bubble">' +
                    '<div class="wa-bubble-top">' +
                    '<span class="' + chipClass + '">' +
                    (inbound ? '<i class="fi fi-rr-user" style="margin-right:3px;"></i>' : '') +
                    escapeHtml(chipText) +
                    '</span>' +
                    '</div>' +
                    tpl +
                    media +
                    bodyText +
                    '<div class="wa-meta">' +
                    '<span class="wa-time">' + escapeHtml(m.time) + '</span>' +
                    (inbound ? '' : whatsappStatusMarkup(m.status, m.error)) +
                    '</div>' +
                    '</div>' +
                    '</div>';
            });

            thread.innerHTML = html;

            if (!scroll) return;

            if (opts.keepScrollFromBottom) {
                // "Load older" put messages above the ones already on screen.
                // Restoring the distance from the bottom leaves the message the
                // user was reading exactly where it was.
                scroll.scrollTop = scroll.scrollHeight - opts.keepScrollFromBottom;
            } else if (!opts.silent || wasAtBottom) {
                // Opening the tab always lands on the newest message; a poll only
                // follows along if the user was already reading at the bottom.
                scroll.scrollTop = scroll.scrollHeight;
            }
        }
        window.loadLeadWhatsappMessages = loadLeadWhatsappMessages;

        /* ── 24-hour WhatsApp session window ────────────────────────
           WhatsApp only accepts free-form messages for 24h after the
           customer's last reply; outside that window an approved template is
           the only thing that gets through. The composer mirrors that rule:
           unlocked while the window is open, locked (with the reason) after. */

        // Server truth for the current thread, kept so the countdown can tick
        // locally between the 15s polls.
        window._waSession = null;
        // False until the first response lands, so the strip can say "checking"
        // instead of "unavailable" while the thread is still loading.
        window._waSessionLoaded = false;

        function applyWhatsappSession(res) {
            var session = res.session || null;
            window._waSessionLoaded = true;
            window._waSession = session ? {
                // Absolute expiry, derived from the server's seconds_left so a
                // clock skew between browser and server cannot open the window
                // early or hold it open late.
                expiresAt: session.open ? (Date.now() + (session.seconds_left * 1000)) : 0,
                open: !!session.open,
                canSend: res.can_send !== false,
                accountConnected: res.account_connected !== false,
                hasPhone: !!res.phone
            } : null;

            renderWhatsappSessionState();

            if (window._waSession && window._waSession.open) {
                startWhatsappSessionTimer();
            } else {
                stopWhatsappSessionTimer();
            }
        }

        function renderWhatsappSessionState() {
            var strip = document.getElementById('waSessionStrip');
            var text = document.getElementById('waSessionText');
            var timer = document.getElementById('waSessionTimer');
            var input = document.getElementById('waComposerInput');
            var send = document.getElementById('waComposerSend');
            var attach = document.getElementById('waComposerAttach');
            var hint = document.getElementById('waComposerHint');
            if (!strip || !text || !input || !send) return;

            var s = window._waSession;
            var msLeft = (s && s.open) ? (s.expiresAt - Date.now()) : 0;
            var open = !!(s && s.open && msLeft > 0);

            // Anything that blocks sending regardless of the window.
            var blockReason = '';
            if (!s) blockReason = window._waSessionLoaded ? 'Session status unavailable.' :
                'Checking session…';
            else if (!s.accountConnected) blockReason = 'No active WhatsApp account is connected.';
            else if (!s.canSend) blockReason = 'You do not have permission to send messages.';
            else if (!s.hasPhone) blockReason = 'This lead has no WhatsApp number.';

            // A send in flight keeps the composer locked so the 1s countdown
            // re-render cannot re-enable it and allow a double-send.
            var busy = !!window._waSending;
            var enabled = open && !blockReason && !busy;

            input.disabled = !enabled;
            if (attach) attach.disabled = !enabled;
            send.disabled = !enabled || !whatsappComposerHasContent();
            var staged = window._waAttachment || window._waAttachmentLink;
            input.placeholder = !enabled ? 'Session closed — template only' :
                (staged ? 'Add a caption (optional)' : 'Type a message');

            strip.classList.toggle('is-open', enabled);
            strip.classList.toggle('is-closed', !enabled);
            strip.querySelector('i').className = enabled ? 'fi fi-rr-comment-alt' : 'fi fi-rr-lock';

            if (blockReason) {
                text.textContent = blockReason;
                if (timer) timer.textContent = '';
            } else if (open) {
                text.textContent = 'Session active — you can send any message';
                if (timer) timer.textContent = formatWhatsappCountdown(msLeft);
            } else {
                text.textContent = '24-hour window closed — approved templates only';
                if (timer) timer.textContent = '';
            }

            if (hint) {
                if (!open && !blockReason) {
                    hint.textContent =
                        'The customer has not replied in the last 24 hours. Send an approved template (Bulk WhatsApp or automation); their reply reopens this chat for 24 hours.';
                    hint.style.display = '';
                } else {
                    hint.style.display = 'none';
                }
            }
        }

        /* "23h 12m" while there's plenty left, "45m 08s" in the last hour. */
        function formatWhatsappCountdown(ms) {
            var total = Math.max(0, Math.floor(ms / 1000));
            var h = Math.floor(total / 3600);
            var m = Math.floor((total % 3600) / 60);
            var sec = total % 60;
            if (h > 0) return h + 'h ' + m + 'm left';
            if (m > 0) return m + 'm ' + String(sec).padStart(2, '0') + 's left';
            return sec + 's left';
        }

        function startWhatsappSessionTimer() {
            stopWhatsappSessionTimer();
            window._waSessionTimer = setInterval(function() {
                var s = window._waSession;
                if (!s || !s.open) {
                    stopWhatsappSessionTimer();
                    return;
                }
                // Window just ran out — flip the composer to locked without
                // waiting for the next poll.
                if (s.expiresAt - Date.now() <= 0) {
                    s.open = false;
                    renderWhatsappSessionState();
                    stopWhatsappSessionTimer();
                    return;
                }
                renderWhatsappSessionState();
            }, 1000);
        }

        function stopWhatsappSessionTimer() {
            if (window._waSessionTimer) {
                clearInterval(window._waSessionTimer);
                window._waSessionTimer = null;
            }
        }

        function showWhatsappComposerError(message) {
            var box = document.getElementById('waComposerError');
            if (!box) return;
            if (!message) {
                box.style.display = 'none';
                box.textContent = '';
                return;
            }
            box.textContent = message;
            box.style.display = '';
        }

        /* ── Attachments (image or PDF) ─────────────────────────────
           WhatsApp accepts media as a free-form session message, so the
           composer can send an image or a PDF on its own or with the typed
           text as its caption. The file is either uploaded from disk or
           pointed at by a link to one already hosted — Meta downloads it from
           a URL either way, so a link skips the upload entirely. Only one is
           staged at a time. */

        // The staged File, for the upload path.
        window._waAttachment = null;
        // The staged link, for the paste-a-URL path. Never set alongside the above.
        window._waAttachmentLink = null;
        // 'image' or 'document' — which of the two the staged attachment is,
        // whichever path staged it. Decides the preview treatment and which
        // form field it rides in on send.
        window._waAttachmentKind = null;

        // JPEG/PNG or PDF, 2 MB max, matching what the server accepts.
        var WA_IMAGE_TYPES = ['image/jpeg', 'image/png'];
        var WA_DOCUMENT_TYPES = ['application/pdf'];
        var WA_ATTACH_MAX_BYTES = 2 * 1024 * 1024;

        /* Something to send: text, an image, or both. */
        function whatsappComposerHasContent() {
            var input = document.getElementById('waComposerInput');
            return !!(window._waAttachment || window._waAttachmentLink ||
                (input && input.value.trim()));
        }

        window.toggleWhatsappAttachMenu = function(e) {
            if (e) e.stopPropagation();
            var menu = document.getElementById('waAttachMenu');
            var btn = document.getElementById('waComposerAttach');
            if (!menu || (btn && btn.disabled)) return;
            menu.classList.toggle('is-open');
        };

        function closeWhatsappAttachMenu() {
            var menu = document.getElementById('waAttachMenu');
            if (menu) menu.classList.remove('is-open');
        }

        // Any click outside the menu dismisses it.
        document.addEventListener('click', function(e) {
            var wrap = e.target && e.target.closest ? e.target.closest('.wa-attach-wrap') : null;
            if (!wrap) closeWhatsappAttachMenu();
        });

        window.pickWhatsappAttachmentFile = function() {
            closeWhatsappAttachMenu();
            closeWhatsappAttachmentUrl();
            var file = document.getElementById('waComposerFile');
            if (file) file.click();
        };

        window.openWhatsappAttachmentUrl = function() {
            closeWhatsappAttachMenu();
            var row = document.getElementById('waUrlRow');
            var input = document.getElementById('waUrlInput');
            if (row) row.style.display = 'flex';
            if (input) {
                input.value = '';
                input.focus();
            }
        };

        window.closeWhatsappAttachmentUrl = function() {
            var row = document.getElementById('waUrlRow');
            var input = document.getElementById('waUrlInput');
            if (row) row.style.display = 'none';
            if (input) input.value = '';
        };

        /* Stage the pasted link. Only the obvious shape is checked here — the
           server preflights the URL the way Meta will actually fetch it, which
           is the check that matters. Whether it's treated as an image or a
           document is guessed from the extension (".pdf" → document, anything
           else → image); the server's own content-type check catches a wrong
           guess when the send is attempted. */
        window.applyWhatsappAttachmentUrl = function() {
            var input = document.getElementById('waUrlInput');
            var url = input ? input.value.trim() : '';
            if (!url) return;

            if (!/^https?:\/\/\S+$/i.test(url)) {
                showWhatsappComposerError('Paste a full link, starting with https://.');
                return;
            }

            var path = url.split('?')[0].split('#')[0];
            var kind = /\.pdf$/i.test(path) ? 'document' : 'image';

            showWhatsappComposerError('');
            clearWhatsappAttachment(true);
            window._waAttachmentLink = url;
            window._waAttachmentKind = kind;
            closeWhatsappAttachmentUrl();

            var name = path.split('/').pop() || (kind === 'document' ? 'Linked document' : 'Linked image');
            showWhatsappAttachPreview(kind, kind === 'image' ? url : null, name,
                kind === 'document' ? 'Linked PDF' : 'Linked image');
        };

        window.onWhatsappAttachmentPicked = function(fileInput) {
            var file = fileInput && fileInput.files && fileInput.files[0];
            // Clear the input either way, so re-picking the same file still fires.
            if (fileInput) fileInput.value = '';
            if (!file) return;

            var kind = WA_IMAGE_TYPES.indexOf(file.type) !== -1 ? 'image' :
                (WA_DOCUMENT_TYPES.indexOf(file.type) !== -1 ? 'document' : null);
            if (!kind) {
                showWhatsappComposerError('WhatsApp accepts JPG, PNG images or PDF documents only.');
                return;
            }
            if (file.size > WA_ATTACH_MAX_BYTES) {
                showWhatsappComposerError('The file must be 2 MB or smaller.');
                return;
            }

            showWhatsappComposerError('');
            clearWhatsappAttachment(true);
            window._waAttachment = file;
            window._waAttachmentKind = kind;
            window._waAttachmentUrl = kind === 'image' ? URL.createObjectURL(file) : null;

            showWhatsappAttachPreview(kind, window._waAttachmentUrl, file.name, formatWhatsappFileSize(file.size));
        };

        /* Fill in the staged-attachment strip, whichever path put it there. An
           image gets a thumbnail; a PDF gets a file icon instead since there's
           nothing to render inline. */
        function showWhatsappAttachPreview(kind, src, name, sub) {
            var preview = document.getElementById('waAttachPreview');
            var thumb = document.getElementById('waAttachThumb');
            var icon = document.getElementById('waAttachIcon');
            var nameEl = document.getElementById('waAttachName');
            var sizeEl = document.getElementById('waAttachSize');

            if (kind === 'image' && src) {
                if (thumb) {
                    thumb.style.display = '';
                    // A link that doesn't render here may still be fetchable by
                    // Meta, so a broken preview only hides the thumbnail.
                    thumb.onerror = function() {
                        thumb.style.display = 'none';
                    };
                    thumb.src = src;
                }
                if (icon) icon.style.display = 'none';
            } else {
                if (thumb) {
                    thumb.onerror = null;
                    thumb.style.display = 'none';
                    thumb.removeAttribute('src');
                }
                if (icon) icon.style.display = '';
            }

            if (nameEl) nameEl.textContent = name;
            if (sizeEl) sizeEl.textContent = sub;
            if (preview) preview.style.display = 'flex';

            renderWhatsappSessionState();

            var input = document.getElementById('waComposerInput');
            if (input && !input.disabled) input.focus();
        }

        /* Drop the staged attachment. `keepError` is set when swapping one
           attachment for another, so a fresh validation message isn't wiped. */
        window.clearWhatsappAttachment = function(keepError) {
            if (window._waAttachmentUrl) {
                URL.revokeObjectURL(window._waAttachmentUrl);
                window._waAttachmentUrl = null;
            }
            window._waAttachment = null;
            window._waAttachmentLink = null;
            window._waAttachmentKind = null;

            var preview = document.getElementById('waAttachPreview');
            var thumb = document.getElementById('waAttachThumb');
            var icon = document.getElementById('waAttachIcon');
            if (preview) preview.style.display = 'none';
            if (thumb) {
                thumb.onerror = null;
                thumb.removeAttribute('src');
            }
            if (icon) icon.style.display = 'none';
            if (keepError !== true) showWhatsappComposerError('');

            renderWhatsappSessionState();
        };

        function formatWhatsappFileSize(bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
            return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        }

        /* Send the free-form message currently in the composer. */
        window.sendWhatsappChatMessage = function() {
            var input = document.getElementById('waComposerInput');
            var send = document.getElementById('waComposerSend');
            var leadId = window._currentLeadId;
            if (!input || !send || !leadId) return;

            var body = input.value.trim();
            var file = window._waAttachment;
            var link = window._waAttachmentLink;
            var kind = window._waAttachmentKind;
            if ((!body && !file && !link) || input.disabled || window._waSending) return;

            showWhatsappComposerError('');
            closeWhatsappAttachMenu();
            window._waSending = true;
            input.disabled = true;
            send.disabled = true;
            send.classList.add('is-sending');
            var attach = document.getElementById('waComposerAttach');
            if (attach) attach.disabled = true;
            // An uploading attachment gets its own spinner overlay so it reads
            // as "in progress", not stuck.
            var attachPreview = document.getElementById('waAttachPreview');
            var attachRemove = document.getElementById('waAttachRemove');
            if (file || link) {
                if (attachPreview) attachPreview.classList.add('is-sending');
                if (attachRemove) attachRemove.disabled = true;
            }

            // Always multipart: the attachment rides along in the same request as
            // its caption, so one send is one message rather than an upload plus
            // a separate text. Which field it goes in depends on the staged kind.
            var payload = new FormData();
            payload.append('_token', '{{ csrf_token() }}');
            payload.append('body', body);
            var fileField = kind === 'document' ? 'document' : 'image';
            var linkField = kind === 'document' ? 'document_url' : 'image_url';
            if (file) payload.append(fileField, file);
            else if (link) payload.append(linkField, link);

            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/whatsapp-messages',
                type: 'POST',
                headers: {
                    'Accept': 'application/json'
                },
                data: payload,
                processData: false,
                contentType: false,
                success: function(res) {
                    input.value = '';
                    autoGrowWhatsappComposer(input);
                    clearWhatsappAttachment();
                    if (res && res.session) applyWhatsappSession(res);
                    // Pull the thread so the new bubble lands in the same shape
                    // and order as everything else.
                    loadLeadWhatsappMessages(leadId, {
                        silent: true
                    });
                },
                error: function(xhr) {
                    var res = xhr.responseJSON || {};
                    showWhatsappComposerError(res.message ||
                        'Could not send the message. Please try again.');
                    // A closed-window rejection carries fresh session state.
                    if (res.session) applyWhatsappSession(res);
                    if (res.message_row) {
                        loadLeadWhatsappMessages(leadId, {
                            silent: true
                        });
                    }
                },
                complete: function() {
                    window._waSending = false;
                    send.classList.remove('is-sending');
                    var attachPreview = document.getElementById('waAttachPreview');
                    var attachRemove = document.getElementById('waAttachRemove');
                    if (attachPreview) attachPreview.classList.remove('is-sending');
                    if (attachRemove) attachRemove.disabled = false;
                    renderWhatsappSessionState();
                    if (!input.disabled) input.focus();
                }
            });
        };

        function autoGrowWhatsappComposer(el) {
            el.style.height = 'auto';
            el.style.height = Math.min(el.scrollHeight, 110) + 'px';
        }

        /* Composer wiring: auto-grow, Enter to send (Shift+Enter = newline).
           Delegated from document (native, since jQuery is loaded after this
           script) so binding never depends on load order. */
        document.addEventListener('input', function(e) {
            if (!e.target || e.target.id !== 'waComposerInput') return;
            autoGrowWhatsappComposer(e.target);
            var send = document.getElementById('waComposerSend');
            if (send) send.disabled = e.target.disabled || !whatsappComposerHasContent();
        });

        document.addEventListener('keydown', function(e) {
            if (!e.target) return;

            if (e.target.id === 'waComposerInput' && e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                window.sendWhatsappChatMessage();
                return;
            }

            // The link box stages on Enter and backs out on Escape.
            if (e.target.id === 'waUrlInput') {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    window.applyWhatsappAttachmentUrl();
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    window.closeWhatsappAttachmentUrl();
                }
            }
        });

        /* Blank slate for a freshly-opened lead, before its session loads. */
        function resetWhatsappComposer() {
            var input = document.getElementById('waComposerInput');
            if (input) {
                input.value = '';
                input.style.height = '';
            }
            clearWhatsappAttachment();
            closeWhatsappAttachMenu();
            closeWhatsappAttachmentUrl();
            window._waSession = null;
            window._waSessionLoaded = false;
            window._waSending = false;
            stopWhatsappSessionTimer();
            showWhatsappComposerError('');
            renderWhatsappSessionState();
        }
        window.resetWhatsappComposer = resetWhatsappComposer;

        /* ── Tab row horizontal scroll arrows ─────────────────────── */
        window.scrollLeadTabs = function(dir) {
            var row = document.getElementById('leadRightTabs');
            if (!row) return;
            row.scrollBy({
                left: dir * Math.max(120, row.clientWidth * 0.6),
                behavior: 'smooth'
            });
        };

        window.updateLeadTabArrows = function() {
            var row = document.getElementById('leadRightTabs');
            var left = document.getElementById('lrTabArrowLeft');
            var right = document.getElementById('lrTabArrowRight');
            if (!row || !left || !right) return;
            var overflowing = row.scrollWidth > row.clientWidth + 2;
            if (!overflowing) {
                left.classList.remove('is-visible');
                right.classList.remove('is-visible');
                return;
            }
            var atStart = row.scrollLeft <= 1;
            var atEnd = row.scrollLeft + row.clientWidth >= row.scrollWidth - 1;
            left.classList.toggle('is-visible', !atStart);
            right.classList.toggle('is-visible', !atEnd);
        };

        (function initLeadTabArrows() {
            var row = document.getElementById('leadRightTabs');
            if (!row) return;
            row.addEventListener('scroll', window.updateLeadTabArrows, {
                passive: true
            });
            window.addEventListener('resize', window.updateLeadTabArrows);
            setTimeout(window.updateLeadTabArrows, 60);
        })();

        function loadLeadNotes(leadId) {
            if (!leadId) return;

            const container = document.getElementById('notesListContainer');
            const emptyState = document.getElementById('notesEmptyState');

            container.innerHTML =
                '<div style="text-align:center;padding:2rem;"><span class="spinner-border spinner-border-sm text-secondary"></span></div>';
            emptyState.style.display = 'none';

            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/notes',
                type: 'GET',
                success: function(res) {
                    if (res.success) {
                        renderLeadNotes(res.notes);
                    }
                },
                error: function() {
                    container.innerHTML =
                        '<div class="text-danger text-center p-3">Error loading notes</div>';
                }
            });
        }
        window.loadLeadNotes = loadLeadNotes;

        function loadContactNotes(contactId) {
            if (!contactId) return;
            const container = document.getElementById('contactNotesListContainer');
            const emptyState = document.getElementById('contactNotesEmptyState');
            container.innerHTML = '<div style="text-align:center;padding:1rem;"><span class="spinner-border spinner-border-sm text-secondary"></span></div>';
            emptyState.style.display = 'none';
            jQuery.ajax({
                url: '{{ url('contacts') }}/' + contactId + '/notes',
                type: 'GET',
                success: function(res) {
                    if (res.success) {
                        renderContactNotes(res.notes);
                    }
                },
                error: function() {
                    container.innerHTML = '<div class="text-danger text-center p-3">Error loading contact notes</div>';
                }
            });
        }
        window.loadContactNotes = loadContactNotes;

        function renderContactNotes(notes) {
            const container = document.getElementById('contactNotesListContainer');
            const emptyState = document.getElementById('contactNotesEmptyState');
            if (!notes || notes.length === 0) {
                container.innerHTML = '';
                emptyState.style.display = 'block';
                return;
            }
            emptyState.style.display = 'none';
            let html = '';
            notes.sort((a, b) => new Date(a.created_at_full) - new Date(b.created_at_full));
            notes.forEach(note => {
                html += `
                    <div class="note-card" id="contactNoteCard-${note.id}">
                        <div class="note-card-header">
                            <div class="note-card-meta">${escapeHtml(note.created_at)}</div>
                            <div class="note-card-actions">
                                <span class="note-action-btn" onclick="startEditContactNote(${note.id})">Edit</span>
                            </div>
                        </div>
                        <div class="note-card-body" id="contactNoteDisplay-${note.id}">${escapeHtml(note.note)}</div>
                        <div class="note-edit-area" id="contactNoteEditArea-${note.id}">
                            <textarea class="note-edit-textarea" id="contactNoteTextarea-${note.id}">${escapeHtml(note.note)}</textarea>
                            <div class="note-edit-footer">
                                <button class="btn btn-sm btn-secondary" onclick="cancelEditContactNote(${note.id})">Cancel</button>
                                <button class="btn btn-sm btn-lead-save" id="btnSaveContactNote-${note.id}" onclick="saveEditContactNote(${note.id})">Save</button>
                            </div>
                        </div>
                    </div>
                `;
            });
            container.innerHTML = html;
        }
        window.renderContactNotes = renderContactNotes;

        function startEditContactNote(noteId) {
            document.getElementById('contactNoteDisplay-' + noteId).style.display = 'none';
            document.getElementById('contactNoteEditArea-' + noteId).style.display = 'block';
        }
        window.startEditContactNote = startEditContactNote;

        function cancelEditContactNote(noteId) {
            document.getElementById('contactNoteDisplay-' + noteId).style.display = 'block';
            document.getElementById('contactNoteEditArea-' + noteId).style.display = 'none';
        }
        window.cancelEditContactNote = cancelEditContactNote;

        function saveEditContactNote(noteId) {
            const contactId = window._currentContactId;
            const textarea = document.getElementById('contactNoteTextarea-' + noteId);
            const noteContent = textarea.value.trim();
            const btn = document.getElementById('btnSaveContactNote-' + noteId);
            if (!noteContent) { textarea.focus(); return; }
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            jQuery.ajax({
                url: '{{ url('contacts') }}/' + contactId + '/notes/' + noteId,
                type: 'PUT',
                data: { note: noteContent, _token: '{{ csrf_token() }}' },
                success: function(res) {
                    if (res.success) {
                        loadContactNotes(contactId);
                    }
                },
                error: function() {
                    btn.disabled = false;
                    btn.textContent = 'Save';
                    alert('Error saving note');
                }
            });
        }
        window.saveEditContactNote = saveEditContactNote;

        function renderLeadNotes(notes) {
            const container = document.getElementById('notesListContainer');
            const emptyState = document.getElementById('notesEmptyState');

            if (!notes || notes.length === 0) {
                container.innerHTML = '';
                emptyState.style.display = 'block';
                return;
            }

            emptyState.style.display = 'none';
            let html = '';

            // Sort by oldest first
            notes.sort((a, b) => new Date(a.created_at_full) - new Date(b.created_at_full));

            notes.forEach(note => {
                html += `
                    <div class="note-card" id="noteCard-${note.id}">
                        <div class="note-card-header">
                            <div class="note-card-meta">${escapeHtml(note.created_at)}</div>
                            <div class="note-card-actions">
                                <span class="note-action-btn" onclick="startEditNote(${note.id})">Edit</span>
                            </div>
                        </div>
                        <div class="note-card-body" id="noteDisplay-${note.id}">${escapeHtml(note.note)}</div>
                        <div class="note-edit-area" id="noteEditArea-${note.id}">
                            <textarea class="note-edit-textarea" id="noteTextarea-${note.id}">${escapeHtml(note.note)}</textarea>
                            <div class="note-edit-footer">
                                <button class="btn btn-sm btn-secondary" onclick="cancelEditNote(${note.id})">Cancel</button>
                                <button class="btn btn-sm btn-lead-save" id="btnSaveNote-${note.id}" onclick="saveEditNote(${note.id})">Save</button>
                            </div>
                        </div>
                    </div>
                `;
            });
            container.innerHTML = html;
        }
        window.renderLeadNotes = renderLeadNotes;

        function startEditNote(noteId) {
            document.getElementById('noteDisplay-' + noteId).style.display = 'none';
            document.getElementById('noteEditArea-' + noteId).style.display = 'block';
        }
        window.startEditNote = startEditNote;

        function cancelEditNote(noteId) {
            document.getElementById('noteDisplay-' + noteId).style.display = 'block';
            document.getElementById('noteEditArea-' + noteId).style.display = 'none';
        }
        window.cancelEditNote = cancelEditNote;

        function saveEditNote(noteId) {
            const leadId = window._currentLeadId;
            const textarea = document.getElementById('noteTextarea-' + noteId);
            const noteContent = textarea.value.trim();
            const btn = document.getElementById('btnSaveNote-' + noteId);

            if (!noteContent) {
                textarea.focus();
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/notes/' + noteId,
                type: 'PUT',
                data: {
                    note: noteContent,
                    _token: '{{ csrf_token() }}'
                },
                success: function(res) {
                    if (res.success) {
                        refreshUnifiedTimelineFeeds();
                    }
                },
                error: function(xhr) {
                    btn.disabled = false;
                    btn.textContent = 'Save';
                    alert('Error saving note');
                }
            });
        }
        window.saveEditNote = saveEditNote;

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initHandlers);
        } else {
            initHandlers();
        }

        function loadLeadReminders(leadId) {
            if (!leadId) return;
            var container = document.getElementById('reminderListContainer');
            var emptyState = document.getElementById('reminderEmptyState');
            if (!container) return;
            container.innerHTML = '<div style="text-align:center;padding:2rem;"><span class="spinner-border spinner-border-sm text-secondary"></span></div>';
            if (emptyState) emptyState.style.display = 'none';

            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/reminders',
                type: 'GET',
                success: function(res) {
                    if (!res.success) return;
                    container.innerHTML = '';
                    var reminders = res.reminders || [];
                    var badge = document.getElementById('reminderTabBadge');
                    var pending = reminders.filter(function(r){ return r.status === 'pending'; });
                    if (badge) {
                        if (pending.length > 0) { badge.textContent = pending.length; badge.style.display = ''; }
                        else { badge.style.display = 'none'; }
                    }
                    if (reminders.length === 0) {
                        if (emptyState) emptyState.style.display = 'block';
                        return;
                    }
                    reminders.forEach(function(r) {
                        var isDone = r.status === 'done';
                        var card = document.createElement('div');
                        card.className = 'reminder-list-card' + (isDone ? ' reminder-done' : '');
                        card.dataset.id = r.id;
                        card.innerHTML =
                            '<div class="rlc-left">' +
                                '<button class="rlc-check-btn' + (isDone ? ' is-done' : '') + '" title="' + (isDone ? 'Done' : 'Mark done') + '" onclick="markReminderDone(' + leadId + ',' + r.id + ',this)">' +
                                    '<i class="fi fi-rr-check"></i>' +
                                '</button>' +
                            '</div>' +
                            '<div class="rlc-body">' +
                                '<div class="rlc-date' + (isDone ? ' rlc-date-done' : '') + '"><i class="fi fi-rr-calendar" style="margin-right:4px;"></i>' + escapeHtml(r.remind_at_human) + '</div>' +
                                (r.details ? '<div class="rlc-details">' + escapeHtml(r.details) + '</div>' : '') +
                            '</div>' +
                            '<button class="rlc-del-btn" title="Delete" onclick="deleteReminder(' + leadId + ',' + r.id + ')"><i class="fi fi-rr-trash"></i></button>';
                        container.appendChild(card);
                    });
                }
            });
        }
        window.loadLeadReminders = loadLeadReminders;

        /* ── Reports tab ────────────────────────────────────────────────
           Every outcome reported on this lead, from all three producers:
           completed call followups, completed WhatsApp followups, and reports
           logged straight from the composer. The server merges them —
           /leads/{id}/reports reads one table.

           Paged 20 at a time like the Followups tab, so a lead worked for years
           never pulls its whole report history in one response. This list reads
           newest → oldest, so "Load older reports" appends below rather than
           prepending; filtering is server-side, otherwise a filter would only
           ever search the pages already loaded. */
        var REPORTS_PAGE_SIZE = 20;
        var _reportsFilter    = 'all';
        var _reportsPage      = 0;      // highest page loaded so far
        var _reportsHasMore   = false;
        var _reportsLoading   = false;
        var _reportsLeadId    = null;
        var _reportsReqToken  = 0;      // guards against stale responses (lead switch / filter change)
        var _reportsRendered  = 0;      // rows on screen, for the empty-state decision
        var _reportsLastLabel = null;   // last date header written, to avoid repeating it across pages

        function updateReportsBadge(grandTotal) {
            var badge = document.getElementById('reportsTabBadge');
            if (!badge) return;
            if (grandTotal > 0) {
                badge.textContent = grandTotal;
                badge.style.display = '';
            } else {
                badge.style.display = 'none';
            }
        }

        function showReportsLoading(on) {
            var el = document.getElementById('reportsLoading');
            if (el) el.style.display = on ? 'block' : 'none';
        }

        function updateReportsLoadMore() {
            var wrap = document.getElementById('reportsLoadMoreWrap');
            var btn  = document.getElementById('reportsLoadMoreBtn');
            if (!wrap) return;
            if (_reportsHasMore) {
                wrap.style.display = '';
                if (btn) {
                    btn.disabled = _reportsLoading;
                    btn.textContent = _reportsLoading ? 'Loading…' : 'Load older reports';
                }
            } else {
                wrap.style.display = 'none';
            }
        }

        function buildReportCard(r) {
            var isWa = r.channel === 'whatsapp';
            var channelIcon = isWa
                ? '<i class="fa-brands fa-whatsapp" style="color:#25d366;"></i>'
                : '<i class="fi fi-rr-phone-call" style="color:var(--bs-primary);"></i>';
            var when = r.reported_at || r.created_at_full;
            var whenLabel = formatLogDate(when) + ' ' + formatLogTime(when);
            var sourceLabel = r.source === 'manual' ? 'Standalone' : 'Followup';

            var outcomeChip = r.outcome_type
                ? '<span class="report-chip report-chip-outcome">' + escapeHtml(r.outcome_type) + '</span>'
                : '<span class="report-chip report-chip-outcome report-no-outcome">No type recorded</span>';

            return '<div class="report-list-card ' + (isWa ? 'is-whatsapp' : 'is-call') + '">' +
                '<div class="report-list-card-icon">' + channelIcon + '</div>' +
                '<div class="report-list-card-body">' +
                '<div class="report-list-card-meta">' +
                '<span>' + escapeHtml(whenLabel) + '</span>' +
                '<span>&middot;</span>' +
                '<span>' + escapeHtml(r.user) + '</span>' +
                '<span class="report-source-tag">' + sourceLabel + '</span>' +
                '</div>' +
                '<div class="report-card-chips">' +
                '<span class="report-chip ' + (isWa ? 'report-chip-whatsapp' : 'report-chip-call') + '">' +
                (isWa ? 'WhatsApp' : 'Call') + '</span>' +
                outcomeChip +
                '</div>' +
                (r.report_note
                    ? '<div class="report-list-card-note">' + escapeHtml(r.report_note) + '</div>'
                    : '') +
                (r.followup_title
                    ? '<div class="report-list-card-source-line">From followup: ' + escapeHtml(r.followup_title) + '</div>'
                    : '') +
                '</div>' +
                '</div>';
        }

        // Date-grouped cards for one page of reports (newest → oldest). The
        // header is skipped when the batch opens on the same date the previous
        // page ended on, so a day split across two pages reads as one group.
        function buildReportRowsHtml(rows) {
            var html = '';
            rows.forEach(function(r) {
                var label = formatLogDate(r.reported_at || r.created_at_full);
                if (label !== _reportsLastLabel) {
                    html += '<div class="activity-date-group"><span class="activity-date-label">' +
                        escapeHtml(label) + '</span></div>';
                    _reportsLastLabel = label;
                }
                html += buildReportCard(r);
            });
            return html;
        }

        // 'init'  → clear and render the newest page.
        // 'older' → append the next page below, leaving the viewport alone.
        function fetchReportsPage(page, mode) {
            var leadId = _reportsLeadId || window._currentLeadId;
            if (!leadId) return;
            if (mode === 'older' && (_reportsLoading || !_reportsHasMore)) return;

            var token     = _reportsReqToken;
            var container = document.getElementById('reportsListContainer');
            var empty     = document.getElementById('reportsEmptyState');
            var emptyText = document.getElementById('reportsEmptyText');
            var chip      = document.getElementById('reportsCountChip');
            if (!container) return;

            var params = { page: page };
            if (_reportsFilter === 'manual') {
                params.source = 'manual';
            } else if (_reportsFilter !== 'all') {
                params.channel = _reportsFilter;
            }

            _reportsLoading = true;
            if (mode === 'init') { showReportsLoading(true); if (empty) empty.style.display = 'none'; }
            updateReportsLoadMore();

            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/reports',
                type: 'GET',
                data: params,
                headers: { 'Accept': 'application/json' },
                success: function(res) {
                    if (token !== _reportsReqToken) return;   // stale: lead or filter changed

                    var rows = (res && res.reports) ? res.reports : [];
                    _reportsPage    = (res && res.page) ? res.page : page;
                    _reportsHasMore = !!(res && res.has_more);

                    updateReportsBadge(res && typeof res.grand_total === 'number' ? res.grand_total : 0);

                    if (chip) {
                        var total = (res && typeof res.total === 'number') ? res.total : rows.length;
                        chip.textContent = total ? total + (total === 1 ? ' report' : ' reports') : '';
                        chip.style.display = total ? '' : 'none';
                    }

                    if (mode === 'init') {
                        showReportsLoading(false);
                        _reportsRendered  = rows.length;
                        _reportsLastLabel = null;
                        container.innerHTML = buildReportRowsHtml(rows);

                        if (rows.length === 0) {
                            if (emptyText) {
                                emptyText.textContent = (res && res.grand_total > 0)
                                    ? 'No reports match this filter.'
                                    : 'No reports submitted for this lead yet.';
                            }
                            if (empty) empty.style.display = 'block';
                        } else if (empty) {
                            empty.style.display = 'none';
                        }
                    } else {
                        _reportsRendered += rows.length;
                        container.insertAdjacentHTML('beforeend', buildReportRowsHtml(rows));
                    }
                },
                error: function() {
                    if (token !== _reportsReqToken) return;
                    if (mode === 'init') {
                        showReportsLoading(false);
                        if (_reportsRendered === 0 && empty) empty.style.display = 'block';
                    }
                },
                complete: function() {
                    if (token !== _reportsReqToken) return;
                    _reportsLoading = false;
                    updateReportsLoadMore();
                }
            });
        }

        // Opening (or refreshing) the tab: reset paging and pull the newest page.
        function loadLeadReports(leadId) {
            if (!leadId) return;
            if (!document.getElementById('reportsListContainer')) return;

            _reportsReqToken++;
            _reportsPage      = 0;
            _reportsHasMore   = false;
            _reportsLoading   = false;
            _reportsRendered  = 0;
            _reportsLastLabel = null;
            _reportsLeadId    = leadId;

            fetchReportsPage(1, 'init');
        }
        window.loadLeadReports = loadLeadReports;

        function loadMoreReports() {
            if (_reportsLoading || !_reportsHasMore) return;
            fetchReportsPage(_reportsPage + 1, 'older');
        }
        window.loadMoreReports = loadMoreReports;

        /* A filter belongs to the lead being looked at, so opening another one
           starts back on All. Deliberately not done inside loadLeadReports —
           that also runs on refresh and on the filter chips themselves. */
        window.resetReportsFilter = function() {
            _reportsFilter = 'all';
            document.querySelectorAll('.reports-filter-btn').forEach(function(b) {
                b.classList.toggle('is-active', b.getAttribute('data-report-filter') === 'all');
            });
        };

        /* Delegated so it survives the view being re-rendered. Vanilla rather
           than jQuery: this runs at parse time, before jQuery is guaranteed.
           Changing the filter restarts at page 1 — the server does the
           filtering, so this has to refetch rather than sift what is loaded. */
        document.addEventListener('click', function(e) {
            var btn = e.target.closest ? e.target.closest('.reports-filter-btn') : null;
            if (!btn) return;
            var next = btn.getAttribute('data-report-filter');
            if (next === _reportsFilter) return;

            document.querySelectorAll('.reports-filter-btn').forEach(function(b) {
                b.classList.remove('is-active');
            });
            btn.classList.add('is-active');
            _reportsFilter = next;
            loadLeadReports(_reportsLeadId || window._currentLeadId);
        });

        window.markReminderDone = function(leadId, reminderId, btn) {
            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/reminders/' + reminderId + '/done',
                type: 'PATCH',
                data: { _token: '{{ csrf_token() }}' },
                success: function(res) {
                    if (res.success) loadLeadReminders(leadId);
                }
            });
        };

        window.deleteReminder = function(leadId, reminderId) {
            Swal.fire({
                title: 'Delete Reminder?',
                text: 'This reminder will be permanently deleted.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, delete it!'
            }).then(function(result) {
                if (!result.isConfirmed) return;
                jQuery.ajax({
                    url: '{{ url('leads') }}/' + leadId + '/reminders/' + reminderId,
                    type: 'DELETE',
                    data: { _token: '{{ csrf_token() }}' },
                    success: function(res) {
                        if (res.success) {
                            Swal.fire({ icon: 'success', title: 'Deleted!', timer: 1200, showConfirmButton: false });
                            loadLeadReminders(leadId);
                            refreshUnifiedTimelineFeeds();
                        }
                    }
                });
            });
        };

        function loadLeadOrders(leadId) {
            if (!leadId) return;
            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/orders',
                type: 'GET',
                success: function(res) {
                    if (res.success) {
                        renderOrderList(res.orders);
                        updateOrderTotal(res.total);
                    }
                },
                error: function() {}
            });
        }
        window.loadLeadOrders = loadLeadOrders;

        function renderOrderList(orders) {
            var wrap = document.getElementById('orderListWrap');
            var empty = document.getElementById('orderListEmpty');
            if (!orders || orders.length === 0) {
                wrap.innerHTML = '';
                wrap.appendChild(empty);
                empty.style.display = 'block';
                return;
            }
            empty.style.display = 'none';
            var html = '';
            orders.forEach(function(o) {
                html += '<div class="order-list-item" id="order-item-' + o.id + '">' +
                    '<div class="order-list-item-info">' +
                    '<span class="order-list-item-invoice">' + escapeHtml(o.invoice_id) + '</span>' +
                    '<span class="order-list-item-date">' + escapeHtml(o.date) + '</span>' +
                    '</div>' +
                    '<span class="order-list-item-value">₹' + parseFloat(o.order_value).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + '</span>' +
                    '<button class="order-list-item-delete" title="Delete" onclick="deleteLeadOrder(' + o.id + ')">✕</button>' +
                    '</div>';
            });
            wrap.innerHTML = html;
        }

        function updateOrderTotal(total) {
            var formatted = '₹' + parseFloat(total || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            var el = document.getElementById('orderTotalValue');
            if (el) el.textContent = formatted;
            var contactEl = document.getElementById('contactTabOrderTotal');
            if (contactEl) contactEl.textContent = formatted;
            var contactRow = document.getElementById('contactTabOrderTotalRow');
            if (contactRow) contactRow.style.display = parseFloat(total || 0) > 0 ? '' : 'none';
        }

        function deleteLeadOrder(orderId) {
            var leadId = window._currentLeadId;
            if (!leadId) return;
            if (!confirm('Delete this order?')) return;
            jQuery.ajax({
                url: '{{ url('leads') }}/' + leadId + '/orders/' + orderId,
                type: 'POST',
                data: { _method: 'DELETE', _token: '{{ csrf_token() }}' },
                success: function(res) {
                    if (res.success) {
                        var item = document.getElementById('order-item-' + orderId);
                        if (item) item.remove();
                        updateOrderTotal(res.total);
                        var wrap = document.getElementById('orderListWrap');
                        if (wrap && wrap.querySelectorAll('.order-list-item').length === 0) {
                            var empty = document.getElementById('orderListEmpty');
                            if (empty) { empty.style.display = 'block'; wrap.appendChild(empty); }
                        }
                    }
                },
                error: function() { alert('Error deleting order'); }
            });
        }
        window.deleteLeadOrder = deleteLeadOrder;

        document.addEventListener('DOMContentLoaded', function() {
            var btn = document.getElementById('btnSaveOrder');
            if (btn) {
                btn.addEventListener('click', function() {
                    var leadId = window._currentLeadId;
                    if (!leadId) return;
                    var invoiceId = document.getElementById('orderInvoiceId').value.trim();
                    var orderValue = document.getElementById('orderValue').value.trim();
                    var orderDate = document.getElementById('orderDate').value;
                    if (!invoiceId || !orderValue || !orderDate) {
                        alert('Please fill in all order fields (Invoice ID, Order Value, Date).');
                        return;
                    }
                    btn.disabled = true;
                    btn.textContent = 'Saving...';
                    jQuery.ajax({
                        url: '{{ url('leads') }}/' + leadId + '/orders',
                        type: 'POST',
                        data: {
                            invoice_id: invoiceId,
                            order_value: orderValue,
                            date: orderDate,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(res) {
                            btn.disabled = false;
                            btn.textContent = 'Save Order';
                            if (res.success) {
                                document.getElementById('orderInvoiceId').value = '';
                                document.getElementById('orderValue').value = '';
                                document.getElementById('orderDate').value = '';
                                var wrap = document.getElementById('orderListWrap');
                                var empty = document.getElementById('orderListEmpty');
                                if (empty) empty.style.display = 'none';
                                var o = res.order;
                                var item = document.createElement('div');
                                item.className = 'order-list-item';
                                item.id = 'order-item-' + o.id;
                                item.innerHTML =
                                    '<div class="order-list-item-info">' +
                                    '<span class="order-list-item-invoice">' + escapeHtml(o.invoice_id) + '</span>' +
                                    '<span class="order-list-item-date">' + escapeHtml(o.date) + '</span>' +
                                    '</div>' +
                                    '<span class="order-list-item-value">₹' + parseFloat(o.order_value).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + '</span>' +
                                    '<button class="order-list-item-delete" title="Delete" onclick="deleteLeadOrder(' + o.id + ')">✕</button>';
                                wrap.insertBefore(item, wrap.firstChild);
                                updateOrderTotal(res.total);
                            }
                        },
                        error: function(xhr) {
                            btn.disabled = false;
                            btn.textContent = 'Save Order';
                            var msg = 'Error saving order';
                            if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                            alert(msg);
                        }
                    });
                });
            }
        });

    })();
</script>

{{-- ------------------------------------------------------------------------
     Website activity — what the shopper did on the connected site.

     Rendered from lead.website_activity, which the API has already flattened
     into label/value pairs, so this only has to lay it out. Everything is
     escaped on the way in: these strings come from an outside website and are
     never trusted as markup.
------------------------------------------------------------------------- --}}
<style>
    .lwa-box { border: 1px solid var(--bs-border-color); border-radius: 8px; margin-top: 8px; overflow: hidden; }
    .lwa-head { display: flex; align-items: center; gap: 6px; padding: 6px 10px;
                background: rgba(var(--bs-primary-rgb), 0.07); font-size: 0.72rem; font-weight: 600; color: var(--bs-primary); }
    .lwa-body { padding: 8px 10px; }
    .lwa-row { display: flex; gap: 8px; font-size: 0.72rem; padding: 2px 0; }
    .lwa-row .k { color: var(--bs-secondary-color); min-width: 92px; flex-shrink: 0; }
    .lwa-row .v { color: var(--bs-body-color); word-break: break-word; }
    .lwa-product { display: flex; align-items: flex-start; gap: 8px; margin-top: 8px; padding: 8px;
                   border-radius: 6px; background: var(--bs-tertiary-bg); }
    .lwa-product .nm { font-size: 0.74rem; font-weight: 600; line-height: 1.3; }
    .lwa-product .meta { font-size: 0.68rem; color: var(--bs-secondary-color); margin-top: 2px; }
    .lwa-pill { font-size: 0.62rem; padding: 1px 6px; border-radius: 999px; white-space: nowrap; }
    .lwa-pill.ok  { background: rgba(25, 135, 84, 0.14); color: #198754; }
    .lwa-pill.new { background: rgba(255, 193, 7, 0.18); color: #997404; }
    .lwa-products-head { font-size: 0.68rem; font-weight: 600; color: var(--bs-secondary-color);
                         margin-top: 8px; text-transform: uppercase; letter-spacing: 0.03em; }
    .lwa-latest { font-size: 0.6rem; font-weight: 600; color: var(--bs-primary); margin-left: 5px;
                  text-transform: uppercase; letter-spacing: 0.03em; }
</style>
<script>
    window.renderWebsiteActivity = function (activity) {
        var box = document.getElementById('leadWebsiteActivity');
        if (!box) return;

        if (!activity || !activity.length) {
            box.style.display = 'none';
            box.innerHTML = '';
            return;
        }

        var esc = function (s) {
            return String(s === null || s === undefined ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
        };

        var html = activity.map(function (site) {
            var rows = (site.fields || []).map(function (f) {
                return '<div class="lwa-row"><span class="k">' + esc(f.label) + '</span>' +
                       '<span class="v">' + esc(f.value) + '</span></div>';
            }).join('');

            /* Every product they touched, newest first. The list keeps growing
               even while the stage stays put, which is the point: a shopper who
               added three more items after the cart event still shows all four. */
            var items = site.products && site.products.length
                ? site.products
                : (site.product ? [site.product] : []);

            var product = items.map(function (item, index) {
                var known = item.in_catalogue;
                var bits = [];
                if (item.sku) bits.push('SKU ' + esc(item.sku));
                if (item.sale_price) bits.push('&#8377;' + esc(item.sale_price));

                return '<div class="lwa-product">' +
                        '<i class="fi fi-rr-box" style="color:var(--bs-primary);margin-top:2px;"></i>' +
                        '<div style="flex:1;min-width:0;">' +
                            '<div class="nm">' + esc(item.name) +
                                (index === 0 && items.length > 1 ? '<span class="lwa-latest">latest</span>' : '') +
                            '</div>' +
                            (bits.length ? '<div class="meta">' + bits.join(' &middot; ') + '</div>' : '') +
                        '</div>' +
                        '<span class="lwa-pill ' + (known ? 'ok' : 'new') + '">' +
                            (known ? 'in catalogue' : 'added to catalogue') +
                        '</span>' +
                    '</div>';
            }).join('');

            if (items.length > 1) {
                product = '<div class="lwa-products-head">' + items.length + ' products viewed or added</div>' + product;
            }

            return '<div class="lwa-box">' +
                       '<div class="lwa-head">' +
                           '<i class="fi fi-rr-globe"></i>' + esc(site.website) +
                           (site.last_seen ? '<span style="margin-left:auto;font-weight:400;color:var(--bs-secondary-color);">' +
                               esc(site.last_seen) + '</span>' : '') +
                       '</div>' +
                       '<div class="lwa-body">' + rows + product + '</div>' +
                   '</div>';
        }).join('');

        box.innerHTML = html;
        box.style.display = '';
    };
</script>
