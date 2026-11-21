<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SuperAdminLoginToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;

class GoogleLoginController extends Controller
{
    /**
     * Own OAuth client (config('services.google_login')), separate from the
     * 'google' one Drive/Sheets use — login isn't tied to that app.
     */
    private function provider(): GoogleProvider
    {
        return Socialite::buildProvider(GoogleProvider::class, config('services.google_login'));
    }

    /**
     * Redirect the user to Google's OAuth consent screen.
     */
    public function redirect(): RedirectResponse
    {
        return $this->provider()->redirect();
    }

    /**
     * Handle the callback from Google and log the super admin in.
     */
    public function callback(): RedirectResponse
    {
        $googleUser = $this->provider()->user();

        $user = User::where('email', $googleUser->getEmail())->first();

        if (! $user || ! $user->is_super_admin) {
            return redirect()->route('login')->withErrors([
                'email' => 'This Google account is not authorized for super admin access.',
            ]);
        }

        Auth::login($user, true);
        SuperAdminLoginToken::issue($user);

        return redirect()->route('superadmin.dashboard');
    }
}
