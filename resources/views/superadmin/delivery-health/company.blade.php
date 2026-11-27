@extends('superadmin.layouts.superadmin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('superadmin.delivery-health.index') }}">Delivery health</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $company->name }}</li>
            </ol>
        </nav>
    </div>

    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="card h-auto">
        <div class="card-header"><h6 class="card-title mb-0">Bulk gate switches for {{ $company->name }}</h6></div>
        <div class="card-body">
            <p class="small text-muted">A feature runs for this company only when its switch here is on <b>and</b> its global switch in .env is on.</p>
            <form method="POST" action="{{ route('superadmin.delivery-health.update', $company->id) }}">
                @csrf
                @foreach ($switches as $key => $s)
                    @php $global = $globals[explode('.', str_replace('.enabled', '', $key))[0]] ?? true; @endphp
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="switches[{{ str_replace('.', '__', $key) }}]" value="1"
                               id="sw_{{ md5($key) }}" @checked($s['on'])>
                        <label class="form-check-label" for="sw_{{ md5($key) }}">
                            {{ $s['label'] }} <code class="small">{{ $key }}</code>
                            @unless ($global)<span class="badge bg-secondary ms-1">global switch off</span>@endunless
                        </label>
                    </div>
                @endforeach
                <div class="row g-3 mt-1">
                    @foreach ($numbers as $key => $n)
                        <div class="col-md-4">
                            <label class="form-label small">{{ $n['label'] }} <code class="small">{{ $key }}</code></label>
                            <input type="number" min="1" class="form-control form-control-sm" name="numbers[{{ str_replace('.', '__', $key) }}]"
                                   value="{{ $n['value'] }}" placeholder="default">
                        </div>
                    @endforeach
                </div>
                <button class="btn btn-primary mt-3">Save</button>
            </form>
        </div>
    </div>
@endsection
