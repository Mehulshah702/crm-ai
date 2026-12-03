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
                    <li class="breadcrumb-item active" aria-current="page">SMS Template</li>
                </ol>
            </nav>
        </div>
        @can('sms.create')
        <a href="{{ route('admin.sms-template.create') }}" class="btn btn-primary waves-effect waves-light">
            <i class="fi fi-rr-plus me-1"></i> Add SMS Template
        </a>
        @endcan
    </div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if ($ai)
        @include('admin.sms_template.partials.ai_settings', ['ai' => $ai])
    @endif
    @if (! empty($link))
        @include('admin.sms_template.partials.link_status', ['link' => $link])
    @endif

    <div class="row">
        <div class="col-lg-12">
            <div class="card overflow-hidden">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h6 class="card-title mb-0">SMS Template List</h6>
                </div>
                <div class="card-body p-0 pb-2">
                    <table id="dt_sms_templates" class="table display">
                        <thead class="table-light">
                            <tr>
                                <th class="minw-75px ps-3">Sr. No</th>
                                <th class="minw-200px">Template Name</th>
                                <th class="minw-150px">SMS Provider</th>
                                <th class="minw-150px">Template ID</th>
                                <th class="minw-300px">Message</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($templates as $index => $template)
                                <tr>
                                    <td class="ps-3">{{ $index + 1 }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $template->name }}</div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark fw-semibold">{{ $template->provider }}</span>
                                    </td>
                                    <td>
                                        @if ($template->template_id)
                                            <span class="fw-semibold">{{ $template->template_id }}</span>
                                        @else
                                            <span class="text-muted fst-italic small">Not set</span>
                                        @endif
                                    </td>
                                    <td>
                                        <small class="text-muted">{{ $template->message }}</small>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center justify-content-end gap-2 px-2">
                                            @can('sms.edit')
                                            <a href="{{ route('admin.sms-template.edit', $template->id) }}"
                                                class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                                title="Edit Template">
                                                <i class="fi fi-rr-pencil"></i>
                                            </a>
                                            @endcan
                                            @can('sms.delete')
                                            <form action="{{ route('admin.sms-template.destroy', $template->id) }}"
                                                method="POST" class="d-inline delete-form"
                                                data-warning="Delete template &quot;{{ $template->name }}&quot;? This cannot be undone.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger"
                                                    title="Delete Template">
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
    </style>
@endpush

@push('scripts')
    <script>
        $(document).ready(function() {
            if ($('#dt_sms_templates').length) {
                $('#dt_sms_templates').DataTable({
                    searching: true,
                    pageLength: 10,
                    lengthChange: false,
                    info: true,
                    paging: true,
                    language: {
                        search: "",
                        searchPlaceholder: 'Search Template...',
                        emptyTable: 'No SMS templates found.',
                        zeroRecords: 'No matching templates found.',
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
