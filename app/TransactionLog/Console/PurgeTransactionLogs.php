<?php

namespace App\TransactionLog\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the log from growing for ever: anything older than the limit (default 24 hours, config
 * transactionlog.retention.hours) is deleted from BOTH tables, failed calls included. It runs every hour.
 *
 *  1) rows (and their bodies) whose started_at is older than the limit
 *  2) bodies whose row is gone (nothing should be left over, but the table must never keep what the log no longer lists)
 *  3) check: count again; if anything old is still there the run FAILS and a warning goes to laravel.log
 *
 * started_at is never later than created_at, so every row created more than the limit ago is covered. It is also the indexed column.
 */
class PurgeTransactionLogs extends Command
{
    protected $signature = 'txlog:purge {--hours= : Delete rows older than this many hours (default config transactionlog.retention.hours = 24)} {--chunk=5000}';

    protected $description = 'Delete transaction log rows and bodies older than 24 hours (hourly) and check that none are left';

    public function handle(): int
    {
        $connection = config('transactionlog.connection');
        $db = DB::connection($connection);
        if (! Schema::connection($connection)->hasTable('transaction_logs')) {
            $this->info('The transaction log tables do not exist yet (run php artisan migrate).');

            return self::SUCCESS;
        }

        $hours = max(1, (int) ($this->option('hours') ?: config('transactionlog.retention.hours', 24)));
        $chunk = max(100, (int) $this->option('chunk'));
        $limit = now()->subHours($hours);
        $cut = $limit->format('Y-m-d H:i:s.v');

        // 1) rows past the limit, with their bodies
        $rows = 0;
        $bodies = 0;
        do {
            $ids = $db->table('transaction_logs')->where('started_at', '<', $cut)->orderBy('id')->limit($chunk)->pluck('id')->all();
            if ($ids) {
                $bodies += $db->table('transaction_log_bodies')->whereIn('log_id', $ids)->delete();
                $rows += $db->table('transaction_logs')->whereIn('id', $ids)->delete();
            }
        } while (count($ids) === $chunk);

        // 2) bodies without a row
        $orphans = 0;
        do {
            $ids = $db->table('transaction_log_bodies as b')->leftJoin('transaction_logs as l', 'l.id', '=', 'b.log_id')
                ->whereNull('l.id')->limit($chunk)->pluck('b.log_id')->all();
            if ($ids) {
                $orphans += $db->table('transaction_log_bodies')->whereIn('log_id', $ids)->delete();
            }
        } while (count($ids) === $chunk);

        // 3) the check: is anything old still there?
        $rowsLeft = $db->table('transaction_logs')->where('started_at', '<', $cut)->count();
        $orphansLeft = $db->table('transaction_log_bodies as b')->leftJoin('transaction_logs as l', 'l.id', '=', 'b.log_id')->whereNull('l.id')->count();

        $context = ['older_than_hours' => $hours, 'cut' => $limit->toDateTimeString(), 'rows_removed' => $rows, 'bodies_removed' => $bodies, 'orphan_bodies_removed' => $orphans];

        if ($rowsLeft > 0 || $orphansLeft > 0) {
            Log::warning('[TransactionLog] hourly purge check FAILED: old rows are still there', $context + ['rows_left' => $rowsLeft, 'orphan_bodies_left' => $orphansLeft]);
            $this->error("Check failed: {$rowsLeft} rows and {$orphansLeft} orphan bodies older than {$hours} hours are still there.");

            return self::FAILURE;
        }

        Log::info('[TransactionLog] hourly purge check ok: nothing older than the limit is left', $context);
        $this->info("Removed {$rows} rows and {$bodies} bodies older than {$hours} hours ({$orphans} orphan bodies). Check: none left.");

        return self::SUCCESS;
    }
}
