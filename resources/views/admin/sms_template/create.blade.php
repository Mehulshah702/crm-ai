@extends('admin.layouts.admin')

@section('content')
    @php($editing = isset($template) && $template)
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
                        <a href="{{ route('admin.sms-template.index') }}">SMS Template</a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $editing ? 'Edit' : 'Create' }}</li>
                </ol>
            </nav>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="card overflow-hidden">
                <div class="card-header border-0 pb-0">
                    <h5 class="mb-0">{{ $editing ? 'Edit' : 'Create' }} SMS Template</h5>
                </div>
                <div class="card-body">
                    <form action="{{ $editing ? route('admin.sms-template.update', $template->id) : route('admin.sms-template.store') }}"
                        method="POST" id="smsTemplateForm">
                        @csrf
                        @if ($editing)
                            @method('PUT')
                        @endif
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-bold">Template Name</label>
                                <input type="text" class="form-control @error('name') is-invalid @enderror" name="name"
                                    value="{{ old('name', $editing ? $template->name : '') }}"
                                    placeholder="Enter template name">
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-bold">SMS Service Provider <span class="text-danger">*</span></label>
                                @php($selectedProvider = old('provider', $editing ? $template->provider : ''))
                                <select class="form-select @error('provider') is-invalid @enderror" name="provider">
                                    <option value="" {{ $selectedProvider ? '' : 'selected' }} disabled>Select provider</option>
                                    @foreach ($providers as $provider)
                                        <option value="{{ $provider }}" {{ $selectedProvider === $provider ? 'selected' : '' }}>{{ $provider }}</option>
                                    @endforeach
                                </select>
                                @error('provider')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">
                                Template ID @if ($editing)<span class="text-danger">*</span>@endif
                            </label>
                            <input type="text" class="form-control @error('template_id') is-invalid @enderror" name="template_id"
                                value="{{ old('template_id', $editing ? $template->template_id : '') }}"
                                placeholder="Paste the Template ID from your SMS provider">
                            @error('template_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <small class="text-muted d-block mt-1">
                                <i class="fi fi-rr-info me-1"></i>Copy the Template ID from your SMS provider (e.g. MSG91) and paste it here.
                            </small>
                        </div>

                        <div class="mb-2">
                            <label class="form-label text-muted small fw-bold mb-1">Insert Parameter</label>
                            <p class="text-muted small mb-2">
                                Click a variable to insert it into the message. Variables are mapped to lead/contact values
                                using the <code>##variable##</code> format (MSG91 compatible).
                            </p>

                            {{-- Lead Variables --}}
                            <div class="mb-1">
                                <span class="badge bg-primary-subtle text-primary fw-semibold mb-2 d-inline-block" style="font-size:0.72rem;">Lead Variables</span>
                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    @foreach ($leadVariables as $variable)
                                        <button type="button"
                                            class="btn btn-light btn-sm border insert-var-btn"
                                            data-var="{{ $variable['key'] }}">
                                            <i class="fi fi-rr-plus me-1 text-primary"></i>{{ $variable['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            {{-- Contact Variables --}}
                            <div class="mb-1">
                                <span class="badge bg-success-subtle text-success fw-semibold mb-2 d-inline-block" style="font-size:0.72rem;">Contact Variables</span>
                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    @foreach ($contactVariables as $variable)
                                        <button type="button"
                                            class="btn btn-light btn-sm border insert-var-btn"
                                            data-var="{{ $variable['key'] }}">
                                            <i class="fi fi-rr-plus me-1 text-success"></i>{{ $variable['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">SMS Message</label>
                            <textarea class="form-control @error('message') is-invalid @enderror" id="smsMessage" name="message" rows="5"
                                placeholder="Type your SMS message. Use ##variable## for dynamic lead values.">{{ old('message', $editing ? $template->message : '') }}</textarea>
                            @error('message')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="d-flex justify-content-between mt-1">
                                <small class="text-muted">Use parameters above to personalise the message.</small>
                                <small class="text-muted"><span id="charCount">0</span> characters</small>
                            </div>
                        </div>

                        @if (\App\SetuSms\SetuSms::enabled())
                            {{-- Only for templates sent through Setu-SMS: tells the AI auto-reply when this one fits (it picks, it never writes) --}}
                            <div class="mb-3" id="aiHintBox" style="display:none;">
                                <label class="form-label text-muted small fw-bold"><i class="fi fi-rr-magic-wand me-1"></i>When should the AI use this? <span class="fw-normal">(optional)</span></label>
                                <input type="text" class="form-control @error('ai_hint') is-invalid @enderror" name="ai_hint" maxlength="300"
                                    value="{{ old('ai_hint', $editing ? $template->ai_hint : '') }}"
                                    placeholder="e.g. The customer asks for the price or a discount">
                                @error('ai_hint')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <small class="text-muted d-block mt-1">If AI auto-reply is on (SMS Templates list → AI replies by SMS), the AI may send this template to a customer whose text matches. It only picks a template, it never writes its own text.</small>
                            </div>
                            <script>
                                (function () {
                                    var sel = document.querySelector('select[name="provider"]'), box = document.getElementById('aiHintBox');
                                    function sync() { if (sel && box) box.style.display = sel.value === @json(\App\SetuSms\SetuSms::PROVIDER) ? '' : 'none'; }
                                    if (sel) { sel.addEventListener('change', sync); } sync();
                                })();
                            </script>
                        @endif

                        <div class="text-end mt-4 pt-3 border-top">
                            <a href="{{ route('admin.sms-template.index') }}" class="btn btn-light me-2">Cancel</a>
                            <button type="submit" class="btn btn-primary">{{ $editing ? 'Update' : 'Save' }} Template</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card overflow-hidden">
                <div class="card-header border-0 pb-0">
                    <h6 class="mb-0">Preview</h6>
                </div>
                <div class="card-body">
                    <div class="sms-preview p-3 rounded-3">
                        <p class="mb-0" id="smsPreview"><span class="text-muted">Your message preview will appear here...</span></p>
                    </div>
                    <hr>
                    <h6 class="text-muted small fw-bold mb-2 d-flex align-items-center gap-1">
                        <span class="badge bg-primary-subtle text-primary" style="font-size:0.68rem;">Lead</span> Variables
                    </h6>
                    <ul class="list-unstyled mb-3 small">
                        @foreach ($leadVariables as $variable)
                            <li class="d-flex justify-content-between py-1 border-bottom">
                                <code>{{ '##' . $variable['key'] . '##' }}</code>
                                <span class="text-muted">{{ $variable['label'] }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <h6 class="text-muted small fw-bold mb-2 d-flex align-items-center gap-1">
                        <span class="badge bg-success-subtle text-success" style="font-size:0.68rem;">Contact</span> Variables
                    </h6>
                    <ul class="list-unstyled mb-0 small">
                        @foreach ($contactVariables as $variable)
                            <li class="d-flex justify-content-between py-1 border-bottom">
                                <code>{{ '##' . $variable['key'] . '##' }}</code>
                                <span class="text-muted">{{ $variable['label'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>

@push('css')
    <style>
        .sms-preview {
            background: #f0f4ff;
            border: 1px solid var(--bs-border-color);
            min-height: 90px;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .insert-var-btn {
            font-size: 0.78rem;
        }
        .sms-preview .var-chip {
            background: rgba(var(--bs-primary-rgb), 0.12);
            color: var(--bs-primary);
            border-radius: 4px;
            padding: 0 4px;
            font-weight: 600;
        }
    </style>
@endpush

@push('scripts')
    <script>
        $(document).ready(function() {
            const $message = $('#smsMessage');
            const $preview = $('#smsPreview');
            const $charCount = $('#charCount');
            const OPEN = '##';
            const CLOSE = '##';

            function insertAtCursor(textarea, text) {
                const el = textarea.get(0);
                const start = el.selectionStart;
                const end = el.selectionEnd;
                const value = el.value;
                el.value = value.substring(0, start) + text + value.substring(end);
                const pos = start + text.length;
                el.selectionStart = el.selectionEnd = pos;
                el.focus();
            }

            function escapeHtml(str) {
                return str.replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;');
            }

            function updatePreview() {
                const raw = $message.val();
                $charCount.text(raw.length);

                if (!raw.trim()) {
                    $preview.html('<span class="text-muted">Your message preview will appear here...</span>');
                    return;
                }

                let html = escapeHtml(raw).replace(/##([\w.]+)##/g, function(_, name) {
                    return '<span class="var-chip">' + OPEN + name + CLOSE + '</span>';
                });
                $preview.html(html);
            }

            $('.insert-var-btn').on('click', function() {
                const variable = OPEN + $(this).data('var') + CLOSE;
                insertAtCursor($message, variable);
                updatePreview();
            });

            $message.on('input', updatePreview);

            updatePreview();
        });
    </script>
@endpush
@endsection
