<?php

namespace App\LeadMail\Services;

use App\LeadMail\Models\MailAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mime\Email;

/**
 * Sends mail through the Gmail API for accounts connected with "Connect with Google".
 * Uses SetuCRM's existing Google OAuth app (config services.google) and only the
 * gmail.send scope, so SetuCRM can send as the user but never read their mailbox.
 */
class GmailApi
{
    public const SCOPES = ['openid', 'email', 'profile', 'https://www.googleapis.com/auth/gmail.send'];

    public static function configured(): bool
    {
        return (string) config('services.google.client_id') !== '' && (string) config('services.google.client_secret') !== '';
    }

    public static function send(MailAccount $account, Email $email): string
    {
        $raw = rtrim(strtr(base64_encode($email->toString()), '+/', '-_'), '=');
        $res = Http::withToken(self::accessToken($account))->timeout(30)
            ->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', ['raw' => $raw]);
        if ($res->status() === 401) {   // token revoked between refresh and send
            $account->forceFill(['oauth_access_token' => null, 'oauth_expires_at' => null])->save();
            $res = Http::withToken(self::accessToken($account))->timeout(30)
                ->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', ['raw' => $raw]);
        }
        if (! $res->successful()) {
            throw new RuntimeException('Gmail refused the email: '.($res->json('error.message') ?: 'HTTP '.$res->status()));
        }

        return (string) $res->json('id');
    }

    /** A valid access token, refreshed with the stored refresh token when it is (nearly) expired. */
    public static function accessToken(MailAccount $account): string
    {
        if ($account->oauth_access_token && $account->oauth_expires_at && $account->oauth_expires_at->gt(now()->addMinute())) {
            return $account->oauth_access_token;
        }
        if (! $account->oauth_refresh_token) {
            self::markReconnect($account);
        }
        $res = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $account->oauth_refresh_token,
            'grant_type' => 'refresh_token',
        ]);
        if (! $res->successful()) {
            if (in_array($res->json('error'), ['invalid_grant', 'unauthorized_client'], true)) {
                self::markReconnect($account);
            }
            throw new RuntimeException('Could not refresh Google access: '.($res->json('error_description') ?: $res->json('error') ?: 'HTTP '.$res->status()));
        }
        $account->forceFill([
            'oauth_access_token' => $res->json('access_token'),
            'oauth_expires_at' => now()->addSeconds((int) $res->json('expires_in', 3600)),
            'oauth_status' => 'connected',
        ])->save();

        return $account->oauth_access_token;
    }

    public static function revoke(MailAccount $account): void
    {
        try {
            Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', ['token' => $account->oauth_refresh_token ?: $account->oauth_access_token]);
        } catch (\Throwable $e) {
            // best effort; the account row is deleted anyway
        }
    }

    private static function markReconnect(MailAccount $account): void
    {
        $account->forceFill(['oauth_status' => 'reconnect', 'oauth_access_token' => null])->save();
        throw new RuntimeException('Google access for '.$account->from_email.' was removed or expired. Open Settings → Email Accounts and press Reconnect.');
    }
}
