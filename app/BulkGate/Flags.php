<?php

namespace App\BulkGate;

use App\SetuPro\Services\Settings;
use InvalidArgumentException;

/**
 * Feature switches for the bulk gate work.
 *
 * A feature is on for a company only when BOTH its global switch (config/bulkgate.php,
 * from .env) and the company's own setting (setu_settings) are on. Everything is off by
 * default, so an untouched install behaves exactly as before.
 */
class Flags
{
    /** Global switch from config('bulkgate.flags'). */
    public static function global(string $flag): bool
    {
        return (bool) config('bulkgate.flags.'.$flag, false);
    }

    /** A per-company setting read as on/off ("1", "true", "on", "yes" are on). */
    public static function company(int $companyId, string $key): bool
    {
        if ($companyId <= 0) {
            return false;
        }

        return self::truthy(Settings::get($companyId, $key));
    }

    /** A company setting switched on, and its global switch on too. */
    public static function enabled(int $companyId, string $key): bool
    {
        $global = self::globalFor($key);
        if ($global === null) {
            throw new InvalidArgumentException("Unknown bulk gate setting [{$key}].");
        }

        return self::global($global) && self::company($companyId, $key);
    }

    public static function changeLog(int $companyId): bool
    {
        return self::enabled($companyId, 'change_log.enabled');
    }

    public static function webhooksV2(int $companyId): bool
    {
        return self::enabled($companyId, 'webhooks_v2.enabled');
    }

    /** @param string $path imports | telecaller | sheets | bulk_messages | bulk_moves */
    public static function bulkLane(int $companyId, string $path): bool
    {
        return self::enabled($companyId, 'bulk_lane.'.$path);
    }

    /** off | observe | enforce (anything else counts as off). */
    public static function rateLimitMode(): string
    {
        $mode = strtolower((string) config('bulkgate.rate_limit.mode', 'off'));

        return in_array($mode, ['off', 'observe', 'enforce'], true) ? $mode : 'off';
    }

    /** A numeric company setting, falling back to $default when empty or not a positive number. */
    public static function companyInt(int $companyId, string $key, int $default): int
    {
        $v = $companyId > 0 ? Settings::get($companyId, $key) : null;

        return is_numeric($v) && (int) $v > 0 ? (int) $v : $default;
    }

    /** Switch a company setting on or off (used by the super-admin screen and tests). */
    public static function set(int $companyId, string $key, bool $on, ?int $userId = null): void
    {
        if (self::globalFor($key) === null) {
            throw new InvalidArgumentException("Unknown bulk gate setting [{$key}].");
        }
        Settings::put($companyId, [$key => $on ? '1' : '0'], $userId);
    }

    private static function truthy($v): bool
    {
        return in_array(strtolower(trim((string) $v)), ['1', 'true', 'on', 'yes'], true);
    }

    /** The global switch a company setting depends on (keys contain dots, so no config() dot lookup). */
    private static function globalFor(string $key): ?string
    {
        return ((array) config('bulkgate.company_settings', []))[$key] ?? null;
    }
}
