<?php

namespace App\Observers;

use App\Models\Lead;
use App\Models\WhatsappMessage;

/**
 * Every WhatsApp message the CRM sends, and every reply MSG91 delivers, is
 * written to whatsapp_messages. A new row becomes a webhook event.
 */
class WhatsappMessageWebhookObserver extends WebhookObserver
{
    public function created(WhatsappMessage $message): void
    {
        // whatsapp:backfill-messages rebuilds old history; those are not news.
        if (! empty(($message->meta ?? [])['backfilled'])) {
            return;
        }

        $event = $message->direction === 'inbound'
            ? 'whatsapp.message.received'
            : 'whatsapp.message.sent';

        $adminId = (int) ($message->admin_id
            ?: Lead::withTrashed()->whereKey($message->lead_id)->value('admin_id'));

        $this->webhooks->dispatch($adminId, $event, $message);
    }
}
