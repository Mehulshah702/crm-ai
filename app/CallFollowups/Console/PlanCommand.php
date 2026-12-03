<?php

namespace App\CallFollowups\Console;

use App\CallFollowups\Services\BuiltInRules;
use App\CallFollowups\Services\Planner;
use Illuminate\Console\Command;

/**
 * Every minute: make sure every company has the built-in rules, book follow-ups for new leads, and catch up the open leads that
 * were there before, a few at a time. Once a day with --idle: for leads with no activity.
 * Leads that arrive through code that never fires a model event are only ever seen here.
 */
class PlanCommand extends Command
{
    protected $signature = 'followups:plan {--idle : Plan for idle leads instead of new leads}';

    protected $description = 'Book auto call/WhatsApp follow-ups for new leads, catch up older open leads (or, with --idle, idle ones)';

    public function handle(Planner $planner): int
    {
        // Bulk gate: the daily idle sweep is one bulk batch; a minute's run turns into one after 20 events (an import, a catch-up).
        return (int) ($this->option('idle') ? \App\BulkGate\Origin::runBatch(\App\BulkGate\Origin::SYSTEM, fn () => $this->work($planner)) : \App\BulkGate\Burst::within((int) config('bulkgate.run_bulk_after', 20), \App\BulkGate\Origin::SYSTEM, fn () => $this->work($planner)));
    }

    protected function work(Planner $planner): int
    {
        if (! Planner::enabled()) {
            $this->info('Auto follow-ups are switched off (AUTO_FOLLOWUPS=false). Nothing to do.');

            return self::SUCCESS;
        }
        if ($this->option('idle')) {
            $count = $planner->sweepIdleLeads();
        } else {
            BuiltInRules::ensureAll();
            $count = $planner->sweepNewLeads() + $planner->sweepBackfill();
        }
        $this->info($count.' lead'.($count === 1 ? '' : 's').' looked at.');

        return self::SUCCESS;
    }
}
