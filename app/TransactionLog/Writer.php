<?php

namespace App\TransactionLog;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Writes log rows. The one rule: logging must never break or slow what it is logging.
 *
 *  - Rows are collected in memory and written when the request / job / command is over,
 *    never in the middle of a database transaction (a rollback would delete them).
 *  - Every failure is swallowed (and logged once a minute at most). If the tables are missing,
 *    nothing is attempted again for a minute.
 */
final class Writer
{
    /** @var array<int, array{log: array<string, mixed>, body: ?array<string, mixed>}> */
    private static array $buffer = [];

    /** Transaction levels at or below this count as "no transaction" (tests run inside one). */
    public static int $baseLevel = 0;

    private static ?int $pausedUntil = null;

    private static bool $afterCommitQueued = false;

    /** For tests: replaces the database insert. */
    public static ?\Closure $inserter = null;

    /** Hard stop on memory when a long transaction stops us writing. */
    private const MAX_BUFFER = 2000;

    /**
     * @param  array<string, mixed>  $log  columns of transaction_logs
     * @param  array<string, mixed>|null  $body  columns of transaction_log_bodies (without log_id)
     */
    public static function add(array $log, ?array $body = null): void
    {
        if (! config('transactionlog.enabled')) {
            return;
        }
        if (count(self::$buffer) >= self::MAX_BUFFER) {
            return;   // give up on the extra rows rather than grow without limit
        }
        if (count(self::$buffer) >= self::MAX_BUFFER / 4) {
            $body = null;   // keep the row, drop the heavy part
        }
        self::$buffer[] = ['log' => $log, 'body' => $body];

        if (count(self::$buffer) >= 100) {
            self::flush();
        }
    }

    public static function flush(): void
    {
        if (self::$buffer === []) {
            return;
        }
        try {
            if (DB::transactionLevel() > self::$baseLevel) {
                // inside a transaction: write once it has committed (a rolled-back one just leaves them for the end of the request)
                if (! self::$afterCommitQueued) {
                    self::$afterCommitQueued = true;
                    // The callback writes straight away and does not look at the transaction level again: Laravel may run it at
                    // once (e.g. in tests, where only the wrapping transaction is open), and checking again would defer it again, for ever.
                    DB::afterCommit(function () {
                        self::write();
                    });
                }

                return;
            }
        } catch (\Throwable) {
            return;
        }

        self::write();
    }

    /** Insert what is buffered. Callers have already made sure we are not inside a transaction we would roll back with. */
    private static function write(): void
    {
        self::$afterCommitQueued = false;
        if (self::$buffer === []) {
            return;
        }
        if (self::$pausedUntil !== null && time() < self::$pausedUntil) {
            self::$buffer = [];

            return;
        }

        $rows = self::$buffer;
        self::$buffer = [];
        try {
            $db = DB::connection(config('transactionlog.connection'));
            foreach ($rows as $row) {
                $log = $row['log'] + ['created_at' => Carbon::now()];
                $log['has_body'] = $row['body'] !== null;
                if (self::$inserter) {
                    (self::$inserter)($log, $row['body']);

                    continue;
                }
                $id = $db->table('transaction_logs')->insertGetId($log);
                if ($row['body'] !== null) {
                    $db->table('transaction_log_bodies')->insert(['log_id' => $id] + $row['body']);
                }
            }
        } catch (\Throwable $e) {
            self::$pausedUntil = time() + 60;
            Log::warning('[TransactionLog] could not write log rows: '.$e->getMessage());
        }
    }

    /** Tests. */
    public static function reset(): void
    {
        self::$buffer = [];
        self::$pausedUntil = null;
        self::$afterCommitQueued = false;
        self::$inserter = null;
    }

    /** Tests. */
    public static function pending(): int
    {
        return count(self::$buffer);
    }
}
