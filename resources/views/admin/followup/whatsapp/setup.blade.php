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
                    <li class="breadcrumb-item active" aria-current="page">Whatsapp Followup Setup</li>
                </ol>
            </nav>
        </div>
        <a href="{{ route('admin.whatsapp.followup.setup.create') }}" class="btn btn-primary waves-effect waves-light">
            <i class="fi fi-rr-plus me-1"></i> Add Whatsapp Followup Setup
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

            <div class="card overflow-hidden">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h6 class="card-title mb-0">Whatsapp Followup Setup List</h6>
                </div>
                <div class="card-body p-0 pb-2">
                    <table id="dt_basic" class="table display">
                        <thead class="table-light">
                            <tr>
                                <th class="minw-100px ps-3">Sr. No</th>
                                <th class="minw-200px">Setup Title</th>
                                <th class="minw-100px">System Template</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($templates as $index => $template)
                                <tr>
                                    <td class="ps-3">{{ $index + 1 }}</td>
                                    <td>
                                        <div class="fw-semibold text-muted">{{ $template->name }}</div>
                                    </td>
                                    <td>
                                        @if ($template->is_default)
                                            <span class="badge bg-success">Yes</span>
                                        @else
                                            <span class="badge bg-light text-dark">No</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center justify-content-end gap-2 px-2">
                                            <a href="{{ route('admin.whatsapp.followup.setup.edit', $template->id) }}"
                                                class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                                title="Edit Setup">
                                                <i class="fi fi-rr-pencil"></i>
                                            </a>
                                            <form action="{{ route('admin.whatsapp.followup.setup.destroy', $template->id) }}" method="POST" class="d-inline delete-form">
                                                @csrf
                                                @method('DELETE')
                                                <button type="button" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger delete-btn" title="Delete Setup">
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
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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
                        searchPlaceholder: 'Search Setup...',
                        paginate: {
                            previous: "<i class='fi fi-rr-angle-left'></i>",
                            next: "<i class='fi fi-rr-angle-right'></i>",
                        },
                    },
                    columnDefs: [{
                        targets: [3],
                        orderable: false,
                    }]
                });
            }

            $(document).on('click', '.delete-btn', function() {
                const form = $(this).closest('form');
                Swal.fire({
                    title: 'Are you sure?',
                    text: "You won't be able to revert this!",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#5955d1',
                    cancelButtonColor: '#f46a6a',
                    confirmButtonText: 'Yes, delete it!',
                    cancelButtonText: 'No, cancel!'
                }).then((result) => {
                    if (result.isConfirmed) {
                        form.submit();
                    }
                });
            });
        });
    </script>
@endpush
@endsection
