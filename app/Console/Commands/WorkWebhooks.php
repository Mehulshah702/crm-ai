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

        $hasBulk = \Illuminate\Support\Facades\Schema::hasColumn('webhook_deliveries', 'bulk_batch_id');
        $dueQuery = fn () => WebhookDelivery::query()
            ->where(function ($q) {
                $q->where(fn ($q) => $q->where('status', WebhookDelivery::RETRYING)->where('next_attempt_at', '<=', now()))
                  // queued but never picked up (job lost before it reached the queue)
                    ->orWhere(fn ($q) => $q->where('status', WebhookDelivery::PENDING)->where('created_at', '<', now()->subMinutes(5)));
            })
            ->orderBy('id')
            ->limit($limit);
        $columns = $hasBulk ? ['id', 'event', 'bulk_batch_id'] : ['id', 'event'];

        // Live events first, so thousands of due low / bulk retries never push one past the limit.
        $live = $dueQuery()->whereIn('event', (array) config('webhooks.live_events', []))
            ->when($hasBulk, fn ($q) => $q->whereNull('bulk_batch_id'))
            ->get($columns);
        $due = $live->concat($dueQuery()->whereNotIn('id', $live->pluck('id'))->limit(max(0, $limit - $live->count()))->get($columns));

        foreach ($due as $row) {
            // Retries go back to the delivery's own lane (live / low / bulk / normal), so a live
            // event that is retried never queues behind a flood either.
            SendWebhookJob::dispatch($row->id)->onQueue(WebhookDispatcher::queueFor((string) $row->event, $row->bulk_batch_id ?? null));
        }

        if ($stuck || $due->isNotEmpty()) {
            $this->info("Rescued {$stuck}, queued {$due->count()} webhook deliveries.");
        }

        return self::SUCCESS;
    }
}
