<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Remembers a super admin login in the cache so they don't have to log in again.
 *
 * On login a random token is generated: the browser keeps it in a cookie and the
 * cache maps its hash to the super admin. On later visits the token is read from
 * the cookie, looked up in the cache, and the super admin is logged in again.
 */
class SuperAdminLoginToken
{
    public const COOKIE = 'superadmin_login_token';

    private const CACHE_PREFIX = 'superadmin_login_token:';

    /** How long the token lives, in minutes (default 30 days). */
    public static function lifetime(): int
    {
        return (int) config('auth.superadmin_token_lifetime', 60 * 24 * 30);
    }

    /**
     * Create a token for the super admin, store it in the cache and queue its cookie.
     */
    public static function issue(User $user): void
    {
        if (! $user->is_super_admin) {
            return;
        }

        $token = Str::random(64);

        Cache::put(self::key($token), [
            'user_id' => $user->id,
            // Changing the password makes every stored token invalid.
            'password' => hash('sha256', (string) $user->password),
        ], now()->addMinutes(self::lifetime()));

        Cookie::queue(self::COOKIE, $token, self::lifetime());
    }

    /**
     * Return the super admin the request's token belongs to, or null.
     */
    public static function resolve(Request $request): ?User
    {
        $token = $request->cookie(self::COOKIE);

        if (! is_string($token) || $token === '') {
            return null;
        }

        $data = Cache::get(self::key($token));

        if (! is_array($data) || empty($data['user_id'])) {
            return null;
        }

        $user = User::find($data['user_id']);

        if (! $user || ! $user->is_super_admin
            || ! hash_equals($data['password'] ?? '', hash('sha256', (string) $user->password))) {
            Cache::forget(self::key($token));

            return null;
        }

        return $user;
    }

    /**
     * Remove the request's token from the cache and clear its cookie.
     */
    public static function revoke(Request $request): void
    {
        $token = $request->cookie(self::COOKIE);

        if (is_string($token) && $token !== '') {
            Cache::forget(self::key($token));
        }

        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    private static function key(string $token): string
    {
        return self::CACHE_PREFIX . hash('sha256', $token);
    }
}
