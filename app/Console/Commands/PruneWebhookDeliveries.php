<?php

namespace App\Console\Commands;

use App\Models\WebhookDelivery;
use Illuminate\Console\Command;

class PruneWebhookDeliveries extends Command
{
    protected $signature = 'webhooks:prune {--days=}';

    protected $description = 'Delete finished webhook deliveries older than the keep period';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('webhooks.keep_days', 30));
        $total = 0;

        // In chunks so a big table is never locked for long.
        do {
            $deleted = WebhookDelivery::whereIn('status', [WebhookDelivery::SUCCESS, WebhookDelivery::FAILED])
                ->where('created_at', '<', now()->subDays($days))
                ->limit(5000)
                ->delete();
            $total += $deleted;
        } while ($deleted > 0);

        $this->info("Deleted {$total} webhook deliveries older than {$days} days.");

        return self::SUCCESS;
    }
}
