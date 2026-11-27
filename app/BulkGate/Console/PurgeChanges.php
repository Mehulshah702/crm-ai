<?php

namespace App\BulkGate\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

        $this->purgeWebhooksV2($days, $chunk);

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

    /** Webhooks v2 outbox rows that are finished and older than the retention. */
    private function purgeWebhooksV2(int $days, int $chunk): void
    {
        if (! Schema::hasTable('webhook_v2_items')) {
            return;
        }
        $before = now()->subDays($days);
        $tables = [
            'webhook_v2_items' => ['done', 'failed', 'skipped'],
            'webhook_v2_sends' => ['success', 'failed'],
        ];
        foreach ($tables as $table => $finished) {
            do {
                $n = DB::table($table)->whereIn('status', $finished)->where('created_at', '<', $before)->limit($chunk)->delete();
            } while ($n === $chunk);
        }
        DB::table('webhook_v2_bulk_batches')->whereNotNull('completed_at')->where('last_event_at', '<', $before)->delete();

        // Finished bulk lane jobs and their items.
        if (Schema::hasTable('bulk_jobs')) {
            foreach (DB::table('bulk_jobs')->whereIn('status', ['done', 'failed', 'cancelled'])->where('finished_at', '<', $before)->pluck('id')->chunk(200) as $ids) {
                DB::table('bulk_job_items')->whereIn('bulk_job_id', $ids)->delete();
                DB::table('bulk_jobs')->whereIn('id', $ids)->delete();
            }
        }
    }
}
