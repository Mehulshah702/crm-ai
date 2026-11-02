@extends('admin.layouts.admin')

@section('title', isset($automation) ? 'Edit Reply Rule' : 'Create Reply Rule')

@push('css')
<style>
/* ── Full-height builder shell (mirrors the Stage Change Rule builder) ── */
.app-wrapper {
    margin-top: var(--app-header-height, 80px) !important;
    height: calc(100vh - var(--app-header-height, 80px));
    min-height: 0;
    overflow: hidden;
    padding-top: 0;
    padding-bottom: 0;
}
/* The footer would push the page past 100vh, causing a window scroll that slides
   the toolbar up over the fixed header. Hidden on this builder page only — this
   pushed <style> is scoped to this view. */
.footer-wrapper { display: none; }
.app-wrapper > .container-fluid { height: 100%; }
#replyRuleForm { height: 100%; }

.ra-builder-page {
    display: flex;
    flex-direction: column;
    /* Tied to the viewport directly so it doesn't depend on the percentage-height
       chain through the <form>, whose height is otherwise auto. */
    height: calc(100vh - var(--app-header-height, 80px));
    overflow: hidden;
}
.ra-builder-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: nowrap;
    padding: 10px 20px;
    border-bottom: 1px solid var(--bs-border-color);
    background: var(--bs-body-bg);
    flex-shrink: 0;
    z-index: 20;
}
.ra-builder-toolbar > div { min-width: 0; }
.ra-toolbar-actions { flex-shrink: 0; }
.ra-rule-name {
    min-width: 220px;
    border: 1px solid var(--bs-border-color);
    border-radius: 8px;
    padding: 6px 12px;
    font-size: .85rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
}
.ra-rule-name:focus {
    outline: none;
    border-color: #25d366;
    box-shadow: 0 0 0 3px rgba(37,211,102,.12);
}

/* ── Canvas ── */
.ra-canvas-wrap {
    flex: 1;
    overflow: auto;
    position: relative;
    background:
        radial-gradient(circle, rgba(37,211,102,.07) 1px, transparent 1px),
        var(--bs-body-bg);
    background-size: 26px 26px;
}
.ra-canvas {
    position: relative;
    min-width: 1200px;
    /* Room for the Fallback node (top:470px) fully expanded — a template with
       variable mapping and a media header makes it tall. */
    min-height: 1040px;
    padding: 60px 40px;
    transform-origin: top left;
}
.ra-node {
    position: absolute;
    z-index: 10;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.ra-node-box {
    width: 250px;
    padding: 14px 16px;
    border: 2px solid var(--bs-border-color);
    border-radius: 14px;
    background: var(--bs-secondary-bg);
    box-shadow: 0 2px 12px rgba(0,0,0,.06);
}
.ra-node-box.wide { width: 330px; }
.ra-node-head {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 10px;
}
.ra-node-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    font-size: 1rem;
}
.ra-node-type {
    font-size: .72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
}
.ra-node-title {
    font-size: .84rem;
    font-weight: 600;
    color: var(--bs-heading-color);
}
.ra-node-body label {
    display: block;
    margin-bottom: 3px;
    font-size: .71rem;
    font-weight: 600;
    color: var(--bs-secondary-color);
}
.ra-node-body .form-control,
.ra-node-body .form-select {
    border-radius: 8px;
    padding: 5px 8px;
    font-size: .78rem;
}
.ra-node-hint {
    margin-top: 5px;
    font-size: .68rem;
    line-height: 1.35;
    color: var(--bs-secondary-color);
}

.ra-node-hr {
    border: none;
    border-top: 1px dashed var(--bs-border-color);
    margin: 11px 0 9px;
}

.ra-stage-list {
    max-height: 108px;
    overflow-y: auto;
    border: 1px solid var(--bs-border-color);
    border-radius: 8px;
    padding: 6px 8px;
    background: var(--bs-body-bg);
}

.ra-stage-item {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: .74rem;
    padding: 3px 0;
}

.ra-stage-item input { margin: 0; flex-shrink: 0; }
.ra-stage-empty { font-size: .7rem; color: var(--bs-secondary-color); padding: 2px 0; }

