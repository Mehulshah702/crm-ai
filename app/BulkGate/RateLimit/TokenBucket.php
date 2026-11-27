<?php

namespace App\BulkGate\RateLimit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * Token bucket: holds up to $capacity tokens and refills $capacity per minute. A call takes
 * one token; with none left it is refused and told when the next one arrives.
 *
 * Stores (config bulkgate.rate_limit.store):
 *  - database (default): one row per bucket, refilled and taken in ONE atomic UPDATE using the
 *    database clock, so every PHP process and server agrees. About two queries per call.
 *  - redis: the same in an atomic Lua script.
 * The file cache is never used: it cannot do this atomically.
 */
class TokenBucket
{
    /** @return array{allowed: bool, limit: int, remaining: int, reset: int, retry_after: int} reset/retry_after in seconds */
    public function take(string $key, int $capacity, int $cost = 1): array
    {
        $capacity = max(1, $capacity);

        return config('bulkgate.rate_limit.store') === 'redis'
            ? $this->redis($key, $capacity, $cost)
            : $this->database($key, $capacity, $cost);
    }

    /** The bucket's state without taking anything. */
    public function peek(string $key, int $capacity): array
    {
        return $this->take($key, $capacity, 0);
    }

    private function database(string $key, int $capacity, int $cost): array
    {
        $perSecond = $capacity / 60;
        $refilled = 'LEAST(?, tokens + TIMESTAMPDIFF(MICROSECOND, updated_at, NOW(6)) / 1000000 * ?)';

        $take = fn () => DB::update(
            "UPDATE rate_limit_buckets SET tokens = {$refilled} - ?, updated_at = NOW(6) WHERE `key` = ? AND {$refilled} >= ?",
            [$capacity, $perSecond, $cost, $key, $capacity, $perSecond, $cost]
        );
        $allowed = $take() === 1;
        if (! $allowed && ! DB::table('rate_limit_buckets')->where('key', $key)->exists()) {
            DB::insert('INSERT IGNORE INTO rate_limit_buckets (`key`, tokens, updated_at) VALUES (?, ?, NOW(6))', [$key, $capacity]);
            $allowed = $take() === 1;
        }
        $tokens = (float) DB::selectOne(
            "SELECT {$refilled} AS t FROM rate_limit_buckets WHERE `key` = ?", [$capacity, $perSecond, $key]
        )?->t;

        return $this->result($allowed, $capacity, $tokens, $cost, $perSecond);
    }

    private function redis(string $key, int $capacity, int $cost): array
    {
        $perSecond = $capacity / 60;
        $lua = <<<'LUA'
local cap, rate, cost = tonumber(ARGV[1]), tonumber(ARGV[2]), tonumber(ARGV[3])
local t = redis.call('TIME')
local now = tonumber(t[1]) + tonumber(t[2]) / 1000000
local b = redis.call('HMGET', KEYS[1], 'tokens', 'at')
local tokens = tonumber(b[1]) or cap
local at = tonumber(b[2]) or now
tokens = math.min(cap, tokens + (now - at) * rate)
local ok = 0
if tokens >= cost then tokens = tokens - cost ok = 1 end
redis.call('HSET', KEYS[1], 'tokens', tostring(tokens), 'at', tostring(now))
redis.call('EXPIRE', KEYS[1], 600)
return {ok, tostring(tokens)}
LUA;
        [$ok, $tokens] = Redis::connection()->eval($lua, 1, 'setu:ratelimit:'.$key, $capacity, $perSecond, $cost);

        return $this->result((int) $ok === 1, $capacity, (float) $tokens, $cost, $perSecond);
    }

    private function result(bool $allowed, int $capacity, float $tokens, int $cost, float $perSecond): array
    {
        $tokens = max(0.0, $tokens);

        return [
            'allowed' => $allowed,
            'limit' => $capacity,
            'remaining' => (int) floor($tokens),
            'reset' => (int) ceil(($capacity - $tokens) / $perSecond),          // seconds until full again
            'retry_after' => $allowed ? 0 : max(1, (int) ceil((max(1, $cost) - $tokens) / $perSecond)),
        ];
    }
}
