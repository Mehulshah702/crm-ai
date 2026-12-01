<?php

namespace App\Listeners;

use App\Events\TemplateCreated;
use App\Models\Lead;
use App\Traits\FollowupAutomation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class HandleTemplateCreation
{
    use FollowupAutomation;

    /**
     * Handle the event.
     */
    public function handle(TemplateCreated $event)
    {
        $setting = $event->setting;
        $type = $event->type;
        $mode = $event->mode;

        $templateId = ($type === 'call')
            ? $setting->call_followup_template_id
            : $setting->whatsapp_followup_template_id;

        // Automatic follow-ups are off for now (config/features.php → AUTO_FOLLOWUPS).
        if (!$templateId || !config('features.auto_followups')) {
            return;
        }

        // Get all leads currently in this stage
        $leads = Lead::where('stage_id', $setting->stage_id)->get();

        foreach ($leads as $lead) {
            $this->syncFollowups($lead, $type, $templateId, $mode);
        }
    }
}
