<?php

namespace App\Support;

/**
 * Every event a company can subscribe a webhook URL to.
 *
 * Adding an event here makes it appear on the webhook form; the observer
 * that fires it must also be written (app/Observers/*WebhookObserver.php).
 */
final class WebhookEventCatalogue
{
    /** Sent by the "Send test" button only; nobody subscribes to it. */
    public const TEST_EVENT = 'webhook.test';

    public const EVENTS = [
        // Leads
        'lead.created' => ['group' => 'Leads', 'label' => 'Lead created', 'description' => 'A new lead was added to a pipeline (by a user, import, website, sheet or API).'],
        'lead.updated' => ['group' => 'Leads', 'label' => 'Lead updated', 'description' => 'Any lead field changed. "changes" lists each field with its old and new value.'],
        'lead.stage_changed' => ['group' => 'Leads', 'label' => 'Lead stage changed', 'description' => 'The lead moved to another stage or pipeline.'],
        'lead.assigned' => ['group' => 'Leads', 'label' => 'Lead assigned', 'description' => 'The lead was given to another user.'],
        'lead.priority_changed' => ['group' => 'Leads', 'label' => 'Lead priority changed', 'description' => 'The lead priority went up or down.'],
        'lead.deleted' => ['group' => 'Leads', 'label' => 'Lead deleted', 'description' => 'The lead was deleted.'],

        // Contacts
        'contact.created' => ['group' => 'Contacts', 'label' => 'Contact created', 'description' => 'A new contact was added.'],
        'contact.updated' => ['group' => 'Contacts', 'label' => 'Contact updated', 'description' => 'A contact field changed.'],
        'contact.deleted' => ['group' => 'Contacts', 'label' => 'Contact deleted', 'description' => 'The contact was deleted.'],

        // Follow-ups
        'followup.created' => ['group' => 'Follow-ups', 'label' => 'Follow-up scheduled', 'description' => 'A follow-up was scheduled on a lead.'],
        'followup.completed' => ['group' => 'Follow-ups', 'label' => 'Follow-up completed', 'description' => 'A follow-up was marked completed.'],
        'followup.missed' => ['group' => 'Follow-ups', 'label' => 'Follow-up missed', 'description' => 'A follow-up passed its date without being done.'],

        // Notes and orders
        'note.created' => ['group' => 'Notes & Orders', 'label' => 'Note added', 'description' => 'A note was written on a lead or contact.'],
        'order.created' => ['group' => 'Notes & Orders', 'label' => 'Order added', 'description' => 'An order (invoice and value) was recorded on a lead.'],

        // WhatsApp (official API / MSG91): fired from the whatsapp_messages log.
        'whatsapp.message.received' => ['group' => 'WhatsApp', 'label' => 'WhatsApp message received', 'description' => 'A customer sent a WhatsApp message (reply received through MSG91).'],
        'whatsapp.message.sent' => ['group' => 'WhatsApp', 'label' => 'WhatsApp message sent', 'description' => 'A WhatsApp message was sent from the CRM (lead chat, stage rule, reply automation or bulk campaign).'],

        // SMS conversations through Setu-SMS (the employee's phone).
        'sms.received' => ['group' => 'SMS', 'label' => 'SMS received', 'description' => 'A customer texted a lead (reply received on the employee\'s phone through Setu-SMS).'],
        'sms.sent' => ['group' => 'SMS', 'label' => 'SMS sent', 'description' => 'An SMS to a lead was handed to Setu-SMS for sending (Messenger tab, AI reply or stage rule).'],
        'sms.delivered' => ['group' => 'SMS', 'label' => 'SMS delivered', 'description' => 'The phone confirmed the customer received an SMS.'],
        'sms.failed' => ['group' => 'SMS', 'label' => 'SMS failed', 'description' => 'An SMS to a lead failed for good. Includes the reason.'],

        // WhatsApp Lite (QR-linked numbers) and the WhatsApp groups they are in.
        'walite.message.received' => ['group' => 'WhatsApp Lite', 'label' => 'WALite message received', 'description' => 'A customer sent a message to one of the company\'s WhatsApp Lite numbers.'],
        'walite.message.sent' => ['group' => 'WhatsApp Lite', 'label' => 'WALite message sent', 'description' => 'A message was sent from a WhatsApp Lite number (from the CRM, a Salesbot, a broadcast or the phone itself).'],
        'walite.group.message.received' => ['group' => 'WhatsApp Lite', 'label' => 'Group message received', 'description' => 'Someone posted in a WhatsApp group that is shared with the CRM.'],
        'walite.group.message.sent' => ['group' => 'WhatsApp Lite', 'label' => 'Group message sent', 'description' => 'A message was sent to a shared WhatsApp group from a WhatsApp Lite number.'],
        'walite.message.edited' => ['group' => 'WhatsApp Lite', 'label' => 'WALite message edited', 'description' => 'A chat message was edited (by the customer, from our number\'s phone, or from the CRM). Includes the new text and the previous text.'],
        'walite.message.deleted' => ['group' => 'WhatsApp Lite', 'label' => 'WALite message deleted', 'description' => 'A chat message was deleted for everyone. Includes the text it had.'],
        'walite.group.message.edited' => ['group' => 'WhatsApp Lite', 'label' => 'Group message edited', 'description' => 'A message in a shared WhatsApp group was edited. Includes the new text and the previous text.'],
        'walite.group.message.deleted' => ['group' => 'WhatsApp Lite', 'label' => 'Group message deleted', 'description' => 'A message in a shared WhatsApp group was deleted for everyone.'],
        'walite.account.status_changed' => ['group' => 'WhatsApp Lite', 'label' => 'Number status changed', 'description' => 'A WhatsApp Lite number\'s connection status really changed (connected, reconnecting, logged out, banned...). Includes the old and new status and the reason.'],
        'walite.gateway.memory' => ['group' => 'WhatsApp Lite', 'label' => 'Gateway memory level changed', 'description' => 'The WhatsApp gateway\'s memory went above (or back below) its clean-up level. Includes the memory in MB.'],
    ];

    /** Notes shown under an event group on the webhook form (none at the moment). */
    public const MODULE_NOTES = [];

    /** @return string[] */
    public static function keys(): array
    {
        return array_keys(self::EVENTS);
    }

    public static function exists(string $event): bool
    {
        return isset(self::EVENTS[$event]);
    }

    public static function label(string $event): string
    {
        if ($event === self::TEST_EVENT) {
            return 'Test event';
        }

        return self::EVENTS[$event]['label'] ?? $event;
    }

    /** The module note for a group of events, if any of them needs one. */
    public static function groupNote(array $events): ?string
    {
        foreach ($events as $meta) {
            if (isset($meta['module'], self::MODULE_NOTES[$meta['module']])) {
                return self::MODULE_NOTES[$meta['module']];
            }
        }

        return null;
    }

    /** @return array<string, array<string, array>> group => [event => meta] */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::EVENTS as $key => $meta) {
            $groups[$meta['group']][$key] = $meta;
        }

        return $groups;
    }
}
