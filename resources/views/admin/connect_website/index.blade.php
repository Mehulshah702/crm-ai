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
                    <li class="breadcrumb-item active" aria-current="page">Email Marketing</li>
                </ol>
            </nav>
        </div>
        @can('email_marketing.create')
        <a href="{{ route('admin.connect-websites.create') }}" class="btn btn-primary waves-effect waves-light">
            <i class="fi fi-rr-plus me-1"></i> Add Email Marketing URL
        </a>
        @endcan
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

            <div class="alert alert-danger d-flex align-items-center border-0 shadow-sm mb-3" role="alert" style="border-radius: 12px; font-size: 0.85rem; background-color: #fff5f5; color: #b81d24;">
                <i class="fi fi-rr-exclamation me-2" style="font-size: 1.1rem; color: #b81d24;"></i>
                <div>
                    <strong>Important:</strong> Deleting an Email Marketing URL will permanently delete all of its imported templates, as well as any automation/formula rules using those templates.
                </div>
            </div>

            <div class="card overflow-hidden">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h6 class="card-title mb-0">Email Marketing URLs</h6>
                </div>
                <div class="card-body p-0 pb-2">
                    <table id="dt_basic" class="table display">
                        <thead class="table-light">
                            <tr>
                                <th class="minw-100px ps-3">#</th>
                                <th class="minw-300px">Email Marketing URL</th>
                                <th class="templates-col">Templates</th>
                                <th class="minw-150px">Created By</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($websites as $index => $website)
                                <tr>
                                    <td class="ps-3">{{ $index + 1 }}</td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <a href="{{ $website->url }}" target="_blank" rel="noopener noreferrer" class="ms-2 me-auto fw-semibold text-truncate" style="max-width: 400px;">
                                                {{ $website->url }}
                                            </a>
                                        </div>
                                    </td>
                                    <td>
                                        @if($website->templates->isEmpty())
                                            <span class="text-muted">No templates</span>
                                        @else
                                            <div class="templates-cell d-flex flex-wrap gap-1">
                                                @foreach($website->templates as $tpl)
                                                    <span class="badge bg-light text-dark border" title="{{ $tpl->name }}">{{ $tpl->name }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center mw-175px">
                                            <div class="ms-1 me-auto fw-medium">{{ $website->creator->name ?? 'Unknown' }}</div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center justify-content-end gap-2 px-2">
                                            @can('email_marketing.edit')
                                                <a href="{{ route('admin.connect-websites.edit', $website->id) }}"
                                                    class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                                    title="Edit Email Marketing URL">
                                                    <i class="fi fi-rr-pencil"></i>
                                                </a>
                                            @endcan
                                            @can('email_marketing.delete')
                                                <form action="{{ route('admin.connect-websites.destroy', $website->id) }}" method="POST" class="d-inline delete-form" data-warning="If you delete this, all related templates and automation/formula rules will also get deleted permanently!">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                        class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger"
                                                        title="Delete Email Marketing URL">
                                                        <i class="fi fi-rr-trash"></i>
                                                    </button>
                                                </form>
                                            @endcan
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
        /* Constrain Templates column so badges don't push other columns out */
        #dt_basic th.templates-col,
        #dt_basic td:nth-child(3) {
            width: 280px;
            max-width: 280px;
        }
        .templates-cell {
            max-height: 60px;
            overflow-y: auto;
            padding-right: 4px;
            scrollbar-width: thin;
        }
        .templates-cell::-webkit-scrollbar {
            width: 6px;
        }
        .templates-cell::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.15);
            border-radius: 3px;
        }
        .templates-cell .badge {
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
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
                        searchPlaceholder: 'Search URL...',
                        paginate: {
                            previous: "<i class='fi fi-rr-angle-left'></i>",
                            next: "<i class='fi fi-rr-angle-right'></i>",
                        },
                    },
                    columnDefs: [{
                        targets: [2, 4],
                        orderable: false,
                    }]
                });
            }
        });
    </script>
@endpush
@endsection
