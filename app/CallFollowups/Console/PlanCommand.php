<?php

namespace App\CallFollowups\Console;

use App\CallFollowups\Services\Planner;
use Illuminate\Console\Command;

/**
 * Every minute: book call follow-ups for new leads. Once a day with --idle: for leads with no activity.
 * Leads that arrive through code that never fires a model event are only ever seen here.
 */
class PlanCommand extends Command
{
    protected $signature = 'followups:plan {--idle : Plan for idle leads instead of new leads}';

    protected $description = 'Book auto call follow-ups for new (or, with --idle, idle) leads';

    public function handle(Planner $planner): int
    {
        $count = $this->option('idle') ? $planner->sweepIdleLeads() : $planner->sweepNewLeads();
        $this->info($count.' lead'.($count === 1 ? '' : 's').' looked at.');

        return self::SUCCESS;
    }
}
