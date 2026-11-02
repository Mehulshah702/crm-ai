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
                    <a href="{{ route('admin.followup.setup') }}">Followup Setup</a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">Create</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card overflow-hidden">
            <div class="card-header d-flex align-items-center justify-content-between border-0 pb-0">
                <h5 class="mb-0">Create Followup Setup</h5>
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

                <form action="{{ route('admin.followup.setup.store') }}" method="POST" novalidate>
                    @csrf
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label text-muted small fw-bold">Setup Title</label>
                            <input type="text" class="form-control @error('title') is-invalid @enderror" name="title" placeholder="Enter setup title" value="{{ old('title') }}">
                        </div>
                        <div class="col-md-6 d-flex align-items-end pb-2">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="set_as_default" checked disabled>
                                <label class="form-check-label text-muted small fw-bold" for="set_as_default">
                                    Set as default
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h6 class="mb-0 fw-bold">Offsets Days</h6>
                            <button type="button" class="btn btn-outline-primary btn-sm" id="addStepBtn">
                                <i class="fi fi-rr-plus me-1"></i> Add Step
                            </button>
                        </div>

                        <div id="stepsContainer">
                            {{-- Step 1 (Default) --}}
                            <div class="step-card mb-3 p-3 border rounded-3 position-relative" data-step="1">
                                <div class="step-number-badge mb-3">1</div>
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label text-muted small fw-bold">Day Offset</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control" name="steps[1][delay]" value="0" placeholder="Days">
                                            <span class="input-group-text">Days</span>
                                        </div>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label text-muted small fw-bold">Title</label>
                                        <input type="text" class="form-control" name="steps[1][title]" placeholder="Enter title">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label text-muted small fw-bold">Priority</label>
                                        <select class="form-select" name="steps[1][priority]">
                                            <option value="urgent_high">Urgent High</option>
                                            <option value="very_high">Very High</option>
                                            <option value="high">High</option>
                                            <option value="medium">Medium</option>
                                            <option value="low">Low</option>
                                            <option value="very_low">Very Low</option>
                                        </select>
                                    </div>
                                    <div class="col-md-1 d-flex align-items-end justify-content-center">
                                        <button type="button" class="btn btn-white btn-sm text-danger remove-step-btn" style="display: none;">
                                            <i class="fi fi-rr-trash"></i>
                                        </button>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label text-muted small fw-bold">Description (Template)</label>
                                        <textarea class="form-control" name="steps[1][description]" rows="2" placeholder="Enter description (template)"></textarea>
                                        <label class="form-label text-muted small fw-bold mt-2 mb-1">AI Notes</label>
                                        <textarea class="form-control" name="steps[1][ai_notes]" rows="2" placeholder="Notes for the AI handling this follow-up (not sent to the lead)"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="text-end mt-4 pt-3 border-top">
                        <a href="{{ route('admin.followup.setup') }}" class="btn btn-light me-2">Cancel</a>
                        <button type="submit" class="btn btn-primary">Save Settings</button>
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
        border-left: 3px solid var(--bs-primary) !important;
    }
    .step-number-badge {
        width: 24px;
        height: 24px;
        background: var(--bs-primary);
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
        let stepCount = 1;

        $('#addStepBtn').click(function() {
            stepCount++;
            const stepHtml = `
                <div class="step-card mb-3 p-3 border rounded-3 position-relative" data-step="${stepCount}">
                    <div class="step-number-badge mb-3">${stepCount}</div>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label text-muted small fw-bold">Day Offset</label>
                            <div class="input-group">
                                <input type="number" class="form-control" name="steps[${stepCount}][delay]" value="7" placeholder="Days">
                                <span class="input-group-text">Days</span>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label text-muted small fw-bold">Title</label>
                            <input type="text" class="form-control" name="steps[${stepCount}][title]" placeholder="Enter title">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label text-muted small fw-bold">Priority</label>
                            <select class="form-select" name="steps[${stepCount}][priority]">
                                <option value="urgent_high">Urgent High</option>
                                <option value="very_high">Very High</option>
                                <option value="high">High</option>
                                <option value="medium">Medium</option>
                                <option value="low">Low</option>
                                <option value="very_low">Very Low</option>
                            </select>
                        </div>
                        <div class="col-md-1 d-flex align-items-end justify-content-center">
                            <button type="button" class="btn btn-white btn-sm text-danger remove-step-btn">
                                <i class="fi fi-rr-trash"></i>
                            </button>
                        </div>
                        <div class="col-12">
                            <label class="form-label text-muted small fw-bold">Description (Template)</label>
                            <textarea class="form-control" name="steps[${stepCount}][description]" rows="2" placeholder="Enter description (template)"></textarea>
                            <label class="form-label text-muted small fw-bold mt-2 mb-1">AI Notes</label>
                            <textarea class="form-control" name="steps[${stepCount}][ai_notes]" rows="2" placeholder="Notes for the AI handling this follow-up (not sent to the lead)"></textarea>
                        </div>
                    </div>
                </div>
            `;
            $('#stepsContainer').append(stepHtml);
            updateRemoveButtons();
            validateDelays();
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
                $(this).find('select[name*="priority"]').attr('name', `steps[${stepCount}][priority]`);
                $(this).find('textarea[name*="description"]').attr('name', `steps[${stepCount}][description]`);
                $(this).find('textarea[name*="ai_notes"]').attr('name', `steps[${stepCount}][ai_notes]`);
            });
        }

        function updateRemoveButtons() {
            const cards = $('#stepsContainer .step-card');
            if (cards.length <= 1) {
                cards.find('.remove-step-btn').hide();
            } else {
                cards.find('.remove-step-btn').show();
            }
        }

        function validateDelays() {
            let isValid = true;
            let previousDelay = -1;

            $('#stepsContainer .step-card').each(function(index) {
                const currentDelayInput = $(this).find('input[name*="[delay]"]');
                const rawValue = currentDelayInput.val().trim();
                const stepNum = index + 1;
                
                // Clear existing feedback
                currentDelayInput.removeClass('is-invalid');
                currentDelayInput.parent().next('.invalid-feedback').remove();

                if (rawValue === '') {
                    currentDelayInput.addClass('is-invalid');
                    currentDelayInput.parent().after(`<div class="invalid-feedback d-block">The Step ${stepNum} Day Offset field is required when steps is present.</div>`);
                    isValid = false;
                    return; // Continue to next card
                }

                const currentDelay = parseInt(rawValue);
                if (currentDelay <= previousDelay) {
                    currentDelayInput.addClass('is-invalid');
                    currentDelayInput.parent().after(`<div class="invalid-feedback d-block">The Step ${stepNum} Day Offset must be greater than step ${index} delay.</div>`);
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
                // Scroll to the first invalid input
                const firstInvalid = $('.is-invalid').first();
                if (firstInvalid.length) {
                    $('html, body').animate({
                        scrollTop: firstInvalid.offset().top - 100
                    }, 500);
                    firstInvalid.focus();
                }
            }
        });
    });
</script>
@endpush
@endsection
