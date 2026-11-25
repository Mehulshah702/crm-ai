<?php

namespace App\CallFollowups;

use App\CallFollowups\Models\CallFollowupRule;
use App\CallFollowups\Services\Planner;
use App\Events\LeadStageChanged;
use Illuminate\Support\Facades\Log;

/**
 * A lead entered a stage: run the "lead enters a stage" rules. Registered after HandleLeadStageChange
 * (EventServiceProvider), which first cancels the old stage's follow-ups, so what is booked here
 * belongs to the new stage and is not cancelled straight away.
 */
class PlanOnStageChange
{
    public function handle(LeadStageChanged $event): void
    {
        if (Planner::$busy) {
            return;
        }

        try {
            app(Planner::class)->run(CallFollowupRule::STAGE, $event->lead);
        } catch (\Throwable $e) {
            Log::warning('Auto call follow-ups: stage hook failed for lead #'.($event->lead->id ?? '?').': '.$e->getMessage());
        }
    }
}
