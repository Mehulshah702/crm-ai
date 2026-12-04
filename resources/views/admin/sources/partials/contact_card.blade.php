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
        {{ ($contact->datasource_received_at ?? $contact->created_at)->format('d M, h:i A') }}
    </div>
</div>
