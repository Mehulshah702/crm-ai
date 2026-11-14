<?php

namespace App\Observers;

use App\Models\Lead;
use App\Models\LeadOrder;

class LeadOrderWebhookObserver extends WebhookObserver
{
    public function created(LeadOrder $order): void
    {
        $adminId = (int) Lead::withTrashed()->whereKey($order->lead_id)->value('admin_id');

        $this->webhooks->dispatch($adminId, 'order.created', $order);
    }
}
