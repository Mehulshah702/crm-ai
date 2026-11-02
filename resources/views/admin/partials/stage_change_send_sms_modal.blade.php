{{-- Stage Change Rule: Send SMS Modal --}}
<style>
.ssm-var-section {
    margin-top: 12px;
    padding: 10px 12px;
    background: rgba(var(--bs-primary-rgb), .04);
    border: 1px solid rgba(var(--bs-primary-rgb), .2);
    border-radius: 8px;
}
.ssm-var-title {
    font-size: .72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: var(--bs-primary);
    margin-bottom: 8px;
}
.ssm-var-chip {
    display: inline-block;
    background: rgba(var(--bs-primary-rgb), .12);
    color: var(--bs-primary);
    border-radius: 4px;
    padding: 2px 8px;
    margin: 0 4px 4px 0;
    font-size: .74rem;
    font-weight: 600;
}
.ssm-var-empty {
    font-size: .74rem;
    color: var(--bs-secondary-color);
}
</style>

<div class="modal fade sem-modal" id="sendSmsModal" tabindex="-1" aria-labelledby="sendSmsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="sendSmsModalLabel">
                    <i class="fi fi-rr-comment-alt me-2" style="color:var(--bs-primary);"></i> SMS Automation Configuration
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="sem-header-bar">
                    <h6>Steps</h6>
                    <button type="button" class="sem-add-step-btn" id="ssmAddStepBtn">
                        <i class="fi fi-rr-plus-small"></i> Add Step
                    </button>
                </div>
                <div class="sem-steps-list" id="ssmStepsList"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-white btn-shadow waves-effect" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary waves-effect waves-light" id="ssmSaveBtn">
                    <i class="fi fi-rr-disk me-1"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>

@php
    $ssmTemplates = isset($smsTemplates)
        ? $smsTemplates->map(fn($t) => [
            'id'       => $t->id,
            'name'     => $t->name,
            'provider' => $t->provider,
            'message'  => $t->message ?? '',
        ])->values()
        : collect([]);
@endphp

