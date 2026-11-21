<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\SuperAdminLoginToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    /**
     * Show the application's login form.
     */
    public function showLoginForm()
    {
        return view('auth.login');
    }

    /**
     * Handle a login request to the application.
     */
    public function login(LoginRequest $request): RedirectResponse
    {
        if (Auth::attempt($request->only('email', 'password'), true)) {
            $request->session()->regenerate();

            if (auth()->user()->is_super_admin) {
                SuperAdminLoginToken::issue(auth()->user());

                return redirect()->route('superadmin.dashboard');
            }

            return redirect()->route('admin.dashboard');
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    /**
     * Log the user out of the application.
     */
    public function logout(Request $request): RedirectResponse
    {
        SuperAdminLoginToken::revoke($request);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * End a "login as company" impersonation session and restore the super admin.
     */
    public function returnToSuperAdmin(Request $request): RedirectResponse
    {
        if (!$request->session()->has('impersonator_id')) {
            abort(403, 'Unauthorized action.');
        }

        $superAdmin = User::findOrFail($request->session()->pull('impersonator_id'));

        Auth::login($superAdmin);

        return redirect()->route('superadmin.company.index');
    }
}
