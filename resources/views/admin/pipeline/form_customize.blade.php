@extends('admin.layouts.admin')

@section('title', 'Customize Lead Form - ' . $pipeline->name)

@push('css')
<style>
.fc-page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 24px;
}
.fc-page-title {
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--bs-body-color);
    display: flex;
    align-items: center;
    gap: 10px;
}
.fc-page-title .fc-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: rgba(var(--bs-primary-rgb),0.12);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--bs-primary);
    font-size: 1rem;
}
.fc-card {
    background: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    border-radius: 16px;
    overflow: hidden;
}
.fc-card-header {
    padding: 16px 20px;
    border-bottom: 1px solid var(--bs-border-color);
    background: var(--bs-body-bg);
    font-weight: 600;
    font-size: 0.85rem;
    color: var(--bs-secondary-color);
    text-transform: uppercase;
    letter-spacing: 0.05em;
}
.fc-field-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 20px;
    border-bottom: 1px solid var(--bs-border-color);
    transition: background 0.15s;
}
.fc-field-row:last-child {
    border-bottom: none;
}
.fc-field-row:hover {
    background: rgba(var(--bs-primary-rgb),0.03);
}
.fc-field-info {
    display: flex;
    align-items: center;
    gap: 12px;
}
.fc-field-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: rgba(var(--bs-primary-rgb),0.08);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--bs-primary);
    font-size: 0.8rem;
    flex-shrink: 0;
}
.fc-field-name {
    font-size: 0.9rem;
    font-weight: 500;
    color: var(--bs-body-color);
}
.fc-field-desc {
    font-size: 0.75rem;
    color: var(--bs-secondary-color);
    margin-top: 2px;
}
.fc-toggle-wrap {
    display: flex;
    align-items: center;
    gap: 8px;
}
.fc-toggle-label {
    font-size: 0.75rem;
    font-weight: 500;
    min-width: 36px;
    text-align: right;
}
.fc-toggle-label.visible-label {
    color: #28a745;
}
.fc-toggle-label.hidden-label {
    color: #dc3545;
}
/* Custom toggle switch */
.fc-switch {
    position: relative;
    display: inline-block;
    width: 44px;
    height: 24px;
}
.fc-switch input {
    opacity: 0;
    width: 0;
    height: 0;
}
.fc-slider {
    position: absolute;
    cursor: pointer;
    top: 0; left: 0; right: 0; bottom: 0;
    background: #dc3545;
    border-radius: 24px;
    transition: 0.3s;
}
.fc-slider:before {
    position: absolute;
    content: "";
    height: 18px;
    width: 18px;
    left: 3px;
    bottom: 3px;
    background: white;
    border-radius: 50%;
    transition: 0.3s;
}
.fc-switch input:checked + .fc-slider {
    background: #28a745;
}
.fc-switch input:checked + .fc-slider:before {
    transform: translateX(20px);
}
.breadcrumb-item + .breadcrumb-item::before {
    color: var(--bs-secondary-color);
}
</style>
@endpush