<script>
(function () {
    const stepsList  = document.getElementById('ssmStepsList');
    const addStepBtn = document.getElementById('ssmAddStepBtn');
    let stepCount = 0;

    const ssmTemplates = {!! Illuminate\Support\Js::from($ssmTemplates) !!};

    function buildTemplateOptions(selectedId) {
        if (!ssmTemplates.length) {
            return '<option value="">No SMS templates found</option>';
        }
        let html = '<option value="">Select Template</option>';
        ssmTemplates.forEach(function (t) {
            const sel = selectedId && String(selectedId) === String(t.id) ? ' selected' : '';
            const label = t.provider ? `${t.name} (${t.provider})` : t.name;
            html += `<option value="${t.id}"${sel}>${label}</option>`;
        });
        return html;
    }

    // Parse ##variable## tokens from a template message
    function parseVars(message) {
        const found = [];
        const re = /##([\w.]+)##/g;
        let m;
        while ((m = re.exec(message || '')) !== null) {
            if (!found.includes(m[1])) found.push(m[1]);
        }
        return found;
    }

    function renderVarPreview(card, templateId) {
        let section = card.querySelector('.ssm-var-section');
        if (section) section.remove();

        const tpl = ssmTemplates.find(t => String(t.id) === String(templateId));
        if (!tpl) return;

        const vars = parseVars(tpl.message);

        section = document.createElement('div');
        section.className = 'ssm-var-section';

        let inner = '<div class="ssm-var-title"><i class="fi fi-rr-link me-1"></i>Variables from Template</div>';
        if (vars.length) {
            inner += vars.map(v => `<span class="ssm-var-chip">##${v}##</span>`).join('');
            inner += '<div class="ssm-var-empty mt-2">These are auto-filled from the lead / contact when the SMS is sent.</div>';
        } else {
            inner += '<div class="ssm-var-empty">This template has no variables — it will be sent as-is.</div>';
        }
        section.innerHTML = inner;

        const row = card.querySelector('.sem-step-row');
        if (row) row.after(section);
    }

    function createStepCard(index, prefill) {
        const card = document.createElement('div');
        card.className = 'sem-step-card';
        card.dataset.step = index;

        card.innerHTML = `
            <div class="sem-step-number">${index}</div>
            <div class="sem-step-row">
                <div class="sem-field-group">
                    <span class="sem-field-label">Time Delay</span>
                    <div class="sem-time-delay-wrap">
                        <input type="number" class="ssm-delay-value" min="0" placeholder="e.g. 1">
                        <select class="ssm-delay-unit">
                            <option value="minutes">Minutes</option>
                            <option value="hours" selected>Hours</option>
                            <option value="days">Days</option>
                            <option value="instant">Instant</option>
                        </select>
                    </div>
                </div>
                <div class="sem-field-group">
                    <span class="sem-field-label">SMS Template</span>
                    <select class="sem-template-select ssm-sms-template">
                        ${buildTemplateOptions(prefill ? prefill.sms_template : null)}
                    </select>
                </div>
                <button type="button" class="sem-delete-btn ssm-remove-step" aria-label="Remove step">
                    <i class="fi fi-rr-trash"></i>
                </button>
            </div>
        `;

        const delayWrap = card.querySelector('.sem-time-delay-wrap');
        const delayUnit = card.querySelector('.ssm-delay-unit');
        const delayVal  = card.querySelector('.ssm-delay-value');
        const tmplSel   = card.querySelector('.ssm-sms-template');

        delayUnit.addEventListener('change', function () {
            delayWrap.classList.toggle('instant-mode', this.value === 'instant');
            delayWrap.style.borderColor = '';
        });
        delayVal.addEventListener('input', function () {
            delayWrap.style.borderColor = '';
        });
        tmplSel.addEventListener('change', function () {
            tmplSel.style.borderColor = '';
            renderVarPreview(card, tmplSel.value);
        });

        card.querySelector('.ssm-remove-step').addEventListener('click', function () {
            card.remove();
            renumberSteps();
        });

        if (prefill) {
            if (prefill.delay_value) delayVal.value = prefill.delay_value;
            if (prefill.delay_unit) {
                delayUnit.value = prefill.delay_unit;
                delayWrap.classList.toggle('instant-mode', prefill.delay_unit === 'instant');
            }
            if (prefill.sms_template) {
                tmplSel.value = prefill.sms_template;
                renderVarPreview(card, prefill.sms_template);
            }
        }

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

    function addStep() {
        stepCount++;
        stepsList.appendChild(createStepCard(stepCount));
    }

    addStepBtn.addEventListener('click', addStep);

    function collectSteps() {
        const steps = [];
        stepsList.querySelectorAll('.sem-step-card').forEach(function (card) {
            steps.push({
                delay_value:  card.querySelector('.ssm-delay-value').value,
                delay_unit:   card.querySelector('.ssm-delay-unit').value,
                sms_template: card.querySelector('.ssm-sms-template').value,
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

    const sendSmsModal = document.getElementById('sendSmsModal');
    if (sendSmsModal) {
        sendSmsModal.addEventListener('show.bs.modal', function () {
            const existing = window._sendSmsSteps;
            if (existing && existing.length) {
                if (stepsList.children.length === 0) loadSteps(existing);
            } else if (stepsList.children.length === 0) {
                addStep();
            }
        });
    }

    document.getElementById('ssmSaveBtn').addEventListener('click', function () {
        let valid = true;
        stepsList.querySelectorAll('.sem-step-card').forEach(function (card) {
            const unit     = card.querySelector('.ssm-delay-unit').value;
            const delayWrp = card.querySelector('.sem-time-delay-wrap');
            const delayVal = card.querySelector('.ssm-delay-value');
            const tmplSel  = card.querySelector('.ssm-sms-template');

            delayWrp.style.borderColor = '';
            tmplSel.style.borderColor  = '';

            if (unit !== 'instant' && delayVal.value.trim() === '') {
                delayWrp.style.borderColor = '#dc3545'; valid = false;
            }
            if (!tmplSel.value) {
                tmplSel.style.borderColor = '#dc3545'; valid = false;
            }
        });

        if (!valid) return;
        window._sendSmsSteps = collectSteps();
        bootstrap.Modal.getInstance(sendSmsModal)?.hide();
    });

    (function initFromHidden() {
        const hidden = document.getElementById('hiddenSmsSteps');
        if (!hidden || !hidden.value) return;
        try {
            const parsed = JSON.parse(hidden.value);
            if (Array.isArray(parsed) && parsed.length) window._sendSmsSteps = parsed;
        } catch (e) {}
    })();
})();
</script>
