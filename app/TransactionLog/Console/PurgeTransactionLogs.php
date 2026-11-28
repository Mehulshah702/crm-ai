<?php

namespace App\TransactionLog\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the log from growing for ever: bodies of successful calls go first (default 14 days),
 * then whole rows (default 90 days). Failed calls keep their bodies as long as their row.
 */
class PurgeTransactionLogs extends Command
{
    protected $signature = 'txlog:purge {--meta-days= : Keep rows this many days} {--bodies-days= : Keep the bodies of successful calls this many days} {--chunk=5000}';

    protected $description = 'Delete old transaction log rows and bodies';

    public function handle(): int
    {
        $db = DB::connection(config('transactionlog.connection'));
        if (! Schema::connection(config('transactionlog.connection'))->hasTable('transaction_logs')) {
            $this->info('The transaction log tables do not exist yet (run php artisan migrate).');

            return self::SUCCESS;
        }

        $metaDays = max(1, (int) ($this->option('meta-days') ?: config('transactionlog.retention.meta_days', 90)));
        $bodyDays = max(1, (int) ($this->option('bodies-days') ?: config('transactionlog.retention.bodies_days', 14)));
        $chunk = max(100, (int) $this->option('chunk'));
        $metaCut = now()->subDays($metaDays)->format('Y-m-d H:i:s.v');
        $bodyCut = now()->subDays($bodyDays)->format('Y-m-d H:i:s.v');

        // 1) bodies of old, successful calls (and of anything past the row retention)
        $bodies = 0;
        do {
            $ids = $db->table('transaction_logs')->where('has_body', 1)
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('outcome', 'ok')->where('started_at', '<', $bodyCut))->orWhere('started_at', '<', $metaCut))
                ->orderBy('id')->limit($chunk)->pluck('id')->all();
            if ($ids) {
                $db->table('transaction_log_bodies')->whereIn('log_id', $ids)->delete();
                $db->table('transaction_logs')->whereIn('id', $ids)->update(['has_body' => 0]);
                $bodies += count($ids);
            }
        } while (count($ids) === $chunk);

        // 2) rows past the retention
        $rows = 0;
        do {
            $ids = $db->table('transaction_logs')->where('started_at', '<', $metaCut)->orderBy('id')->limit($chunk)->pluck('id')->all();
            if ($ids) {
                $db->table('transaction_log_bodies')->whereIn('log_id', $ids)->delete();
                $db->table('transaction_logs')->whereIn('id', $ids)->delete();
                $rows += count($ids);
            }
        } while (count($ids) === $chunk);

        $this->info("Removed {$bodies} bodies (older than {$bodyDays} days) and {$rows} rows (older than {$metaDays} days).");

        return self::SUCCESS;
    }
}
