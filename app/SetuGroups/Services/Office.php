<?php

namespace App\SetuGroups\Services;

use App\WaLite\Services\CrmBridge;
use Illuminate\Support\Facades\DB;

/**
 * Office / company people: their numbers are colleagues, not customers.
 * WhatsApp chats and group members with these numbers are never linked to or turned into leads.
 * CRM users (by profile phone or linked WhatsApp number) count as office automatically.
 */
class Office
{
    private static array $cache = [];

    /** phone_key => name, for one company (marked numbers plus CRM users' numbers). */
    public static function keys(int $adminId): array
    {
        if (isset(self::$cache[$adminId])) {
            return self::$cache[$adminId];
        }
        $out = [];
        try {
            foreach (DB::table('setu_office_contacts')->where('admin_id', $adminId)->get(['phone_key', 'name']) as $r) {
                $out[$r->phone_key] = $r->name ?: 'Office';
            }
        } catch (\Throwable $e) {
            // table not migrated yet
        }
        foreach (DB::table('users')->where(fn ($w) => $w->where('id', $adminId)->orWhere('admin_id', $adminId))->whereNotNull('phone')->get(['phone', 'name']) as $u) {
            if ($k = CrmBridge::phoneKey($u->phone)) {
                $out[$k] = $out[$k] ?? $u->name;
            }
        }
        foreach (DB::table('walite_accounts')->where('admin_id', $adminId)->whereNull('deleted_at')->whereNotNull('phone')->get(['phone', 'name']) as $a) {
            if ($k = CrmBridge::phoneKey($a->phone)) {
                $out[$k] = $out[$k] ?? $a->name;
            }
        }

        return self::$cache[$adminId] = $out;
    }

    public static function is(int $adminId, ?string $phoneOrKey): bool
    {
        $k = CrmBridge::phoneKey($phoneOrKey);

        return $k !== null && isset(self::keys($adminId)[$k]);
    }

    public static function forget(): void
    {
        self::$cache = [];
    }

    /** Mark a number as office. Its WhatsApp chats and group memberships stop pointing at leads (the leads themselves stay). */
    public static function add(int $adminId, string $phone, ?string $name, ?int $by): ?object
    {
        $digits = CrmBridge::digits($phone);
        $key = CrmBridge::phoneKey($digits);
        if (! $key) {
            return null;
        }
        DB::table('setu_office_contacts')->updateOrInsert(['admin_id' => $adminId, 'phone_key' => $key],
            ['phone' => $digits, 'name' => $name ? mb_substr(trim($name), 0, 190) : null, 'created_by' => $by, 'updated_at' => now(), 'created_at' => now()]);
        DB::table('walite_chats')->whereIn('account_id', DB::table('walite_accounts')->where('admin_id', $adminId)->select('id'))
            ->where('phone_key', $key)->update(['lead_id' => null, 'contact_id' => null]);
        DB::table('walite_group_members')->whereIn('group_id', DB::table('walite_groups')->where('admin_id', $adminId)->select('id'))
            ->where('phone_key', $key)->update(['lead_id' => null]);
        self::forget();

        return DB::table('setu_office_contacts')->where('admin_id', $adminId)->where('phone_key', $key)->first();
    }

    public static function remove(int $adminId, int $id): void
    {
        DB::table('setu_office_contacts')->where('admin_id', $adminId)->where('id', $id)->delete();
        self::forget();
    }

    public static function list(int $adminId): array
    {
        return DB::table('setu_office_contacts')->where('admin_id', $adminId)->orderBy('name')->orderBy('phone')->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'phone' => $r->phone, 'name' => $r->name, 'by' => $r->created_by ? CrmBridge::userName($r->created_by) : null])->all();
    }
}
