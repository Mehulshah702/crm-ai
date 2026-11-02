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
                <li class="breadcrumb-item active" aria-current="page">Team Notes</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        @can('team_notes.view')
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#teamNotesHistoryModal">
                <i class="fi fi-rr-time-past me-1"></i> History
            </button>
        @endcan
        @can('team_notes.create')
            @if(! $todayTeamNote)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#teamNoteModal" id="openCreateNoteBtn">
                    <i class="fi fi-rr-plus me-1"></i> Add Today's Team Note
                </button>
            @else
                <button type="button" class="btn btn-secondary" disabled title="Today's note already added">
                    <i class="fi fi-rr-check me-1"></i> Today's Note Added
                </button>
            @endif
        @endcan
    </div>
</div>

@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="card-title mb-0"><i class="fi fi-rr-document me-2 text-primary"></i>Today's Team Note</h5>
                    <small class="text-muted">{{ now()->format('l, d M Y') }}</small>
                </div>
                @if($todayTeamNote)
                    <span class="badge bg-success-subtle text-success">Active</span>
                @else
                    <span class="badge bg-secondary-subtle text-secondary">Not Added</span>
                @endif
            </div>
            <div class="card-body">
                @if($todayTeamNote)
                    <div class="team-note-card-inner">
                        <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <div class="avatar bg-primary-subtle text-primary rounded-circle">
                                    {{ strtoupper(substr($todayTeamNote->creator->name ?? 'U', 0, 1)) }}
                                </div>
                                <div>
                                    <div class="fw-semibold">{{ $todayTeamNote->creator->name ?? 'Unknown' }}</div>
                                    <small class="text-muted">{{ $todayTeamNote->created_at->diffForHumans() }}</small>
                                </div>
                            </div>
                            <div class="d-flex gap-1">
                                @can('team_notes.edit')
                                    <button type="button" class="btn btn-sm btn-outline-primary edit-note-btn"
                                        data-id="{{ $todayTeamNote->id }}"
                                        data-content="{{ $todayTeamNote->content }}"
                                        data-pinned="{{ $todayTeamNote->pinned ? 1 : 0 }}"
                                        data-attachments='@json($todayTeamNote->attachments ?? [])'>
                                        <i class="fi fi-rr-pencil me-1"></i> Edit
                                    </button>
                                @endcan
                                @can('team_notes.delete')
                                    <form action="{{ route('admin.team-notes.destroy', $todayTeamNote->id) }}" method="POST" class="d-inline delete-form">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="fi fi-rr-trash me-1"></i> Delete
                                        </button>
                                    </form>
                                @endcan
                            </div>
                        </div>
                        <div class="team-note-content">{!! nl2br(e($todayTeamNote->content)) !!}</div>
                        @if(!empty($todayTeamNote->attachments))
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                @foreach($todayTeamNote->attachments as $att)
                                    <a href="{{ $att['url'] ?? asset($att['path']) }}" target="_blank" class="team-note-attachment">
                                        <img src="{{ $att['url'] ?? asset($att['path']) }}" alt="{{ $att['name'] ?? '' }}">
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @else
                    <div class="text-center text-muted py-5">
                        <i class="fi fi-rr-document fs-1 mb-2 d-block"></i>
                        No team note added for today yet.
                        @can('team_notes.create')
                            <div class="mt-3">
                                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#teamNoteModal">
                                    <i class="fi fi-rr-plus me-1"></i> Add Today's Team Note
                                </button>
                            </div>
                        @endcan
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@can('team_notes.create')
<div class="modal fade" id="teamNoteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form id="teamNoteForm" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="note_id" id="teamNoteId" value="">
                <div class="modal-header">
                    <h5 class="modal-title" id="teamNoteModalTitle">Add Today's Team Note</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Content</label>
                        <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                            <button type="button" class="btn btn-sm btn-light emoji-btn" data-emoji="😀">😀</button>
                            <button type="button" class="btn btn-sm btn-light emoji-btn" data-emoji="👍">👍</button>
                            <button type="button" class="btn btn-sm btn-light emoji-btn" data-emoji="🎉">🎉</button>
                            <button type="button" class="btn btn-sm btn-light emoji-btn" data-emoji="🔥">🔥</button>
                            <button type="button" class="btn btn-sm btn-light emoji-btn" data-emoji="✅">✅</button>
                            <button type="button" class="btn btn-sm btn-light emoji-btn" data-emoji="⚠️">⚠️</button>
                            <button type="button" class="btn btn-sm btn-light emoji-btn" data-emoji="❤️">❤️</button>
                            <button type="button" class="btn btn-sm btn-light emoji-btn" data-emoji="📌">📌</button>
                        </div>
                        <textarea name="content" id="teamNoteContent" class="form-control" rows="6" placeholder="Write a note for your team..." required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Images (optional)</label>
                        <input type="file" name="attachments[]" id="teamNoteAttachments" class="form-control" multiple accept="image/*">
                        <small class="text-muted">You can attach multiple images. Max 5 MB each.</small>
                    </div>
                    <div id="existingAttachments" class="d-flex flex-wrap gap-2 mb-2"></div>
                    <input type="hidden" name="pinned" value="0">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="teamNoteSubmitBtn">Save Note</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endcan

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
                                        <div class="fw-semibold">{{ $note->creator->name ?? 'Unknown' }}</div>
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
    .team-note-card-inner .team-note-content {
        white-space: pre-wrap;
        word-break: break-word;
    }
    .team-note-attachment img {
        width: 80px;
        height: 80px;
        object-fit: cover;
        border-radius: 8px;
        border: 1px solid var(--bs-border-color);
    }
    .emoji-btn {
        font-size: 1.1rem;
        padding: 2px 8px;
    }
    .existing-att-item {
        position: relative;
        width: 80px;
        height: 80px;
    }
    .existing-att-item img {
        width: 80px;
        height: 80px;
        object-fit: cover;
        border-radius: 8px;
        border: 1px solid var(--bs-border-color);
    }
    .existing-att-item .remove-att {
        position: absolute;
        top: -6px;
        right: -6px;
        background: var(--bs-danger);
        color: #fff;
        border: none;
        border-radius: 50%;
        width: 22px;
        height: 22px;
        font-size: 12px;
        line-height: 1;
        cursor: pointer;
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

@push('scripts')
<script>
$(function() {
    const csrfToken = '{{ csrf_token() }}';
    const storeUrl = '{{ route("admin.team-notes.store") }}';
    const updateUrlBase = '{{ url("team-notes") }}';
    const $modal = $('#teamNoteModal');
    const $form = $('#teamNoteForm');
    const $content = $('#teamNoteContent');
    const $idField = $('#teamNoteId');
    const $title = $('#teamNoteModalTitle');
    const $existing = $('#existingAttachments');
    const $submitBtn = $('#teamNoteSubmitBtn');

    function resetForm() {
        if ($form.length) $form[0].reset();
        $idField.val('');
        $title.text("Add Today's Team Note");
        $existing.empty();
    }

    $('#openCreateNoteBtn').on('click', resetForm);

    $('.emoji-btn').on('click', function() {
        const emoji = $(this).data('emoji');
        const el = $content[0];
        if (!el) return;
        const start = el.selectionStart, end = el.selectionEnd;
        const val = $content.val();
        $content.val(val.substring(0, start) + emoji + val.substring(end));
        el.selectionStart = el.selectionEnd = start + emoji.length;
        el.focus();
    });

    $('.edit-note-btn').on('click', function() {
        resetForm();
        const id = $(this).data('id');
        const content = $(this).data('content');
        const atts = $(this).data('attachments') || [];

        $idField.val(id);
        $content.val(content);
        $title.text("Edit Today's Team Note");

        atts.forEach(function(att) {
            const url = att.url || ('{{ asset("") }}' + att.path);
            const item = $('<div class="existing-att-item"></div>');
            item.append('<img src="' + url + '" alt="">');
            item.append('<button type="button" class="remove-att" data-path="' + att.path + '">&times;</button>');
            item.append('<input type="hidden" name="_existing[]" value="' + att.path + '">');
            $existing.append(item);
        });

        $modal.modal('show');
    });

    $existing.on('click', '.remove-att', function() {
        const path = $(this).data('path');
        const $item = $(this).closest('.existing-att-item');
        $item.find('input[name="_existing[]"]').remove();
        $item.append('<input type="hidden" name="remove_attachments[]" value="' + path + '">');
        $item.find('img').css('opacity', 0.4);
        $(this).remove();
    });

    $form.on('submit', function(e) {
        e.preventDefault();
        const id = $idField.val();
        const url = id ? (updateUrlBase + '/' + id) : storeUrl;
        const fd = new FormData(this);

        $submitBtn.prop('disabled', true).text('Saving...');

        $.ajax({
            url: url,
            method: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function(res) {
                window.location.reload();
            },
            error: function(xhr) {
                let msg = 'Failed to save note.';
                if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                Swal.fire({ icon: 'error', title: 'Error', text: msg });
                $submitBtn.prop('disabled', false).text('Save Note');
            }
        });
    });

});
</script>
@endpush
@endsection
