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
                <li class="breadcrumb-item active" aria-current="page">Edit Contact</li>
            </ol>
        </nav>
    </div>
</div>

<form action="{{ route('admin.contact.update', $contact->id) }}" method="POST" novalidate>
    @csrf
    @method('PUT')
    <div class="row g-3">

        {{-- Left Column --}}
        <div class="col-lg-8">

            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            {{-- Personal Information Card --}}
            <div class="card overflow-hidden mb-3">
                <div class="card-header border-0 pb-0">
                    <h6 class="card-title mb-0">Personal Information</h6>
                </div>
                <div class="card-body">
                    {{-- Basic Info --}}
                    <div class="mb-4">
                        <h6 class="fw-bold mb-3">Basic Information</h6>
                        <div class="row g-3">
                            <div class="col-12">
                                <label for="name" class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm @error('name') is-invalid @enderror" id="name" name="name" placeholder="Enter full name" value="{{ old('name', $contact->name) }}" required>
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            @if(!in_array('pan_no', $hiddenFields ?? []))
                            <div class="col-md-6">
                                <label for="pan_no" class="form-label fw-semibold">Pan No</label>
                                <input type="text" class="form-control form-control-sm @error('pan_no') is-invalid @enderror" id="pan_no" name="pan_no" placeholder="Enter Pan No" value="{{ old('pan_no', $contact->pan_no) }}">
                                @error('pan_no')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            @endif
                            @if(!in_array('adhaar_no', $hiddenFields ?? []))
                            <div class="col-md-6">
                                <label for="adhaar_no" class="form-label fw-semibold">Adhaar No</label>
                                <input type="text" class="form-control form-control-sm @error('adhaar_no') is-invalid @enderror" id="adhaar_no" name="adhaar_no" placeholder="Enter Adhaar No" value="{{ old('adhaar_no', $contact->adhaar_no) }}">
                                @error('adhaar_no')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            @endif
                            @if(!in_array('source_id', $hiddenFields ?? []))
                            <div class="col-md-6">
                                <label for="source_id" class="form-label fw-semibold">Source</label>
                                <div class="d-flex gap-2">
                                    <select class="form-select form-select-sm @error('source_id') is-invalid @enderror" id="source_id" name="source_id">
                                        <option value="">Select Source</option>
                                        @foreach($sources as $source)
                                            <option value="{{ $source->id }}" {{ old('source_id', $contact->source_id) == $source->id ? 'selected' : '' }}>{{ $source->name }}</option>
                                        @endforeach
                                    </select>
                                    @can('contact.source.create')
                                    <button type="button" class="btn btn-sm btn-outline-primary waves-effect flex-shrink-0" data-bs-toggle="modal" data-bs-target="#addSourceModal" title="Add new source">
                                        <i class="fi fi-rr-plus"></i>
                                    </button>
                                    @endcan
                                </div>
                                @error('source_id')
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>
                            @endif
                            @if(!in_array('contact_type_id', $hiddenFields ?? []))
                            <div class="col-md-6">
                                <label for="contact_type_id" class="form-label fw-semibold">Contact Type</label>
                                <div class="d-flex gap-2">
                                    <select class="form-select form-select-sm @error('contact_type_id') is-invalid @enderror" id="contact_type_id" name="contact_type_id">
                                        <option value="">Select Type</option>
                                        @foreach($contact_types as $type)
                                            <option value="{{ $type->id }}" {{ old('contact_type_id', $contact->contact_type_id) == $type->id ? 'selected' : '' }}>{{ $type->name }}</option>
                                        @endforeach
                                    </select>
                                    @can('contact.type.create')
                                    <button type="button" class="btn btn-sm btn-outline-primary waves-effect flex-shrink-0" data-bs-toggle="modal" data-bs-target="#addContactTypeModal" title="Add new contact type">
                                        <i class="fi fi-rr-plus"></i>
                                    </button>
                                    @endcan
                                </div>
                                @error('contact_type_id')
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>
                            @endif
                            @if(!in_array('address', $hiddenFields ?? []))
                            <div class="col-12">
                                <label for="address" class="form-label fw-semibold">Address</label>
                                <textarea class="form-control form-control-sm @error('address') is-invalid @enderror" id="address" name="address" placeholder="Enter address" rows="2">{{ old('address', $contact->address) }}</textarea>
                                @error('address')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            @endif

                            @php
                                $hasMoreDetails = old('city', $contact->city) || old('taluka', $contact->taluka) || old('district', $contact->district) || old('state', $contact->state) || old('zip_code', $contact->zip_code) || old('transport_id', $contact->transport_id) || old('branding_ids') || $contact->brandings->isNotEmpty() || old('destination', $contact->destination);
                                $detailFields = ['city','taluka','district','state','country','zip_code','transport_id','destination','branding_id'];
                                $allDetailHidden = count(array_diff($detailFields, $hiddenFields ?? [])) === 0;
                            @endphp

                            @if(!$allDetailHidden)
                            <div class="col-12 mt-3">
                                <button type="button" class="btn btn-sm btn-light border w-100 d-flex justify-content-between align-items-center waves-effect" data-bs-toggle="collapse" data-bs-target="#addressDetails" aria-expanded="{{ $hasMoreDetails ? 'true' : 'false' }}">
                                    <span class="fw-semibold small">More Details (City, Taluka, District, Transport, etc.)</span>
                                    <i class="fi fi-rr-angle-small-down"></i>
                                </button>
                            </div>

                            <div class="collapse {{ $hasMoreDetails ? 'show' : '' }}" id="addressDetails">
                                <div class="row g-3 pt-3">
                                    @if(!in_array('city', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label for="city" class="form-label fw-semibold small">City</label>
                                        @php $editCity = old('city', $contact->city); @endphp
                                        <select class="form-select form-select-sm @error('city') is-invalid @enderror" id="city" name="city">
                                            @if($editCity)
                                                <option value="{{ $editCity }}" selected>{{ $editCity }}</option>
                                            @endif
                                        </select>
                                        @error('city')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    @endif
                                    @if(!in_array('taluka', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label for="taluka" class="form-label fw-semibold small">Taluka</label>
                                        <input type="text" class="form-control form-control-sm @error('taluka') is-invalid @enderror" id="taluka" name="taluka" placeholder="Enter taluka" value="{{ old('taluka', $contact->taluka) }}">
                                        @error('taluka')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    @endif
                                    @if(!in_array('district', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label for="district" class="form-label fw-semibold small">District</label>
                                        <input type="text" class="form-control form-control-sm @error('district') is-invalid @enderror" id="district" name="district" placeholder="Enter district" value="{{ old('district', $contact->district) }}">
                                        @error('district')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    @endif
                                    @if(!in_array('state', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label for="state_select" class="form-label fw-semibold small">State</label>
                                        <select class="form-select form-select-sm @error('state') is-invalid @enderror" id="state_select">
                                        </select>
                                        <input type="hidden" name="state" id="state_name" value="{{ old('state', $contact->state) }}">
                                        @error('state')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    @endif
                                    @if(!in_array('country', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label for="country_select" class="form-label fw-semibold small">Country</label>
                                        <select class="form-select form-select-sm @error('country') is-invalid @enderror" id="country_select">
                                            <option value="">Select Country</option>
                                        </select>
                                        <input type="hidden" name="country" id="country_name" value="{{ old('country', $contact->country ?? 'India') }}">
                                        @error('country')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    @endif
                                    @if(!in_array('zip_code', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label for="zip_code" class="form-label fw-semibold small">Zip Code</label>
                                        <input type="text" class="form-control form-control-sm @error('zip_code') is-invalid @enderror" id="zip_code" name="zip_code" placeholder="Enter zip code" value="{{ old('zip_code', $contact->zip_code) }}">
                                        @error('zip_code')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    @endif
                                    @if(!in_array('transport_id', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label for="transport_id" class="form-label fw-semibold small">Transport</label>
                                        <div class="d-flex gap-2">
                                            <select class="form-select form-select-sm @error('transport_id') is-invalid @enderror" id="transport_id" name="transport_id">
                                                <option value="">Select Transport</option>
                                                @foreach($transports as $transport)
                                                    <option value="{{ $transport->id }}" {{ old('transport_id', $contact->transport_id) == $transport->id ? 'selected' : '' }}>{{ $transport->name }}</option>
                                                @endforeach
                                            </select>
                                            @can('contact.transport.create')
                                            <button type="button" class="btn btn-sm btn-outline-primary waves-effect flex-shrink-0" data-bs-toggle="modal" data-bs-target="#addTransportModal" title="Add new transport">
                                                <i class="fi fi-rr-plus"></i>
                                            </button>
                                            @endcan
                                        </div>
                                        @error('transport_id')
                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    @endif
                                    @if(!in_array('destination', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label for="destination" class="form-label fw-semibold small">Destination</label>
                                        <input type="text" class="form-control form-control-sm @error('destination') is-invalid @enderror" id="destination" name="destination" placeholder="Enter destination" value="{{ old('destination', $contact->destination) }}">
                                        @error('destination')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    @endif
                                    @if(!in_array('branding_id', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label for="branding_ids" class="form-label fw-semibold small">Branding</label>
                                        <div class="d-flex gap-2">
                                            @php $selectedBrandingIds = old('branding_ids', $contact->brandings->pluck('id')->toArray()); @endphp
                                            <select class="form-select form-select-sm @error('branding_ids') is-invalid @enderror" id="branding_ids" name="branding_ids[]" multiple>
                                                @foreach($brandings as $branding)
                                                    <option value="{{ $branding->id }}" {{ in_array($branding->id, $selectedBrandingIds) ? 'selected' : '' }}>{{ $branding->name }}</option>
                                                @endforeach
                                            </select>
                                            @can('contact.branding.create')
                                            <button type="button" class="btn btn-sm btn-outline-primary waves-effect flex-shrink-0" data-bs-toggle="modal" data-bs-target="#addBrandingModal" title="Add new branding">
                                                <i class="fi fi-rr-plus"></i>
                                            </button>
                                            @endcan
                                        </div>
                                        @error('branding_ids')
                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    @endif
                                </div>
                            </div>
                            @endif
                        </div>
                    </div>

                    @if(!in_array('notes', $hiddenFields ?? []))
                    <div class="col-12 mt-3">
                        <button type="button" class="btn btn-sm btn-light border w-100 d-flex justify-content-between align-items-center waves-effect" data-bs-toggle="collapse" data-bs-target="#contactNotesSection" aria-expanded="false" id="contactNotesSectionToggle">
                            <span class="fw-semibold small">Notes</span>
                            <i class="fi fi-rr-angle-small-down"></i>
                        </button>
                    </div>
                    <div class="collapse" id="contactNotesSection">
                        <div class="pt-3">
                            <div id="editContactNotesList">
                                <div class="text-center py-3"><span class="spinner-border spinner-border-sm text-secondary"></span></div>
                            </div>
                            <div class="mt-3">
                                <textarea class="form-control form-control-sm" id="editContactNoteInput" rows="2" placeholder="Add a personal contact note..."></textarea>
                                <div class="d-flex justify-content-end mt-2">
                                    <button type="button" class="btn btn-sm btn-primary waves-effect" id="editContactNoteAddBtn">Add Note</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif

                    <hr class="my-4">

                    @if(!in_array('emails', $hiddenFields ?? []))
                    {{-- Email Section --}}
                    <div class="mb-4">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h6 class="fw-bold mb-0">Email Addresses</h6>
                            <button type="button" class="btn btn-sm btn-outline-primary waves-effect" id="addEmailBtn">
                                <i class="fi fi-rr-plus me-1"></i> Add Email
                            </button>
                        </div>
                        <div id="emailContainer">
                            @php
                                $emails = old('emails') ?: ($contact->emails->count() > 0 ? $contact->emails : [new \App\Models\ContactCompanyEmail(['type' => 'Work', 'email' => ''])]);
                            @endphp
                            @foreach($emails as $index => $emailData)
                                @php
                                    $emailValue = old('emails.'.$index) ?: (is_string($emailData) ? $emailData : $emailData->email);
                                    $typeValue = old('email_type.'.$index) ?: (is_string($emailData) ? old('email_type.'.$index) : $emailData->type);
                                @endphp
                                <div class="email-row row g-2 align-items-center mb-2">
                                    <div class="col-md-4">
                                        <select class="form-select form-select-sm" name="email_type[]">
                                            <option value="Work" {{ $typeValue == 'Work' ? 'selected' : '' }}>Work</option>
                                            <option value="Personal" {{ $typeValue == 'Personal' ? 'selected' : '' }}>Personal</option>
                                            <option value="Other" {{ $typeValue == 'Other' ? 'selected' : '' }}>Other</option>
                                        </select>
                                    </div>
                                    <div class="col-md-7">
                                        <input type="email" class="form-control form-control-sm @error('emails.'.$index) is-invalid @enderror" name="emails[]" placeholder="Enter email address" value="{{ $emailValue }}">
                                        @error('emails.'.$index)
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-md-1 text-end">
                                        <button type="button" class="btn btn-sm btn-white btn-shadow btn-icon text-danger remove-email-btn waves-effect" title="Remove" style="{{ count($emails) > 1 ? '' : 'display:none;' }}">
                                            <i class="fi fi-rr-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <p class="text-muted small mb-0 mt-1" id="emailHint">You can add multiple email addresses.</p>
                    </div>

                    <hr class="my-4">
                    @endif

                    @if(!in_array('phones', $hiddenFields ?? []))
                    {{-- Phone Section --}}
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h6 class="fw-bold mb-0">Phone Numbers</h6>
                            <button type="button" class="btn btn-sm btn-outline-primary waves-effect" id="addPhoneBtn">
                                <i class="fi fi-rr-plus me-1"></i> Add Phone
                            </button>
                        </div>
                        <div id="phoneContainer">
                            @php
                                $phones = old('phones') ?: ($contact->phones->count() > 0 ? $contact->phones : [new \App\Models\ContactCompanyPhone(['type' => 'Mobile', 'phone' => ''])]);
                            @endphp
                            @foreach($phones as $index => $phoneData)
                                @php
                                    $phoneValue = old('phones.'.$index) ?: (is_string($phoneData) ? $phoneData : $phoneData->phone);
                                    $typeValue = old('phone_type.'.$index) ?: (is_string($phoneData) ? old('phone_type.'.$index) : $phoneData->type);
                                @endphp
                                <div class="phone-row row g-2 align-items-center mb-2">
                                    <div class="col-md-4">
                                        <select class="form-select form-select-sm" name="phone_type[]">
                                            <option value="Personal" {{ $typeValue == 'Personal' ? 'selected' : '' }}>Personal</option>
                                            <option value="Work" {{ $typeValue == 'Work' ? 'selected' : '' }}>Work</option>
                                            <option value="Other" {{ $typeValue == 'Other' ? 'selected' : '' }}>Other</option>
                                        </select>
                                    </div>
                                    <div class="col-md-7">
                                        <input type="tel" class="form-control form-control-sm @error('phones.'.$index) is-invalid @enderror" name="phones[]" placeholder="Enter phone number" value="{{ $phoneValue }}">
                                        @error('phones.'.$index)
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-md-1 text-end">
                                        <button type="button" class="btn btn-sm btn-white btn-shadow btn-icon text-danger remove-phone-btn waves-effect" title="Remove" style="{{ count($phones) > 1 ? '' : 'display:none;' }}">
                                            <i class="fi fi-rr-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <p class="text-muted small mb-0 mt-1" id="phoneHint">You can add multiple phone numbers.</p>
                    </div>
                    @endif
                </div>
            </div>

            @if(!in_array('companies', $hiddenFields ?? []))
            {{-- Companies Card --}}
            <div class="card overflow-hidden mb-3">
                <div class="card-header border-0 pb-0 d-flex align-items-center justify-content-between">
                    <h6 class="card-title mb-0">Companies</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary waves-effect" id="addCompanyBtn">
                        <i class="fi fi-rr-plus me-1"></i> Add Company
                    </button>
                </div>
                <div class="card-body">
                    <div id="companyContainer">
                        @php
                            $companies = old('companies') ?: $contact->companies;
                        @endphp
                        @foreach($companies as $idx => $company)
                            @php
                                $cName = is_array($company) ? $company['name'] : $company->name;
                                $cAddress = is_array($company) ? ($company['address'] ?? '') : $company->address;
                                $cCity = is_array($company) ? ($company['city'] ?? '') : $company->city;
                                $cState = is_array($company) ? ($company['state'] ?? '') : $company->state;
                                $cCountry = is_array($company) ? ($company['country'] ?? 'India') : ($company->country ?? 'India');
                                $cZip = is_array($company) ? ($company['zip_code'] ?? '') : $company->zip_code;
                                $cGst = is_array($company) ? ($company['gst_no'] ?? '') : $company->gst_no;
                            @endphp
                            <div class="company-row mb-3" data-id="{{ $idx }}">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h6 class="fw-bold mb-0">Company Details</h6>
                                    <button type="button" class="btn btn-sm btn-link text-danger remove-company-btn p-0 waves-effect">
                                        <i class="fi fi-rr-trash me-1"></i> Remove
                                    </button>
                                </div>
                                <div class="row g-3">
                                    @if(!in_array('company_name', $hiddenFields ?? []))
                                    <div class="col-12">
                                        <label class="form-label fw-semibold small">Company Name</label>
                                        <input type="text" class="form-control form-control-sm" name="companies[{{ $idx }}][name]" placeholder="Enter company name" value="{{ $cName }}">
                                    </div>
                                    @endif

                                    @if(!in_array('company_address', $hiddenFields ?? []))
                                    <div class="col-12">
                                        <label class="form-label fw-semibold small">Address</label>
                                        <textarea class="form-control form-control-sm" name="companies[{{ $idx }}][address]" placeholder="Enter address" rows="2">{{ $cAddress }}</textarea>
                                    </div>
                                    @endif

                                    @if(!in_array('company_city', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold small">City</label>
                                        <input type="text" class="form-control form-control-sm" name="companies[{{ $idx }}][city]" placeholder="Enter city" value="{{ $cCity }}">
                                    </div>
                                    @endif

                                    @if(!in_array('company_state', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold small">State</label>
                                        <input type="text" class="form-control form-control-sm" name="companies[{{ $idx }}][state]" placeholder="Enter state" value="{{ $cState }}">
                                    </div>
                                    @endif

                                    @if(!in_array('company_country', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold small">Country</label>
                                        <input type="text" class="form-control form-control-sm" name="companies[{{ $idx }}][country]" placeholder="Enter country" value="{{ $cCountry }}">
                                    </div>
                                    @endif

                                    @if(!in_array('company_zip', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold small">Zip Code</label>
                                        <input type="text" class="form-control form-control-sm" name="companies[{{ $idx }}][zip_code]" placeholder="Enter zip code" value="{{ $cZip }}">
                                    </div>
                                    @endif

                                    @if(!in_array('company_gst', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold small">GST NO</label>
                                        <input type="text" class="form-control form-control-sm" name="companies[{{ $idx }}][gst_no]" placeholder="Enter GST number" value="{{ $cGst }}">
                                    </div>
                                    @endif

                                    @if(!in_array('company_website', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold small">Website</label>
                                        <input type="url" class="form-control form-control-sm" name="companies[{{ $idx }}][website]" placeholder="https://" value="{{ is_array($company) ? ($company['website'] ?? '') : ($company->website ?? '') }}">
                                    </div>
                                    @endif

                                    @if(!in_array('company_position', $hiddenFields ?? []))
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold small">Position</label>
                                        <input type="text" class="form-control form-control-sm" name="companies[{{ $idx }}][position]" placeholder="Job position" value="{{ is_array($company) ? ($company['position'] ?? '') : ($company->position ?? '') }}">
                                    </div>
                                    @endif

                                    @if(!in_array('company_emails', $hiddenFields ?? []))
                                    {{-- Company Emails --}}
                                    <div class="col-12">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <label class="form-label fw-semibold small mb-0">Company Emails</label>
                                            <button type="button" class="btn btn-xs btn-outline-primary add-company-email-btn" data-id="{{ $idx }}">Add Email</button>
                                        </div>
                                        <div class="company-email-container">
                                            @php
                                                $cEmails = is_array($company) ? ($company['emails'] ?? []) : $company->emails;
                                            @endphp
                                            @foreach($cEmails as $eIdx => $ce)
                                                @php
                                                    $ceValue = is_array($company) ? $ce : $ce->email;
                                                    $ceType = is_array($company) ? ($company['email_types'][$eIdx] ?? 'Work') : $ce->type;
                                                @endphp
                                                <div class="row g-2 mb-2">
                                                    <div class="col-4">
                                                        <select class="form-select form-select-sm" name="companies[{{ $idx }}][email_types][]">
                                                            <option value="Work" {{ $ceType == 'Work' ? 'selected' : '' }}>Work</option>
                                                            <option value="Personal" {{ $ceType == 'Personal' ? 'selected' : '' }}>Personal</option>
                                                            <option value="Other" {{ $ceType == 'Other' ? 'selected' : '' }}>Other</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-7">
                                                        <input type="email" class="form-control form-control-sm" name="companies[{{ $idx }}][emails][]" placeholder="Company email" value="{{ $ceValue }}">
                                                    </div>
                                                    <div class="col-1 text-end">
                                                        <button type="button" class="btn btn-sm text-danger remove-row-btn p-0"><i class="fi fi-rr-trash"></i></button>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                    @endif

                                    @if(!in_array('company_phones', $hiddenFields ?? []))
                                    {{-- Company Phones --}}
                                    <div class="col-12">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <label class="form-label fw-semibold small mb-0">Company Phones</label>
                                            <button type="button" class="btn btn-xs btn-outline-primary add-company-phone-btn" data-id="{{ $idx }}">Add Phone</button>
                                        </div>
                                        <div class="company-phone-container">
                                            @php
                                                $cPhones = is_array($company) ? ($company['phones'] ?? []) : $company->phones;
                                            @endphp
                                            @foreach($cPhones as $pIdx => $cp)
                                                @php
                                                    $cpValue = is_array($company) ? $cp : $cp->phone;
                                                    $cpType = is_array($company) ? ($company['phone_types'][$pIdx] ?? 'Work') : $cp->type;
                                                @endphp
                                                <div class="row g-2 mb-2">
                                                    <div class="col-4">
                                                        <select class="form-select form-select-sm" name="companies[{{ $idx }}][phone_types][]">
                                                            <option value="Work" {{ $cpType == 'Work' ? 'selected' : '' }}>Work</option>
                                                            <option value="Mobile" {{ $cpType == 'Mobile' ? 'selected' : '' }}>Mobile</option>
                                                            <option value="Other" {{ $cpType == 'Other' ? 'selected' : '' }}>Other</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-7">
                                                        <input type="tel" class="form-control form-control-sm" name="companies[{{ $idx }}][phones][]" placeholder="Company phone" value="{{ $cpValue }}">
                                                    </div>
                                                    <div class="col-1 text-end">
                                                        <button type="button" class="btn btn-sm text-danger remove-row-btn p-0"><i class="fi fi-rr-trash"></i></button>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <p class="text-muted small mb-0 mt-1">You can add multiple companies.</p>
                </div>
            </div>
            @endif

        </div>

        {{-- Right Column --}}
        <div class="col-lg-4">

            {{-- Summary card --}}
            <div class="card overflow-hidden mb-3 border-0" style="background: linear-gradient(135deg, #f0f0ff 0%, #e8e8ff 100%);">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-3">
                        <div class="avatar avatar-md rounded-circle d-flex align-items-center justify-content-center me-3"
                            style="background: var(--bs-primary); color: #fff; font-size: 20px; font-weight: 700; width: 48px; height: 48px;"
                            id="avatarPreview">{{ substr($contact->name, 0, 1) }}</div>
                        <div>
                            <div class="fw-semibold text-dark" id="namePreview">{{ $contact->name }}</div>
                            <small class="text-muted" id="positionPreview">{{ $contact->position ?? 'Position not set' }}</small>
                        </div>
                    </div>
                    <ul class="list-unstyled mb-0 small text-muted">
                        <li class="mb-1"><i class="fi fi-rr-envelope me-2"></i><span id="emailPreview">{{ $contact->emails->first()->email ?? 'No email added' }}</span></li>
                        <li class="mb-1"><i class="fi fi-rr-phone-call me-2"></i><span id="phonePreview">{{ $contact->phones->first()->phone ?? 'No phone added' }}</span></li>
                        <li class="mb-1" id="panPreviewRow" style="{{ $contact->pan_no ? '' : 'display:none;' }}"><i class="fi fi-rr-id-badge me-2"></i>PAN: <span id="panPreview">{{ $contact->pan_no }}</span></li>
                        <li class="mb-1" id="adhaarPreviewRow" style="{{ $contact->adhaar_no ? '' : 'display:none;' }}"><i class="fi fi-rr-fingerprint me-2"></i>Adhaar: <span id="adhaarPreview">{{ $contact->adhaar_no }}</span></li>
                        <li class="mb-1" id="sourcePreviewRow" style="{{ $contact->source_id ? '' : 'display:none;' }}"><i class="fi fi-rr-stats me-2"></i>Source: <span id="sourcePreview">{{ $contact->source->name ?? '' }}</span></li>
                        <li id="typePreviewRow" style="{{ $contact->contact_type_id ? '' : 'display:none;' }}"><i class="fi fi-rr-user me-2"></i>Type: <span id="typePreview">{{ $contact->contactType->name ?? '' }}</span></li>
                    </ul>
                </div>
            </div>

            @if(!in_array('lead_info', $hiddenFields ?? []))
            {{-- Lead Information Card --}}
            <div class="card overflow-hidden mb-3">
                <div class="card-header border-0 pb-0">
                    <h6 class="card-title mb-0"><i class="fi fi-rr-filter me-2 text-primary"></i>Lead Information <span class="text-muted fw-normal small">(optional)</span></h6>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="lead_title" class="form-label fw-semibold small">Lead Title</label>
                            <input type="text" class="form-control form-control-sm" id="lead_title" name="lead_title" placeholder="e.g. Lead 001" value="{{ old('lead_title', $lead->title ?? '') }}">
                        </div>
                        <div class="col-12">
                            <label for="lead_assigned_to" class="form-label fw-semibold small">Responsible User</label>
                            <select class="form-select form-select-sm" id="lead_assigned_to" name="lead_assigned_to">
                                <option value="">Select User</option>
                                @foreach($users as $user)
                                    <option value="{{ $user->id }}" {{ old('lead_assigned_to', $lead->assigned_to ?? '') == $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="lead_pipeline_id" class="form-label fw-semibold small">Pipeline</label>
                            <select class="form-select form-select-sm" id="lead_pipeline_id" name="lead_pipeline_id" {{ auth()->user()->hasRole('Admin') ? '' : 'disabled' }}>
                                <option value="">Select Pipeline</option>
                                @foreach($pipelines as $pipeline)
                                    <option value="{{ $pipeline->id }}" {{ old('lead_pipeline_id', $lead->pipeline_id ?? '') == $pipeline->id ? 'selected' : '' }}>{{ $pipeline->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="lead_stage_id" class="form-label fw-semibold small">Pipeline Stage</label>
                            <select class="form-select form-select-sm" id="lead_stage_id" name="lead_stage_id" {{ ($lead && $lead->pipeline_id) ? '' : 'disabled' }}>
                                <option value="">Select Stage</option>
                                @if($lead && $lead->pipeline_id)
                                    @foreach($pipelines->firstWhere('id', old('lead_pipeline_id', $lead->pipeline_id))?->stages ?? [] as $stage)
                                        <option value="{{ $stage->id }}" {{ old('lead_stage_id', $lead->stage_id ?? '') == $stage->id ? 'selected' : '' }}>{{ $stage->name }}</option>
                                    @endforeach
                                @elseif(old('lead_pipeline_id'))
                                    @foreach($pipelines->firstWhere('id', old('lead_pipeline_id'))?->stages ?? [] as $stage)
                                        <option value="{{ $stage->id }}" {{ old('lead_stage_id') == $stage->id ? 'selected' : '' }}>{{ $stage->name }}</option>
                                    @endforeach
                                @endif
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            {{-- Actions --}}
            <div class="d-flex gap-2">
                <a href="{{ route('admin.contact.index') }}" class="btn btn-light flex-fill waves-effect">Cancel</a>
                <button type="submit" class="btn btn-primary flex-fill waves-effect waves-light">
                    <i class="fi fi-rr-check me-1"></i> Update Contact
                </button>
            </div>

        </div>
    </div>
</form>

@push('css')
<style>
    .select2-container--default .select2-selection--single {
        height: calc(1.5em + 0.75rem + 2px);
        border: 1px solid var(--bs-border-color);
        border-radius: 0.375rem;
        background-color: var(--bs-body-bg);
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: calc(1.5em + 0.75rem);
        color: var(--bs-body-color);
        font-size: 0.8125rem;
        padding-left: 0.75rem;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: calc(1.5em + 0.75rem);
    }
    .select2-container--default .select2-results__option--highlighted[aria-selected] {
        background-color: var(--bs-primary);
    }
    .select2-dropdown {
        border-color: var(--bs-border-color);
        background-color: var(--bs-body-bg);
        color: var(--bs-body-color);
        font-size: 0.8125rem;
    }
    .select2-search--dropdown .select2-search__field {
        background-color: var(--bs-body-bg);
        color: var(--bs-body-color);
        border-color: var(--bs-border-color);
    }
    .card {
        height: auto !important;
        margin-bottom: 1rem !important;
    }
    .email-row .remove-email-btn,
    .phone-row .remove-phone-btn,
    .company-row .remove-company-btn {
        transition: opacity 0.15s;
    }
    .phone-duplicate-warning {
        opacity: 0;
        max-height: 0;
        padding-top: 0 !important;
        padding-bottom: 0 !important;
        margin-top: 0 !important;
        margin-bottom: 0 !important;
        overflow: hidden;
        border-width: 0 !important;
        transition: opacity 0.25s ease, max-height 0.25s ease,
                    padding 0.25s ease, margin 0.25s ease, border-width 0.25s ease;
    }
    .phone-duplicate-warning.show {
        opacity: 1;
        max-height: 200px;
        padding-top: 0.25rem !important;
        padding-bottom: 0.25rem !important;
        margin-bottom: 0.5rem !important;
        border-width: 1px !important;
    }
    /* Compact form controls */
    .form-control-sm {
        padding: 0.375rem 0.75rem;
        font-size: 0.8125rem;
        min-height: unset;
    }
    .form-select-sm {
        padding-top: 0.375rem;
        padding-bottom: 0.375rem;
        padding-left: 0.75rem;
        font-size: 0.8125rem;
    }
    .card-body {
        padding: 1rem;
    }
    .card-header {
        padding: 1rem 1rem 0;
    }
    .company-row {
        border: 1px solid var(--bs-border-color);
        border-radius: 0.5rem;
        padding: 1rem;
        background-color: var(--bs-secondary-bg);
    }
    .btn-xs {
        padding: 0.15rem 0.4rem;
        font-size: 0.75rem;
    }
</style>
@endpush

@push('scripts')
<script>
var LOCATION_ROUTES = {
    countries: '{{ route('admin.location.countries') }}',
    states:    '{{ route('admin.location.states') }}',
    cities:    '{{ route('admin.location.cities') }}'
};
var PHONE_CHECK_URL = '{{ route('admin.contact.check_phone') }}';
var PHONE_CHECK_EXCLUDE_ID = {{ (int) $contact->id }};
var INDIA_COUNTRY_ID  = 101;
var EDIT_COUNTRY_NAME = '{{ old('country', $contact->country ?? 'India') }}';
var EDIT_STATE_NAME   = '{{ old('state', $contact->state ?? '') }}';
var EDIT_CITY_NAME    = '{{ old('city', $contact->city ?? '') }}';

$(document).ready(function () {
    var $country = $('#country_select');
    var $state   = $('#state_select');
    var $city    = $('#city');

    $country.select2({ placeholder: 'Select Country', allowClear: true, width: '100%' });
    $state.select2({ placeholder: 'Select State', allowClear: true, width: '100%' });
    $('#branding_ids').select2({ placeholder: 'Select Branding', allowClear: true, width: '100%' });

    $city.select2({
        placeholder: 'Select City',
        allowClear: true,
        width: '100%',
        ajax: {
            url: LOCATION_ROUTES.cities,
            dataType: 'json',
            delay: 300,
            data: function (params) {
                return { state_id: $state.val(), q: params.term || '' };
            },
            processResults: function (data) {
                return { results: data.map(function (c) { return { id: c.name, text: c.name }; }) };
            },
            cache: false
        },
        minimumInputLength: 0
    });

    if (EDIT_CITY_NAME) {
        var opt = new Option(EDIT_CITY_NAME, EDIT_CITY_NAME, true, true);
        $city.append(opt).trigger('change');
    }

    var countriesCache = null;

    function getCountries(callback) {
        if (countriesCache) { callback(countriesCache); return; }
        $.getJSON(LOCATION_ROUTES.countries, function (data) { countriesCache = data; callback(data); });
    }

    function loadCountries(selectedName) {
        getCountries(function (data) {
            $country.empty().append('<option value="">Select Country</option>');
            var defaultId = null;
            data.forEach(function (c) {
                var opt = new Option(c.name, c.id, false, false);
                $country.append(opt);
                if (c.id === INDIA_COUNTRY_ID && !selectedName) defaultId = c.id;
            });
            var toSelect = defaultId;
            if (selectedName) {
                var found = data.find(function (c) { return c.name === selectedName; });
                if (found) toSelect = found.id;
            }
            if (toSelect) { $country.val(toSelect).trigger('change'); }
        });
    }

    function loadStates(countryId, selectedStateName) {
        $.getJSON(LOCATION_ROUTES.states, { country_id: countryId }, function (data) {
            $state.empty().append('<option value="">Select State</option>');
            data.forEach(function (s) {
                var opt = new Option(s.name, s.id, false, false);
                $state.append(opt);
            });
            if (selectedStateName) {
                var found = data.find(function (s) { return s.name === selectedStateName; });
                if (found) { $state.val(found.id).trigger('change'); }
            } else {
                $state.trigger('change');
            }
        });
    }

    $country.on('change', function () {
        var countryId   = $(this).val();
        var countryName = $(this).find('option:selected').text();
        $('#country_name').val(countryName !== 'Select Country' ? countryName : '');
        $state.empty().append('<option value="">Select State</option>').trigger('change');
        $('#state_name').val('');
        if (countryId) { loadStates(countryId, null); }
    });

    $state.on('change', function () {
        var stateName = $(this).find('option:selected').text();
        $('#state_name').val(stateName !== 'Select State' ? stateName : '');
    });

    loadCountries(EDIT_COUNTRY_NAME || null);
    if (EDIT_COUNTRY_NAME && EDIT_STATE_NAME) {
        $country.one('change', function () {
            var countryId = $(this).val();
            if (countryId) { loadStates(countryId, EDIT_STATE_NAME); }
        });
    }

    let companyCount = {{ count($companies) }};
    const hiddenFields = @json($hiddenFields ?? []);

    function updateRemoveButtons(container, selector) {
        var rows = container.find(selector);
        rows.each(function (i) {
            $(this).find('[class*="remove-"]').toggle(rows.length > 1);
        });
    }

    function updatePreview() {
        var name = $('#name').val() || '{{ $contact->name }}';
        var email = $('input[name="emails[]"]').first().val() || '{{ $contact->emails->first()->email ?? "No email added" }}';
        var phone = $('input[name="phones[]"]').first().val() || '{{ $contact->phones->first()->phone ?? "No phone added" }}';
        var pan = $('#pan_no').val();
        var adhaar = $('#adhaar_no').val();
        var source = $('#source_id option:selected').text();
        var type = $('#contact_type_id option:selected').text();
        var transport = $('#transport_id option:selected').text();

        $('#namePreview').text(name);
        $('#positionPreview').hide();
        $('#emailPreview').text(email);
        $('#phonePreview').text(phone);
        $('#avatarPreview').text(name.charAt(0).toUpperCase());

        if (pan) {
            $('#panPreview').text(pan);
            $('#panPreviewRow').show();
        } else {
            $('#panPreviewRow').hide();
        }

        if (adhaar) {
            $('#adhaarPreview').text(adhaar);
            $('#adhaarPreviewRow').show();
        } else {
            $('#adhaarPreviewRow').hide();
        }

        if ($('#source_id').val()) {
            $('#sourcePreview').text(source);
            $('#sourcePreviewRow').show();
        } else {
            $('#sourcePreviewRow').hide();
        }

        if ($('#contact_type_id').val()) {
            $('#typePreview').text(type);
            $('#typePreviewRow').show();
        } else {
            $('#typePreviewRow').hide();
        }

        if ($('#transport_id').val()) {
            if ($('#transportPreview').length == 0) {
                $('#typePreviewRow').after(`<li id="transportPreviewRow"><i class="fi fi-rr-bus me-2"></i>Transport: <span id="transportPreview"></span></li>`);
            }
            $('#transportPreview').text(transport);
            $('#transportPreviewRow').show();
        } else {
            $('#transportPreviewRow').hide();
        }
    }

    $('#name, #pan_no, #adhaar_no, #source_id, #contact_type_id, #transport_id').on('input change', updatePreview);
    $(document).on('input', 'input[name="emails[]"], input[name="phones[]"]', updatePreview);

    $('#addEmailBtn').on('click', function () {
        var newRow = $('<div class="email-row row g-2 align-items-center mb-2">' +
            '<div class="col-md-4">' +
                '<select class="form-select form-select-sm" name="email_type[]">' +
                    '<option value="Work">Work</option>' +
                    '<option value="Personal">Personal</option>' +
                    '<option value="Other">Other</option>' +
                '</select>' +
            '</div>' +
            '<div class="col-md-7">' +
                '<input type="email" class="form-control form-control-sm" name="emails[]" placeholder="Enter email address">' +
            '</div>' +
            '<div class="col-md-1 text-end">' +
                '<button type="button" class="btn btn-sm btn-white btn-shadow btn-icon text-danger remove-email-btn waves-effect" title="Remove">' +
                    '<i class="fi fi-rr-trash"></i>' +
                '</button>' +
            '</div>' +
        '</div>');
        $('#emailContainer').append(newRow);
        updateRemoveButtons($('#emailContainer'), '.email-row');
        newRow.find('input').focus();
    });

    $(document).on('click', '.remove-email-btn', function () {
        $(this).closest('.email-row').remove();
        updateRemoveButtons($('#emailContainer'), '.email-row');
        updatePreview();
    });

    $('#addPhoneBtn').on('click', function () {
        var newRow = $('<div class="phone-row row g-2 align-items-center mb-2">' +
            '<div class="col-md-4">' +
                '<select class="form-select form-select-sm" name="phone_type[]">' +
                    '<option value="Mobile">Mobile</option>' +
                    '<option value="Work">Work</option>' +
                    '<option value="Home">Home</option>' +
                    '<option value="Other">Other</option>' +
                '</select>' +
            '</div>' +
            '<div class="col-md-7">' +
                '<input type="tel" class="form-control form-control-sm" name="phones[]" placeholder="Enter phone number">' +
            '</div>' +
            '<div class="col-md-1 text-end">' +
                '<button type="button" class="btn btn-sm btn-white btn-shadow btn-icon text-danger remove-phone-btn waves-effect" title="Remove">' +
                    '<i class="fi fi-rr-trash"></i>' +
                '</button>' +
            '</div>' +
        '</div>');
        $('#phoneContainer').append(newRow);
        updateRemoveButtons($('#phoneContainer'), '.phone-row');
        newRow.find('input').focus();
    });

    $(document).on('click', '.remove-phone-btn', function () {
        $(this).closest('.phone-row').remove();
        updateRemoveButtons($('#phoneContainer'), '.phone-row');
        updatePreview();
    });

    var phoneCheckTimers = {};
    var phoneCheckXhrs = {};
    var phoneCheckCounter = 0;

    function escapeHtml(str) {
        return $('<div>').text(str == null ? '' : String(str)).html();
    }

    function ensurePhoneWarning($input) {
        var $warn = $input.data('phoneWarningEl');
        if (!$warn || $warn.length === 0 || !$.contains(document, $warn[0])) {
            $warn = $('<div class="phone-duplicate-warning alert alert-warning px-2 small w-100"></div>');
            $input.closest('.phone-row').before($warn);
            $input.data('phoneWarningEl', $warn);
        }
        return $warn;
    }

    function hidePhoneWarning($warn) {
        $warn.removeClass('show');
    }

    function showPhoneWarning($warn, html) {
        $warn.html(html);
        $warn[0].offsetHeight;
        $warn.addClass('show');
    }

    $(document).on('input', 'input[name="phones[]"]', function () {
        var $input = $(this);
        var digits = ($input.val() || '').replace(/\D+/g, '');
        var $warn = ensurePhoneWarning($input);

        var key = $input.data('phoneCheckKey');
        if (!key) {
            key = ++phoneCheckCounter;
            $input.data('phoneCheckKey', key);
        }

        if (phoneCheckTimers[key]) {
            clearTimeout(phoneCheckTimers[key]);
        }
        if (phoneCheckXhrs[key]) {
            phoneCheckXhrs[key].abort();
            phoneCheckXhrs[key] = null;
        }

        if (digits.length < 8) {
            hidePhoneWarning($warn);
            return;
        }

        phoneCheckTimers[key] = setTimeout(function () {
            phoneCheckXhrs[key] = $.ajax({
                url: PHONE_CHECK_URL,
                method: 'GET',
                dataType: 'json',
                data: { phone: digits, exclude_id: PHONE_CHECK_EXCLUDE_ID }
            }).done(function (res) {
                if (res && res.duplicates && res.duplicates.length > 0) {
                    var parts = res.duplicates.map(function (d) {
                        return '<strong>' + escapeHtml(d.name) + '</strong> (' + escapeHtml(d.phone) + ')';
                    });
                    showPhoneWarning($warn, '<i class="fi fi-rr-triangle-warning me-1"></i> This phone number is already used by: ' + parts.join(', '));
                } else {
                    hidePhoneWarning($warn);
                }
            }).fail(function (xhr, status) {
                if (status !== 'abort') {
                    hidePhoneWarning($warn);
                }
            });
        }, 350);
    });

    $(document).on('click', '.remove-phone-btn', function () {
        var $row = $(this).closest('.phone-row');
        var $input = $row.find('input[name="phones[]"]');
        var $warn = $input.data('phoneWarningEl');
        if ($warn) { $warn.remove(); }
        $row.prev('.phone-duplicate-warning').remove();
    });

    function addCompanyRow() {
        const id = companyCount++;
        let html = `
            <div class="company-row mb-3" data-id="${id}">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0">Company Details</h6>
                    <button type="button" class="btn btn-sm btn-link text-danger remove-company-btn p-0 waves-effect">
                        <i class="fi fi-rr-trash me-1"></i> Remove
                    </button>
                </div>
                <div class="row g-3">`;

        if (!hiddenFields.includes('company_name')) {
            html += `
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Company Name</label>
                        <input type="text" class="form-control form-control-sm" name="companies[${id}][name]" placeholder="Enter company name">
                    </div>`;
        }

        if (!hiddenFields.includes('company_address')) {
            html += `
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Address</label>
                        <textarea class="form-control form-control-sm" name="companies[${id}][address]" placeholder="Enter address" rows="2"></textarea>
                    </div>`;
        }

        if (!hiddenFields.includes('company_city')) {
            html += `
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">City</label>
                        <input type="text" class="form-control form-control-sm" name="companies[${id}][city]" placeholder="Enter city">
                    </div>`;
        }

        if (!hiddenFields.includes('company_state')) {
            html += `
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">State</label>
                        <input type="text" class="form-control form-control-sm" name="companies[${id}][state]" placeholder="Enter state">
                    </div>`;
        }

        if (!hiddenFields.includes('company_country')) {
            html += `
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Country</label>
                        <input type="text" class="form-control form-control-sm" name="companies[${id}][country]" placeholder="Enter country" value="India">
                    </div>`;
        }

        if (!hiddenFields.includes('company_zip')) {
            html += `
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Zip Code</label>
                        <input type="text" class="form-control form-control-sm" name="companies[${id}][zip_code]" placeholder="Enter zip code">
                    </div>`;
        }

        if (!hiddenFields.includes('company_gst')) {
            html += `
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">GST NO</label>
                        <input type="text" class="form-control form-control-sm" name="companies[${id}][gst_no]" placeholder="Enter GST number">
                    </div>`;
        }

        if (!hiddenFields.includes('company_website')) {
            html += `
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Website</label>
                        <input type="url" class="form-control form-control-sm" name="companies[${id}][website]" placeholder="https://">
                    </div>`;
        }

        if (!hiddenFields.includes('company_position')) {
            html += `
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Position</label>
                        <input type="text" class="form-control form-control-sm" name="companies[${id}][position]" placeholder="Job position">
                    </div>`;
        }

        if (!hiddenFields.includes('company_emails')) {
            html += `
                    <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-semibold small mb-0">Company Emails</label>
                            <button type="button" class="btn btn-xs btn-outline-primary add-company-email-btn" data-id="${id}">Add Email</button>
                        </div>
                        <div class="company-email-container">
                            <div class="row g-2 mb-2">
                                <div class="col-4">
                                    <select class="form-select form-select-sm" name="companies[${id}][email_types][]">
                                        <option value="Work">Work</option>
                                        <option value="Personal">Personal</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                                <div class="col-8">
                                    <input type="email" class="form-control form-control-sm" name="companies[${id}][emails][]" placeholder="Company email">
                                </div>
                            </div>
                        </div>
                    </div>`;
        }

        if (!hiddenFields.includes('company_phones')) {
            html += `
                    <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-semibold small mb-0">Company Phones</label>
                            <button type="button" class="btn btn-xs btn-outline-primary add-company-phone-btn" data-id="${id}">Add Phone</button>
                        </div>
                        <div class="company-phone-container">
                            <div class="row g-2 mb-2">
                                <div class="col-4">
                                    <select class="form-select form-select-sm" name="companies[${id}][phone_types][]">
                                        <option value="Work">Work</option>
                                        <option value="Mobile">Mobile</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                                <div class="col-8">
                                    <input type="tel" class="form-control form-control-sm" name="companies[${id}][phones][]" placeholder="Company phone">
                                </div>
                            </div>
                        </div>
                    </div>`;
        }

        html += `
                </div>
            </div>`;
        $('#companyContainer').append(html);
    }

    $('#addCompanyBtn').on('click', addCompanyRow);

    $(document).on('click', '.remove-company-btn', function() {
        $(this).closest('.company-row').remove();
    });

    $(document).on('click', '.add-company-email-btn', function() {
        const id = $(this).data('id');
        const html = `
            <div class="row g-2 mb-2">
                <div class="col-4">
                    <select class="form-select form-select-sm" name="companies[${id}][email_types][]">
                        <option value="Work">Work</option>
                        <option value="Personal">Personal</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="col-7">
                    <input type="email" class="form-control form-control-sm" name="companies[${id}][emails][]" placeholder="Company email">
                </div>
                <div class="col-1 text-end">
                    <button type="button" class="btn btn-sm text-danger remove-row-btn p-0"><i class="fi fi-rr-trash"></i></button>
                </div>
            </div>`;
        $(this).closest('.col-12').find('.company-email-container').append(html);
    });

    $(document).on('click', '.add-company-phone-btn', function() {
        const id = $(this).data('id');
        const html = `
            <div class="row g-2 mb-2">
                <div class="col-4">
                    <select class="form-select form-select-sm" name="companies[${id}][phone_types][]">
                        <option value="Work">Work</option>
                        <option value="Mobile">Mobile</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="col-7">
                    <input type="tel" class="form-control form-control-sm" name="companies[${id}][phones][]" placeholder="Company phone">
                </div>
                <div class="col-1 text-end">
                    <button type="button" class="btn btn-sm text-danger remove-row-btn p-0"><i class="fi fi-rr-trash"></i></button>
                </div>
            </div>`;
        $(this).closest('.col-12').find('.company-phone-container').append(html);
    });

    $(document).on('click', '.remove-row-btn', function() {
        $(this).closest('.row').remove();
    });

    updatePreview();

    $('#saveSourceBtn').on('click', function() {
        const name = $('#newSourceName').val().trim();
        if (!name) {
            $('#sourceNameError').text('Source name is required.').show();
            return;
        }
        $('#sourceNameError').hide();
        $(this).prop('disabled', true).text('Saving...');

        $.ajax({
            url: '{{ route('admin.sources.store_ajax') }}',
            method: 'POST',
            data: { name: name, _token: '{{ csrf_token() }}' },
            success: function(res) {
                if (res.success) {
                    $('#source_id').append(`<option value="${res.source.id}" selected>${res.source.name}</option>`);
                    $('#newSourceName').val('');
                    $('#addSourceModal').modal('hide');
                }
            },
            error: function(xhr) {
                const errors = xhr.responseJSON && xhr.responseJSON.errors;
                if (errors && errors.name) {
                    $('#sourceNameError').text(errors.name[0]).show();
                } else {
                    $('#sourceNameError').text('An error occurred. Please try again.').show();
                }
            },
            complete: function() {
                $('#saveSourceBtn').prop('disabled', false).text('Save Source');
            }
        });
    });

    $('#addSourceModal').on('hidden.bs.modal', function() {
        $('#newSourceName').val('');
        $('#sourceNameError').hide();
    });

    // Add Contact Type Ajax
    $('#saveContactTypeBtn').on('click', function () {
        var name = $('#newContactTypeName').val();
        if (!name) return;

        $('#contactTypeNameError').hide();
        $(this).prop('disabled', true).text('Saving...');

        $.ajax({
            url: '{{ route('admin.contact-types.store_ajax') }}',
            method: 'POST',
            data: { name: name, _token: '{{ csrf_token() }}' },
            success: function(res) {
                if (res.success) {
                    $('#contact_type_id').append(`<option value="${res.contact_type.id}" selected>${res.contact_type.name}</option>`);
                    $('#newContactTypeName').val('');
                    $('#addContactTypeModal').modal('hide');
                }
            },
            error: function(xhr) {
                const errors = xhr.responseJSON && xhr.responseJSON.errors;
                if (errors && errors.name) {
                    $('#contactTypeNameError').text(errors.name[0]).show();
                } else {
                    $('#contactTypeNameError').text('An error occurred. Please try again.').show();
                }
            },
            complete: function() {
                $('#saveContactTypeBtn').prop('disabled', false).text('Save Type');
            }
        });
    });

    $('#addContactTypeModal').on('hidden.bs.modal', function() {
        $('#newContactTypeName').val('');
        $('#contactTypeNameError').hide();
    });

    // Add Transport Ajax
    $('#saveTransportBtn').on('click', function () {
        var name = $('#newTransportName').val().trim();
        if (!name) {
            $('#transportNameError').text('Transport name is required.').show();
            return;
        }

        $('#transportNameError').hide();
        $(this).prop('disabled', true).text('Saving...');

        $.ajax({
            url: '{{ route('admin.transports.store_ajax') }}',
            method: 'POST',
            data: { name: name, _token: '{{ csrf_token() }}' },
            success: function(res) {
                if (res.success) {
                    $('#transport_id').append(`<option value="${res.transport.id}" selected>${res.transport.name}</option>`);
                    $('#newTransportName').val('');
                    $('#addTransportModal').modal('hide');
                    updatePreview();
                }
            },
            error: function(xhr) {
                const errors = xhr.responseJSON && xhr.responseJSON.errors;
                if (errors && errors.name) {
                    $('#transportNameError').text(errors.name[0]).show();
                } else {
                    $('#transportNameError').text('An error occurred. Please try again.').show();
                }
            },
            complete: function() {
                $('#saveTransportBtn').prop('disabled', false).text('Save Transport');
            }
        });
    });

    $('#addTransportModal').on('hidden.bs.modal', function() {
        $('#newTransportName').val('');
        $('#transportNameError').hide();
    });

    // Add Branding Ajax
    $('#saveBrandingBtn').on('click', function () {
        var name = $('#newBrandingName').val().trim();
        if (!name) {
            $('#brandingNameError').text('Branding name is required.').show();
            return;
        }

        $('#brandingNameError').hide();
        $(this).prop('disabled', true).text('Saving...');

        $.ajax({
            url: '{{ route('admin.brandings.store_ajax') }}',
            method: 'POST',
            data: { name: name, _token: '{{ csrf_token() }}' },
            success: function(res) {
                if (res.success) {
                    var newOption = new Option(res.branding.name, res.branding.id, true, true);
                    $('#branding_ids').append(newOption).trigger('change');
                    $('#newBrandingName').val('');
                    $('#addBrandingModal').modal('hide');
                    updatePreview();
                }
            },
            error: function(xhr) {
                const errors = xhr.responseJSON && xhr.responseJSON.errors;
                if (errors && errors.name) {
                    $('#brandingNameError').text(errors.name[0]).show();
                } else {
                    $('#brandingNameError').text('An error occurred. Please try again.').show();
                }
            },
            complete: function() {
                $('#saveBrandingBtn').prop('disabled', false).text('Save Branding');
            }
        });
    });

    $('#addBrandingModal').on('hidden.bs.modal', function() {
        $('#newBrandingName').val('');
        $('#brandingNameError').hide();
    });
});
</script>

<div class="modal fade" id="addSourceModal" tabindex="-1" aria-labelledby="addSourceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="addSourceModalLabel">Add New Source</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="newSourceName" class="form-label fw-semibold">Source Name</label>
                <input type="text" class="form-control form-control-sm" id="newSourceName" placeholder="e.g. Website, Referral">
                <div class="text-danger small mt-1" id="sourceNameError" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="saveSourceBtn">Save Source</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="addContactTypeModal" tabindex="-1" aria-labelledby="addContactTypeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="addContactTypeModalLabel">Add New Contact Type</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="newContactTypeName" class="form-label fw-semibold">Type Name</label>
                <input type="text" class="form-control form-control-sm" id="newContactTypeName" placeholder="e.g. Existing Customer, Hot Lead">
                <div class="text-danger small mt-1" id="contactTypeNameError" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="saveContactTypeBtn">Save Type</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="addTransportModal" tabindex="-1" aria-labelledby="addTransportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="addTransportModalLabel">Add New Transport</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="newTransportName" class="form-label fw-semibold">Transport Name</label>
                <input type="text" class="form-control form-control-sm" id="newTransportName" placeholder="e.g. VRL, TCI">
                <div class="text-danger small mt-1" id="transportNameError" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="saveTransportBtn">Save Transport</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="addBrandingModal" tabindex="-1" aria-labelledby="addBrandingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="addBrandingModalLabel">Add New Branding</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="newBrandingName" class="form-label fw-semibold">Branding Name</label>
                <input type="text" class="form-control form-control-sm" id="newBrandingName" placeholder="e.g. Logo, Banner">
                <div class="text-danger small mt-1" id="brandingNameError" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="saveBrandingBtn">Save Branding</button>
            </div>
        </div>
    </div>
</div>
    <script>
    (function () {
        var contactId = {{ $contact->id }};
        var notesLoaded = false;

        function escHtml(str) {
            return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }

        function renderNotes(notes) {
            var container = document.getElementById('editContactNotesList');
            if (!notes || notes.length === 0) {
                container.innerHTML = '<p class="text-muted small text-center py-2 mb-0">No notes yet.</p>';
                return;
            }
            var html = '';
            notes.forEach(function(note) {
                html += '<div class="border rounded p-2 mb-2 bg-light" id="ecNote-' + note.id + '">' +
                    '<div class="d-flex justify-content-between align-items-center mb-1">' +
                    '<small class="text-muted">' + escHtml(note.created_at) + '</small>' +
                    '<span class="text-primary small fw-semibold" style="cursor:pointer;" onclick="ecStartEdit(' + note.id + ')">Edit</span>' +
                    '</div>' +
                    '<div id="ecNoteDisplay-' + note.id + '" class="small" style="white-space:pre-wrap;word-break:break-word;">' + escHtml(note.note) + '</div>' +
                    '<div id="ecNoteEditArea-' + note.id + '" style="display:none;">' +
                    '<textarea class="form-control form-control-sm mt-1" id="ecNoteTA-' + note.id + '" rows="2">' + escHtml(note.note) + '</textarea>' +
                    '<div class="d-flex justify-content-end gap-2 mt-1">' +
                    '<button type="button" class="btn btn-sm btn-light" onclick="ecCancelEdit(' + note.id + ')">Cancel</button>' +
                    '<button type="button" class="btn btn-sm btn-primary" id="ecNoteSaveBtn-' + note.id + '" onclick="ecSaveEdit(' + note.id + ')">Save</button>' +
                    '</div></div></div>';
            });
            container.innerHTML = html;
        }

        function loadNotes() {
            var container = document.getElementById('editContactNotesList');
            container.innerHTML = '<div class="text-center py-3"><span class="spinner-border spinner-border-sm text-secondary"></span></div>';
            $.ajax({
                url: '/contacts/' + contactId + '/notes',
                type: 'GET',
                success: function(res) {
                    if (res.success) renderNotes(res.notes);
                },
                error: function() {
                    container.innerHTML = '<p class="text-danger small text-center py-2 mb-0">Error loading notes.</p>';
                }
            });
        }

        window.ecStartEdit = function(id) {
            document.getElementById('ecNoteDisplay-' + id).style.display = 'none';
            document.getElementById('ecNoteEditArea-' + id).style.display = 'block';
        };
        window.ecCancelEdit = function(id) {
            document.getElementById('ecNoteDisplay-' + id).style.display = 'block';
            document.getElementById('ecNoteEditArea-' + id).style.display = 'none';
        };
        window.ecSaveEdit = function(id) {
            var content = document.getElementById('ecNoteTA-' + id).value.trim();
            var btn = document.getElementById('ecNoteSaveBtn-' + id);
            if (!content) return;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            $.ajax({
                url: '/contacts/' + contactId + '/notes/' + id,
                type: 'PUT',
                data: { note: content, _token: '{{ csrf_token() }}' },
                success: function(res) { if (res.success) loadNotes(); },
                error: function() {
                    btn.disabled = false;
                    btn.textContent = 'Save';
                    alert('Error saving note');
                }
            });
        };

        $(document).on('shown.bs.collapse', '#contactNotesSection', function() {
            if (!notesLoaded) { notesLoaded = true; loadNotes(); }
        });

        const pipelineStages = @json($pipelines->mapWithKeys(fn($p) => [$p->id => $p->stages->map(fn($s) => ['id' => $s->id, 'name' => $s->name])]));

        $('#lead_pipeline_id').on('change', function () {
            const pid = $(this).val();
            const $stageSelect = $('#lead_stage_id');
            $stageSelect.empty().append('<option value="">Select Stage</option>');
            if (pid && pipelineStages[pid]) {
                pipelineStages[pid].forEach(function (stage) {
                    $stageSelect.append(`<option value="${stage.id}">${stage.name}</option>`);
                });
                $stageSelect.prop('disabled', false);
            } else {
                $stageSelect.prop('disabled', true);
            }
        });

        $('#editContactNoteAddBtn').on('click', function() {
            var content = $('#editContactNoteInput').val().trim();
            if (!content) { $('#editContactNoteInput').focus(); return; }
            var btn = $(this);
            btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');
            $.ajax({
                url: '/contacts/' + contactId + '/notes',
                type: 'POST',
                data: { note: content, _token: '{{ csrf_token() }}' },
                success: function(res) {
                    if (res.success) {
                        $('#editContactNoteInput').val('');
                        notesLoaded = false;
                        loadNotes();
                        notesLoaded = true;
                    }
                    btn.prop('disabled', false).text('Add Note');
                },
                error: function() {
                    btn.prop('disabled', false).text('Add Note');
                    alert('Error adding note');
                }
            });
        });
    })();
    </script>
@endpush
@endsection
