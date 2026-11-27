<?php

namespace App\BulkGate\Bulk;

use App\BulkGate\Flags;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the bulk lane from hurting live traffic.
 *
 *  - Caps: items per minute for the whole server and per company (token counts per minute).
 *  - Adaptive chunk size: before each chunk it looks at the webhook backlog (v1 deliveries
 *    waiting + v2 items waiting), the p95 duration of recent chunks and the database's
 *    running threads. Any of them over its limit → half the chunk size (min 10) and a short
 *    pause; healthy → grow back by 10 up to 50.
 */
class Throttle
{
    private const SIZE_KEY = 'bulkgate:bulk_lane:chunk_size';

    private const DURATIONS_KEY = 'bulkgate:bulk_lane:durations';

    public function chunkSize(): int
    {
        $max = max(1, (int) config('bulkgate.bulk_lane.chunk_size', 50));

        return max(1, min($max, (int) Cache::get(self::SIZE_KEY, $max)));
    }

    /** May $n more items run now for this company? Counts them if so. */
    public function take(int $companyId, int $n): bool
    {
        $minute = now()->format('YmdHi');
        $global = (int) config('bulkgate.bulk_lane.max_items_per_min', 3000);
        $company = Flags::companyInt($companyId, 'bulk_lane.max_items_per_min', (int) config('bulkgate.bulk_lane.company_max_items_per_min', 600));
        $gKey = "bulkgate:bulk_lane:rate:{$minute}";
        $cKey = "bulkgate:bulk_lane:rate:{$minute}:{$companyId}";

        if ((int) Cache::get($gKey, 0) + $n > $global || (int) Cache::get($cKey, 0) + $n > $company) {
            return false;
        }
        Cache::add($gKey, 0, 120);
        Cache::add($cKey, 0, 120);
        Cache::increment($gKey, $n);
        Cache::increment($cKey, $n);

        return true;
    }

    /** Whether the whole server's per-minute budget is used up. */
    public function globalExhausted(): bool
    {
        return (int) Cache::get('bulkgate:bulk_lane:rate:'.now()->format('YmdHi'), 0) >= (int) config('bulkgate.bulk_lane.max_items_per_min', 3000);
    }

    /** After a chunk: adjust the size; returns seconds to pause (0 = carry on). */
    public function afterChunk(int $ms): int
    {
        $durations = array_slice([...(array) Cache::get(self::DURATIONS_KEY, []), $ms], -20);
        Cache::put(self::DURATIONS_KEY, $durations, 3600);

        $max = max(1, (int) config('bulkgate.bulk_lane.chunk_size', 50));
        $size = $this->chunkSize();
        $reasons = $this->pressure($durations);
        if ($reasons !== []) {
            Cache::put(self::SIZE_KEY, max(min(10, $max), intdiv($size, 2)), 3600);

            return max(0, (int) config('bulkgate.bulk_lane.throttle.pause_seconds', 2));
        }
        Cache::put(self::SIZE_KEY, min($max, $size + 10), 3600);

        return 0;
    }

    /** @return string[] what is over its limit right now (empty = healthy) */
    public function pressure(?array $durations = null): array
    {
        $t = (array) config('bulkgate.bulk_lane.throttle', []);
        $out = [];
        if (($backlog = $this->webhookBacklog()) > (int) ($t['webhook_backlog'] ?? 2000)) {
            $out[] = "webhook backlog {$backlog}";
        }
        $durations ??= (array) Cache::get(self::DURATIONS_KEY, []);
        if (count($durations) >= 5 && ($p95 = self::p95($durations)) > (int) ($t['p95_chunk_ms'] ?? 20000)) {
            $out[] = "p95 chunk {$p95} ms";
        }
        if (($threads = $this->dbThreadsRunning()) !== null && $threads > (int) ($t['db_threads_running'] ?? 25)) {
            $out[] = "database threads running {$threads}";
        }

        return $out;
    }

    public function webhookBacklog(): int
    {
        return (int) Cache::remember('bulkgate:bulk_lane:webhook_backlog', 5, function () {
            $n = (int) DB::table('webhook_deliveries')->whereIn('status', ['pending', 'retrying'])->count();
            if (Schema::hasTable('webhook_v2_items')) {
                $n += (int) DB::table('webhook_v2_items')->where('status', 'pending')->count();
            }

            return $n;
        });
    }

    public function dbThreadsRunning(): ?int
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return null;
        }

        return Cache::remember('bulkgate:bulk_lane:db_threads', 5, function () {
            try {
                $row = DB::selectOne("SHOW GLOBAL STATUS LIKE 'Threads_running'");

                return $row ? (int) ($row->Value ?? $row->value ?? 0) : null;
            } catch (\Throwable) {
                return null;
            }
        });
    }

    public static function p95(array $values): int
    {
        sort($values);

        return (int) $values[(int) floor(0.95 * (count($values) - 1))];
    }

    /** Tests. */
    public function reset(): void
    {
        Cache::forget(self::SIZE_KEY);
        Cache::forget(self::DURATIONS_KEY);
        Cache::forget('bulkgate:bulk_lane:webhook_backlog');
        Cache::forget('bulkgate:bulk_lane:db_threads');
    }
}
