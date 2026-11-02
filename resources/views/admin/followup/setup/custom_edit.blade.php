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
                    <a href="{{ route('admin.followup.custom.setup') }}">Custom Followup</a>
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
                <h5 class="mb-0">Edit Custom Followup</h5>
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

                <form action="{{ route('admin.followup.custom.setup.update', $template->id) }}" method="POST" novalidate>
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
                        <div id="readOnlyNotice" class="alert alert-info py-2 px-3 mb-3" style="font-size: 0.78rem; {{ count($template->items) == 0 ? 'display: none;' : '' }}">
                            <i class="fi fi-rr-info me-2"></i>
                            Existing steps are read-only to maintain template consistency. To modify follow-ups, please clear all steps and create new ones.
                        </div>
                        <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                            <h6 class="mb-0 fw-bold">Offsets Days</h6>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-danger" id="btnClearAllSteps" {{ count($template->items) == 0 ? 'style="display: none;"' : '' }}>
                                    <i class="fi fi-rr-trash me-1"></i> Clear All Steps
                                </button>
                                <button type="button" class="btn btn-outline-primary btn-sm" id="addStepBtn">
                                    <i class="fi fi-rr-plus me-1"></i> Add Step
                                </button>
                            </div>
                        </div>

                        <div id="stepsContainer">
                            @foreach($template->items as $index => $item)
                            @php $stepNum = $index + 1; @endphp
                            <div class="step-card mb-3 p-3 border rounded-3 position-relative" data-step="{{ $stepNum }}" data-existing="true">
                                <div class="step-number-badge mb-3">{{ $stepNum }}</div>
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label text-muted small fw-bold">Day Offset</label>
                                        <div class="input-group">
                                            <input type="number" class="form-control bg-light" name="steps[{{ $stepNum }}][delay]" value="{{ $item->day_offset }}" placeholder="Days" readonly>
                                            <span class="input-group-text">Days</span>
                                        </div>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label text-muted small fw-bold">Title</label>
                                        <input type="text" class="form-control bg-light" name="steps[{{ $stepNum }}][title]" placeholder="Enter title" value="{{ $item->title }}" readonly>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label text-muted small fw-bold">Priority</label>
                                        <input type="hidden" name="steps[{{ $stepNum }}][priority]" value="{{ $item->priority }}">
                                        <select class="form-select bg-light" disabled>
                                            <option value="urgent_high" {{ $item->priority == 'urgent_high' ? 'selected' : '' }}>Urgent High</option>
                                            <option value="very_high"   {{ $item->priority == 'very_high'   ? 'selected' : '' }}>Very High</option>
                                            <option value="high"        {{ $item->priority == 'high'        ? 'selected' : '' }}>High</option>
                                            <option value="medium"      {{ $item->priority == 'medium'      ? 'selected' : '' }}>Medium</option>
                                            <option value="low"         {{ $item->priority == 'low'         ? 'selected' : '' }}>Low</option>
                                            <option value="very_low"    {{ $item->priority == 'very_low'    ? 'selected' : '' }}>Very Low</option>
                                        </select>
                                    </div>
                                    <div class="col-md-1 d-flex align-items-end justify-content-center">
                                        <button type="button" class="btn btn-white btn-sm text-danger remove-step-btn">
                                            <i class="fi fi-rr-trash"></i>
                                        </button>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label text-muted small fw-bold">Description</label>
                                        <textarea class="form-control bg-light" name="steps[{{ $stepNum }}][description]" rows="2" placeholder="Enter description" readonly>{{ $item->description }}</textarea>
                                    </div>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="text-end mt-4 pt-3 border-top">
                        <a href="{{ route('admin.followup.custom.setup') }}" class="btn btn-light me-2">Cancel</a>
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
        let stepCount = {{ count($template->items) }};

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
                                <option value="medium" selected>Medium</option>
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
                            <label class="form-label text-muted small fw-bold">Description</label>
                            <textarea class="form-control" name="steps[${stepCount}][description]" rows="2" placeholder="Enter description"></textarea>
                        </div>
                    </div>
                </div>
            `;
            $('#stepsContainer').append(stepHtml);
            $('#btnClearAllSteps').show();
            updateRemoveButtons();
            validateDelays();
        });

        $(document).on('click', '#btnClearAllSteps', function() {
            Swal.fire({
                title: 'Are you sure?',
                text: "This will remove all follow-up steps. You will need to create new ones if you want to save.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Yes, clear all'
            }).then((result) => {
                if (result.isConfirmed) {
                    $('#stepsContainer').empty();
                    $('#btnClearAllSteps').hide();
                    $('#readOnlyNotice').hide();
                    stepCount = 0;
                }
            });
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
