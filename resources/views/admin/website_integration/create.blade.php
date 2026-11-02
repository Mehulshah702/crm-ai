@extends('admin.layouts.admin')

@section('content')
    <div class="app-page-head">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.website-integrations.index') }}">Website Integrations</a></li>
                <li class="breadcrumb-item active" aria-current="page">Add Website</li>
            </ol>
        </nav>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-9">
            @include('admin.website_integration.partials.flash')

            <form action="{{ route('admin.website-integrations.store') }}" method="POST">
                @csrf
                <div class="card">
                    <div class="card-header">
                        <h6 class="card-title mb-0">New Website</h6>
                    </div>
                    <div class="card-body">
                        @include('admin.website_integration.partials.form', ['integration' => null])
                    </div>
                    <div class="card-footer d-flex justify-content-end gap-2">
                        <a href="{{ route('admin.website-integrations.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fi fi-rr-check me-1"></i> Create &amp; Get Webhook URL
                        </button>
                    </div>
                </div>
            </form>

            <p class="text-muted small mt-3 mb-0">
                Every website event is matched to the stage of your chosen pipeline with the closest name, so the
                next screen is usually ready to hand straight to your developer.
            </p>
        </div>
    </div>
@endsection
