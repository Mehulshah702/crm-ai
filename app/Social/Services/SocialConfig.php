<?php

namespace App\Social\Services;

use App\SetuPro\Services\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Connector settings for Meta (Instagram, Messenger, Lead Ads), LinkedIn and Google (Gmail sign-in),
 * entered on the Integrations screen instead of .env — like the WhatsApp Lite connector, nothing to edit on the server.
 * Saved per company in setu_settings (secrets encrypted); .env values stay as a fallback.
 */
class SocialConfig
{
    /** setting key => config key */
    public const MAP = [
        'meta.app_id' => 'social.meta.app_id',
        'meta.app_secret.key' => 'social.meta.app_secret',
        'meta.verify_token' => 'social.meta.verify_token',
        'linkedin.client_id' => 'social.linkedin.client_id',
        'linkedin.client_secret.key' => 'social.linkedin.client_secret',
        'google.client_id' => 'services.google.client_id',
        'google.client_secret.key' => 'services.google.client_secret',
    ];

    public const PROVIDERS = [
        'meta' => ['meta.app_id', 'meta.app_secret.key', 'meta.verify_token'],
        'linkedin' => ['linkedin.client_id', 'linkedin.client_secret.key'],
        'google' => ['google.client_id', 'google.client_secret.key'],
    ];

    private static ?int $applied = null;

    /** The company whose connector settings apply when no one is logged in (webhooks, scheduler): the one that saved them. */
    public static function defaultAdminId(): ?int
    {
        try {
            $id = DB::table('setu_settings')->whereIn('key', array_keys(self::MAP))->whereNotNull('value')->orderBy('id')->value('admin_id');
        } catch (\Throwable $e) {
            return null;
        }

        return $id ? (int) $id : null;
    }

    /** Put the company's saved values into config (call before using Meta / LinkedIn / Google). */
    public static function apply(?int $adminId = null): void
    {
        $adminId = $adminId ?: (auth()->check() ? (int) (auth()->user()->admin_id ?? auth()->id()) : self::defaultAdminId());
        if (! $adminId || self::$applied === $adminId) {
            return;
        }
        $set = [];
        foreach (self::MAP as $k => $cfg) {
            $v = Settings::get($adminId, $k);
            if ($v !== null && $v !== '') {
                $set[$cfg] = $v;
            }
        }
        if ($set) {
            config($set);
        }
        if (isset($set['services.google.client_id']) && \Illuminate\Support\Facades\Route::has('leadmail.google.callback')) {
            config(['services.google.redirect' => route('leadmail.google.callback')]);
        }
        self::$applied = $adminId;
    }

    /** What the screen shows: values (secrets only as "saved"), where each came from. */
    public static function state(int $adminId): array
    {
        $out = [];
        foreach (self::PROVIDERS as $p => $keys) {
            foreach ($keys as $k) {
                $saved = Settings::get($adminId, $k);
                $env = config(self::MAP[$k]);
                $secret = str_ends_with($k, '.key');
                $out[$p][$k] = [
                    'value' => $secret ? null : ($saved ?: null),
                    'set' => (string) ($saved ?: $env) !== '',
                    'from' => $saved ? 'screen' : ((string) $env !== '' ? 'env' : null),
                ];
            }
        }

        return $out;
    }

    public static function save(int $adminId, string $provider, array $in, int $by): void
    {
        $vals = [];
        foreach (self::PROVIDERS[$provider] ?? [] as $k) {
            $field = str_replace(['.key', '.'], ['', '_'], $k);   // meta_app_secret, meta_app_id …
            if (! array_key_exists($field, $in)) {
                continue;
            }
            $v = trim((string) $in[$field]);
            if (str_ends_with($k, '.key') && $v === '') {
                continue;   // empty secret field = keep the saved one
            }
            $vals[$k] = $v;
        }
        if ($provider === 'meta' && empty($vals['meta.verify_token']) && ! Settings::get($adminId, 'meta.verify_token')) {
            $vals['meta.verify_token'] = Str::random(32);
        }
        Settings::put($adminId, $vals, $by);
        self::$applied = null;
        self::apply($adminId);
    }

    /** Ask the provider whether the app id and secret are right. [ok, message] */
    public static function test(string $provider): array
    {
        try {
            if ($provider === 'meta') {
                $id = (string) config('social.meta.app_id');
                $secret = (string) config('social.meta.app_secret');
                if ($id === '' || $secret === '') {
                    return [false, 'Enter the App ID and App secret first.'];
                }
                $r = Http::timeout(15)->get('https://graph.facebook.com/oauth/access_token', ['client_id' => $id, 'client_secret' => $secret, 'grant_type' => 'client_credentials']);

                return $r->successful() && $r->json('access_token')
                    ? [true, 'Meta accepted the App ID and secret. Now click "Connect with Facebook".']
                    : [false, 'Meta says: '.($r->json('error.message') ?: 'App ID or secret is wrong.')];
            }
            if ($provider === 'linkedin') {
                $id = (string) config('social.linkedin.client_id');
                $secret = (string) config('social.linkedin.client_secret');
                if ($id === '' || $secret === '') {
                    return [false, 'Enter the Client ID and Client secret first.'];
                }
                // a client-credentials request: LinkedIn answers "invalid_client" only when the pair is wrong
                $r = Http::asForm()->timeout(15)->post('https://www.linkedin.com/oauth/v2/accessToken', ['grant_type' => 'client_credentials', 'client_id' => $id, 'client_secret' => $secret]);
                $err = (string) $r->json('error');

                return str_starts_with($err, 'invalid_client')
                    ? [false, 'LinkedIn says the Client ID or secret is wrong.']
                    : [true, 'LinkedIn knows this app. Now click "Connect LinkedIn".'];
            }
            if ($provider === 'google') {
                $id = (string) config('services.google.client_id');
                $secret = (string) config('services.google.client_secret');
                if ($id === '' || $secret === '') {
                    return [false, 'Enter the Client ID and Client secret first.'];
                }
                $r = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', ['grant_type' => 'authorization_code', 'code' => 'test', 'client_id' => $id, 'client_secret' => $secret, 'redirect_uri' => route('leadmail.google.callback')]);
                $err = (string) $r->json('error');

                return in_array($err, ['invalid_client', 'unauthorized_client'], true)
                    ? [false, 'Google says the Client ID or secret is wrong.']
                    : [true, 'Google knows this app. Now connect a Gmail account in Email accounts.'];
            }
        } catch (\Throwable $e) {
            return [false, 'Could not reach '.ucfirst($provider).': '.$e->getMessage()];
        }

        return [false, 'Unknown connector.'];
    }
}
