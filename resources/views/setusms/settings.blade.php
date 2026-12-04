@extends('admin.layouts.admin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div class="clearfix">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Setu-SMS</li>
                </ol>
            </nav>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success py-2">{{ session('success') }}</div>
    @endif

    <p class="text-muted small">
        Setu-SMS sends SMS from your employees' own phones. It is separate from MSG91 (Bulk SMS, SMS templates and SMS providers): the two share no template and no setting.
    </p>

    @include('setusms.partials.link_status', ['link' => $link])
    @include('setusms.partials.ai_settings', ['ai' => $ai])

    <div class="card overflow-hidden mb-3">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h6 class="card-title mb-0"><i class="fi fi-rr-document me-1"></i> Setu-SMS templates <span class="text-muted fw-normal small">· read-only here</span></h6>
            <span class="badge bg-secondary">{{ $templates->count() }}</span>
        </div>
        <div class="card-body">
            <p class="text-muted small mb-3">
                These are made, changed and deleted only through MCP (<code>create_setusms_template</code>, <code>update_setusms_template</code>, <code>delete_setusms_template</code>).
                Employees pick them in a lead's Messenger tab and in Setu-SMS (website and app), and the AI may choose one to answer a customer. MSG91 templates are never shown here.
            </p>
            @forelse ($templates as $t)
                <div class="border rounded-3 p-2 mb-2">
                    <div class="fw-semibold">{{ $t->name }} <span class="text-muted fw-normal small">· #{{ $t->id }}</span></div>
                    <div class="small" style="white-space:pre-wrap">{{ $t->message }}</div>
                    @if ($t->ai_hint)
                        <div class="small text-muted mt-1"><i class="fi fi-rr-magic-wand me-1"></i>AI uses it when: {{ $t->ai_hint }}</div>
                    @endif
                </div>
            @empty
                <div class="alert alert-light border mb-0">No Setu-SMS templates yet. Ask your MCP assistant to create one with <code>create_setusms_template</code>.</div>
            @endforelse
            <details class="mt-3">
                <summary class="small text-muted">Placeholders a template may use</summary>
                <div class="row g-1 mt-1 small">
                    @foreach ($variables as $key => $label)
                        <div class="col-sm-6 col-lg-4 d-flex justify-content-between"><span>{{ $label }}</span><code>##{{ $key }}##</code></div>
                    @endforeach
                </div>
            </details>
        </div>
    </div>
@endsection