.ra-trigger   .ra-node-box  { border-color: rgba(245,166,35,.55); }
.ra-trigger   .ra-node-icon { background: rgba(245,166,35,.15); color: #b36a00; }
.ra-trigger   .ra-node-type { color: #b36a00; }
.ra-condition .ra-node-box  { border-color: rgba(37,211,102,.55); }
.ra-condition .ra-node-icon { background: rgba(37,211,102,.14); color: #12794a; }
.ra-condition .ra-node-type { color: #12794a; }
.ra-action    .ra-node-box  { border-color: rgba(var(--bs-primary-rgb),.55); }
/* This node sits at top:20px and the Fallback node at top:470px in the same
   column. Capping the height makes their bottom/top edges a fixed 20px apart no
   matter what the content does, so the two can never overlap again — estimating
   the height from the content is what let them collide in the first place. */
.ra-action    .ra-node-box  { max-height: 430px; overflow-y: auto; }
.ra-action    .ra-node-icon { background: rgba(var(--bs-primary-rgb),.13); color: var(--bs-primary); }
.ra-action    .ra-node-type { color: var(--bs-primary); }
.ra-else      .ra-node-box  { border-color: rgba(108,117,125,.45); }
.ra-else      .ra-node-icon { background: rgba(108,117,125,.12); color: #6c757d; }
.ra-else      .ra-node-type { color: #6c757d; }

#raFlowSvg {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
    overflow: visible;
    z-index: 1;
}
.ra-flow-line { fill: none; stroke-width: 2; }
.ra-flow-main  { stroke: rgba(245,166,35,.55); marker-end: url(#raArrMain); }
.ra-flow-match { stroke: rgba(37,211,102,.6);  marker-end: url(#raArrMatch); }
.ra-flow-else  { stroke: rgba(108,117,125,.45); stroke-dasharray: 5 3; marker-end: url(#raArrElse); }

.ra-zoom-controls { display: flex; align-items: center; gap: 5px; }
.ra-zoom-btn {
    width: 28px;
    height: 28px;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    display: flex;
    align-items: center;
    justify-content: center;
}
.ra-zoom-label {
    min-width: 36px;
    text-align: center;
    color: var(--bs-secondary-color);
    font-size: .75rem;
}

/* ── Segmented toggles ── */
.ra-seg {
    display: inline-flex;
    gap: 2px;
    padding: 3px;
    border-radius: 8px;
    background: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
}
.ra-seg button {
    border: none;
    background: transparent;
    color: var(--bs-secondary-color);
    font-size: .72rem;
    font-weight: 600;
    padding: 4px 12px;
    border-radius: 6px;
    cursor: pointer;
}
.ra-seg button.on { background: #25d366; color: #fff; }

.ra-section-title {
    padding-bottom: 5px;
    margin-bottom: 8px;
    border-bottom: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    font-size: .65rem;
    font-weight: 700;
    letter-spacing: .06em;
    text-transform: uppercase;
}
.ra-edit-btn {
    width: 24px;
    height: 24px;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    background: var(--bs-body-bg);
    color: var(--bs-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-size: .7rem;
    padding: 0;
}
.ra-edit-btn:hover { background: rgba(var(--bs-primary-rgb),.1); border-color: var(--bs-primary); }

/* Safety limits — label beside its field rather than above, and one shared hint
   instead of two, so the node stays short enough to clear the Fallback below it. */
.ra-limit-grid {
    display: grid;
    grid-template-columns: auto 1fr;
    column-gap: 10px;
    row-gap: 6px;
    align-items: center;
}
.ra-limit-grid > label {
    margin-bottom: 0 !important;
    white-space: nowrap;
}
.ra-limit-row { display: flex; align-items: center; gap: 6px; }
.ra-limit-row input { width: 72px; flex-shrink: 0; }
.ra-limit-unit {
    font-size: .72rem;
    color: var(--bs-secondary-color);
}
.ra-limit-off {
    font-weight: 600;
    color: #12794a;
}
.ra-ai-off {
    margin-top: 7px;
    padding: 7px 9px;
    border: 1px solid rgba(255,193,7,.35);
    border-radius: 8px;
    background: rgba(255,193,7,.08);
    color: #8a6100;
}
.ra-ai-off code {
    color: inherit;
    background: rgba(0,0,0,.06);
    padding: 0 3px;
    border-radius: 3px;
}

/* Branch summary inside the Action node */
.ra-rule-list {
    display: flex;
    flex-direction: column;
    gap: 5px;
    /* Bounded so a long branch list scrolls rather than growing the node down
       into the Fallback node sharing this column. */
    max-height: 140px;
    overflow-y: auto;
}
.ra-rule-chip {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 5px 9px;
    border: 1px solid var(--bs-border-color);
    border-radius: 8px;
    background: var(--bs-body-bg);
    font-size: .7rem;
    color: var(--bs-body-color);
}
.ra-rule-chip .rc-when {
    font-weight: 600;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 120px;
}
.ra-rule-chip .rc-arrow { color: var(--bs-secondary-color); flex-shrink: 0; }
.ra-rule-chip .rc-send {
    color: var(--bs-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ra-rule-chip.dead { opacity: .55; border-style: dashed; }
/* An AI answer with no scenario written for it — the model has nothing to go on. */
.ra-rule-chip.undescribed {
    border-color: rgba(255,193,7,.5);
    background: rgba(255,193,7,.08);
}
.ra-rule-chip.undescribed .rc-when { color: #8a6100; font-style: italic; }
.ra-pool-note {
    margin-top: 7px;
    font-size: .67rem;
    line-height: 1.4;
    color: var(--bs-secondary-color);
}
.ra-pool-note strong { color: #12794a; }
.ra-library-card {
    padding: 10px 12px;
    border: 1px solid rgba(37,211,102,.35);
    border-radius: 10px;
    background: rgba(37,211,102,.05);
}
.ra-library-counts {
    display: flex;
    gap: 14px;
    flex-wrap: wrap;
    font-size: .74rem;
    color: var(--bs-body-color);
    margin-bottom: 6px;
}
.ra-library-counts strong { font-size: 1rem; color: #12794a; }
.ra-rule-empty {
    padding: 10px;
    border: 1px dashed var(--bs-border-color);
    border-radius: 8px;
    text-align: center;
    font-size: .7rem;
    color: var(--bs-secondary-color);
}

/* ── Branch modal ── */
.ra-modal .modal-dialog { max-width: 780px; }
.ra-modal .modal-body { max-height: 70vh; overflow-y: auto; }
.rab-card {
    border: 1px solid var(--bs-border-color);
    border-radius: 12px;
    background: var(--bs-body-bg);
    margin-bottom: 10px;
}
.rab-head {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    border-bottom: 1px solid var(--bs-border-color);
}
.rab-num {
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: rgba(37,211,102,.15);
    color: #12794a;
    font-size: .7rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
/* Looks like a heading until you touch it, then like the field it is —
   without the borderless version reading as static text. */
.rab-label {
    flex: 1;
    border: 1px solid transparent;
    border-radius: 6px;
    padding: 3px 8px;
    font-size: .8rem;
    font-weight: 600;
    background: transparent;
    color: var(--bs-body-color);
    min-width: 0;
    transition: background .15s, border-color .15s;
}
.rab-label:hover { background: var(--bs-secondary-bg); }
.rab-label:focus {
    outline: none;
    border-color: #25d366;
    background: var(--bs-body-bg);
    box-shadow: 0 0 0 3px rgba(37,211,102,.12);
}
.rab-label::placeholder { font-weight: 500; opacity: .7; }
.rab-icon-btn {
    width: 24px;
    height: 24px;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    background: var(--bs-body-bg);
    color: var(--bs-secondary-color);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: .65rem;
    padding: 0;
    flex-shrink: 0;
}
.rab-icon-btn:hover { background: var(--bs-secondary-bg); }
.rab-icon-btn.danger:hover { border-color: #dc3545; color: #dc3545; }
.rab-icon-btn:disabled { opacity: .35; cursor: not-allowed; }
/* Two columns — label, then everything that belongs to it. Hints land in the
   field column on their own, so nothing has to be padded into alignment by hand. */
.rab-body {
    padding: 14px 16px;
    display: grid;
    grid-template-columns: 104px minmax(0, 1fr);
    column-gap: 12px;
    row-gap: 11px;
    align-items: start;
}
.rab-field-label {
    grid-column: 1;
    padding-top: 6px;
    font-size: .72rem;
    font-weight: 600;
    color: var(--bs-secondary-color);
}
.rab-field {
    grid-column: 2;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 7px;
}
/* Controls that sit side by side on one line. */
.rab-inline {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.rab-body .form-control,
.rab-body .form-select { font-size: .78rem; border-radius: 7px; padding: 4px 8px; }
/* Keyword chips. The container is styled to read as one input; the real text
   field is the bare inline one that sits after the chips. */
.rab-keywords {
    flex: 1;
    min-width: 180px;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 5px;
    padding: 4px 6px;
    min-height: 31px;
    border: 1px solid var(--bs-border-color);
    border-radius: 7px;
    background: var(--bs-body-bg);
    cursor: text;
}
.rab-keywords.focused {
    border-color: #25d366;
    box-shadow: 0 0 0 3px rgba(37,211,102,.12);
}
.rab-chip {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    max-width: 100%;
    padding: 2px 3px 2px 9px;
    border-radius: 20px;
    background: rgba(37,211,102,.13);
    color: #12794a;
    font-size: .72rem;
    font-weight: 600;
}
.rab-chip > span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.rab-chip-x {
    border: none;
    background: transparent;
    color: inherit;
    font-size: .85rem;
    line-height: 1;
    padding: 0 4px;
    cursor: pointer;
    opacity: .6;
}
.rab-chip-x:hover { opacity: 1; }
/* Library message picker inside an answer */
.rab-message { flex: 1; min-width: 150px; }
.rab-new-msg-btn, .rab-save-msg, .rab-cancel-msg {
    flex-shrink: 0;
    padding: 4px 11px;
    border: 1px solid var(--bs-border-color);
    border-radius: 7px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    font-size: .74rem;
    font-weight: 600;
    cursor: pointer;
}
.rab-new-msg-btn { border-color: rgba(37,211,102,.5); color: #12794a; }
.rab-new-msg-btn:hover, .rab-save-msg:hover { background: rgba(37,211,102,.08); }
.rab-save-msg { border-color: #25d366; color: #12794a; }
.rab-new-msg {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 10px;
    border: 1px dashed rgba(37,211,102,.45);
    border-radius: 9px;
    background: rgba(37,211,102,.04);
}
.rab-new-status { font-size: .7rem; color: var(--bs-secondary-color); }
.rab-msg-preview, .ra-msg-preview {
    display: none;
    padding: 7px 9px;
    border-left: 2px solid rgba(37,211,102,.5);
    background: var(--bs-secondary-bg);
    border-radius: 0 7px 7px 0;
    font-size: .73rem;
    line-height: 1.45;
    color: var(--bs-secondary-color);
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
.ra-msg-preview { margin-top: 6px; }
.rab-chip-input {
    flex: 1;
    min-width: 92px;
    border: none;
    outline: none;
    background: transparent;
    color: var(--bs-body-color);
    font-size: .78rem;
    padding: 2px 0;
}
.rab-hint {
    font-size: .68rem;
    line-height: 1.45;
    color: var(--bs-secondary-color);
}
/* Spans both columns — notices, not fields. */
.rab-span { grid-column: 1 / -1; }
.rab-head-sep {
    width: 1px;
    height: 18px;
    background: var(--bs-border-color);
    flex-shrink: 0;
}
.rab-active-wrap {
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: .7rem;
    color: var(--bs-secondary-color);
    flex-shrink: 0;
    cursor: pointer;
    user-select: none;
}
.rab-active-wrap input { cursor: pointer; margin: 0; }
/* An inactive branch is still configurable, just visibly out of play. */
.rab-card.off .rab-body { opacity: .5; }
.rab-card.off .rab-num { background: var(--bs-secondary-bg); color: var(--bs-secondary-color); }
/* Reachable but never reached — an earlier branch already answers everything. */
.rab-card.shadowed {
    border-style: dashed;
    opacity: .6;
}
.rab-add-btn {
    width: 100%;
    padding: 9px;
    border: 1px dashed var(--bs-border-color);
    border-radius: 10px;
    background: transparent;
    color: #25d366;
    font-size: .78rem;
    font-weight: 600;
    cursor: pointer;
}
.rab-add-btn:hover { background: rgba(37,211,102,.06); border-color: rgba(37,211,102,.5); }
.rab-dead-note {
    margin-top: 6px;
    padding: 6px 9px;
    border: 1px solid rgba(255,193,7,.35);
    border-radius: 7px;
    background: rgba(255,193,7,.08);
    color: #8a6100;
    font-size: .67rem;
}

/* ── Follow-up sequence: messages a branch queues after its own answer ── */
.rab-followups {
    margin-top: 4px;
    padding-top: 12px;
    border-top: 1px dashed var(--bs-border-color);
}
.rab-followups-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 8px;
}
.rab-add-followup {
    border: 1px dashed rgba(37,211,102,.5);
    border-radius: 7px;
    background: transparent;
    color: #12794a;
    font-size: .7rem;
    font-weight: 600;
    padding: 5px 10px;
    cursor: pointer;
    flex-shrink: 0;
}
.rab-add-followup:hover { background: rgba(37,211,102,.08); }
.rab-followups-empty { display: none; }
.rfs-row {
    border: 1px solid var(--bs-border-color);
    border-radius: 9px;
    background: var(--bs-secondary-bg);
    padding: 9px 10px;
    display: flex;
    flex-direction: column;
    gap: 7px;
    margin-bottom: 7px;
}
.rfs-row:last-child { margin-bottom: 0; }
.rfs-row-head {
    display: flex;
    align-items: center;
    gap: 8px;
}
.rfs-num {
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    font-size: .64rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.rfs-row-head .ra-seg { margin-right: auto; }
.rfs-text-wrap, .rfs-template-wrap { display: flex; flex-direction: column; gap: 6px; }
.rfs-msg-preview {
    display: none;
    padding: 6px 8px;
    border-left: 2px solid rgba(37,211,102,.5);
    background: var(--bs-body-bg);
    border-radius: 0 6px 6px 0;
    font-size: .7rem;
    line-height: 1.4;
    color: var(--bs-secondary-color);
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
.rfs-delay-row {
    display: flex;
    align-items: center;
    gap: 8px;
}
.rfs-send-label {
    font-size: .68rem;
    font-weight: 600;
    color: var(--bs-secondary-color);
}

/* Variable mapping + header media (shared by branches and the fallback node) */
.ra-var-section {
    margin-top: 8px;
    padding: 10px 12px;
    background: rgba(13,110,253,.04);
    border: 1px solid rgba(13,110,253,.2);
    border-radius: 8px;
}
.ra-var-title {
    font-size: .7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #0d6efd;
    margin-bottom: 8px;
}
.ra-var-row { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; }
.ra-var-row:last-child { margin-bottom: 0; }
.ra-var-label {
    flex-shrink: 0;
    width: 108px;
    font-size: .72rem;
    font-weight: 600;
    color: var(--bs-body-color);
}
.ra-var-select, .ra-var-custom {
    flex: 1;
    min-width: 0;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    padding: 4px 8px;
    font-size: .75rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
}
.ra-var-custom { display: none; }
.ra-var-select:focus, .ra-var-custom:focus { outline: none; border-color: #0d6efd; }

.ra-media-section {
    margin-top: 10px;
    padding: 12px;
    background: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    border-left: 3px solid #25d366;
    border-radius: 10px;
}
.ra-media-title {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: .74rem;
    font-weight: 700;
    color: var(--bs-body-color);
    margin-bottom: 9px;
}
.ra-media-title i { color: #25d366; }
.ra-media-req {
    font-size: .56rem;
    font-weight: 700;
    letter-spacing: .05em;
    text-transform: uppercase;
    color: #b02a37;
    background: rgba(220,53,69,.1);
    border: 1px solid rgba(220,53,69,.25);
    border-radius: 5px;
    padding: 2px 7px;
    margin-left: auto;
}
.ra-media-row { display: flex; gap: 6px; align-items: center; }
.ra-media-row input[type="url"] {
    flex: 1;
    min-width: 0;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    padding: 4px 8px;
    font-size: .75rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
}
.ra-media-upload-btn {
    flex-shrink: 0;
    padding: 4px 12px;
    border: 1px solid #25d366;
    border-radius: 6px;
    background: rgba(37,211,102,.1);
    color: #12794a;
    font-size: .74rem;
    font-weight: 600;
    cursor: pointer;
}
.ra-media-preview {
    display: none;
    align-items: center;
    gap: 8px;
    margin-top: 8px;
    padding: 6px 8px;
    border: 1px solid var(--bs-border-color);
    border-radius: 7px;
}
.ra-media-preview.on { display: flex; }
.ra-media-thumb {
    width: 38px;
    height: 38px;
    object-fit: cover;
    border-radius: 5px;
    flex-shrink: 0;
}
.ra-media-name {
    font-size: .72rem;
    color: var(--bs-body-color);
    overflow-wrap: anywhere;
    flex: 1;
    min-width: 0;
}
.ra-media-status { font-size: .68rem; color: var(--bs-secondary-color); margin-top: 5px; }

/* Image/PDF attachment on a library message — mirrors the WhatsApp chat
   composer's own attach control so the two feel like the same feature. */
.ra-attach { margin-top: 8px; }
.ra-attach-row { display: flex; gap: 8px; }
.ra-attach-btn, .ra-attach-link-btn {
    padding: 4px 11px;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    font-size: .72rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}
.ra-attach-btn:hover, .ra-attach-link-btn:hover { border-color: #25d366; color: #12794a; }
.ra-attach-hint { font-size: .66rem; color: var(--bs-secondary-color); margin-top: 4px; }
.ra-attach-url-row { display: flex; gap: 6px; margin-top: 6px; }
.ra-attach-url-row input[type="url"] {
    flex: 1;
    min-width: 0;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    padding: 4px 8px;
    font-size: .75rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
}
.ra-attach-url-row button {
    flex-shrink: 0;
    padding: 4px 10px;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    font-size: .72rem;
    font-weight: 600;
    cursor: pointer;
}
.ra-attach-preview {
    display: none;
    align-items: center;
    gap: 8px;
    margin-top: 6px;
    padding: 6px 8px;
    border: 1px solid var(--bs-border-color);
    border-radius: 7px;
}
.ra-attach-thumb {
    width: 34px;
    height: 34px;
    object-fit: cover;
    border-radius: 5px;
    flex-shrink: 0;
}
.ra-attach-icon {
    width: 34px;
    height: 34px;
    flex-shrink: 0;
    border-radius: 5px;
    background: rgba(224,46,46,.1);
    color: #e02e2e;
    display: none;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
}
.ra-attach-name { font-size: .72rem; color: var(--bs-body-color); overflow-wrap: anywhere; flex: 1; min-width: 0; }
.ra-attach-remove {
    flex-shrink: 0;
    width: 20px;
    height: 20px;
    border: none;
    border-radius: 50%;
    background: rgba(0,0,0,.07);
    color: var(--bs-secondary-color);
    font-size: .9rem;
    line-height: 1;
    cursor: pointer;
}
.ra-attach-remove:hover { background: rgba(224,46,46,.14); color: #e02e2e; }
.ra-attach-status { font-size: .68rem; color: var(--bs-secondary-color); margin-top: 4px; }

.ra-errors {
    margin: 10px 20px 0;
    padding: 10px 14px;
    border: 1px solid rgba(220,53,69,.3);
    border-radius: 10px;
    background: rgba(220,53,69,.06);
    color: #b02a37;
    font-size: .78rem;
}
.ra-errors ul { margin: 4px 0 0; padding-left: 18px; }
</style>
@endpush

@section('content')
@php
    $isEdit = isset($automation);

    $matchMode      = old('match_mode',      $isEdit ? $automation->match_mode      : 'keyword');
    $fallbackAction = old('fallback_action', $isEdit ? $automation->fallback_action : 'none');

    // The builder rebuilds its branch cards from this JSON, so the shape has to
    // match exactly what the modal serialises back into reply_rules.
    $existingRules = $isEdit
        ? $automation->rules->map(fn ($r) => [
            'label'             => $r->label,
            'ai_hint'           => $r->ai_hint,
            'match_type'        => $r->match_type,
            'keywords'          => $r->keywords ?? [],
            'action_type'       => $r->action_type,
            'reply_template'    => $r->reply_template_id,
            'variable_mappings' => $r->variable_mappings,
            'header_media_url'  => $r->header_media_url,
            'header_media_name' => $r->header_media_name,
            'reply_message'     => $r->reply_message_id,
            'delay_value'       => $r->delay_value,
            'delay_unit'        => $r->delay_unit,
            'is_active'         => (bool) $r->is_active,
            // Scheduled follow-ups queued after this branch's own answer —
            // same shape minus the matcher fields, which a step has none of.
            'steps'             => $r->steps->map(fn ($s) => [
                'action_type'       => $s->action_type,
                'reply_template'    => $s->reply_template_id,
                'variable_mappings' => $s->variable_mappings,
                'header_media_url'  => $s->header_media_url,
                'header_media_name' => $s->header_media_name,
                'reply_message'     => $s->reply_message_id,
                'delay_value'       => $s->delay_value,
                'delay_unit'        => $s->delay_unit,
            ])->toArray(),
        ])->toJson()
        : '[]';

    // The picker's <select> uses one combined value ("sales:5" / "datasource:3"),
    // matching StageChangeRuleController's trigger pipeline picker — so the
    // stored type + id need combining back into that same shape here.
    $oldPipelineType = old('pipeline_type', $isEdit ? $automation->pipeline_type : null);
    $oldPipelineId   = old('pipeline_id',   $isEdit ? $automation->pipeline_id   : null);
    $selectedPipelineValue = ($oldPipelineType && $oldPipelineId) ? "{$oldPipelineType}:{$oldPipelineId}" : null;

    $oldStageIdsJson = old('stage_ids');
    $selectedStageIds = $oldStageIdsJson
        ? (json_decode($oldStageIdsJson, true) ?: [])
        : ($isEdit ? ($automation->stage_ids ?? []) : []);
@endphp

<form id="replyRuleForm"
      method="POST"
      action="{{ $isEdit ? route('admin.reply-automations.update', $automation) : route('admin.reply-automations.store') }}">
    @csrf
    @if($isEdit) @method('PUT') @endif

    <input type="hidden" name="name"           id="hiddenName"        value="{{ old('name', $isEdit ? $automation->name : 'Untitled Reply Rule') }}">
    <input type="hidden" name="status"         id="hiddenStatus"      value="{{ old('status', $isEdit ? $automation->status : 'active') }}">
    <input type="hidden" name="match_mode"     id="hiddenMatchMode"   value="{{ $matchMode }}">
    <input type="hidden" name="fallback_action" id="hiddenFallbackAction" value="{{ $fallbackAction }}">
    <input type="hidden" name="reply_rules"    id="hiddenReplyRules"  value="{{ old('reply_rules', $existingRules) }}">
    <input type="hidden" name="fallback_variable_mappings" id="hiddenFallbackMappings"
           value="{{ old('fallback_variable_mappings', $isEdit && $automation->fallback_variable_mappings ? json_encode($automation->fallback_variable_mappings) : '') }}">
    <input type="hidden" name="fallback_header_media_url"  id="hiddenFallbackMediaUrl"
           value="{{ old('fallback_header_media_url', $isEdit ? $automation->fallback_header_media_url : '') }}">
    <input type="hidden" name="fallback_header_media_name" id="hiddenFallbackMediaName"
           value="{{ old('fallback_header_media_name', $isEdit ? $automation->fallback_header_media_name : '') }}">

<div class="ra-builder-page">
    <div class="ra-builder-toolbar">
        <div class="ra-toolbar-actions d-flex align-items-center gap-3">
            <a href="{{ route('admin.reply-automations.index') }}" class="btn btn-white btn-sm btn-shadow waves-effect">
                <i class="fi fi-rr-arrow-left me-1"></i> Back
            </a>
            <input type="text" class="ra-rule-name" id="ruleNameInput" maxlength="255"
                   value="{{ old('name', $isEdit ? $automation->name : 'Untitled Reply Rule') }}" aria-label="Reply rule name">
            <select class="form-select form-select-sm" id="ruleStatusSelect"
                    style="width:auto;border-radius:8px;font-size:.8rem;" aria-label="Status">
                <option value="active" {{ old('status', $isEdit ? $automation->status : 'active') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="draft"  {{ old('status', $isEdit ? $automation->status : 'active') === 'draft'  ? 'selected' : '' }}>Draft</option>
            </select>
        </div>

        <div class="d-flex align-items-center gap-3 flex-wrap">
            <div class="ra-zoom-controls">
                <button type="button" class="ra-zoom-btn" id="raZoomOut" aria-label="Zoom out"><i class="fi fi-rr-minus-small"></i></button>
                <span class="ra-zoom-label" id="raZoomLabel">100%</span>
                <button type="button" class="ra-zoom-btn" id="raZoomIn" aria-label="Zoom in"><i class="fi fi-rr-plus-small"></i></button>
            </div>
            <button type="submit" class="btn btn-primary btn-sm waves-effect waves-light" id="saveRuleBtn">
                <i class="fi fi-rr-disk me-1"></i> Save Reply Rule
            </button>
        </div>
    </div>

    @if($errors->any())
        <div class="ra-errors">
            <strong>Fix these before saving:</strong>
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(!$hasWhatsappAccount)
        <div class="ra-errors" style="border-color:rgba(255,193,7,.4);background:rgba(255,193,7,.08);color:#8a6100;">
            No active WhatsApp account is configured, so nothing can be sent yet. Add your credentials from
            <strong>Connect Website &rsaquo; WhatsApp Accounts</strong> first.
        </div>
    @endif

    <div class="ra-canvas-wrap">
        <div class="ra-canvas" id="raCanvas">
            <svg id="raFlowSvg" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <marker id="raArrMain" markerWidth="8" markerHeight="6" refX="7" refY="3" orient="auto">
                        <polygon points="0 0,8 3,0 6" fill="rgba(245,166,35,.55)" />
                    </marker>
                    <marker id="raArrMatch" markerWidth="8" markerHeight="6" refX="7" refY="3" orient="auto">
                        <polygon points="0 0,8 3,0 6" fill="rgba(37,211,102,.6)" />
                    </marker>
                    <marker id="raArrElse" markerWidth="8" markerHeight="6" refX="7" refY="3" orient="auto">
                        <polygon points="0 0,8 3,0 6" fill="rgba(108,117,125,.45)" />
                    </marker>
                </defs>
            </svg>

            {{-- ───────── Trigger ───────── --}}
            <div class="ra-node ra-trigger" id="raTriggerNode" style="left:20px; top:210px;">
                <div class="ra-node-box">
                    <div class="ra-node-head">
                        <div class="ra-node-icon"><i class="fi fi-rr-comment-alt"></i></div>
                        <div>
                            <div class="ra-node-type">Trigger</div>
                            <div class="ra-node-title">Customer replies</div>
                        </div>
                    </div>
                    <div class="ra-node-body">
                        <label>To this template</label>
                        <select class="form-select form-select-sm" id="raTrigger" name="trigger_template_id">
                            <option value="">— Any message —</option>
                        </select>
                        <div class="ra-node-hint" id="raTriggerHint"></div>
                        <button type="button" class="btn btn-white btn-sm btn-shadow waves-effect mt-2"
                                id="raSyncBtn" style="font-size:.72rem;">
                            <i class="fi fi-rr-refresh me-1"></i> Sync templates
                        </button>
                        <div id="raSyncStatus" style="font-size:.68rem; color:var(--bs-secondary-color); margin-top:5px;"></div>

                        <hr class="ra-node-hr">

                        <label>Only for leads/contacts in <span class="text-muted" style="font-weight:400;">(optional)</span></label>
                        <select class="form-select form-select-sm" id="raPipeline">
                            <option value="">— Any pipeline —</option>
                            @if($pipelines->isNotEmpty())
                                <optgroup label="Sales Pipelines">
                                    @foreach($pipelines as $pipeline)
                                        <option value="{{ $pipeline['id'] }}">{{ $pipeline['name'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if($dataSourcePipelines->isNotEmpty())
                                <optgroup label="Data Source Pipelines">
                                    @foreach($dataSourcePipelines as $pipeline)
                                        <option value="{{ $pipeline['id'] }}">{{ $pipeline['name'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>

                        <div id="raStageWrap" style="display:none; margin-top:8px;">
                            <label>Stages</label>
                            <div class="ra-stage-list" id="raStageList"></div>
                        </div>

                        <div class="ra-node-hint" id="raScopeHint">
                            Every reply is handled, regardless of which pipeline or stage the lead is in.
                        </div>
                        <input type="hidden" name="pipeline_type" id="hiddenPipelineType" value="">
                        <input type="hidden" name="pipeline_id"   id="hiddenPipelineId"   value="">
                        <input type="hidden" name="stage_ids"     id="hiddenStageIds"     value="">
                    </div>
                </div>
            </div>

            {{-- ───────── Condition ───────── --}}
            <div class="ra-node ra-condition" id="raConditionNode" style="left:330px; top:170px;">
                <div class="ra-node-box">
                    <div class="ra-node-head">
                        <div class="ra-node-icon"><i class="fi fi-rr-equals"></i></div>
                        <div>
                            <div class="ra-node-type">Condition</div>
                            <div class="ra-node-title">Read what they wrote</div>
                        </div>
                    </div>
                    <div class="ra-node-body">
                        <label>How to decide</label>
                        <div class="ra-seg" id="raModeSeg">
                            <button type="button" data-val="keyword">Keywords</button>
                            <button type="button" data-val="ai">AI</button>
                        </div>

                        <div id="raAiWrap" style="display:none; margin-top:9px;">
                            <label>What should the AI do?</label>
                            <textarea class="form-control form-control-sm" name="ai_instructions" id="raAiInstructions"
                                      rows="3" maxlength="2000"
                                      placeholder="e.g. Pick the branch that matches the customer's intent. Treat anything positive as interested.">{{ old('ai_instructions', $isEdit ? $automation->ai_instructions : '') }}</textarea>
                            @if($aiReplyConfigured)
                                <div class="ra-node-hint">
                                    AI selection is connected. It reads the customer's reply and picks one
                                    of the answers below; if the call fails it falls back to any keywords
                                    those answers still carry.
                                </div>
                            @else
                                <div class="ra-node-hint ra-ai-off">
                                    <strong>AI selection is not connected yet.</strong> You can set the answers up
                                    now, but until a model is wired into <code>AiReplyResolver::callModel()</code>
                                    this rule falls back to keyword matching — and answers with no keywords
                                    will not be chosen at all.
                                </div>
                            @endif
                        </div>

                        <div class="ra-node-hint" id="raModeHint"></div>
                    </div>
                </div>
            </div>

            {{-- ───────── Action (a branch matched) ───────── --}}
            <div class="ra-node ra-action" id="raActionNode" style="left:740px; top:20px;">
                <div class="ra-node-box wide">
                    <div class="ra-node-head">
                        <div class="ra-node-icon"><i class="fi fi-rr-paper-plane"></i></div>
                        <div>
                            <div class="ra-node-type">Action</div>
                            <div class="ra-node-title">Send the answer</div>
                        </div>
                    </div>
                    <div class="ra-node-body">
                        {{-- Keyword mode configures branches here. AI mode has none:
                             the model is shown the whole library and names the answer
                             itself, so this collapses to a description of the library. --}}
                        <div id="raKeywordAnswers">
                            <div class="ra-section-title d-flex align-items-center justify-content-between">
                                <span id="raBranchesTitle">Reply branches</span>
                                <button type="button" class="ra-edit-btn" id="raEditRulesBtn" title="Configure reply branches">
                                    <i class="fi fi-rr-pencil"></i>
                                </button>
                            </div>
                            <div class="ra-rule-list" id="raRuleSummary"></div>
                            <div class="ra-pool-note" id="raPoolNote" style="display:none;"></div>
                        </div>

                        <div id="raAiAnswers" style="display:none;">
                            <div class="ra-section-title">Answer library</div>
                            <div class="ra-library-card">
                                <div class="ra-library-counts">
                                    <span><strong>{{ $libraryCounts['messages'] }}</strong> saved {{ \Illuminate\Support\Str::plural('message', $libraryCounts['messages']) }}</span>
                                    <span><strong>{{ $libraryCounts['templates'] }}</strong> {{ \Illuminate\Support\Str::plural('template', $libraryCounts['templates']) }}</span>
                                </div>
                                <div class="ra-node-hint">
                                    The AI reads the customer's reply and sends <strong>exactly one</strong> of these,
                                    unchanged. Nothing is configured per rule — add to the library and every AI rule
                                    can use it straight away.
                                </div>
                                <a href="{{ route('admin.reply-automations.messages') }}" target="_blank"
                                   class="btn btn-white btn-sm btn-shadow waves-effect mt-2" style="font-size:.72rem;">
                                    <i class="fi fi-rr-comment-alt me-1"></i> Manage library
                                </a>
                            </div>
                            @if(($libraryCounts['messages'] + $libraryCounts['templates']) === 0)
                                <div class="ra-node-hint ra-ai-off mt-2">
                                    Your library is empty, so there is nothing for the AI to send.
                                    Add a message before activating this rule.
                                </div>
                            @endif
                        </div>

                        {{-- Compact on purpose: this node shares its column with the
                             Fallback node, so every row it grows pushes the two together. --}}
                        <div class="ra-section-title mt-3">Safety limits</div>
                        <div class="ra-limit-grid">
                            <label for="raCooldown">Cooldown</label>
                            <div class="ra-limit-row">
                                <input type="number" class="form-control form-control-sm" name="cooldown_minutes"
                                       id="raCooldown" min="0" max="10080"
                                       value="{{ old('cooldown_minutes', $isEdit ? $automation->cooldown_minutes : 0) }}">
                                <span class="ra-limit-unit">min</span>
                            </div>

                            <label for="raMaxReplies">Daily cap</label>
                            <div class="ra-limit-row">
                                <input type="number" class="form-control form-control-sm" name="max_replies_per_contact"
                                       id="raMaxReplies" min="0" max="100"
                                       value="{{ old('max_replies_per_contact', $isEdit ? $automation->max_replies_per_contact : 0) }}">
                                <span class="ra-limit-unit">replies</span>
                            </div>
                        </div>
                        <div class="ra-node-hint" id="raLimitHint"></div>
                    </div>
                </div>
            </div>

            {{-- ───────── Fallback (nothing matched) ───────── --}}
            <div class="ra-node ra-else" id="raElseNode" style="left:740px; top:470px;">
                <div class="ra-node-box wide">
                    <div class="ra-node-head">
                        <div class="ra-node-icon"><i class="fi fi-rr-shuffle"></i></div>
                        <div>
                            <div class="ra-node-type">Fallback</div>
                            <div class="ra-node-title">Nothing matched</div>
                        </div>
                    </div>
                    <div class="ra-node-body">
                        <label>Then</label>
                        <div class="ra-seg" id="raFallbackSeg">
                            <button type="button" data-val="none">Do nothing</button>
                            <button type="button" data-val="text">Message</button>
                            <button type="button" data-val="template">Template</button>
                        </div>

                        <div id="raFallbackTemplateWrap" style="display:none; margin-top:9px;">
                            <label>Template</label>
                            <select class="form-select form-select-sm" id="raFallbackTemplate" name="fallback_template_id">
                                <option value="">Select template</option>
                            </select>
                            <div id="raFallbackExtras"></div>
                        </div>

                        <div id="raFallbackTextWrap" style="display:none; margin-top:9px;">
                            <label>Message</label>
                            <select class="form-select form-select-sm" name="fallback_message_id" id="raFallbackMessage"></select>
                            <div class="ra-msg-preview" id="raFallbackMsgPreview"></div>
                            <div class="ra-node-hint">
                                A free-form message only sends inside the 24-hour window the customer's own
                                reply opened. Use a template if the branch waits longer than that.
                            </div>
                        </div>

                        <div class="ra-node-hint" id="raFallbackHint"></div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
</form>

{{-- ═════════ Reply branches modal ═════════ --}}
<div class="modal fade ra-modal" id="replyRulesModal" tabindex="-1" aria-labelledby="replyRulesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="replyRulesModalLabel">
                    <i class="fab fa-whatsapp me-2" style="color:#25d366;"></i>Reply branches
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border d-flex align-items-start gap-2" style="font-size:.78rem;">
                    <i class="fi fi-rr-bulb mt-1"></i>
                    <div id="raBranchHelp">
                        Branches are checked <strong>top to bottom and the first match wins</strong>, so put the
                        specific ones first. A branch set to "any reply" catches everything below it.
                    </div>
                </div>

                <div id="raBranchList"></div>
                <div class="ra-rule-empty" id="raBranchEmpty" style="display:none;">
                    No branches yet — add one to decide what gets sent back.
                </div>

                <button type="button" class="rab-add-btn mt-2" id="raAddBranch">
                    <i class="fi fi-rr-plus me-1"></i> Add branch
                </button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-white btn-sm btn-shadow waves-effect" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success btn-sm waves-effect waves-light" id="raRulesSaveBtn">
                    <i class="fi fi-rr-check me-1"></i> Done
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    'use strict';

    const TEMPLATES = {{ Illuminate\Support\Js::from($whatsappTemplates) }};
    const CSRF      = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const SYNC_URL  = '{{ route('admin.whatsapp-api-templates.sync') }}';
    const FETCH_URL = '{{ route('admin.whatsapp-api-templates.fetch') }}';
    const MEDIA_URL         = '{{ route('admin.reply-automations.whatsapp-media') }}';
    const MSG_MEDIA_URL     = '{{ route('admin.reply-automations.message-media') }}';
    const MSG_URL   = '{{ route('admin.reply-automations.messages.store') }}';
    const LIBRARY_URL = '{{ route('admin.reply-automations.messages') }}';

    // The shared message library. Inline creation appends to it, so every
    // answer dropdown on the page sees a new message immediately.
    let messages = {{ Illuminate\Support\Js::from($replyMessages) }};
    const SELECTED_FALLBACK_MSG = {{ Illuminate\Support\Js::from(old('fallback_message_id', $isEdit ? $automation->fallback_message_id : null)) }};

    const SELECTED_TRIGGER  = {{ Illuminate\Support\Js::from(old('trigger_template_id', $isEdit ? $automation->trigger_template_id : null)) }};
    const SELECTED_FALLBACK = {{ Illuminate\Support\Js::from(old('fallback_template_id', $isEdit ? $automation->fallback_template_id : null)) }};

    // Pipeline/stage scope. Sales pipelines only, with each one's stages
    // nested in — see WhatsappReplyAutomationController::formData().
    const PIPELINES           = {{ Illuminate\Support\Js::from($pipelines->concat($dataSourcePipelines)) }};
    const SELECTED_PIPELINE   = {{ Illuminate\Support\Js::from($selectedPipelineValue) }};
    const SELECTED_STAGE_IDS  = {{ Illuminate\Support\Js::from($selectedStageIds) }};

    // CRM fields offered wherever a template variable or a {} placeholder is filled in.
    const CRM_FIELDS = [
        { value: 'contact.name',  label: 'Contact Name' },
        { value: 'contact.email', label: 'Contact Email' },
        { value: 'contact.phone', label: 'Contact Phone' },
        { value: 'contact.city',  label: 'Contact City' },
        { value: 'lead.title',    label: 'Lead Title' },
        { value: 'lead.value',    label: 'Deal Value' },
        { value: 'pipeline.name', label: 'Pipeline Name' },
        { value: 'stage.name',    label: 'Stage Name' },
        { value: 'user.name',     label: 'Assigned User' },
        { value: 'date.today',    label: "Today's Date" },
        { value: 'custom',        label: 'Custom Text…' },
    ];

    const MATCH_TYPES = [
        { value: 'contains',    label: 'contains' },
        { value: 'equals',      label: 'is exactly' },
        { value: 'starts_with', label: 'starts with' },
        { value: 'regex',       label: 'matches pattern' },
        { value: 'any',         label: 'is anything' },
    ];

    let templates = TEMPLATES.slice();

    /* ══════════════ helpers ══════════════ */

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function messageById(id) {
        return messages.find(m => String(m.id) === String(id)) || null;
    }

    function messageOptions(selectedId) {
        if (!messages.length) return '<option value="">No saved messages yet — use + New</option>';
        let html = '<option value="">Select a message</option>';
        messages.forEach(m => {
            const sel = selectedId && String(selectedId) === String(m.id) ? ' selected' : '';
            html += `<option value="${m.id}"${sel}>${esc(m.name)}</option>`;
        });
        return html;
    }

    /** Repaint every answer dropdown, keeping each one's current selection. */
    function refreshMessageSelects() {
        document.querySelectorAll('.rab-message, .rfs-message').forEach(sel => {
            const current = sel.value;
            sel.innerHTML = messageOptions(current);
        });
        const fb = document.getElementById('raFallbackMessage');
        if (fb) {
            const current = fb.value || SELECTED_FALLBACK_MSG;
            fb.innerHTML = messageOptions(current);
        }
    }

    /**
     * POST a new library message and return it, or null. `media` is the
     * { type, url, name } an attach widget produced, or null/undefined.
     */
    async function createMessage(name, body, media) {
        try {
            const res = await fetch(MSG_URL, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                },
                body: JSON.stringify({
                    name, body,
                    media_type: media ? media.type : '',
                    media_url:  media ? media.url  : '',
                    media_name: media ? media.name : '',
                }),
            });
            if (!res.ok) {
                const data = await res.json().catch(() => ({}));
                const first = data.errors ? Object.values(data.errors)[0][0] : (data.message || 'Could not save.');
                return { ok: false, error: first };
            }
            return { ok: true, message: await res.json() };
        } catch (e) {
            return { ok: false, error: 'Network error.' };
        }
    }

    function templateById(id) {
        return templates.find(t => String(t.id) === String(id)) || null;
    }

    function templateOptions(selectedId, placeholder) {
        let html = `<option value="">${esc(placeholder)}</option>`;
        templates.forEach(t => {
            const sel = selectedId && String(selectedId) === String(t.id) ? ' selected' : '';
            html += `<option value="${t.id}"${sel}>${esc(t.name)}</option>`;
        });
        return html;
    }

    /* ══════════════ template variables + header media ══════════════
       Shared by the branch cards and the fallback node. `host` is the element the
       chosen media is stashed on (host._mediaUrl / host._mediaName), so each
       branch is free to use a different template. */

    function buildTemplateExtras(container, host, templateId, mappings, mediaUrl, mediaName) {
        container.innerHTML = '';
        host._mediaUrl  = mediaUrl || '';
        host._mediaName = mediaName || '';

        const tpl = templateById(templateId);
        if (!tpl) return;

        if (tpl.variables && tpl.variables.length) {
            container.appendChild(buildVariableSection(tpl.variables, mappings));
        }

        if (tpl.header_format) {
            container.appendChild(buildMediaSection(host, tpl.header_format));
        }
    }

    function buildVariableSection(variables, mappings) {
        const section = document.createElement('div');
        section.className = 'ra-var-section';
        section.innerHTML = '<div class="ra-var-title"><i class="fi fi-rr-link me-1"></i>Variable mapping</div>';

        variables.forEach(function (v) {
            const compLabel = v.component === 'header' ? 'Header' : 'Body';
            const existing  = (mappings && mappings[v.component] || []).find(m => Number(m.position) === Number(v.position)) || {};

            const fieldOpts = CRM_FIELDS.map(f =>
                `<option value="${f.value}"${existing.field === f.value ? ' selected' : ''}>${esc(f.label)}</option>`
            ).join('');

            const row = document.createElement('div');
            row.className = 'ra-var-row';
            row.dataset.component = v.component;
            row.dataset.position  = v.position;
            row.innerHTML =
                `<span class="ra-var-label">Variable ${esc(v.position)} · ${compLabel}</span>` +
                `<select class="ra-var-select">${fieldOpts}</select>` +
                `<input type="text" class="ra-var-custom" placeholder="Custom text…" value="${esc(existing.custom_value || '')}">`;

            const select = row.querySelector('.ra-var-select');
            const custom = row.querySelector('.ra-var-custom');
            const toggle = () => { custom.style.display = select.value === 'custom' ? '' : 'none'; };

            toggle();
            select.addEventListener('change', toggle);
            section.appendChild(row);
        });

        return section;
    }

    function collectVariableMappings(container) {
        const mappings = {};
        container.querySelectorAll('.ra-var-row').forEach(function (row) {
            const component = row.dataset.component;
            const field     = row.querySelector('.ra-var-select').value;
            const custom    = row.querySelector('.ra-var-custom').value;

            if (!mappings[component]) mappings[component] = [];
            mappings[component].push({
                position:     parseInt(row.dataset.position, 10),
                field:        field,
                custom_value: field === 'custom' ? custom : '',
            });
        });
        return Object.keys(mappings).length ? mappings : null;
    }

    // MSG91 rejects a media-header template unless a URL rides along, and Meta
    // fetches that URL itself at send time — hence a public link, not an upload
    // we keep.
    function buildMediaSection(host, format) {
        const isImage = String(format).toUpperCase() === 'IMAGE';
        const label   = String(format).toLowerCase();

        const section = document.createElement('div');
        section.className = 'ra-media-section';
        section.innerHTML =
            `<div class="ra-media-title"><i class="fi fi-rr-picture"></i> ${esc(label)} header<span class="ra-media-req">Required</span></div>` +
            `<div class="ra-media-row">` +
                `<input type="url" class="ra-media-url" placeholder="https://… public ${esc(label)} link" value="${esc(host._mediaUrl || '')}">` +
                (isImage ? `<button type="button" class="ra-media-upload-btn">Upload</button>` : '') +
            `</div>` +
            (isImage ? `<input type="file" class="ra-media-file" accept="image/jpeg,image/png" style="display:none;">` : '') +
            `<div class="ra-media-preview"><img class="ra-media-thumb" alt=""><span class="ra-media-name"></span></div>` +
            `<div class="ra-media-status"></div>`;

        const urlInput = section.querySelector('.ra-media-url');
        const status   = section.querySelector('.ra-media-status');

        function paint(url, name) {
            host._mediaUrl  = url || '';
            host._mediaName = name || '';

            const box = section.querySelector('.ra-media-preview');
            box.classList.toggle('on', !!url);
            if (!url) return;

            const thumb = box.querySelector('.ra-media-thumb');
            thumb.style.display = isImage ? '' : 'none';
            if (isImage) thumb.src = url;
            box.querySelector('.ra-media-name').textContent = name || fileNameFromUrl(url);
        }

        urlInput.addEventListener('input', function () {
            paint(this.value.trim(), '');
        });

        const uploadBtn = section.querySelector('.ra-media-upload-btn');
        if (uploadBtn) {
            const fileInput = section.querySelector('.ra-media-file');
            uploadBtn.addEventListener('click', () => fileInput.click());

            fileInput.addEventListener('change', async function () {
                const file = this.files[0];
                if (!file) return;

                status.textContent = 'Uploading…';
                const result = await uploadMedia(file);
                this.value = '';

                if (!result.ok) {
                    status.textContent = result.data.message || 'Upload failed.';
                    return;
                }

                status.textContent = 'Uploaded.';
                urlInput.value = result.data.url;
                paint(result.data.url, result.data.name);
            });
        }

        paint(host._mediaUrl, host._mediaName);
        return section;
    }

    // Multipart POST — the JSON endpoints can't take a file.
    async function uploadMedia(file) {
        const fd = new FormData();
        fd.append('file', file);
        try {
            const res = await fetch(MEDIA_URL, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: fd,
            });
            let data = {};
            try { data = await res.json(); } catch (e) {}
            return { ok: res.ok, data: data };
        } catch (e) {
            return { ok: false, data: { message: 'Network error.' } };
        }
    }

    // Last path segment of a pasted URL, used as its display name. decodeURI can
    // throw on a half-typed escape, so the raw segment is the fallback.
    function fileNameFromUrl(url) {
        if (!url) return '';
        const seg = String(url).split('/').pop().split('?')[0];
        try { return decodeURIComponent(seg); } catch (e) { return seg; }
    }

    /* ══════════════ library message attachment ══════════════
       A library message can carry one image or PDF alongside its text, exactly
       like the 24-hour chat composer — same 2 MB cap, same upload-or-link
       choice. Markup is built once per "Save to library" panel and wired up
       by initAttachWidget(). */

    function attachWidgetHtml() {
        return (
            `<div class="ra-attach">` +
                `<div class="ra-attach-row">` +
                    `<button type="button" class="ra-attach-btn"><i class="fi fi-rr-paper-clip"></i> Attach image/PDF</button>` +
                    `<button type="button" class="ra-attach-link-btn"><i class="fi fi-rr-link"></i> Paste a link</button>` +
                `</div>` +
                `<input type="file" class="ra-attach-file" accept="image/jpeg,image/png,application/pdf" style="display:none;">` +
                `<div class="ra-attach-url-row" style="display:none;">` +
                    `<input type="url" class="ra-attach-url-input" placeholder="https://example.com/file.pdf">` +
                    `<button type="button" class="ra-attach-url-add">Add</button>` +
                    `<button type="button" class="ra-attach-url-cancel">Cancel</button>` +
                `</div>` +
                `<div class="ra-attach-preview">` +
                    `<img class="ra-attach-thumb" alt="">` +
                    `<i class="fi fi-rr-file-pdf ra-attach-icon"></i>` +
                    `<span class="ra-attach-name"></span>` +
                    `<button type="button" class="ra-attach-remove" title="Remove attachment">&times;</button>` +
                `</div>` +
                `<div class="ra-attach-status"></div>` +
                `<div class="ra-attach-hint">Optional — JPG, PNG or PDF, up to 2 MB.</div>` +
            `</div>`
        );
    }

    /**
     * Wires one attachment widget. Returns { getState, reset, seed } where
     * state is null (nothing attached) or { type, url, name }.
     */
    function initAttachWidget(root) {
        const row       = root.querySelector('.ra-attach-row');
        const fileInput = root.querySelector('.ra-attach-file');
        const attachBtn = root.querySelector('.ra-attach-btn');
        const linkBtn   = root.querySelector('.ra-attach-link-btn');
        const urlRow    = root.querySelector('.ra-attach-url-row');
        const urlInput  = root.querySelector('.ra-attach-url-input');
        const preview   = root.querySelector('.ra-attach-preview');
        const thumb     = root.querySelector('.ra-attach-thumb');
        const icon      = root.querySelector('.ra-attach-icon');
        const nameEl    = root.querySelector('.ra-attach-name');
        const removeBtn = root.querySelector('.ra-attach-remove');
        const status    = root.querySelector('.ra-attach-status');

        const MAX_BYTES = 2 * 1024 * 1024;
        let state = null;

        function paint() {
            if (state) {
                preview.style.display = 'flex';
                row.style.display = 'none';
                urlRow.style.display = 'none';
                const isImage = state.type !== 'document';
                thumb.style.display = isImage ? '' : 'none';
                icon.style.display  = isImage ? 'none' : 'inline-flex';
                if (isImage) thumb.src = state.url;
                nameEl.textContent = state.name || (isImage ? 'Image' : 'Document.pdf');
            } else {
                preview.style.display = 'none';
                row.style.display = '';
            }
        }

        attachBtn.addEventListener('click', () => fileInput.click());

        fileInput.addEventListener('change', async function () {
            const file = this.files[0];
            this.value = '';
            if (!file) return;

            if (!['image/jpeg', 'image/png', 'application/pdf'].includes(file.type)) {
                status.textContent = 'JPG, PNG or PDF only.';
                return;
            }
            if (file.size > MAX_BYTES) {
                status.textContent = 'The file must be 2 MB or smaller.';
                return;
            }

            status.textContent = 'Uploading…';
            const fd = new FormData();
            fd.append('file', file);

            try {
                const res  = await fetch(MSG_MEDIA_URL, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: fd,
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    status.textContent = data.message || 'Upload failed.';
                    return;
                }
                status.textContent = '';
                state = { type: data.type || 'image', url: data.url, name: data.name || file.name };
                paint();
            } catch (e) {
                status.textContent = 'Network error.';
            }
        });

        linkBtn.addEventListener('click', function () {
            status.textContent = '';
            urlInput.value = '';
            urlRow.style.display = 'flex';
            row.style.display = 'none';
            urlInput.focus();
        });

        function cancelLink() {
            urlRow.style.display = 'none';
            row.style.display = state ? 'none' : '';
        }

        root.querySelector('.ra-attach-url-cancel').addEventListener('click', cancelLink);

        function addLink() {
            const url = urlInput.value.trim();
            if (!url) return;
            if (!/^https?:\/\/\S+$/i.test(url)) {
                status.textContent = 'Paste a full link, starting with https://.';
                return;
            }
            status.textContent = '';
            const path = url.split('?')[0].split('#')[0];
            const type = /\.pdf$/i.test(path) ? 'document' : 'image';
            state = { type: type, url: url, name: fileNameFromUrl(url) || (type === 'document' ? 'Linked document' : 'Linked image') };
            urlRow.style.display = 'none';
            paint();
        }

        root.querySelector('.ra-attach-url-add').addEventListener('click', addLink);
        urlInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); addLink(); }
            if (e.key === 'Escape') { e.preventDefault(); cancelLink(); }
        });

        removeBtn.addEventListener('click', function () {
            status.textContent = '';
            state = null;
            paint();
        });

        paint();

        return {
            getState: () => state,
            reset: function () { status.textContent = ''; state = null; paint(); },
            seed: function (s) { state = s || null; paint(); },
        };
    }

    /* ══════════════ keyword chips ══════════════
       Enter turns whatever is typed into a keyword. A hyphen stands in for a
       space, so a multi-word keyword can be typed without leaving the field —
       "good-morning" is stored and matched as "good morning", and the chip shows
       the converted text so there is no guessing.

       Regex branches opt out of both conversions: a pattern may legitimately
       contain hyphens and commas ([a-z], {1,3}), and rewriting those would
       silently break the match. */

    function setupKeywordChips(container, initial, matchTypeFn) {
        const input = container.querySelector('.rab-chip-input');

        const chips = () => Array.from(container.querySelectorAll('.rab-chip')).map(c => c.dataset.value);

        // `asTyped` skips the hyphen rewrite when replaying values that were
        // already converted on the way in — editing a rule must not mangle them.
        function add(raw, asTyped) {
            const isRegex = matchTypeFn() === 'regex';
            let value = String(raw ?? '').trim();

            if (!isRegex && !asTyped) {
                value = value.replace(/-+/g, ' ').replace(/\s+/g, ' ').trim();
            }
            if (value === '') return;
            if (chips().some(c => c.toLowerCase() === value.toLowerCase())) return;   // already there

            const chip = document.createElement('span');
            chip.className = 'rab-chip';
            chip.dataset.value = value;
            chip.innerHTML = `<span></span><button type="button" class="rab-chip-x" tabindex="-1" aria-label="Remove keyword">&times;</button>`;
            chip.querySelector('span').textContent = value;
            chip.querySelector('.rab-chip-x').addEventListener('click', function () {
                chip.remove();
                input.focus();
            });

            container.insertBefore(chip, input);
        }

        function commit() {
            add(input.value);
            input.value = '';
        }

        input.addEventListener('keydown', function (e) {
            const isRegex = matchTypeFn() === 'regex';

            if (e.key === 'Enter' || (e.key === ',' && !isRegex)) {
                e.preventDefault();
                commit();
                return;
            }
            // Backspace on an empty field takes the previous chip back.
            if (e.key === 'Backspace' && input.value === '') {
                const existing = container.querySelectorAll('.rab-chip');
                if (existing.length) existing[existing.length - 1].remove();
            }
        });

        input.addEventListener('paste', function (e) {
            if (matchTypeFn() === 'regex') return;
            const text = (e.clipboardData || window.clipboardData).getData('text');
            if (!text) return;
            e.preventDefault();
            text.split(/[\n,]/).forEach(part => add(part));
        });

        input.addEventListener('focus', () => container.classList.add('focused'));
        input.addEventListener('blur', function () {
            container.classList.remove('focused');
            commit();   // a half-typed keyword would otherwise be lost on save
        });

        // Clicking the padding should land in the field, like a real input.
        container.addEventListener('mousedown', function (e) {
            if (e.target === container) {
                e.preventDefault();
                input.focus();
            }
        });

        (Array.isArray(initial) ? initial : []).forEach(v => add(v, true));

        return { chips, commit };
    }

    /* ══════════════ branches ══════════════ */

    const branchList  = document.getElementById('raBranchList');
    const branchEmpty = document.getElementById('raBranchEmpty');
    const hiddenRules = document.getElementById('hiddenReplyRules');

    /* In AI mode a branch is a candidate ANSWER, not a matcher: the model reads
       the plain-language "use this when" and picks one, so the keyword row is
       hidden. Keyword mode is the reverse. Both values stay on the record either
       way, so flipping the toggle never discards what was already typed. */
    const isAiMode = () => document.getElementById('hiddenMatchMode').value === 'ai';

    // The branch modal is keyword-only now: AI mode has no branches to configure,
    // so the Action node hides this whole section rather than restyling it.
    function applyModeToCard() {}

    function applyModeToAllCards() {
        Array.from(branchList.children).forEach(applyModeToCard);
        const isAi = isAiMode();
        document.getElementById('raKeywordAnswers').style.display = isAi ? 'none' : '';
        document.getElementById('raAiAnswers').style.display      = isAi ? '' : 'none';
    }

    function parseBranches() {
        try {
            const parsed = JSON.parse(hiddenRules.value || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function renderBranches(branches) {
        branchList.innerHTML = '';
        branches.forEach(branch => branchList.appendChild(buildBranchCard(branch)));
        refreshBranchChrome();
    }

    function buildBranchCard(branch) {
        branch = branch || {};

        const card = document.createElement('div');
        card.className = 'rab-card';

        const matchType  = branch.match_type  || 'contains';
        const actionType = branch.action_type === 'template' ? 'template' : 'text';
        const delayUnit  = branch.delay_unit  || 'instant';

        const matchOpts = MATCH_TYPES.map(m =>
            `<option value="${m.value}"${matchType === m.value ? ' selected' : ''}>${esc(m.label)}</option>`
        ).join('');

        const delayOpts = delayOptionsHtml(delayUnit);

        card.innerHTML =
            `<div class="rab-head">` +
                `<span class="rab-num">1</span>` +
                `<input type="text" class="rab-label" maxlength="255" placeholder="Name this branch (optional)" value="${esc(branch.label || '')}">` +
                `<button type="button" class="rab-icon-btn rab-up" title="Move up"><i class="fi fi-rr-angle-up"></i></button>` +
                `<button type="button" class="rab-icon-btn rab-down" title="Move down"><i class="fi fi-rr-angle-down"></i></button>` +
                `<span class="rab-head-sep"></span>` +
                `<label class="rab-active-wrap"><input type="checkbox" class="form-check-input rab-active"${branch.is_active === false ? '' : ' checked'}> Active</label>` +
                `<button type="button" class="rab-icon-btn danger rab-remove" title="Remove branch"><i class="fi fi-rr-trash"></i></button>` +
            `</div>` +
            `<div class="rab-body">` +

                `<span class="rab-field-label">When the reply</span>` +
                `<div class="rab-field">` +
                    `<div class="rab-inline">` +
                        `<select class="form-select form-select-sm rab-match-type" style="width:auto;">${matchOpts}</select>` +
                        `<div class="rab-keywords"><input type="text" class="rab-chip-input" placeholder="Type a keyword, press Enter"></div>` +
                    `</div>` +
                    `<div class="rab-hint rab-keyword-hint"></div>` +
                `</div>` +

                `<span class="rab-field-label">Answer with</span>` +
                `<div class="rab-field">` +
                    `<div class="ra-seg rab-action-seg">` +
                        `<button type="button" data-val="text">Message</button>` +
                        `<button type="button" data-val="template">Template</button>` +
                    `</div>` +

                    `<div class="rab-text-wrap rab-field">` +
                        `<div class="rab-inline">` +
                            `<select class="form-select form-select-sm rab-message"></select>` +
                            `<button type="button" class="rab-new-msg-btn" title="Write a new message">+ New</button>` +
                        `</div>` +
                        `<div class="rab-msg-preview"></div>` +
                        `<div class="rab-new-msg" style="display:none;">` +
                            `<input type="text" class="form-control form-control-sm rab-new-name" maxlength="255" placeholder="Name it, e.g. Pricing reply">` +
                            `<textarea class="form-control form-control-sm rab-new-body" rows="3" maxlength="4000" placeholder="e.g. Great! Here is our price list…"></textarea>` +
                            attachWidgetHtml() +
                            `<div class="rab-inline">` +
                                `<button type="button" class="rab-save-msg">Save to library</button>` +
                                `<button type="button" class="rab-cancel-msg">Cancel</button>` +
                                `<span class="rab-new-status"></span>` +
                            `</div>` +
                        `</div>` +
                        `<div class="rab-hint">` +
                            `Messages live in your shared library, so the same wording can be reused by any rule. ` +
                            `A message only sends inside the customer's 24-hour window — use a template if this answer waits longer.` +
                        `</div>` +
                    `</div>` +

                    `<div class="rab-template-wrap rab-field" style="display:none;">` +
                        `<select class="form-select form-select-sm rab-template"></select>` +
                        `<div class="rab-extras"></div>` +
                    `</div>` +
                `</div>` +

                `<span class="rab-field-label">Send it</span>` +
                `<div class="rab-field">` +
                    `<div class="rab-inline">` +
                        // Number before unit, so the row reads "Send it 2 hours later"
                        // rather than "Send it hours later 2".
                        `<input type="number" class="form-control form-control-sm rab-delay-value" min="0" style="width:80px;" value="${esc(branch.delay_value == null ? '' : branch.delay_value)}">` +
                        `<select class="form-select form-select-sm rab-delay-unit" style="width:auto;">${delayOpts}</select>` +
                    `</div>` +
                `</div>` +

                `<div class="rab-followups rab-span">` +
                    `<div class="rab-followups-head">` +
                        `<span class="rab-field-label" style="padding-top:0;">Then also send</span>` +
                        `<button type="button" class="rab-add-followup"><i class="fi fi-rr-plus-small"></i> Add follow-up message</button>` +
                    `</div>` +
                    `<div class="rab-followup-list"></div>` +
                    `<div class="rab-hint rab-followups-empty">` +
                        `Nothing scheduled — this branch only sends its answer above.` +
                    `</div>` +
                `</div>` +

                `<div class="rab-dead-note rab-span" style="display:none;">` +
                    `Everything below this branch is unreachable — it already answers every reply.` +
                `</div>` +
            `</div>`;

        const matchSelect  = card.querySelector('.rab-match-type');
        const keywordInput = card.querySelector('.rab-keywords');
        const keywordHint  = card.querySelector('.rab-keyword-hint');
        const textWrap     = card.querySelector('.rab-text-wrap');
        const tplWrap      = card.querySelector('.rab-template-wrap');
        const tplSelect    = card.querySelector('.rab-template');
        const extras       = card.querySelector('.rab-extras');
        const delayUnitSel = card.querySelector('.rab-delay-unit');
        const delayValue   = card.querySelector('.rab-delay-value');

        tplSelect.innerHTML = templateOptions(branch.reply_template, 'Select template');

        // ── answer picked from the shared library ──
        const msgSelect  = card.querySelector('.rab-message');
        const msgPreview = card.querySelector('.rab-msg-preview');
        const newWrap    = card.querySelector('.rab-new-msg');
        const newName    = card.querySelector('.rab-new-name');
        const newBody    = card.querySelector('.rab-new-body');
        const newStatus  = card.querySelector('.rab-new-status');
        const newAttach  = initAttachWidget(card.querySelector('.ra-attach'));

        msgSelect.innerHTML = messageOptions(branch.reply_message);

        function showMessagePreview() {
            const m = messageById(msgSelect.value);
            msgPreview.textContent = m ? m.body : '';
            if (m && m.media_url) {
                msgPreview.textContent += (m.body ? ' ' : '') +
                    (m.media_type === 'document' ? '📄 PDF attached' : '🖼️ Image attached');
            }
            msgPreview.style.display = m ? '' : 'none';
        }
        msgSelect.addEventListener('change', showMessagePreview);
        showMessagePreview();

        card.querySelector('.rab-new-msg-btn').addEventListener('click', function () {
            newWrap.style.display = '';
            newStatus.textContent = '';
            newName.focus();
        });

        card.querySelector('.rab-cancel-msg').addEventListener('click', function () {
            newWrap.style.display = 'none';
            newName.value = '';
            newBody.value = '';
            newAttach.reset();
            newStatus.textContent = '';
        });

        card.querySelector('.rab-save-msg').addEventListener('click', async function () {
            const name  = newName.value.trim();
            const body  = newBody.value.trim();
            const media = newAttach.getState();

            if (!name || (!body && !media)) {
                newStatus.textContent = 'Name and a message or attachment are both needed.';
                return;
            }

            newStatus.textContent = 'Saving…';
            const result = await createMessage(name, body, media);

            if (!result.ok) {
                newStatus.textContent = result.error;
                return;
            }

            // Into the shared list, so every other answer on the page can use it too.
            messages.push(result.message);
            refreshMessageSelects();
            msgSelect.value = result.message.id;
            showMessagePreview();

            newWrap.style.display = 'none';
            newName.value = '';
            newBody.value = '';
            newAttach.reset();
            newStatus.textContent = '';
        });

        card._keywords = setupKeywordChips(keywordInput, branch.keywords, () => matchSelect.value);

        function syncMatch() {
            const isAny = matchSelect.value === 'any';
            keywordInput.style.display = isAny ? 'none' : '';
            keywordHint.textContent = isAny
                ? 'This branch catches every reply, so anything after it never runs.'
                : (matchSelect.value === 'regex'
                    ? 'One pattern per keyword, without slashes — press Enter after each. An invalid one simply never matches.'
                    : 'Press Enter after each keyword; any one of them matches. Need a space inside one? Type a hyphen — "good-morning" becomes "good morning".');
            refreshBranchChrome();
        }

        function syncAction(type) {
            card.dataset.action = type;
            card.querySelectorAll('.rab-action-seg button').forEach(b => b.classList.toggle('on', b.dataset.val === type));
            textWrap.style.display = type === 'text'     ? '' : 'none';
            tplWrap.style.display  = type === 'template' ? '' : 'none';
        }

        function syncDelay() {
            delayValue.style.display = delayUnitSel.value === 'instant' ? 'none' : '';
        }

        matchSelect.addEventListener('change', syncMatch);
        delayUnitSel.addEventListener('change', syncDelay);
        card.querySelector('.rab-active').addEventListener('change', refreshBranchChrome);

        card.querySelectorAll('.rab-action-seg button').forEach(function (btn) {
            btn.addEventListener('click', () => syncAction(btn.dataset.val));
        });

        tplSelect.addEventListener('change', function () {
            buildTemplateExtras(extras, card, this.value, null, '', '');
        });

        card.querySelector('.rab-remove').addEventListener('click', function () {
            card.remove();
            refreshBranchChrome();
        });

        card.querySelector('.rab-up').addEventListener('click', function () {
            const prev = card.previousElementSibling;
            if (prev) { branchList.insertBefore(card, prev); refreshBranchChrome(); }
        });

        card.querySelector('.rab-down').addEventListener('click', function () {
            const next = card.nextElementSibling;
            if (next) { branchList.insertBefore(next, card); refreshBranchChrome(); }
        });

        syncMatch();
        syncAction(actionType);
        syncDelay();
        applyModeToCard(card);
        buildTemplateExtras(extras, card, branch.reply_template, branch.variable_mappings, branch.header_media_url, branch.header_media_name);

        // ── follow-up sequence: messages queued after this branch's own answer ──
        const followUpList  = card.querySelector('.rab-followup-list');
        const followUpEmpty = card.querySelector('.rab-followups-empty');

        function renumberFollowUps() {
            Array.from(followUpList.children).forEach(function (row, idx) {
                row.querySelector('.rfs-num').textContent = idx + 1;
            });
        }

        function syncFollowUpEmpty() {
            followUpEmpty.style.display = followUpList.children.length ? 'none' : 'block';
        }

        function addFollowUpRow(step) {
            followUpList.appendChild(buildFollowUpStepRow(step, renumberAndRemove));
            renumberFollowUps();
            syncFollowUpEmpty();
        }

        function renumberAndRemove(row) {
            row.remove();
            renumberFollowUps();
            syncFollowUpEmpty();
        }

        card.querySelector('.rab-add-followup').addEventListener('click', function () {
            addFollowUpRow({});
        });

        (Array.isArray(branch.steps) ? branch.steps : []).forEach(addFollowUpRow);
        syncFollowUpEmpty();

        return card;
    }

    /** One row of buildBranchCard()'s follow-up list — same "answer" shape as a
     *  branch's own (message/template + delay), minus any matcher. Distinct
     *  `.rfs-*` classes throughout: these rows nest inside a branch card, and
     *  collectBranches() below queries the card with plain (unscoped)
     *  `.rab-*` selectors — reusing those class names here would let a step's
     *  control shadow the branch's own. */
    function buildFollowUpStepRow(step, onRemove) {
        step = step || {};

        const actionType = step.action_type === 'template' ? 'template' : 'text';
        const delayUnit   = step.delay_unit || 'instant';

        const row = document.createElement('div');
        row.className = 'rfs-row';
        row.dataset.action = actionType;

        row.innerHTML =
            `<div class="rfs-row-head">` +
                `<span class="rfs-num">1</span>` +
                `<div class="ra-seg rfs-action-seg">` +
                    `<button type="button" data-val="text">Message</button>` +
                    `<button type="button" data-val="template">Template</button>` +
                `</div>` +
                `<button type="button" class="rab-icon-btn danger rfs-remove" title="Remove follow-up"><i class="fi fi-rr-trash"></i></button>` +
            `</div>` +
            `<div class="rfs-text-wrap">` +
                `<select class="form-select form-select-sm rfs-message"></select>` +
                `<div class="rfs-msg-preview"></div>` +
            `</div>` +
            `<div class="rfs-template-wrap" style="display:none;">` +
                `<select class="form-select form-select-sm rfs-template"></select>` +
                `<div class="rfs-extras"></div>` +
            `</div>` +
            `<div class="rfs-delay-row">` +
                `<span class="rfs-send-label">Send it</span>` +
                `<input type="number" class="form-control form-control-sm rfs-delay-value" min="0" style="width:70px;" value="${esc(step.delay_value == null ? '' : step.delay_value)}">` +
                `<select class="form-select form-select-sm rfs-delay-unit" style="width:auto;">${delayOptionsHtml(delayUnit)}</select>` +
            `</div>`;

        const textWrap     = row.querySelector('.rfs-text-wrap');
        const tplWrap      = row.querySelector('.rfs-template-wrap');
        const msgSelect    = row.querySelector('.rfs-message');
        const msgPreview   = row.querySelector('.rfs-msg-preview');
        const tplSelect    = row.querySelector('.rfs-template');
        const extras       = row.querySelector('.rfs-extras');
        const delayUnitSel = row.querySelector('.rfs-delay-unit');
        const delayValue   = row.querySelector('.rfs-delay-value');

        msgSelect.innerHTML = messageOptions(step.reply_message);
        tplSelect.innerHTML = templateOptions(step.reply_template, 'Select template');

        function showPreview() {
            const m = messageById(msgSelect.value);
            msgPreview.textContent = m ? m.body : '';
            if (m && m.media_url) {
                msgPreview.textContent += (m.body ? ' ' : '') + (m.media_type === 'document' ? '📄 PDF attached' : '🖼️ Image attached');
            }
            msgPreview.style.display = m ? '' : 'none';
        }
        msgSelect.addEventListener('change', showPreview);
        showPreview();

        function syncAction(type) {
            row.dataset.action = type;
            row.querySelectorAll('.rfs-action-seg button').forEach(b => b.classList.toggle('on', b.dataset.val === type));
            textWrap.style.display = type === 'text'     ? '' : 'none';
            tplWrap.style.display  = type === 'template' ? '' : 'none';
        }
        row.querySelectorAll('.rfs-action-seg button').forEach(function (btn) {
            btn.addEventListener('click', () => syncAction(btn.dataset.val));
        });
        syncAction(actionType);

        tplSelect.addEventListener('change', function () {
            buildTemplateExtras(extras, row, this.value, null, '', '');
        });
        buildTemplateExtras(extras, row, step.reply_template, step.variable_mappings, step.header_media_url, step.header_media_name);

        function syncDelay() {
            delayValue.style.display = delayUnitSel.value === 'instant' ? 'none' : '';
        }
        delayUnitSel.addEventListener('change', syncDelay);
        syncDelay();

        row.querySelector('.rfs-remove').addEventListener('click', function () {
            onRemove(row);
        });

        return row;
    }

    /** Same options list buildBranchCard()'s own "Send it" control uses. */
    function delayOptionsHtml(selectedUnit) {
        return [
            { value: 'instant', label: 'straight away' },
            { value: 'minutes', label: 'minutes later' },
            { value: 'hours',   label: 'hours later' },
            { value: 'days',    label: 'days later' },
        ].map(d => `<option value="${d.value}"${selectedUnit === d.value ? ' selected' : ''}>${esc(d.label)}</option>`).join('');
    }

    function collectFollowUpSteps(container) {
        return Array.from(container.children).map(function (row) {
            const type = row.dataset.action === 'template' ? 'template' : 'text';

            return {
                action_type:       type,
                reply_template:    type === 'template' ? row.querySelector('.rfs-template').value : '',
                variable_mappings: type === 'template' ? collectVariableMappings(row.querySelector('.rfs-extras')) : null,
                header_media_url:  type === 'template' ? (row._mediaUrl  || '') : '',
                header_media_name: type === 'template' ? (row._mediaName || '') : '',
                reply_message:     type === 'text' ? row.querySelector('.rfs-message').value : '',
                delay_value:       row.querySelector('.rfs-delay-unit').value === 'instant' ? null : (row.querySelector('.rfs-delay-value').value === '' ? 0 : parseInt(row.querySelector('.rfs-delay-value').value, 10)),
                delay_unit:        row.querySelector('.rfs-delay-unit').value,
            };
        });
    }

    // Renumbers the cards, disables the move buttons at the ends, and marks the
    // branches an earlier catch-all has made unreachable — the same first-match-wins
    // rule the engine applies, said out loud where it is being configured.
    function refreshBranchChrome() {
        const cards = Array.from(branchList.children);
        const isAi = isAiMode();
        let caughtAll = false;

        cards.forEach(function (card, index) {
            card.querySelector('.rab-num').textContent = index + 1;
            card.querySelector('.rab-up').disabled     = index === 0;
            card.querySelector('.rab-down').disabled   = index === cards.length - 1;

            const active = card.querySelector('.rab-active').checked;
            const isAny  = card.querySelector('.rab-match-type').value === 'any';

            // Two different kinds of "this will not fire", kept visually distinct:
            // switched off by hand, versus buried behind an earlier catch-all.
            card.classList.toggle('off', !active);
            card.classList.toggle('shadowed', !isAi && caughtAll);

            card.querySelector('.rab-dead-note').style.display =
                (!isAi && !caughtAll && active && isAny && index < cards.length - 1) ? '' : 'none';

            if (!isAi && active && isAny) caughtAll = true;
        });

        branchEmpty.style.display = cards.length ? 'none' : '';
    }

    function collectBranches() {
        return Array.from(branchList.children).map(function (card) {
            const type       = card.dataset.action === 'template' ? 'template' : 'text';
            const matchType  = card.querySelector('.rab-match-type').value;
            const delayUnit  = card.querySelector('.rab-delay-unit').value;
            const delayValue = card.querySelector('.rab-delay-value').value;
            // Commit first: the user may have typed a keyword and clicked Done
            // without pressing Enter.
            card._keywords.commit();
            const keywords = card._keywords.chips();

            return {
                label:             card.querySelector('.rab-label').value.trim(),
                match_type:        matchType,
                keywords:          matchType === 'any' ? [] : keywords,
                action_type:       type,
                reply_template:    type === 'template' ? card.querySelector('.rab-template').value : '',
                variable_mappings: type === 'template' ? collectVariableMappings(card.querySelector('.rab-extras')) : null,
                header_media_url:  type === 'template' ? (card._mediaUrl  || '') : '',
                header_media_name: type === 'template' ? (card._mediaName || '') : '',
                reply_message:     type === 'text' ? card.querySelector('.rab-message').value : '',
                delay_value:       delayUnit === 'instant' ? null : (delayValue === '' ? 0 : parseInt(delayValue, 10)),
                delay_unit:        delayUnit,
                is_active:         card.querySelector('.rab-active').checked,
                steps:             collectFollowUpSteps(card.querySelector('.rab-followup-list')),
            };
        });
    }

    /* ══════════════ Action-node branch summary ══════════════ */

    const ruleSummary = document.getElementById('raRuleSummary');

    function renderSummary() {
        const branches = parseBranches();
        ruleSummary.innerHTML = '';

        const poolNote = document.getElementById('raPoolNote');

        if (!branches.length) {
            ruleSummary.innerHTML = isAiMode()
                ? '<div class="ra-rule-empty">No answers yet — click the pencil to add the messages and templates the AI may choose from.</div>'
                : '<div class="ra-rule-empty">No branches yet — click the pencil to add one.</div>';
            poolNote.style.display = 'none';
            drawFlow();
            return;
        }

        // Spell out the guarantee where the pool is: the model selects, it never
        // composes. Someone reading the canvas should not have to assume that.
        if (isAiMode()) {
            const templates = branches.filter(b => b.action_type === 'template').length;
            const messages  = branches.length - templates;
            const parts = [];
            if (messages)  parts.push(messages + ' message' + (messages === 1 ? '' : 's'));
            if (templates) parts.push(templates + ' template' + (templates === 1 ? '' : 's'));

            poolNote.innerHTML = `The AI sends <strong>exactly one</strong> of these ${parts.join(' and ')} — `
                + `never anything it wrote itself.`;
            poolNote.style.display = '';
        } else {
            poolNote.style.display = 'none';
        }

        const isAi = isAiMode();
        let caughtAll = false;

        branches.forEach(function (branch) {
            const active = branch.is_active !== false;
            const isAny  = branch.match_type === 'any';
            // Nothing is unreachable in AI mode — the model picks from the whole
            // pool, so first-match-wins does not apply.
            const dead   = !isAi && (caughtAll || !active);

            // An AI answer with neither a name nor a scenario is unusable — the
            // model has nothing to match it against — so say so instead of
            // rendering an empty dash and leaving the user to guess.
            const described = branch.label || (branch.ai_hint || '').trim();
            const when = isAi
                ? (described ? (branch.label || truncate(branch.ai_hint, 26)) : 'Describe this scenario')
                : (branch.label ? branch.label : (isAny ? 'Any reply' : matchSummary(branch)));

            const sends = branch.action_type === 'template'
                ? (templateById(branch.reply_template)?.name || 'template')
                : (messageById(branch.reply_message)?.name || 'no message chosen');

            const chip = document.createElement('div');
            chip.className = 'ra-rule-chip' + (dead ? ' dead' : '')
                + (isAi && !described ? ' undescribed' : '');
            chip.title = dead ? 'This branch is never reached.' : (when + ' → ' + sends);
            chip.innerHTML =
                `<span class="rc-when">${esc(when)}</span>` +
                `<span class="rc-arrow"><i class="fi fi-rr-arrow-right"></i></span>` +
                `<span class="rc-send">${esc(sends)}</span>`;

            ruleSummary.appendChild(chip);

            if (!isAi && active && isAny) caughtAll = true;
        });

        drawFlow();
    }

    function matchSummary(branch) {
        const verbs = { equals: 'is', starts_with: 'starts with', regex: 'matches', contains: 'contains' };
        const words = Array.isArray(branch.keywords) ? branch.keywords : [];
        const shown = words.slice(0, 2).join(', ');
        const extra = words.length > 2 ? ' +' + (words.length - 2) : '';
        return (verbs[branch.match_type] || 'contains') + ' ' + (shown || '—') + extra;
    }

    function truncate(value, max) {
        const text = String(value || '').trim();
        return text.length > max ? text.slice(0, max) + '…' : (text || '—');
    }

    /* ══════════════ canvas: zoom + connectors ══════════════ */

    const canvas   = document.getElementById('raCanvas');
    const zoomEl   = document.getElementById('raZoomLabel');
    let   zoom     = 1;

    function nodeCenter(id) {
        const node = document.getElementById(id);
        const box  = node ? node.querySelector('.ra-node-box') : null;
        if (!box) return null;

        const canvasRect = canvas.getBoundingClientRect();
        const boxRect    = box.getBoundingClientRect();

        return {
            x:  (boxRect.left - canvasRect.left) / zoom + (boxRect.width  / zoom) / 2,
            y:  (boxRect.top  - canvasRect.top)  / zoom + (boxRect.height / zoom) / 2,
            hw: (boxRect.width  / zoom) / 2,
            hh: (boxRect.height / zoom) / 2,
        };
    }

    function curve(x1, y1, x2, y2) {
        const cx = (x1 + x2) / 2;
        return `M${x1} ${y1} C${cx} ${y1},${cx} ${y2},${x2} ${y2}`;
    }

    function drawFlow() {
        const svg = document.getElementById('raFlowSvg');
        svg.querySelectorAll('.ra-flow-line,.ra-flow-label').forEach(el => el.remove());

        const trigger   = nodeCenter('raTriggerNode');
        const condition = nodeCenter('raConditionNode');
        const action    = nodeCenter('raActionNode');
        const fallback  = nodeCenter('raElseNode');

        function line(x1, y1, x2, y2, className) {
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('class', 'ra-flow-line ' + className);
            path.setAttribute('d', curve(x1, y1, x2, y2));
            svg.appendChild(path);
        }

        function flowLabel(x, y, text, color) {
            const node = document.createElementNS('http://www.w3.org/2000/svg', 'foreignObject');
            node.setAttribute('class', 'ra-flow-label');
            node.setAttribute('x', x - 30);
            node.setAttribute('y', y - 10);
            node.setAttribute('width', 74);
            node.setAttribute('height', 20);
            node.innerHTML = `<div xmlns="http://www.w3.org/1999/xhtml" style="font-size:.6rem;font-weight:700;color:${color};background:var(--bs-body-bg);border-radius:4px;padding:1px 5px;text-align:center;">${text}</div>`;
            svg.appendChild(node);
        }

        if (trigger && condition) {
            line(trigger.x + trigger.hw, trigger.y, condition.x - condition.hw, condition.y, 'ra-flow-main');
        }

        if (condition && action) {
            const startY = condition.y - condition.hh * .35;
            line(condition.x + condition.hw, startY, action.x - action.hw, action.y, 'ra-flow-match');
            flowLabel(condition.x + condition.hw + 34, startY - 8, 'matched', '#12794a');
        }

        if (condition && fallback) {
            const startY = condition.y + condition.hh * .35;
            line(condition.x + condition.hw, startY, fallback.x - fallback.hw, fallback.y, 'ra-flow-else');
            flowLabel(condition.x + condition.hw + 34, startY + 8, 'no match', '#6c757d');
        }
    }

    function applyZoom(next) {
        zoom = Math.max(.4, Math.min(2, next));
        canvas.style.transform = `scale(${zoom})`;
        zoomEl.textContent = `${Math.round(zoom * 100)}%`;
        drawFlow();
    }

    document.getElementById('raZoomIn').addEventListener('click', () => applyZoom(zoom + .1));
    document.getElementById('raZoomOut').addEventListener('click', () => applyZoom(zoom - .1));
    window.addEventListener('resize', drawFlow);

    /* ══════════════ trigger node ══════════════ */

    const triggerSelect = document.getElementById('raTrigger');
    const triggerHint   = document.getElementById('raTriggerHint');

    function paintTriggerOptions() {
        const current = triggerSelect.value || SELECTED_TRIGGER;
        triggerSelect.innerHTML = templateOptions(current, '— Any message —');
        syncTriggerHint();
    }

    function syncTriggerHint() {
        triggerHint.textContent = triggerSelect.value
            ? 'Only replies that follow this template are handled here.'
            : 'Handles replies we cannot tie to a template — including customers who message first.';
        drawFlow();
    }

    triggerSelect.addEventListener('change', syncTriggerHint);

    /* ══════════════ pipeline / stage scope ══════════════
       Restricts this automation to leads (sales pipelines) or unconverted
       contacts (data-source pipelines) in one pipeline and, optionally, a
       subset of its stages. Unset (the default) answers everyone, including a
       reply that could not be tied to either at all — see
       WhatsappReplyAutomation::appliesTo(). The select's value is the combined
       "type:id" pair PIPELINES entries are keyed by (matching how
       StageChangeRuleController's trigger pipeline picker works); the two
       hidden fields actually submitted are split out of it below. */

    const pipelineSelect     = document.getElementById('raPipeline');
    const stageWrap          = document.getElementById('raStageWrap');
    const stageList          = document.getElementById('raStageList');
    const scopeHint          = document.getElementById('raScopeHint');
    const hiddenPipelineType = document.getElementById('hiddenPipelineType');
    const hiddenPipelineId   = document.getElementById('hiddenPipelineId');

    // Which stage ids are checked right now, kept independent of the DOM so a
    // pipeline switch never has to be read back out of half-rendered checkboxes.
    let checkedStageIds = (SELECTED_STAGE_IDS || []).map(Number);

    function pipelineById(value) {
        return PIPELINES.find(p => String(p.id) === String(value)) || null;
    }

    function renderStageList(pipelineValue, preserveChecked) {
        if (!preserveChecked) checkedStageIds = [];

        const pipeline = pipelineById(pipelineValue);
        if (!pipeline || !pipeline.stages.length) {
            stageList.innerHTML = '<div class="ra-stage-empty">This pipeline has no stages.</div>';
            return;
        }

        stageList.innerHTML = pipeline.stages.map(function (s) {
            const checked = checkedStageIds.indexOf(Number(s.id)) !== -1 ? 'checked' : '';
            return '<label class="ra-stage-item"><input type="checkbox" value="' + s.id + '" ' + checked + '> ' +
                esc(s.name) + '</label>';
        }).join('');
    }

    function syncScopeHint() {
        const pipeline = pipelineById(pipelineSelect.value);
        const who = pipeline && pipeline.type === 'datasource' ? 'contacts' : 'leads';

        if (!pipeline) {
            scopeHint.textContent = 'Every reply is handled, regardless of which pipeline or stage the lead is in.';
        } else if (!checkedStageIds.length) {
            scopeHint.textContent = 'Only replies from ' + who + ' in "' + pipeline.name + '" are handled — any stage.';
        } else {
            scopeHint.textContent = 'Only replies from ' + who + ' in "' + pipeline.name + '", in ' +
                checkedStageIds.length + ' selected stage' + (checkedStageIds.length === 1 ? '' : 's') + ', are handled.';
        }

        drawFlow();
    }

    function setPipeline(pipelineValue, preserveChecked) {
        pipelineSelect.value = pipelineValue || '';
        const pipeline = pipelineById(pipelineValue);
        const parts = pipeline ? String(pipeline.id).split(':') : [];
        hiddenPipelineType.value = parts[0] || '';
        hiddenPipelineId.value   = parts[1] || '';

        if (pipeline) {
            stageWrap.style.display = '';
            renderStageList(pipelineValue, preserveChecked);
        } else {
            stageWrap.style.display = 'none';
            checkedStageIds = [];
        }

        syncScopeHint();
    }

    stageList.addEventListener('change', function (e) {
        if (!e.target || e.target.type !== 'checkbox') return;
        const id = Number(e.target.value);
        if (e.target.checked) {
            if (checkedStageIds.indexOf(id) === -1) checkedStageIds.push(id);
        } else {
            checkedStageIds = checkedStageIds.filter(v => v !== id);
        }
        syncScopeHint();
    });

    pipelineSelect.addEventListener('change', function () {
        setPipeline(pipelineSelect.value, false);
    });

    /* ══════════════ condition node ══════════════ */

    const hiddenMode = document.getElementById('hiddenMatchMode');
    const aiWrap     = document.getElementById('raAiWrap');
    const modeHint   = document.getElementById('raModeHint');

    function setMode(mode) {
        hiddenMode.value = mode;
        document.querySelectorAll('#raModeSeg button').forEach(b => b.classList.toggle('on', b.dataset.val === mode));
        aiWrap.style.display = mode === 'ai' ? '' : 'none';
        modeHint.textContent = mode === 'ai'
            ? ''
            : 'Branches are checked top to bottom; the first one that matches wins.';

        // The branch cards mean something different in each mode, so re-label
        // them rather than leaving keyword fields on show in AI mode.
        applyModeToAllCards();
        renderSummary();
        drawFlow();
    }

    document.querySelectorAll('#raModeSeg button').forEach(function (btn) {
        btn.addEventListener('click', () => setMode(btn.dataset.val));
    });

    /* ══════════════ fallback node ══════════════ */

    const hiddenFallback   = document.getElementById('hiddenFallbackAction');
    const fallbackTplWrap  = document.getElementById('raFallbackTemplateWrap');
    const fallbackTxtWrap  = document.getElementById('raFallbackTextWrap');
    const fallbackSelect   = document.getElementById('raFallbackTemplate');
    const fallbackExtras   = document.getElementById('raFallbackExtras');
    const fallbackHint     = document.getElementById('raFallbackHint');
    const fallbackHost     = document.getElementById('raElseNode');

    function setFallback(action) {
        hiddenFallback.value = action;
        document.querySelectorAll('#raFallbackSeg button').forEach(b => b.classList.toggle('on', b.dataset.val === action));
        fallbackTplWrap.style.display = action === 'template' ? '' : 'none';
        fallbackTxtWrap.style.display = action === 'text'     ? '' : 'none';
        fallbackHint.textContent = action === 'none'
            ? 'Nothing is sent when no branch matches — the reply is still logged.'
            : '';
        drawFlow();
    }

    document.querySelectorAll('#raFallbackSeg button').forEach(function (btn) {
        btn.addEventListener('click', () => setFallback(btn.dataset.val));
    });

    function paintFallbackOptions() {
        const current = fallbackSelect.value || SELECTED_FALLBACK;
        fallbackSelect.innerHTML = templateOptions(current, 'Select template');
    }

    const fallbackMsgSelect  = document.getElementById('raFallbackMessage');
    const fallbackMsgPreview = document.getElementById('raFallbackMsgPreview');

    function showFallbackPreview() {
        const m = messageById(fallbackMsgSelect.value);
        fallbackMsgPreview.textContent = m ? m.body : '';
        fallbackMsgPreview.style.display = m ? '' : 'none';
        drawFlow();
    }
    fallbackMsgSelect.addEventListener('change', showFallbackPreview);

    fallbackSelect.addEventListener('change', function () {
        buildTemplateExtras(fallbackExtras, fallbackHost, this.value, null, '', '');
        drawFlow();
    });

    /* ══════════════ safety limits ══════════════
       0 means "off" in the engine, which is not obvious from a bare zero in a
       number box — so each field says what its current value actually does. */

    const cooldownInput   = document.getElementById('raCooldown');
    const maxRepliesInput = document.getElementById('raMaxReplies');
    const limitHint       = document.getElementById('raLimitHint');

    function syncLimitHints() {
        const cooldown = parseInt(cooldownInput.value, 10) || 0;
        const cap      = parseInt(maxRepliesInput.value, 10) || 0;

        if (!cooldown && !cap) {
            limitHint.innerHTML = `<span class="ra-limit-off">No limits</span> — answers every matching reply, however often.`;
            return;
        }

        const parts = [];
        if (cooldown) parts.push(`waits ${cooldown} min before answering the same person again`);
        if (cap)      parts.push(`stops after ${cap} repl${cap === 1 ? 'y' : 'ies'} to one person a day`);

        limitHint.textContent = 'This rule ' + parts.join(', and ') + '.';
    }

    cooldownInput.addEventListener('input', syncLimitHints);
    maxRepliesInput.addEventListener('input', syncLimitHints);

    /* ══════════════ template sync ══════════════ */

    const syncStatus = document.getElementById('raSyncStatus');

    document.getElementById('raSyncBtn').addEventListener('click', function () {
        const btn = this;
        btn.disabled = true;
        btn.innerHTML = '<i class="fi fi-rr-refresh me-1"></i> Syncing…';
        syncStatus.textContent = 'Syncing from MSG91…';

        fetch(SYNC_URL, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF } })
            .then(() => fetch(FETCH_URL, { headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF } }))
            .then(res => res.json())
            .then(function (data) {
                templates = data.templates || [];
                // Every dropdown is rebuilt from the fresh list, keeping whatever
                // was already picked if it still exists.
                paintTriggerOptions();
                paintFallbackOptions();
                document.querySelectorAll('.rab-template, .rfs-template').forEach(function (select) {
                    const current = select.value;
                    select.innerHTML = templateOptions(current, 'Select template');
                });
                syncStatus.textContent = templates.length
                    ? `${templates.length} template(s) available.`
                    : 'No templates found in MSG91.';
            })
            .catch(function () {
                syncStatus.textContent = 'Sync failed. Check the logs.';
            })
            .finally(function () {
                btn.disabled = false;
                btn.innerHTML = '<i class="fi fi-rr-refresh me-1"></i> Sync templates';
            });
    });

    /* ══════════════ modal wiring ══════════════ */

    const modalEl = document.getElementById('replyRulesModal');
    const modal   = new bootstrap.Modal(modalEl);

    document.getElementById('raEditRulesBtn').addEventListener('click', function () {
        renderBranches(parseBranches());
        applyModeToAllCards();
        modal.show();
    });

    document.getElementById('raAddBranch').addEventListener('click', function () {
        const card = buildBranchCard({ match_type: 'contains', action_type: 'text', delay_unit: 'instant', is_active: true });
        branchList.appendChild(card);
        refreshBranchChrome();
        applyModeToCard(card);
    });

    document.getElementById('raRulesSaveBtn').addEventListener('click', function () {
        hiddenRules.value = JSON.stringify(collectBranches());
        renderSummary();
        modal.hide();
    });

    /* ══════════════ submit ══════════════ */

    const nameInput   = document.getElementById('ruleNameInput');
    const statusInput = document.getElementById('ruleStatusSelect');

    document.getElementById('replyRuleForm').addEventListener('submit', function () {
        // "Done" is what normally commits the modal's edits into hiddenRules —
        // but the page-level "Save Reply Rule" button submits this form too, and
        // sits outside the modal so it can be clicked without "Done" ever being
        // pressed. Without this, that path silently saves whatever hiddenRules
        // last held (e.g. dropping a delay just typed into an open branch).
        // Only when the modal has actually been opened does raBranchList hold
        // cards — otherwise collectBranches() would return [] and wipe every
        // branch on a save that never touched the modal at all.
        if (branchList.children.length) {
            hiddenRules.value = JSON.stringify(collectBranches());
        }

        document.getElementById('hiddenName').value   = nameInput.value.trim() || 'Untitled Reply Rule';
        document.getElementById('hiddenStatus').value = statusInput.value;
        document.getElementById('hiddenFallbackMappings').value =
            hiddenFallback.value === 'template' ? JSON.stringify(collectVariableMappings(fallbackExtras) || {}) : '';
        document.getElementById('hiddenFallbackMediaUrl').value  =
            hiddenFallback.value === 'template' ? (fallbackHost._mediaUrl  || '') : '';
        document.getElementById('hiddenFallbackMediaName').value =
            hiddenFallback.value === 'template' ? (fallbackHost._mediaName || '') : '';
        // Stage ids only mean anything with a pipeline chosen — the server
        // drops them otherwise anyway, but sending an empty array either way
        // keeps the two in step.
        document.getElementById('hiddenStageIds').value =
            pipelineSelect.value ? JSON.stringify(checkedStageIds) : '';
    });

    /* ══════════════ boot ══════════════ */

    paintTriggerOptions();
    setPipeline(SELECTED_PIPELINE, true);
    paintFallbackOptions();
    refreshMessageSelects();
    showFallbackPreview();
    setMode(hiddenMode.value || 'keyword');
    setFallback(hiddenFallback.value || 'none');
    syncLimitHints();

    if (hiddenFallback.value === 'template') {
        buildTemplateExtras(
            fallbackExtras,
            fallbackHost,
            fallbackSelect.value,
            {{ Illuminate\Support\Js::from(old('fallback_variable_mappings') ? json_decode(old('fallback_variable_mappings'), true) : ($isEdit ? $automation->fallback_variable_mappings : null)) }},
            document.getElementById('hiddenFallbackMediaUrl').value,
            document.getElementById('hiddenFallbackMediaName').value
        );
    }

    renderSummary();
    // The nodes need a laid-out DOM before their centres mean anything.
    setTimeout(drawFlow, 120);
})();
</script>
@endpush
