<?php

namespace App\LeadMail\Http\Controllers;

use App\LeadMail\Models\MailAccount;
use App\LeadMail\Services\GmailApi;
use App\LeadMail\Support;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;

/**
 * Settings → Email Accounts → "Connect with Google" (Kommo-style).
 * The person signs in with Google and allows "Send email on your behalf";
 * the account is then ready to use in the lead email window. No SMTP or app password.
 */
class GoogleController extends Controller
{
    public function connect(Request $request)
    {
        abort_unless(Support::allows('lead_mail.manage_accounts'), 403);
        if (! GmailApi::configured()) {
            return redirect()->route('leadmail.accounts.index')->with('lm_error',
                'Google sign-in is not set up on this server yet. Add GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET to .env (see "How to set up" on this page).');
        }
        $request->session()->put('leadmail_google_reconnect', $request->integer('account') ?: null);

        return Socialite::driver('google')
            ->scopes(GmailApi::SCOPES)
            ->with(['access_type' => 'offline', 'prompt' => 'consent select_account', 'include_granted_scopes' => 'true'])
            ->redirectUrl(route('leadmail.google.callback'))
            ->redirect();
    }

    public function callback(Request $request)
    {
        abort_unless(Support::allows('lead_mail.manage_accounts'), 403);
        if ($request->filled('error')) {
            return redirect()->route('leadmail.accounts.index')->with('lm_error', $request->input('error') === 'access_denied'
                ? 'Google connection cancelled.' : 'Google returned an error: '.$request->input('error'));
        }
        try {
            $g = Socialite::driver('google')->redirectUrl(route('leadmail.google.callback'))->user();
        } catch (\Throwable $e) {
            Log::warning('LeadMail Google connect failed: '.$e->getMessage());

            return redirect()->route('leadmail.accounts.index')->with('lm_error', 'Google connection failed. Please try again.');
        }
        $granted = (string) ($g->approvedScopes ? implode(' ', (array) $g->approvedScopes) : ($g->accessTokenResponseBody['scope'] ?? ''));
        if ($granted !== '' && ! str_contains($granted, 'gmail.send')) {
            return redirect()->route('leadmail.accounts.index')->with('lm_error',
                'Please tick "Send email on your behalf" on Google\'s permission screen, then connect again.');
        }
        if (! $g->refreshToken) {
            return redirect()->route('leadmail.accounts.index')->with('lm_error',
                'Google did not grant offline access. Remove SetuCRM at myaccount.google.com/permissions and connect again.');
        }

        $adminId = Support::adminId();
        $reconnectId = $request->session()->pull('leadmail_google_reconnect');
        $account = ($reconnectId ? MailAccount::where('admin_id', $adminId)->find($reconnectId) : null)
            ?: MailAccount::where('admin_id', $adminId)->where('driver', 'google')->where('from_email', $g->getEmail())->first()
            ?: new MailAccount(['admin_id' => $adminId, 'created_by' => auth()->id(), 'name' => $g->getEmail(), 'from_name' => $g->getName()]);

        $account->fill([
            'driver' => 'google',
            'from_email' => $g->getEmail(),
            'host' => null, 'port' => null, 'encryption' => null, 'username' => null, 'password' => null,
            'oauth_refresh_token' => $g->refreshToken,
            'oauth_access_token' => $g->token,
            'oauth_expires_at' => now()->addSeconds((int) ($g->expiresIn ?: 3600)),
            'oauth_status' => 'connected',
        ]);
        if (! $account->from_name) {
            $account->from_name = $g->getName();
        }
        if (! MailAccount::where('admin_id', $adminId)->where('is_default', true)->where('id', '!=', $account->id ?? 0)->exists()) {
            $account->is_default = true;
        }
        $account->save();

        return redirect()->route('leadmail.accounts.index')->with('lm_ok', 'Connected '.$g->getEmail().'. You can send from it in any lead\'s email window.');
    }
}
