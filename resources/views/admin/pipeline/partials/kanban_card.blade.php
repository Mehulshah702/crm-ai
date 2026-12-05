{{--
    One kanban lead card.

    Rendered both by the first paint (index.blade.php) and by the "Load more"
    endpoint (PipelineController::boardLeads), so the markup a freshly-loaded
    card gets is identical to one that came down with the page.

    Which lines appear (and in what order) comes from the pipeline's card
    layout — "…" menu → Card fields — see App\SetuUi\Board\CardLayout.
    The lead title is always shown.

    Expects: $lead, $stage, $unreadWaLeadIds (id-keyed set).
--}}
@php
    $cardFields = \App\SetuUi\Board\CardLayout::fieldsFor($stage);
    $show = array_flip($cardFields);

    $contact = $lead->contact;
    $company = $contact && $contact->companies->isNotEmpty() ? $contact->companies->first() : null;

    $priorityStyles = [
        'urgent_high' => ['Urgent', 'rgba(153,0,0,0.1)', '#900', 'rgba(153,0,0,0.2)'],
        'very_high'   => ['V.High', 'rgba(204,0,0,0.1)', '#c00', 'rgba(204,0,0,0.2)'],
        'high'        => ['High', 'rgba(231,76,60,0.1)', '#e74c3c', 'rgba(231,76,60,0.2)'],
        'medium'      => ['Med', 'rgba(243,156,18,0.1)', '#d68910', 'rgba(243,156,18,0.2)'],
        'low'         => ['Low', 'rgba(241,196,15,0.1)', '#9a7d0a', 'rgba(241,196,15,0.2)'],
        'very_low'    => ['V.Low', 'rgba(52,152,219,0.1)', '#3498db', 'rgba(52,152,219,0.2)'],
    ];

    $priorityBadge = '';
    if (isset($show['priority'], $priorityStyles[$lead->priority])) {
        [$label, $bg, $fg, $border] = $priorityStyles[$lead->priority];
        $priorityBadge = sprintf(
            '<span class="badge badge-sm-priority" style="background-color:%s; color:%s; border-color:%s;">%s</span>',
            $bg, $fg, $border, $label
        );
    }

    $primaryPhone = $contact?->phones->first()?->phone;
    $primaryEmail = $contact?->emails->first()?->email;
    $task = isset($show['task']) ? \App\SetuUi\Board\CardLayout::nextTask($lead) : null;
    $who = $contact ? ($contact->name == 'Unknown' ? ($primaryPhone ?? '…') : $contact->name) : '…';
    $initial = mb_strtoupper(mb_substr(trim($who) !== '' && $who !== '…' ? ltrim($who, '+') : $lead->title, 0, 1));
