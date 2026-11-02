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
                    <a href="{{ route('admin.whatsapp-accounts.index') }}">WhatsApp Accounts</a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">Edit</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card overflow-hidden">
            <div class="card-header d-flex align-items-center justify-content-between border-0 pb-0">
                <h5 class="mb-0">Edit WhatsApp Account</h5>
            </div>
            <div class="card-body">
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

                <form action="{{ route('admin.whatsapp-accounts.update', $whatsapp_account->id) }}" method="POST" novalidate>
                    @csrf
                    @method('PUT')

                    <div class="mb-4">
                        <label for="name" class="form-label fw-bold">Account Name</label>
                        <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" placeholder="e.g., Primary WhatsApp, Support Team" value="{{ old('name', $whatsapp_account->name) }}">
                        <small class="form-text text-muted">A friendly name to identify this WhatsApp account.</small>
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label for="auth_key" class="form-label fw-bold">MSG91 Auth Key</label>
                        <input type="password" class="form-control @error('auth_key') is-invalid @enderror" id="auth_key" name="auth_key" placeholder="Leave blank to keep existing key">
                        <small class="form-text text-muted">Your MSG91 WhatsApp authentication key. Leave blank to keep the existing key.</small>
                        @error('auth_key')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label for="integrated_number" class="form-label fw-bold">Integrated WhatsApp Number</label>
                        <input type="text" class="form-control @error('integrated_number') is-invalid @enderror" id="integrated_number" name="integrated_number" placeholder="e.g., 919876543210" value="{{ old('integrated_number', $whatsapp_account->integrated_number) }}">
                        <small class="form-text text-muted">The WhatsApp number integrated with MSG91 (without +).</small>
                        @error('integrated_number')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <div class="form-check form-switch">
                            <input type="checkbox" class="form-check-input" id="is_active" name="is_active" value="1" @if($whatsapp_account->is_active) checked @endif>
                            <label class="form-check-label" for="is_active">
                                <span class="fw-bold">Active</span> - Use this account for WhatsApp automation rules
                            </label>
                        </div>
                    </div>

                    <div class="text-end mt-4">
                        <a href="{{ route('admin.whatsapp-accounts.index') }}" class="btn btn-light me-2">Cancel</a>
                        <button type="submit" class="btn btn-primary">Update Account</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
