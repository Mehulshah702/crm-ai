<?php

namespace App\Telecaller\Services;

use App\Models\User;

/**
 * Finds the SetuCRM workspace (admin user) a Telecaller company belongs to, and the SetuCRM users
 * behind Telecaller's managers and representatives. Both systems match people by the last 10
 * digits of their phone number.
 */
class Workspace
{
    /** The company's SetuCRM admin email first, then the admin of the user with the caller's phone. */
    public static function admin(?array $company, ?array $agent = null): ?User
    {
        $email = trim((string) ($company['setucrm_admin_email'] ?? ''));
        if ($email !== '') {
            $user = User::where('email', $email)->first();
            if ($user) {
                return self::adminOf($user);
            }
        }

        $key = self::phoneKey($agent['phone'] ?? null);
        if ($key) {
            $user = User::whereNotNull('admin_id')->whereRaw(self::digitsSql('phone').' LIKE ?', ['%'.$key])->first();
            if ($user) {
                return self::adminOf($user);
            }
        }

        return null;
    }

    /** The SetuCRM user for a Telecaller manager/representative, inside this workspace only. */
    public static function user(int $adminId, ?array $person): ?User
    {
        if (! $person) {
            return null;
        }
        $inWorkspace = fn () => User::where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId));

        if (! empty($person['setucrm_user_id']) && ($u = $inWorkspace()->whereKey((int) $person['setucrm_user_id'])->first())) {
            return $u;
        }
        $key = self::phoneKey($person['phone'] ?? null);
        if ($key && ($u = $inWorkspace()->whereRaw(self::digitsSql('phone').' LIKE ?', ['%'.$key])->orderBy('id')->first())) {
            return $u;
        }
        $email = trim((string) ($person['email'] ?? ''));

        return $email !== '' ? $inWorkspace()->where('email', $email)->first() : null;
    }

    /** Last 10 digits, or null when the number is too short to be a customer's phone. */
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 7 ? substr($digits, -10) : null;
    }

    /** SQL for a phone column with its separators stripped, to compare on digits. */
    public static function digitsSql(string $column): string
    {
        $sql = $column;
        foreach ([' ', '-', '+', '(', ')', '.'] as $ch) {
            $sql = "REPLACE($sql, '$ch', '')";
        }

        return $sql;
    }

    private static function adminOf(User $user): User
    {
        return $user->admin_id && (int) $user->admin_id !== (int) $user->id
            ? (User::find($user->admin_id) ?? $user)
            : $user;
    }
}
