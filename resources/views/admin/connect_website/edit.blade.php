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
                    <a href="{{ route('admin.connect-websites.index') }}">Email Marketing</a>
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
                <h5 class="mb-0">Edit Email Marketing URL</h5>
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

                <form action="{{ route('admin.connect-websites.update', $website->id) }}" method="POST" novalidate>
                    @csrf
                    @method('PUT')
                    <div class="mb-4">
                        <label for="url" class="form-label fw-bold">Email Marketing URL</label>
                        <input type="url" class="form-control @error('url') is-invalid @enderror" id="url" name="url" placeholder="http://127.0.0.1:81/api/templates/?company_id=1" value="{{ old('url', $website->url) }}">
                        <small class="form-text text-muted">Example: <code>http://127.0.0.1:81/api/templates/?company_id=1</code> &mdash; the URL must include <code>?company_id=&lt;number&gt;</code>.</small>
                        @error('url')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="text-end mt-4">
                        <a href="{{ route('admin.connect-websites.index') }}" class="btn btn-light me-2">Cancel</a>
                        <button type="submit" class="btn btn-primary">Update URL</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
