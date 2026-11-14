<?php

namespace App\Observers;

use App\Services\Webhooks\WaLiteWebhooks;
use App\WaLite\Models\WaLiteMessage;

/**
 * A new WhatsApp Lite chat message (received from the gateway, or sent from
 * the CRM) becomes walite.message.received / walite.message.sent.
 */
class WaLiteMessageWebhookObserver
{
    public function created(WaLiteMessage $message): void
    {
        WaLiteWebhooks::chatMessage($message);
    }
}
