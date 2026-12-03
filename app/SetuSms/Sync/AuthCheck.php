<?php

namespace App\SetuSms\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * `auth/check`: SetuCRM checks a person's password for Setu-SMS (the website and the phone app sign in through it), so Setu-SMS never holds a password or a hash.
 * The login is an email, or a phone in any format (matched on its last 10 digits, up to 5 candidates, the first whose password fits), as Setu-SMS always did.
 * Throttled per login: 10 tries a minute, a right password clears the count. What the person may DO in Setu-SMS is Setu-SMS's decision, from the directory it copies.
 */
class AuthCheck
{
    public const MAX_TRIES = 10;

    /** @return array{0: int, 1: array} HTTP status and answer */
    public static function check(string $login, string $password): array
    {
        $login = trim($login);
        $key = 'setusms-auth:'.sha1(mb_strtolower($login));
        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            return [429, ['ok' => false, 'code' => 'throttled', 'retry_after' => RateLimiter::availableIn($key)]];
        }

        $user = self::find($login, $password);
        if (! $user) {
            RateLimiter::hit($key, 60);

            return [401, ['ok' => false, 'code' => 'bad_credentials']];
        }
        RateLimiter::clear($key);

        return [200, ['ok' => true, 'user' => [
            'id' => (int) $user->id, 'name' => (string) $user->name, 'email' => (string) $user->email, 'phone' => $user->phone !== null ? (string) $user->phone : null,
            'is_super_admin' => (bool) $user->is_super_admin, 'admin_id' => $user->admin_id !== null ? (int) $user->admin_id : null, 'company_id' => (int) ($user->admin_id ?? $user->id),
        ]]];
    }

    private static function find(string $login, string $password): ?object
    {
        if ($login === '' || $password === '') {
            return null;
        }
        if (str_contains($login, '@')) {
            $candidates = DB::table('users')->where('email', $login)->limit(5)->get();
        } else {
            $key = self::phoneKey($login);
            $candidates = $key ? DB::table('users')->whereRaw(self::phoneSql('phone').' = ?', [$key])->limit(5)->get() : collect();
        }

        return $candidates->first(fn ($u) => $u->password && Hash::check($password, $u->password));
    }

    /** Last 10 digits: a number saved as +91 98…, 098… or 98… all match. Null when too short to be a number. */
    public static function phoneKey(?string $v): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $v);

        return strlen($d) >= 7 ? substr($d, -10) : null;
    }

    /** SQL giving the last 10 digits of a phone column (strips spaces, dashes, +, brackets, dots). */
    public static function phoneSql(string $col): string
    {
        $e = $col;
        foreach ([' ', '-', '+', '(', ')', '.'] as $ch) {
            $e = "REPLACE($e, '$ch', '')";
        }

        return "RIGHT($e, 10)";
    }
}
