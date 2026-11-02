<?php

namespace App\Jobs;

use App\Events\ContactDatasourceStageChanged;
use App\Models\Contact;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Fires a contact's Data Source stage rules (WhatsApp / email / SMS) outside
 * the sheet sync that brought the contact in, so the sync only has to write
 * contacts and is never held up by message sending. The Data Source twin of
 * RunLeadStageAutomation.
 */
class RunDatasourceStageAutomation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Not retried: the rules send messages, so a second attempt after a
    // failure part-way through would send the ones that already went out
    // again. A failure lands in failed_jobs instead.
    public int $tries = 1;

    public int $contactId;

    public int $stageId;

    public function __construct(int $contactId, int $stageId)
    {
        $this->contactId = $contactId;
        $this->stageId = $stageId;
        $this->onQueue('automation');
    }

    public function handle(): void
    {
        $contact = Contact::find($this->contactId);

        // Deleted, or moved to another stage before the queue got here. That
        // move fires its own ContactDatasourceStageChanged.
        if (! $contact || (int) $contact->datasource_stage_id !== $this->stageId) {
            return;
        }

        event(new ContactDatasourceStageChanged($contact));
    }
}
