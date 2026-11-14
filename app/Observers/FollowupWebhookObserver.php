<?php

namespace App\Observers;

use App\Models\Followup;
use App\Models\Lead;

/** Follow-ups have no admin_id of their own: the company comes from the lead. */
class FollowupWebhookObserver extends WebhookObserver
{
    public function created(Followup $followup): void
    {
        // A follow-up rescheduled into a new row is still the same task.
        if ($followup->parent_followup_id) {
            return;
        }

        $this->send($followup, 'followup.created');
    }

    public function updated(Followup $followup): void
    {
        if (! $followup->wasChanged('status')) {
            return;
        }

        $event = match ($followup->status) {
            'completed' => 'followup.completed',
            'missed' => 'followup.missed',
            default => null,
        };

        if ($event) {
            $this->send($followup, $event, [
                'previous' => ['status' => $followup->getOriginal('status')],
            ]);
        }
    }

    private function send(Followup $followup, string $event, array $extra = []): void
    {
        $adminId = (int) Lead::withTrashed()->whereKey($followup->lead_id)->value('admin_id');

        $this->webhooks->dispatch($adminId, $event, $followup, $extra);
    }
}
