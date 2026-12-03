<?php

namespace App\SetuSms\Sync;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the "Setu-SMS link" card shows: when each call from Setu-SMS last came in, when we last nudged it, and how far behind its copy is.
 * Kept in the cache (a week), per company; a cache that fails never hurts the calls it describes.
 */
class Status
{
    public const ENDPOINTS = ['auth/check', 'directory', 'rows', 'changes', 'fingerprint', 'render', 'timeline'];

    public static function called(string $endpoint, int $adminId, array $extra = []): void
    {
        self::put("setusms:sync:last:{$endpoint}:{$adminId}", now()->toIso8601String());
        if (isset($extra['cursor'])) {
            self::put("setusms:sync:cursor:{$adminId}", (int) $extra['cursor']);
        }
    }

    public static function nudged(int $adminId, bool $ok, ?int $httpStatus = null): void
    {
        self::put("setusms:sync:nudge:{$adminId}", ['at' => now()->toIso8601String(), 'ok' => $ok, 'status' => $httpStatus]);
    }

    /** @return array{linked: bool, calls: array<string, ?string>, nudge: ?array, cursor: ?int, waiting: int, log_end: int} */
    public static function forCompany(int $adminId): array
    {
        $cursor = self::get("setusms:sync:cursor:{$adminId}");
        $calls = [];
        foreach (self::ENDPOINTS as $e) {
            $calls[$e] = self::get("setusms:sync:last:{$e}:{$adminId}");
        }
        // changes Setu-SMS has not asked for yet: entries of this company after the cursor it sent last
        $waiting = 0;
        $end = 0;
        try {
            $end = (int) DB::table('setusms_changes')->max('id');
            $waiting = $cursor === null ? 0 : (int) DB::table('setusms_changes')->where('admin_id', $adminId)->where('id', '>', (int) $cursor)->where('tbl', '!=', 'mark')->count();
        } catch (\Throwable $e) {
            // the sync tables are not migrated yet: the card still shows
        }

        return ['linked' => \App\SetuSms\SetuSms::enabled(), 'calls' => $calls, 'nudge' => self::get("setusms:sync:nudge:{$adminId}"), 'cursor' => $cursor === null ? null : (int) $cursor,
            'waiting' => $waiting, 'log_end' => $end];
    }

    private static function put(string $key, $value): void
    {
        try {
            Cache::put($key, $value, now()->addDays(7));
        } catch (\Throwable $e) {
            // a card is not worth a failed call
        }
    }

    private static function get(string $key)
    {
        try {
            return Cache::get($key);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
