{{-- Stage Change Rule: Send Email Modal --}}
<style>
.sem-modal .modal-dialog {
    max-width: 960px;
}
.sem-modal .modal-header {
    padding: 18px 28px;
    border-bottom: 1px solid var(--bs-border-color);
}
.sem-modal .modal-title {
    font-size: 1rem;
    font-weight: 700;
    color: var(--bs-heading-color);
}
.sem-modal .modal-body {
    padding: 28px;
    background: var(--bs-body-bg);
    max-height: 68vh;
    overflow-y: auto;
}
.sem-modal .modal-footer {
    padding: 16px 28px;
    border-top: 1px solid var(--bs-border-color);
}
.sem-header-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 20px;
}
.sem-header-bar h6 {
    font-size: .9rem;
    font-weight: 700;
    color: var(--bs-heading-color);
    margin: 0;
}
.sem-add-step-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 18px;
    border: 1.5px solid var(--bs-border-color);
    border-radius: 8px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    font-size: .8rem;
    font-weight: 600;
    cursor: pointer;
    transition: border-color .15s, color .15s;
}
.sem-add-step-btn:hover {
    border-color: var(--bs-primary);
    color: var(--bs-primary);
}
.sem-step-card {
    border: 1px solid var(--bs-border-color);
    border-radius: 12px;
    background: var(--bs-secondary-bg);
    padding: 20px 22px 20px;
    margin-bottom: 14px;
}
.sem-step-number {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: var(--bs-primary);
    color: #fff;
    font-size: .78rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    margin-bottom: 16px;
}
.sem-step-row {
    display: grid;
    grid-template-columns: 1fr 1fr auto;
    gap: 20px;
    align-items: end;
}
.sem-field-group {
    display: flex;
    flex-direction: column;
}
.sem-field-label {
    font-size: .75rem;
    font-weight: 600;
    color: #4e7ab5;
    margin-bottom: 7px;
    letter-spacing: .01em;
}
.sem-time-delay-wrap {
    display: flex;
    border: 1px solid var(--bs-border-color);
    border-radius: 8px;
    overflow: hidden;
    background: var(--bs-body-bg);
}
.sem-time-delay-wrap input[type="number"] {
    flex: 0 0 110px;
    border: none;
    border-right: 1px solid var(--bs-border-color);
    border-radius: 0;
    padding: 8px 12px;
    font-size: .84rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    outline: none;
    -moz-appearance: textfield;
}
.sem-time-delay-wrap input[type="number"]::-webkit-outer-spin-button,
.sem-time-delay-wrap input[type="number"]::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}
.sem-time-delay-wrap input[type="number"]:focus {
    background: var(--bs-body-bg);
    box-shadow: none;
}
.sem-time-delay-wrap select {
    flex: 1;
    border: none;
    border-radius: 0;
    padding: 8px 12px;
    font-size: .84rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    outline: none;
    cursor: pointer;
    appearance: auto;
}
.sem-time-delay-wrap select:focus {
    box-shadow: none;
}
.sem-time-delay-wrap:focus-within {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb),.1);
}
.sem-time-delay-wrap.instant-mode input[type="number"] {
    display: none;
}
.sem-time-delay-wrap.instant-mode select {
    border-right: none;
}
.sem-template-select {
    border: 1px solid var(--bs-border-color);
    border-radius: 8px;
    padding: 8px 12px;
    font-size: .84rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    width: 100%;
    outline: none;
    cursor: pointer;
    appearance: auto;
}
.sem-template-select:focus {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb),.1);
}
.sem-delete-btn {
    width: 36px;
    height: 36px;
    border: 1px solid #f5c6cb;
    border-radius: 8px;
    background: transparent;
    color: #dc3545;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: background .15s;
    align-self: end;
}
.sem-delete-btn:hover {
    background: #fde8ea;
}
.sem-steps-list:empty::before {
    content: 'No steps added yet. Click "+ Add Step" to begin.';
    display: block;
    text-align: center;
    padding: 40px 0;
    color: var(--bs-secondary-color);
    font-size: .83rem;
}
</style>

<div class="modal fade sem-modal" id="sendEmailModal" tabindex="-1" aria-labelledby="sendEmailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="sendEmailModalLabel">
                    <i class="fi fi-rr-envelope me-2 text-primary"></i> Send Email Configuration
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="sem-header-bar">
                    <h6>Offset Days</h6>
                    <button type="button" class="sem-add-step-btn" id="semAddStepBtn">
                        <i class="fi fi-rr-plus-small"></i> Add Step
                    </button>
                </div>
                <div class="sem-steps-list" id="semStepsList"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-white btn-shadow waves-effect" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary waves-effect waves-light" id="semSaveBtn">
                    <i class="fi fi-rr-disk me-1"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>

@php
    $semTemplates = isset($emailTemplates)
        ? $emailTemplates->map(fn($t) => [
            'id'   => $t->id,
            'name' => $t->name,
            'site' => optional($t->connectWebsite)->url ?? '',
        ])->values()
        : collect([]);
@endphp

