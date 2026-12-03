<?php

namespace App\SetuSms\Sync;

use Illuminate\Console\Command;

/** Daily: drop change-log rows older than 7 days (never the newest) and timeline keys older than 90 days. */
class PruneCommand extends Command
{
    protected $signature = 'setusms:prune';

    protected $description = 'Setu-SMS sync: remove old change-log rows and timeline keys';

    public function handle(): int
    {
        $r = ChangeLog::prune();
        $this->info("Pruned {$r['changes']} change-log rows and {$r['keys']} timeline keys.");

        return self::SUCCESS;
    }
}
