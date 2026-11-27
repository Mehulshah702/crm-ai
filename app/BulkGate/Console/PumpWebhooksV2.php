<?php

namespace App\BulkGate\Console;

use App\BulkGate\Webhooks\V2Pump;
use Illuminate\Console\Command;

/** Webhooks v2 scheduler: runs about a minute, one tick a second (started every minute). */
class PumpWebhooksV2 extends Command
{
    protected $signature = 'webhooks:v2-pump {--seconds=55 : How long to keep running} {--once : One tick only}';

    protected $description = 'Queue webhooks v2 sends fairly per company, retries, and bulk summaries';

    public function handle(V2Pump $pump): int
    {
        $until = microtime(true) + max(1, (int) $this->option('seconds'));
        do {
            $r = $pump->tick();
            if ($r['sends'] || $r['requeued'] || $r['summaries']) {
                $this->line("sends {$r['sends']}, requeued {$r['requeued']}, bulk summaries {$r['summaries']}");
            }
            if ($this->option('once')) {
                break;
            }
            sleep(1);
        } while (microtime(true) < $until);

        return self::SUCCESS;
    }
}
