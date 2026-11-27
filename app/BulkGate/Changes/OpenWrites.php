<?php

namespace App\BulkGate\Changes;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps sync_changes from skipping events that are still inside an open transaction.
 *
 * change_events ids are given out when a row is inserted, but a long transaction (a
 * contact import writes the whole file in one) only makes its rows visible when it
 * commits. A reader that saw id 120 committed while 110 was still open would move its
 * cursor past 110 and never see it. So while a transaction holds change events, it
 * leaves a small marker in the shared cache with the first id it took, and readers
 * never read past that id. The marker goes when the transaction commits or rolls back;
 * if the process dies, the marker is ignored once it has not been refreshed for
 * config('bulkgate.change_log_open_write_stale_seconds').
 *
 * Needs a cache every PHP process shares (file on one server, redis or database).
 */
class OpenWrites
{
    private const KEY = 'bulkgate:change_log:open_writes';

    /** Transaction levels at or below this count as "not in a transaction" (tests run inside one). */
    public static int $baseLevel = 0;

    /** Our own marker (one per process: PHP serves one request / job at a time). */
    private static ?string $token = null;

    private static int $lastSeen = 0;

    /** Called by ChangeLog right after it inserts change event $id. */
    public static function recorded(int $id): void
    {
        if (DB::transactionLevel() <= self::$baseLevel) {
            return;
        }
        $now = time();
        if (self::$token === null) {
            self::$token = (string) Str::uuid();
            self::$lastSeen = $now;
            self::write(fn (array $open) => $open + [self::$token => ['first_id' => $id, 'seen' => $now]]);
        } elseif ($now - self::$lastSeen >= 30) {   // heartbeat, so a long import is not taken for a dead process
            self::$lastSeen = $now;
            $token = self::$token;
            self::write(function (array $open) use ($token, $now) {
                if (isset($open[$token])) {
                    $open[$token]['seen'] = $now;
                }

                return $open;
            });
        }
    }

    /** Transaction committed or rolled back: drop our marker once the outermost one has ended. */
    public static function transactionEnded(int $levelNow): void
    {
        if (self::$token === null || $levelNow > self::$baseLevel) {
            return;
        }
        $token = self::$token;
        self::$token = null;
        self::write(function (array $open) use ($token) {
            unset($open[$token]);

            return $open;
        });
    }

    /** The highest id a reader may read up to, or null when no transaction holds events. */
    public static function horizon(): ?int
    {
        $stale = time() - (int) config('bulkgate.change_log_open_write_stale_seconds', 300);
        $first = null;
        foreach ((array) self::store()->get(self::KEY, []) as $entry) {
            if (($entry['seen'] ?? 0) >= $stale) {
                $first = $first === null ? (int) $entry['first_id'] : min($first, (int) $entry['first_id']);
            }
        }

        return $first === null ? null : $first - 1;
    }

    /** Tests. */
    public static function reset(): void
    {
        self::$token = null;
        self::$lastSeen = 0;
        self::store()->forget(self::KEY);
    }

    private static function write(\Closure $change): void
    {
        $store = self::store();
        $apply = function () use ($store, $change) {
            $open = $change((array) $store->get(self::KEY, []));
            // Housekeeping: entries of processes that died long ago.
            $old = time() - 6 * (int) config('bulkgate.change_log_open_write_stale_seconds', 300);
            $open = array_filter($open, fn ($e) => ($e['seen'] ?? 0) >= $old);
            $open === [] ? $store->forget(self::KEY) : $store->forever(self::KEY, $open);
        };

        try {
            $store->lock(self::KEY.':lock', 5)->block(3, $apply);
        } catch (\Throwable $e) {
            $apply();   // no lock support or lock timeout: a lost race only delays readers briefly
        }
    }

    private static function store(): Repository
    {
        return Cache::store(config('bulkgate.change_log_cache_store'));
    }
}
