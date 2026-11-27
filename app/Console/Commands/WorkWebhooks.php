<?php

namespace App\Console\Commands;

use App\Jobs\SendWebhookJob;
use App\Services\Webhooks\WebhookDispatcher;
use App\Models\WebhookDelivery;
use Illuminate\Console\Command;

/**
 * Runs every minute. Queues the retries whose time has come, and rescues
 * deliveries left behind by a crash or restart. Sending twice is
 * impossible: WebhookSender::claimAndSend() lets only one worker in.
 */
class WorkWebhooks extends Command
{
    protected $signature = 'webhooks:work {--limit=500}';

    protected $description = 'Queue due webhook retries and rescue stuck deliveries';

    public function handle(): int
    {
        $limit = (int) $this->option('limit');

        // A worker died mid-send: try again.
        $stuck = WebhookDelivery::where('status', WebhookDelivery::SENDING)
            ->where('last_attempt_at', '<', now()->subMinutes(5))
            ->update(['status' => WebhookDelivery::RETRYING, 'next_attempt_at' => now()]);

        $due = WebhookDelivery::query()
            ->where(function ($q) {
                $q->where(fn ($q) => $q->where('status', WebhookDelivery::RETRYING)->where('next_attempt_at', '<=', now()))
                  // queued but never picked up (job lost before it reached the queue)
                    ->orWhere(fn ($q) => $q->where('status', WebhookDelivery::PENDING)->where('created_at', '<', now()->subMinutes(5)));
            })
            ->orderBy('id')
            ->limit($limit)
            ->get(\Illuminate\Support\Facades\Schema::hasColumn('webhook_deliveries', 'bulk_batch_id') ? ['id', 'bulk_batch_id'] : ['id']);

        foreach ($due as $row) {
            // Bulk deliveries retry on the bulk queue too (WEBHOOKS_BULK_QUEUE), when it is set.
            SendWebhookJob::dispatch($row->id)->onQueue(WebhookDispatcher::queueFor($row->bulk_batch_id ?? null));
        }

        if ($stuck || $due->isNotEmpty()) {
            $this->info("Rescued {$stuck}, queued {$due->count()} webhook deliveries.");
        }

        return self::SUCCESS;
    }
}
