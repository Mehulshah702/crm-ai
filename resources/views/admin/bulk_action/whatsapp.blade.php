@extends('admin.layouts.admin')

@section('title', 'Bulk WhatsApp')

@push('css')
<style>
:root {
    --bulk-primary: #128C7E;   /* WhatsApp teal — readable with white text */
    --bulk-accent:  #25d366;   /* WhatsApp brand green — highlights & gradients */
}

/* ---------- Channel switcher ---------- */
.bulk-channel-switch {
    display: inline-flex;
    gap: 6px;
    background: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 12px;
    padding: 4px;
}
.bulk-channel-switch .bch {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 9px;
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--bs-secondary-color);
    text-decoration: none;
    border: 1px solid transparent;
    white-space: nowrap;
}
.bulk-channel-switch .bch.active {
    background: var(--bs-body-bg);
    color: var(--bulk-primary);
    border-color: rgba(18,140,126,0.25);
    box-shadow: 0 2px 8px rgba(18,140,126,0.10);
}
.bulk-channel-switch .bch.disabled {
    opacity: .55;
    cursor: not-allowed;
    pointer-events: none;
}
.bch .soon {
    font-size: 0.55rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    background: rgba(18,140,126,0.10);
    color: var(--bulk-primary);
    border-radius: 20px;
    padding: 1px 6px;
}

/* ---------- Config card ---------- */
.bulk-card { border: 1px solid var(--bs-border-color); border-radius: 14px; }
.bulk-step-num {
    width: 22px; height: 22px; border-radius: 50%;
    background: var(--bulk-primary); color: #fff;
    font-size: 0.7rem; font-weight: 700;
    display: inline-flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}
.bulk-step-title { font-size: 0.82rem; font-weight: 700; }

/* Source type segmented control */
.src-toggle { display: flex; gap: 8px; }
.src-toggle .src-opt {
    flex: 1;
    border: 1px solid var(--bs-border-color);
    border-radius: 10px;
    padding: 10px 12px;
    cursor: pointer;
    display: flex; align-items: center; gap: 10px;
    transition: border-color .15s, background .15s;
    background: var(--bs-body-bg);
}
.src-toggle .src-opt:hover { border-color: rgba(18,140,126,0.4); }
.src-toggle .src-opt.active {
    border-color: var(--bulk-primary);
    background: rgba(18,140,126,0.06);
    box-shadow: 0 0 0 3px rgba(18,140,126,0.10);
}
.src-toggle .src-opt .src-ico {
    width: 32px; height: 32px; border-radius: 8px;
    display: inline-flex; align-items: center; justify-content: center;
    background: rgba(18,140,126,0.10); color: var(--bulk-primary);
    flex-shrink: 0;
}
.src-toggle .src-opt .src-name { font-size: 0.8rem; font-weight: 600; line-height: 1.1; }
.src-toggle .src-opt .src-desc { font-size: 0.66rem; color: var(--bs-secondary-color); }

/* Pipeline / stage picker */
.pl-picker {
    max-height: 320px;
    overflow-y: auto;
    border: 1px solid var(--bs-border-color);
    border-radius: 12px;
    padding: 6px;
    background: var(--bs-body-bg);
}
.pl-group { border-radius: 10px; }
.pl-group + .pl-group { margin-top: 4px; }
.pl-group-head {
    display: flex; align-items: center; gap: 8px;
    padding: 8px 10px; border-radius: 8px; cursor: pointer;
    user-select: none;
}
.pl-group-head:hover { background: var(--bs-secondary-bg); }
.pl-group-head .pl-chevron { transition: transform .18s; color: var(--bs-secondary-color); font-size: .7rem; }
.pl-group.open .pl-group-head .pl-chevron { transform: rotate(90deg); }
.pl-group-name { font-size: 0.8rem; font-weight: 600; }
.pl-group-count {
    font-size: 0.6rem; font-weight: 700; color: var(--bulk-primary);
    background: rgba(18,140,126,0.10); border-radius: 20px; padding: 1px 8px;
}
.pl-stages { display: none; padding: 2px 8px 8px 34px; }
.pl-group.open .pl-stages { display: block; }
.pl-stage-row {
    display: flex; align-items: center; gap: 8px;
    padding: 5px 6px; border-radius: 7px;
}
.pl-stage-row:hover { background: var(--bs-secondary-bg); }
.pl-stage-row label { font-size: 0.78rem; margin: 0; cursor: pointer; }
.form-check-input:checked { background-color: var(--bulk-primary); border-color: var(--bulk-primary); }

/* Selected chips */
.sel-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.sel-chip {
    display: inline-flex; align-items: center; gap: 6px;
    font-size: 0.68rem; font-weight: 600;
    background: rgba(18,140,126,0.08); color: var(--bulk-primary);
    border: 1px solid rgba(18,140,126,0.2);
    border-radius: 20px; padding: 3px 6px 3px 10px;
}
.sel-chip .rm { cursor: pointer; display: inline-flex; opacity: .7; }
.sel-chip .rm:hover { opacity: 1; color: var(--bs-danger); }

/* Recipient estimate */
.est-box {
    border: 1px dashed rgba(18,140,126,0.35);
    background: rgba(18,140,126,0.04);
    border-radius: 12px; padding: 12px 14px;
    display: flex; align-items: center; gap: 12px;
}
.est-num { font-size: 1.4rem; font-weight: 800; color: var(--bulk-primary); line-height: 1; }

/* Template preview */
.tpl-preview {
    border: 1px solid var(--bs-border-color);
    border-radius: 10px; padding: 10px 12px;
    font-size: 0.78rem; background: var(--bs-secondary-bg);
    white-space: pre-wrap; word-break: break-word;
    min-height: 60px; color: var(--bs-body-color);
}
.tpl-preview .ph {
    background: rgba(18,140,126,0.14); color: var(--bulk-primary);
    border-radius: 5px; padding: 0 4px; font-weight: 600;
}

/* ---------- Variable mapping (WhatsApp-specific) ---------- */
.vm-section {
    margin-top: 10px;
    padding: 10px 12px;
    background: rgba(37,211,102,0.05);
    border: 1px solid rgba(37,211,102,0.28);
    border-radius: 10px;
}
.vm-title {
    font-size: 0.68rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: .04em; color: var(--bulk-primary);
    display: flex; align-items: center; gap: 6px; margin-bottom: 8px;
}
.vm-row { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; }
.vm-row:last-child { margin-bottom: 0; }
.vm-label {
    flex-shrink: 0; width: 92px;
    font-size: 0.72rem; font-weight: 600; color: var(--bs-body-color);
}
.vm-label .vm-tag {
    font-size: 0.6rem; font-weight: 700; color: var(--bulk-primary);
    background: rgba(18,140,126,0.12); border-radius: 5px; padding: 1px 5px;
    text-transform: uppercase; letter-spacing: .02em;
}
.vm-select, .vm-custom {
    flex: 1; min-width: 0;
    border: 1px solid var(--bs-border-color); border-radius: 7px;
    padding: 4px 8px; font-size: 0.76rem;
    background: var(--bs-body-bg); color: var(--bs-body-color);
}
.vm-select:focus, .vm-custom:focus { outline: none; border-color: var(--bulk-accent); }
.vm-custom { display: none; }
.vm-empty { font-size: 0.72rem; color: var(--bs-secondary-color); }

