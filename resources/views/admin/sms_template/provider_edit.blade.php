@extends('admin.layouts.admin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div class="clearfix">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item">
                        <a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a>
                    </li>
                    <li class="breadcrumb-item">
                        <a href="{{ route('admin.sms-provider.index') }}">SMS Providers</a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">Edit {{ $provider->name }}</li>
                </ol>
            </nav>
        </div>
        <a href="{{ route('admin.sms-provider.index') }}" class="btn btn-light waves-effect">
            <i class="fi fi-rr-arrow-left me-1"></i> Back to Providers
        </a>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header d-flex align-items-center gap-2">
                    <i class="fi fi-rr-signal-alt text-primary"></i>
                    <h6 class="card-title mb-0">Configure {{ $provider->name }}</h6>
                </div>
                <div class="card-body">
                    <form action="{{ route('admin.sms-provider.update', $provider->id) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="mb-4">
                            <label for="name" class="form-label fw-semibold">Provider Name</label>
                            <input type="text" id="name" name="name"
                                class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name', $provider->name) }}"
                                placeholder="e.g. Twilio, MSG91, Plivo">
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-4">
                            <label for="api_secret" class="form-label fw-semibold">API Secret / Auth Token</label>
                            <div class="input-group">
                                <input type="password" id="api_secret" name="api_secret"
                                    class="form-control @error('api_secret') is-invalid @enderror"
                                    value="{{ old('api_secret', $provider->api_secret) }}"
                                    placeholder="Enter API Secret or Auth Token">
                                <button type="button" class="btn btn-outline-secondary toggle-password"
                                    data-target="api_secret">
                                    <i class="fi fi-rr-eye"></i>
                                </button>
                                @error('api_secret')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="sender_id" class="form-label fw-semibold">Sender ID / From Number</label>
                            <input type="text" id="sender_id" name="sender_id"
                                class="form-control @error('sender_id') is-invalid @enderror"
                                value="{{ old('sender_id', $provider->sender_id) }}"
                                placeholder="e.g. +1234567890 or MYAPP">
                            @error('sender_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text text-muted">
                                The phone number or alphanumeric sender ID registered with your provider.
                            </div>
                        </div>

                        <div class="mb-4">
                            <div class="form-check form-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input" type="checkbox" role="switch"
                                    id="is_active" name="is_active" value="1"
                                    {{ old('is_active', $provider->is_active) ? 'checked' : '' }}>
                                <label class="form-check-label fw-semibold" for="is_active">Active</label>
                            </div>
                            <div class="form-text text-muted">
                                Only active providers are available when creating SMS templates.
                            </div>
                        </div>

                        <div class="d-flex gap-2 justify-content-end">
                            <a href="{{ route('admin.sms-provider.index') }}" class="btn btn-light">Cancel</a>
                            <button type="submit" class="btn btn-primary waves-effect waves-light">
                                <i class="fi fi-rr-check me-1"></i> Save Settings
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
