<?php

namespace App\BulkGate\Changes;

use App\Models\Contact;

/** contact.created / updated / deleted. */
class ContactChanges
{
    /** Identity numbers never leave SetuCRM through the change log. */
    private const PRIVATE = ['pan_no', 'adhaar_no'];

    public function created(Contact $contact): void
    {
        if (Observers::off()) {
            return;
        }
        $id = (int) $contact->id;
        ChangeLog::record((int) $contact->admin_id, 'contact.created', 'contact', $id, null,
            fn () => ['contact' => PayloadV2::contact($contact)],
            fn () => ($fresh = Contact::withoutGlobalScopes()->find($id)) ? ['contact' => PayloadV2::contact($fresh)] : null);
    }

    public function updated(Contact $contact): void
    {
        if (Observers::off()) {
            return;
        }
        $fields = Observers::changedFields($contact);
        if ($fields === []) {
            return;
        }
        ChangeLog::record((int) $contact->admin_id, 'contact.updated', 'contact', (int) $contact->id, null, fn () => [
            'contact' => PayloadV2::contact($contact),
            'changed_fields' => $fields,
            'previous' => array_diff_key(PayloadV2::previous($contact, $fields), array_flip(self::PRIVATE)),
        ]);
    }

    public function deleted(Contact $contact): void
    {
        if (Observers::off() || ($contact->isForceDeleting() && $contact->getOriginal('deleted_at') !== null)) {
            return;
        }
        ChangeLog::record((int) $contact->admin_id, 'contact.deleted', 'contact', (int) $contact->id, null, fn () => [
            'contact' => PayloadV2::contact($contact),
            'permanent' => $contact->isForceDeleting(),
        ]);
    }
}
