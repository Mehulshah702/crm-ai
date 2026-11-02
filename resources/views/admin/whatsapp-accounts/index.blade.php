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
                    <li class="breadcrumb-item active" aria-current="page">WhatsApp Accounts</li>
                </ol>
            </nav>
        </div>
        <a href="{{ route('admin.whatsapp-accounts.create') }}" class="btn btn-primary waves-effect waves-light">
            <i class="fi fi-rr-plus me-1"></i> Add WhatsApp Account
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
                    <h6 class="card-title mb-0">WhatsApp Accounts</h6>
                </div>
                <div class="card-body p-0 pb-2">
                    <table id="dt_whatsapp" class="table display">
                        <thead class="table-light">
                            <tr>
                                <th class="minw-100px ps-3">#</th>
                                <th class="minw-200px">Account Name</th>
                                <th class="minw-200px">Integrated Number</th>
                                <th class="minw-100px">Status</th>
                                <th class="minw-150px">Created By</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($accounts as $index => $account)
                                <tr>
                                    <td class="ps-3">{{ $index + 1 }}</td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <span class="ms-2 me-auto fw-semibold">{{ $account->name }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <span class="ms-2 me-auto fw-medium">{{ $account->integrated_number ?? 'Not set' }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        @if($account->is_active)
                                            <span class="badge bg-success">Active</span>
                                        @else
                                            <span class="badge bg-secondary">Inactive</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center mw-175px">
                                            <div class="ms-1 me-auto fw-medium">{{ $account->creator->name ?? 'Unknown' }}</div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center justify-content-end gap-2 px-2">
                                            <a href="{{ route('admin.whatsapp-accounts.edit', $account->id) }}"
                                                class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                                title="Edit WhatsApp Account">
                                                <i class="fi fi-rr-pencil"></i>
                                            </a>
                                            <form action="{{ route('admin.whatsapp-accounts.destroy', $account->id) }}" method="POST" class="d-inline delete-form">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger"
                                                    title="Delete WhatsApp Account">
                                                    <i class="fi fi-rr-trash"></i>
                                                </button>
                                            </form>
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

@push('scripts')
    <script>
        $(document).ready(function() {
            if ($('#dt_whatsapp').length) {
                $('#dt_whatsapp').DataTable({
                    searching: true,
                    pageLength: 10,
                    lengthChange: false,
                    info: true,
                    paging: true,
                    language: {
                        search: "",
                        searchPlaceholder: 'Search accounts...',
                        paginate: {
                            previous: "<i class='fi fi-rr-angle-left'></i>",
                            next: "<i class='fi fi-rr-angle-right'></i>",
                        },
                    },
                    columnDefs: [{
                        targets: [5],
                        orderable: false,
                    }]
                });
            }
        });
    </script>
@endpush
@endsection
