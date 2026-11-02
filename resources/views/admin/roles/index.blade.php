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
                    <li class="breadcrumb-item active" aria-current="page">Roles & Permissions</li>
                </ol>
            </nav>
        </div>
        <a href="{{ route('admin.roles.create') }}" class="btn btn-primary waves-effect waves-light">
            <i class="fi fi-rr-plus me-1"></i> Add Role
        </a>
    </div>

    <div class="row">
        <div class="col-lg-12">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="card overflow-hidden">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h6 class="card-title mb-0">Role List</h6>
                </div>
                <div class="card-body p-0 pb-2">
                    <table id="dt_basic" class="table display">
                        <thead class="table-light">
                            <tr>
                                <th class="minw-100px ps-3">ID</th>
                                <th class="minw-200px">Role Name</th>
                                <th class="minw-150px">Permissions</th>
                                <th class="minw-150px">Created At</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($roles as $role)
                                <tr>
                                    <td class="ps-3">{{ $role->id }}</td>
                                    <td>
                                        <div class="d-flex align-items-center mw-175px">
                                            <div class="avatar avatar-xxs rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold"
                                                style="font-size: 10px;">
                                                {{ substr($role->name, 0, 1) }}
                                            </div>
                                            <div class="ms-2 me-auto fw-semibold">{{ $role->name }}</div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="text-primary">{{ $role->permissions->count() }} Permissions</span>
                                    </td>
                                    <td>{{ $role->created_at->format('d M Y') }}</td>
                                    <td>
                                        <div class="d-flex align-items-center justify-content-end gap-2 px-2">
                                            @if(!in_array($role->name, ['Super Admin', 'Admin']))
                                                @can('role.update')
                                                    <a href="{{ route('admin.roles.edit', $role->id) }}"
                                                        class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                                        title="Edit Role">
                                                        <i class="fi fi-rr-pencil"></i>
                                                    </a>
                                                @endcan
                                                @can('role.delete')
                                                    <form action="{{ route('admin.roles.destroy', $role->id) }}" method="POST"
                                                        class="d-inline delete-form">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                            class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger"
                                                            title="Delete Role">
                                                            <i class="fi fi-rr-trash"></i>
                                                        </button>
                                                    </form>
                                                @endcan
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

@push('css')
    <style>
        .dataTable thead th::before,
        .dataTable thead th::after {
            display: none !important;
        }
        table.dataTable thead th {
            background-image: none !important;
        }
    </style>
@endpush

@push('scripts')
    <script>
        $(document).ready(function() {
            if ($('#dt_basic').length) {
                $('#dt_basic').DataTable({
                    searching: true,
                    pageLength: 10,
                    lengthChange: false,
                    info: true,
                    paging: true,
                    language: {
                        search: "",
                        searchPlaceholder: 'Search Roles...',
                        paginate: {
                            previous: "<i class='fi fi-rr-angle-left'></i>",
                            next: "<i class='fi fi-rr-angle-right'></i>",
                        },
                    },
                    columnDefs: [{
                        targets: [4],
                        orderable: false,
                    }]
                });
            }
        });
    </script>
@endpush
@endsection
