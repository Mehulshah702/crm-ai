<?php

namespace App\BulkGate\Changes;

/**
 * Every change-log / webhooks v2 event type. These names are the public contract
 * of webhooks v2 and sync_changes: add new ones freely, never rename one.
 *
 * Legacy (v1) webhooks keep their own names in WebhookEventCatalogue.
 */
class Catalogue
{
    public const EVENTS = [
        'lead.created' => 'Lead created',
        'lead.updated' => 'Lead changed (any field; lists changed_fields)',
        'lead.stage_changed' => 'Lead moved to another stage or pipeline',
        'lead.assigned' => 'Lead assigned to someone else',
        'lead.status_changed' => 'Lead won, lost or reopened',
        'lead.deleted' => 'Lead deleted',
        'lead.merged' => 'Leads merged into one (reserved: SetuCRM has no merge feature yet)',
        'contact.created' => 'Contact created',
        'contact.updated' => 'Contact changed',
        'contact.deleted' => 'Contact deleted',
        'note.created' => 'Note added',
        'note.updated' => 'Note edited',
        'followup.created' => 'Follow-up created',
        'followup.completed' => 'Follow-up completed',
        'followup.missed' => 'Follow-up missed',
        'call.logged' => 'Call logged',
        'walite.message.received' => 'WhatsApp Lite message received',
        'walite.message.sent' => 'WhatsApp Lite message sent',
        'walite.message.delivered' => 'WhatsApp Lite message delivered',
        'walite.message.read' => 'WhatsApp Lite message read',
        'walite.message.failed' => 'WhatsApp Lite message failed',
        'walite.group.message.received' => 'WhatsApp Lite group message received',
        'sms.received' => 'SMS received from a customer',
        'sms.sent' => 'SMS handed to Setu-SMS for sending',
        'sms.delivered' => 'SMS delivered (the phone confirmed it)',
        'sms.failed' => 'SMS failed for good',
        'bulk.completed' => 'Bulk import / sync / action finished (summary)',
        'job.completed' => 'Bulk job finished',
        'job.failed' => 'Bulk job failed',
    ];

    /** subject_type stored with each event. */
    public const SUBJECTS = ['lead', 'contact', 'note', 'followup', 'call', 'walite_message', 'walite_group_message', 'sms', 'bulk', 'job'];

    public static function has(string $type): bool
    {
        return isset(self::EVENTS[$type]);
    }

    /** @return string[] */
    public static function keys(): array
    {
        return array_keys(self::EVENTS);
    }
}
