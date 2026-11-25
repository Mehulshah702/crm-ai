<?php

namespace App\CallFollowups;

use App\CallFollowups\Models\CallFollowupRule;
use App\CallFollowups\Services\Planner;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * A lead got a new owner: its open follow-ups follow the owner (unless a manager chose someone),
 * and the "lead assigned" rules run. Never lets a failure here break saving the lead.
 */
class LeadObserver
{
    public function updated(Lead $lead): void
    {
        if (Planner::$busy || ! $lead->wasChanged('assigned_to') || ! $lead->assigned_to) {
            return;
        }

        try {
            $this->followOwner($lead);
            app(Planner::class)->run(CallFollowupRule::ASSIGNED, $lead);
        } catch (\Throwable $e) {
            Log::warning('Auto call follow-ups: lead #'.$lead->id.' assignment hook failed: '.$e->getMessage());
        }
    }

    /**
     * Follow-ups addressed to the old owner (by the engine, or because they were the owner) move to
     * the new one. One a manager gave to somebody stays with that person. A bulk update, so the
     * one-minute Telecaller sync, not a model event, carries the change over.
     */
    private function followOwner(Lead $lead): void
    {
        $name = User::whereKey($lead->assigned_to)->value('name');

        Followup::where('lead_id', $lead->id)->whereIn('type', ['call', 'whatsapp'])->open()
            ->whereNotNull('assigned_to')->whereIn('assigned_by', ['auto', 'owner'])
            ->update([
                'assigned_to' => $lead->assigned_to,
                'assigned_by' => 'owner',
                'assign_reason' => 'Lead reassigned to '.($name ?: 'a new owner').'.',
            ]);
    }
}
