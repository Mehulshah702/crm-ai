@extends('admin.layouts.admin')

@section('content')
    <div class="app-page-head">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.webhooks.index') }}">Webhooks</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.webhooks.show', $endpoint->id) }}">{{ $endpoint->name }}</a></li>
                <li class="breadcrumb-item active" aria-current="page">Edit</li>
            </ol>
        </nav>
    </div>

    @include('admin.webhooks.partials.flash')

    <form method="POST" action="{{ route('admin.webhooks.update', $endpoint->id) }}" class="card">
        @csrf
        @method('PUT')
        <div class="card-header"><h6 class="card-title mb-0">Edit Webhook</h6></div>
        <div class="card-body">
            @include('admin.webhooks.partials.form')
        </div>
        <div class="card-footer text-end">
            <a href="{{ route('admin.webhooks.show', $endpoint->id) }}" class="btn btn-light">Cancel</a>
            <button type="submit" class="btn btn-primary">Save</button>
        </div>
    </form>
@endsection