@endphp
@php($setuShare = $lead->relationLoaded('setuShare') ? $lead->getRelation('setuShare') : null)
@php($leadColour = \App\Services\LeadActioned::colour($lead))
<div class="lead-mini-card {{ $leadColour ? 'is-'.$leadColour : '' }} {{ isset($unreadWaLeadIds[$lead->id]) ? 'has-unread-wa' : '' }} {{ \App\SetuSms\SmsUnread::has($lead->id) ? 'has-unread-sms' : '' }} {{ $setuShare ? 'is-shared-copy' : '' }}"
    @if ($setuShare) data-share-id="{{ $setuShare->id }}" @endif
    data-colour="{{ $leadColour }}" @if ($leadColour === 'actioned') data-orange-until="{{ \App\Services\LeadActioned::orangeUntil($lead) }}" @endif
    data-stage-id="{{ $stage->id }}" data-stage-name="{{ $stage->name }}" data-lead-id="{{ $lead->id }}"
    data-lead-title="{{ $lead->title }}" data-initial="{{ $initial }}">
    {{-- Kommo-style top line (shown in the Kommo UI style only): contact · date --}}
    <div class="k-card-top"><span>{{ $who }}</span><span>{{ $lead->created_at->format('d.m.Y') }}</span></div>
    <div class="lmc-lead-title d-flex justify-content-between align-items-center">
        <span data-action="open-lead" style="cursor:pointer;">{{ $lead->title }}</span>
        <span class="d-inline-flex align-items-center gap-1">
            @if ($setuShare)
                <span class="sg-shared-pill" title="Shared with you{{ $lead->assignee ? ' by its owner '.$lead->assignee->name : '' }}. Moving it changes only your place.">Shared</span>
            @endif
            @isset($unreadWaLeadIds[$lead->id])
                <span class="lmc-wa-dot" title="New WhatsApp reply"><i class="fab fa-whatsapp"></i></span>
            @endisset
            @if (\App\SetuSms\SmsUnread::has($lead->id))
                <span class="lmc-sms-dot" title="New SMS reply (Messenger tab)"><i class="fi fi-rr-comment-sms"></i></span>
            @endif
            {!! $priorityBadge !!}
        </span>
    </div>
    @foreach ($cardFields as $field)
        @switch($field)
            @case('tags')
                @if ($lead->tags->isNotEmpty())
                    <div class="lmc-tags mb-1">
                        @foreach ($lead->tags as $tag)
                            @php($c = $tag->color ?: '#3D8AF7')
                            <span class="lead-tag-badge" style="background-color: {{ $c }}1a; color: {{ $c }}; border: 1px solid {{ $c }}33;">{{ $tag->name }}</span>
                        @endforeach
                    </div>
                @endif
                @break
            @case('contact')
                @if ($contact)
                    <div class="lmc-contact">{{ $contact->name == 'Unknown' ? ($primaryPhone ?? 'Unknown') : $contact->name }}@if ($company), <span style="font-weight:400;">{{ $company->name }}</span>@endif</div>
                @endif
                @break
            @case('phone')
                @if ($primaryPhone)
                    <div class="lmc-contact lmc-phone">
                        <small class="text-muted">{{ $primaryPhone }}</small>
                        <button type="button" class="lmc-copy-phone" data-phone="{{ $primaryPhone }}"
                            title="Copy number" aria-label="Copy number {{ $primaryPhone }}">
                            <i class="fi fi-rr-copy"></i>
                        </button>
                    </div>
                @endif
                @break
            @case('email')
                @if ($primaryEmail)
                    <div class="lmc-line text-truncate" title="{{ $primaryEmail }}"><i class="fi fi-rr-envelope"></i>{{ $primaryEmail }}</div>
                @endif
                @break
            @case('value')
                @if ((float) $lead->value > 0)
                    <div class="lmc-line lmc-sale">₹{{ number_format((float) $lead->value) }}</div>
                @endif
                @break
            @case('responsible')
                @if ($lead->assignee)
                    <div class="lmc-line"><i class="fi fi-rr-user"></i>{{ $lead->assignee->name }}</div>
                @endif
                @break
            @case('source')
                @php($src = $lead->source ?? $contact?->source)
                @if ($src)
                    <div class="lmc-line"><i class="fi fi-rr-bullseye-arrow"></i>{{ $src->name }}</div>
                @endif
                @break
            @case('city')
                @if ($contact && $contact->city)
                    <div class="lmc-line"><i class="fi fi-rr-marker"></i>{{ $contact->city }}@if ($contact->state), {{ $contact->state }}@endif</div>
                @endif
                @break
        @endswitch
    @endforeach
    @if (isset($show['created']) || isset($show['updated']) || isset($show['task']))
        <div class="lmc-footer">
            <span class="lmc-value">
                @if (isset($show['created'])){{ $lead->created_at->format('d.m.Y, h:i A') }}@elseif (isset($show['updated']))Updated {{ $lead->updated_at->format('d.m.Y') }}@endif
            </span>
            @if (isset($show['task']))
                @if ($task)
                    <span class="lmc-tasks lmc-task-{{ $task[1] }}" title="Next task: {{ $task[0] }}">{{ $task[0] }}</span>
                @else
                    <span class="lmc-tasks lmc-task-none" title="No tasks">No Tasks </span>
                @endif
            @endif
        </div>
        @if (isset($show['created'], $show['updated']))
            <div class="lmc-line lmc-muted">Updated {{ $lead->updated_at->format('d.m.Y, h:i A') }}</div>
        @endif
    @endif
</div>
