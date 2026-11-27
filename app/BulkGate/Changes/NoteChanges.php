<?php

namespace App\BulkGate\Changes;

use App\Models\Notes;

/** note.created / updated. */
class NoteChanges
{
    public function created(Notes $note): void
    {
        if (Observers::off()) {
            return;
        }
        ChangeLog::record($this->company($note), 'note.created', 'note', (int) $note->id, $this->leadId($note),
            fn () => ['note' => PayloadV2::note($note)]);
    }

    public function updated(Notes $note): void
    {
        if (Observers::off() || ($fields = Observers::changedFields($note)) === []) {
            return;
        }
        ChangeLog::record($this->company($note), 'note.updated', 'note', (int) $note->id, $this->leadId($note), fn () => [
            'note' => PayloadV2::note($note),
            'changed_fields' => $fields,
            'previous' => PayloadV2::previous($note, $fields),
        ]);
    }

    private function company(Notes $note): int
    {
        return $note->lead_id
            ? Observers::leadCompany((int) $note->lead_id)
            : Observers::contactCompany($note->contact_id ? (int) $note->contact_id : null);
    }

    private function leadId(Notes $note): ?int
    {
        return $note->lead_id ? (int) $note->lead_id : null;
    }
}
