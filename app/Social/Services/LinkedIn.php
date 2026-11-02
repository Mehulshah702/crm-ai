<?php

namespace App\Social\Services;

use App\Social\Models\SocialAccount;
use App\Social\Models\SocialLeadEvent;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * LinkedIn Lead Gen Forms through the Lead Sync API (needs LinkedIn's approval for the app).
 * Connect: LinkedIn sign-in → the ad accounts the person can manage → one channel per ad account.
 * New form responses are fetched every few minutes (walite-style scheduler: social:poll).
 */
class LinkedIn
{
    public static function configured(): bool
    {
        return (string) config('social.linkedin.client_id') !== '' && (string) config('social.linkedin.client_secret') !== '';
    }

    public static function loginUrl(string $redirect, string $state): string
    {
        return 'https://www.linkedin.com/oauth/v2/authorization?'.http_build_query([
            'response_type' => 'code', 'client_id' => config('social.linkedin.client_id'), 'redirect_uri' => $redirect,
            'state' => $state, 'scope' => implode(' ', config('social.linkedin.scopes', [])),
        ]);
    }

    public static function token(string $code, string $redirect): array
    {
        $r = Http::asForm()->timeout(20)->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect,
            'client_id' => config('social.linkedin.client_id'), 'client_secret' => config('social.linkedin.client_secret'),
        ]);
        if (! $r->successful()) {
            throw new RuntimeException('LinkedIn: '.($r->json('error_description') ?: 'HTTP '.$r->status()));
        }

        return (array) $r->json();
    }

    public static function refresh(SocialAccount $a): void
    {
        if (! $a->refresh_token) {
            throw new RuntimeException('LinkedIn access expired. Reconnect this channel.');
        }
        $r = Http::asForm()->timeout(20)->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'refresh_token', 'refresh_token' => $a->refresh_token,
            'client_id' => config('social.linkedin.client_id'), 'client_secret' => config('social.linkedin.client_secret'),
        ]);
        if (! $r->successful()) {
            $a->forceFill(['status' => 'reconnect'])->save();
            throw new RuntimeException('LinkedIn access expired. Reconnect this channel.');
        }
        $a->forceFill(['access_token' => $r->json('access_token'), 'token_expires_at' => now()->addSeconds((int) $r->json('expires_in', 5184000)),
            'refresh_token' => $r->json('refresh_token') ?: $a->refresh_token])->save();
    }

    public static function adAccounts(string $token): array
    {
        $users = self::get($token, 'adAccountUsers', ['q' => 'authenticatedUser']);
        $out = [];
        foreach ((array) ($users['elements'] ?? []) as $u) {
            $urn = (string) ($u['account'] ?? '');
            $id = substr($urn, strrpos($urn, ':') + 1);
            try {
                $acc = self::get($token, 'adAccounts/'.$id, []);
                $out[] = ['id' => $id, 'name' => $acc['name'] ?? ('Ad account '.$id), 'role' => $u['role'] ?? null];
            } catch (\Throwable $e) {
                $out[] = ['id' => $id, 'name' => 'Ad account '.$id, 'role' => $u['role'] ?? null];
            }
        }

        return $out;
    }

    /** Fetch form responses submitted since the last poll. */
    public static function poll(SocialAccount $a): int
    {
        if ($a->token_expires_at && $a->token_expires_at->lt(now()->addDay())) {
            self::refresh($a);
        }
        $since = ($a->last_sync_at ?: now()->subDays(2))->getTimestampMs();
        $owner = '(sponsoredAccount:urn%3Ali%3AsponsoredAccount%3A'.$a->external_id.')';
        $res = self::get($a->access_token, 'leadFormResponses?q=owner&owner='.$owner.'&leadType=(leadType:SPONSORED)'
            .'&submittedAtTimeRange=(start:'.$since.',end:'.now()->getTimestampMs().')&limitedToTestLeads=false&count=100', [], true);
        $forms = [];
        $n = 0;
        foreach ((array) ($res['elements'] ?? []) as $resp) {
            $id = (string) ($resp['id'] ?? '');
            if ($id === '' || SocialLeadEvent::where('provider', 'linkedin')->where('external_id', $id)->exists()) {
                continue;
            }
            $formUrn = (string) ($resp['leadFormId'] ?? $resp['form'] ?? '');
            $formId = substr($formUrn, strrpos($formUrn, ':') + 1);
            $forms[$formId] ??= self::form($a->access_token, $formId);
            $answers = [];
            foreach ((array) ($resp['formResponse']['answers'] ?? []) as $ans) {
                $q = $forms[$formId]['questions'][(string) ($ans['questionId'] ?? '')] ?? ('Question '.($ans['questionId'] ?? ''));
                $answers[$q] = $ans['answerDetails']['textQuestionAnswer']['answer']
                    ?? implode(', ', (array) ($ans['answerDetails']['multipleChoiceAnswer']['options'] ?? []));
            }
            Meta::ingestFormLead($a, $id, $formId, $forms[$formId]['name'] ?? null, $answers, (bool) ($resp['testLead'] ?? false));
            $n++;
        }
        $a->forceFill(['last_sync_at' => now(), 'status' => 'connected', 'last_error' => null])->save();

        return $n;
    }

    /** Form name and questionId → field name (predefined fields such as FIRST_NAME, EMAIL, PHONE_NUMBER). */
    private static function form(string $token, string $formId): array
    {
        try {
            $f = self::get($token, 'leadForms/'.$formId, []);
            $qs = [];
            foreach ((array) ($f['content']['questions'] ?? []) as $q) {
                $qs[(string) ($q['questionId'] ?? '')] = $q['predefinedField'] ?? ($q['name'] ?? ($q['question']['localized']['en_US'] ?? 'Question'));
            }

            return ['name' => $f['name'] ?? null, 'questions' => $qs];
        } catch (\Throwable $e) {
            return ['name' => null, 'questions' => []];
        }
    }

    private static function get(string $token, string $path, array $query, bool $rawQuery = false): array
    {
        $url = 'https://api.linkedin.com/rest/'.$path;
        $r = Http::withToken($token)->withHeaders(['LinkedIn-Version' => config('social.linkedin.api_version'), 'X-Restli-Protocol-Version' => '2.0.0'])
            ->timeout(25)->get($url, $rawQuery ? null : $query);
        if (! $r->successful()) {
            throw new RuntimeException('LinkedIn: '.($r->json('message') ?: 'HTTP '.$r->status()));
        }

        return (array) $r->json();
    }
}
