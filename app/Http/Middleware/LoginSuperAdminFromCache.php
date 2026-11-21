<?php

namespace App\Http\Middleware;

use App\Services\SuperAdminLoginToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs a guest back in as super admin when their browser carries a login token
 * that is still stored in the cache, so they don't need to log in every time.
 */
class LoginSuperAdminFromCache
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guest() && $request->hasCookie(SuperAdminLoginToken::COOKIE)) {
            $user = SuperAdminLoginToken::resolve($request);

            if ($user) {
                Auth::login($user);
                $request->session()->regenerate();
            } else {
                // Token expired or invalid: drop the stale cookie.
                Cookie::queue(Cookie::forget(SuperAdminLoginToken::COOKIE));
            }
        }

        return $next($request);
    }
}
