<?php

namespace App\SetuSms\Sync;

use Illuminate\Support\Facades\DB;

/**
 * `companies`: the accounts Setu-SMS keeps a copy of. A company is an owner account: no admin_id, OR an admin_id equal to its own id (older accounts are stored that way, and the rest of SetuCRM treats both as the owner: `admin_id ?? id`); not a super admin. The setting setusms.sync = 0
 * (setu_settings) takes one out; without it every company is in.
 */
class Companies
{
    public const SETTING = 'setusms.sync';

    /** @return list<array{id: int, name: string}> */
    public static function list(): array
    {
        $off = DB::table('setu_settings')->where('key', self::SETTING)->where('value', '0')->pluck('admin_id')->all();

        return DB::table('users')->where(fn ($q) => $q->whereNull('admin_id')->orWhereColumn('admin_id', 'id'))->where(fn ($q) => $q->whereNull('is_super_admin')->orWhere('is_super_admin', 0))
            ->when($off, fn ($q) => $q->whereNotIn('id', $off))->orderBy('id')->get(['id', 'name'])
            ->map(fn ($u) => ['id' => (int) $u->id, 'name' => (string) $u->name])->values()->all();
    }

    /** Is this id a company that is in? ('no_company' when it is not an owner account, 'company_off' when switched off.) */
    public static function problem(int $adminId): ?string
    {
        $owner = DB::table('users')->where('id', $adminId)->first(['id', 'admin_id']);
        if (! $owner || ($owner->admin_id !== null && (int) $owner->admin_id !== (int) $owner->id)) {
            return 'no_company';
        }

        return DB::table('setu_settings')->where('admin_id', $adminId)->where('key', self::SETTING)->where('value', '0')->exists() ? 'company_off' : null;
    }
}
