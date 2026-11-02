<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TeamNote;
use Illuminate\Http\Request;

class TeamNoteController extends Controller
{
    private function getAdminId(): int
    {
        $user = auth()->user();

        return $user->admin_id ?? $user->id;
    }

    public function index()
    {
        if (! auth()->user()->can('team_notes.view')) {
            abort(403);
        }

        $adminId = $this->getAdminId();

        $todayTeamNote = TeamNote::with('creator')
            ->where('admin_id', $adminId)
            ->whereDate('created_at', now()->toDateString())
            ->orderByDesc('created_at')
            ->first();

        $teamNotesHistory = TeamNote::with('creator')
            ->where('admin_id', $adminId)
            ->whereDate('created_at', '<', now()->toDateString())
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return view('admin.team_notes.index', compact('todayTeamNote', 'teamNotesHistory'));
    }

    public function store(Request $request)
    {
        if (! auth()->user()->can('team_notes.create')) {
            abort(403);
        }

        $request->validate([
            'content' => ['required', 'string'],
            'pinned' => ['nullable', 'boolean'],
            'attachments.*' => ['nullable', 'file', 'image', 'max:5120'],
        ]);

        $adminId = $this->getAdminId();

        $existingToday = TeamNote::where('admin_id', $adminId)
            ->whereDate('created_at', now()->toDateString())
            ->exists();

        if ($existingToday) {
            $message = 'A team note for today already exists. You can edit the existing one.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect()->route('admin.team-notes.index')->with('error', $message);
        }

        $attachments = $this->saveAttachments($request);

        $note = TeamNote::create([
            'admin_id' => $adminId,
            'created_by' => auth()->id(),
            'content' => $request->input('content'),
            'attachments' => $attachments,
            'pinned' => (bool) $request->input('pinned', false),
        ]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => 'Team note added.']);
        }

        return redirect()->route('admin.team-notes.index')->with('success', 'Team note added.');
    }

    public function update(Request $request, TeamNote $teamNote)
    {
        if (! auth()->user()->can('team_notes.edit')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        if ($teamNote->admin_id !== $adminId) {
            abort(403);
        }

        if (! $teamNote->created_at->isToday()) {
            $message = 'Past team notes are read-only. You can only edit today\'s note.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect()->route('admin.team-notes.index')->with('error', $message);
        }

        $request->validate([
            'content' => ['required', 'string'],
            'pinned' => ['nullable', 'boolean'],
            'attachments.*' => ['nullable', 'file', 'image', 'max:5120'],
            'remove_attachments' => ['nullable', 'array'],
        ]);

        $existing = $teamNote->attachments ?? [];

        if ($request->filled('remove_attachments')) {
            $remove = (array) $request->input('remove_attachments');
            $existing = array_values(array_filter($existing, function ($att) use ($remove) {
                if (in_array($att['path'] ?? null, $remove, true)) {
                    $abs = public_path($att['path']);
                    if (is_file($abs)) {
                        @unlink($abs);
                    }

                    return false;
                }

                return true;
            }));
        }

        $newOnes = $this->saveAttachments($request);
        $merged = array_merge($existing, $newOnes);

        $teamNote->update([
            'content' => $request->input('content'),
            'attachments' => $merged,
            'pinned' => (bool) $request->input('pinned', $teamNote->pinned),
        ]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => 'Team note updated.']);
        }

        return redirect()->route('admin.team-notes.index')->with('success', 'Team note updated.');
    }

    public function destroy(TeamNote $teamNote)
    {
        if (! auth()->user()->can('team_notes.delete')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        if ($teamNote->admin_id !== $adminId) {
            abort(403);
        }

        $teamNote->delete();

        return redirect()->route('admin.team-notes.index')->with('success', 'Team note deleted.');
    }

    private function saveAttachments(Request $request): array
    {
        $saved = [];

        if (! $request->hasFile('attachments')) {
            return $saved;
        }

        $destDir = public_path('team-notes-files');
        if (! file_exists($destDir)) {
            mkdir($destDir, 0755, true);
        }

        foreach ((array) $request->file('attachments') as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $origName = $file->getClientOriginalName();
            $mimeType = $file->getMimeType();
            $fileName = time().'_'.mt_rand(1000, 9999).'_'.preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
            $file->move($destDir, $fileName);

            $saved[] = [
                'path' => 'team-notes-files/'.$fileName,
                'name' => $origName,
                'mime' => $mimeType,
                'url' => asset('team-notes-files/'.$fileName),
            ];
        }

        return $saved;
    }
}
