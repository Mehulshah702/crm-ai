<?php

namespace App\BulkGate\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Deletes change log rows older than the retention (default 30 days), in small chunks. */
class PurgeChanges extends Command
{
    protected $signature = 'changes:purge {--days= : Keep this many days (default config bulkgate.change_log_retention_days)} {--chunk=5000}';

    protected $description = 'Delete change log (change_events) rows older than the retention period';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('bulkgate.change_log_retention_days', 30)));
        $chunk = max(100, (int) $this->option('chunk'));
        $cutoff = now()->subDays($days)->format('Y-m-d H:i:s.v');

        // ids follow time, so everything up to the newest id older than the cutoff goes.
        $upTo = DB::table('change_events')->where('occurred_at', '<', $cutoff)->orderByDesc('occurred_at')->value('id');
        if ($upTo === null) {
            $this->info('Nothing older than '.$days.' days.');

            return self::SUCCESS;
        }

        $deleted = 0;
        do {
            $n = DB::table('change_events')->where('id', '<=', $upTo)->orderBy('id')->limit($chunk)->delete();
            $deleted += $n;
        } while ($n === $chunk);

        $this->info("Deleted {$deleted} change events older than {$days} days.");

        return self::SUCCESS;
    }
}
