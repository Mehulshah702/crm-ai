<?php

namespace App\Social\Http;

use App\Social\Models\SocialAccount;
use App\Social\Services\IndiaMart;
use App\Social\Services\Meta;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Meta webhooks (Pages, Instagram, Lead Ads). No session/CSRF: verified by the app-secret signature. */
class WebhookController extends Controller
{
    public function verify(Request $request)
    {
        \App\Social\Services\SocialConfig::apply();
        $token = (string) config('social.meta.verify_token');
        if ($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request)
    {
        \App\Social\Services\SocialConfig::apply();
        $raw = $request->getContent();
        $sig = (string) $request->header('X-Hub-Signature-256');
        $secret = (string) config('social.meta.app_secret');
        $signatureOk = $secret !== '' && hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $sig);
        \App\TransactionLog\TxLog::signature($signatureOk);   // shown on the Transaction logs page
        if (! $signatureOk) {
            return response('Bad signature', 403);
        }
        Meta::handle((array) json_decode($raw, true));

        return response('EVENT_RECEIVED', 200);
    }

    /** IndiaMART Push API. The secret token in the URL identifies the channel (IndiaMART does not sign requests). */
    public function indiamart(Request $request, string $token)
    {
        $account = strlen($token) >= 32 ? SocialAccount::where('provider', 'indiamart')->get()
            ->first(fn ($a) => is_string($a->setting('push_token')) && hash_equals($a->setting('push_token'), $token)) : null;
        if (! $account) {
            return response()->json(['CODE' => 404, 'STATUS' => 'FAILURE', 'MESSAGE' => 'Unknown push URL'], 404);
        }
        \App\TransactionLog\TxLog::company($account->admin_id ? (int) $account->admin_id : null);   // shown on the Transaction logs page
        if ($request->isMethod('get')) {      // IndiaMART checks the URL before switching push on
            return response()->json(['CODE' => 200, 'STATUS' => 'SUCCESS']);
        }
        $body = (array) json_decode($request->getContent(), true) ?: $request->all();
        try {
            IndiaMart::push($account, $body);
        } catch (\Throwable $e) {
            report($e);
            $account->forceFill(['last_error' => 'IndiaMART push: '.$e->getMessage()])->save();

            return response()->json(['CODE' => 500, 'STATUS' => 'FAILURE'], 500);   // IndiaMART retries
        }

        return response()->json(['CODE' => 200, 'STATUS' => 'SUCCESS']);
    }
}
