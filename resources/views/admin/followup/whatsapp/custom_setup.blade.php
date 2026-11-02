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
                    <li class="breadcrumb-item active" aria-current="page">Whatsapp Custom Followup</li>
                </ol>
            </nav>
        </div>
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
                    <h6 class="card-title mb-0">Whatsapp Custom Followup List</h6>
                </div>
                <div class="card-body p-0 pb-2">
                    <table id="dt_wa_custom" class="table display">
                        <thead class="table-light">
                            <tr>
                                <th class="minw-100px ps-3">Sr. No</th>
                                <th class="minw-200px">Setup Title</th>
                                <th class="minw-150px">Pipeline</th>
                                <th class="minw-150px">Stage</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($settings as $index => $setting)
                                <tr>
                                    <td class="ps-3">{{ $index + 1 }}</td>
                                    <td>
                                        <div class="fw-semibold text-muted">
                                            {{ $setting->whatsappTemplate->name ?? '—' }}
                                        </div>
                                    </td>
                                    <td>
                                        @if($setting->stage && $setting->stage->pipeline)
                                            <span class="badge bg-primary-subtle text-primary">{{ $setting->stage->pipeline->name }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($setting->stage)
                                            <span class="badge bg-info-subtle text-info">{{ $setting->stage->name }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center justify-content-end gap-2 px-2">
                                            @if($setting->whatsappTemplate)
                                            <a href="{{ route('admin.whatsapp.followup.custom.setup.edit', $setting->whatsappTemplate->id) }}"
                                                class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                                title="Edit Setup">
                                                <i class="fi fi-rr-pencil"></i>
                                            </a>
                                            @endif
                                            @if($setting->whatsappTemplate)
                                            <form action="{{ route('admin.whatsapp.followup.custom.setup.destroy', $setting->whatsappTemplate->id) }}" method="POST" class="d-inline delete-form">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger" title="Delete Setup">
                                                    <i class="fi fi-rr-trash"></i>
                                                </button>
                                            </form>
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
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        $(document).ready(function() {
            if ($('#dt_wa_custom').length) {
                $('#dt_wa_custom').DataTable({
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
                        targets: [4],
                        orderable: false,
                    }]
                });
            }
        });
    </script>
@endpush
@endsection
