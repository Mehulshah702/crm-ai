<?php

namespace App\Observers;

use App\Models\Contact;

class ContactWebhookObserver extends WebhookObserver
{
    public function created(Contact $contact): void
    {
        $this->webhooks->dispatch((int) $contact->admin_id, 'contact.created', $contact);
    }

    public function updated(Contact $contact): void
    {
        $changes = $this->changes($contact);

        if ($changes === []) {
            return;
        }

        $this->webhooks->dispatch((int) $contact->admin_id, 'contact.updated', $contact, ['changes' => $changes]);
    }

    public function deleted(Contact $contact): void
    {
        if ($this->isSecondDelete($contact)) {
            return;
        }

        $this->webhooks->dispatch((int) $contact->admin_id, 'contact.deleted', $contact);
    }
}
