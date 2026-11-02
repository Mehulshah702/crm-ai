<?php

namespace App\Console\Commands;

use App\Jobs\ProcessFollowupStatuses;
use Illuminate\Console\Command;

class ProcessFollowupStatusesCommand extends Command
{
    protected $signature = 'followups-manage {--sync : Run the job synchronously instead of dispatching to the queue}';

    protected $description = 'Promote pending follow-ups to in_progress, mark stale in_progress ones as missed, and create next-day child follow-ups.';

    public function handle(): int
    {
        if ($this->option('sync')) {
            $result = (new ProcessFollowupStatuses())->handle();
            $this->info('Missed:              ' . ($result['missed'] ?? 0));
            $this->info('New follow-ups:      ' . ($result['new_followups'] ?? 0));
            $this->info('Promoted to active:  ' . ($result['promoted_to_active'] ?? 0));
        } else {
            ProcessFollowupStatuses::dispatch();
            $this->info('ProcessFollowupStatuses job has been dispatched to the queue.');
        }

        return self::SUCCESS;
    }
}
