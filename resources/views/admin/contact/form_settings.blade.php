@extends('admin.layouts.admin')

@section('content')
<div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
    <div class="clearfix">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.dashboard') }}">
                        <i class="fi fi-rr-home"></i> Home
                    </a>
                </li>
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.contact.index') }}">Contact</a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">Form Settings</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row justify-content-center">
    <div class="col-lg-7">

        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <div class="card overflow-hidden">
            <div class="card-header border-0 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <i class="fi fi-rr-settings text-primary fs-5"></i>
                    <div>
                        <h6 class="card-title mb-0">Contact Form Fields</h6>
                        <p class="text-muted small mb-0 mt-1">Toggle which fields appear on the Add/Edit Contact form. Disabled fields will be permanently hidden.</p>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.contact.form-settings.update') }}" method="POST">
                    @csrf

                    <div class="mb-3">
                        <div class="d-flex align-items-center justify-content-between p-3 rounded bg-light border">
                            <div class="d-flex align-items-center gap-3">
                                <i class="fi fi-rr-user text-muted"></i>
                                <div>
                                    <div class="fw-semibold small">Full Name</div>
                                    <div class="text-muted" style="font-size:0.78rem;">Required — cannot be hidden</div>
                                </div>
                            </div>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" checked disabled style="width:2.5em;height:1.3em;">
                            </div>
                        </div>
                    </div>

                    @php
                        $fieldIcons = [
                            'pan_no'          => 'fi-rr-id-badge',
                            'adhaar_no'       => 'fi-rr-fingerprint',
                            'source_id'       => 'fi-rr-diagram-project',
                            'contact_type_id' => 'fi-rr-tags',
                            'address'         => 'fi-rr-map-marker',
                            'city'            => 'fi-rr-city',
                            'taluka'          => 'fi-rr-map',
                            'district'        => 'fi-rr-map',
                            'state'           => 'fi-rr-map',
                            'country'         => 'fi-rr-globe',
                            'zip_code'        => 'fi-rr-location-alt',
                            'transport_id'    => 'fi-rr-truck-side',
                            'destination'     => 'fi-rr-flag',
                            'branding_id'     => 'fi-rr-badge',
                            'emails'          => 'fi-rr-envelope',
                            'phones'          => 'fi-rr-phone-call',
                            'companies'       => 'fi-rr-building',
                            'notes'           => 'fi-rr-note',
                            'lead_info'       => 'fi-rr-filter',
                            'company_name'     => 'fi-rr-building',
                            'company_address'  => 'fi-rr-map-marker',
                            'company_city'     => 'fi-rr-city',
                            'company_state'    => 'fi-rr-map',
                            'company_country'  => 'fi-rr-globe',
                            'company_zip'      => 'fi-rr-location-alt',
                            'company_gst'      => 'fi-rr-id-card',
                            'company_website'  => 'fi-rr-world',
                            'company_position' => 'fi-rr-briefcase',
                            'company_emails'   => 'fi-rr-envelope',
                            'company_phones'   => 'fi-rr-phone-call',
                        ];
                    @endphp

                    @foreach($allFields as $key => $label)
                        @php $isVisible = !in_array($key, $hiddenFields); @endphp
                        <div class="mb-3">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded border field-row {{ $isVisible ? '' : 'opacity-50' }}" id="row-{{ $key }}">
                                <div class="d-flex align-items-center gap-3">
                                    <i class="fi {{ $fieldIcons[$key] ?? 'fi-rr-square' }} text-muted"></i>
                                    <div class="fw-semibold small">{{ $label }}</div>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input
                                        class="form-check-input field-toggle"
                                        type="checkbox"
                                        role="switch"
                                        name="{{ $key }}"
                                        value="1"
                                        data-row="row-{{ $key }}"
                                        {{ $isVisible ? 'checked' : '' }}
                                        style="width:2.5em;height:1.3em;cursor:pointer;"
                                    >
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <div class="d-flex gap-2 mt-4">
                        <a href="{{ route('admin.contact.index') }}" class="btn btn-light flex-fill waves-effect">Cancel</a>
                        <button type="submit" class="btn btn-primary flex-fill waves-effect waves-light">
                            <i class="fi fi-rr-check me-1"></i> Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</div>
@endsection

@push('js')
<script>
document.querySelectorAll('.field-toggle').forEach(function(toggle) {
    toggle.addEventListener('change', function() {
        var row = document.getElementById(this.dataset.row);
        if (this.checked) {
            row.classList.remove('opacity-50');
        } else {
            row.classList.add('opacity-50');
        }
    });
});
</script>
@endpush
