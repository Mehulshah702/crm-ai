<?php

namespace App\BulkGate\Changes;

use App\Models\Followup;

/** followup.created / completed / missed. */
class FollowupChanges
{
    public function created(Followup $followup): void
    {
        // Same rule as v1: a follow-up rescheduled into a new row is still the same task.
        if (Observers::off() || $followup->parent_followup_id) {
            return;
        }
        $this->record($followup, 'followup.created');
    }

    public function updated(Followup $followup): void
    {
        if (Observers::off() || ! $followup->wasChanged('status')) {
            return;
        }
        $type = match ($followup->status) {
            'completed' => 'followup.completed',
            'missed' => 'followup.missed',
            default => null,
        };
        if ($type) {
            $this->record($followup, $type, ['previous' => ['status' => $followup->getOriginal('status')]]);
        }
    }

    private function record(Followup $followup, string $type, array $extra = []): void
    {
        $leadId = $followup->lead_id ? (int) $followup->lead_id : null;
        ChangeLog::record(Observers::leadCompany($leadId), $type, 'followup', (int) $followup->id, $leadId,
            fn () => ['followup' => PayloadV2::followup($followup)] + $extra);
    }
}
