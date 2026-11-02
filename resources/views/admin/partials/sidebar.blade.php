    <style>
    /* Marks a pipeline sitting in vacation mode. Defined here rather than on
       the pipeline page because the sidebar renders on every screen, and the
       whole point of the marker is to be visible from wherever you are. */
    .menu-item .vacation-dot {
        color: #f59e0b;
        font-size: 10px;
        margin-left: 4px;
        vertical-align: middle;
    }

    /* ============ Pipeline Responsibles multi-select ============ */
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple {
        min-height: 36px;
        border: 1px solid var(--bs-border-color);
        border-radius: 8px;
        background: var(--bs-body-bg);
        padding: 2px 4px;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .pipeline-responsibles-wrap .select2-container--default.select2-container--focus .select2-selection--multiple,
    .pipeline-responsibles-wrap .select2-container--default.select2-container--open .select2-selection--multiple {
        border-color: var(--bs-primary);
        box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.15);
    }
    .pipeline-responsibles-wrap .select2-container .select2-selection--multiple .select2-selection__rendered {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
        padding: 2px 4px;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice {
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: linear-gradient(135deg, rgba(var(--bs-primary-rgb),0.12), rgba(140,110,255,0.12));
        border: 1px solid rgba(var(--bs-primary-rgb), 0.25);
        color: var(--bs-body-color);
        border-radius: 999px;
        padding: 2px 22px 2px 4px;
        margin: 0;
        font-size: 0.72rem;
        line-height: 1.3;
        max-width: 100%;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__display {
        padding-left: 0 !important;
        padding-right: 0 !important;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        position: absolute !important;
        left: auto !important;
        right: 3px !important;
        top: 50% !important;
        transform: translateY(-50%);
        width: 16px;
        height: 16px;
        border: none !important;
        border-radius: 50%;
        background: transparent !important;
        color: var(--bs-secondary-color);
        font-size: 12px;
        line-height: 1;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0 !important;
        margin: 0 !important;
        cursor: pointer;
        transition: background-color .15s ease, color .15s ease;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove > span {
        display: inline-block;
        line-height: 1;
        margin-top: -2px;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
        color: #fff !important;
        background-color: var(--bs-danger) !important;
    }
    .pipeline-responsibles-wrap .pr-avatar {
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--bs-primary), #8c6eff);
        color: #fff;
        font-size: 0.62rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        text-transform: uppercase;
        letter-spacing: 0;
    }
    .pipeline-responsibles-wrap .pr-name {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        max-width: 140px;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-search--inline .select2-search__field {
        font-size: 0.75rem;
        margin-top: 4px;
        color: var(--bs-body-color);
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection__placeholder {
        color: var(--bs-secondary-color);
        font-size: 0.78rem;
    }

    /* Dropdown panel */
    .select2-container--pipeline-responsibles .select2-dropdown {
        border: 1px solid var(--bs-border-color);
        border-radius: 10px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
        overflow: hidden;
        background: var(--bs-body-bg);
    }
    .select2-container--pipeline-responsibles .select2-search--dropdown {
        padding: 8px;
        border-bottom: 1px solid var(--bs-border-color);
    }
    .select2-container--pipeline-responsibles .select2-search--dropdown .select2-search__field {
        border: 1px solid var(--bs-border-color);
        border-radius: 8px;
        padding: 6px 10px;
        font-size: 0.8rem;
        outline: none;
        background: var(--bs-secondary-bg);
        color: var(--bs-body-color);
    }
    .select2-container--pipeline-responsibles .select2-search--dropdown .select2-search__field:focus {
        border-color: var(--bs-primary);
        box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.15);
    }
    .select2-container--pipeline-responsibles .select2-results__options {
        max-height: 220px;
    }
    .select2-container--pipeline-responsibles .select2-results__option {
        padding: 8px 10px;
        font-size: 0.8rem;
        color: var(--bs-body-color);
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .select2-container--pipeline-responsibles .select2-results__option--highlighted[aria-selected] {
        background-color: rgba(var(--bs-primary-rgb), 0.1);
        color: var(--bs-body-color);
    }
    .select2-container--pipeline-responsibles .select2-results__option[aria-selected=true] {
        background-color: rgba(var(--bs-primary-rgb), 0.18);
        color: var(--bs-body-color);
        font-weight: 600;
    }
    .select2-container--pipeline-responsibles .pr-result {
        display: flex;
        align-items: center;
        gap: 10px;
        width: 100%;
        min-width: 0;
    }
    .select2-container--pipeline-responsibles .pr-result .pr-avatar {
        width: 28px;
        height: 28px;
        font-size: 0.72rem;
    }
    .select2-container--pipeline-responsibles .pr-result .pr-meta {
        display: flex;
        flex-direction: column;
        min-width: 0;
        line-height: 1.2;
    }
    .select2-container--pipeline-responsibles .pr-result .pr-meta .pr-name {
        font-weight: 600;
        font-size: 0.8rem;
        color: var(--bs-body-color);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .select2-container--pipeline-responsibles .pr-result .pr-meta .pr-email {
        font-size: 0.68rem;
        color: var(--bs-secondary-color);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
</style>
<!-- begin::SetuCRM Sidebar Menu (v5: admin/partials/setu-nav) -->
@include('admin.partials.setu-nav')
<!-- end::SetuCRM Sidebar Menu -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const addPipelineBtn = document.getElementById('addPipelineBtn');
            const addPipelineForm = document.getElementById('addPipelineForm');
            const createPipelineBtn = document.getElementById('createPipelineBtn');
            const pipelineNameInput = document.getElementById('pipelineName');
            const pipelineNameError = document.getElementById('pipelineNameError');
            const responsiblesSelect = document.getElementById('pipelineResponsibles');
            const responsiblesError = document.getElementById('pipelineResponsiblesError');
            let pipelineNameAutoFilled = true;

            const $responsibles = (typeof window.jQuery !== 'undefined' && responsiblesSelect)
                ? window.jQuery(responsiblesSelect)
                : null;

            const escapeHtml = (s) => String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#039;');

            const getInitials = (name) => {
                const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
                if (parts.length === 0) return '?';
                if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
                return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
            };

            if ($responsibles && typeof $responsibles.select2 === 'function') {
                const formatResult = (state) => {
                    if (!state.id) return state.text;
                    const el = state.element;
                    const name = (el && el.getAttribute('data-name')) || state.text;
                    const email = (el && el.getAttribute('data-email')) || '';
                    const initials = getInitials(name);
                    const emailHtml = email
                        ? '<span class="pr-email">' + escapeHtml(email) + '</span>'
                        : '';
                    return window.jQuery(
                        '<span class="pr-result">' +
                            '<span class="pr-avatar">' + escapeHtml(initials) + '</span>' +
                            '<span class="pr-meta">' +
                                '<span class="pr-name">' + escapeHtml(name) + '</span>' +
                                emailHtml +
                            '</span>' +
                        '</span>'
                    );
                };

                const formatSelection = (state) => {
                    if (!state.id) return state.text;
                    const el = state.element;
                    const name = (el && el.getAttribute('data-name')) || state.text;
                    const initials = getInitials(name);
                    return window.jQuery(
                        '<span class="d-inline-flex align-items-center gap-1">' +
                            '<span class="pr-avatar">' + escapeHtml(initials) + '</span>' +
                            '<span class="pr-name">' + escapeHtml(name) + '</span>' +
                        '</span>'
                    );
                };

                const customMatcher = (params, data) => {
                    if (window.jQuery.trim(params.term) === '') return data;
                    if (typeof data.text === 'undefined') return null;
                    const term = params.term.toLowerCase();
                    const el = data.element;
                    const name = ((el && el.getAttribute('data-name')) || data.text || '').toLowerCase();
                    const email = ((el && el.getAttribute('data-email')) || '').toLowerCase();
                    if (name.indexOf(term) > -1 || email.indexOf(term) > -1) return data;
                    return null;
                };

                $responsibles.select2({
                    placeholder: 'Search & select user...',
                    width: '100%',
                    allowClear: true,
                    dropdownParent: $responsibles.parent(),
                    dropdownCssClass: 'select2-container--pipeline-responsibles',
                    containerCssClass: 'select2-container--pipeline-responsibles',
                    templateResult: formatResult,
                    templateSelection: formatSelection,
                    matcher: customMatcher,
                    escapeMarkup: (m) => m,
                });

                $responsibles.on('change', function() {
                    const val = $responsibles.val();
                    if (!val) return;
                    const opt = responsiblesSelect.querySelector('option[value="' + val + '"]');
                    const name = (opt && opt.getAttribute('data-name')) || '';
                    const firstName = String(name).trim().split(/\s+/)[0] || '';
                    if (pipelineNameInput && firstName && (pipelineNameAutoFilled || !pipelineNameInput.value.trim())) {
                        pipelineNameInput.value = firstName + "'s Pipeline";
                        pipelineNameAutoFilled = true;
                    }
                });
            }

            if (pipelineNameInput) {
                pipelineNameInput.addEventListener('input', function() {
                    pipelineNameAutoFilled = false;
                });
            }

            if (addPipelineBtn && addPipelineForm) {
                addPipelineBtn.addEventListener('click', function() {
                    if (addPipelineForm.classList.contains('d-none')) {
                        addPipelineForm.classList.remove('d-none');
                        if ($responsibles && typeof $responsibles.select2 === 'function') {
                            $responsibles.select2('open');
                        } else if (responsiblesSelect) {
                            responsiblesSelect.focus();
                        }
                    } else {
                        addPipelineForm.classList.add('d-none');
                    }
                });
            }

            const addSubPipelineSidebarBtn = document.getElementById('addSubPipelineSidebarBtn');
            if (addSubPipelineSidebarBtn) {
                addSubPipelineSidebarBtn.addEventListener('click', function() {
                    const modalEl = document.getElementById('addSubPipelineModal');
                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    } else {
                        window.location.href = '{{ route('admin.pipelines.index') }}?open_sub_pipeline=1';
                    }
                });
            }

            if (createPipelineBtn) {
                createPipelineBtn.addEventListener('click', function() {
                    const name = pipelineNameInput.value;

                    // Clear previous errors
                    if (pipelineNameError) pipelineNameError.textContent = '';
                    if (responsiblesError) responsiblesError.textContent = '';
                    if (pipelineNameInput) pipelineNameInput.classList.remove('is-invalid');
                    const isMasterErrorEl = document.getElementById('pipelineIsMasterError');
                    if (isMasterErrorEl) isMasterErrorEl.textContent = '';

                    let responsibles = [];
                    if ($responsibles && typeof $responsibles.val === 'function') {
                        const val = $responsibles.val();
                        if (val) {
                            const id = parseInt(val, 10);
                            if (!isNaN(id)) responsibles = [id];
                        }
                    } else if (responsiblesSelect && responsiblesSelect.value) {
                        const id = parseInt(responsiblesSelect.value, 10);
                        if (!isNaN(id)) responsibles = [id];
                    }

                    fetch('{{ route('admin.pipelines.store') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({
                                name: name,
                                responsibles: responsibles,
                                is_master: !!(document.getElementById('pipelineIsMaster') && document.getElementById('pipelineIsMaster').checked)
                            })
                        })
                        .then(response => {
                            if (response.status === 422) {
                                return response.json().then(err => { throw err; });
                            }
                            if (!response.ok) {
                                throw new Error('Something went wrong');
                            }
                            return response.json();
                        })
                        .then(data => {
                            if (data.success) {
                                window.location.href = data.redirect_url;
                            } else {
                                alert(data.message);
                            }
                        })
                        .catch(error => {
                            if (error.errors) {
                                if (error.errors.name && pipelineNameError && pipelineNameInput) {
                                    pipelineNameError.textContent = error.errors.name[0];
                                    pipelineNameInput.classList.add('is-invalid');
                                }
                                const isMasterError = document.getElementById('pipelineIsMasterError');
                                if (error.errors.is_master && isMasterError) {
                                    isMasterError.textContent = error.errors.is_master[0];
                                }
                                if (responsiblesError) {
                                    if (error.errors.responsibles) {
                                        responsiblesError.textContent = error.errors.responsibles[0];
                                    } else {
                                        Object.keys(error.errors).forEach(key => {
                                            if (key.startsWith('responsibles.')) {
                                                responsiblesError.textContent = 'Please select valid users.';
                                            }
                                        });
                                    }
                                }
                            } else {
                                console.error('Error:', error);
                                alert(error.message || 'Failed to create pipeline');
                            }
                        });
                });

                pipelineNameInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        createPipelineBtn.click();
                    }
                });
            }

            const cancelPipelineBtn = document.getElementById('cancelPipelineBtn');
            if (cancelPipelineBtn) {
                cancelPipelineBtn.addEventListener('click', function() {
                    addPipelineForm.classList.add('d-none');
                    if (pipelineNameInput) pipelineNameInput.value = '';
                    pipelineNameAutoFilled = true;
                    const isMasterCb = document.getElementById('pipelineIsMaster');
                    if (isMasterCb) isMasterCb.checked = false;
                    if ($responsibles && typeof $responsibles.val === 'function') {
                        $responsibles.val(null).trigger('change');
                    } else if (responsiblesSelect) {
                        responsiblesSelect.value = '';
                    }
                });
            }
        });
    </script>