@section('content')
<div class="py-3">

    {{-- Breadcrumb --}}
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb" style="font-size:0.82rem;">
            <li class="breadcrumb-item">
                <a href="{{ route('admin.pipelines.index') }}" class="text-decoration-none" style="color:var(--bs-primary);">
                    <i class="fi fi-rr-home me-1"></i> Home
                </a>
            </li>
            <li class="breadcrumb-item">
                <a href="{{ route('admin.pipelines.index', ['pipeline_id' => $pipeline->id]) }}" class="text-decoration-none" style="color:var(--bs-primary);">
                    Pipeline
                </a>
            </li>
            <li class="breadcrumb-item active">Lead Form Customize</li>
        </ol>
    </nav>

    {{-- Page Header --}}
    <div class="fc-page-header">
        <div class="fc-page-title">
            <div class="fc-icon"><i class="fi fi-rr-form"></i></div>
            <div>
                <div>Lead Form Customize</div>
                <div style="font-size:0.75rem;font-weight:400;color:var(--bs-secondary-color);margin-top:1px;">
                    {{ $pipeline->name }}
                </div>
            </div>
        </div>
        <a href="{{ route('admin.pipelines.index', ['pipeline_id' => $pipeline->id]) }}"
           class="btn btn-outline-secondary btn-sm waves-effect">
            <i class="fi fi-rr-arrow-left me-1"></i> Back to Pipeline
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show mb-4" role="alert" style="border-radius:12px;">
            <i class="fi fi-rr-check-circle me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-7 col-xl-6">

            <div class="mb-3" style="font-size:0.82rem;color:var(--bs-secondary-color);padding:10px 14px;background:rgba(var(--bs-primary-rgb),0.06);border-radius:10px;border-left:3px solid var(--bs-primary);">
                <i class="fi fi-rr-info me-1" style="color:var(--bs-primary);"></i>
                Toggle fields to <strong>show</strong> or <strong>hide</strong> them from the lead add form.
                Settings are saved on the <strong>master pipeline</strong> and apply to <strong>all pipelines</strong> automatically.
            </div>

            <form method="POST" action="{{ route('admin.pipelines.save_form_customize', $pipeline->id) }}" id="fcForm">
                @csrf

                <div class="fc-card">
                    <div class="fc-card-header">
                        <i class="fi fi-rr-list me-2" style="color:var(--bs-primary);"></i>Lead Form Fields
                    </div>

                    @php
                        $fieldIcons = [
                            'search_contact'   => 'fi-rr-search',
                            'responsible_user' => 'fi-rr-user',
                            'pipeline_stage'   => 'fi-rr-layers',
                            'full_name'        => 'fi-rr-id-badge',
                            'pan_no'           => 'fi-rr-document',
                            'adhaar_no'        => 'fi-rr-id-card-clip-alt',
                            'source'           => 'fi-rr-share',
                            'contact_type'     => 'fi-rr-tags',
                            'address'          => 'fi-rr-map-marker',
                            'more_details'     => 'fi-rr-menu-dots-vertical',
                            'phone'            => 'fi-rr-phone-call',
                            'email'            => 'fi-rr-envelope',
                            'add_company'      => 'fi-rr-building',
                            'company_name'     => 'fi-rr-building',
                            'company_position' => 'fi-rr-briefcase',
                            'company_website'  => 'fi-rr-globe',
                            'company_address'  => 'fi-rr-map-marker',
                            'company_city'     => 'fi-rr-city',
                            'company_state'    => 'fi-rr-map',
                            'company_country'  => 'fi-rr-flag',
                            'company_zip'      => 'fi-rr-search-location',
                            'company_gst'      => 'fi-rr-receipt',
                            'company_phone'    => 'fi-rr-phone-call',
                            'company_email'    => 'fi-rr-envelope',
                        ];
                        $fieldDesc = [
                            'search_contact'   => 'Search & link an existing contact',
                            'responsible_user' => 'Assign a responsible user to this lead',
                            'pipeline_stage'   => 'Select the pipeline stage for this lead',
                            'full_name'        => 'Contact full name field',
                            'pan_no'           => 'PAN card number field',
                            'adhaar_no'        => 'Aadhaar card number field',
                            'source'           => 'Lead source selection',
                            'contact_type'     => 'Contact type selection',
                            'address'          => 'Contact address field',
                            'more_details'     => 'City, State, Country, Zip, Transport, Branding, etc.',
                            'phone'            => 'Phone number field',
                            'email'            => 'Email address field',
                            'add_company'      => 'Toggle entire company section',
                            'company_name'     => 'Company name field',
                            'company_position' => 'Job position / designation',
                            'company_website'  => 'Company website URL',
                            'company_address'  => 'Company address field',
                            'company_city'     => 'Company city field',
                            'company_state'    => 'Company state field',
                            'company_country'  => 'Company country field',
                            'company_zip'      => 'Company zip / postal code',
                            'company_gst'      => 'GST number field',
                            'company_phone'    => 'Company phone number',
                            'company_email'    => 'Company email address',
                        ];
                        $companySubFields = ['company_name','company_position','company_website','company_address','company_city','company_state','company_country','company_zip','company_gst','company_phone','company_email'];
                    @endphp

                    @foreach($fields as $key => $label)
                    @php
                        $isHidden = isset($settings[$key]) && $settings[$key];
                        $isVisible = !$isHidden;
                        $isCompanySub = in_array($key, $companySubFields);
                    @endphp
                    @if($key === 'company_name')
                    <div style="padding:8px 20px 4px;font-size:0.72rem;font-weight:600;color:var(--bs-primary);text-transform:uppercase;letter-spacing:0.05em;background:rgba(var(--bs-primary-rgb),0.04);border-top:1px solid var(--bs-border-color);">
                        <i class="fi fi-rr-building me-1"></i> Company Section Fields
                    </div>
                    @endif
                    <div class="fc-field-row {{ $isCompanySub ? 'fc-company-sub' : '' }}" id="fc-row-{{ $key }}"
                         style="{{ $isCompanySub ? 'padding-left:36px;background:rgba(var(--bs-primary-rgb),0.015);' : '' }}">
                        <div class="fc-field-info">
                            <div class="fc-field-icon" style="{{ $isCompanySub ? 'width:26px;height:26px;font-size:0.7rem;' : '' }}">
                                <i class="fi {{ $fieldIcons[$key] ?? 'fi-rr-form' }}"></i>
                            </div>
                            <div>
                                <div class="fc-field-name" style="{{ $isCompanySub ? 'font-size:0.83rem;' : '' }}">{{ $label }}</div>
                                <div class="fc-field-desc">{{ $fieldDesc[$key] ?? '' }}</div>
                            </div>
                        </div>
                        <div class="fc-toggle-wrap">
                            <span class="fc-toggle-label {{ $isVisible ? 'visible-label' : 'hidden-label' }}" id="fc-label-{{ $key }}">
                                {{ $isVisible ? 'Visible' : 'Hidden' }}
                            </span>
                            <label class="fc-switch" title="{{ $isVisible ? 'Click to hide' : 'Click to show' }}">
                                <input type="checkbox"
                                    name="visible_fields[]"
                                    value="{{ $key }}"
                                    {{ $isVisible ? 'checked' : '' }}
                                    onchange="updateToggle('{{ $key }}', this)">
                                <span class="fc-slider"></span>
                            </label>
                        </div>
                    </div>
                    @endforeach
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('admin.pipelines.index', ['pipeline_id' => $pipeline->id]) }}"
                       class="btn btn-outline-secondary waves-effect">
                        Cancel
                    </a>
                    <button type="submit" class="btn btn-primary waves-effect waves-light" id="fcSaveBtn">
                        <i class="fi fi-rr-check me-1"></i> Save Settings
                    </button>
                </div>
            </form>
        </div>

        <div class="col-lg-5 col-xl-6 d-none d-lg-block">
            <div style="background:var(--bs-secondary-bg);border:1px solid var(--bs-border-color);border-radius:16px;padding:20px;">
                <div style="font-size:0.8rem;font-weight:600;color:var(--bs-secondary-color);text-transform:uppercase;letter-spacing:0.05em;margin-bottom:14px;">
                    <i class="fi fi-rr-eye me-1"></i> Preview
                </div>
                <div style="font-size:0.78rem;color:var(--bs-secondary-color);margin-bottom:16px;">
                    Fields marked as <span style="color:#28a745;font-weight:600;">Visible</span> will appear in the lead add form.
                    Fields marked as <span style="color:#dc3545;font-weight:600;">Hidden</span> will be removed.
                </div>
                <div id="previewList" style="display:flex;flex-direction:column;gap:6px;">
                    @foreach($fields as $key => $label)
                    @php
                        $isHidden = isset($settings[$key]) && $settings[$key];
                        $isSub = in_array($key, $companySubFields);
                    @endphp
                    @if($key === 'company_name')
                    <div style="font-size:0.65rem;font-weight:700;color:var(--bs-primary);text-transform:uppercase;letter-spacing:0.05em;padding:4px 2px 2px;">
                        <i class="fi fi-rr-building me-1"></i> Company Fields
                    </div>
                    @endif
                    <div class="preview-item d-flex align-items-center gap-2" id="preview-{{ $key }}"
                         style="padding:{{ $isSub ? '5px 10px 5px 20px' : '8px 12px' }};border-radius:8px;border:1px solid {{ !$isHidden ? 'rgba(40,167,69,0.2)' : 'rgba(220,53,69,0.15)' }};background:{{ !$isHidden ? 'rgba(40,167,69,0.05)' : 'rgba(220,53,69,0.05)' }};">
                        <i class="fi {{ $fieldIcons[$key] ?? 'fi-rr-form' }}" style="color:{{ !$isHidden ? '#28a745' : '#dc3545' }};font-size:0.75rem;"></i>
                        <span style="font-size:{{ $isSub ? '0.75rem' : '0.8rem' }};font-weight:500;color:{{ !$isHidden ? 'var(--bs-body-color)' : 'var(--bs-secondary-color)' }};">{{ $label }}</span>
                        <span class="ms-auto" style="font-size:0.65rem;font-weight:600;color:{{ !$isHidden ? '#28a745' : '#dc3545' }};">
                            {{ !$isHidden ? 'VISIBLE' : 'HIDDEN' }}
                        </span>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
