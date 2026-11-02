{{-- Stage Change Rule: Send WhatsApp Modal --}}
<style>
.swm-manual-bar {
    display: flex;
    gap: 8px;
    align-items: center;
    margin-top: 10px;
    padding: 8px 10px;
    background: rgba(37,211,102,.06);
    border: 1px dashed rgba(37,211,102,.4);
    border-radius: 8px;
}
.swm-manual-bar input {
    flex: 1;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    padding: 5px 10px;
    font-size: .8rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    outline: none;
}
.swm-manual-bar input:focus { border-color: #25d366; }
.swm-manual-bar button {
    flex-shrink: 0;
    padding: 5px 14px;
    border: none;
    border-radius: 6px;
    background: #25d366;
    color: #fff;
    font-size: .78rem;
    font-weight: 600;
    cursor: pointer;
}
.swm-manual-bar button:hover { background: #1ebe5d; }
.swm-sync-status {
    font-size: .72rem;
    margin-top: 4px;
    color: var(--bs-secondary-color);
}
.swm-var-section {
    margin-top: 8px;
    padding: 10px 12px;
    background: rgba(13,110,253,.04);
    border: 1px solid rgba(13,110,253,.2);
    border-radius: 8px;
}
.swm-var-section .swm-var-title {
    font-size: .72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #0d6efd;
    margin-bottom: 8px;
}
.swm-var-row {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 6px;
}
.swm-var-row:last-child { margin-bottom: 0; }
.swm-var-label {
    flex-shrink: 0;
    width: 110px;
    font-size: .75rem;
    font-weight: 600;
    color: var(--bs-body-color);
}
.swm-var-select {
    flex: 1;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    padding: 4px 8px;
    font-size: .78rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
}
.swm-var-custom {
    flex: 1;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    padding: 4px 8px;
    font-size: .78rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    display: none;
}
.swm-var-select:focus, .swm-var-custom:focus { outline: none; border-color: #0d6efd; }

/* ---------- Header media (templates whose header is an image/video/doc) ---------- */
.swm-media-section {
    margin-top: 16px;
    padding: 14px 16px;
    background: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    border-left: 3px solid #25d366;
    border-radius: 10px;
}
.swm-media-title {
    display: flex; align-items: center; gap: 6px;
    font-size: .78rem; font-weight: 700;
    color: var(--bs-body-color); margin-bottom: 12px;
}
.swm-media-title i { color: #25d366; }
.swm-media-req {
    font-size: .58rem; font-weight: 700; letter-spacing: .05em;
    text-transform: uppercase;
    color: #b02a37; background: rgba(220,53,69,.1);
    border: 1px solid rgba(220,53,69,.25);
    border-radius: 5px; padding: 2px 7px; margin-left: auto;
}
/* Segmented Upload / Paste-URL control */
.swm-media-tabs {
    display: inline-flex; gap: 2px; margin-bottom: 10px;
    padding: 3px; border-radius: 8px;
    background: var(--bs-secondary-bg);
}
.swm-media-tabs .swm-mt {
    font-size: .72rem; font-weight: 600; padding: 5px 14px; border-radius: 6px;
    border: none; background: transparent;
    color: var(--bs-secondary-color); cursor: pointer; transition: all .12s;
}
.swm-media-tabs .swm-mt:hover { color: var(--bs-body-color); }
.swm-media-tabs .swm-mt.active {
    background: var(--bs-body-bg); color: #199e53;
    box-shadow: 0 1px 2px rgba(0,0,0,.08);
}
.swm-media-pane { display: none; }
.swm-media-pane.active { display: block; }
.swm-media-pane input[type="url"] {
    width: 100%; border: 1px solid var(--bs-border-color); border-radius: 8px;
    padding: 8px 12px; font-size: .82rem; background: var(--bs-body-bg);
    color: var(--bs-body-color); outline: none; transition: border-color .12s, box-shadow .12s;
}
.swm-media-pane input[type="url"]:focus {
    border-color: #25d366; box-shadow: 0 0 0 3px rgba(37,211,102,.12);
}
/* File input with a proper button */
.swm-media-file {
    width: 100%; font-size: .8rem; color: var(--bs-secondary-color);
    border: 1px dashed var(--bs-border-color); border-radius: 8px;
    padding: 7px 10px; background: var(--bs-secondary-bg); cursor: pointer;
}
.swm-media-file::file-selector-button {
    margin-right: 12px; padding: 6px 14px; border: none; border-radius: 6px;
    font-size: .76rem; font-weight: 600; cursor: pointer;
    background: #25d366; color: #fff; transition: background .12s;
}
.swm-media-file::file-selector-button:hover { background: #1ebe5d; }
.swm-media-hint {
    display: flex; align-items: flex-start; gap: 5px;
    font-size: .68rem; line-height: 1.4; color: var(--bs-secondary-color); margin-top: 8px;
}
.swm-media-hint i { margin-top: 1px; flex-shrink: 0; }
.swm-media-err {
    font-size: .7rem; color: #b02a37; margin-top: 8px; font-weight: 500;
}
.swm-media-preview {
    display: none; align-items: center; gap: 12px; margin-top: 12px;
    border: 1px solid var(--bs-border-color); border-radius: 10px;
    padding: 8px 10px; background: var(--bs-secondary-bg);
}
.swm-media-preview.on { display: flex; }
.swm-media-preview .swm-media-thumb {
    width: 44px; height: 44px; object-fit: cover; border-radius: 8px;
    background: var(--bs-body-bg); flex-shrink: 0;
}
.swm-media-preview .swm-mp-body { min-width: 0; flex: 1; }
.swm-media-preview .swm-mp-name {
    font-size: .78rem; font-weight: 600; color: var(--bs-body-color);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.swm-media-preview .swm-mp-sub {
    font-size: .68rem; color: var(--bs-secondary-color); margin-top: 1px;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.swm-media-preview .swm-media-clear {
    margin-left: auto; flex-shrink: 0; width: 32px; height: 32px;
    display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid var(--bs-border-color);
    background: var(--bs-body-bg); color: #dc3545; border-radius: 8px;
    cursor: pointer; transition: background .12s;
}
.swm-media-preview .swm-media-clear:hover { background: rgba(220,53,69,.08); }
</style>

<div class="modal fade sem-modal" id="sendWhatsappModal" tabindex="-1" aria-labelledby="sendWhatsappModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="sendWhatsappModalLabel">
                    <i class="fi fi-brands-whatsapp me-2" style="color:#25d366;"></i> WhatsApp API Automation Configuration
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                {{-- Sync button --}}
                <div style="margin-bottom: 12px;">
                    <button type="button" id="swmSyncBtn" title="Sync templates from MSG91" style="padding: 6px 14px; border: none; border-radius: 6px; background:#0d6efd; color: #fff; font-size: .78rem; font-weight: 600; cursor: pointer;">
                        <i class="fi fi-rr-refresh"></i> Sync from MSG91
                    </button>
                </div>
                <div class="swm-sync-status" id="swmSyncStatus" style="font-size: .72rem; color: var(--bs-secondary-color); margin-bottom: 12px;"></div>

                <div class="sem-header-bar mt-3">
                    <h6>Steps</h6>
                    <button type="button" class="sem-add-step-btn" id="swmAddStepBtn">
                        <i class="fi fi-rr-plus-small"></i> Add Step
                    </button>
                </div>
                <div class="sem-steps-list" id="swmStepsList"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-white btn-shadow waves-effect" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-success waves-effect waves-light" id="swmSaveBtn">
                    <i class="fi fi-rr-disk me-1"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const stepsList    = document.getElementById('swmStepsList');
    const addStepBtn   = document.getElementById('swmAddStepBtn');
    const syncStatus   = document.getElementById('swmSyncStatus');
    const fetchUrl     = '{{ route('admin.whatsapp-api-templates.fetch') }}';
    const syncUrl      = '{{ route('admin.whatsapp-api-templates.sync') }}';
    const mediaUrl     = '{{ route('admin.stage-change-rules.whatsapp-media') }}';
    const csrfToken    = '{{ csrf_token() }}';
    let stepCount      = 0;
    let cachedTemplates = null;

    // CRM fields available for mapping
    const CRM_FIELDS = [
        { value: 'contact.name',  label: 'Contact Name' },
        { value: 'contact.email', label: 'Contact Email' },
        { value: 'contact.phone', label: 'Contact Phone' },
        { value: 'lead.title',    label: 'Lead Title' },
        { value: 'pipeline.name', label: 'Pipeline Name' },
        { value: 'stage.name',    label: 'Stage Name' },
        { value: 'date.today',    label: "Today's Date" },
        { value: 'custom',        label: 'Custom Text…' },
    ];

    // ── Fetch templates (syncs MSG91 → DB) ──
    function fetchTemplates() {
        return new Promise(function (resolve) {
            if (cachedTemplates !== null) { resolve(cachedTemplates); return; }
            syncStatus.textContent = 'Syncing templates from MSG91…';
            fetch(fetchUrl, { headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken } })
                .then(r => r.json())
                .then(data => {
                    cachedTemplates = data.templates || [];
                    syncStatus.textContent = cachedTemplates.length
                        ? `${cachedTemplates.length} template(s) loaded from MSG91.`
                        : 'No templates found in MSG91.';
                    resolve(cachedTemplates);
                })
                .catch(() => {
                    cachedTemplates = [];
                    syncStatus.textContent = 'Could not sync from MSG91. Check logs.';
                    resolve([]);
                });
        });
    }

    // ── Sync button ──
    document.getElementById('swmSyncBtn').addEventListener('click', function () {
        const btn = this;
        btn.disabled = true;
        btn.innerHTML = '<i class="fi fi-rr-refresh"></i> Syncing…';
        syncStatus.textContent = 'Syncing from MSG91…';
        fetch(syncUrl, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken } })
        .then(r => r.json())
        .then(() => { cachedTemplates = null; return fetchTemplates(); })
        .then(templates => {
            refreshAllDropdowns();
            syncStatus.textContent = templates.length ? `${templates.length} template(s) synced.` : 'No templates found.';
        })
        .catch(() => { syncStatus.textContent = 'Sync failed. Check logs.'; })
        .finally(() => { btn.disabled = false; btn.innerHTML = '<i class="fi fi-rr-refresh"></i> Sync'; });
    });

    function buildOptions(templates, selectedId) {
        if (!templates || !templates.length) return '<option value="">No templates in MSG91</option>';
        let html = '<option value="">Select Template</option>';
        templates.forEach(t => {
            const sel = selectedId && String(selectedId) === String(t.id) ? ' selected' : '';
            html += `<option value="${t.id}"${sel}>${t.name}</option>`;
        });
        return html;
    }

    function refreshAllDropdowns() {
        stepsList.querySelectorAll('.swm-wa-template').forEach(sel => {
            const current = sel.value;
            sel.innerHTML = buildOptions(cachedTemplates, current);
        });
    }

    // ── Build variable mapping UI for a step card ──
    function buildVariableMapUI(card, variables, existingMappings) {
        let varSection = card.querySelector('.swm-var-section');
        if (varSection) varSection.remove();

        if (!variables || !variables.length) return;

        varSection = document.createElement('div');
        varSection.className = 'swm-var-section';
        varSection.innerHTML = '<div class="swm-var-title"><i class="fi fi-rr-link me-1"></i>Variable Mapping</div>';

        // Group by component for display
        variables.forEach(function (v) {
            const compLabel = v.component === 'header' ? 'Header' : 'Body';
            const label     = '{{' + v.position + '}} ' + compLabel;
            const key       = `${v.component}_${v.position}`;

            const existingField  = existingMappings?.[v.component]?.find(m => m.position === v.position)?.field || '';
            const existingCustom = existingMappings?.[v.component]?.find(m => m.position === v.position)?.custom_value || '';

            let fieldOpts = CRM_FIELDS.map(f =>
                `<option value="${f.value}"${existingField === f.value ? ' selected' : ''}>${f.label}</option>`
            ).join('');

            const row = document.createElement('div');
            row.className = 'swm-var-row';
            row.dataset.component = v.component;
            row.dataset.position  = v.position;
            row.innerHTML = `
                <span class="swm-var-label">${label}</span>
                <select class="swm-var-select" data-key="${key}">${fieldOpts}</select>
                <input type="text" class="swm-var-custom" placeholder="Custom text…" value="${existingCustom}">
            `;

            const sel    = row.querySelector('.swm-var-select');
            const custom = row.querySelector('.swm-var-custom');

            const toggleCustom = () => {
                custom.style.display = sel.value === 'custom' ? '' : 'none';
            };
            toggleCustom();
            sel.addEventListener('change', toggleCustom);

            varSection.appendChild(row);
        });

        // Full-width block below the media section (or the delay/template row).
        // Kept out of .sem-step-row for the same grid reason as the media block.
        const anchor = card.querySelector('.swm-media-section') || card.querySelector('.sem-step-row');
        anchor ? anchor.after(varSection) : card.appendChild(varSection);
    }

    function collectVariableMappings(card) {
        const mappings = {};
        card.querySelectorAll('.swm-var-row').forEach(function (row) {
            const component = row.dataset.component;
            const position  = parseInt(row.dataset.position);
            const field     = row.querySelector('.swm-var-select').value;
            const custom    = row.querySelector('.swm-var-custom').value;

            if (!mappings[component]) mappings[component] = [];
            mappings[component].push({
                position:     position,
                field:        field,
                custom_value: field === 'custom' ? custom : '',
            });
        });
        return Object.keys(mappings).length ? mappings : null;
    }

    // ── Header media (templates whose header is an IMAGE/VIDEO/DOCUMENT) ──
    // MSG91 rejects these templates unless a media URL rides along, so the picker
    // is mandatory for them and absent for every other template. MSG91 downloads
    // the media itself at send time — hence a URL, not a stored attachment. Media
    // is kept per step card (card._mediaUrl / _mediaName) so each step is free to
    // use a different template.

    // Multipart POST for the header-image upload (the JSON endpoints above can't take a file).
    async function uploadMedia(file) {
        const fd = new FormData();
        fd.append('file', file);
        try {
            const res = await fetch(mediaUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: fd,
            });
            let data = {};
            try { data = await res.json(); } catch (e) {}
            return { ok: res.ok, data };
        } catch (e) {
            return { ok: false, data: { message: 'Network error.' } };
        }
    }

    // Last path segment of a pasted URL, used as its display name. decodeURI can
    // throw on a half-typed escape, so a raw segment is the fallback.
    function fileNameFromUrl(url) {
        if (!url) return '';
        const seg = url.split('/').pop().split('?')[0];
        try { return decodeURIComponent(seg); } catch (e) { return seg; }
    }

    function setCardMedia(card, url, name, isImage) {
        card._mediaUrl  = url || '';
        card._mediaName = name || '';

        const box = card.querySelector('.swm-media-preview');
        if (!box) return;

        box.classList.toggle('on', !!url);
        if (!url) return;

        const thumb = box.querySelector('.swm-media-thumb');
        if (thumb) {
            thumb.style.display = isImage ? '' : 'none';
            if (isImage) thumb.src = url;
        }
        box.querySelector('.swm-mp-name').textContent = name || url;
        box.querySelector('.swm-mp-sub').textContent  = url;
    }

    function buildMediaUI(card, format, prefill) {
        const existing = card.querySelector('.swm-media-section');
        if (existing) existing.remove();

        // Media never carries over from the previously selected template.
        card._mediaUrl = '';
        card._mediaName = '';
        card._mediaRequired = false;

        const fmt = format ? String(format).toUpperCase() : '';
        if (!fmt) return;

        card._mediaRequired = true;
        const isImage = fmt === 'IMAGE';
        const label   = fmt.charAt(0) + fmt.slice(1).toLowerCase();   // Image / Video / Document

        // Only images can be uploaded here; video/document templates take a link.
        const uploadTab = isImage
            ? `<div class="swm-media-tabs">
                   <button type="button" class="swm-mt active" data-mode="upload">Upload</button>
                   <button type="button" class="swm-mt" data-mode="url">Paste URL</button>
               </div>
               <div class="swm-media-pane active" data-pane="upload">
                   <input type="file" class="swm-media-file" accept="image/jpeg,image/png">
                   <div class="swm-media-hint">JPG or PNG, up to 5 MB.</div>
               </div>`
            : '';

        const section = document.createElement('div');
        section.className = 'swm-media-section';
        section.innerHTML = `
            <div class="swm-media-title">
                <i class="fi fi-rr-picture"></i> Header ${label}
                <span class="swm-media-req">Required</span>
            </div>
            ${uploadTab}
            <div class="swm-media-pane ${isImage ? '' : 'active'}" data-pane="url">
                <input type="url" class="swm-media-url" placeholder="https://example.com/banner.jpg">
            </div>
            <div class="swm-media-err" style="display:none;"></div>
            <div class="swm-media-preview">
                <img class="swm-media-thumb" alt="">
                <div class="swm-mp-body">
                    <div class="swm-mp-name"></div>
                    <div class="swm-mp-sub"></div>
                </div>
                <button type="button" class="swm-media-clear" title="Remove"><i class="fi fi-rr-trash"></i></button>
            </div>
            <div class="swm-media-hint">
                <i class="fi fi-rr-info"></i>
                <span>The same ${label.toLowerCase()} goes to every recipient. MSG91 fetches it when sending, so the link must be publicly reachable.</span>
            </div>`;

        // Full-width block BELOW the delay/template row — .sem-step-row is a CSS
        // grid, so anything dropped inside it becomes a stray grid cell.
        const row = card.querySelector('.sem-step-row');
        row ? row.after(section) : card.appendChild(section);

        bindMediaEvents(card, section, isImage);

        if (prefill && prefill.header_media_url) {
            const urlInput = section.querySelector('.swm-media-url');
            if (urlInput) urlInput.value = prefill.header_media_url;
            setCardMedia(card, prefill.header_media_url,
                prefill.header_media_name || fileNameFromUrl(prefill.header_media_url), isImage);
        }
    }

    function bindMediaEvents(card, section, isImage) {
        const errBox = section.querySelector('.swm-media-err');
        const showErr = (msg) => { if (errBox) { errBox.textContent = msg || ''; errBox.style.display = msg ? '' : 'none'; } };

        section.querySelectorAll('.swm-media-tabs .swm-mt').forEach(btn => {
            btn.addEventListener('click', () => {
                section.querySelectorAll('.swm-media-tabs .swm-mt').forEach(b => b.classList.toggle('active', b === btn));
                section.querySelectorAll('.swm-media-pane').forEach(p =>
                    p.classList.toggle('active', p.dataset.pane === btn.dataset.mode));
            });
        });

        const fileInput = section.querySelector('.swm-media-file');
        if (fileInput) fileInput.addEventListener('change', async () => {
            const f = fileInput.files && fileInput.files[0];
            if (!f) return;

            showErr('');
            fileInput.disabled = true;
            const { ok, data } = await uploadMedia(f);
            fileInput.disabled = false;
            fileInput.value = '';   // let the same file be re-picked after a failure

            if (!ok) { showErr((data && data.message) || 'Could not upload the image.'); return; }
            setCardMedia(card, data.url, data.name || f.name, isImage);
        });

        const urlInput = section.querySelector('.swm-media-url');
        if (urlInput) urlInput.addEventListener('input', () => {
            showErr('');
            const v = urlInput.value.trim();
            setCardMedia(card, v, fileNameFromUrl(v), isImage);
        });

        const clearBtn = section.querySelector('.swm-media-clear');
        if (clearBtn) clearBtn.addEventListener('click', () => {
            showErr('');
            if (urlInput) urlInput.value = '';
            setCardMedia(card, '', '', isImage);
        });
    }

    function wireDropdown(select, card, prefill) {
        let syncing = false;

        const onTemplateChange = function () {
            const tplId    = select.value;
            const tpl      = cachedTemplates?.find(t => String(t.id) === String(tplId));
            const existing = prefill?.variable_mappings || null;
            // Saved media only belongs to the template it was saved against.
            const mediaPrefill = (prefill && String(prefill.whatsapp_template) === String(tplId)) ? prefill : null;
            buildMediaUI(card, tpl?.header_format, mediaPrefill);
            buildVariableMapUI(card, tpl?.variables || [], existing);
        };

        // Auto-sync on dropdown click
        select.addEventListener('mousedown', function (e) {
            if (syncing || cachedTemplates !== null) return;
            syncing = true;
            select.innerHTML = '<option>Syncing…</option>';
            select.disabled = true;

            cachedTemplates = null;
            fetchTemplates()
                .then(function (templates) {
                    select.disabled = false;
                    select.innerHTML = buildOptions(templates, prefill?.whatsapp_template);
                    onTemplateChange();
                })
                .catch(function (err) {
                    console.error('Sync error:', err);
                    select.disabled = false;
                    select.innerHTML = '<option value="">Sync failed. Try again.</option>';
                    cachedTemplates = null;
                })
                .finally(function () {
                    syncing = false;
                });
        });

        select.addEventListener('change', onTemplateChange);

        // If cache already ready, populate immediately
        if (cachedTemplates !== null) {
            select.innerHTML = buildOptions(cachedTemplates, prefill?.whatsapp_template);
            onTemplateChange();
        } else if (prefill?.whatsapp_template) {
            fetchTemplates().then(() => {
                select.innerHTML = buildOptions(cachedTemplates, prefill.whatsapp_template);
                onTemplateChange();
            });
        }
    }

    function createStepCard(index, prefill) {
        const card = document.createElement('div');
        card.className = 'sem-step-card';
        card.dataset.step = index;

        card.innerHTML = `
            <div class="sem-step-number" style="background:#25d366;">${index}</div>
            <div class="sem-step-row">
                <div class="sem-field-group">
                    <span class="sem-field-label">Time Delay</span>
                    <div class="sem-time-delay-wrap">
                        <input type="number" class="swm-delay-value" min="0" placeholder="e.g. 1">
                        <select class="swm-delay-unit">
                            <option value="minutes">Minutes</option>
                            <option value="hours" selected>Hours</option>
                            <option value="days">Days</option>
                            <option value="instant">Instant</option>
                        </select>
                    </div>
                </div>
                <div class="sem-field-group">
                    <span class="sem-field-label">WhatsApp Template</span>
                    <select class="sem-template-select swm-wa-template">
                        <option value="">Click to load templates…</option>
                    </select>
                </div>
                <button type="button" class="sem-delete-btn swm-remove-step" aria-label="Remove step">
                    <i class="fi fi-rr-trash"></i>
                </button>
            </div>
        `;

        const delayWrap  = card.querySelector('.sem-time-delay-wrap');
        const delayUnit  = card.querySelector('.swm-delay-unit');
        const tmplSelect = card.querySelector('.swm-wa-template');

        delayUnit.addEventListener('change', function () {
            delayWrap.classList.toggle('instant-mode', this.value === 'instant');
        });
        card.querySelector('.swm-remove-step').addEventListener('click', function () {
            card.remove();
            renumberSteps();
        });

        if (prefill) {
            if (prefill.delay_value) card.querySelector('.swm-delay-value').value = prefill.delay_value;
            if (prefill.delay_unit) {
                delayUnit.value = prefill.delay_unit;
                delayWrap.classList.toggle('instant-mode', prefill.delay_unit === 'instant');
            }
        }

        wireDropdown(tmplSelect, card, prefill);
        return card;
    }

    function renumberSteps() {
        stepsList.querySelectorAll('.sem-step-card').forEach((card, idx) => {
            const num = idx + 1;
            card.dataset.step = num;
            const badge = card.querySelector('.sem-step-number');
            if (badge) badge.textContent = num;
        });
        stepCount = stepsList.querySelectorAll('.sem-step-card').length;
    }

    addStepBtn.addEventListener('click', function () {
        stepCount++;
        stepsList.appendChild(createStepCard(stepCount));
    });

    function collectSteps() {
        const steps = [];
        stepsList.querySelectorAll('.sem-step-card').forEach(function (card) {
            steps.push({
                delay_value:       card.querySelector('.swm-delay-value').value,
                delay_unit:        card.querySelector('.swm-delay-unit').value,
                whatsapp_template: card.querySelector('.swm-wa-template').value,
                variable_mappings: collectVariableMappings(card),
                header_media_url:  card._mediaUrl || null,
                header_media_name: card._mediaName || null,
            });
        });
        return steps;
    }

    function loadSteps(steps) {
        stepsList.innerHTML = '';
        stepCount = 0;
        steps.forEach(function (step) {
            stepCount++;
            stepsList.appendChild(createStepCard(stepCount, step));
        });
    }

    const sendWhatsappModal = document.getElementById('sendWhatsappModal');
    if (sendWhatsappModal) {
        sendWhatsappModal.addEventListener('show.bs.modal', function () {
            const existing = window._sendWhatsappSteps;
            if (existing && existing.length) {
                if (stepsList.children.length === 0) loadSteps(existing);
            } else if (stepsList.children.length === 0) {
                stepCount++;
                stepsList.appendChild(createStepCard(stepCount));
            }
        });
    }

    document.getElementById('swmSaveBtn').addEventListener('click', function () {
        let valid = true;
        stepsList.querySelectorAll('.sem-step-card').forEach(function (card) {
            const unit     = card.querySelector('.swm-delay-unit').value;
            const delayWrp = card.querySelector('.sem-time-delay-wrap');
            const delayVal = card.querySelector('.swm-delay-value');
            const tmplSel  = card.querySelector('.swm-wa-template');
            const mediaSec = card.querySelector('.swm-media-section');

            delayWrp.style.borderColor = '';
            tmplSel.style.borderColor  = '';
            if (mediaSec) mediaSec.style.borderColor = '';

            if (unit !== 'instant' && delayVal.value.trim() === '') {
                delayWrp.style.borderColor = '#dc3545'; valid = false;
            }
            if (!tmplSel.value) {
                tmplSel.style.borderColor = '#dc3545'; valid = false;
            }
            // A media-header template can't be saved without its media.
            if (card._mediaRequired && !card._mediaUrl && mediaSec) {
                mediaSec.style.borderColor = '#dc3545'; valid = false;
            }
        });

        if (!valid) return;
        window._sendWhatsappSteps = collectSteps();
        bootstrap.Modal.getInstance(sendWhatsappModal)?.hide();
    });

    (function initFromHidden() {
        const hidden = document.getElementById('hiddenWhatsappSteps');
        if (!hidden || !hidden.value) return;
        try {
            const parsed = JSON.parse(hidden.value);
            if (Array.isArray(parsed) && parsed.length) window._sendWhatsappSteps = parsed;
        } catch (e) {}
    })();
})();
</script>
