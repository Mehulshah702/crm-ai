@extends('admin.layouts.admin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div class="clearfix">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item">
                        <a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">SMS Providers</li>
                </ol>
            </nav>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="row">
        <div class="col-lg-12">
            <div class="card overflow-hidden">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h6 class="card-title mb-0">SMS Provider List</h6>
                    @can('sms.create')
                    <a href="{{ route('admin.sms-provider.create') }}" class="btn btn-primary btn-sm waves-effect waves-light">
                        <i class="fi fi-rr-plus me-1"></i> Add Provider
                    </a>
                    @endcan
                </div>
                <div class="card-body p-0 pb-2">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3" style="width:60px;">Sr. No</th>
                                <th>Provider Name</th>
                                <th>Sender ID</th>
                                <th>Status</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($providers as $provider)
                                <tr>
                                    <td class="ps-3">{{ $loop->iteration }}</td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge rounded-pill"
                                                style="background:rgba(var(--bs-primary-rgb),0.12);color:var(--bs-primary);font-size:0.75rem;font-weight:600;padding:4px 10px;">
                                                {{ $provider->name }}
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        @if ($provider->sender_id)
                                            <span class="fw-semibold">{{ $provider->sender_id }}</span>
                                        @else
                                            <span class="text-muted fst-italic small">Not set</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($provider->is_active)
                                            <span class="badge bg-success-subtle text-success">Active</span>
                                        @else
                                            <span class="badge bg-secondary-subtle text-secondary">Inactive</span>
                                        @endif
                                    </td>
                                    <td class="text-end pe-3">
                                        <div class="d-inline-flex gap-1">
                                            @can('sms.edit')
                                            <a href="{{ route('admin.sms-provider.edit', $provider->id) }}"
                                                class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                                title="Edit Provider">
                                                <i class="fi fi-rr-pencil"></i>
                                            </a>
                                            @endcan
                                            @can('sms.delete')
                                            <form action="{{ route('admin.sms-provider.destroy', $provider->id) }}"
                                                method="POST" class="d-inline delete-form"
                                                data-warning="Delete provider &quot;{{ $provider->name }}&quot;? This cannot be undone.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="btn btn-white btn-sm btn-shadow btn-icon text-danger waves-effect"
                                                    title="Delete Provider">
                                                    <i class="fi fi-rr-trash"></i>
                                                </button>
                                            </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">
                                        No SMS providers configured yet.
                                        @can('sms.create')
                                        <a href="{{ route('admin.sms-provider.create') }}">Add your first provider</a>.
                                        @endcan
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