<script>
(function () {
    const stepsList = document.getElementById('semStepsList');
    const addStepBtn = document.getElementById('semAddStepBtn');
    let stepCount = 0;

    const semEmailTemplates = {!! Illuminate\Support\Js::from($semTemplates) !!};

    function buildTemplateOptions() {
        if (!semEmailTemplates.length) {
            return '<option value="">No templates found</option>';
        }
        const grouped = {};
        semEmailTemplates.forEach(function (t) {
            const key = t.site || 'Other';
            if (!grouped[key]) grouped[key] = [];
            grouped[key].push(t);
        });
        let html = '<option value="">Select Template</option>';
        Object.keys(grouped).forEach(function (site) {
            html += `<optgroup label="${site}">`;
            grouped[site].forEach(function (t) {
                html += `<option value="${t.id}">${t.name}</option>`;
            });
            html += '</optgroup>';
        });
        return html;
    }

    function createStepCard(index) {
        const card = document.createElement('div');
        card.className = 'sem-step-card';
        card.dataset.step = index;

        card.innerHTML = `
            <div class="sem-step-number">${index}</div>
            <div class="sem-step-row">
                <div class="sem-field-group">
                    <span class="sem-field-label">Time Delay (Hours/Days)</span>
                    <div class="sem-time-delay-wrap">
                        <input type="number" class="sem-delay-value" min="0" placeholder="e.g. 1">
                        <select class="sem-delay-unit">
                            <option value="minutes">Minutes</option>
                            <option value="hours" selected>Hours</option>
                            <option value="days">Days</option>
                            <option value="instant">Instant</option>
                        </select>
                    </div>
                </div>
                <div class="sem-field-group">
                    <span class="sem-field-label">Email Connect (Template)</span>
                    <select class="sem-template-select sem-email-template">
                        ${buildTemplateOptions()}
                    </select>
                </div>
                <button type="button" class="sem-delete-btn sem-remove-step" aria-label="Remove step">
                    <i class="fi fi-rr-trash"></i>
                </button>
            </div>
        `;

        const delayWrap = card.querySelector('.sem-time-delay-wrap');
        const delayUnit = card.querySelector('.sem-delay-unit');
        const delayVal  = card.querySelector('.sem-delay-value');
        const tmplSel   = card.querySelector('.sem-email-template');

        delayUnit.addEventListener('change', function () {
            delayWrap.classList.toggle('instant-mode', this.value === 'instant');
            delayWrap.style.borderColor = '';
        });
        delayVal.addEventListener('input', function () {
            delayWrap.style.borderColor = '';
        });
        tmplSel.addEventListener('change', function () {
            tmplSel.style.borderColor = '';
        });

        card.querySelector('.sem-remove-step').addEventListener('click', function () {
            card.remove();
            renumberSteps();
        });

        return card;
    }

    function renumberSteps() {
        const cards = stepsList.querySelectorAll('.sem-step-card');
        cards.forEach((card, idx) => {
            const num = idx + 1;
            card.dataset.step = num;
            const badge = card.querySelector('.sem-step-number');
            if (badge) badge.textContent = num;
        });
        stepCount = cards.length;
    }

    function addStep() {
        stepCount++;
        const card = createStepCard(stepCount);
        stepsList.appendChild(card);
    }

    addStepBtn.addEventListener('click', addStep);

    function collectSteps() {
        const steps = [];
        stepsList.querySelectorAll('.sem-step-card').forEach(function (card) {
            steps.push({
                delay_value:    card.querySelector('.sem-delay-value').value,
                delay_unit:     card.querySelector('.sem-delay-unit').value,
                email_template: card.querySelector('.sem-email-template').value,
            });
        });
        return steps;
    }

    function loadSteps(steps) {
        stepsList.innerHTML = '';
        stepCount = 0;
        steps.forEach(function (step) {
            stepCount++;
            const card = createStepCard(stepCount);
            stepsList.appendChild(card);
            const delayWrap = card.querySelector('.sem-time-delay-wrap');
            const delayUnit = card.querySelector('.sem-delay-unit');
            card.querySelector('.sem-delay-value').value  = step.delay_value || '';
            delayUnit.value = step.delay_unit || 'hours';
            delayWrap.classList.toggle('instant-mode', delayUnit.value === 'instant');
            const templateSelect = card.querySelector('.sem-email-template');
            if (step.email_template) {
                templateSelect.value = step.email_template;
            }
        });
    }

    const sendEmailModal = document.getElementById('sendEmailModal');
    if (sendEmailModal) {
        sendEmailModal.addEventListener('show.bs.modal', function () {
            const existing = window._sendEmailSteps;
            if (existing && existing.length) {
                if (stepsList.children.length === 0) {
                    loadSteps(existing);
                }
            } else if (stepsList.children.length === 0) {
                addStep();
            }
        });
    }

    document.getElementById('semSaveBtn').addEventListener('click', function () {
        let valid = true;
        stepsList.querySelectorAll('.sem-step-card').forEach(function (card, i) {
            const unit        = card.querySelector('.sem-delay-unit').value;
            const delayWrap   = card.querySelector('.sem-time-delay-wrap');
            const delayInput  = card.querySelector('.sem-delay-value');
            const templateSel = card.querySelector('.sem-email-template');

            delayWrap.style.borderColor   = '';
            templateSel.style.borderColor = '';

            if (unit !== 'instant' && delayInput.value.trim() === '') {
                delayWrap.style.borderColor = '#dc3545';
                valid = false;
            }
            if (!templateSel.value) {
                templateSel.style.borderColor = '#dc3545';
                valid = false;
            }
        });

        if (!valid) return;

        window._sendEmailSteps = collectSteps();
        const modal = bootstrap.Modal.getInstance(sendEmailModal);
        if (modal) modal.hide();
    });

    (function initFromHidden() {
        const hidden = document.getElementById('hiddenEmailSteps');
        if (!hidden || !hidden.value) return;
        try {
            const parsed = JSON.parse(hidden.value);
            if (Array.isArray(parsed) && parsed.length) {
                window._sendEmailSteps = parsed;
            }
        } catch (e) {}
    })();
})();
</script>