/* ---------- Header media (templates whose header is an image/video/doc) ---------- */
.media-section { background: rgba(18,140,126,0.05); border-color: rgba(18,140,126,0.28); }
.media-title-req {
    font-size: 0.58rem; font-weight: 700; letter-spacing: .03em;
    color: #b02a37; background: rgba(220,53,69,0.12);
    border-radius: 5px; padding: 1px 5px; margin-left: auto;
}
.media-tabs { display: flex; gap: 6px; margin-bottom: 8px; }
.media-tabs .mt {
    font-size: 0.7rem; font-weight: 600; padding: 3px 10px; border-radius: 20px;
    border: 1px solid var(--bs-border-color); background: var(--bs-body-bg);
    color: var(--bs-secondary-color); cursor: pointer;
}
.media-tabs .mt.active { background: var(--bulk-primary); border-color: var(--bulk-primary); color: #fff; }
.media-pane { display: none; }
.media-pane.active { display: block; }
.media-hint { font-size: 0.66rem; color: var(--bs-secondary-color); margin-top: 6px; }
.media-preview {
    display: none; align-items: center; gap: 10px; margin-top: 8px;
    border: 1px solid var(--bs-border-color); border-radius: 9px;
    padding: 6px 8px; background: var(--bs-body-bg);
}
.media-preview.on { display: flex; }
.media-preview img {
    width: 46px; height: 46px; object-fit: cover; border-radius: 7px;
    background: var(--bs-secondary-bg); flex-shrink: 0;
}
.media-preview .mp-name {
    font-size: 0.72rem; font-weight: 600; min-width: 0;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.media-preview .mp-sub {
    font-size: 0.64rem; color: var(--bs-secondary-color);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}

/* ---------- Queue panel ---------- */
.queue-stats { display: flex; flex-wrap: wrap; gap: 10px; }
.qstat {
    flex: 1; min-width: 96px;
    border: 1px solid var(--bs-border-color);
    border-radius: 12px; padding: 10px 12px;
    background: var(--bs-body-bg);
}
.qstat .qs-num { font-size: 1.15rem; font-weight: 800; line-height: 1; }
.qstat .qs-lbl { font-size: 0.62rem; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); font-weight: 600; margin-top: 4px; }
.qstat.total  .qs-num { color: var(--bs-body-color); }
.qstat.sent   .qs-num { color: #1a7a30; }
.qstat.failed .qs-num { color: #dc3545; }
.qstat.pending .qs-num { color: #b5850b; }

.progress-wrap { height: 8px; border-radius: 20px; background: var(--bs-secondary-bg); overflow: hidden; }
.progress-wrap .bar { height: 100%; width: 0; background: linear-gradient(90deg,#25d366,#128C7E); transition: width .3s ease; }

.q-filter-tabs { display: flex; gap: 6px; flex-wrap: wrap; }
.q-filter-tabs .qft {
    font-size: 0.72rem; font-weight: 600; padding: 4px 12px; border-radius: 20px;
    border: 1px solid var(--bs-border-color); background: var(--bs-body-bg);
    color: var(--bs-secondary-color); cursor: pointer;
}
.q-filter-tabs .qft.active { background: var(--bulk-primary); border-color: var(--bulk-primary); color: #fff; }
.q-filter-tabs .qft .cnt { opacity: .8; }

.q-list { display: flex; flex-direction: column; gap: 6px; max-height: 460px; overflow-y: auto; }
.q-row {
    display: flex; align-items: center; gap: 12px;
    border: 1px solid var(--bs-border-color); border-radius: 10px;
    padding: 9px 12px; background: var(--bs-body-bg);
}
.q-row .q-avatar {
    width: 34px; height: 34px; border-radius: 50%; flex-shrink: 0;
    background: linear-gradient(135deg,#25d366,#128C7E); color: #fff;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.72rem; font-weight: 700; text-transform: uppercase;
}
.q-row .q-name { font-size: 0.8rem; font-weight: 600; line-height: 1.15; }
.q-row .q-meta { font-size: 0.68rem; color: var(--bs-secondary-color); }
.q-badge {
    font-size: 0.62rem; font-weight: 700; border-radius: 20px; padding: 3px 9px;
    display: inline-flex; align-items: center; gap: 5px; white-space: nowrap;
}
.q-badge.pending { background: rgba(173,181,189,0.18); color: #6c757d; }
.q-badge.sending { background: rgba(245,166,35,0.14); color: #b5850b; }
.q-badge.sent    { background: rgba(40,167,69,0.14);  color: #1a7a30; }
.q-badge.failed  { background: rgba(220,53,69,0.12);  color: #dc3545; }
.q-spin { width: 10px; height: 10px; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: qspin .6s linear infinite; }
@keyframes qspin { to { transform: rotate(360deg); } }

/* Queue status pill */
.queue-status {
    display: inline-flex; align-items: center; gap: 6px;
    font-size: 0.74rem; font-weight: 600;
    padding: 5px 12px; border-radius: 20px; white-space: nowrap;
}
.queue-status.sending { background: rgba(245,166,35,0.14); color: #b5850b; }
.queue-status.pending { background: rgba(18,140,126,0.12); color: var(--bulk-primary); }
.queue-status.sent    { background: rgba(40,167,69,0.14);  color: #1a7a30; }
.queue-status.failed  { background: rgba(220,53,69,0.12);  color: #dc3545; }

.empty-queue {
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    padding: 60px 20px; color: var(--bs-secondary-color); text-align: center;
}
.empty-queue .ei {
    width: 74px; height: 74px; border-radius: 50%;
    background: rgba(18,140,126,0.08); color: var(--bulk-primary);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.8rem; margin-bottom: 16px;
}
.demo-note {
    font-size: 0.66rem; color: var(--bs-secondary-color);
    background: var(--bs-secondary-bg); border-radius: 8px; padding: 4px 10px;
    display: inline-flex; align-items: center; gap: 6px;
}

/* ---------- Toasts ---------- */
.bulk-toast-wrap {
    position: fixed;
    top: 84px;
    right: 22px;
    z-index: 3000;
    display: flex;
    flex-direction: column;
    gap: 10px;
    max-width: 350px;
    pointer-events: none;
}
.bulk-toast {
    pointer-events: auto;
    display: flex;
    align-items: flex-start;
    gap: 11px;
    min-width: 270px;
    background: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 12px;
    padding: 12px 12px 12px 14px;
    box-shadow: 0 12px 32px rgba(16,24,40,0.14);
    position: relative;
    overflow: hidden;
    transform: translateX(130%);
    opacity: 0;
    transition: transform .38s cubic-bezier(.22,1,.36,1), opacity .3s ease;
}
.bulk-toast.show { transform: translateX(0); opacity: 1; }
.bulk-toast.hide { transform: translateX(130%); opacity: 0; }
.bulk-toast .bt-icon {
    width: 30px; height: 30px; border-radius: 50%;
    display: inline-flex; align-items: center; justify-content: center;
    flex-shrink: 0; font-size: 0.86rem; color: #fff; margin-top: 1px;
}
.bulk-toast.success .bt-icon { background: #12b76a; }
.bulk-toast.error   .bt-icon { background: #f04438; }
.bulk-toast.warning .bt-icon { background: #f79009; }
.bulk-toast.info    .bt-icon { background: var(--bulk-primary); }
.bulk-toast .bt-body { flex: 1; min-width: 0; }
.bulk-toast .bt-title {
    font-size: 0.82rem; font-weight: 600; line-height: 1.35;
    color: var(--bs-heading-color); word-break: break-word;
}
.bulk-toast .bt-close {
    border: none; background: transparent; cursor: pointer; padding: 0;
    width: 20px; height: 20px; flex-shrink: 0; border-radius: 5px;
    display: inline-flex; align-items: center; justify-content: center;
    color: var(--bs-secondary-color); font-size: 12px; line-height: 1;
    transition: background .15s, color .15s;
}
.bulk-toast .bt-close:hover { background: var(--bs-secondary-bg); color: var(--bs-body-color); }
.bulk-toast .bt-progress {
    position: absolute; left: 0; bottom: 0; height: 3px; width: 100%;
    transform-origin: left; animation: bt-progress linear forwards;
    opacity: .85;
}
.bulk-toast.success .bt-progress { background: #12b76a; }
.bulk-toast.error   .bt-progress { background: #f04438; }
.bulk-toast.warning .bt-progress { background: #f79009; }
.bulk-toast.info    .bt-progress { background: var(--bulk-primary); }
@keyframes bt-progress { from { width: 100%; } to { width: 0%; } }

/* ---------- Audience filters ---------- */
.filter-panel { border: 1px solid var(--bs-border-color); border-radius: 12px; overflow: hidden; }
.filter-head {
    display: flex; align-items: center; gap: 8px;
    padding: 10px 12px; cursor: pointer; user-select: none;
    background: var(--bs-body-bg);
}
.filter-head:hover { background: var(--bs-secondary-bg); }
.filter-head .fh-ico { color: var(--bulk-primary); }
.filter-head .fh-chevron {
    transition: transform .18s; color: var(--bs-secondary-color);
    font-size: .72rem; margin-left: auto;
}
.filter-panel.open .filter-head .fh-chevron { transform: rotate(90deg); }
.filter-title { font-size: 0.82rem; font-weight: 700; }
.filter-badge {
    font-size: 0.6rem; font-weight: 700; color: #fff; background: var(--bulk-primary);
    border-radius: 20px; padding: 1px 7px; display: none;
}
.filter-badge.on { display: inline-block; }
.filter-body { display: none; padding: 10px 12px; border-top: 1px solid var(--bs-border-color); }
.filter-panel.open .filter-body { display: block; }
.filter-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 10px; }
.filter-field label {
    display: block; font-size: 0.64rem; font-weight: 700; text-transform: uppercase;
    letter-spacing: .03em; color: var(--bs-secondary-color); margin-bottom: 3px;
}
.filter-field select {
    width: 100%; border: 1px solid var(--bs-border-color); border-radius: 7px;
    padding: 4px 8px; font-size: 0.76rem; background: var(--bs-body-bg); color: var(--bs-body-color);
}
.filter-field select:focus { outline: none; border-color: var(--bulk-accent); }
.filter-actions { display: flex; justify-content: flex-end; margin-top: 8px; }

/* Make the select2 location dropdowns match the compact native selects */
.filter-field .select2-container { width: 100% !important; }
.filter-field .select2-container--default .select2-selection--single {
    height: 30px; border: 1px solid var(--bs-border-color); border-radius: 7px;
    background: var(--bs-body-bg);
}
.filter-field .select2-container--default .select2-selection--single .select2-selection__rendered {
    line-height: 28px; font-size: 0.76rem; color: var(--bs-body-color); padding-left: 8px;
}
.filter-field .select2-container--default .select2-selection--single .select2-selection__arrow { height: 28px; }
.filter-field .select2-container--default .select2-selection--single .select2-selection__placeholder { color: var(--bs-secondary-color); }
</style>
@endpush

@section('content')

@php
    $salesJs = $salesPipelines->map(fn($p) => [
        'id'     => $p->id,
        'name'   => $p->name,
        'stages' => $p->stages->map(fn($s) => ['id' => $s->id, 'name' => $s->name])->values(),
    ])->values();

    $dsJs = $dataSources->map(fn($p) => [
        'id'     => $p->id,
        'name'   => $p->name,
        'stages' => $p->stages->map(fn($s) => ['id' => $s->id, 'name' => $s->name])->values(),
    ])->values();

    // $whatsappTemplates already carries: id, name, template_name, namespace, body_text, variables[]
    $tplJs = collect($whatsappTemplates)->values();

    // Audience filters. 'ref' fields use an id => name option list; 'text'
    // fields use the distinct stored values (value == label). Country/State/City
    // are NOT here — they render as cascading location-library dropdowns (same
    // JSON source as the contact form) between these two groups.
    $preFilters = [
        ['id' => 'f_source',       'key' => 'source_id',       'label' => 'Source',       'type' => 'ref',  'options' => $filterOptions['sources']],
        ['id' => 'f_contact_type', 'key' => 'contact_type_id', 'label' => 'Contact Type', 'type' => 'ref',  'options' => $filterOptions['contact_types']],
    ];
    $postFilters = [
        ['id' => 'f_taluka',      'key' => 'taluka',       'label' => 'Taluka',      'type' => 'text', 'options' => $filterOptions['talukas']],
        ['id' => 'f_district',    'key' => 'district',     'label' => 'District',    'type' => 'text', 'options' => $filterOptions['districts']],
        ['id' => 'f_zip',         'key' => 'zip_code',     'label' => 'Zip Code',    'type' => 'text', 'options' => $filterOptions['zip_codes']],
        ['id' => 'f_transport',   'key' => 'transport_id', 'label' => 'Transport',   'type' => 'ref',  'options' => $filterOptions['transports']],
        ['id' => 'f_destination', 'key' => 'destination',  'label' => 'Destination', 'type' => 'text', 'options' => $filterOptions['destinations']],
        ['id' => 'f_branding',    'key' => 'branding_id',  'label' => 'Branding',    'type' => 'ref',  'options' => $filterOptions['brandings']],
    ];
@endphp

<div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item">Bulk Action</li>
                <li class="breadcrumb-item active">Bulk WhatsApp</li>
            </ol>
        </nav>
    </div>

    <div class="bulk-channel-switch">
        <a href="{{ route('admin.bulk-action.sms') }}" class="bch">
            <i class="fi fi-rr-comment-sms"></i> SMS
        </a>
        <a href="{{ route('admin.bulk-action.whatsapp') }}" class="bch active">
            <i class="fab fa-whatsapp"></i> WhatsApp
        </a>
        <a href="{{ route('admin.bulk-action.email') }}" class="bch">
            <i class="fi fi-rr-envelope"></i> Email
        </a>
    </div>
</div>

@unless($hasWhatsappAccount)
    <div class="alert alert-warning d-flex align-items-center gap-2 mb-3" role="alert">
        <i class="fi fi-rr-triangle-warning"></i>
        <div>
            No active WhatsApp account is configured. You can still build a queue, but sending needs an account.
            <a href="{{ route('admin.whatsapp-accounts.create') }}" class="fw-semibold">Add WhatsApp Account</a>.
        </div>
    </div>
@endunless

<div class="row g-3">

    {{-- ================= LEFT: Audience & message ================= --}}
    <div class="col-xl-4 col-lg-5">
        <div class="card bulk-card">
            <div class="card-header">
                <h6 class="card-title mb-0"><i class="fi fi-rr-users me-1 text-primary"></i> Audience &amp; Message</h6>
            </div>
            <div class="card-body d-flex flex-column gap-4">

                {{-- Step 1: Source --}}
                <div>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="bulk-step-num">1</span>
                        <span class="bulk-step-title">Choose Source</span>
                    </div>
                    <div class="src-toggle">
                        <div class="src-opt active" data-source="sales">
                            <span class="src-ico"><i class="fi fi-rr-list"></i></span>
                            <span>
                                <span class="src-name d-block">Sales Pipeline</span>
                                <span class="src-desc">Leads inside pipelines</span>
                            </span>
                        </div>
                        <div class="src-opt" data-source="datasource">
                            <span class="src-ico"><i class="fi fi-rr-database"></i></span>
                            <span>
                                <span class="src-name d-block">Data Source</span>
                                <span class="src-desc">Raw captured contacts</span>
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Step 2: Pipelines & Stages --}}
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <span class="bulk-step-num">2</span>
                            <span class="bulk-step-title">Select Stages</span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <a href="javascript:void(0)" id="expandAllBtn" class="text-2xs text-muted text-decoration-none">Expand all</a>
                            <span class="text-muted">·</span>
                            <a href="javascript:void(0)" id="clearStagesBtn" class="text-2xs text-danger text-decoration-none">Clear</a>
                        </div>
                    </div>
                    <p class="text-2xs text-muted mb-2">Pick one or more stages across one or more pipelines.</p>
                    <div class="pl-picker" id="pipelineStageList"><!-- rendered by JS --></div>

                    <div class="mt-2 sel-chips" id="selectedChips"></div>
                </div>

                {{-- Refine audience (optional): filter by contact attributes --}}
                <div class="filter-panel open" id="filterPanel">
                    <div class="filter-head" id="filterHead">
                        <i class="fi fi-rr-filter fh-ico"></i>
                        <span class="filter-title">Refine Audience</span>
                        <span class="text-2xs text-muted">optional</span>
                        <span class="filter-badge" id="filterBadge">0</span>
                        <i class="fi fi-rr-angle-right fh-chevron"></i>
                    </div>
                    <div class="filter-body">
                        <p class="text-2xs text-muted mb-2">Narrow the selected stages to contacts matching these details.</p>
                        <div class="filter-grid">
                            @foreach($preFilters as $f)
                                <div class="filter-field">
                                    <label for="{{ $f['id'] }}">{{ $f['label'] }}</label>
                                    <select id="{{ $f['id'] }}" class="js-filter" data-filter-key="{{ $f['key'] }}">
                                        <option value="">Any</option>
                                        @if($f['type'] === 'ref')
                                            @foreach($f['options'] as $opt)
                                                <option value="{{ $opt->id }}">{{ $opt->name }}</option>
                                            @endforeach
                                        @else
                                            @foreach($f['options'] as $opt)
                                                <option value="{{ $opt }}">{{ $opt }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>
                            @endforeach

                            {{-- Country → State → City: cascading dropdowns from the shared
                                 location JSON (same source as the contact form). The visible
                                 select2 holds the location id; the hidden .js-filter holds the
                                 NAME that is actually stored on the contact. --}}
                            <div class="filter-field">
                                <label for="f_country_select">Country</label>
                                <select id="f_country_select"></select>
                                <input type="hidden" id="f_country" class="js-filter" data-filter-key="country">
                            </div>
                            <div class="filter-field">
                                <label for="f_state_select">State</label>
                                <select id="f_state_select"></select>
                                <input type="hidden" id="f_state" class="js-filter" data-filter-key="state">
                            </div>
                            <div class="filter-field">
                                <label for="f_city_select">City</label>
                                <select id="f_city_select"></select>
                                <input type="hidden" id="f_city" class="js-filter" data-filter-key="city">
                            </div>

                            @foreach($postFilters as $f)
                                <div class="filter-field">
                                    <label for="{{ $f['id'] }}">{{ $f['label'] }}</label>
                                    <select id="{{ $f['id'] }}" class="js-filter" data-filter-key="{{ $f['key'] }}">
                                        <option value="">Any</option>
                                        @if($f['type'] === 'ref')
                                            @foreach($f['options'] as $opt)
                                                <option value="{{ $opt->id }}">{{ $opt->name }}</option>
                                            @endforeach
                                        @else
                                            @foreach($f['options'] as $opt)
                                                <option value="{{ $opt }}">{{ $opt }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>
                            @endforeach
                        </div>
                        <div class="filter-actions">
                            <a href="javascript:void(0)" id="clearFiltersBtn" class="text-2xs text-danger text-decoration-none">
                                <i class="fi fi-rr-cross-small"></i> Clear filters
                            </a>
                        </div>
                    </div>
                </div>

                {{-- Step 3: Template + variable mapping --}}
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <span class="bulk-step-num">3</span>
                            <span class="bulk-step-title">WhatsApp Template</span>
                        </div>
                        <button class="btn btn-white btn-sm btn-shadow py-1 px-2" id="syncTplBtn" type="button" title="Sync approved templates from MSG91">
                            <i class="fi fi-rr-refresh me-1"></i> Sync
                        </button>
                    </div>
                    @if(collect($whatsappTemplates)->isEmpty())
                        <div class="alert alert-light border mb-0 py-2 px-3 text-2xs">
                            No WhatsApp templates found. Click <strong>Sync</strong> to pull them from MSG91, or
                            <a href="{{ route('admin.whatsapp-api-templates.index') }}" class="fw-semibold">manage templates</a>.
                        </div>
                    @else
                        <select class="form-select form-select-sm mb-2" id="templateSelect">
                            <option value="">— Select a template —</option>
                            @foreach($whatsappTemplates as $t)
                                <option value="{{ $t['id'] }}">{{ $t['name'] }}</option>
                            @endforeach
                        </select>
                        <div class="tpl-preview text-muted" id="templatePreview">Select a template to preview the message…</div>
                        {{-- Header media picker is injected here by JS when the template's header is an image/video/document --}}
                        <div id="mediaWrap"></div>
                        {{-- Variable mapping rows are injected here by JS when the template has {{n}} placeholders --}}
                        <div id="varMapWrap"></div>
                    @endif
                </div>

                {{-- Estimate + action --}}
                <div>
                    <div class="mb-3">
                        <label for="queueName" class="form-label fw-semibold small mb-1">
                            Queue Name <span class="text-muted fw-normal">(optional)</span>
                        </label>
                        <input type="text" class="form-control form-control-sm" id="queueName" maxlength="255"
                            placeholder="e.g. Mumbai leads — July offer">
                    </div>

                    <div class="est-box mb-3">
                        <span class="est-num" id="estNum">0</span>
                        <div>
                            <div style="font-size:0.78rem;font-weight:600;">Recipients selected</div>
                            <div class="text-2xs text-muted" id="estSub">Select stages to build your audience</div>
                        </div>
                    </div>

                    <div class="d-grid gap-2">
                        <button class="btn btn-success btn-sm waves-effect waves-light" id="buildQueueBtn">
                            <i class="fi fi-rr-layers me-1"></i> Build Sending Queue
                        </button>
                        <button class="btn btn-white btn-sm btn-shadow" id="resetAllBtn">
                            <i class="fi fi-rr-refresh me-1"></i> Reset
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </div>

    {{-- ================= RIGHT: Sending queue ================= --}}
    <div class="col-xl-8 col-lg-7">
        <div class="card bulk-card">
            <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h6 class="card-title mb-0"><i class="fab fa-whatsapp me-1" style="color:#25d366;"></i> Sending Queue</h6>
                    <select id="batchSelect" class="form-select form-select-sm d-none" style="width:auto;min-width:200px;" title="Load a previous batch"></select>
                    <button class="btn btn-white btn-sm btn-shadow btn-icon text-danger d-none" id="clearBatchBtn" title="Clear this queue">
                        <i class="fi fi-rr-trash"></i>
                    </button>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="queue-status d-none" id="queueStatus"></span>
                    <button class="btn btn-white btn-sm btn-shadow d-none" id="resendBtn" title="Resend the message to everyone in this batch">
                        <i class="fi fi-rr-refresh me-1"></i> Resend
                    </button>
                    <button class="btn btn-white btn-sm btn-shadow text-warning" id="bulkRetryBtn" disabled>
                        <i class="fi fi-rr-rotate-right me-1"></i> Retry Failed
                    </button>
                </div>
            </div>

            <div class="card-body">

                {{-- Stats --}}
                <div class="queue-stats mb-3">
                    <div class="qstat total"><div class="qs-num" id="statTotal">0</div><div class="qs-lbl">Total</div></div>
                    <div class="qstat pending"><div class="qs-num" id="statPending">0</div><div class="qs-lbl">Queued</div></div>
                    <div class="qstat"><div class="qs-num text-warning" id="statSending">0</div><div class="qs-lbl">Sending</div></div>
                    <div class="qstat sent"><div class="qs-num" id="statSent">0</div><div class="qs-lbl">Sent</div></div>
                    <div class="qstat failed"><div class="qs-num" id="statFailed">0</div><div class="qs-lbl">Failed</div></div>
                </div>

                {{-- Progress --}}
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <span class="text-2xs text-muted">Progress</span>
                    <span class="text-2xs text-muted"><span id="progPct">0</span>%</span>
                </div>
                <div class="progress-wrap mb-3"><div class="bar" id="progBar"></div></div>

                {{-- Filters --}}
                <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-2">
                    <div class="q-filter-tabs" id="filterTabs">
                        <span class="qft active" data-filter="all">All <span class="cnt" id="fAll">0</span></span>
                        <span class="qft" data-filter="pending">Queued <span class="cnt" id="fPending">0</span></span>
                        <span class="qft" data-filter="sending">Sending <span class="cnt" id="fSending">0</span></span>
                        <span class="qft" data-filter="sent">Sent <span class="cnt" id="fSent">0</span></span>
                        <span class="qft" data-filter="failed">Failed <span class="cnt" id="fFailed">0</span></span>
                    </div>
                    <span class="demo-note"><i class="fi fi-rr-info"></i> Sending will run in the background</span>
                </div>

                {{-- List --}}
                <div class="q-list" id="queueList">
                    <div class="empty-queue" id="queueEmpty">
                        <div class="ei"><i class="fab fa-whatsapp"></i></div>
                        <h6 class="fw-semibold mb-1">Your queue is empty</h6>
                        <p class="mb-0" style="font-size:0.8rem;max-width:340px;">
                            Choose a source, select stages and a template on the left, then
                            <strong>Build Sending Queue</strong> to load recipients here.
                        </p>
                    </div>
                </div>

            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
(function () {
    // ---- Data from server ----
    const SOURCES = {
        sales:      @json($salesJs),
        datasource: @json($dsJs),
    };
    const TEMPLATES = @json($tplJs);   // [{id,name,template_name,namespace,body_text,variables:[{component,position}],header_format}]
    const RECENT    = @json($recentBatches);   // [{id,status,source_type,template,total_count,sent_count,failed_count,created_at}]

    // CRM fields available for variable mapping (dotted keys match the WhatsApp send job).
    const CRM_FIELDS = [
        { value: 'contact.name',  label: 'Contact Name' },
        { value: 'contact.phone', label: 'Contact Phone' },
        { value: 'contact.email', label: 'Contact Email' },
        { value: 'lead.title',    label: 'Lead Title' },
        { value: 'lead.value',    label: 'Lead Value' },
        { value: 'lead.status',   label: 'Lead Status' },
        { value: 'pipeline.name', label: 'Pipeline Name' },
        { value: 'stage.name',    label: 'Stage Name' },
        { value: 'date.today',    label: "Today's Date" },
        { value: 'custom',        label: 'Custom Text…' },
    ];

    // ---- Endpoints (BID/RID replaced at call time) ----
    const URLS = {
        preview:     '{{ route('admin.bulk-action.whatsapp.preview') }}',
        media:       '{{ route('admin.bulk-action.whatsapp.media') }}',
        store:       '{{ route('admin.bulk-action.whatsapp.store') }}',
        status:      '{{ route('admin.bulk-action.whatsapp.status', ['batch' => 'BID']) }}',
        start:       '{{ route('admin.bulk-action.whatsapp.start', ['batch' => 'BID']) }}',
        retryFailed: '{{ route('admin.bulk-action.whatsapp.retry-failed', ['batch' => 'BID']) }}',
        retryOne:    '{{ route('admin.bulk-action.whatsapp.recipient.retry', ['batch' => 'BID', 'recipient' => 'RID']) }}',
        resend:      '{{ route('admin.bulk-action.whatsapp.resend', ['batch' => 'BID']) }}',
        destroy:     '{{ route('admin.bulk-action.whatsapp.destroy', ['batch' => 'BID']) }}',
        syncTpl:     '{{ route('admin.whatsapp-api-templates.sync') }}',
    };
    const CSRF = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    // WhatsApp placeholders use double curly braces. We build those brace pairs
    // from single characters so Blade never sees an echo token in this script.
    const LB = '{' + '{';   // opening brace pair
    const RB = '}' + '}';   // closing brace pair

    // ---- State ----
    const state = {
        sourceType: 'sales',
        selected: {},            // key -> { key, stageId, stageName, pipelineId, pipelineName }
        templateId: '',
        headerMedia: { url: '', name: '' },   // media header of the selected template (see renderMediaUI)
        batchId: null,
        recipients: [],          // { id, name, phone, stage_name, pipeline_name, status, error }
        batches: RECENT.slice(), // recent batches shown in the selector
        filter: 'all',
        polling: false,
        pollTimer: null,
        previewTimer: null,
        previewSeq: 0,
    };

    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s == null ? '' : s)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
        .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
    const initials = (n) => {
        const p = String(n||'').trim().split(/\s+/).filter(Boolean);
        if (!p.length) return '?';
        return (p.length === 1 ? p[0].slice(0,2) : p[0][0]+p[p.length-1][0]).toUpperCase();
    };
    const fieldLabel = (v) => (CRM_FIELDS.find(f => f.value === v) || {}).label || v;

    // ---- Audience filters ----
    // Collect the non-empty filter selects into { filter_key: value }.
    function collectFilters() {
        const out = {};
        document.querySelectorAll('.js-filter').forEach(sel => {
            const v = (sel.value || '').trim();
            if (v !== '') out[sel.dataset.filterKey] = v;
        });
        return out;
    }
    const activeFilterCount = () => Object.keys(collectFilters()).length;
    function updateFilterBadge() {
        const n = activeFilterCount();
        const b = $('filterBadge');
        if (b) { b.textContent = n; b.classList.toggle('on', n > 0); }
    }

    async function api(url, method, body) {
        const opts = { method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF } };
        if (body !== undefined) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        try {
            const res = await fetch(url, opts);
            let data = {};
            try { data = await res.json(); } catch (e) {}
            return { ok: res.ok, status: res.status, data };
        } catch (e) {
            return { ok: false, status: 0, data: { message: 'Network error.' } };
        }
    }

    // Multipart POST — api() only speaks JSON, and the header-media upload
    // needs a file body.
    async function upload(url, file) {
        const fd = new FormData();
        fd.append('file', file);
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: fd,
            });
            let data = {};
            try { data = await res.json(); } catch (e) {}
            return { ok: res.ok, status: res.status, data };
        } catch (e) {
            return { ok: false, status: 0, data: { message: 'Network error.' } };
        }
    }

    // Lightweight, on-brand toast
    function ensureToastWrap() {
        let w = document.getElementById('bulkToastWrap');
        if (!w) {
            w = document.createElement('div');
            w.id = 'bulkToastWrap';
            w.className = 'bulk-toast-wrap';
            document.body.appendChild(w);
        }
        return w;
    }

    function toast(type, title) {
        const icons = { success: 'fi-rr-check', error: 'fi-rr-cross-small', warning: 'fi-rr-exclamation', info: 'fi-rr-info' };
        const kind  = icons[type] ? type : 'info';
        const dur   = type === 'error' ? 4200 : 3000;

        const wrap = ensureToastWrap();
        const el = document.createElement('div');
        el.className = 'bulk-toast ' + kind;
        el.innerHTML =
            `<span class="bt-icon"><i class="fi ${icons[kind]}"></i></span>` +
            `<div class="bt-body"><div class="bt-title">${esc(title)}</div></div>` +
            `<button class="bt-close" aria-label="Dismiss"><i class="fi fi-rr-cross-small"></i></button>` +
            `<span class="bt-progress" style="animation-duration:${dur}ms"></span>`;
        wrap.appendChild(el);

        requestAnimationFrame(() => el.classList.add('show'));

        let removed = false;
        const remove = () => {
            if (removed) return;
            removed = true;
            clearTimeout(timer);
            el.classList.remove('show');
            el.classList.add('hide');
            setTimeout(() => el.remove(), 380);
        };
        const timer = setTimeout(remove, dur);
        el.querySelector('.bt-close').addEventListener('click', remove);
    }

    // ================= Source & stage picker =================
    function renderPipelineList() {
        const wrap = $('pipelineStageList');
        const list = SOURCES[state.sourceType] || [];
        if (!list.length) {
            wrap.innerHTML = `<div class="text-center text-muted py-4" style="font-size:0.8rem;">
                <i class="fi fi-rr-inbox d-block mb-2" style="font-size:1.4rem;"></i>No ${state.sourceType === 'sales' ? 'pipelines' : 'data sources'} found.</div>`;
            return;
        }
        let html = '';
        list.forEach((p, idx) => {
            const stages = p.stages || [];
            html += `<div class="pl-group ${idx === 0 ? 'open' : ''}" data-pipeline="${p.id}">
                <div class="pl-group-head js-group-toggle">
                    <i class="fi fi-rr-angle-right pl-chevron"></i>
                    <input class="form-check-input mt-0 js-pipeline-check" type="checkbox" data-pipeline="${p.id}" title="Select all stages">
                    <span class="pl-group-name flex-grow-1">${esc(p.name)}</span>
                    <span class="pl-group-count">${stages.length} stage${stages.length!==1?'s':''}</span>
                </div>
                <div class="pl-stages">`;
            if (!stages.length) {
                html += `<div class="text-muted text-2xs px-1 py-1">No stages.</div>`;
            }
            stages.forEach(s => {
                const key = state.sourceType + '-' + s.id;
                const checked = state.selected[key] ? 'checked' : '';
                html += `<div class="pl-stage-row">
                    <input class="form-check-input mt-0 js-stage-check" type="checkbox" id="st-${key}" ${checked}
                        data-key="${key}" data-stage="${s.id}" data-stage-name="${esc(s.name)}"
                        data-pipeline="${p.id}" data-pipeline-name="${esc(p.name)}">
                    <label for="st-${key}">${esc(s.name)}</label>
                </div>`;
            });
            html += `</div></div>`;
        });
        wrap.innerHTML = html;
        bindPickerEvents();
        refreshPipelineChecks();
    }

    function bindPickerEvents() {
        document.querySelectorAll('.js-group-toggle').forEach(h => {
            h.addEventListener('click', (e) => {
                if (e.target.classList.contains('js-pipeline-check')) return;
                h.closest('.pl-group').classList.toggle('open');
            });
        });
        document.querySelectorAll('.js-pipeline-check').forEach(cb => {
            cb.addEventListener('change', () => {
                const group = cb.closest('.pl-group');
                group.querySelectorAll('.js-stage-check').forEach(sc => {
                    sc.checked = cb.checked;
                    toggleStage(sc, cb.checked);
                });
                syncSummary();
            });
        });
        document.querySelectorAll('.js-stage-check').forEach(cb => {
            cb.addEventListener('change', () => {
                toggleStage(cb, cb.checked);
                refreshPipelineChecks();
                syncSummary();
            });
        });
    }

    function toggleStage(cb, on) {
        const key = cb.dataset.key;
        if (on) {
            state.selected[key] = {
                key,
                stageId: cb.dataset.stage,
                stageName: cb.dataset.stageName,
                pipelineId: cb.dataset.pipeline,
                pipelineName: cb.dataset.pipelineName,
            };
        } else {
            delete state.selected[key];
        }
    }

    function refreshPipelineChecks() {
        document.querySelectorAll('.pl-group').forEach(group => {
            const stageChecks = [...group.querySelectorAll('.js-stage-check')];
            const pipeCheck = group.querySelector('.js-pipeline-check');
            if (!stageChecks.length || !pipeCheck) return;
            const checkedCount = stageChecks.filter(c => c.checked).length;
            pipeCheck.checked = checkedCount === stageChecks.length;
            pipeCheck.indeterminate = checkedCount > 0 && checkedCount < stageChecks.length;
        });
    }

    function syncSummary() {
        const items = Object.values(state.selected);
        const chips = $('selectedChips');
        chips.innerHTML = items.map(it => `
            <span class="sel-chip" title="${esc(it.pipelineName)}">
                ${esc(it.stageName)}
                <span class="text-2xs opacity-75">· ${esc(it.pipelineName)}</span>
                <span class="rm js-chip-remove" data-key="${esc(it.key)}"><i class="fi fi-rr-cross-small"></i></span>
            </span>`).join('');

        chips.querySelectorAll('.js-chip-remove').forEach(r => {
            r.addEventListener('click', () => {
                const key = r.dataset.key;
                delete state.selected[key];
                const cb = document.querySelector(`.js-stage-check[data-key="${key}"]`);
                if (cb) cb.checked = false;
                refreshPipelineChecks();
                syncSummary();
            });
        });

        updateEstimate();
    }

    // Real recipient estimate for the CURRENT stage selection, debounced.
    function updateEstimate() {
        const items = Object.values(state.selected);
        const pipelines = new Set(items.map(i => i.pipelineId));
        $('estSub').textContent = items.length
            ? `${items.length} stage${items.length!==1?'s':''} across ${pipelines.size} pipeline${pipelines.size!==1?'s':''}`
            : 'Select stages to build your audience';

        clearTimeout(state.previewTimer);

        if (!items.length) { $('estNum').textContent = '0'; return; }

        const seq = ++state.previewSeq;
        $('estNum').textContent = '…';
        state.previewTimer = setTimeout(async () => {
            const stageIds = items.map(i => parseInt(i.stageId, 10));
            const { ok, data } = await api(URLS.preview, 'POST', {
                source_type: state.sourceType,
                stage_ids: stageIds,
                filters: collectFilters(),
            });
            if (seq !== state.previewSeq) return; // ignore stale response
            $('estNum').textContent = ok ? (data.count ?? 0) : '0';
        }, 350);
    }

    // ================= Template preview + variable mapping =================
    function currentTemplate() {
        return TEMPLATES.find(t => String(t.id) === String(state.templateId)) || null;
    }

    function bindTemplate() {
        const sel = $('templateSelect');
        if (!sel) return;
        sel.addEventListener('change', () => {
            state.templateId = sel.value;
            renderTemplateUI();
        });
    }

    function renderTemplateUI() {
        const box  = $('templatePreview');
        const wrap = $('varMapWrap');
        const tpl  = currentTemplate();

        if (!tpl) {
            if (box) { box.classList.add('text-muted'); box.textContent = 'Select a template to preview the message…'; }
            if (wrap) wrap.innerHTML = '';
            clearMediaUI();
            return;
        }

        // Build the variable-mapping rows first (preview reads their values).
        if (wrap) wrap.innerHTML = buildVarMapHtml(tpl.variables || []);
        bindVarMapEvents();
        renderMediaUI();
        renderPreview();
    }

    // ================= Header media =================
    // Templates whose header is a media component (IMAGE/VIDEO/DOCUMENT) are
    // rejected by MSG91 unless a media URL rides along, so the picker below is
    // mandatory for them and hidden for every other template. MSG91 downloads
    // the media itself at send time — hence a URL, not an attachment.
    function clearMediaUI() {
        state.headerMedia = { url: '', name: '' };
        const wrap = $('mediaWrap');
        if (wrap) wrap.innerHTML = '';
    }

    function renderMediaUI() {
        const wrap = $('mediaWrap');
        if (!wrap) return;

        clearMediaUI();   // media never carries over from the previous template

        const tpl = currentTemplate();
        const fmt = tpl && tpl.header_format ? String(tpl.header_format).toUpperCase() : '';
        if (!fmt) return;

        const isImage = fmt === 'IMAGE';
        const label   = fmt.charAt(0) + fmt.slice(1).toLowerCase();   // Image / Video / Document

        // Only images can be uploaded here; video/document templates take a link.
        const uploadTab = isImage
            ? `<div class="media-tabs">
                   <button type="button" class="mt active" data-mode="upload">Upload</button>
                   <button type="button" class="mt" data-mode="url">Paste URL</button>
               </div>
               <div class="media-pane active" data-pane="upload">
                   <input type="file" class="form-control form-control-sm" id="mediaFile" accept="image/jpeg,image/png">
                   <div class="media-hint">JPG or PNG, up to 5 MB.</div>
               </div>`
            : '';

        wrap.innerHTML = `<div class="vm-section media-section">
            <div class="vm-title">
                <i class="fi fi-rr-picture"></i> Header ${esc(label)}
                <span class="media-title-req">Required</span>
            </div>
            ${uploadTab}
            <div class="media-pane ${isImage ? '' : 'active'}" data-pane="url">
                <input type="url" class="form-control form-control-sm" id="mediaUrl"
                    placeholder="https://example.com/banner.jpg">
            </div>
            <div class="media-preview" id="mediaPreview">
                <img id="mediaThumb" alt="">
                <div style="min-width:0;">
                    <div class="mp-name" id="mediaName"></div>
                    <div class="mp-sub" id="mediaSub"></div>
                </div>
                <button type="button" class="btn btn-white btn-sm btn-shadow btn-icon text-danger ms-auto" id="mediaClear" title="Remove">
                    <i class="fi fi-rr-trash"></i>
                </button>
            </div>
            <div class="media-hint">
                <i class="fi fi-rr-info me-1"></i>
                The same ${esc(label.toLowerCase())} goes to every recipient. MSG91 fetches it when sending, so the link must be publicly reachable.
            </div>
        </div>`;

        bindMediaEvents(isImage);
    }

    function bindMediaEvents(isImage) {
        const wrap = $('mediaWrap');

        wrap.querySelectorAll('.media-tabs .mt').forEach(btn => {
            btn.addEventListener('click', () => {
                wrap.querySelectorAll('.media-tabs .mt').forEach(b => b.classList.toggle('active', b === btn));
                wrap.querySelectorAll('.media-pane').forEach(p =>
                    p.classList.toggle('active', p.dataset.pane === btn.dataset.mode));
            });
        });

        const fileInput = $('mediaFile');
        if (fileInput) fileInput.addEventListener('change', async () => {
            const f = fileInput.files && fileInput.files[0];
            if (!f) return;

            fileInput.disabled = true;
            const { ok, data } = await upload(URLS.media, f);
            fileInput.disabled = false;
            fileInput.value = '';   // let the same file be re-picked after a failure

            if (!ok) return toast('error', (data && data.message) || 'Could not upload the image.');
            setMedia(data.url, data.name || f.name, isImage);
            toast('success', 'Header image uploaded.');
        });

        const urlInput = $('mediaUrl');
        if (urlInput) urlInput.addEventListener('input', () => {
            const v = urlInput.value.trim();
            setMedia(v, fileNameFromUrl(v), isImage);
        });

        const clearBtn = $('mediaClear');
        if (clearBtn) clearBtn.addEventListener('click', () => {
            if (urlInput) urlInput.value = '';
            setMedia('', '', isImage);
        });
    }

    // Last path segment of a pasted URL, used as its display name. decodeURI can
    // throw on a half-typed escape, so a raw segment is the fallback.
    function fileNameFromUrl(url) {
        if (!url) return '';
        const seg = url.split('/').pop().split('?')[0];
        try { return decodeURIComponent(seg); } catch (e) { return seg; }
    }

    function setMedia(url, name, isImage) {
        state.headerMedia = { url: url || '', name: name || '' };

        const box = $('mediaPreview');
        if (!box) return;

        box.classList.toggle('on', !!url);
        if (!url) return;

        const thumb = $('mediaThumb');
        if (thumb) {
            thumb.style.display = isImage ? '' : 'none';
            if (isImage) thumb.src = url;
        }
        $('mediaName').textContent = name || url;
        $('mediaSub').textContent  = url;
    }

    // Preview: show the body text with each variable slot replaced by its mapped label.
    function renderPreview() {
        const box = $('templatePreview');
        const tpl = currentTemplate();
        if (!box || !tpl) return;
        box.classList.remove('text-muted');

        const bodyMap = collectVariableMappings().body || [];
        const label = (pos) => {
            const m = bodyMap.find(x => x.position === pos);
            if (!m) return LB + pos + RB;
            if (m.field === 'custom') return m.custom_value || 'custom text';
            return fieldLabel(m.field);
        };

        const raw = tpl.body_text || '(this template has no text body)';
        const html = esc(raw).replace(/\{\{(\d+)\}\}/g, (_, n) =>
            `<span class="ph">${esc(label(parseInt(n, 10)))}</span>`);
        box.innerHTML = html;
    }

    function buildVarMapHtml(variables) {
        if (!variables.length) {
            return `<div class="vm-section"><div class="vm-title"><i class="fi fi-rr-link"></i> Variable Mapping</div>
                <div class="vm-empty">This template has no variables to map.</div></div>`;
        }
        // Stable order: header first, then body, ascending position.
        const sorted = variables.slice().sort((a, b) =>
            (a.component === b.component ? a.position - b.position : (a.component === 'header' ? -1 : 1)));

        let rows = '';
        sorted.forEach(v => {
            const comp = v.component === 'header' ? 'Header' : 'Body';
            const opts = CRM_FIELDS.map((f, i) =>
                `<option value="${f.value}"${i === 0 ? ' selected' : ''}>${esc(f.label)}</option>`).join('');
            rows += `<div class="vm-row" data-component="${esc(v.component)}" data-position="${v.position}">
                <span class="vm-label"><span class="vm-tag">${LB}${v.position}${RB}</span> ${comp}</span>
                <select class="vm-select">${opts}</select>
                <input type="text" class="vm-custom" placeholder="Custom text…">
            </div>`;
        });

        return `<div class="vm-section">
            <div class="vm-title"><i class="fi fi-rr-link"></i> Variable Mapping</div>
            ${rows}
        </div>`;
    }

    function bindVarMapEvents() {
        document.querySelectorAll('#varMapWrap .vm-row').forEach(row => {
            const sel    = row.querySelector('.vm-select');
            const custom = row.querySelector('.vm-custom');
            const sync = () => { custom.style.display = sel.value === 'custom' ? '' : 'none'; renderPreview(); };
            sync();
            sel.addEventListener('change', sync);
            custom.addEventListener('input', renderPreview);
        });
    }

    // -> { body: [{position, field, custom_value}], header: [...] }  (or {} if none)
    function collectVariableMappings() {
        const mappings = {};
        document.querySelectorAll('#varMapWrap .vm-row').forEach(row => {
            const component = row.dataset.component;
            const position  = parseInt(row.dataset.position, 10);
            const field     = row.querySelector('.vm-select').value;
            const custom    = row.querySelector('.vm-custom').value;
            if (!mappings[component]) mappings[component] = [];
            mappings[component].push({
                position,
                field,
                custom_value: field === 'custom' ? custom : '',
            });
        });
        return mappings;
    }

    // ================= Queue =================
    async function buildQueue() {
        const items = Object.values(state.selected);
        if (!items.length) return toast('warning', 'Select at least one stage first.');
        if (!TEMPLATES.length) return toast('warning', 'Sync a WhatsApp template first.');
        if (!state.templateId) return toast('warning', 'Please choose a WhatsApp template.');

        // A media-header template cannot be sent without its media.
        const tpl = currentTemplate();
        if (tpl && tpl.header_format && !state.headerMedia.url) {
            const label = String(tpl.header_format).toLowerCase();
            return toast('warning', `This template needs a header ${label} — upload one or paste its URL.`);
        }

        // Every "Custom Text…" mapping needs a value.
        const mappings = collectVariableMappings();
        for (const comp of Object.keys(mappings)) {
            for (const m of mappings[comp]) {
                if (m.field === 'custom' && !String(m.custom_value).trim()) {
                    return toast('warning', `Enter the custom text for ${LB}${m.position}${RB} (${comp}).`);
                }
            }
        }

        setBusy($('buildQueueBtn'), true, 'Building…');
        const stageIds = items.map(i => parseInt(i.stageId, 10));
        const { ok, data } = await api(URLS.store, 'POST', {
            source_type: state.sourceType,
            stage_ids: stageIds,
            whatsapp_template_id: parseInt(state.templateId, 10),
            variable_mappings: mappings,
            header_media_url: state.headerMedia.url || null,
            header_media_name: state.headerMedia.name || null,
            filters: collectFilters(),
            queue_name: ($('queueName').value || '').trim(),
        });
        setBusy($('buildQueueBtn'), false);

        if (!ok) return toast('error', data.message || 'Could not build the queue.');

        state.batchId = data.batch.id;
        state.recipients = data.recipients || [];
        state.filter = 'all';
        setFilterTabs('all');
        upsertBatch({
            id: data.batch.id,
            name: data.batch.name,
            status: data.batch.status,
            source_type: state.sourceType,
            template: (TEMPLATES.find(t => String(t.id) === String(state.templateId)) || {}).name || null,
            total_count: data.batch.total_count,
            sent_count: data.batch.sent_count,
            failed_count: data.batch.failed_count,
            created_at: 'just now',
        });
        renderBatchSelect();
        renderQueue();
        $('estNum').textContent = data.batch.total_count;
        toast('success', `Queue built — sending ${data.batch.total_count} message(s)…`);

        // Auto-start: the user already committed by pressing "Build Sending Queue",
        // so kick off sending immediately without a separate Start click.
        startSending();
    }

    function renderQueue() {
        const listEl = $('queueList');
        if (!state.recipients.length) {
            listEl.innerHTML = `<div class="empty-queue">
                <div class="ei"><i class="fab fa-whatsapp"></i></div>
                <h6 class="fw-semibold mb-1">Your queue is empty</h6>
                <p class="mb-0" style="font-size:0.8rem;max-width:340px;">
                    Choose a source, select stages and a template on the left, then
                    <strong>Build Sending Queue</strong> to load recipients here.</p>
            </div>`;
        } else {
            const visible = state.recipients.filter(r => state.filter === 'all' || r.status === state.filter);
            listEl.innerHTML = visible.length
                ? visible.map(rowHtml).join('')
                : `<div class="text-center text-muted py-4" style="font-size:0.82rem;">No recipients in "${state.filter}".</div>`;
            listEl.querySelectorAll('.js-retry').forEach(b => {
                b.addEventListener('click', () => retryOne(parseInt(b.dataset.id, 10)));
            });
        }
        updateStats();
    }

    function rowHtml(r) {
        const badge = {
            pending: `<span class="q-badge pending"><i class="fi fi-rr-clock"></i> Queued</span>`,
            sending: `<span class="q-badge sending"><span class="q-spin"></span> Sending</span>`,
            sent:    `<span class="q-badge sent"><i class="fi fi-rr-check"></i> Sent</span>`,
            failed:  `<span class="q-badge failed" title="${esc(r.error || 'Failed')}"><i class="fi fi-rr-cross-circle"></i> Failed</span>`,
        }[r.status] || '';
        const retry = r.status === 'failed'
            ? `<button class="btn btn-white btn-sm btn-shadow btn-icon text-warning js-retry" data-id="${r.id}" title="Retry"><i class="fi fi-rr-rotate-right"></i></button>`
            : '';
        return `<div class="q-row" data-id="${r.id}">
            <span class="q-avatar">${esc(initials(r.name))}</span>
            <div class="flex-grow-1 min-w-0">
                <div class="q-name text-truncate">${esc(r.name || 'Unknown')}</div>
                <div class="q-meta text-truncate"><i class="fi fi-rr-phone-flip"></i> ${esc(r.phone)}
                    ${r.stage_name ? `<span class="mx-1">·</span> ${esc(r.stage_name)}` : ''}
                    ${r.pipeline_name ? `<span class="opacity-75">(${esc(r.pipeline_name)})</span>` : ''}</div>
            </div>
            ${badge}
            <div style="width:34px;text-align:right;">${retry}</div>
        </div>`;
    }

    function counts() {
        const c = { total: state.recipients.length, pending: 0, sending: 0, sent: 0, failed: 0 };
        state.recipients.forEach(r => { if (c[r.status] !== undefined) c[r.status]++; });
        return c;
    }

    function updateStats() {
        const c = counts();
        $('statTotal').textContent   = c.total;
        $('statPending').textContent = c.pending;
        $('statSending').textContent = c.sending;
        $('statSent').textContent    = c.sent;
        $('statFailed').textContent  = c.failed;

        $('fAll').textContent     = c.total;
        $('fPending').textContent = c.pending;
        $('fSending').textContent = c.sending;
        $('fSent').textContent    = c.sent;
        $('fFailed').textContent  = c.failed;

        const done = c.sent + c.failed;
        const pct = c.total ? Math.round((done / c.total) * 100) : 0;
        $('progBar').style.width = pct + '%';
        $('progPct').textContent = pct;

        $('bulkRetryBtn').disabled = state.polling || c.failed === 0;

        // Resend: available once a batch has recipients and isn't mid-send.
        const rb = $('resendBtn');
        if (rb) {
            rb.classList.toggle('d-none', c.total === 0);
            rb.disabled = state.polling;
        }

        renderQueueStatus();
    }

    // Status pill in the queue header — reflects the batch's live state. Sending
    // is triggered automatically by Build / Resend.
    function renderQueueStatus() {
        const el = $('queueStatus');
        if (!el) return;
        const c = counts();
        if (!state.batchId || !c.total) { el.className = 'queue-status d-none'; return; }
        if (state.polling || c.sending > 0) {
            el.className = 'queue-status sending';
            el.innerHTML = '<span class="q-spin"></span> Sending…';
        } else if (c.pending > 0) {
            el.className = 'queue-status pending';
            el.innerHTML = '<i class="fi fi-rr-clock"></i> ' + c.pending + ' queued';
        } else if (c.failed > 0) {
            el.className = 'queue-status failed';
            el.innerHTML = '<i class="fi fi-rr-info"></i> Completed · ' + c.failed + ' failed';
        } else {
            el.className = 'queue-status sent';
            el.innerHTML = '<i class="fi fi-rr-check"></i> All sent (' + c.sent + ')';
        }
    }

    // ================= Small helpers =================
    function setBusy(btn, on, busyText) {
        if (!btn) return;
        if (on) {
            btn.dataset.orig = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<span class="q-spin me-1" style="border-color:#fff;border-right-color:transparent;"></span> ${busyText || 'Working…'}`;
        } else {
            btn.disabled = false;
            if (btn.dataset.orig) btn.innerHTML = btn.dataset.orig;
        }
    }

    function setFilterTabs(f) {
        document.querySelectorAll('.qft').forEach(t => t.classList.toggle('active', t.dataset.filter === f));
    }

    function resetAll() {
        stopPolling();
        state.selected = {};
        state.templateId = '';
        state.batchId = null;
        state.recipients = [];
        state.filter = 'all';
        const sel = $('templateSelect'); if (sel) sel.value = '';
        document.querySelectorAll('.js-filter').forEach(f => f.value = '');
        if (window.__waResetLocation) window.__waResetLocation();
        const qn = $('queueName'); if (qn) qn.value = '';
        updateFilterBadge();
        renderTemplateUI();
        setFilterTabs('all');
        renderPipelineList();
        syncSummary();
        renderQueue();
        renderBatchSelect();
    }

    async function syncTemplates() {
        const btn = $('syncTplBtn');
        setBusy(btn, true, 'Syncing…');
        const { ok, data } = await api(URLS.syncTpl, 'POST', {});
        setBusy(btn, false);
        if (!ok) return toast('error', (data && data.message) || 'Could not sync templates from MSG91.');
        toast('success', (data && data.message) || 'Templates synced. Reloading…');
        setTimeout(() => window.location.reload(), 900);
    }

    // ================= Batch selector (persistence across refresh) =================
    function batchLabel(b) {
        const src = b.source_type === 'datasource' ? 'Data Source' : 'Sales';
        const prog = `${b.sent_count || 0}/${b.total_count || 0} sent`;
        const when = b.created_at ? ` · ${b.created_at}` : '';
        // Prefer the user-given queue name; fall back to source + template.
        const head = b.name ? b.name : `${src}${b.template ? ' · ' + b.template : ''}`;
        return `#${b.id} · ${head} · ${prog}${when}`;
    }

    function upsertBatch(b) {
        const idx = state.batches.findIndex(x => String(x.id) === String(b.id));
        if (idx === -1) state.batches.unshift(b);
        else state.batches[idx] = { ...state.batches[idx], ...b };
    }

    function renderBatchSelect() {
        const sel = $('batchSelect');
        const clearBtn = $('clearBatchBtn');
        if (!sel) return;
        if (!state.batches.length) {
            sel.classList.add('d-none');
            if (clearBtn) clearBtn.classList.add('d-none');
            return;
        }
        sel.classList.remove('d-none');
        sel.innerHTML = state.batches
            .map(b => `<option value="${b.id}" ${String(b.id) === String(state.batchId) ? 'selected' : ''}>${esc(batchLabel(b))}</option>`)
            .join('');
        if (clearBtn) clearBtn.classList.toggle('d-none', !state.batchId);
    }

    async function clearBatch() {
        if (!state.batchId) return;
        const current = state.batches.find(b => String(b.id) === String(state.batchId));
        const label = current ? `#${current.id}` : 'this queue';
        if (window.Swal) {
            const res = await Swal.fire({
                icon: 'warning',
                title: 'Clear this queue?',
                html: `Batch <strong>${esc(label)}</strong> and its recipient list will be permanently deleted.`,
                showCancelButton: true,
                confirmButtonText: 'Yes, clear it',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
            });
            if (!res.isConfirmed) return;
        }

        const id = state.batchId;
        const { ok, data } = await api(URLS.destroy.replace('BID', id), 'DELETE');
        if (!ok) return toast('error', data.message || 'Could not clear the queue.');

        stopPolling();
        state.batches = state.batches.filter(b => String(b.id) !== String(id));
        state.batchId = null;
        state.recipients = [];
        state.filter = 'all';
        setFilterTabs('all');
        renderBatchSelect();

        if (state.batches.length) {
            loadBatch(state.batches[0].id);
        } else {
            renderQueue();
        }
        toast('success', 'Queue cleared.');
    }

    async function loadBatch(id) {
        if (!id) return;
        stopPolling();
        state.batchId = parseInt(id, 10);
        state.filter = 'all';
        setFilterTabs('all');
        const { ok, data } = await api(URLS.status.replace('BID', state.batchId), 'GET');
        if (!ok) { toast('error', 'Could not load that batch.'); return; }
        state.recipients = data.recipients || [];
        upsertBatch({ id: data.batch.id, ...data.batch });
        renderBatchSelect();
        renderQueue();
        // Resume live polling only for batches that were actually started.
        const started = data.batch.status === 'queued' || data.batch.status === 'processing';
        const c = counts();
        if (started && (c.pending > 0 || c.sending > 0)) startPolling();
        else { setSending(false); updateStats(); }
    }

    // ================= Sending =================
    async function startSending() {
        if (!state.batchId || state.polling) return;
        const url = URLS.start.replace('BID', state.batchId);
        setSending(true);
        const { ok, data } = await api(url, 'POST', {});
        if (!ok) { setSending(false); updateStats(); return toast('error', data.message || 'Could not start sending.'); }
        startPolling();
    }

    function setSending(on) {
        state.polling = on;
        updateStats();
    }

    function startPolling() {
        setSending(true);
        updateStats();
        clearInterval(state.pollTimer);
        state.pollTimer = setInterval(pollStatus, 1500);
        pollStatus();
    }

    function stopPolling() {
        clearInterval(state.pollTimer);
        state.pollTimer = null;
        setSending(false);
        updateStats();
    }

    async function pollStatus() {
        if (!state.batchId) return;
        const url = URLS.status.replace('BID', state.batchId);
        const { ok, data } = await api(url, 'GET');
        if (!ok) return;
        state.recipients = data.recipients || state.recipients;
        if (data.batch) upsertBatch({ id: state.batchId, ...data.batch });
        renderQueue();
        const c = counts();
        if (c.pending === 0 && c.sending === 0) {
            stopPolling();
            renderBatchSelect();
            if (c.failed > 0) toast('warning', `Done — ${c.sent} sent, ${c.failed} failed.`);
            else if (c.sent > 0) toast('success', `All ${c.sent} message(s) sent.`);
        }
    }

    async function retryOne(id) {
        if (!state.batchId || state.polling) return;
        const url = URLS.retryOne.replace('BID', state.batchId).replace('RID', id);
        const { ok, data } = await api(url, 'POST', {});
        if (!ok) return toast('error', data.message || 'Retry failed.');
        startPolling();
    }

    async function bulkRetry() {
        if (!state.batchId || state.polling) return;
        const url = URLS.retryFailed.replace('BID', state.batchId);
        const { ok, data } = await api(url, 'POST', {});
        if (!ok) return toast('error', data.message || 'Retry failed.');
        toast('info', `Retrying ${data.queued || ''} failed message(s)…`);
        startPolling();
    }

    async function resendAll() {
        if (!state.batchId || state.polling) return;
        const total = state.recipients.length;
        if (!total) return;

        if (window.Swal) {
            const res = await Swal.fire({
                icon: 'question',
                title: 'Resend to everyone?',
                html: `The message will be sent again to all <strong>${total}</strong> recipient(s) in this batch — including the ones already sent.`,
                showCancelButton: true,
                confirmButtonText: 'Yes, resend',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#128C7E',
                cancelButtonColor: '#6c757d',
            });
            if (!res.isConfirmed) return;
        }

        const url = URLS.resend.replace('BID', state.batchId);
        const { ok, data } = await api(url, 'POST', {});
        if (!ok) return toast('error', data.message || 'Could not resend.');
        toast('info', `Resending ${data.queued || total} message(s)…`);
        startPolling();
    }

    // ================= Wiring =================
    document.querySelectorAll('.src-opt').forEach(opt => {
        opt.addEventListener('click', () => {
            if (state.polling) return;
            document.querySelectorAll('.src-opt').forEach(o => o.classList.remove('active'));
            opt.classList.add('active');
            state.sourceType = opt.dataset.source;
            state.selected = {};
            // switching source starts a fresh audience (does not touch an existing built queue)
            renderPipelineList();
            syncSummary();
        });
    });

    $('expandAllBtn').addEventListener('click', () => {
        const groups = document.querySelectorAll('.pl-group');
        const anyClosed = [...groups].some(g => !g.classList.contains('open'));
        groups.forEach(g => g.classList.toggle('open', anyClosed));
    });

    $('clearStagesBtn').addEventListener('click', () => {
        state.selected = {};
        document.querySelectorAll('.js-stage-check').forEach(c => c.checked = false);
        refreshPipelineChecks();
        syncSummary();
    });

    // Audience filters: expand/collapse, live re-estimate on change, clear all.
    const filterHead = $('filterHead');
    if (filterHead) {
        filterHead.addEventListener('click', () => $('filterPanel').classList.toggle('open'));
    }
    document.querySelectorAll('.js-filter').forEach(sel => {
        sel.addEventListener('change', () => { updateFilterBadge(); updateEstimate(); });
    });
    const clearFiltersBtn = $('clearFiltersBtn');
    if (clearFiltersBtn) {
        clearFiltersBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            document.querySelectorAll('.js-filter').forEach(sel => sel.value = '');
            if (window.__waResetLocation) window.__waResetLocation();
            updateFilterBadge();
            updateEstimate();
        });
    }

    $('buildQueueBtn').addEventListener('click', buildQueue);
    $('bulkRetryBtn').addEventListener('click', bulkRetry);
    $('resendBtn').addEventListener('click', resendAll);
    $('resetAllBtn').addEventListener('click', resetAll);
    $('batchSelect').addEventListener('change', (e) => loadBatch(e.target.value));
    $('clearBatchBtn').addEventListener('click', clearBatch);
    const syncBtn = $('syncTplBtn');
    if (syncBtn) syncBtn.addEventListener('click', syncTemplates);

    document.querySelectorAll('.qft').forEach(tab => {
        tab.addEventListener('click', () => {
            setFilterTabs(tab.dataset.filter);
            state.filter = tab.dataset.filter;
            renderQueue();
        });
    });

    // Let the separate location-cascade script (jQuery/select2) trigger a live
    // re-estimate whenever Country/State/City change.
    window.__waRefreshEstimate = () => { updateFilterBadge(); updateEstimate(); };

    // Init
    renderPipelineList();
    bindTemplate();
    syncSummary();
    updateStats();
    updateFilterBadge();
    renderBatchSelect();
    // Restore the most recent batch so a page refresh doesn't lose the queue.
    if (state.batches.length) {
        loadBatch(state.batches[0].id);
    }
})();
</script>

{{-- Country → State → City filter cascade. Uses the SAME location JSON library
     as the contact form (admin.location.* routes → public/assets/json/*.json),
     so filter values always match what is stored on a contact. jQuery + select2
     are loaded globally before @stack('scripts'). --}}
<script>
(function () {
    if (typeof window.jQuery === 'undefined') return;
    const $j = window.jQuery;

    const LOCATION_ROUTES = {
        countries: '{{ route('admin.location.countries') }}',
        states:    '{{ route('admin.location.states') }}',
        cities:    '{{ route('admin.location.cities') }}',
    };
    // Most data is India-based, so preload its states/cities for immediate search
    // even while Country stays "Any" (we never silently force a country filter).
    const INDIA_COUNTRY_ID = 101;

    const $country = $j('#f_country_select');
    const $state   = $j('#f_state_select');
    const $city    = $j('#f_city_select');
    if (!$country.length) return;

    const refresh = () => { if (window.__waRefreshEstimate) window.__waRefreshEstimate(); };
    const setHidden = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.value = val || '';
    };

    $country.select2({ placeholder: 'Any', allowClear: true, width: '100%' });
    $state.select2({ placeholder: 'Any', allowClear: true, width: '100%' });
    $city.select2({
        placeholder: 'Any',
        allowClear: true,
        width: '100%',
        ajax: {
            url: LOCATION_ROUTES.cities,
            dataType: 'json',
            delay: 300,
            data: (params) => ({ state_id: $state.val(), q: params.term || '' }),
            // The contact form stores the city NAME, so the option value IS the name.
            processResults: (data) => ({ results: data.map((c) => ({ id: c.name, text: c.name })) }),
            cache: false,
        },
        minimumInputLength: 0,
    });

    let countriesCache = null;
    function loadCountries() {
        const fill = (data) => {
            $country.empty().append(new Option('Any', '', false, false));
            data.forEach((c) => $country.append(new Option(c.name, c.id, false, false)));
            $country.val('').trigger('change.select2'); // default to "Any" (no pre-selection for a filter)
            // Preload India's states so State/City are searchable right away.
            loadStates(INDIA_COUNTRY_ID);
        };
        if (countriesCache) { fill(countriesCache); return; }
        $j.getJSON(LOCATION_ROUTES.countries, (data) => { countriesCache = data; fill(data); });
    }

    function loadStates(countryId) {
        $state.empty().append(new Option('Any', '', false, false));
        if (!countryId) { $state.trigger('change.select2'); return; }
        $j.getJSON(LOCATION_ROUTES.states, { country_id: countryId }, (data) => {
            data.forEach((s) => $state.append(new Option(s.name, s.id, false, false)));
            $state.trigger('change.select2');
        });
    }

    // change.select2 (used above) updates the widget WITHOUT firing these
    // handlers, so cascading resets never loop back into a re-estimate.
    $country.on('change', function () {
        const id   = $j(this).val();
        const name = $j(this).find('option:selected').text();
        setHidden('f_country', id && name !== 'Any' ? name : '');
        setHidden('f_state', '');
        setHidden('f_city', '');
        $city.empty().val(null).trigger('change.select2');
        loadStates(id || INDIA_COUNTRY_ID); // fall back to India so State stays searchable
        refresh();
    });

    $state.on('change', function () {
        const name = $j(this).find('option:selected').text();
        setHidden('f_state', name && name !== 'Any' ? name : '');
        setHidden('f_city', '');
        $city.empty().val(null).trigger('change.select2');
        refresh();
    });

    $city.on('change', function () {
        setHidden('f_city', $j(this).val() || ''); // value is already the city name
        refresh();
    });

    // Exposed so the composer's "Clear filters" / "Reset" can clear the cascade.
    window.__waResetLocation = function () {
        setHidden('f_country', '');
        setHidden('f_state', '');
        setHidden('f_city', '');
        $country.val('').trigger('change.select2');
        $city.empty().val(null).trigger('change.select2');
        loadStates(INDIA_COUNTRY_ID); // keep India's states searchable after a clear
    };

    loadCountries();
})();
</script>
@endpush
