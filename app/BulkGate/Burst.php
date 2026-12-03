<?php

namespace App\BulkGate;

use App\Services\Webhooks\WebhookLanes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Keeps floods out of the live, normal and low webhook lanes. Two parts:
 *
 *  - Burst::within($limit, $origin, $fn): a run that is usually small but can be big (the auto follow-up planner,
 *    the Telecaller sync). Its first $limit events (legacy webhook dispatches and change-log events together) stay
 *    as they are; from then on the rest of the run is ONE bulk
 *    batch, so its webhooks take the bulk lane and v2 summary endpoints get one bulk.completed.
 *
 *  - The safety net (bulkgate.burst): when one company makes more than max_per_min events of one type within a
 *    minute outside any bulk context, the rest of that minute's events of that type get a rolling batch id
 *    "burst:<company>:<type hash>:<minute>" (origin system), so a bulk source nobody tagged still cannot flood the
 *    other lanes. Live conversation events (WebhookLanes live lane) are never put in bulk by it. Every burst is logged
 *    once with its source.
 *
 * WebhookDispatcher and ChangeLog::record ask contextFor() for the origin of each event they write.
 */
class Burst
{
    /** @var array<int, array{limit:int, origin:string, count:int, pushed:bool}> */
    private static array $scopes = [];

    /** Run $fn; after $limit events, the rest of the run is one bulk batch. */
    public static function within(int $limit, string $origin, callable $fn)
    {
        self::$scopes[] = ['limit' => max(0, $limit), 'origin' => $origin, 'count' => 0, 'pushed' => false];
        try {
            return $fn();
        } finally {
            $scope = array_pop(self::$scopes);
            if ($scope['pushed']) {
                Origin::pop();
            }
        }
    }

    /**
     * The origin context for one event about to be written. $channel keeps the legacy webhooks and the change log
     * counting separately (one record makes an event in each).
     *
     * @return array{origin: string, bulk_batch_id: ?string}
     */
    public static function contextFor(int $companyId, string $type, string $channel = 'v1'): array
    {
        $ctx = Origin::current();
        if ($ctx['bulk_batch_id'] !== null || $companyId <= 0) {
            return $ctx;
        }

        // A run that turned into a batch after its first events.
        if (self::$scopes) {
            $i = array_key_last(self::$scopes);
            self::$scopes[$i]['count']++;   // events of both channels (legacy webhooks and change log) count
            if (self::$scopes[$i]['count'] > self::$scopes[$i]['limit'] && ! self::$scopes[$i]['pushed']) {
                Origin::push(self::$scopes[$i]['origin'], Origin::newBatchId());
                self::$scopes[$i]['pushed'] = true;
                Log::info('[BulkGate] run turned into a bulk batch after '.self::$scopes[$i]['limit'].' events', ['source' => self::source()]);

                return Origin::current();
            }
        }

        return self::guard($companyId, $type, $channel) ?? $ctx;
    }

    /** The safety net: null when the event may go as it is. */
    private static function guard(int $companyId, string $type, string $channel): ?array
    {
        $max = (int) config('bulkgate.burst.max_per_min', 60);
        if ($max <= 0 || WebhookLanes::laneFor($type) === WebhookLanes::LIVE) {
            return null;
        }
        $minute = now()->format('YmdHi');
        $hash = substr(md5($type), 0, 8);
        $key = "bulkgate:burst:{$channel}:{$companyId}:{$hash}:{$minute}";
        try {
            Cache::add($key, 0, 120);
            $n = (int) Cache::increment($key);
        } catch (\Throwable $e) {
            return null;   // no shared cache: no guard (never block an event over it)
        }
        if ($n <= $max) {
            return null;
        }
        $batchId = "burst:{$companyId}:{$hash}:{$minute}";
        if ($n === $max + 1) {
            Log::warning('[BulkGate] burst: more than '.$max.' '.$type.' events a minute for one company outside a bulk batch; the rest of this minute goes to the bulk lane',
                ['company_id' => $companyId, 'event' => $type, 'batch' => $batchId, 'channel' => $channel, 'source' => self::source()]);
        }

        return ['origin' => Origin::SYSTEM, 'bulk_batch_id' => $batchId];
    }

    /** What is running: the artisan command, the queued job or the request. */
    public static function source(): string
    {
        if (app()->runningInConsole()) {
            $argv = $_SERVER['argv'] ?? [];

            return 'console: '.implode(' ', array_slice($argv, 1, 3)).' ('.Origin::origin().')';
        }
        $request = app()->bound('request') ? app('request') : null;

        return $request ? $request->method().' '.$request->path().' ('.Origin::origin().')' : Origin::origin();
    }

    /** Tests. */
    public static function reset(): void
    {
        self::$scopes = [];
    }
}
