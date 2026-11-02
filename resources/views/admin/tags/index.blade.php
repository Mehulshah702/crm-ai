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
                    <li class="breadcrumb-item active" aria-current="page">Tag Management</li>
                </ol>
            </nav>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light" data-bs-toggle="modal" data-bs-target="#addTagModal">
            <i class="fi fi-rr-plus me-1"></i> Add Tag
        </button>
    </div>

    <div class="row">
        <div class="col-lg-12">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="card overflow-hidden">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h6 class="card-title mb-0">Tag List</h6>
                </div>
                <div class="card-body p-0 pb-2">
                    <table id="dt_tags" class="table display">
                        <thead class="table-light">
                            <tr>
                                <th class="minw-100px ps-3">#</th>
                                <th class="minw-200px">Tag Name</th>
                                <th class="minw-150px">Color</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tags as $index => $tag)
                                <tr>
                                    <td class="ps-3">{{ $index + 1 }}</td>
                                    <td>
                                        <span class="badge rounded-pill px-3 py-2"
                                            style="background-color: {{ $tag->color ?: '#6c757d' }}; color: #fff; font-size: 0.82rem;">
                                            {{ $tag->name }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="d-inline-block rounded" style="width:18px;height:18px;background:{{ $tag->color ?: '#6c757d' }};border:1px solid rgba(0,0,0,.1);"></span>
                                            <span>{{ $tag->color ?: '—' }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center justify-content-end gap-2 px-2">
                                            <button type="button"
                                                class="btn btn-white btn-sm btn-shadow btn-icon waves-effect edit-tag-btn"
                                                title="Edit Tag"
                                                data-id="{{ $tag->id }}"
                                                data-name="{{ $tag->name }}"
                                                data-color="{{ $tag->color }}">
                                                <i class="fi fi-rr-pencil"></i>
                                            </button>
                                            <form action="{{ route('admin.tags.destroy', $tag->id) }}" method="POST" class="d-inline delete-form">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger"
                                                    title="Delete Tag">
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

    {{-- Add Tag Modal --}}
    <div class="modal fade" id="addTagModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title">Add Tag</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="{{ route('admin.tags.store') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Tag Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                                placeholder="e.g. Hot Lead" value="{{ old('name') }}" required maxlength="100">
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="mb-1">
                            <label class="form-label">Color</label>
                            <div class="d-flex align-items-center gap-2">
                                <input type="color" name="color" class="form-control form-control-color"
                                    value="{{ old('color', '#6c757d') }}" style="width:48px;height:38px;padding:2px;">
                                <span class="text-muted" style="font-size:0.8rem;">Pick a label color</span>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm">Save Tag</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Edit Tag Modal --}}
    <div class="modal fade" id="editTagModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title">Edit Tag</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="editTagForm" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Tag Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="editTagName" class="form-control"
                                placeholder="e.g. Hot Lead" required maxlength="100">
                        </div>
                        <div class="mb-1">
                            <label class="form-label">Color</label>
                            <div class="d-flex align-items-center gap-2">
                                <input type="color" name="color" id="editTagColor" class="form-control form-control-color"
                                    value="#6c757d" style="width:48px;height:38px;padding:2px;">
                                <span class="text-muted" style="font-size:0.8rem;">Pick a label color</span>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm">Update Tag</button>
                    </div>
                </form>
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
        $(document).ready(function () {
            if ($('#dt_tags').length) {
                $('#dt_tags').DataTable({
                    searching: true,
                    pageLength: 10,
                    lengthChange: false,
                    info: true,
                    paging: true,
                    language: {
                        search: "",
                        searchPlaceholder: 'Search Tags...',
                        paginate: {
                            previous: "<i class='fi fi-rr-angle-left'></i>",
                            next: "<i class='fi fi-rr-angle-right'></i>",
                        },
                    },
                    columnDefs: [{ targets: [3], orderable: false }]
                });
            }

            $(document).on('click', '.edit-tag-btn', function () {
                var id    = $(this).data('id');
                var name  = $(this).data('name');
                var color = $(this).data('color') || '#6c757d';
                $('#editTagForm').attr('action', '/tags/' + id);
                $('#editTagName').val(name);
                $('#editTagColor').val(color);
                var modal = new bootstrap.Modal(document.getElementById('editTagModal'));
                modal.show();
            });

            $(document).on('submit', '.delete-form', function (e) {
                e.preventDefault();
                var form = this;
                if (confirm('Are you sure you want to delete this tag?')) {
                    form.submit();
                }
            });

            @if ($errors->any())
                var modal = new bootstrap.Modal(document.getElementById('addTagModal'));
                modal.show();
            @endif
        });
    </script>
@endpush
@endsection
