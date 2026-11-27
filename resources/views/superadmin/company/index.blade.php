@extends('superadmin.layouts.superadmin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div class="clearfix">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item">
                        <a href="{{ route('superadmin.dashboard') }}">
                            <i class="fi fi-rr-home"></i> Home
                        </a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">Companies</li>
                </ol>
            </nav>
        </div>
        <a href="{{ route('superadmin.company.create') }}" class="btn btn-primary waves-effect waves-light">
            <i class="fi fi-rr-plus me-1"></i> Add Company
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
                    <h6 class="card-title mb-0">Company List</h6>
                </div>
                <div class="card-body p-0 pb-2">
                    <table id="dt_companies" class="table display">
                        <thead class="table-light">
                            <tr>
                                <th class="minw-100px ps-3">ID</th>
                                <th class="minw-200px">Company Name</th>
                                <th class="minw-200px">Email</th>
                                <th class="minw-150px">Phone</th>
                                <th class="minw-150px">Registered Date</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($companies as $company)
                                <tr>
                                    <td class="ps-3">{{ $company->id }}</td>
                                    <td>
                                        <div class="d-flex align-items-center mw-175px">
                                            <div class="avatar avatar-xxs rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold"
                                                style="font-size: 10px;">
                                                {{ substr($company->name, 0, 1) }}
                                            </div>
                                            <div class="ms-2 me-auto fw-semibold">{{ $company->name }}
                                                @if ($del = $deletions[$company->id] ?? null)
                                                    @php($cls = ['approved' => 'bg-danger', 'pending_approval' => 'bg-warning text-dark', 'backing_up' => 'bg-info', 'failed' => 'bg-secondary'][$del->status] ?? 'bg-secondary')
                                                    <div><span class="badge {{ $cls }} fw-normal" style="font-size:10.5px;">Delete: {{ $del->statusLabel() }}</span></div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>{{ $company->email }}</td>
                                    <td>{{ $company->phone ?? 'N/A' }}</td>
                                    <td>{{ $company->created_at->format('d M Y') }}</td>
                                    <td>
                                        <div class="d-flex align-items-center justify-content-end gap-2 px-2">
                                            <a href="{{ route('superadmin.company.login-as', $company->id) }}"
                                                class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                                title="Login as Company">
                                                <i class="fi fi-rr-sign-in-alt"></i>
                                            </a>

                                            <a href="https://helper.setucrm.com/?{{ http_build_query(array_filter(['helper_token' => $company->helper_token, 'company_name' => $company->name], 'strlen')) }}" target="_blank" rel="noopener noreferrer"
                                                class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                                title="Open SetuCRM Helper">
                                                <i class="fi fi-rr-headset"></i>
                                            </a>

                                            <a href="{{ route('superadmin.company.edit', $company->id) }}"
                                                class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
                                                title="Edit Company">
                                                <i class="fi fi-rr-pencil"></i>
                                            </a>

                                            @php($del = $deletions[$company->id] ?? null)
                                            @if ($del && $del->status === \App\Models\CompanyDeletionRequest::APPROVED)
                                                {{-- Step 4: approved → final delete (type DELETE again) --}}
                                                <a href="{{ $del->reviewUrl() }}" class="btn btn-white btn-sm btn-shadow waves-effect text-nowrap" title="Review the approved delete">Review</a>
                                                <button type="button" class="btn btn-danger btn-sm waves-effect js-company-delete text-nowrap"
                                                    data-mode="final" data-name="{{ $company->name }}"
                                                    data-action="{{ route('superadmin.company-deletions.final', $del->id) }}" title="Final delete">
                                                    <i class="fi fi-rr-trash me-1"></i> Final delete
                                                </button>
                                            @elseif ($del && in_array($del->status, [\App\Models\CompanyDeletionRequest::PENDING, \App\Models\CompanyDeletionRequest::BACKING_UP], true))
                                                {{-- Steps 2–3: waiting for a super admin to approve from the email --}}
                                                <a href="{{ $del->reviewUrl() }}" class="btn btn-warning btn-sm waves-effect text-nowrap" title="Review and approve the delete request">
                                                    <i class="fi fi-rr-time-quarter-to me-1"></i> Review delete
                                                </a>
                                            @else
                                                {{-- Step 1: request the delete (type DELETE) --}}
                                                <button type="button" class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger js-company-delete"
                                                    data-mode="request" data-name="{{ $company->name }}"
                                                    data-action="{{ route('superadmin.company-deletions.store', $company->id) }}" title="Delete Company">
                                                    <i class="fi fi-rr-trash"></i>
                                                </button>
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

    {{-- "Type DELETE" popup, used for both the delete request and the final delete. --}}
    <div class="modal fade" id="companyDeleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content" id="companyDeleteForm">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title text-danger"><i class="fi fi-rr-triangle-warning me-1"></i> <span id="cdTitle">Delete company</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="cdRequestText">
                        <p class="mb-2">You are requesting to delete <b class="cd-name"></b>.</p>
                        <ul class="small text-muted ps-3 mb-3">
                            <li>The company is <b>not deleted now</b>.</li>
                            <li>All its data is backed up first.</li>
                            <li>A warning email with an approval link goes to the SetuCRM super admin.</li>
                            <li>After approval, use <b>Final delete</b> in this list to delete it.</li>
                        </ul>
                        <label class="form-label small">Reason (optional)</label>
                        <textarea name="reason" class="form-control mb-3" rows="2" maxlength="1000" placeholder="Why is this company being deleted?"></textarea>
                    </div>
                    <div id="cdFinalText" style="display:none;">
                        <p class="mb-2">This <b>permanently deletes</b> <b class="cd-name"></b>. The delete was approved and the backup is kept.</p>
                        <p class="small text-danger mb-3">This cannot be undone from the screen.</p>
                    </div>
                    <label class="form-label">Type <b>DELETE</b> to confirm</label>
                    <input type="text" name="confirm" id="cdConfirm" class="form-control" autocomplete="off" placeholder="DELETE">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger" id="cdSubmit" disabled>Request delete</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        var modalEl = document.getElementById('companyDeleteModal');
        var form = document.getElementById('companyDeleteForm');
        var input = document.getElementById('cdConfirm');
        var submit = document.getElementById('cdSubmit');
        document.querySelectorAll('.js-company-delete').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var finalStep = btn.dataset.mode === 'final';
                form.action = btn.dataset.action;
                form.querySelectorAll('.cd-name').forEach(function (el) { el.textContent = btn.dataset.name; });
                document.getElementById('cdTitle').textContent = finalStep ? 'Final delete' : 'Delete company';
                document.getElementById('cdRequestText').style.display = finalStep ? 'none' : '';
                document.getElementById('cdFinalText').style.display = finalStep ? '' : 'none';
                submit.textContent = finalStep ? 'Delete permanently' : 'Request delete';
                input.value = ''; submit.disabled = true;
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                setTimeout(function () { input.focus(); }, 300);
            });
        });
        input.addEventListener('input', function () { submit.disabled = input.value !== 'DELETE'; });
        form.addEventListener('submit', function (e) {
            if (input.value !== 'DELETE') { e.preventDefault(); return; }
            submit.disabled = true;
            submit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Working…';
        });
    })();
</script>
@endpush


@push('scripts')
    <script>
        $(document).ready(function() {
            if ($('#dt_companies').length) {
                $('#dt_companies').DataTable({
                    searching: true,
                    pageLength: 10,
                    lengthChange: false,
                    info: true,
                    paging: true,
                    language: {
                        search: "",
                        searchPlaceholder: 'Search Companies...',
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
