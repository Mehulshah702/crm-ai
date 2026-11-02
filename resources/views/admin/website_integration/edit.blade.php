@extends('admin.layouts.admin')

@section('content')
    <div class="app-page-head">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.website-integrations.index') }}">Website Integrations</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.website-integrations.show', $integration->id) }}">{{ $integration->name }}</a></li>
                <li class="breadcrumb-item active" aria-current="page">Settings</li>
            </ol>
        </nav>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-9">
            @include('admin.website_integration.partials.flash')

            <form action="{{ route('admin.website-integrations.update', $integration->id) }}" method="POST">
                @csrf @method('PUT')
                <div class="card">
                    <div class="card-header">
                        <h6 class="card-title mb-0">Settings &mdash; {{ $integration->name }}</h6>
                    </div>
                    <div class="card-body">
                        @include('admin.website_integration.partials.form')

                        <div class="alert alert-warning small mt-3 mb-0">
                            Changing the pipeline re-matches every event to the new pipeline&rsquo;s stages, because a
                            stage belongs to one pipeline only. Check the list afterwards.
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-end gap-2">
                        <a href="{{ route('admin.website-integrations.show', $integration->id) }}" class="btn btn-light">Cancel</a>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection
