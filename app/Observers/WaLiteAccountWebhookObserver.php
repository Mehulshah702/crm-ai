<?php

namespace App\Observers;

use App\Services\Webhooks\WaLiteWebhooks;
use App\WaLite\Models\WaLiteAccount;

/**
 * A WhatsApp Lite number's status really changed (from a gateway event, the Connect page, Logout or Remove):
 * walite.account.status_changed. Saving the same status again fires nothing.
 */
class WaLiteAccountWebhookObserver
{
    public function updated(WaLiteAccount $account): void
    {
        if ($account->wasChanged('status')) {
            WaLiteWebhooks::accountStatus($account, $account->getOriginal('status'));
        }
    }
}
