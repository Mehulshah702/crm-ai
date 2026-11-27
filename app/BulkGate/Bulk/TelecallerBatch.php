<?php

namespace App\BulkGate\Bulk;

use App\BulkGate\Origin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Telecaller sends one webhook per event, including when it replays old records
 * ("Send older records"). An event about something older than
 * bulkgate.telecaller.catchup_after_minutes is catch-up: catch-up events of one company
 * share one bulk batch until none has come for batch_idle_seconds. Fresh events (a call
 * that just ended) carry no batch id, so they stay live for every receiver.
 * Every Telecaller event has origin telecaller_sync.
 */
class TelecallerBatch
{
    public static function run(int $adminId, array $envelope, callable $fn)
    {
        $when = self::eventTime($envelope);
        $catchUp = $when !== null && $when->lt(now()->subMinutes((int) config('bulkgate.telecaller.catchup_after_minutes', 15)));

        return Origin::run(Origin::TELECALLER_SYNC, $catchUp ? self::batchId($adminId) : null, $fn);
    }

    /** When the thing the event is about happened (Telecaller's envelope carries no time of its own). */
    public static function eventTime(array $envelope): ?Carbon
    {
        $d = (array) ($envelope['data'] ?? []);
        $value = $d['call']['updated_at'] ?? $d['call']['started_at'] ?? $d['lead']['updated_at'] ?? $d['lead']['created_at']
            ?? $d['note']['created_at'] ?? $d['task']['updated_at'] ?? $d['task']['created_at'] ?? null;
        if (! $value) {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** The company's running catch-up batch, or a new one after batch_idle_seconds of quiet. */
    private static function batchId(int $adminId): string
    {
        $key = 'bulkgate:telecaller_batch:'.$adminId;
        $idle = (int) config('bulkgate.telecaller.batch_idle_seconds', 120);
        $now = now()->getTimestamp();
        $current = Cache::get($key);
        $id = (is_array($current) && ($current['last'] ?? 0) >= $now - $idle) ? $current['id'] : Origin::newBatchId();
        Cache::put($key, ['id' => $id, 'last' => $now, 'started' => $current['started'] ?? $now], max(60, $idle * 10));

        return $id;
    }
}
