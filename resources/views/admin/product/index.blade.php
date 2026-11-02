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
                    <li class="breadcrumb-item active" aria-current="page">Product</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-white btn-shadow waves-effect" data-bs-toggle="modal" data-bs-target="#productApiModal">
                <i class="fi fi-rr-settings me-1"></i> Product Settings
                @if($apiSources->isNotEmpty())
                    <span class="badge bg-primary ms-1">{{ $apiSources->count() }}</span>
                @endif
            </button>
            @if($apiSources->isNotEmpty())
                <form action="{{ route('admin.product.sync') }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-white btn-shadow waves-effect" data-sync-btn>
                        <i class="fi fi-rr-refresh me-1"></i> Sync Now
                    </button>
                </form>
            @endif
            <a href="{{ route('admin.product.create') }}" class="btn btn-primary waves-effect waves-light">
                <i class="fi fi-rr-plus me-1"></i> Add Product
            </a>
        </div>
    </div>

    @if(session('success'))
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

    <div class="row">
        <div class="col-lg-12">
            <div class="card overflow-hidden">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h6 class="card-title mb-0">Product List</h6>
                </div>
                <div class="card-body p-0 pb-2">
                    <table id="dt_basic" class="table display">
                        <thead class="table-light">
                            <tr>
                                <th class="minw-50px ps-3">ID</th>
                                <th class="minw-100px">SKU</th>
                                <th class="minw-150px">Name</th>
                                <th class="minw-200px">Description</th>
                                <th class="minw-100px text-end">MRP</th>
                                <th class="minw-100px text-end">Sale Price</th>
                                <th class="minw-150px">Created By</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($products as $product)
                            <tr>
                                <td class="ps-3">{{ $product->id }}</td>
                                <td><span class="badge bg-light text-dark fw-bold">{{ $product->sku }}</span></td>
                                <td>
                                    <div class="d-flex align-items-center mw-175px">
                                        <div class="ms-2 me-auto fw-semibold">
                                            {{ $product->name }}
                                            @if($product->isSynced())
                                                {{-- Edits here are overwritten by the next pull, so flag the origin. --}}
                                                <i class="fi fi-rr-link text-primary ms-1" style="font-size:.7rem;"
                                                   title="Synced from {{ $product->apiSource->name ?? 'API' }}{{ $product->synced_at ? ' · ' . $product->synced_at->diffForHumans() : '' }}"></i>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td><small class="text-muted">{{ Str::limit($product->description, 50) }}</small></td>
                                <td class="text-end fw-bold text-dark">₹{{ number_format($product->mrp, 2) }}</td>
                                <td class="text-end fw-bold text-success">₹{{ number_format($product->sale_price, 2) }}</td>
                                <td>
                                    <div class="d-flex align-items-center mw-175px">
                                        <div class="ms-1 me-auto fw-medium">{{ $product->creator->name }}</div>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center justify-content-end gap-2 px-2">
                                        <a href="{{ route('admin.product.edit', $product->id) }}" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect" title="Edit Product">
                                            <i class="fi fi-rr-pencil"></i>
                                        </a>
                                        <form action="{{ route('admin.product.destroy', $product->id) }}" method="POST" class="d-inline delete-form">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger" title="Delete Product">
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

    {{-- Connected catalogues. A sync only ever touches the products it created,
         so manual entries in the list above are never affected. --}}
    <div class="modal fade" id="productApiModal" tabindex="-1" aria-labelledby="productApiModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="productApiModalLabel">Product Settings</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <h6 class="fw-bold mb-2">API Sources</h6>
                    @if($apiSources->isEmpty())
                        <div class="text-center text-muted py-3">
                            <i class="fi fi-rr-link d-block mb-2" style="font-size:1.5rem;opacity:.4;"></i>
                            No API connected yet. Add one below to pull products automatically.
                        </div>
                    @else
                        <div class="table-responsive mb-4">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Name</th>
                                        <th>Host</th>
                                        <th>Products</th>
                                        <th>Last Sync</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($apiSources as $source)
                                        <tr>
                                            <td class="fw-semibold">{{ $source->name }}</td>
                                            <td><small class="text-muted">{{ $source->host }}</small></td>
                                            <td>{{ $source->products()->count() }}</td>
                                            <td>
                                                @if($source->last_synced_at)
                                                    <small class="d-block">{{ $source->last_synced_at->diffForHumans() }}</small>
                                                    <small class="text-muted">{{ $source->last_sync_result }}</small>
                                                @else
                                                    <small class="text-muted">Never</small>
                                                @endif
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center justify-content-end gap-2">
                                                    <form action="{{ route('admin.product.api-sources.sync', $source->id) }}" method="POST">
                                                        @csrf
                                                        <button type="submit" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect" title="Sync this source">
                                                            <i class="fi fi-rr-refresh"></i>
                                                        </button>
                                                    </form>
                                                    <form action="{{ route('admin.product.api-sources.destroy', $source->id) }}" method="POST" class="delete-form"
                                                          data-warning="The {{ $source->products()->count() }} product(s) pulled from &quot;{{ $source->name }}&quot; will be kept as manual entries and will stop updating.">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger" title="Disconnect (products are kept)">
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
                    @endif

                    <h6 class="fw-bold mb-2">Connect an API</h6>
                    <form action="{{ route('admin.product.api-sources.store') }}" method="POST">
                        @csrf
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4">
                                <label for="api_source_name" class="form-label fw-semibold">Name</label>
                                <input type="text" class="form-control" id="api_source_name" name="name"
                                       value="{{ old('name') }}" placeholder="e.g. Website Catalogue" maxlength="100" required>
                            </div>
                            <div class="col-md-8">
                                <label for="api_source_url" class="form-label fw-semibold">Products API URL</label>
                                <input type="url" class="form-control" id="api_source_url" name="url"
                                       value="{{ old('url') }}" placeholder="https://example.com/api/v1/products?key=..." required>
                            </div>
                        </div>
                        <div class="form-text mt-2">
                            A GET endpoint returning <code>{ "success": true, "data": [ { id, name, slug, price, category_id } ] }</code>.
                            The URL is saved with its key, and the products are pulled as soon as you save.
                        </div>
                        <div class="d-flex justify-content-end mt-3">
                            <button type="submit" class="btn btn-primary" data-sync-btn>
                                <i class="fi fi-rr-refresh me-1"></i> Save &amp; Sync
                            </button>
                        </div>
                    </form>

                    <div class="alert alert-light border mt-3 mb-0">
                        <small class="text-muted">
                            Each sync adds new products, updates names and prices that changed, and removes
                            products the API no longer lists. Products you added by hand are left untouched.
                        </small>
                    </div>

                    <hr class="my-4">

                    {{-- Because a sync deletes products dropped upstream, follow-up templates
                         can outlive the product they name. This is what they print instead. --}}
                    <h6 class="fw-bold mb-1">Follow-up Variable Defaults</h6>
                    <p class="text-muted small mb-3">
                        Follow-up templates can insert <code>@{{product_name:12}}</code> tags. If that product is later
                        deleted — or the field is empty — the text below is used instead, so a follow-up never
                        shows a raw tag. Leave a field blank to use <code>{{ \App\Models\ProductVariableDefault::MISSING }}</code>,
                        which is also what any other missing variable (a lead with no email, say) prints.
                    </p>
                    <form action="{{ route('admin.product.variable-defaults.update') }}" method="POST">
                        @csrf
                        <div class="row g-2 align-items-end">
                            <div class="col-md-5">
                                <label for="default_name" class="form-label fw-semibold">Product name</label>
                                <input type="text" class="form-control" id="default_name" name="default_name"
                                       value="{{ old('default_name', $variableDefaults->default_name) }}"
                                       placeholder="{{ \App\Models\ProductVariableDefault::MISSING }}" maxlength="255">
                            </div>
                            <div class="col-md-3">
                                <label for="default_price" class="form-label fw-semibold">Price</label>
                                <input type="text" class="form-control" id="default_price" name="default_price"
                                       value="{{ old('default_price', $variableDefaults->default_price) }}"
                                       placeholder="{{ \App\Models\ProductVariableDefault::MISSING }}" maxlength="50">
                            </div>
                            <div class="col-md-4">
                                <label for="default_sku" class="form-label fw-semibold">SKU</label>
                                <input type="text" class="form-control" id="default_sku" name="default_sku"
                                       value="{{ old('default_sku', $variableDefaults->default_sku) }}"
                                       placeholder="{{ \App\Models\ProductVariableDefault::MISSING }}" maxlength="100">
                            </div>
                        </div>
                        <div class="form-text mt-2">
                            A single template can override these inline with
                            <code>@{{product_name:12|our protein range}}</code>.
                        </div>
                        <div class="d-flex justify-content-end mt-3">
                            <button type="submit" class="btn btn-primary">Save Defaults</button>
                        </div>
                    </form>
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
                        searchPlaceholder: 'Search Product...',
                        paginate: {
                            previous: "<i class='fi fi-rr-angle-left'></i>",
                            next: "<i class='fi fi-rr-angle-right'></i>",
                        },
                    },
                    columnDefs: [{
                        targets: [7],
                        orderable: false,
                    }]
                });
            }

            // A sync is a live HTTP call to the remote catalogue and can take a
            // few seconds — show it is working and block a second submit.
            $(document).on('submit', 'form', function() {
                var $btn = $(this).find('[data-sync-btn]');
                if (!$btn.length) return;
                $btn.prop('disabled', true)
                    .html('<span class="spinner-border spinner-border-sm me-1"></span> Syncing...');
            });

            @if($errors->has('name') || $errors->has('url'))
                new bootstrap.Modal(document.getElementById('productApiModal')).show();
            @endif
        });
    </script>
@endpush
@endsection
