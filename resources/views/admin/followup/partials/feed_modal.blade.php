@php
    // Hide rows that represent pure state transitions (cancelled / rescheduled originals);
    // successor records carry the active state.
    $allFollowups = $followups
        ->whereNotIn('status', ['cancelled', 'rescheduled'])
        ->sortBy('followup_date');

    // Separate Today's active tasks for the sticky footer
    $activeTodayStatuses = ['in_progress'];
    $todayPending = $allFollowups->filter(
        fn($f) => \Carbon\Carbon::parse($f->followup_date)->isToday() && in_array($f->status, $activeTodayStatuses),
    );

    // Everything else goes in the scrollable list (Completed, Overdue/missed, Future, and non-active today)
    $listFollowups = $allFollowups->reject(
        fn($f) => \Carbon\Carbon::parse($f->followup_date)->isToday() && in_array($f->status, $activeTodayStatuses),
    );
@endphp

<style>
    /* Professional Followup Accordion */
    .followup-accordion .accordion-item {
        border: 1px solid var(--bs-border-color);
        border-radius: 8px !important;
        overflow: hidden;
        background: var(--bs-body-bg);
        margin-bottom: 12px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.02);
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
        background-color: rgba(255,255,255,0.03);
    }

    .followup-accordion .accordion-button:not(.collapsed) {
        background-color: #f0f7f1; /* Very light green tint for active today */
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
</style>

<div class="fc-scroll-area">
    @if ($listFollowups->isEmpty() && $todayPending->isEmpty())
        <div class="text-center py-5 text-muted">
            <i class="fi fi-rr-time-past" style="font-size:2rem; opacity:0.2; display:block; margin-bottom:10px;"></i>
            No follow-ups found for this lead.
        </div>
    @endif

    {{-- Mixed List of Completed, Overdue, and Future Followups --}}
    @foreach ($listFollowups as $followup)
        @php
            $dueDate = \Carbon\Carbon::parse($followup->followup_date);
            $isCompleted = $followup->status === 'completed';
            $isToday = $dueDate->isToday();
            $isPast = $dueDate->isPast() && !$isToday;
            $isFuture = $dueDate->isFuture() && !$isToday;

            $statusClass = '';
            $metaText = '';

            if ($isCompleted) {
                $statusClass = 'is-completed';
                $metaText = $followup->completed_at
                    ? \Carbon\Carbon::parse($followup->completed_at)->format('j M Y, g:i A')
                    : $followup->updated_at->format('j M Y, g:i A');
            } elseif ($isPast) {
                $statusClass = 'is-overdue';
                $metaText = 'Overdue (' . $dueDate->diffForHumans() . ')';
            } else {
                $statusClass = 'is-future';
                $metaText = $dueDate->format('j M Y') . ' (' . $dueDate->diffForHumans() . ')';
            }
        @endphp

        <div class="fc-card {{ $statusClass }}" data-id="{{ $followup->id }}">
            <div class="fc-icon-col">
                <div class="fc-icon">
                    @if ($isCompleted)
                        <i class="fi fi-rr-check"></i>
                    @elseif($isPast)
                        <i class="fi fi-rr-clock"></i>
                    @else
                        <i class="fi fi-rr-calendar"></i>
                    @endif
                </div>
            </div>
            <div class="fc-content">
                <div class="fc-meta">{{ $metaText }}</div>
                <div class="fc-title {{ $isCompleted ? 'fc-strikethrough' : '' }}">
                    @if ($followup->type === 'whatsapp')
                        <i class="fa-brands fa-whatsapp" style="color:#25D366;"></i>
                    @else
                        <i class="fi fi-rr-phone-call" style="color: var(--bs-primary);"></i>
                    @endif
                    {{ $followup->title ?? 'Follow-up' }}
                </div>
                @if ($followup->description)
                    <div class="fc-desc-wrapper">
                        <div class="fc-desc" id="desc-{{ $followup->id }}">{{ $followup->description }}</div>
                        <button class="fc-copy-btn" data-id="{{ $followup->id }}" title="Copy description">
                            <i class="fi fi-rr-copy"></i>
                        </button>
                    </div>
                @endif
            </div>
        </div>
    @endforeach
</div>

{{-- Sticky Bottom for Today's Pending Tasks --}}
@if ($todayPending->isNotEmpty())
    <div class="fc-sticky-bottom">
        <div class="section-title mb-2"
            style="font-size: 0.65rem; font-weight: 800; color: #28a745; text-transform: uppercase; letter-spacing: 1px;">
            Active Today</div>
        
        <div class="accordion followup-accordion" id="todayTasksAccordion">
            @foreach ($todayPending as $followup)
                <div class="accordion-item {{ \Carbon\Carbon::parse($followup->followup_date)->isToday() ? 'is-today-highlight' : '' }}" data-id="{{ $followup->id }}">
                    <h2 class="accordion-header" id="heading-{{ $followup->id }}">
                        <button class="accordion-button {{ $loop->first ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" 
                                data-bs-target="#task-collapse-{{ $followup->id }}" aria-expanded="{{ $loop->first ? 'true' : 'false' }}" 
                                aria-controls="task-collapse-{{ $followup->id }}">
                            <div class="task-header-info">
                                @if ($followup->type === 'whatsapp')
                                    <span class="task-type-badge badge-whatsapp">
                                        <i class="fa-brands fa-whatsapp"></i> WhatsApp
                                    </span>
                                @else
                                    <span class="task-type-badge badge-call">
                                        <i class="fi fi-rr-phone-call"></i> Call
                                    </span>
                                @endif
                                
                                <span class="task-title-text">
                                    {{ $followup->title ?? 'Follow-up' }}
                                </span>
                            </div>
                        </button>
                    </h2>
                    <div id="task-collapse-{{ $followup->id }}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}" 
                         aria-labelledby="heading-{{ $followup->id }}" data-bs-parent="#todayTasksAccordion">
                        <div class="accordion-body" style="padding: 1.25rem;">
                            <div class="fc-content">
                                <div class="fc-meta">Today's Goal for {{ $followup->creator->name ?? 'Admin' }}</div>
                                
                                @if ($followup->description)
                                    <div class="fc-desc-wrapper">
                                        <div class="fc-desc" id="desc-{{ $followup->id }}">{{ $followup->description }}</div>
                                        <button class="fc-copy-btn" data-id="{{ $followup->id }}" title="Copy">
                                            <i class="fi fi-rr-copy"></i>
                                        </button>
                                    </div>
                                @endif

                                <div class="fc-action-row">
                                    <div style="flex: 1;">
                                        <input type="text" class="fc-input fc-input-result" placeholder="Add result"
                                            data-id="{{ $followup->id }}" style="width: 100%;">
                                        <div class="fc-error fc-error-result text-danger mt-1" style="display:none; font-size: 0.7rem;">Please add a result</div>
                                    </div>
                                    <button class="btn-fc-complete fc-btn-complete" data-id="{{ $followup->id }}">Complete
                                        task</button>
                                </div>

                                <div class="fc-options-row">
                                    <input type="checkbox" class="fc-check" data-id="{{ $followup->id }}" {{ in_array($followup->type, ['call', 'whatsapp']) ? 'checked disabled' : '' }}>
                                    <select class="fc-type-select" data-id="{{ $followup->id }}" onchange="toggleSubtype(this)" {{ in_array($followup->type, ['call', 'whatsapp']) ? 'disabled' : '' }}>
                                        <option value="call" {{ $followup->type === 'call' ? 'selected' : '' }}>Call</option>
                                        <option value="whatsapp" {{ $followup->type === 'whatsapp' ? 'selected' : '' }}>WhatsApp
                                        </option>
                                    </select>
                                    <div class="position-relative">
                                        <select class="fc-subtype-select" data-id="{{ $followup->id }}"
                                                style="display: {{ in_array($followup->type, ['call', 'whatsapp']) ? 'inline-block' : 'none' }};">
                                            <option value="">— Select Type —</option>
                                            @foreach($followupTypes ?? [] as $ft)
                                                <option value="{{ $ft->name }}">{{ $ft->name }}</option>
                                            @endforeach
                                        </select>
                                        <div class="fc-error fc-error-type text-danger mt-1" style="display:none; font-size: 0.7rem;">Please select a type</div>
                                    </div>
                                    <button type="button" class="fc-btn-link fc-calendar-trigger" data-id="{{ $followup->id }}" title="Select custom date">
                                        <i class="fi fi-rr-calendar"></i> calendar
                                    </button>
                                    <button type="button" class="fc-btn-link fc-reschedule-btn" data-id="{{ $followup->id }}"
                                        data-default-days="1">tomorrow</button>
                                    <button type="button" class="fc-btn-link fc-reschedule-btn" data-id="{{ $followup->id }}" data-default-days="7">in 7
                                        days</button>
                                    <button type="button" class="fc-btn-link fc-reschedule-btn" data-id="{{ $followup->id }}" data-default-days="30">in 30
                                        days</button>
                                    <span class="fc-selected-date-display text-primary fw-bold" style="font-size: 0.75rem;"></span>
                                    <input type="text" class="fc-datepicker-hidden" style="visibility: hidden; width: 0; height: 0; padding: 0; border: 0;" data-id="{{ $followup->id }}">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
