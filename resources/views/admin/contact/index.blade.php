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
                    <li class="breadcrumb-item active" aria-current="page">Contact</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex align-items-center gap-2">
            @can('contact.create')
                <button class="btn btn-white btn-sm btn-shadow waves-effect d-flex align-items-center gap-2" type="button" id="gdriveSyncBtn" data-bs-toggle="modal" data-bs-target="#googleDriveModal" title="Connect a Google Sheet to import contacts and keep them synced automatically">
                    <i class="fi fi-rr-refresh" style="color: #4285F4;"></i> Sync from Google Sheets
                </button>
            @endcan
            <div class="dropdown">
                <button class="btn btn-white btn-sm btn-shadow btn-icon waves-effect" type="button" id="contactOptions" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fi fi-rr-menu-dots-vertical"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0" aria-labelledby="contactOptions">
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2" href="javascript:void(0);" id="contactExportMenu">
                            <i class="fi fi-rr-upload" style="color: #48BB78;"></i> Export
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#importContactsModal">
                            <i class="fi fi-rr-download" style="color: #F56565;"></i> Import
                        </a>
                    </li>
                    <li>
                        <hr class="dropdown-divider">
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#customizeColumnsModal">
                            <i class="fi fi-rr-settings-sliders" style="color: var(--bs-primary);"></i> Customize Contact
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2" href="{{ route('admin.sms-template.index') }}">
                            <i class="fi fi-rr-comment-sms" style="color: #38B2AC;"></i> SMS Template
                        </a>
                    </li>
                    @if(auth()->user()->hasRole('Admin'))
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2" href="{{ route('admin.contact.form-settings') }}">
                            <i class="fi fi-rr-settings" style="color: #ED8936;"></i> Form Settings
                        </a>
                    </li>
                    @endif
                </ul>
            </div>
            <a href="{{ route('admin.contact.create') }}" class="btn btn-primary waves-effect waves-light">
                <i class="fi fi-rr-plus me-1"></i> Add Contact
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

    {{-- Rows the importer could not use, so the user can fix them and re-upload. --}}
    @if(session('import_issues') && count(session('import_issues')))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <div class="fw-semibold mb-1">Skipped rows</div>
            <ul class="mb-0 ps-3 small">
                @foreach(session('import_issues') as $issue)
                    <li>Row {{ $issue['row'] }} — {{ $issue['reason'] }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- ======== REFINE AUDIENCE FILTERS — kept OUTSIDE the .row so the app's
         equal-height .card stretch does not include the panel and overflow. ======== --}}
    <div class="pl-filter-panel" id="ctFilterPanel">
                <div class="pl-filter-head" id="ctFilterHead">
                    <i class="fi fi-rr-filter"></i>
                    <span class="pl-filter-title">Refine Audience</span>
                    <span class="pl-filter-optional">optional</span>
                    <span class="pl-filter-badge" id="ctFilterBadge" style="display:none;">0</span>
                    <i class="fi fi-rr-angle-down pl-filter-chevron"></i>
                </div>
                <div class="pl-filter-body">
                    <p class="pl-filter-hint">Narrow the list to contacts matching these details.</p>
                    <div class="pl-filter-grid">
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Source</label>
                            <select class="pl-filter form-select form-select-sm" data-filter-key="source">
                                <option value="">Any</option>
                                @foreach ($sources as $s)
                                    <option value="{{ $s->id }}">{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Contact Type</label>
                            <select class="pl-filter form-select form-select-sm" data-filter-key="contacttype">
                                <option value="">Any</option>
                                @foreach ($contact_types as $ct)
                                    <option value="{{ $ct->id }}">{{ $ct->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Country</label>
                            <select id="ct_country_select" class="pl-loc-select"></select>
                            <input type="hidden" id="ct_country" class="pl-filter" data-filter-key="country">
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">State</label>
                            <select id="ct_state_select" class="pl-loc-select"></select>
                            <input type="hidden" id="ct_state" class="pl-filter" data-filter-key="state">
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">City</label>
                            <select id="ct_city_select" class="pl-loc-select"></select>
                            <input type="hidden" id="ct_city" class="pl-filter" data-filter-key="city">
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Taluka</label>
                            <input type="text" class="pl-filter form-control form-control-sm" data-filter-key="taluka" placeholder="Any" autocomplete="off">
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">District</label>
                            <input type="text" class="pl-filter form-control form-control-sm" data-filter-key="district" placeholder="Any" autocomplete="off">
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Zip Code</label>
                            <input type="text" class="pl-filter form-control form-control-sm" data-filter-key="zip" placeholder="Any" autocomplete="off">
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Transport</label>
                            <select class="pl-filter form-select form-select-sm" data-filter-key="transport">
                                <option value="">Any</option>
                                @foreach ($transports as $t)
                                    <option value="{{ $t->id }}">{{ $t->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Destination</label>
                            <input type="text" class="pl-filter form-control form-control-sm" data-filter-key="destination" placeholder="Any" autocomplete="off">
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Branding</label>
                            <select class="pl-filter form-select form-select-sm" data-filter-key="branding">
                                <option value="">Any</option>
                                @foreach ($brandings as $b)
                                    <option value="{{ $b->id }}">{{ $b->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pl-filter-field">
                            <label class="pl-filter-label">Tag</label>
                            <select class="pl-filter form-select form-select-sm" data-filter-key="tags">
                                <option value="">Any</option>
                                @foreach ($tags as $tag)
                                    <option value="{{ $tag->id }}">{{ $tag->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="pl-filter-actions">
                        <button type="button" id="ctExportBtn" class="pl-filter-export">
                            <i class="fi fi-rr-file-download"></i> Export to Excel
                        </button>
                        <span class="pl-filter-count" id="ctFilterResultCount"></span>
                        <a href="javascript:void(0)" id="ctClearFilters" class="pl-filter-clear">
                            <i class="fi fi-rr-cross-small"></i> Clear filters
                        </a>
                    </div>
                </div>
            </div>

    <div class="row">
        <div class="col-lg-12">
            <div class="card overflow-hidden">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h6 class="card-title mb-0">Contact List</h6>
                </div>
                <div class="card-body p-0 pb-2">
                    {{-- Tick boxes for bulk delete. They live inside the Name column
                         rather than a column of their own: the column toggles and the
                         saved column choices address columns by index. --}}
                    @php $canBulkDelete = auth()->user()->can('contact.delete'); @endphp
                    <table id="dt_contacts" class="table display">
                        <thead class="table-light">
                            <tr>
                                <th class="minw-175px ps-3">
                                    @if($canBulkDelete)
                                        <input type="checkbox" class="form-check-input ct-check me-2" id="ctSelectAll" title="Select every contact on this page" aria-label="Select every contact on this page">
                                    @endif
                                    Name
                                </th>
                                <th class="minw-175px">Email</th>
                                <th class="minw-125px">Phone</th>
                                <th class="minw-125px" data-column="pan">Pan No</th>
                                <th class="minw-125px" data-column="adhaar">Adhaar No</th>
                                <th class="minw-125px" data-column="type">Contact Type</th>
                                <th class="minw-125px" data-column="source">Source</th>
                                <th class="minw-150px" data-column="tags">Tags</th>
                                <th class="minw-175px" data-column="leads">Leads</th>
                                <th class="minw-125px" data-column="transport">Transport</th>
                                <th class="minw-125px" data-column="destination">Destination</th>
                                <th class="minw-150px" data-column="creator">Created By</th>
                                <th class="minw-150px" data-column="created_at">Created At</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($contacts as $contact)
                            <tr
                                data-id="{{ $contact->id }}"
                                data-f-source="{{ $contact->source_id }}"
                                data-f-contacttype="{{ $contact->contact_type_id }}"
                                data-f-country="{{ strtolower(trim((string) $contact->country)) }}"
                                data-f-state="{{ strtolower(trim((string) $contact->state)) }}"
                                data-f-city="{{ strtolower(trim((string) $contact->city)) }}"
                                data-f-taluka="{{ strtolower(trim((string) $contact->taluka)) }}"
                                data-f-district="{{ strtolower(trim((string) $contact->district)) }}"
                                data-f-zip="{{ strtolower(trim((string) $contact->zip_code)) }}"
                                data-f-transport="{{ $contact->transport_id }}"
                                data-f-destination="{{ strtolower(trim((string) $contact->destination)) }}"
                                data-f-branding="{{ $contact->brandings->pluck('id')->implode(',') }}"
                                data-f-tags="{{ $contact->tags->pluck('id')->implode(',') }}"
                                data-leads="{{ $contact->leads->count() }}">
                                <td class="ps-3">
                                    <div class="d-flex align-items-center mw-175px">
                                        @if($canBulkDelete)
                                            <input type="checkbox" class="form-check-input ct-check ct-row-check me-2 flex-shrink-0" value="{{ $contact->id }}" aria-label="Select {{ $contact->name }}">
                                        @endif
                                        <div class="ms-1 me-auto fw-semibold">{{ $contact->name }}</div>
                                    </div>
                                </td>
                                <td>
                                    <small class="text-muted">{{ $contact->emails->first()->email ?? '-' }}</small>
                                </td>
                                <td>
                                    <small class="text-muted">{{ $contact->phones->first()->phone ?? '-' }}</small>
                                </td>
                                <td><small class="text-muted">{{ $contact->pan_no ?? '-' }}</small></td>
                                <td><small class="text-muted">{{ $contact->adhaar_no ?? '-' }}</small></td>
                                <td><span class="badge bg-light text-dark fw-semibold">{{ $contact->contactType->name ?? '-' }}</span></td>
                                <td><span class="badge bg-light-subtle text-secondary fw-semibold">{{ $contact->source->name ?? '-' }}</span></td>
                                <td>
                                    @if($contact->tags->count() > 0)
                                        @foreach($contact->tags as $tag)
                                            <span class="badge bg-info-subtle text-info fw-semibold me-1 mb-1">{{ $tag->name }}</span>
                                        @endforeach
                                    @else
                                        <small class="text-muted">-</small>
                                    @endif
                                </td>
                                <td>
                                    @if($contact->leads->count() > 0)
                                        @foreach($contact->leads as $lead)
                                            <span class="badge bg-primary-subtle text-primary fw-semibold me-1 mb-1">{{ $lead->title }}</span>
                                        @endforeach
                                    @else
                                        <small class="text-muted">-</small>
                                    @endif
                                </td>
                                <td><small class="text-muted">{{ $contact->transport->name ?? '-' }}</small></td>
                                <td><small class="text-muted">{{ $contact->destination ?? '-' }}</small></td>
                                <td>
                                    <div class="d-flex align-items-center mw-150px">
                                        <div class="ms-1 me-auto fw-medium">{{ $contact->creator->name ?? 'System' }}</div>
                                    </div>
                                </td>
                                <td>
                                    <small class="text-muted">{{ $contact->created_at->format('d M Y, h:i A') }}</small>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center justify-content-end gap-2 px-2">
                                        <a href="{{ route('admin.contact.edit', $contact->id) }}" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect" title="Edit Contact">
                                            <i class="fi fi-rr-pencil"></i>
                                        </a>
                                        <form action="{{ route('admin.contact.destroy', $contact->id) }}" method="POST" class="delete-form">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger" title="Delete Contact">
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

    @if($canBulkDelete)
        {{-- Slides up once a contact is ticked. --}}
        <div id="ctBulkBar" role="region" aria-label="Bulk actions">
            <span class="ct-bulk-count" id="ctBulkCount">0 selected</span>
            <a href="javascript:void(0);" class="ct-bulk-all d-none" id="ctBulkSelectAll"></a>
            <button type="button" class="ct-bulk-btn ct-bulk-delete" id="ctBulkDelete">
                <i class="fi fi-rr-trash"></i> Delete
            </button>
            <button type="button" class="ct-bulk-close" id="ctBulkClose" title="Clear selection" aria-label="Clear selection">
                <i class="fi fi-rr-cross-small"></i>
            </button>
        </div>
    @endif

    @include('admin.contact.partials.import_modal')

@push('css')
    <style>
        .dataTable thead th::before,
        .dataTable thead th::after {
            display: none !important;
        }
        table.dataTable thead th {
            background-image: none !important;
        }
        .delete-form {
            display: inline-block;
            margin-bottom: 0;
        }

        /* ── "Refine Audience" filters ─────────────────────────────── */
        .pl-filter-panel {
            border: 1px solid var(--bs-border-color);
            border-radius: 10px;
            background: var(--bs-body-bg);
            margin-bottom: 1rem;
            overflow: hidden;
        }
        .pl-filter-head {
            display: flex; align-items: center; gap: 0.5rem;
            padding: 0.6rem 0.85rem; cursor: pointer;
            border-bottom: 1px solid var(--bs-border-color); user-select: none;
        }
        .pl-filter-head > i:first-child { color: var(--bs-primary); }
        .pl-filter-title { font-weight: 600; font-size: 0.82rem; color: var(--bs-heading-color, var(--bs-body-color)); }
        .pl-filter-optional { font-size: 0.7rem; color: var(--bs-secondary-color); }
        .pl-filter-badge {
            min-width: 18px; height: 18px; padding: 0 5px;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 0.65rem; font-weight: 700; color: #fff; background: var(--bs-primary);
            border-radius: 999px; line-height: 1;
        }
        .pl-filter-chevron { margin-left: auto; transition: transform 0.2s ease; color: var(--bs-secondary-color); font-size: 0.8rem; }
        .pl-filter-panel.is-collapsed .pl-filter-chevron { transform: rotate(-90deg); }
        .pl-filter-panel.is-collapsed .pl-filter-body { display: none; }
        .pl-filter-body { padding: 0.85rem; }
        .pl-filter-hint { font-size: 0.72rem; color: var(--bs-secondary-color); margin: 0 0 0.6rem; }
        .pl-filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
            gap: 0.55rem 0.85rem;
        }
        .pl-filter-field { display: flex; flex-direction: column; gap: 0.2rem; }
        .pl-filter-label {
            font-size: 0.66rem; font-weight: 600; text-transform: uppercase;
            letter-spacing: 0.02em; color: var(--bs-secondary-color); margin: 0;
        }
        .pl-filter-field .form-select-sm, .pl-filter-field .form-control-sm { font-size: 0.78rem; padding-top: 0.28rem; padding-bottom: 0.28rem; }
        .pl-filter-actions { margin-top: 0.75rem; display: flex; align-items: center; justify-content: flex-end; gap: 0.85rem; }
        .pl-filter-count { font-size: 0.72rem; color: var(--bs-secondary-color); }
        .pl-filter-clear { font-size: 0.74rem; color: #e05656; text-decoration: none; display: inline-flex; align-items: center; gap: 2px; }
        .pl-filter-clear:hover { text-decoration: underline; }
        .pl-filter-export {
            margin-right: auto; font-size: 0.74rem; font-weight: 600; color: #fff;
            background: #16a34a; border: 0; border-radius: 6px; padding: 0.32rem 0.7rem;
            display: inline-flex; align-items: center; gap: 4px; cursor: pointer;
        }
        .pl-filter-export:hover { background: #15803d; }
        .pl-filter-export:disabled { opacity: 0.6; cursor: not-allowed; }

        /* ── Bulk select & delete (same look as the Data Source page's bar) ── */
        .ct-check { cursor: pointer; margin-top: 0; }
        #dt_contacts tbody tr.ct-row-selected > td {
            background-color: rgba(var(--bs-primary-rgb), 0.06);
            box-shadow: inset 0 0 0 9999px rgba(var(--bs-primary-rgb), 0.06);
        }
        #ctBulkBar {
            position: fixed; bottom: -72px; left: 50%; transform: translateX(-50%);
            display: flex; align-items: center; gap: 0.75rem;
            background: var(--bs-body-bg); border: 1px solid var(--bs-border-color);
            border-radius: 14px; padding: 0.55rem 0.9rem;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.18);
            z-index: 1040; /* under Bootstrap modals and SweetAlert */
            transition: bottom 0.28s cubic-bezier(0.34, 1.56, 0.64, 1);
            white-space: nowrap;
        }
        #ctBulkBar.is-visible { bottom: 24px; }
        .ct-bulk-count { font-size: 0.78rem; font-weight: 700; color: var(--bs-body-color); }
        .ct-bulk-all { font-size: 0.76rem; font-weight: 600; color: var(--bs-primary); text-decoration: none; }
        .ct-bulk-all:hover { text-decoration: underline; }
        .ct-bulk-btn {
            display: flex; align-items: center; gap: 0.35rem;
            font-size: 0.76rem; font-weight: 600; padding: 0.3rem 0.75rem;
            border-radius: 8px; border: 1px solid transparent; cursor: pointer;
            transition: background 0.15s, transform 0.1s; background: none;
        }
        .ct-bulk-btn:hover { transform: translateY(-1px); }
        .ct-bulk-btn:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }
        .ct-bulk-delete { background: rgba(231, 76, 60, 0.1); color: #e74c3c; border-color: rgba(231, 76, 60, 0.25); }
        .ct-bulk-delete:hover { background: rgba(231, 76, 60, 0.2); }
        .ct-bulk-close {
            width: 26px; height: 26px; border-radius: 50%;
            border: 1px solid var(--bs-border-color); background: var(--bs-tertiary-bg);
            color: var(--bs-secondary-color); display: flex; align-items: center; justify-content: center;
            padding: 0; cursor: pointer;
        }
        .ct-bulk-close:hover { color: var(--bs-body-color); }
        /* Narrow screens: sit above the floating call / WhatsApp buttons
           (56px tall, 24px up from the bottom-right corner) instead of under them. */
        @media (max-width: 991.98px) {
            #ctBulkBar.is-visible { bottom: 96px; }
        }
        @media (max-width: 575.98px) {
            #ctBulkBar { white-space: normal; flex-wrap: wrap; justify-content: center; width: calc(100vw - 32px); }
        }

        /* ── Google Sheets Import dialog ───────────────────────────── */
        .gdrive-connection-card {
            border: 1px solid var(--bs-border-color); border-radius: 8px;
            padding: 0.7rem 0.85rem; background: var(--bs-tertiary-bg, transparent);
        }

        /* select2 location dropdowns sized to match the native .form-select-sm */
        .pl-filter-field .select2-container { width: 100% !important; }
        .pl-filter-field .select2-container--default .select2-selection--single {
            height: 31px; border: 1px solid var(--bs-border-color); border-radius: 0.375rem; background: var(--bs-body-bg);
        }
        .pl-filter-field .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 29px; font-size: 0.78rem; color: var(--bs-body-color); padding-left: 0.5rem;
        }
        .pl-filter-field .select2-container--default .select2-selection--single .select2-selection__arrow { height: 29px; }
        .pl-filter-field .select2-container--default .select2-selection--single .select2-selection__placeholder { color: var(--bs-secondary-color); }
    </style>
@endpush

@push('scripts')
    <script>
        $(document).ready(function() {
            if ($('#dt_contacts').length) {
                var table = $('#dt_contacts').DataTable({
                    searching: true,
                    pageLength: 10,
                    lengthChange: true,
                    lengthMenu: [[10, 50, 100, 200, -1], [10, 50, 100, 200, 'All']],
                    info: true,
                    paging: true,
                    order: [[12, 'desc']],
                    language: {
                        search: "",
                        searchPlaceholder: 'Search Contact...',
                        paginate: {
                            previous: "<i class='fi fi-rr-angle-left'></i>",
                            next: "<i class='fi fi-rr-angle-right'></i>",
                        },
                    },
                    columnDefs: [{
                        targets: [-1],
                        orderable: false,
                    }]
                });

                // Load saved column visibility
                var defaultColumns = ['0', '2', '5', '6', '7', '11', '13'];
                var savedColumns = JSON.parse(localStorage.getItem('contact_columns')) || defaultColumns;
                
                // Set initial visibility
                var lastColIdx = table.columns().count() - 1;
                table.columns().every(function(index) {
                    // Always show Name (0) and Action (last)
                    if (index === 0 || index === lastColIdx) {
                        this.visible(true);
                        return;
                    }
                    var visible = savedColumns.includes(index.toString());
                    this.visible(visible);
                    $(`.column-toggle[data-column="${index}"]`).prop('checked', visible);
                });

                $('.column-toggle').on('change', function() {
                    var columnIdx = $(this).data('column');
                    var visible = $(this).is(':checked');
                    
                    // Toggle visibility
                    table.column(columnIdx).visible(visible);
                    
                    // Save preferences
                    var currentVisible = [];
                    $('.column-toggle:checked').each(function() {
                        currentVisible.push($(this).data('column').toString());
                    });
                    localStorage.setItem('contact_columns', JSON.stringify(currentVisible));
                });

                /* ── Bulk select & delete ────────────────────────────────────
                   The tick boxes live on the row nodes, which DataTables keeps
                   for every row, so ticks survive paging and sorting. The header
                   box ticks the current page; "Select all N" ticks every row the
                   filters + search match. Changing the filters or the search
                   clears the selection, so a delete can only hit rows that match
                   what is on screen. ------------------------------------------ */
                var ctBulk = (function initContactBulkDelete() {
                    var $bar = $('#ctBulkBar');
                    if (!$bar.length) return { clear: function () {} };

                    function matchingRows() { return table.rows({ search: 'applied' }).nodes().to$(); }
                    function pageRows() { return table.rows({ page: 'current', search: 'applied' }).nodes().to$(); }
                    function selectedRows() {
                        return matchingRows().filter(function () {
                            var box = this.querySelector('.ct-row-check');
                            return box && box.checked;
                        });
                    }

                    function setChecked($rows, on) {
                        $rows.find('.ct-row-check').prop('checked', on);
                        $rows.toggleClass('ct-row-selected', on);
                    }

                    function refresh() {
                        var selected = selectedRows().length;
                        var matching = table.rows({ search: 'applied' }).count();
                        var $page = pageRows();
                        var pageTicked = $page.find('.ct-row-check:checked').length;

                        $('#ctBulkCount').text(selected + ' contact' + (selected === 1 ? '' : 's') + ' selected');
                        $bar.toggleClass('is-visible', selected > 0);

                        var narrowed = matching < table.rows().count();
                        $('#ctBulkSelectAll')
                            .text('Select all ' + matching + (narrowed ? ' matching' : '') + ' contacts')
                            .toggleClass('d-none', selected === 0 || selected >= matching);

                        $('#ctSelectAll')
                            .prop('checked', $page.length > 0 && pageTicked === $page.length)
                            .prop('indeterminate', pageTicked > 0 && pageTicked < $page.length);
                    }

                    function clear() {
                        setChecked(table.rows().nodes().to$(), false);
                        refresh();
                    }

                    // The box sits in the Name header: clicking it must not also sort.
                    $('#ctSelectAll')
                        .on('click', function (e) { e.stopPropagation(); })
                        .on('change', function () { setChecked(pageRows(), this.checked); refresh(); });

                    $('#dt_contacts').on('change', '.ct-row-check', function () {
                        $(this).closest('tr').toggleClass('ct-row-selected', this.checked);
                        refresh();
                    });

                    $('#ctBulkSelectAll').on('click', function () { setChecked(matchingRows(), true); refresh(); });
                    $('#ctBulkClose').on('click', clear);
                    table.on('draw', refresh);

                    // A new search term puts different rows on screen — start over.
                    var lastSearch = table.search();
                    table.on('search.dt', function () {
                        if (table.search() !== lastSearch) {
                            lastSearch = table.search();
                            clear();
                        }
                    });

                    $('#ctBulkDelete').on('click', function () {
                        var $rows = selectedRows();
                        var ids = $rows.map(function () { return $(this).attr('data-id'); }).get();
                        if (!ids.length) return;

                        var count = ids.length;
                        var withLeads = $rows.filter(function () { return parseInt($(this).attr('data-leads'), 10) > 0; }).length;
                        var leadsText = count === 1
                            ? 'This contact is linked to leads in your pipelines.'
                            : withLeads + ' of them ' + (withLeads === 1 ? 'is' : 'are') + ' linked to leads in your pipelines.';
                        var leadsNote = withLeads
                            ? '<div style="color: #f34e4e; font-weight: 600; background-color: #fff5f5; border: 1px solid #ffe5e5; padding: 12px; border-radius: 8px; font-size: 0.9rem; line-height: 1.4; margin-top: 10px;">'
                                + leadsText + ' The leads themselves are not deleted.</div>'
                            : '';

                        Swal.fire({
                            title: 'Delete ' + count + ' contact' + (count === 1 ? '' : 's') + '?',
                            html: "You won't be able to revert this!" + leadsNote,
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonText: 'Yes, delete ' + (count === 1 ? 'it' : 'them') + '!',
                            cancelButtonText: 'No, cancel!',
                            reverseButtons: true,
                            customClass: {
                                confirmButton: 'btn btn-primary px-4 py-2 ms-2',
                                cancelButton: 'btn btn-danger px-4 py-2'
                            },
                            buttonsStyling: false,
                            showLoaderOnConfirm: true,
                            allowOutsideClick: function () { return !Swal.isLoading(); },
                            preConfirm: function () {
                                return new Promise(function (resolve) {
                                    $.ajax({
                                        url: '{{ route('admin.contact.bulk_destroy') }}',
                                        method: 'POST',
                                        data: { _method: 'DELETE', _token: '{{ csrf_token() }}', contact_ids: ids.join(',') }
                                    }).done(function (res) {
                                        resolve(res);
                                    }).fail(function (xhr) {
                                        Swal.showValidationMessage((xhr.responseJSON && xhr.responseJSON.message) || 'Could not delete the contacts. Please try again.');
                                        resolve(false);
                                    });
                                });
                            }
                        }).then(function (result) {
                            if (!result.isConfirmed || !result.value) return;

                            var deleted = result.value.deleted_ids || [];
                            var gone = {};
                            $.each(deleted, function (i, id) { gone[id] = true; });
                            // Redraw before touching the selection: DataTables 2 keeps
                            // empty slots for removed rows until the next draw.
                            table.rows(function (idx, data, node) { return gone[$(node).attr('data-id')] === true; }).remove().draw();
                            clear();

                            var skipped = count - deleted.length;
                            Swal.fire({
                                icon: 'success',
                                title: 'Deleted',
                                text: result.value.message + (skipped > 0 ? ' ' + skipped + ' could not be deleted.' : ''),
                                timer: 2200,
                                showConfirmButton: false
                            });
                        });
                    });

                    return { clear: clear };
                })();

                /* ── "Refine Audience" filters ──────────────────────────────
                   Client-side filtering of the contact DataTable by contact
                   attributes. Rows carry data-f-* attributes; a custom search
                   AND-combines every active filter. Library-backed City/State/
                   Country are exact; free-text Taluka/District/Zip/Destination
                   match by substring. ---------------------------------------- */
                (function initContactRefineFilters() {
                    if (!$('#ctFilterPanel').length) return;

                    var TEXT_KEYS     = { country: 1, state: 1, city: 1 };
                    var CONTAINS_KEYS = { taluka: 1, district: 1, zip: 1, destination: 1 };
                    var activeFilters = {};

                    function rebuildActive() {
                        activeFilters = {};
                        var n = 0;
                        $('.pl-filter').each(function () {
                            var key = $(this).attr('data-filter-key');
                            var val = ($(this).val() || '').toString().trim();
                            if (val !== '') { activeFilters[key] = val; n++; }
                        });
                        var $badge = $('#ctFilterBadge');
                        if (n > 0) { $badge.text(n).show(); } else { $badge.hide(); }
                    }

                    function updateResultCount() {
                        var $c = $('#ctFilterResultCount');
                        if ($.isEmptyObject(activeFilters)) { $c.text(''); return; }
                        var shown = table.rows({ search: 'applied' }).count();
                        var total = table.rows().count();
                        $c.text(shown + ' of ' + total + ' contacts');
                    }

                    $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
                        if (settings.nTable.id !== 'dt_contacts') return true;
                        if ($.isEmptyObject(activeFilters)) return true;
                        var node = table.row(dataIndex).node();
                        if (!node) return true;
                        var $r = $(node);
                        for (var key in activeFilters) {
                            var want = activeFilters[key];
                            var have = ($r.attr('data-f-' + key) || '').toString();
                            if (key === 'branding' || key === 'tags') {
                                if (have.split(',').indexOf(want) === -1) return false;
                            } else if (CONTAINS_KEYS[key]) {
                                if (have.toLowerCase().indexOf(want.toLowerCase()) === -1) return false;
                            } else if (TEXT_KEYS[key]) {
                                if (have.toLowerCase() !== want.toLowerCase()) return false;
                            } else {
                                if (have !== want) return false;
                            }
                        }
                        return true;
                    });

                    // A filter change drops the bulk selection (see ctBulk above).
                    $('.pl-filter').on('change', function () {
                        ctBulk.clear(); rebuildActive(); table.draw(); updateResultCount();
                    });

                    var ctInputTimer;
                    $('input.pl-filter').on('input', function () {
                        clearTimeout(ctInputTimer);
                        ctInputTimer = setTimeout(function () {
                            ctBulk.clear(); rebuildActive(); table.draw(); updateResultCount();
                        }, 250);
                    });

                    $('#ctClearFilters').on('click', function () {
                        $('.pl-filter').val('');
                        if (window.__ctResetLocation) window.__ctResetLocation();
                        ctBulk.clear(); rebuildActive(); table.draw(); updateResultCount();
                    });

                    // Keeps "X of Y contacts" right after a bulk delete removes rows.
                    table.on('draw', updateResultCount);

                    $('#ctFilterHead').on('click', function () {
                        $('#ctFilterPanel').toggleClass('is-collapsed');
                    });

                    /* Export the currently-filtered rows to Excel (CSV). Collects the
                       ids of every row matching the active filters + search (across all
                       pages) and posts them; the server streams the file back. */
                    function exportFiltered() {
                        var ids = [];
                        table.rows({ search: 'applied' }).nodes().to$().each(function () {
                            var id = $(this).attr('data-id');
                            if (id) ids.push(id);
                        });
                        if (!ids.length) { alert('No contacts to export.'); return; }
                        var $form = $('<form>', { method: 'POST', action: '{{ route('admin.contact.export') }}' });
                        $form.append($('<input>', { type: 'hidden', name: '_token', value: '{{ csrf_token() }}' }));
                        $form.append($('<input>', { type: 'hidden', name: 'ids', value: ids.join(',') }));
                        $('body').append($form);
                        $form.trigger('submit');
                        $form.remove();
                    }
                    $('#ctExportBtn').on('click', exportFiltered);
                    $('#contactExportMenu').on('click', exportFiltered);

                    /* Country → State → City cascade — shared location JSON (same as
                       the contact form). The panel is always visible here, so select2
                       can initialise immediately. */
                    (function initLocationCascade() {
                        if (!$('#ct_country_select').length || typeof $.fn.select2 === 'undefined') return;

                        var ROUTES = {
                            countries: '{{ route('admin.location.countries') }}',
                            states:    '{{ route('admin.location.states') }}',
                            cities:    '{{ route('admin.location.cities') }}',
                        };
                        var INDIA_COUNTRY_ID = 101;
                        var $country = $('#ct_country_select');
                        var $state   = $('#ct_state_select');
                        var $city    = $('#ct_city_select');

                        function setHidden(id, val) { var el = document.getElementById(id); if (el) el.value = val || ''; }
                        function apply() { $('#ct_country').trigger('change'); }

                        $country.select2({ placeholder: 'Any', allowClear: true, width: '100%' });
                        $state.select2({ placeholder: 'Any', allowClear: true, width: '100%' });
                        $city.select2({
                            placeholder: 'Any', allowClear: true, width: '100%', minimumInputLength: 0,
                            ajax: {
                                url: ROUTES.cities, dataType: 'json', delay: 300,
                                data: function (params) { return { state_id: $state.val(), q: params.term || '' }; },
                                processResults: function (data) { return { results: data.map(function (c) { return { id: c.name, text: c.name }; }) }; },
                                cache: false,
                            },
                        });

                        var countriesCache = null;
                        function loadCountries() {
                            var fill = function (data) {
                                $country.empty().append(new Option('Any', '', false, false));
                                data.forEach(function (c) { $country.append(new Option(c.name, c.id, false, false)); });
                                $country.val('').trigger('change.select2');
                                loadStates(INDIA_COUNTRY_ID);
                            };
                            if (countriesCache) { fill(countriesCache); return; }
                            $.getJSON(ROUTES.countries, function (data) { countriesCache = data; fill(data); });
                        }
                        function loadStates(countryId) {
                            $state.empty().append(new Option('Any', '', false, false));
                            if (!countryId) { $state.trigger('change.select2'); return; }
                            $.getJSON(ROUTES.states, { country_id: countryId }, function (data) {
                                data.forEach(function (s) { $state.append(new Option(s.name, s.id, false, false)); });
                                $state.trigger('change.select2');
                            });
                        }

                        $country.on('change', function () {
                            var id = $(this).val();
                            var name = $(this).find('option:selected').text();
                            setHidden('ct_country', id && name !== 'Any' ? name : '');
                            setHidden('ct_state', ''); setHidden('ct_city', '');
                            $city.empty().val(null).trigger('change.select2');
                            loadStates(id || INDIA_COUNTRY_ID);
                            apply();
                        });
                        $state.on('change', function () {
                            var name = $(this).find('option:selected').text();
                            setHidden('ct_state', name && name !== 'Any' ? name : '');
                            setHidden('ct_city', '');
                            $city.empty().val(null).trigger('change.select2');
                            apply();
                        });
                        $city.on('change', function () { setHidden('ct_city', $(this).val() || ''); apply(); });

                        window.__ctResetLocation = function () {
                            $country.val('').trigger('change.select2');
                            $city.empty().val(null).trigger('change.select2');
                            loadStates(INDIA_COUNTRY_ID);
                        };

                        loadCountries();
                    })();
                })();
            }

            /* ── Google Sheets Import ─────────────────────────────────────
               "Add Sheet" opens Google's own Picker (loaded lazily) so the
               user browses their Drive without us ever listing it ourselves.
               Picking a file hands back its id — from there tabs/preview/save
               mirror the CSV import's mapping step almost verbatim, reading
               from /contacts/google-drive/sheets/... instead of an uploaded
               file. Saving reloads the page with ?gdrive=1 so the connected-
               sheets table (rendered server-side) and this modal both reopen
               showing the result — see the sessionStorage handling at the
               bottom of this IIFE for why it also survives a plain refresh. */
            (function initGoogleDriveImport() {
                var $modal = $('#googleDriveModal');
                if (!$modal.length) return;

                var GDRIVE_OPEN_KEY = 'gdriveModalOpen';

                var csrfMeta = document.querySelector('meta[name="csrf-token"]');
                var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
                var apiBase = '{{ url("/contacts/google-drive/sheets") }}';

                var pickerApiLoaded = false;
                var pickedId = null;
                var pickedName = '';
                var preview = null; // { headers, rows, suggestions, fields, tab }

                var $tagsInput = $('#gdriveTagsInput');
                if ($tagsInput.length && $.fn.select2) {
                    $tagsInput.select2({
                        tags: true,
                        tokenSeparators: [',', ';'],
                        width: '100%',
                        placeholder: 'e.g. Trade Show 2026, Website Leads',
                        dropdownParent: $modal
                    });
                }

                // pipeline id => [{id, name}, ...] for its stages, so picking a
                // pipeline can fill the stage dropdown without a round trip —
                // same client-side swap the Add Contact form's lead picker uses.
                var pipelineStages = @json($pipelines->mapWithKeys(fn ($p) => [$p->id => $p->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])]));

                $modal.on('change', '#gdriveLeadPipeline', function () {
                    var pipelineId = $(this).val();
                    var $stageSelect = $('#gdriveLeadStage').empty().append('<option value="">Select Stage</option>');
                    if (pipelineId && pipelineStages[pipelineId]) {
                        $.each(pipelineStages[pipelineId], function (i, stage) {
                            $stageSelect.append($('<option>').val(stage.id).text(stage.name));
                        });
                        $stageSelect.prop('disabled', false);
                    } else {
                        $stageSelect.prop('disabled', true);
                    }
                });

                $modal.on('change', '#gdriveCreateLead', function () {
                    $('#gdriveLeadFields').toggleClass('d-none', ! this.checked);
                });

                function loadGapi(cb) {
                    if (window.gapi) { cb(); return; }
                    var s = document.createElement('script');
                    s.src = 'https://apis.google.com/js/api.js';
                    s.onload = cb;
                    s.onerror = function () {
                        Swal.fire({ icon: 'error', title: 'Google Drive', text: 'Could not load Google\'s file picker. Check your connection and try again.' });
                    };
                    document.head.appendChild(s);
                }

                function ensurePicker(cb) {
                    loadGapi(function () {
                        if (pickerApiLoaded) { cb(); return; }
                        gapi.load('picker', function () {
                            pickerApiLoaded = true;
                            cb();
                        });
                    });
                }

                function openPicker() {
                    var $btn = $('#gdriveAddSheetBtn').prop('disabled', true);

                    $.get('{{ route("admin.contact.google-drive.picker-token") }}')
                        .done(function (res) {
                            ensurePicker(function () {
                                var view = new google.picker.DocsView(google.picker.ViewId.SPREADSHEETS)
                                    .setIncludeFolders(false);

                                var picker = new google.picker.PickerBuilder()
                                    .setOAuthToken(res.access_token)
                                    .setDeveloperKey(res.api_key)
                                    .setAppId(res.app_id)
                                    .addView(view)
                                    .setOrigin(window.location.protocol + '//' + window.location.host)
                                    .setCallback(onPicked)
                                    .build();

                                // Bootstrap's modal backdrop/z-index sits on top of the Picker's
                                // iframe, so it renders behind our modal (and looks blank). Hide
                                // our modal while the Picker is open, then bring it back in onPicked.
                                bootstrap.Modal.getOrCreateInstance($modal[0]).hide();
                                picker.setVisible(true);
                            });
                        })
                        .fail(function (xhr) {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not open Google Drive.';
                            Swal.fire({ icon: 'error', title: 'Google Drive', text: msg });
                        })
                        .always(function () { $btn.prop('disabled', false); });
                }

                function onPicked(data) {
                    if (data.action !== google.picker.Action.PICKED && data.action !== google.picker.Action.CANCEL) return;

                    bootstrap.Modal.getOrCreateInstance($modal[0]).show();

                    if (data.action !== google.picker.Action.PICKED) return;
                    var doc = data.docs[0];
                    pickedId = doc.id;
                    pickedName = doc.name;
                    loadTabs();
                }

                function mappingLoading() {
                    $('#gdriveMappingStep').removeClass('d-none');
                    $('#gdriveMappingSheetName').text(pickedName);
                    $('#gdriveMappingBody').html('<tr><td colspan="3" class="text-center text-muted small py-3"><span class="spinner-border spinner-border-sm me-1"></span> Reading sheet...</td></tr>');
                }

                function mappingError(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not read that sheet.';
                    $('#gdriveMappingBody').html('<tr><td colspan="3" class="text-center text-danger small py-3">' + msg + '</td></tr>');
                }

                function loadTabs() {
                    mappingLoading();
                    $('#gdriveTabPickerWrap').hide();

                    $.get(apiBase + '/' + encodeURIComponent(pickedId) + '/tabs')
                        .done(function (res) {
                            var tabs = res.tabs || [];
                            if (tabs.length > 1) {
                                var $sel = $('#gdriveTabSelect').empty();
                                $.each(tabs, function (i, t) { $sel.append($('<option>').val(t).text(t)); });
                                $('#gdriveTabPickerWrap').show();
                            }
                            if (tabs.length) loadPreview(tabs[0]);
                        })
                        .fail(mappingError);
                }

                $('#gdriveTabSelect').on('change', function () { loadPreview($(this).val()); });

                function loadPreview(tab) {
                    if (!tab) return;
                    mappingLoading();

                    $.get(apiBase + '/' + encodeURIComponent(pickedId) + '/preview', { tab: tab })
                        .done(function (res) {
                            preview = res;
                            preview.tab = tab;
                            renderMapping();
                        })
                        .fail(mappingError);
                }

                function fieldOptionsHtml(selected) {
                    var html = '<option value="">Don\'t import</option>';
                    $.each(preview.fields, function (group, options) {
                        html += '<optgroup label="' + group + '">';
                        $.each(options, function (i, opt) {
                            var label = opt.label + (opt.required ? ' *' : '');
                            html += '<option value="' + opt.key + '"' + (opt.key === selected ? ' selected' : '') + '>' + label + '</option>';
                        });
                        html += '</optgroup>';
                    });
                    return html;
                }

                function renderMapping() {
                    var $body = $('#gdriveMappingBody').empty();
                    $.each(preview.headers, function (index, label) {
                        var samples = [];
                        $.each(preview.rows, function (i, row) {
                            var v = row[index];
                            if (v !== undefined && v !== null && String(v).trim() !== '') samples.push(String(v).trim());
                        });

                        var $row = $('<tr>');
                        $row.append($('<td>').addClass('fw-semibold').text(label || '(column ' + (index + 1) + ')'));
                        $row.append($('<td>').addClass('text-muted ct-import-map-sample').attr('title', samples.join(', ')).text(samples.slice(0, 3).join(', ')));
                        var $select = $('<select>')
                            .addClass('form-select form-select-sm ct-import-map-select gdrive-map-select')
                            .attr('data-index', index)
                            .html(fieldOptionsHtml(preview.suggestions[index] || ''));
                        $row.append($('<td>').append($select));
                        $body.append($row);
                    });
                }

                $('#gdriveAddSheetBtn').on('click', openPicker);

                $('#gdriveMappingCancel').on('click', function () {
                    $('#gdriveMappingStep').addClass('d-none');
                    pickedId = null;
                    preview = null;
                });

                $('#gdriveMappingSave').on('click', function () {
                    var mapping = {};
                    var hasName = false, hasPhone = false;
                    $('.gdrive-map-select').each(function () {
                        var val = $(this).val();
                        if (!val) return;
                        mapping[$(this).data('index')] = val;
                        if (val === 'name') hasName = true;
                        if (val === 'phone_1') hasPhone = true;
                    });

                    if (!hasName || !hasPhone) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Map the required columns',
                            text: 'Map a column to Full Name and a column to Phone before connecting.'
                        });
                        return;
                    }

                    var createLead = $('#gdriveCreateLead').is(':checked');
                    var leadPipelineId = createLead ? $('#gdriveLeadPipeline').val() : '';
                    var leadStageId = createLead ? $('#gdriveLeadStage').val() : '';

                    if (createLead && (!leadPipelineId || !leadStageId)) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Choose a pipeline and stage',
                            text: 'Pick where new leads should land, or turn off "Also create a Lead".'
                        });
                        return;
                    }

                    var $btn = $(this).prop('disabled', true)
                        .html('<span class="spinner-border spinner-border-sm me-1"></span> Connecting...');

                    $.ajax({
                        url: '{{ route("admin.contact.google-drive.store") }}',
                        method: 'POST',
                        data: {
                            _token: csrfToken,
                            spreadsheet_id: pickedId,
                            spreadsheet_name: pickedName,
                            sheet_tab: preview.tab,
                            mapping: JSON.stringify(mapping),
                            on_duplicate: $('input[name="gdrive_on_duplicate"]:checked').val(),
                            tags: $tagsInput.length ? ($tagsInput.val() || []) : [],
                            create_lead: createLead ? 1 : 0,
                            lead_pipeline_id: leadPipelineId,
                            lead_stage_id: leadStageId
                        }
                    }).done(function (res) {
                        Swal.fire({ icon: 'success', title: 'Sheet connected', text: res.message }).then(function () {
                            window.location.href = window.location.pathname + '?gdrive=1';
                        });
                    }).fail(function (xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not connect that sheet.';
                        Swal.fire({ icon: 'error', title: 'Could not connect', text: msg });
                    }).always(function () {
                        $btn.prop('disabled', false).html('<i class="fi fi-rr-download me-1"></i> Connect Sheet');
                    });
                });

                /* Disconnect / Sync now / Pause-Resume / Remove are all plain AJAX
                   calls, not form submits — none of them need to touch the main
                   Contact List (server-rendered) or the "last import" card, so
                   there's nothing a full page reload would buy here; updating
                   the modal in place keeps scroll position and avoids the
                   round trip entirely. Destructive ones confirm first since
                   they're easy to click by mistake. */
                function gdriveConfirm(title, html, onConfirm) {
                    Swal.fire({
                        title: title,
                        html: html,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, continue',
                        cancelButtonText: 'Cancel',
                        reverseButtons: true,
                        customClass: { confirmButton: 'btn btn-danger px-4 py-2 ms-2', cancelButton: 'btn btn-white px-4 py-2' },
                        buttonsStyling: false
                    }).then(function (result) {
                        if (result.isConfirmed) onConfirm();
                    });
                }

                function gdriveErrorMessage(xhr, fallback) {
                    return (xhr.responseJSON && xhr.responseJSON.message) || fallback;
                }

                $('#gdriveDisconnectBtn').on('click', function () {
                    var $btn = $(this);
                    gdriveConfirm(
                        'Disconnect Google Drive?',
                        'Sheets connected for auto-import will stop syncing.<br><span class="text-muted small">Contacts already imported are kept.</span>',
                        function () {
                            $btn.prop('disabled', true);
                            $.ajax({
                                url: '{{ route("admin.contact.google-drive.disconnect") }}',
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': csrfToken }
                            }).done(function (res) {
                                $('#gdriveConnectionCardBody').html(
                                    '<div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">' +
                                        '<div class="small text-muted">Connect your Google account to pick a sheet to import from.</div>' +
                                        '<a href="{{ route('admin.contact.google-drive.connect') }}" class="btn btn-sm btn-primary"><i class="fi fi-rr-plus me-1"></i> Connect Google Drive</a>' +
                                    '</div>'
                                );
                                $('#gdriveSheetsSection').remove();
                                Swal.fire({ icon: 'success', title: 'Disconnected', text: res.message, timer: 2000, showConfirmButton: false });
                            }).fail(function (xhr) {
                                Swal.fire({ icon: 'error', title: 'Could not disconnect', text: gdriveErrorMessage(xhr, 'Something went wrong.') });
                                $btn.prop('disabled', false);
                            });
                        }
                    );
                });

                $modal.on('click', '.gdrive-sync-btn', function () {
                    var $btn = $(this).prop('disabled', true);
                    $.ajax({ url: $btn.data('url'), method: 'POST', headers: { 'X-CSRF-TOKEN': csrfToken } })
                        .done(function (res) {
                            $btn.closest('tr').find('.gdrive-last-synced').text(res.last_synced_at || 'just now');
                            Swal.fire({ icon: 'success', title: 'Synced', text: res.message, timer: 2500, showConfirmButton: false });
                        })
                        .fail(function (xhr) {
                            Swal.fire({ icon: 'error', title: 'Sync failed', text: gdriveErrorMessage(xhr, 'Something went wrong.') });
                        })
                        .always(function () { $btn.prop('disabled', false); });
                });

                $modal.on('click', '.gdrive-toggle-btn', function () {
                    var $btn = $(this).prop('disabled', true);
                    $.ajax({ url: $btn.data('url'), method: 'PATCH', headers: { 'X-CSRF-TOKEN': csrfToken } })
                        .done(function (res) {
                            $btn.closest('tr').find('.gdrive-status-badge')
                                .removeClass('bg-success bg-secondary bg-danger')
                                .addClass(res.status === 'active' ? 'bg-success' : 'bg-secondary')
                                .text(res.status === 'active' ? 'Active' : 'Paused');
                            $btn.text(res.status === 'active' ? 'Pause' : 'Resume');
                        })
                        .fail(function (xhr) {
                            Swal.fire({ icon: 'error', title: 'Could not update', text: gdriveErrorMessage(xhr, 'Something went wrong.') });
                        })
                        .always(function () { $btn.prop('disabled', false); });
                });

                $modal.on('click', '.gdrive-destroy-btn', function () {
                    var $btn = $(this);
                    var url = $btn.data('url');
                    gdriveConfirm(
                        'Remove this sheet?',
                        'It stops syncing.<br><span class="text-muted small">Contacts already imported are kept.</span>',
                        function () {
                            $btn.prop('disabled', true);
                            $.ajax({ url: url, method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrfToken } })
                                .done(function () {
                                    $btn.closest('tr').remove();
                                    if ($('#gdriveSheetsTableWrap tbody tr').length === 0) {
                                        $('#gdriveSheetsTableWrap').hide();
                                        $('#gdriveSheetsEmpty').show();
                                    }
                                })
                                .fail(function (xhr) {
                                    Swal.fire({ icon: 'error', title: 'Could not remove', text: gdriveErrorMessage(xhr, 'Something went wrong.') });
                                    $btn.prop('disabled', false);
                                });
                        }
                    );
                });

                /* A full page redirect (OAuth connect/disconnect, save, sync, a
                   plain browser refresh) tears down the modal's DOM state, so
                   remember "the user had this open" in sessionStorage and
                   reopen it on the next load — same tab only, cleared once the
                   user actually closes it. */
                $modal.on('shown.bs.modal', function () {
                    try { sessionStorage.setItem(GDRIVE_OPEN_KEY, '1'); } catch (e) {}
                });
                $modal.on('hidden.bs.modal', function () {
                    try { sessionStorage.removeItem(GDRIVE_OPEN_KEY); } catch (e) {}
                });

                var wasOpen = false;
                try { wasOpen = sessionStorage.getItem(GDRIVE_OPEN_KEY) === '1'; } catch (e) {}

                var params = new URLSearchParams(window.location.search);
                if (params.get('gdrive') === '1' || wasOpen) {
                    bootstrap.Modal.getOrCreateInstance($modal[0]).show();

                    if (params.get('gdrive') === '1') {
                        params.delete('gdrive');
                        var qs = params.toString();
                        history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
                    }
                }
            })();
        });
    </script>

    {{-- ======== GOOGLE SHEETS IMPORT ========
         Connect a Google account once (Contacts page → the tenant Admin),
         then pick sheets through Google's own file Picker — the narrow
         drive.file scope only ever grants access to what is explicitly
         picked, so we never have to list the account's whole Drive
         ourselves. Each connected sheet's mapping step works exactly like
         the CSV Import's (same fields, same required Full Name + Phone), and
         sync:google-drive-sheets keeps importing new rows automatically.
         Connect/disconnect/save all round-trip through a full page redirect,
         which would normally close this modal — the script block below
         remembers "was open" in sessionStorage (and honours ?gdrive=1 from
         the server redirects) so it reopens itself after the reload. --}}
    <div class="modal fade" id="googleDriveModal" tabindex="-1" aria-labelledby="googleDriveModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0 pb-2">
                    <h6 class="modal-title fw-bold" id="googleDriveModalLabel">Sync from Google Sheets</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-1">
                    <p class="text-muted small mb-3">Connect a sheet to import its contacts now and keep pulling in new rows automatically — no re-uploading needed.</p>

                    <div class="gdrive-connection-card mb-3">
                        <div id="gdriveConnectionCardBody">
                            @if($driveConnection)
                                <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                                    <div>
                                        <div class="fw-semibold small">Connected as {{ $driveConnection->google_email }}</div>
                                        @if($driveConnection->needsReauth())
                                            <div class="text-danger small">Access expired — reconnect to keep syncing.</div>
                                        @else
                                            <div class="text-muted small">New rows added to a connected sheet import automatically.</div>
                                        @endif
                                    </div>
                                    <div class="d-flex gap-2">
                                        @if($driveConnection->needsReauth())
                                            <a href="{{ route('admin.contact.google-drive.connect') }}" class="btn btn-sm btn-primary">Reconnect</a>
                                        @endif
                                        @if(auth()->user()->hasRole('Admin'))
                                            <button type="button" class="btn btn-sm btn-outline-danger" id="gdriveDisconnectBtn">Disconnect</button>
                                        @endif
                                    </div>
                                </div>
                            @else
                                <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                                    <div class="small text-muted">Connect your Google account to pick a sheet to import from.</div>
                                    @if(auth()->user()->hasRole('Admin'))
                                        <a href="{{ route('admin.contact.google-drive.connect') }}" class="btn btn-sm btn-primary">
                                            <i class="fi fi-rr-plus me-1"></i> Connect Google Drive
                                        </a>
                                    @else
                                        <span class="small text-muted">Ask your admin to connect Google Drive.</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>

                    @if($driveConnection)
                        <div id="gdriveSheetsSection">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="fw-semibold small">Connected sheets</div>
                            <button type="button" class="btn btn-sm btn-white border" id="gdriveAddSheetBtn">
                                <i class="fi fi-rr-plus me-1"></i> Add Sheet
                            </button>
                        </div>

                        <div id="gdriveSheetsEmpty" class="small text-muted mb-2" style="{{ $sheetImports->isEmpty() ? '' : 'display:none' }}">No sheet connected yet.</div>
                        <div id="gdriveSheetsTableWrap" class="ct-import-map-wrap mb-2" style="{{ $sheetImports->isEmpty() ? 'display:none' : '' }}">
                            <table class="table table-sm ct-import-map-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Sheet</th>
                                        <th>Status</th>
                                        <th>Last synced</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($sheetImports as $si)
                                        <tr data-sheet-row="{{ $si->id }}">
                                            <td>
                                                <div class="fw-semibold">{{ $si->spreadsheet_name }}</div>
                                                <div class="text-muted small">{{ $si->sheet_tab }}</div>
                                            </td>
                                            <td>
                                                <span class="badge gdrive-status-badge {{ $si->status === 'active' ? 'bg-success' : ($si->status === 'paused' ? 'bg-secondary' : 'bg-danger') }}">
                                                    {{ $si->status === 'active' ? 'Active' : ($si->status === 'paused' ? 'Paused' : 'Error') }}
                                                </span>
                                            </td>
                                            <td class="small text-muted gdrive-last-synced">
                                                {{ $si->last_synced_at?->diffForHumans() ?? 'Not synced yet' }}
                                            </td>
                                            <td class="text-end">
                                                <div class="d-flex gap-1 justify-content-end">
                                                    <button type="button" class="btn btn-sm btn-white border gdrive-sync-btn" title="Sync now"
                                                        data-url="{{ route('admin.contact.google-drive.sync', $si) }}">
                                                        <i class="fi fi-rr-refresh"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-white border gdrive-toggle-btn"
                                                        data-url="{{ route('admin.contact.google-drive.toggle', $si) }}">
                                                        {{ $si->status === 'active' ? 'Pause' : 'Resume' }}
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-danger gdrive-destroy-btn" title="Remove"
                                                        data-url="{{ route('admin.contact.google-drive.destroy', $si) }}">
                                                        <i class="fi fi-rr-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Shown once a sheet has been picked through the Google Picker. --}}
                        <div id="gdriveMappingStep" class="d-none mt-3">
                            <p class="text-muted small mb-2">
                                Matching columns from <strong id="gdriveMappingSheetName"></strong>. We've
                                pre-filled a guess for columns we recognise — change any of them, and leave a
                                column as <strong>"Don't import"</strong> to skip it.
                            </p>

                            <div class="mb-2" id="gdriveTabPickerWrap" style="display:none;">
                                <label class="form-label small fw-semibold">Sheet tab</label>
                                <select class="form-select form-select-sm" id="gdriveTabSelect"></select>
                            </div>

                            <div class="ct-import-map-wrap">
                                <table class="table table-sm ct-import-map-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>Column in your sheet</th>
                                            <th>Sample data</th>
                                            <th>Maps to</th>
                                        </tr>
                                    </thead>
                                    <tbody id="gdriveMappingBody"></tbody>
                                </table>
                            </div>

                            <div class="mt-3">
                                <label class="form-label small fw-semibold mb-1" for="gdriveTagsInput">
                                    Tag these contacts <span class="text-muted fw-normal">(optional)</span>
                                </label>
                                <select class="form-control" id="gdriveTagsInput" multiple="multiple">
                                    @foreach ($tags as $tag)
                                        <option value="{{ $tag->name }}">{{ $tag->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- With no pipeline yet (a new company has none) the switch
                                 stays, disabled, with a hint — same as the CSV Import. --}}
                            <div class="mt-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="gdriveCreateLead" @disabled($pipelines->isEmpty())>
                                    <label class="form-check-label small fw-semibold" for="gdriveCreateLead">
                                        Also create a Lead for each imported contact
                                    </label>
                                </div>
                                @if($pipelines->isEmpty())
                                    @include('admin.contact.partials.no_pipeline_hint')
                                @else
                                    <div class="row g-2 mt-1 d-none" id="gdriveLeadFields">
                                        <div class="col-6">
                                            <label class="form-label small fw-semibold mb-1" for="gdriveLeadPipeline">Pipeline</label>
                                            <select class="form-select form-select-sm" id="gdriveLeadPipeline">
                                                <option value="">Select Pipeline</option>
                                                @foreach ($pipelines as $pipeline)
                                                    <option value="{{ $pipeline->id }}">{{ $pipeline->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small fw-semibold mb-1" for="gdriveLeadStage">Stage</label>
                                            <select class="form-select form-select-sm" id="gdriveLeadStage" disabled>
                                                <option value="">Select Stage</option>
                                            </select>
                                        </div>
                                    </div>
                                    <p class="text-muted small mb-0 mt-1">New leads land in the stage you pick here — new rows that sync in later get one too.</p>
                                @endif
                            </div>

                            <div class="mt-3">
                                <div class="form-label small fw-semibold mb-1">When a phone number already exists</div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="gdrive_on_duplicate" value="skip" id="gdriveDupSkip" checked>
                                    <label class="form-check-label small" for="gdriveDupSkip">Skip the row</label>
                                </div>
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="radio" name="gdrive_on_duplicate" value="update" id="gdriveDupUpdate">
                                    <label class="form-check-label small" for="gdriveDupUpdate">Fill in the existing contact</label>
                                </div>
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="radio" name="gdrive_on_duplicate" value="create" id="gdriveDupCreate">
                                    <label class="form-check-label small" for="gdriveDupCreate">Create a second contact</label>
                                </div>
                            </div>

                            <div class="ct-import-note mt-3">
                                <i class="fi fi-rr-info"></i>
                                <span><strong>Full Name</strong> and <strong>Phone</strong> must be mapped. New rows
                                    added to the sheet later import automatically.</span>
                            </div>

                            <div class="d-flex justify-content-end gap-2 mt-3">
                                <button type="button" class="btn btn-sm btn-white" id="gdriveMappingCancel">Cancel</button>
                                <button type="button" class="btn btn-sm btn-primary" id="gdriveMappingSave">
                                    <i class="fi fi-rr-download me-1"></i> Connect Sheet
                                </button>
                            </div>
                        </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="customizeColumnsModal" tabindex="-1" aria-labelledby="customizeColumnsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0 pb-0">
                    <h6 class="modal-title fw-bold" id="customizeColumnsModalLabel">Customize Columns</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Select columns to display in the list.</p>
                    <div class="d-flex flex-column gap-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="0" id="col_name" checked disabled>
                            <label class="form-check-label small fw-medium" for="col_name">Name</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="1" id="col_email">
                            <label class="form-check-label small fw-medium" for="col_email">Email</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="2" id="col_phone">
                            <label class="form-check-label small fw-medium" for="col_phone">Phone</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="3" id="col_pan">
                            <label class="form-check-label small fw-medium" for="col_pan">Pan No</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="4" id="col_adhaar">
                            <label class="form-check-label small fw-medium" for="col_adhaar">Adhaar No</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="5" id="col_type">
                            <label class="form-check-label small fw-medium" for="col_type">Contact Type</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="6" id="col_source">
                            <label class="form-check-label small fw-medium" for="col_source">Source</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="7" id="col_tags">
                            <label class="form-check-label small fw-medium" for="col_tags">Tags</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="8" id="col_leads">
                            <label class="form-check-label small fw-medium" for="col_leads">Leads</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="9" id="col_transport">
                            <label class="form-check-label small fw-medium" for="col_transport">Transport</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="10" id="col_destination">
                            <label class="form-check-label small fw-medium" for="col_destination">Destination</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="11" id="col_creator">
                            <label class="form-check-label small fw-medium" for="col_creator">Created By</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="12" id="col_created_at">
                            <label class="form-check-label small fw-medium" for="col_created_at">Created At</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input column-toggle" type="checkbox" data-column="13" id="col_action" checked disabled>
                            <label class="form-check-label small fw-medium" for="col_action">Action</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-sm btn-primary w-100" data-bs-dismiss="modal">Done</button>
                </div>
            </div>
        </div>
    </div>
@endpush
@endsection