function updateToggle(key, checkbox) {
    const isVisible = checkbox.checked;
    const label = document.getElementById('fc-label-' + key);
    const preview = document.getElementById('preview-' + key);
    const icons = {
        'search_contact': 'fi-rr-search', 'responsible_user': 'fi-rr-user',
        'pipeline_stage': 'fi-rr-layers', 'full_name': 'fi-rr-id-badge',
        'pan_no': 'fi-rr-document', 'adhaar_no': 'fi-rr-id-card-clip-alt',
        'source': 'fi-rr-share', 'contact_type': 'fi-rr-tags',
        'address': 'fi-rr-map-marker', 'more_details': 'fi-rr-menu-dots-vertical',
        'phone': 'fi-rr-phone-call', 'email': 'fi-rr-envelope',
        'add_company': 'fi-rr-building'
    };

    if (label) {
        label.textContent = isVisible ? 'Visible' : 'Hidden';
        label.className = 'fc-toggle-label ' + (isVisible ? 'visible-label' : 'hidden-label');
    }

    if (preview) {
        const color = isVisible ? '#28a745' : '#dc3545';
        const bg = isVisible ? 'rgba(40,167,69,0.05)' : 'rgba(220,53,69,0.05)';
        const border = isVisible ? 'rgba(40,167,69,0.2)' : 'rgba(220,53,69,0.15)';
        preview.style.background = bg;
        preview.style.borderColor = border;

        const icon = preview.querySelector('i');
        if (icon) icon.style.color = color;

        const nameSpan = preview.querySelector('span');
        if (nameSpan) nameSpan.style.color = isVisible ? 'var(--bs-body-color)' : 'var(--bs-secondary-color)';

        const badgeSpan = preview.querySelector('.ms-auto');
        if (badgeSpan) {
            badgeSpan.textContent = isVisible ? 'VISIBLE' : 'HIDDEN';
            badgeSpan.style.color = color;
        }
    }
}

document.getElementById('fcForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const form = this;
    const visibleFields = Array.from(form.querySelectorAll('input[name="visible_fields[]"]:not(:checked)')).map(i => i.value);

    const hiddenInput = document.createElement('input');
    hiddenInput.type = 'hidden';
    hiddenInput.name = '_method_override';
    hiddenInput.value = 'POST';

    visibleFields.forEach(function(key) {
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'hidden_fields[]';
        inp.value = key;
        form.appendChild(inp);
    });

    form.submit();
});
</script>
@endpush
