<?php

namespace App\BulkGate\Console;

use App\BulkGate\Bulk\BulkWorker;
use Illuminate\Console\Command;

/** Bulk lane worker: runs about a minute (started every minute by the scheduler). */
class WorkBulkLane extends Command
{
    protected $signature = 'bulk:work {--seconds=55 : How long to keep running} {--once : One round only} {--name=1 : Worker name (one overlap lock each)}';

    protected $description = 'Work off bulk lane jobs, 50 items at a time, taking turns between companies';

    public function handle(BulkWorker $worker): int
    {
        $until = microtime(true) + max(1, (int) $this->option('seconds'));
        do {
            $r = $worker->round();
            if ($r['items']) {
                $this->line("chunks {$r['chunks']}, items {$r['items']}");
            }
            if ($this->option('once')) {
                break;
            }
            sleep($r['items'] ? $r['pause'] : 1);   // idle: look again in a second
        } while (microtime(true) < $until);

        return self::SUCCESS;
    }
}
