<?php

namespace App\Console\Commands;

use App\Services\Webhooks\WebhookLag;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Every minute: logs how old the oldest waiting webhook delivery of each lane is (live / normal / low / bulk),
 * and a warning when a lane is behind its limit (webhooks.lag_alert_seconds: live 2 min, low and bulk 2 h).
 * The last result shows on Super admin → Delivery health and in ops:delivery-health.
 */
class WebhookLagCommand extends Command
{
    protected $signature = 'webhooks:lag';

    protected $description = 'Log the age of the oldest waiting webhook delivery per lane and warn when a lane is late';

    public function handle(WebhookLag $lag): int
    {
        $lanes = $lag->measureAndStore();

        Log::info('Webhook lanes', array_map(fn ($l) => ['waiting' => $l['waiting'], 'oldest_seconds' => $l['oldest_seconds'],
            'delivered_1m' => $l['delivered_1m'] ?? 0, 'workers' => $l['workers'] ?? 0], $lanes));

        foreach ($lanes as $l) {
            $line = sprintf('%-6s %-16s %6d waiting, oldest %-7s %5d delivered last minute, %d worker(s)', $l['lane'], $l['queue'], $l['waiting'],
                WebhookLag::human($l['oldest_seconds']), $l['delivered_1m'] ?? 0, $l['workers'] ?? 0);
            if ($l['late']) {
                Log::warning("Webhook {$l['lane']} lane is late", $l);
                $this->warn($line.' (LATE, limit '.WebhookLag::human($l['alert_after']).')');
            } else {
                $this->line($line);
            }
        }

        return self::SUCCESS;
    }
}
