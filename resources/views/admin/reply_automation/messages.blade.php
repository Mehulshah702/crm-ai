@extends('admin.layouts.admin')

@section('title', 'WhatsApp Reply Library')

@push('css')
<style>
.rm-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
    gap: 18px;
    align-items: start;
}
@media (max-width: 1100px) { .rm-grid { grid-template-columns: minmax(0, 1fr); } }

.rm-panel {
    border: 1px solid var(--bs-border-color);
    border-radius: 14px;
    background: var(--bs-secondary-bg);
    overflow: hidden;
}
.rm-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 16px;
    border-bottom: 1px solid var(--bs-border-color);
}
.rm-panel-title {
    font-size: .78rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--bs-secondary-color);
}
.rm-panel-body { padding: 14px 16px; }

.rm-item {
    padding: 11px 13px;
    border: 1px solid var(--bs-border-color);
    border-radius: 11px;
    background: var(--bs-body-bg);
    margin-bottom: 9px;
}
.rm-item:last-child { margin-bottom: 0; }
.rm-item-head {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 5px;
}
.rm-item-name { font-weight: 600; font-size: .85rem; min-width: 0; overflow-wrap: anywhere; }
.rm-item-body {
    font-size: .76rem;
    color: var(--bs-secondary-color);
    line-height: 1.45;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
.rm-used {
    font-size: .6rem;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 20px;
    background: rgba(37,211,102,.13);
    color: #12794a;
    flex-shrink: 0;
}
.rm-used.unused { background: var(--bs-secondary-bg); color: var(--bs-secondary-color); }

.rm-swal-lead { font-size: .85rem; margin-bottom: 10px; }
.rm-uses { list-style: none; padding: 0; margin: 0; text-align: left; }
.rm-uses li {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    padding: 8px 10px;
    border: 1px solid var(--bs-border-color);
    border-radius: 8px;
    margin-bottom: 6px;
    font-size: .8rem;
}
.rm-uses li:last-child { margin-bottom: 0; }
.rm-uses a { font-weight: 600; text-decoration: none; }
.rm-uses-via { color: var(--bs-secondary-color); }
.rm-uses-status {
    margin-left: auto;
    font-size: .6rem;
    font-weight: 700;
    text-transform: uppercase;
    padding: 2px 7px;
    border-radius: 20px;
    background: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}
.rm-actions { margin-left: auto; display: flex; gap: 5px; flex-shrink: 0; }

.rm-tpl {
    padding: 10px 12px;
    border: 1px solid var(--bs-border-color);
    border-left: 3px solid #25d366;
    border-radius: 10px;
    background: var(--bs-body-bg);
    margin-bottom: 8px;
}
.rm-tpl:last-child { margin-bottom: 0; }
.rm-tpl-name { font-weight: 600; font-size: .8rem; }
.rm-tpl-meta { font-size: .65rem; color: var(--bs-secondary-color); }
.rm-tpl-body {
    margin-top: 5px;
    font-size: .73rem;
    color: var(--bs-secondary-color);
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
.rm-badge-media {
    font-size: .58rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    padding: 1px 6px;
    border-radius: 5px;
    background: rgba(13,110,253,.1);
    color: #0d6efd;
}
.rm-empty {
    padding: 30px 16px;
    text-align: center;
    border: 1px dashed var(--bs-border-color);
    border-radius: 11px;
    color: var(--bs-secondary-color);
    font-size: .82rem;
}
.rm-note {
    font-size: .72rem;
    color: var(--bs-secondary-color);
    line-height: 1.45;
}
.rm-toolbar {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
    margin-bottom: 14px;
}
.rm-search {
    position: relative;
    flex: 1 1 280px;
    display: flex;
    align-items: center;
}
.rm-search > i {
    position: absolute;
    left: 11px;
    font-size: .8rem;
    color: var(--bs-secondary-color);
    pointer-events: none;
}
.rm-search input {
    width: 100%;
    padding: 7px 30px 7px 32px;
    border: 1px solid var(--bs-border-color);
    border-radius: 9px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    font-size: .82rem;
}
.rm-search input:focus {
    outline: none;
    border-color: #25d366;
    box-shadow: 0 0 0 3px rgba(37,211,102,.12);
}
.rm-search button {
    position: absolute;
    right: 8px;
    border: none;
    background: transparent;
    color: var(--bs-secondary-color);
    font-size: 1.1rem;
    line-height: 1;
    cursor: pointer;
    padding: 0 4px;
}
.rm-filters {
    display: inline-flex;
    gap: 2px;
    padding: 3px;
    border-radius: 9px;
    background: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    flex-shrink: 0;
}
.rm-filters button {
    border: none;
    background: transparent;
    color: var(--bs-secondary-color);
    font-size: .76rem;
    font-weight: 600;
    padding: 5px 12px;
    border-radius: 7px;
    cursor: pointer;
    white-space: nowrap;
}
.rm-filters button.on { background: #25d366; color: #fff; }
.rm-count { opacity: .7; font-weight: 500; }
.rm-noresults {
    padding: 26px 16px;
    margin-bottom: 14px;
    text-align: center;
    border: 1px dashed var(--bs-border-color);
    border-radius: 12px;
    color: var(--bs-secondary-color);
    font-size: .85rem;
}
.rm-default-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: .6rem;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 20px;
    background: rgba(255,193,7,.16);
    color: #8a6100;
    flex-shrink: 0;
}
.rm-item.is-default { border-color: rgba(255,193,7,.5); }
.rm-hint-line {
    margin-top: 6px;
    padding-top: 6px;
    border-top: 1px dashed var(--bs-border-color);
    font-size: .71rem;
    color: var(--bs-secondary-color);
    line-height: 1.4;
}
.rm-hint-line i { color: #8a6100; margin-right: 3px; }
.rm-panel.rm-hidden { display: none; }
.rm-row-card {
    padding: 12px 14px;
    border: 1px solid var(--bs-border-color);
    border-radius: 11px;
    background: var(--bs-body-bg);
    margin-bottom: 10px;
}
.rm-row-head {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 10px;
}
.rm-row-num {
    width: 22px; height: 22px;
    border-radius: 50%;
    background: rgba(37,211,102,.15);
    color: #12794a;
    font-size: .7rem; font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}
.rm-row-title {
    font-size: .72rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: .04em;
    color: var(--bs-secondary-color);
}
.rm-row-remove {
    margin-left: auto;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    background: var(--bs-body-bg);
    color: var(--bs-secondary-color);
    font-size: 1rem; line-height: 1;
    padding: 0 7px; cursor: pointer;
}
.rm-row-remove:hover { border-color: #dc3545; color: #dc3545; }
/* Nothing to remove when there is only one row. */
.rm-row-card:only-child .rm-row-remove { display: none; }
.rm-add-row {
    width: 100%;
    padding: 9px;
    border: 1px dashed var(--bs-border-color);
    border-radius: 10px;
    background: transparent;
    color: #25d366;
    font-size: .8rem; font-weight: 600;
    cursor: pointer;
}
.rm-add-row:hover { background: rgba(37,211,102,.06); border-color: rgba(37,211,102,.5); }

.rm-var-chips { display: flex; flex-wrap: wrap; gap: 5px; margin: 5px 0 6px; }
.rm-var-chip {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: .68rem;
    border: 1px solid var(--bs-border-color);
    border-radius: 4px;
    background: var(--bs-secondary-bg);
    color: #12794a;
    padding: 2px 6px;
    line-height: 1.6;
    cursor: pointer;
}
.rm-var-chip:hover { background: rgba(37,211,102,.14); border-color: rgba(37,211,102,.5); }
.rm-var-chip:active { background: rgba(37,211,102,.22); }

.rm-badge-attach {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    font-size: .6rem;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 20px;
    background: rgba(13,110,253,.1);
    color: #0d6efd;
    flex-shrink: 0;
}

/* Image/PDF attachment on a message row — same control the WhatsApp chat
   composer uses, so the two feel like the same feature. */
.ra-attach { margin-top: 10px; }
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
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.reply-automations.index') }}">Reply Automation</a>
                </li>
                <li class="breadcrumb-item active">WhatsApp Reply Library</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('admin.reply-automations.index') }}" class="btn btn-white btn-sm btn-shadow waves-effect">
            <i class="fi fi-rr-arrow-left me-1"></i> Back to Rules
        </a>
        <button type="button" class="btn btn-primary btn-sm waves-effect waves-light" id="rmNewBtn">
            <i class="fi fi-rr-plus me-1"></i> New Message
        </button>
    </div>
</div>

{{-- Search and filters, because this list only grows. --}}
<div class="rm-toolbar">
    <div class="rm-search">
        <i class="fi fi-rr-search"></i>
        <input type="search" id="rmSearch" placeholder="Search name, wording or note…" autocomplete="off">
        <button type="button" id="rmSearchClear" title="Clear" style="display:none;">&times;</button>
    </div>
    <div class="rm-filters" id="rmFilters">
        <button type="button" class="on" data-filter="all">All <span class="rm-count" data-count="all"></span></button>
        <button type="button" data-filter="message">Messages <span class="rm-count" data-count="message"></span></button>
        <button type="button" data-filter="template">Templates <span class="rm-count" data-count="template"></span></button>
        <button type="button" data-filter="unused">Unused <span class="rm-count" data-count="unused"></span></button>
    </div>
</div>
<div class="rm-noresults" id="rmNoResults" style="display:none;">
    Nothing matches <strong id="rmNoResultsTerm"></strong>.
</div>

@foreach (['success' => 'success', 'error' => 'danger'] as $key => $variant)
    @if(session($key))
        <div class="alert alert-{{ $variant }} alert-dismissible fade show mb-3" role="alert">
            {{ session($key) }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
@endforeach

@if($errors->any())
    <div class="alert alert-danger mb-3">
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<div class="alert alert-light border d-flex align-items-start gap-2 mb-3" style="font-size:.8rem;">
    <i class="fi fi-rr-bulb mt-1"></i>
    <div>
        These are the answers your reply rules can send. Write a message once here and any rule can use it —
        editing it updates every rule at once. Approved WhatsApp templates sit alongside them and are the
        only thing that can be sent outside a customer's 24-hour window.
    </div>
</div>

<div class="rm-grid">
    {{-- ───────── Custom messages ───────── --}}
    <div class="rm-panel">
        <div class="rm-panel-head">
            <span class="rm-panel-title">Your messages ({{ $messages->count() }})</span>
            <span class="rm-note">Free-form &mdash; 24-hour window only</span>
        </div>
        <div class="rm-panel-body">
            @if($messages->isEmpty())
                <div class="rm-empty">
                    No messages yet. Create one and your reply rules can start using it.
                </div>
            @else
                @foreach($messages as $message)
                    @php
                        $uses = collect($message->usedBy())->map(fn ($use) => [
                            'name'   => $use['automation_name'],
                            'via'    => $use['via'],
                            'status' => $use['status'],
                            'url'    => route('admin.reply-automations.edit', $use['automation_id']),
                        ])->values();
                        $used = $uses->count();
                    @endphp
                    <div class="rm-item rm-row {{ $message->is_default ? 'is-default' : '' }}"
                         data-kind="message"
                         data-used="{{ $used }}"
                         data-usedby="{{ $uses->toJson() }}"
                         data-search="{{ mb_strtolower($message->name . ' ' . $message->body . ' ' . $message->ai_hint) }}">
                        <div class="rm-item-head">
                            @if($message->is_default)
                                <span class="rm-default-badge" title="Sent when nothing else fits">
                                    <i class="fi fi-rr-star"></i> Default
                                </span>
                            @endif
                            <span class="rm-item-name">{{ $message->name }}</span>
                            @if($message->hasMedia())
                                <span class="rm-badge-attach">
                                    <i class="fi {{ $message->media_type === 'document' ? 'fi-rr-file-pdf' : 'fi-rr-picture' }}"></i>
                                    {{ $message->media_type === 'document' ? 'PDF' : 'Image' }}
                                </span>
                            @endif
                            <span class="rm-used {{ $used ? '' : 'unused' }}"
                                  @if($used) title="{{ $uses->map(fn ($use) => $use['name'] . ' — ' . $use['via'])->implode(', ') }}" @endif>
                                {{ $used ? 'used by ' . $used : 'not used yet' }}
                            </span>
                            <div class="rm-actions">
                                <form method="POST" class="d-inline"
                                      action="{{ $message->is_default
                                          ? route('admin.reply-automations.messages.clear-default', $message)
                                          : route('admin.reply-automations.messages.default', $message) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect {{ $message->is_default ? 'text-warning' : '' }}"
                                            title="{{ $message->is_default ? 'Stop using as the default reply' : 'Use as the default reply' }}">
                                        <i class="fi fi-rr-star"></i>
                                    </button>
                                </form>
                                <button type="button" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect rm-edit"
                                        title="Edit"
                                        data-id="{{ $message->id }}"
                                        data-name="{{ $message->name }}"
                                        data-body="{{ $message->body }}"
                                        data-hint="{{ $message->ai_hint }}"
                                        data-used="{{ $used }}"
                                        data-media-type="{{ $message->media_type }}"
                                        data-media-url="{{ $message->media_url }}"
                                        data-media-name="{{ $message->media_name }}">
                                    <i class="fi fi-rr-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('admin.reply-automations.messages.destroy', $message) }}"
                                      class="d-inline rm-delete-form" data-name="{{ $message->name }}"
                                      data-used="{{ $used }}" data-usedby="{{ $uses->toJson() }}">
                                    @csrf @method('DELETE')
                                    <button type="button" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger rm-delete">
                                        <i class="fi fi-rr-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="rm-item-body">{{ $message->body }}</div>
                        @if($message->ai_hint)
                            <div class="rm-hint-line"><i class="fi fi-rr-bulb"></i> {{ $message->ai_hint }}</div>
                        @endif
                    </div>
                @endforeach
            @endif
        </div>
    </div>

    {{-- ───────── Approved templates (read-only) ───────── --}}
    <div class="rm-panel">
        <div class="rm-panel-head">
            <span class="rm-panel-title">Your templates ({{ $templates->count() }})</span>
            <span class="rm-note">Synced from MSG91</span>
        </div>
        <div class="rm-panel-body">
            @if($templates->isEmpty())
                <div class="rm-empty">
                    No templates synced yet. Use <strong>Sync templates</strong> inside a reply rule to pull them from MSG91.
                </div>
            @else
                <div class="rm-note mb-2">
                    Approved by Meta and owned by MSG91, so they are edited there, not here.
                </div>
                @foreach($templates as $template)
                    <div class="rm-tpl rm-row" data-kind="template" data-used="1"
                         data-search="{{ mb_strtolower($template['name'] . ' ' . $template['template_name'] . ' ' . $template['preview'] . ' ' . $template['ai_hint']) }}">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="rm-tpl-name">{{ $template['name'] }}</span>
                            @if($template['header_format'])
                                <span class="rm-badge-media">{{ strtolower($template['header_format']) }} header</span>
                            @endif
                            <button type="button" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect rm-note-edit ms-auto"
                                    title="Note for the AI"
                                    data-id="{{ $template['id'] }}"
                                    data-name="{{ $template['name'] }}"
                                    data-hint="{{ $template['ai_hint'] }}">
                                <i class="fi fi-rr-bulb"></i>
                            </button>
                        </div>
                        <div class="rm-tpl-meta">{{ $template['template_name'] }}</div>
                        @if($template['preview'])
                            <div class="rm-tpl-body">{{ \Illuminate\Support\Str::limit($template['preview'], 220) }}</div>
                        @endif
                        @if($template['ai_hint'])
                            <div class="rm-hint-line"><i class="fi fi-rr-bulb"></i> {{ $template['ai_hint'] }}</div>
                        @endif
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</div>

{{-- ───────── Create / edit modal ───────── --}}
<div class="modal fade" id="rmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="rmForm" action="{{ route('admin.reply-automations.messages.store') }}">
            @csrf
            <input type="hidden" name="_method" id="rmMethod" value="POST">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="rmModalTitle">New message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="rmRows"></div>

                    <button type="button" class="rm-add-row" id="rmAddRow">
                        <i class="fi fi-rr-plus me-1"></i> Add another message
                    </button>

                    <div class="alert alert-warning mt-3 mb-0 py-2 px-3" id="rmUsedWarning" style="display:none;font-size:.75rem;">
                        <i class="fi fi-rr-triangle-warning me-1"></i>
                        <span id="rmUsedWarningText"></span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-white btn-sm btn-shadow waves-effect" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm waves-effect waves-light">
                        <i class="fi fi-rr-check me-1"></i> Save
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Row template. Cloned per message; the index is filled in on render. --}}
<template id="rmRowTemplate">
    <div class="rm-row-card">
        <div class="rm-row-head">
            <span class="rm-row-num">1</span>
            <span class="rm-row-title">Message</span>
            <button type="button" class="rm-row-remove" title="Remove this message">&times;</button>
        </div>
        <div class="mb-2">
            <label class="form-label" style="font-size:.76rem;font-weight:600;">Name</label>
            <input type="text" class="form-control form-control-sm rm-f-name" maxlength="255"
                   placeholder="e.g. Pricing reply">
        </div>
        <div class="mb-2">
            <label class="form-label" style="font-size:.76rem;font-weight:600;">Message</label>
            <textarea class="form-control form-control-sm rm-f-body" rows="3" maxlength="4000"
                      placeholder="e.g. Great — here is our price list."></textarea>
            <div class="rm-note mt-1 rm-placeholders">
                Personalise — click one to drop it into the message where you're typing:
                <div class="rm-var-chips">
                    <button type="button" class="rm-var-chip" data-var="@{{contact.name}}">@{{contact.name}}</button>
                    <button type="button" class="rm-var-chip" data-var="@{{contact.email}}">@{{contact.email}}</button>
                    <button type="button" class="rm-var-chip" data-var="@{{contact.phone}}">@{{contact.phone}}</button>
                    <button type="button" class="rm-var-chip" data-var="@{{contact.city}}">@{{contact.city}}</button>
                    <button type="button" class="rm-var-chip" data-var="@{{lead.title}}">@{{lead.title}}</button>
                    <button type="button" class="rm-var-chip" data-var="@{{lead.value}}">@{{lead.value}}</button>
                    <button type="button" class="rm-var-chip" data-var="@{{pipeline.name}}">@{{pipeline.name}}</button>
                    <button type="button" class="rm-var-chip" data-var="@{{stage.name}}">@{{stage.name}}</button>
                    <button type="button" class="rm-var-chip" data-var="@{{user.name}}">@{{user.name}}</button>
                    <button type="button" class="rm-var-chip" data-var="@{{date.today}}">@{{date.today}}</button>
                </div>
                An unknown placeholder is replaced with nothing rather than shown to the customer.
            </div>
            <div class="ra-attach">
                <input type="hidden" class="rm-f-media-type">
                <input type="hidden" class="rm-f-media-url">
                <input type="hidden" class="rm-f-media-name">
                <div class="ra-attach-row">
                    <button type="button" class="ra-attach-btn"><i class="fi fi-rr-paper-clip"></i> Attach image/PDF</button>
                    <button type="button" class="ra-attach-link-btn"><i class="fi fi-rr-link"></i> Paste a link</button>
                </div>
                <input type="file" class="ra-attach-file" accept="image/jpeg,image/png,application/pdf" style="display:none;">
                <div class="ra-attach-url-row" style="display:none;">
                    <input type="url" class="ra-attach-url-input" placeholder="https://example.com/file.pdf">
                    <button type="button" class="ra-attach-url-add">Add</button>
                    <button type="button" class="ra-attach-url-cancel">Cancel</button>
                </div>
                <div class="ra-attach-preview">
                    <img class="ra-attach-thumb" alt="">
                    <i class="fi fi-rr-file-pdf ra-attach-icon"></i>
                    <span class="ra-attach-name"></span>
                    <button type="button" class="ra-attach-remove" title="Remove attachment">&times;</button>
                </div>
                <div class="ra-attach-status"></div>
                <div class="ra-attach-hint">Optional — JPG, PNG or PDF, up to 2 MB. Sent alongside the message as an attachment.</div>
            </div>
        </div>
        <div>
            <label class="form-label" style="font-size:.76rem;font-weight:600;">
                Use this when <span class="fw-normal text-muted">(optional)</span>
            </label>
            <textarea class="form-control form-control-sm rm-f-hint" rows="2" maxlength="500"
                      placeholder="e.g. The customer is asking about price, discounts or a quotation"></textarea>
            <div class="rm-note mt-1">
                Only used in AI mode — it is what the AI reads to decide whether this message fits.
            </div>
        </div>
    </div>
</template>
@endsection

@push('scripts')
<script>
(function () {
    const modal   = new bootstrap.Modal(document.getElementById('rmModal'));
    const form    = document.getElementById('rmForm');
    const method  = document.getElementById('rmMethod');
    const title   = document.getElementById('rmModalTitle');
    const rowsBox = document.getElementById('rmRows');
    const addBtn  = document.getElementById('rmAddRow');
    const tpl     = document.getElementById('rmRowTemplate');
    const warnBox = document.getElementById('rmUsedWarning');
    const warnTxt = document.getElementById('rmUsedWarningText');

    const STORE_URL      = '{{ route('admin.reply-automations.messages.store') }}';
    const UPDATE_URL     = '{{ route('admin.reply-automations.messages.update', ':id') }}';
    const NOTE_URL       = '{{ route('admin.reply-automations.template-note', ':id') }}';
    const MSG_MEDIA_URL  = '{{ route('admin.reply-automations.message-media') }}';
    const CSRF           = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    /**
     * Wires one row's attachment control. The chosen file or link is kept in
     * three hidden inputs rather than JS state, since this form is a plain
     * POST — whatever is in those inputs when Save is clicked is what ships.
     */
    function initAttachWidget(root) {
        const typeInput = root.querySelector('.rm-f-media-type');
        const urlInput_ = root.querySelector('.rm-f-media-url');
        const nameInput = root.querySelector('.rm-f-media-name');
        const row        = root.querySelector('.ra-attach-row');
        const fileInput  = root.querySelector('.ra-attach-file');
        const attachBtn  = root.querySelector('.ra-attach-btn');
        const linkBtn    = root.querySelector('.ra-attach-link-btn');
        const urlRow     = root.querySelector('.ra-attach-url-row');
        const urlInput   = root.querySelector('.ra-attach-url-input');
        const preview    = root.querySelector('.ra-attach-preview');
        const thumb      = root.querySelector('.ra-attach-thumb');
        const icon       = root.querySelector('.ra-attach-icon');
        const nameEl     = root.querySelector('.ra-attach-name');
        const removeBtn  = root.querySelector('.ra-attach-remove');
        const status     = root.querySelector('.ra-attach-status');

        const MAX_BYTES = 2 * 1024 * 1024;

        function paint() {
            if (urlInput_.value) {
                preview.style.display = 'flex';
                row.style.display = 'none';
                urlRow.style.display = 'none';
                const isImage = typeInput.value !== 'document';
                thumb.style.display = isImage ? '' : 'none';
                icon.style.display  = isImage ? 'none' : 'inline-flex';
                if (isImage) thumb.src = urlInput_.value;
                nameEl.textContent = nameInput.value || (isImage ? 'Image' : 'Document.pdf');
            } else {
                preview.style.display = 'none';
                row.style.display = '';
            }
        }

        function setValue(type, url, name) {
            typeInput.value = type || '';
            urlInput_.value = url || '';
            nameInput.value = name || '';
            paint();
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
                setValue(data.type || 'image', data.url, data.name || file.name);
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
            row.style.display = urlInput_.value ? 'none' : '';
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
            const seg  = path.split('/').pop();
            let name   = seg;
            try { name = decodeURIComponent(seg); } catch (e) {}
            setValue(type, url, name || (type === 'document' ? 'Linked document' : 'Linked image'));
            urlRow.style.display = 'none';
        }
        root.querySelector('.ra-attach-url-add').addEventListener('click', addLink);
        urlInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); addLink(); }
            if (e.key === 'Escape') { e.preventDefault(); cancelLink(); }
        });

        removeBtn.addEventListener('click', function () {
            status.textContent = '';
            setValue('', '', '');
        });

        return { setValue: setValue, paint: paint };
    }

    /* ── the modal is a list of rows ──
       Creating several messages in one sitting is the normal case, so the form
       is repeatable by default. Editing reuses the same shape with one row and
       the add button hidden. */

    /**
     * Drop a placeholder into the textarea at the cursor (or at the end, with
     * no selection), rather than always appending it — so clicking one mid-
     * sentence lands it where the user is actually typing.
     */
    function insertAtCursor(textarea, text) {
        textarea.focus();
        const start = textarea.selectionStart ?? textarea.value.length;
        const end   = textarea.selectionEnd ?? textarea.value.length;
        const before = textarea.value.slice(0, start);
        const after  = textarea.value.slice(end);

        // A space keeps the token from fusing onto whatever precedes it,
        // unless the cursor is already at the very start or after whitespace.
        const needsSpace = before.length > 0 && !/\s$/.test(before);
        const insertion  = (needsSpace ? ' ' : '') + text;

        textarea.value = before + insertion + after;
        const pos = (before + insertion).length;
        textarea.setSelectionRange(pos, pos);
    }

    function initVarChips(root) {
        const body = root.querySelector('.rm-f-body');
        root.querySelectorAll('.rm-var-chip').forEach(function (chip) {
            chip.addEventListener('click', function () {
                insertAtCursor(body, chip.dataset.var);
            });
        });
    }

    function addRow(values) {
        const row = tpl.content.firstElementChild.cloneNode(true);
        const v   = values || {};

        row.querySelector('.rm-f-name').value = v.name || '';
        row.querySelector('.rm-f-body').value = v.body || '';
        row.querySelector('.rm-f-hint').value = v.hint || '';

        initVarChips(row);
        const attach = initAttachWidget(row.querySelector('.ra-attach'));
        if (v.mediaUrl) attach.setValue(v.mediaType, v.mediaUrl, v.mediaName);
        else attach.paint();

        row.querySelector('.rm-row-remove').addEventListener('click', function () {
            row.remove();
            renumber();
        });

        rowsBox.appendChild(row);
        renumber();
        return row;
    }

    // Names carry the index, so the whole set posts as messages[0], messages[1]…
    function renumber() {
        Array.from(rowsBox.children).forEach(function (row, i) {
            row.querySelector('.rm-row-num').textContent = i + 1;
            row.querySelector('.rm-f-name').name = `messages[${i}][name]`;
            row.querySelector('.rm-f-body').name = `messages[${i}][body]`;
            row.querySelector('.rm-f-hint').name = `messages[${i}][ai_hint]`;
            row.querySelector('.rm-f-media-type').name = `messages[${i}][media_type]`;
            row.querySelector('.rm-f-media-url').name = `messages[${i}][media_url]`;
            row.querySelector('.rm-f-media-name').name = `messages[${i}][media_name]`;
        });
    }

    function resetModal() {
        rowsBox.innerHTML = '';
        warnBox.style.display = 'none';
    }

    addBtn.addEventListener('click', function () {
        const row = addRow();
        row.querySelector('.rm-f-name').focus();
    });

    document.getElementById('rmNewBtn').addEventListener('click', function () {
        resetModal();
        form.action = STORE_URL;
        method.value = 'POST';
        title.textContent = 'New messages';
        addBtn.style.display = '';
        addRow();
        modal.show();
    });

    document.querySelectorAll('.rm-edit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            resetModal();
            form.action = UPDATE_URL.replace(':id', btn.dataset.id);
            method.value = 'PUT';
            title.textContent = 'Edit message';
            addBtn.style.display = 'none';   // editing is one message at a time
            addRow({
                name: btn.dataset.name, body: btn.dataset.body, hint: btn.dataset.hint,
                mediaType: btn.dataset.mediaType, mediaUrl: btn.dataset.mediaUrl, mediaName: btn.dataset.mediaName,
            });

            // Editing a shared message changes every rule using it, which is the
            // point — but it should not be a surprise.
            const used = parseInt(btn.dataset.used, 10) || 0;
            warnBox.style.display = used ? '' : 'none';
            warnTxt.textContent = used
                ? `This message is used by ${used} reply ${used === 1 ? 'answer' : 'answers'}. Saving changes what all of them send.`
                : '';

            modal.show();
        });
    });

    // A template's note is the only part of it we own, so the row collapses to
    // just that field rather than pretending the wording is editable.
    document.querySelectorAll('.rm-note-edit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            resetModal();
            form.action = NOTE_URL.replace(':id', btn.dataset.id);
            method.value = 'PUT';
            title.textContent = 'Note for "' + btn.dataset.name + '"';
            addBtn.style.display = 'none';

            const row = addRow({ hint: btn.dataset.hint });
            row.querySelector('.rm-row-title').textContent = 'AI note';
            row.querySelectorAll('.mb-2').forEach(el => el.remove());   // name + body belong to MSG91

            modal.show();
        });
    });

    /* ── search + filter ──
       Filtering is client-side: the whole library is already on the page, and a
       round trip per keystroke would be slower for no benefit at this size. */

    const search      = document.getElementById('rmSearch');
    const searchClear = document.getElementById('rmSearchClear');
    const noResults   = document.getElementById('rmNoResults');
    const noResTerm   = document.getElementById('rmNoResultsTerm');
    const rows        = Array.from(document.querySelectorAll('.rm-row'));
    let   filter      = 'all';

    function matchesFilter(row) {
        if (filter === 'all')    return true;
        if (filter === 'unused') return row.dataset.kind === 'message' && row.dataset.used === '0';
        return row.dataset.kind === filter;
    }

    function apply() {
        const term = search.value.trim().toLowerCase();
        let shown = 0;

        rows.forEach(function (row) {
            const hit = (!term || row.dataset.search.includes(term)) && matchesFilter(row);
            row.style.display = hit ? '' : 'none';
            if (hit) shown++;
        });

        // Hide a panel whose every row was filtered out, so an empty box does not
        // sit there looking broken.
        document.querySelectorAll('.rm-panel').forEach(function (panel) {
            const visible = Array.from(panel.querySelectorAll('.rm-row')).some(r => r.style.display !== 'none');
            const hasRows = panel.querySelectorAll('.rm-row').length > 0;
            panel.classList.toggle('rm-hidden', hasRows && !visible);
        });

        searchClear.style.display = term ? '' : 'none';
        noResults.style.display   = shown ? 'none' : '';
        noResTerm.textContent     = term ? `"${search.value.trim()}"` : 'this filter';
    }

    function paintCounts() {
        const counts = {
            all:      rows.length,
            message:  rows.filter(r => r.dataset.kind === 'message').length,
            template: rows.filter(r => r.dataset.kind === 'template').length,
            unused:   rows.filter(r => r.dataset.kind === 'message' && r.dataset.used === '0').length,
        };
        document.querySelectorAll('.rm-count').forEach(el => {
            el.textContent = counts[el.dataset.count] ?? 0;
        });
    }

    search.addEventListener('input', apply);
    searchClear.addEventListener('click', function () { search.value = ''; apply(); search.focus(); });

    document.querySelectorAll('#rmFilters button').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#rmFilters button').forEach(b => b.classList.toggle('on', b === btn));
            filter = btn.dataset.filter;
            apply();
        });
    });

    // "/" focuses search, the way most list pages behave.
    document.addEventListener('keydown', function (e) {
        if (e.key === '/' && document.activeElement !== search && !/^(INPUT|TEXTAREA)$/.test(document.activeElement.tagName)) {
            e.preventDefault();
            search.focus();
        }
    });

    paintCounts();
    apply();

    document.querySelectorAll('.rm-edit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            form.action = UPDATE_URL.replace(':id', btn.dataset.id);
            method.value = 'PUT';
            title.textContent = 'Edit message';
            nameEl.value = btn.dataset.name;
            bodyEl.value = btn.dataset.body;
            hintEl.value = btn.dataset.hint || '';

            // Editing a shared message changes every rule using it, which is the
            // point — but it should not be a surprise.
            const used = parseInt(btn.dataset.used, 10) || 0;
            warnBox.style.display = used ? '' : 'none';
            warnTxt.textContent = used
                ? `This message is used by ${used} reply ${used === 1 ? 'answer' : 'answers'}. Saving changes what all of them send.`
                : '';

            modal.show();
        });
    });

    function esc(value) {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : value;
        return div.innerHTML;
    }

    document.querySelectorAll('.rm-delete').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const form = btn.closest('.rm-delete-form');
            const used = parseInt(form.dataset.used, 10) || 0;

            if (used) {
                // Naming the rules — and linking to them — is the difference
                // between a dead end and a two-click fix, since the culprit is
                // usually a draft the user has long forgotten.
                let uses = [];
                try { uses = JSON.parse(form.dataset.usedby || '[]'); } catch (e) { uses = []; }

                Swal.fire({
                    icon: 'info',
                    title: 'Still in use',
                    html: `<p class="rm-swal-lead">"${esc(form.dataset.name)}" is the answer for ${used} reply ${used === 1 ? 'rule' : 'rules'}. `
                        + `Open ${used === 1 ? 'it' : 'them'}, point ${used === 1 ? 'that answer' : 'those answers'} at another message, then delete this one.</p>`
                        + `<ul class="rm-uses">` + uses.map(function (use) {
                            return `<li><a href="${esc(use.url)}" target="_blank" rel="noopener">${esc(use.name)}</a>`
                                + `<span class="rm-uses-via">${esc(use.via)}</span>`
                                + (use.status && use.status !== 'active' ? `<span class="rm-uses-status">${esc(use.status)}</span>` : '')
                                + `</li>`;
                        }).join('') + `</ul>`,
                });
                return;
            }

            Swal.fire({
                icon: 'warning',
                title: 'Delete message?',
                text: `"${form.dataset.name}" will be permanently deleted.`,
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
})();
</script>
@endpush
