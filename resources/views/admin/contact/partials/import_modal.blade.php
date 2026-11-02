{{-- The Import Contacts dialog, shared by the Contacts page and the Data
     Source page. Needs $tags and $lastImport; on the Contacts page also
     $pipelines (with stages) for the optional "Also create a Lead" step.

     The Data Source page passes `datasourceStages` (its pipeline's stages) and
     `datasourcePipelineId`: the dialog then asks which stage the contacts go
     into instead of offering a lead, and both import and revert send the user
     back to that page. --}}
@php
    $datasourceStages = $datasourceStages ?? null;
    $datasourcePipelineId = $datasourcePipelineId ?? null;
@endphp

@push('css')
    <style>
        /* ── Import Contacts dialog ──────────────────────────────────
           The Contacts page's Google Sheets dialog reuses these classes too. */
        .ct-import-sample {
            display: flex; align-items: center; gap: 0.6rem;
            padding: 0.6rem 0.75rem; border: 1px dashed var(--bs-border-color);
            border-radius: 8px; text-decoration: none; font-size: 0.78rem;
            color: var(--bs-body-color); background: var(--bs-tertiary-bg, transparent);
        }
        .ct-import-sample:hover { border-color: var(--bs-primary); color: var(--bs-primary); }
        .ct-import-sample > i { font-size: 1.05rem; color: #16a34a; }
        .ct-import-sample .text-muted { font-size: 0.72rem; }
        .ct-import-note {
            display: flex; align-items: flex-start; gap: 0.45rem;
            font-size: 0.72rem; color: var(--bs-secondary-color);
            background: var(--bs-tertiary-bg, rgba(var(--bs-primary-rgb), 0.05));
            border-radius: 6px; padding: 0.5rem 0.6rem;
        }
        .ct-import-note > i { color: var(--bs-primary); margin-top: 1px; }
        .ct-import-note code { font-size: 0.7rem; color: var(--bs-primary); background: transparent; padding: 0; }
        .ct-import-revert {
            border-top: 1px solid var(--bs-border-color);
            padding: 0.8rem 1rem; background: var(--bs-tertiary-bg, transparent);
            border-bottom-left-radius: var(--bs-modal-border-radius);
            border-bottom-right-radius: var(--bs-modal-border-radius);
        }
        .ct-import-map-wrap {
            max-height: 360px; overflow-y: auto; overflow-x: auto;
            border: 1px solid var(--bs-border-color); border-radius: 8px;
        }
        .ct-import-map-table { margin-bottom: 0; font-size: 0.78rem; }
        .ct-import-map-table thead th {
            position: sticky; top: 0; background: var(--bs-body-bg); font-size: 0.68rem;
            text-transform: uppercase; letter-spacing: 0.03em; color: var(--bs-secondary-color);
            border-bottom: 1px solid var(--bs-border-color); z-index: 1; white-space: nowrap;
        }
        .ct-import-map-table td { vertical-align: middle; }
        .ct-import-map-sample {
            max-width: 220px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .ct-import-map-select { min-width: 175px; font-size: 0.78rem; }
    </style>
@endpush

@push('scripts')
    {{-- ======== IMPORT CONTACTS ========
         Step 1: pick a file. Step 2: match each of its columns to a contact
         field — nothing is guessed at import time, so a sheet in any column
         layout works as long as its columns are pointed at the right fields.
         Every contact created here is stamped with an import batch, so the
         last import can be undone below. --}}
    <div class="modal fade" id="importContactsModal" tabindex="-1" aria-labelledby="importContactsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0 pb-2">
                    <h6 class="modal-title fw-bold" id="importContactsModalLabel">Import Contacts</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="{{ route('admin.contact.import.store') }}" method="POST" enctype="multipart/form-data" id="importContactsForm">
                    @csrf
                    <input type="hidden" name="token" id="importToken">
                    <input type="hidden" name="extension" id="importExtension">
                    <input type="hidden" name="file_name" id="importFileNameField">
                    <input type="hidden" name="mapping" id="importMappingField">

                    {{-- STEP 1 — choose the file --}}
                    <div class="modal-body pt-1" id="importStepUpload">
                        <p class="text-muted small mb-3">
                            Upload a <strong>.csv</strong> or <strong>.xlsx</strong> file in
                            <strong>any column layout</strong> — the next step lets you match each of its
                            columns to a contact field, so the sheet does not need to use our column names
                            at all.
                        </p>

                        <a href="{{ route('admin.contact.import.sample') }}" class="ct-import-sample mb-3">
                            <i class="fi fi-rr-file-download"></i>
                            <span>
                                <span class="d-block fw-semibold">Download sample file</span>
                                <span class="d-block text-muted">See a file already in a ready-to-map format</span>
                            </span>
                        </a>

                        <label class="form-label small fw-semibold" for="importContactsFile">Choose file</label>
                        <input type="file" id="importContactsFile" class="form-control form-control-sm" accept=".csv,.xlsx,.txt">
                        <div class="form-text small">Maximum 10 MB.</div>

                        @if($datasourceStages !== null)
                            <div class="mt-3">
                                <label class="form-label small fw-semibold mb-1" for="importDatasourceStage">Add to stage</label>
                                <select class="form-select form-select-sm" id="importDatasourceStage" name="datasource_stage_id">
                                    @foreach ($datasourceStages as $stage)
                                        <option value="{{ $stage->id }}">{{ $stage->name }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text small">
                                    Every new contact from this file lands in this stage. Importing does not run
                                    the stage's automation rules (WhatsApp, email, SMS) — moving a contact to a
                                    stage afterwards still does.
                                </div>
                            </div>
                        @endif

                        {{-- Tags this batch, not the sheet's own columns — so the contacts
                             a file brings in can be filtered back out again later, even if
                             the sheet has no tag information of its own. --}}
                        <div class="mt-3">
                            <label class="form-label small fw-semibold mb-1" for="importTagsInput">
                                Tag these contacts <span class="text-muted fw-normal">(optional)</span>
                            </label>
                            <select class="form-control" id="importTagsInput" name="tags[]" multiple="multiple">
                                @foreach ($tags as $tag)
                                    <option value="{{ $tag->name }}">{{ $tag->name }}</option>
                                @endforeach
                            </select>
                            <div class="form-text small">
                                Pick an existing tag or type a new one and press Enter — every contact this
                                file creates or updates gets it, so you can filter them out on the contact
                                list afterwards.
                            </div>
                        </div>

                        {{-- Not offered on the Data Source page: a contact with a lead
                             drops off the Data Source board. With no pipeline yet (a new
                             company has none) the switch stays, disabled, with a hint. --}}
                        @if($datasourceStages === null)
                            <div class="mt-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="importCreateLead" name="create_lead" value="1" @disabled($pipelines->isEmpty())>
                                    <label class="form-check-label small fw-semibold" for="importCreateLead">
                                        Also create a Lead for each imported contact
                                    </label>
                                </div>
                                @if($pipelines->isEmpty())
                                    @include('admin.contact.partials.no_pipeline_hint')
                                @else
                                    <div class="row g-2 mt-1 d-none" id="importLeadFields">
                                        <div class="col-6">
                                            <label class="form-label small fw-semibold mb-1" for="importLeadPipeline">Pipeline</label>
                                            <select class="form-select form-select-sm" id="importLeadPipeline" name="lead_pipeline_id">
                                                <option value="">Select Pipeline</option>
                                                @foreach ($pipelines as $pipeline)
                                                    <option value="{{ $pipeline->id }}">{{ $pipeline->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small fw-semibold mb-1" for="importLeadStage">Stage</label>
                                            <select class="form-select form-select-sm" id="importLeadStage" name="lead_stage_id" disabled>
                                                <option value="">Select Stage</option>
                                            </select>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endif

                        {{-- What happens to a row whose phone is already on a contact.
                             "Update" is how a thin contact gets its address, transport
                             and the rest filled in from the sheet. --}}
                        <div class="mt-3">
                            <div class="form-label small fw-semibold mb-1">When a phone number already exists</div>

                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="on_duplicate" value="skip" id="onDuplicateSkip" checked>
                                <label class="form-check-label small" for="onDuplicateSkip">
                                    Skip the row
                                    <span class="d-block text-muted">Leaves the existing contact exactly as it is.</span>
                                </label>
                            </div>

                            <div class="form-check mt-1">
                                <input class="form-check-input" type="radio" name="on_duplicate" value="update" id="onDuplicateUpdate">
                                <label class="form-check-label small" for="onDuplicateUpdate">
                                    Fill in the existing contact
                                    <span class="d-block text-muted">
                                        Writes only the fields that are still empty, and adds any phone, email,
                                        branding, note or company it does not have. Nothing already filled in is
                                        overwritten — and these edits are <strong>not</strong> undone by Revert.
                                        @if($datasourceStages !== null)
                                            A contact that is not in any data-source stage yet is placed in the
                                            stage chosen above; one already in a stage stays where it is.
                                        @endif
                                    </span>
                                </label>
                            </div>

                            <div class="form-check mt-1">
                                <input class="form-check-input" type="radio" name="on_duplicate" value="create" id="onDuplicateCreate">
                                <label class="form-check-label small" for="onDuplicateCreate">
                                    Create a second contact
                                    <span class="d-block text-muted">Imports the row as a new contact regardless.</span>
                                </label>
                            </div>
                        </div>

                        <div class="ct-import-note mt-3">
                            <i class="fi fi-rr-info"></i>
                            <span>Phone numbers are cleaned automatically — <code>p:+919993332224</code> is stored as <code>9993332224</code>.</span>
                        </div>

                        <div class="ct-import-note mt-2">
                            <i class="fi fi-rr-info"></i>
                            <span>A <code>Source</code>, <code>Contact Type</code>, <code>Transport</code> or
                                <code>Branding</code> value the sheet uses that your list does not have yet is
                                created automatically.</span>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0" id="importStepUploadFooter">
                        <button type="button" class="btn btn-sm btn-white" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-sm btn-primary" id="importContactsContinue">
                            Continue <i class="fi fi-rr-arrow-small-right ms-1"></i>
                        </button>
                    </div>

                    {{-- STEP 2 — map each column to a contact field --}}
                    <div class="modal-body pt-1 d-none" id="importStepMapping">
                        <p class="text-muted small mb-2">
                            Matching columns from <strong id="importMappingFileName"></strong>. We've
                            pre-filled a guess for columns we recognise — change any of them, and leave a
                            column as <strong>"Don't import"</strong> to skip it.
                        </p>
                        <div class="ct-import-map-wrap">
                            <table class="table table-sm ct-import-map-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Column in your file</th>
                                        <th>Sample data</th>
                                        <th>Maps to</th>
                                    </tr>
                                </thead>
                                <tbody id="importMappingBody"></tbody>
                            </table>
                        </div>
                        <div class="ct-import-note mt-2">
                            <i class="fi fi-rr-info"></i>
                            <span><strong>Full Name</strong> and <strong>Phone</strong> must be mapped. The
                                company block only imports when <strong>Company Name</strong> is mapped.</span>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0 d-none" id="importStepMappingFooter">
                        <button type="button" class="btn btn-sm btn-white" id="importContactsBack">
                            <i class="fi fi-rr-arrow-small-left me-1"></i> Back
                        </button>
                        <button type="submit" class="btn btn-sm btn-primary" id="importContactsSubmit">
                            <i class="fi fi-rr-download me-1"></i> Import Contacts
                        </button>
                    </div>
                </form>

                {{-- Undo the most recent import that still has contacts to remove. --}}
                <div class="ct-import-revert">
                    @if($lastImport)
                        <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
                            <div class="small">
                                <div class="fw-semibold">Last import</div>
                                <div class="text-muted">
                                    {{ $lastImport->file_name ?: 'Uploaded file' }} —
                                    {{ $lastImport->imported_count }} contact{{ $lastImport->imported_count === 1 ? '' : 's' }}{{ $lastImport->datasourceStage ? ' into the '.$lastImport->datasourceStage->name.' data-source stage' : '' }},
                                    {{ $lastImport->created_at->format('d M Y, h:i A') }}
                                </div>
                                @if($lastImport->updated_count)
                                    <div class="text-muted">
                                        It also filled in {{ $lastImport->updated_count }} existing
                                        contact{{ $lastImport->updated_count === 1 ? '' : 's' }} — those stay as they are.
                                    </div>
                                @endif
                            </div>
                            @can('contact.delete')
                                <form action="{{ route('admin.contact.import.revert') }}" method="POST" id="revertImportForm">
                                    @csrf
                                    <input type="hidden" name="batch_id" value="{{ $lastImport->id }}">
                                    @if($datasourcePipelineId)
                                        <input type="hidden" name="datasource_pipeline_id" value="{{ $datasourcePipelineId }}">
                                    @endif
                                    <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-count="{{ $lastImport->imported_count }}">
                                        <i class="fi fi-rr-undo me-1"></i> Revert Last Import
                                    </button>
                                </form>
                            @endcan
                        </div>
                    @else
                        <div class="small text-muted">
                            <i class="fi fi-rr-undo me-1"></i> No import to revert yet. After importing, an undo button appears here.
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <script>
        $(function () {
            /* ── Import Contacts ────────────────────────────────────────
               Step 1 uploads the file to /contacts/import/preview (AJAX) and
               gets back its header row, a few sample rows and a best-guess
               mapping. Step 2 lets the user confirm or correct that mapping,
               then does a normal form POST to /contacts/import — the server
               reads the file back by the token step 1 stashed it under, so
               the bytes are only uploaded once, and redirects back with a
               summary. Guard against double-submits, since a large sheet
               takes a few seconds and a second POST would import it twice. */
            (function initContactImport() {
                var $modal = $('#importContactsModal');
                if (!$modal.length) return;

                var $form = $('#importContactsForm');
                var fileInput = document.getElementById('importContactsFile');
                var $continueBtn = $('#importContactsContinue');
                var $backBtn = $('#importContactsBack');
                var $submitBtn = $('#importContactsSubmit');
                var csrfMeta = document.querySelector('meta[name="csrf-token"]');
                var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

                var preview = null; // { token, extension, file_name, headers, rows, suggestions, fields }

                var $tagsInput = $('#importTagsInput');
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
                // Empty on the Data Source page, which has no lead step.
                var importPipelineStages = {{ Illuminate\Support\Js::from($datasourceStages === null
                    ? $pipelines->mapWithKeys(fn ($p) => [$p->id => $p->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])])
                    : []) }};

                $modal.on('change', '#importLeadPipeline', function () {
                    var pipelineId = $(this).val();
                    var $stageSelect = $('#importLeadStage').empty().append('<option value="">Select Stage</option>');
                    if (pipelineId && importPipelineStages[pipelineId]) {
                        $.each(importPipelineStages[pipelineId], function (i, stage) {
                            $stageSelect.append($('<option>').val(stage.id).text(stage.name));
                        });
                        $stageSelect.prop('disabled', false);
                    } else {
                        $stageSelect.prop('disabled', true);
                    }
                });

                $modal.on('change', '#importCreateLead', function () {
                    $('#importLeadFields').toggleClass('d-none', ! this.checked);
                });

                function showStep(step) {
                    var upload = step === 'upload';
                    $('#importStepUpload').toggleClass('d-none', !upload);
                    $('#importStepUploadFooter').toggleClass('d-none', !upload);
                    $('#importStepMapping').toggleClass('d-none', upload);
                    $('#importStepMappingFooter').toggleClass('d-none', upload);
                }

                function resetWizard() {
                    showStep('upload');
                    fileInput.value = '';
                    $('#importMappingBody').empty();
                    $('#importToken, #importExtension, #importFileNameField, #importMappingField').val('');
                    $continueBtn.prop('disabled', false).html('Continue <i class="fi fi-rr-arrow-small-right ms-1"></i>');
                    if ($tagsInput.length && $.fn.select2) $tagsInput.val(null).trigger('change');
                    $('#importCreateLead').prop('checked', false);
                    $('#importLeadFields').addClass('d-none');
                    $('#importLeadPipeline').val('');
                    $('#importLeadStage').empty().append('<option value="">Select Stage</option>').prop('disabled', true);
                    preview = null;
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
                    $('#importMappingFileName').text(preview.file_name || 'your file');

                    var $body = $('#importMappingBody').empty();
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
                            .addClass('form-select form-select-sm ct-import-map-select')
                            .attr('data-index', index)
                            .html(fieldOptionsHtml(preview.suggestions[index] || ''));
                        $row.append($('<td>').append($select));
                        $body.append($row);
                    });
                }

                $continueBtn.on('click', function () {
                    if (!fileInput.files.length) {
                        Swal.fire({ icon: 'warning', title: 'Choose a file', text: 'Pick a .csv or .xlsx file to continue.' });
                        return;
                    }

                    var fd = new FormData();
                    fd.append('file', fileInput.files[0]);

                    $continueBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Reading file...');

                    $.ajax({
                        url: '{{ route("admin.contact.import.preview") }}',
                        method: 'POST',
                        data: fd,
                        processData: false,
                        contentType: false,
                        headers: { 'X-CSRF-TOKEN': csrfToken }
                    }).done(function (res) {
                        preview = res;
                        $('#importToken').val(res.token);
                        $('#importExtension').val(res.extension);
                        $('#importFileNameField').val(res.file_name);
                        renderMapping();
                        showStep('mapping');
                    }).fail(function (xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not read that file. Check the format and try again.';
                        Swal.fire({ icon: 'error', title: 'Could not read file', text: msg });
                    }).always(function () {
                        $continueBtn.prop('disabled', false).html('Continue <i class="fi fi-rr-arrow-small-right ms-1"></i>');
                    });
                });

                $backBtn.on('click', function () {
                    showStep('upload');
                });

                $modal.on('hidden.bs.modal', resetWizard);

                $form.on('submit', function (e) {
                    if (!preview) {
                        e.preventDefault(); // step 1 has no submit button; this only guards a stray Enter key
                        return;
                    }

                    var mapping = {};
                    var hasName = false, hasPhone = false;
                    // Scoped to this form: the Contacts page's Google Sheets
                    // dialog builds selects with the same class.
                    $form.find('.ct-import-map-select').each(function () {
                        var val = $(this).val();
                        if (!val) return;
                        mapping[$(this).data('index')] = val;
                        if (val === 'name') hasName = true;
                        if (val === 'phone_1') hasPhone = true;
                    });

                    if (!hasName || !hasPhone) {
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'Map the required columns',
                            text: 'Map a column to Full Name and a column to Phone before importing.'
                        });
                        return;
                    }

                    if ($('#importCreateLead').is(':checked') && (!$('#importLeadPipeline').val() || !$('#importLeadStage').val())) {
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'Choose a pipeline and stage',
                            text: 'Pick where new leads should land, or turn off "Also create a Lead".'
                        });
                        return;
                    }

                    var $dsStage = $('#importDatasourceStage');
                    if ($dsStage.length && !$dsStage.val()) {
                        e.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'Choose a stage',
                            text: 'Pick the data-source stage the imported contacts should go into.'
                        });
                        return;
                    }

                    $('#importMappingField').val(JSON.stringify(mapping));
                    $submitBtn
                        .prop('disabled', true)
                        .html('<span class="spinner-border spinner-border-sm me-1"></span> Importing...');
                });

                /* Reverting deletes contacts, so confirm with the row count first. */
                $('#revertImportForm').on('submit', function (e) {
                    var form = this;
                    if ($(form).data('confirmed')) return;
                    e.preventDefault();

                    var count = $(form).find('button[type="submit"]').data('count');
                    Swal.fire({
                        title: 'Revert the last import?',
                        html: 'This removes the <strong>' + count + '</strong> contact' + (count === 1 ? '' : 's') +
                              ' created by that file.<br><span class="text-muted small">Contacts that already have a lead attached are kept.</span>',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, revert it',
                        cancelButtonText: 'No, keep them',
                        reverseButtons: true,
                        customClass: {
                            confirmButton: 'btn btn-danger px-4 py-2 ms-2',
                            cancelButton: 'btn btn-white px-4 py-2'
                        },
                        buttonsStyling: false
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            $(form).data('confirmed', true);
                            form.submit();
                        }
                    });
                });
            })();
        });
    </script>
@endpush
