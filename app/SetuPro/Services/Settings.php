<?php

namespace App\SetuPro\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Per-company settings saved from the screens. Keys ending in ".key" are encrypted. */
class Settings
{
    private static array $cache = [];

    public static function all(int $adminId): array
    {
        if (isset(self::$cache[$adminId])) {
            return self::$cache[$adminId];
        }
        $out = [];
        try {
            if (Schema::hasTable('setu_settings')) {
                foreach (DB::table('setu_settings')->where('admin_id', $adminId)->get(['key', 'value']) as $r) {
                    $v = $r->value;
                    if ($v !== null && str_ends_with($r->key, '.key')) {
                        try { $v = Crypt::decryptString($v); } catch (\Throwable $e) { $v = null; }
                    }
                    $out[$r->key] = $v;
                }
            }
        } catch (\Throwable $e) {
            // settings table missing: fall back to .env
        }

        return self::$cache[$adminId] = $out;
    }

    public static function get(int $adminId, string $key, $default = null)
    {
        $v = self::all($adminId)[$key] ?? null;

        return ($v === null || $v === '') ? $default : $v;
    }

    public static function put(int $adminId, array $values, ?int $userId = null): void
    {
        foreach ($values as $key => $v) {
            if ($v !== null && $v !== '' && str_ends_with($key, '.key')) {
                $v = Crypt::encryptString((string) $v);
            }
            DB::table('setu_settings')->updateOrInsert(['admin_id' => $adminId, 'key' => $key],
                ['value' => $v === '' ? null : $v, 'updated_by' => $userId, 'updated_at' => now(), 'created_at' => now()]);
        }
        unset(self::$cache[$adminId]);
        if (array_key_exists('shares.enabled', $values)) {
            \App\SetuSms\SetuSms::nudge($adminId, ['directory']);   // the one company setting Setu-SMS copies
        }
    }
}
