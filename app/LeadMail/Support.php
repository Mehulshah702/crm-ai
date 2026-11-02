<?php

namespace App\LeadMail;

use Illuminate\Support\Facades\DB;

/** Company scoping, same rule as the rest of SetuCRM: $user->admin_id ?? $user->id */
class Support
{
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
            return method_exists($user, 'hasRole') && $user->hasRole('Admin');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** A permission from Users → Roles (Setu Pro); without Setu Pro, the old Admin-role rule. */
    public static function allows(string $perm): bool
    {
        return class_exists(\App\SetuPro\Services\Perm::class) ? \App\SetuPro\Services\Perm::allows($perm) : self::isAdmin();
    }

    public static function lead($leadId): ?object
    {
        return DB::table('leads')->where('id', $leadId)->where('admin_id', self::adminId())->whereNull('deleted_at')->first();
    }

    public static function contactEmails(?int $contactId): array
    {
        if (! $contactId) {
            return [];
        }

        return DB::table('contact_company_emails')->where('contact_id', $contactId)
            ->orderByRaw('company_id IS NOT NULL')->orderBy('id')
            ->pluck('email')->filter()->map(fn ($e) => strtolower(trim($e)))->unique()->values()->all();
    }
}
