@extends('admin.layouts.admin')

@section('title', 'Manual Call Follow-ups')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div class="clearfix">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                    <li class="breadcrumb-item">Automation</li>
                    <li class="breadcrumb-item active" aria-current="page">Manual call follow-ups</li>
                </ol>
            </nav>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">
                    <h6 class="card-title mb-0"><i class="fi fi-rr-phone-plus me-1"></i> Schedule a call</h6>
                </div>
                <div class="card-body">
                    <p class="text-muted small mb-3">
                        In addition to the automatic stage schedule. The call card appears in
                        <b>Today's Call Follow-ups</b> on the chosen day, and is completed automatically
                        when a connected call with the lead is recorded.
                    </p>

                    @if (session('success'))
                        <div class="alert alert-success py-2 small">{{ session('success') }}</div>
                    @endif
                    @if ($errors->any())
                        <div class="alert alert-danger py-2 small">{{ $errors->first() }}</div>
                    @endif

                    <form method="POST" action="{{ route('admin.followup.manual.store') }}" id="manualCallForm">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Lead <span class="text-danger">*</span></label>
                            <select name="lead_id" id="manualCallLead" class="form-control" required style="width:100%"></select>
                            <div class="form-text">Search by name, phone, email or lead #.</div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label class="form-label">Day of call <span class="text-danger">*</span></label>
                                <input type="date" name="date" class="form-control" required min="{{ now()->toDateString() }}"
                                    value="{{ old('date', now()->toDateString()) }}">
                            </div>
                            <div class="col-5">
                                <label class="form-label">Time</label>
                                <input type="time" name="time" class="form-control" value="{{ old('time', '10:00') }}">
                            </div>
                        </div>
                        <div class="mb-2">
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm btn-light" data-mc-day="0">Today</button>
                                <button type="button" class="btn btn-sm btn-light" data-mc-day="1">Tomorrow</button>
                                <button type="button" class="btn btn-sm btn-light" data-mc-day="3">In 3 days</button>
                                <button type="button" class="btn btn-sm btn-light" data-mc-day="7">Next week</button>
                            </div>
                        </div>
                        <div class="mb-3 mt-3">
                            <label class="form-label">Priority of call <span class="text-danger">*</span></label>
                            <select name="priority" class="form-select" required>
                                @foreach ($priorities as $p)
                                    <option value="{{ $p }}" @selected(old('priority', 'medium') === $p)>{{ ucwords(str_replace('_', ' ', $p)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Title</label>
                            <input type="text" name="title" class="form-control" maxlength="255" placeholder="Manual call" value="{{ old('title') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Note for the caller</label>
                            <textarea name="description" class="form-control" rows="3" maxlength="2000" placeholder="What to discuss on this call…">{{ old('description') }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-primary w-100"><i class="fi fi-rr-calendar-plus me-1"></i> Schedule call</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card overflow-hidden">
                <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h6 class="card-title mb-0">Manual call follow-ups</h6>
                    <div class="btn-group btn-group-sm">
                        @foreach (['upcoming' => 'Upcoming', 'past' => 'Done / past', 'all' => 'All'] as $k => $label)
                            <a href="{{ route('admin.followup.manual.index', ['show' => $k]) }}" class="btn {{ $show === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</a>
                        @endforeach
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Day</th>
                                    <th>Lead</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th>By</th>
                                    <th class="text-end pe-3"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($followups as $f)
                                    @php($lead = $f->lead)
                                    <tr>
                                        <td class="ps-3 text-nowrap">
                                            <div class="fw-semibold">{{ $f->followup_date->isToday() ? 'Today' : $f->followup_date->format('d M Y') }}</div>
                                            <div class="small text-muted">{{ $f->followup_date->format('h:i A') }}</div>
                                        </td>
                                        <td>
                                            @if ($lead)
                                                @php($leadUrl = $lead->pipeline && $lead->pipeline->datasource_pipeline_id
                                                    ? route('admin.datasource.index', ['ds_pipeline_id' => $lead->pipeline->datasource_pipeline_id, 'lead_id' => $lead->id])
                                                    : route('admin.pipelines.index', ['pipeline_id' => $lead->pipeline_id, 'lead_id' => $lead->id, 'open_tab' => 'upcoming']))
                                                <a href="{{ $leadUrl }}" class="fw-semibold">
                                                    {{ $lead->contact->name ?? $lead->title }}</a>
                                                <div class="small text-muted">
                                                    {{ $lead->contact?->phones->first()?->phone }}
                                                    · {{ $lead->pipeline->name ?? '' }} › {{ $lead->stage->name ?? '' }}
                                                </div>
                                            @endif
                                            <div class="small">{{ $f->title }}@if ($f->description) — <span class="text-muted">{{ \Illuminate\Support\Str::limit($f->description, 80) }}</span>@endif</div>
                                        </td>
                                        <td><span class="badge bg-light text-dark">{{ ucwords(str_replace('_', ' ', $f->priority)) }}</span></td>
                                        <td>
                                            @php($cls = ['in_progress' => 'bg-warning', 'pending' => 'bg-info', 'completed' => 'bg-success', 'missed' => 'bg-danger', 'cancelled' => 'bg-secondary', 'rescheduled' => 'bg-secondary'][$f->status] ?? 'bg-secondary')
                                            <span class="badge {{ $cls }}">{{ $f->status === 'in_progress' ? 'Due today' : ucfirst($f->status) }}</span>
                                        </td>
                                        <td class="small text-muted">{{ $f->creator->name ?? '-' }}</td>
                                        <td class="text-end pe-3">
                                            @if (in_array($f->status, ['pending', 'in_progress']))
                                                <form method="POST" action="{{ route('admin.followup.manual.destroy', $f) }}" onsubmit="return confirm('Cancel this call follow-up?');">
                                                    @csrf @method('DELETE')
                                                    <button class="btn btn-sm btn-outline-danger" type="submit">Cancel</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-4">No manual call follow-ups here yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($followups->hasPages())
                    <div class="card-footer">{{ $followups->links() }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    jQuery(function($) {
        $('#manualCallLead').select2({
            placeholder: 'Search lead…',
            minimumInputLength: 0,
            ajax: {
                url: '{{ route('admin.followup.manual.leads') }}',
                dataType: 'json',
                delay: 250,
                data: function(params) { return { q: params.term || '' }; },
                processResults: function(data) { return { results: data.results || [] }; }
            }
        });

        @if (request('lead_id'))
            $.getJSON('{{ route('admin.followup.manual.leads') }}', { q: '{{ (int) request('lead_id') }}' }, function(d) {
                var r = (d.results || []).find(function(x) { return String(x.id) === '{{ (int) request('lead_id') }}'; });
                if (r) $('#manualCallLead').append(new Option(r.text, r.id, true, true)).trigger('change');
            });
        @endif

        $('[data-mc-day]').on('click', function() {
            var d = new Date();
            d.setDate(d.getDate() + parseInt($(this).data('mc-day'), 10));
            var s = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            $('#manualCallForm [name="date"]').val(s);
        });
    });
</script>
@endpush
