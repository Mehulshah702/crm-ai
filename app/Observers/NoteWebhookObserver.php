<?php

namespace App\Observers;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Notes;

class NoteWebhookObserver extends WebhookObserver
{
    public function created(Notes $note): void
    {
        $adminId = $note->lead_id
            ? Lead::withTrashed()->whereKey($note->lead_id)->value('admin_id')
            : Contact::withTrashed()->whereKey($note->contact_id)->value('admin_id');

        $this->webhooks->dispatch((int) $adminId, 'note.created', $note);
    }
}
