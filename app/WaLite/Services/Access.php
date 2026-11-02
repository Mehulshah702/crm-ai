<?php

namespace App\WaLite\Services;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may see and use which WhatsApp Lite accounts.
 * - Every account belongs to one company (admin_id), like the rest of SetuCRM.
 * - The company owner and users with an admin role see all of the company's accounts.
 * - Everyone else sees only the account assigned to them.
 */
class Access
{
    /** SetuCRM's company id for a user: $user->admin_id ?? $user->id */
    public static function adminId($user = null): int
    {
        $user = $user ?: auth()->user();

        return (int) ($user->admin_id ?? $user->id);
    }

    public static function isAdmin($user = null): bool
    {
        $user = $user ?: auth()->user();
        if (! $user) {
            return false;
        }
        if ((int) $user->id === self::adminId($user)) {
            return true;
        }
        try {
            return method_exists($user, 'hasRole') && $user->hasRole(config('walite.admin_roles', ['Admin']));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** A permission from Users → Roles (Setu Pro); without Setu Pro, the old Admin-role rule. */
    public static function allows(string $perm): bool
    {
        return class_exists(\App\SetuPro\Services\Perm::class) ? \App\SetuPro\Services\Perm::allows($perm) : self::isAdmin();
    }

    public static function seesAll(): bool { return self::allows('inbox.view_all'); }
    public static function canManageNumbers(): bool { return self::allows('whatsapp_lite.manage_numbers'); }
    public static function canTemplates(): bool { return self::allows('whatsapp_lite.templates'); }
    public static function canSalesbot(): bool { return self::allows('whatsapp_lite.salesbot'); }
    public static function canBroadcast(): bool { return self::allows('whatsapp_lite.broadcasts'); }

    /** Accounts this user can read and reply from. */
    public static function accounts(): Builder
    {
        $q = WaLiteAccount::query()->where('admin_id', self::adminId());
        if (! self::seesAll()) {
            $q->where('user_id', auth()->id());
        }

        return $q;
    }

    public static function canUseAccount(WaLiteAccount $account): bool
    {
        return (int) $account->admin_id === self::adminId()
            && (self::seesAll() || (int) $account->user_id === (int) auth()->id());
    }

    public static function canUseChat(WaLiteChat $chat): bool
    {
        return $chat->account && self::canUseAccount($chat->account);
    }

    public static function abortUnlessAccount(WaLiteAccount $account): void
    {
        abort_unless(self::canUseAccount($account), 403, 'This WhatsApp account belongs to another employee.');
    }

    public static function abortUnlessChat(WaLiteChat $chat): void
    {
        abort_unless(self::canUseChat($chat), 403, 'This chat belongs to another employee.');
    }
}
