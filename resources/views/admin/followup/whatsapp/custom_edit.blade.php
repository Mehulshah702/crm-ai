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
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.whatsapp.followup.custom.setup') }}">Whatsapp Custom Followup</a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">Edit</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card overflow-hidden">
            <div class="card-header d-flex align-items-center justify-content-between border-0 pb-0">
                <h5 class="mb-0">Edit Whatsapp Custom Followup</h5>
            </div>
            <div class="card-body">
                @if($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                <form action="{{ route('admin.whatsapp.followup.custom.setup.update', $template->id) }}" method="POST" novalidate>
                    @csrf
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label text-muted small fw-bold">Setup Title</label>
                            <input type="text" class="form-control @error('title') is-invalid @enderror" name="title" placeholder="Enter setup title" value="{{ old('title', $template->name) }}">
                            @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label text-muted small fw-bold">Pipeline</label>
                            <input type="text" class="form-control bg-light"
                                value="{{ $setting && $setting->stage && $setting->stage->pipeline ? $setting->stage->pipeline->name : '—' }}"
                                readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label text-muted small fw-bold">Stage</label>
                            <input type="text" class="form-control bg-light"
                                value="{{ $setting && $setting->stage ? $setting->stage->name : '—' }}"
                                readonly>
                        </div>
                    </div>

                    <div class="mb-4">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h6 class="mb-0 fw-bold">Offsets Days</h6>
                            <button type="button" class="btn btn-outline-success btn-sm" id="addStepBtn">
                                <i class="fi fi-rr-plus me-1"></i> Add Step
                            </button>
                        </div>

                        <div id="stepsContainer">
                            @foreach ($template->items as $index => $item)
                                <div class="step-card mb-3 p-3 border rounded-3 position-relative" data-step="{{ $index + 1 }}" data-existing="true">
                                    <div class="step-number-badge mb-3">{{ $index + 1 }}</div>
                                    <div class="row g-3">
                                        <div class="col-md-2">
                                            <label class="form-label text-muted small fw-bold">Day Offset</label>
                                            <div class="input-group">
                                                <input type="number" class="form-control bg-light" name="steps[{{ $index + 1 }}][delay]" value="{{ old('steps.'.($index + 1).'.delay', $item->day_offset) }}" placeholder="Days" readonly>
                                                <span class="input-group-text">Days</span>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label text-muted small fw-bold">Title</label>
                                            <input type="text" class="form-control bg-light" name="steps[{{ $index + 1 }}][title]" placeholder="Enter title" value="{{ old('steps.'.($index + 1).'.title', $item->title) }}" readonly>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label text-muted small fw-bold">Priority</label>
                                            <input type="hidden" name="steps[{{ $index + 1 }}][priority]" value="{{ old('steps.'.($index + 1).'.priority', $item->priority) }}">
                                            <select class="form-select bg-light" disabled>
                                                @foreach(['urgent_high' => 'Urgent High', 'very_high' => 'Very High', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low', 'very_low' => 'Very Low'] as $value => $label)
                                                    <option value="{{ $value }}" {{ old('steps.'.($index + 1).'.priority', $item->priority) == $value ? 'selected' : '' }}>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label text-muted small fw-bold">Link</label>
                                            <input type="text" class="form-control bg-light" name="steps[{{ $index + 1 }}][link]" placeholder="Enter link" value="{{ old('steps.'.($index + 1).'.link', $item->link) }}" readonly>
                                        </div>
                                        <div class="col-md-1 d-flex align-items-end justify-content-center">
                                            <button type="button" class="btn btn-white btn-sm text-danger remove-step-btn">
                                                <i class="fi fi-rr-trash"></i>
                                            </button>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label text-muted small fw-bold">Description</label>
                                            <textarea class="form-control bg-light" name="steps[{{ $index + 1 }}][description]" rows="2" placeholder="Enter description" readonly>{{ old('steps.'.($index + 1).'.description', $item->description) }}</textarea>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="text-end mt-4 pt-3 border-top">
                        <a href="{{ route('admin.whatsapp.followup.custom.setup') }}" class="btn btn-light me-2">Cancel</a>
                        <button type="submit" class="btn btn-primary">Update Settings</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@push('css')
<style>
    .step-card {
        background: #f8f9fa;
        border-left: 3px solid #10b981 !important;
    }
    .step-number-badge {
        width: 24px;
        height: 24px;
        background: #10b981;
        color: #fff;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        font-weight: bold;
    }
</style>
@endpush

@push('scripts')
<script>
    $(document).ready(function() {
        let stepCount = {{ $template->items->count() }};

        $('#addStepBtn').click(function() {
            stepCount++;
            const stepHtml = `
                <div class="step-card mb-3 p-3 border rounded-3 position-relative" data-step="${stepCount}">
                    <div class="step-number-badge mb-3">${stepCount}</div>
                    <div class="row g-3">
                        <div class="col-md-2">
                            <label class="form-label text-muted small fw-bold">Day Offset</label>
                            <div class="input-group">
                                <input type="number" class="form-control" name="steps[${stepCount}][delay]" value="7" placeholder="Days">
                                <span class="input-group-text">Days</span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label text-muted small fw-bold">Title</label>
                            <input type="text" class="form-control" name="steps[${stepCount}][title]" placeholder="Enter title">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label text-muted small fw-bold">Priority</label>
                            <select class="form-select" name="steps[${stepCount}][priority]">
                                <option value="urgent_high">Urgent High</option>
                                <option value="very_high">Very High</option>
                                <option value="high">High</option>
                                <option value="medium" selected>Medium</option>
                                <option value="low">Low</option>
                                <option value="very_low">Very Low</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label text-muted small fw-bold">Link</label>
                            <input type="text" class="form-control" name="steps[${stepCount}][link]" placeholder="Enter link">
                        </div>
                        <div class="col-md-1 d-flex align-items-end justify-content-center">
                            <button type="button" class="btn btn-white btn-sm text-danger remove-step-btn">
                                <i class="fi fi-rr-trash"></i>
                            </button>
                        </div>
                        <div class="col-12">
                            <label class="form-label text-muted small fw-bold">Description</label>
                            <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
                                <span class="small text-muted me-1">Insert:</span>
                                <button type="button" class="btn btn-outline-primary btn-sm insert-variable-btn py-0 px-2" data-variable="@{{name}}" style="font-size: 11px;">+ Name</button>
                                <button type="button" class="btn btn-outline-primary btn-sm insert-variable-btn py-0 px-2" data-variable="@{{business_name}}" style="font-size: 11px;">+ Business Name</button>
                                <button type="button" class="btn btn-outline-primary btn-sm insert-variable-btn py-0 px-2" data-variable="@{{phone}}" style="font-size: 11px;">+ Phone</button>
                                <button type="button" class="btn btn-outline-primary btn-sm insert-variable-btn py-0 px-2" data-variable="@{{email}}" style="font-size: 11px;">+ Email</button>
                            </div>
                            <textarea class="form-control" name="steps[${stepCount}][description]" rows="4" placeholder="Enter description"></textarea>
                            <div class="form-text small">Use variables like <code>@{{name}}</code>, <code>@{{business_name}}</code>, <code>@{{phone}}</code>, <code>@{{email}}</code> — they're replaced with the lead's details automatically.</div>
                        </div>
                    </div>
                </div>
            `;
            $('#stepsContainer').append(stepHtml);
            updateRemoveButtons();
            validateDelays();
        });

        $(document).on('click', '.insert-variable-btn', function() {
            const variable = $(this).data('variable');
            const textarea = $(this).closest('.step-card').find('textarea[name*="description"]').get(0);
            if (!textarea) return;
            const start = textarea.selectionStart !== undefined ? textarea.selectionStart : textarea.value.length;
            const end = textarea.selectionEnd !== undefined ? textarea.selectionEnd : textarea.value.length;
            const value = textarea.value;
            textarea.value = value.slice(0, start) + variable + value.slice(end);
            const cursor = start + variable.length;
            textarea.focus();
            textarea.setSelectionRange(cursor, cursor);
        });

        $(document).on('click', '.remove-step-btn', function() {
            $(this).closest('.step-card').remove();
            reorderSteps();
            updateRemoveButtons();
            validateDelays();
        });

        function reorderSteps() {
            stepCount = 0;
            $('#stepsContainer .step-card').each(function() {
                stepCount++;
                $(this).attr('data-step', stepCount);
                $(this).find('.step-number-badge').text(stepCount);
                $(this).find('input[name*="delay"]').attr('name', `steps[${stepCount}][delay]`);
                $(this).find('input[name*="title"]').attr('name', `steps[${stepCount}][title]`);
                $(this).find('[name*="priority"]').attr('name', `steps[${stepCount}][priority]`);
                $(this).find('input[name*="link"]').attr('name', `steps[${stepCount}][link]`);
                $(this).find('textarea[name*="description"]').attr('name', `steps[${stepCount}][description]`);
            });
        }

        function updateRemoveButtons() {
            $('#stepsContainer .step-card .remove-step-btn').show();
        }

        function validateDelays() {
            let isValid = true;
            let previousDelay = -1;

            $('#stepsContainer .step-card').each(function(index) {
                const currentDelayInput = $(this).find('input[name*="[delay]"]');
                const rawValue = currentDelayInput.val().trim();
                const stepNum = index + 1;

                currentDelayInput.removeClass('is-invalid');
                currentDelayInput.parent().next('.invalid-feedback').remove();

                if (rawValue === '') {
                    currentDelayInput.addClass('is-invalid');
                    currentDelayInput.parent().after(`<div class="invalid-feedback d-block">Step ${stepNum} Day Offset is required.</div>`);
                    isValid = false;
                    return;
                }

                const currentDelay = parseInt(rawValue);
                if (currentDelay <= previousDelay) {
                    currentDelayInput.addClass('is-invalid');
                    currentDelayInput.parent().after(`<div class="invalid-feedback d-block">Step ${stepNum} Day Offset must be greater than step ${index}.</div>`);
                    isValid = false;
                }

                previousDelay = currentDelay;
            });

            return isValid;
        }

        $(document).on('input', 'input[name*="[delay]"]', function() {
            validateDelays();
        });

        $('form').submit(function(e) {
            if (!validateDelays()) {
                e.preventDefault();
                const firstInvalid = $('.is-invalid').first();
                if (firstInvalid.length) {
                    $('html, body').animate({ scrollTop: firstInvalid.offset().top - 100 }, 500);
                    firstInvalid.focus();
                }
            }
        });
    });
</script>
@endpush
@endsection
