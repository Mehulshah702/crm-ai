<?php

namespace App\Jobs;

use App\Events\LeadStageChanged;
use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Fires a lead's stage automation (follow-up ladder, stage change rules and
 * their WhatsApp / email / SMS) outside the import that created the lead, so
 * a sheet import only has to write the leads and is never held up by
 * message sending.
 */
class RunLeadStageAutomation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Not retried: the rules send messages, so a second attempt after a
    // failure part-way through would send the ones that already went out
    // again. A failure lands in failed_jobs instead.
    public int $tries = 1;

    public int $leadId;

    public int $stageId;

    public function __construct(int $leadId, int $stageId)
    {
        $this->leadId = $leadId;
        $this->stageId = $stageId;
        $this->onQueue('automation');
    }

    public function handle(): void
    {
        $lead = Lead::find($this->leadId);

        // Deleted, or moved on before the queue got here. A move fires its own
        // LeadStageChanged for the new stage, so firing again now would run
        // that stage's automation twice and skip the old stage's anyway.
        if (! $lead || (int) $lead->stage_id !== $this->stageId) {
            return;
        }

        event(new LeadStageChanged($lead));
    }
}
