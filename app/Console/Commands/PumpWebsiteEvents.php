<?php

namespace App\Console\Commands;

use App\Services\WebsiteEventPump;
use Illuminate\Console\Command;

/**
 * The belt to the webhook's braces.
 *
 * Website events are normally processed in the same request that receives
 * them, so this command usually finds nothing. It exists for the quiet period
 * after a server restart, when an event was accepted but its process died
 * before finishing and no further traffic has arrived to sweep it up.
 */
class PumpWebsiteEvents extends Command
{
    protected $signature = 'website:pump {--limit=100 : Most events to process in one run}';

    protected $description = 'Process any website events left unfinished (normally none)';

    public function handle(WebsiteEventPump $pump): int
    {
        // Bulk gate: a run that creates more than 20 records (a backlog) turns into one bulk batch from then on.
        return (int) \App\BulkGate\Burst::within((int) config('bulkgate.run_bulk_after', 20), \App\BulkGate\Origin::SYSTEM, fn () => $this->work($pump));
    }

    protected function work(WebsiteEventPump $pump): int
    {
        $done = $pump->pumpPending((int) $this->option('limit'));

        $this->info($done === 0 ? 'Nothing outstanding.' : "Processed {$done} outstanding event(s).");

        return self::SUCCESS;
    }
}
