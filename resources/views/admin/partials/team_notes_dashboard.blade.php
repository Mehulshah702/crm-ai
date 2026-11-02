@if(auth()->user()->can('team_notes.view'))
@if($todayTeamNote)
<div class="card mb-3 team-notes-dashboard-card">
    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
            <h6 class="card-title mb-0"><i class="fi fi-rr-document me-2 text-primary"></i>Team Note — Today</h6>
            <small class="text-muted">{{ now()->format('l, d M Y') }}</small>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#teamNotesHistoryModal">
                <i class="fi fi-rr-time-past me-1"></i> History
            </button>
        </div>
    </div>
    <div class="card-body">
        <div class="team-note-today">
            <div class="d-flex align-items-center gap-2 mb-2">
                <div class="avatar avatar-sm bg-primary-subtle text-primary rounded-circle">
                    {{ strtoupper(substr($todayTeamNote->creator->name ?? 'U', 0, 1)) }}
                </div>
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-semibold">{{ $todayTeamNote->creator->name ?? 'Unknown' }}</div>
                    <small class="text-muted">{{ $todayTeamNote->created_at->diffForHumans() }}</small>
                </div>
                <span class="badge bg-success-subtle text-success">Active Today</span>
            </div>
            <div class="team-note-today-body">{!! nl2br(e($todayTeamNote->content)) !!}</div>
            @if(!empty($todayTeamNote->attachments))
                <div class="d-flex flex-wrap gap-2 mt-3">
                    @foreach($todayTeamNote->attachments as $att)
                        <a href="{{ $att['url'] ?? asset($att['path']) }}" target="_blank">
                            <img src="{{ $att['url'] ?? asset($att['path']) }}" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:8px;border:1px solid var(--bs-border-color);">
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@else
<div class="d-flex align-items-center justify-content-between gap-2 mb-3 px-3 py-2 team-notes-empty-strip">
    <div class="d-flex align-items-center gap-2 text-muted small">
        <i class="fi fi-rr-document text-primary"></i>
        <span>No team note added for today.</span>
    </div>
    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0" data-bs-toggle="modal" data-bs-target="#teamNotesHistoryModal">
        <i class="fi fi-rr-time-past me-1"></i> History
    </button>
</div>
@endif

<div class="modal fade" id="teamNotesHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fi fi-rr-time-past me-2"></i>Team Notes History</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @if($teamNotesHistory->isEmpty())
                    <div class="text-center text-muted py-4">
                        <i class="fi fi-rr-document fs-1 mb-2 d-block"></i>
                        No previous team notes.
                    </div>
                @else
                    <ul class="team-notes-timeline">
                        @foreach($teamNotesHistory as $note)
                            <li class="team-notes-timeline-item">
                                <div class="team-notes-timeline-dot"></div>
                                <div class="team-notes-timeline-content">
                                    <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap gap-2">
                                        <div class="fw-semibold">
                                            {{ $note->creator->name ?? 'Unknown' }}
                                        </div>
                                        <small class="text-muted">{{ $note->created_at->format('d M Y, h:i A') }}</small>
                                    </div>
                                    <div class="team-note-history-body">{!! nl2br(e($note->content)) !!}</div>
                                    @if(!empty($note->attachments))
                                        <div class="d-flex flex-wrap gap-2 mt-2">
                                            @foreach($note->attachments as $att)
                                                <a href="{{ $att['url'] ?? asset($att['path']) }}" target="_blank">
                                                    <img src="{{ $att['url'] ?? asset($att['path']) }}" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:6px;border:1px solid var(--bs-border-color);">
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@push('css')
<style>
    .team-note-today-body {
        font-size: 0.95rem;
        white-space: pre-wrap;
        word-break: break-word;
    }
    .team-notes-empty-strip {
        background: var(--bs-tertiary-bg, rgba(0,0,0,0.02));
        border: 1px dashed var(--bs-border-color);
        border-radius: 8px;
    }
    .team-note-history-body {
        font-size: 0.9rem;
        white-space: pre-wrap;
        word-break: break-word;
    }
    .team-notes-timeline {
        list-style: none;
        margin: 0;
        padding: 0 0 0 22px;
        position: relative;
    }
    .team-notes-timeline::before {
        content: '';
        position: absolute;
        left: 8px;
        top: 4px;
        bottom: 4px;
        width: 2px;
        background: var(--bs-border-color);
    }
    .team-notes-timeline-item {
        position: relative;
        padding: 0 0 18px 8px;
    }
    .team-notes-timeline-dot {
        position: absolute;
        left: -19px;
        top: 4px;
        width: 12px;
        height: 12px;
        border-radius: 50%;
        background: var(--bs-primary);
        border: 2px solid var(--bs-body-bg);
        box-shadow: 0 0 0 2px var(--bs-primary);
    }
    .team-notes-timeline-content {
        background: var(--bs-tertiary-bg, rgba(0,0,0,0.02));
        padding: 10px 12px;
        border-radius: 8px;
        border: 1px solid var(--bs-border-color);
    }
</style>
@endpush
@endif
