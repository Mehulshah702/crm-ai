<?php

namespace App\Listeners;

use App\Events\LeadStageChanged;
use App\Models\StageFollowupSetting;
use App\Models\PiplelineStages;
use App\Traits\FollowupAutomation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class HandleLeadStageChange
{
    use FollowupAutomation;

    /**
     * Handle the event.
     */
    public function handle(LeadStageChanged $event)
    {
        $lead = $event->lead;

        // A paused pipeline is left entirely alone — including the cancel
        // below. Skipping the cancel is the point: it is a bulk status write
        // with no undo, so without this guard someone dragging a card during
        // the holiday would wipe that lead's ladder, and resuming could not
        // put it back. Leads that arrive or move while paused are picked up by
        // PipelineVacationService::resume() and laddered then.
        if ($this->pipelineIsPaused($lead)) {
            return;
        }

        // 1. Always cancel existing pending follow-ups when stage changes
        $this->cancelPendingFollowups($lead);

        // Automatic follow-ups are off for now (config/features.php → AUTO_FOLLOWUPS):
        // follow-ups are added by the AI only, so no stage template is applied.
        if (! config('features.auto_followups')) {
            return;
        }

        // 2. Find followup settings for the NEW stage
        $stage = PiplelineStages::find($lead->stage_id);
        if (!$stage) {
            return;
        }

        // If this is a child stage in an employee pipeline, use the master stage's settings
        $lookupStageId = $stage->master_stage_id ? $stage->master_stage_id : $stage->id;

        $setting = StageFollowupSetting::where('stage_id', $lookupStageId)->first();

        if ($setting) {
            // Apply Call template if exists
            if ($setting->call_followup_template_id) {
                // Use 'add' mode since we already cancelled above
                $this->syncFollowups($lead, 'call', $setting->call_followup_template_id, 'add');
            }

            // Apply Whatsapp template if exists
            if ($setting->whatsapp_followup_template_id) {
                // Use 'add' mode since we already cancelled above
                $this->syncFollowups($lead, 'whatsapp', $setting->whatsapp_followup_template_id, 'add');
            }
        }
    }
}

