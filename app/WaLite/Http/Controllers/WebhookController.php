<?php

namespace App\WaLite\Http\Controllers;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\MessageIngestor;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/** Receives signed events from the Node.js gateway. */
class WebhookController extends Controller
{
    public function __invoke(Request $request, MessageIngestor $ingestor)
    {
        $secret = (string) config('walite.webhook_secret');
        if ($secret === '') {
            Log::error('[WaLite] webhook rejected: WALITE_WEBHOOK_SECRET is empty (set it in .env, then run php artisan config:clear).');
            abort(503, 'WALITE_WEBHOOK_SECRET is not configured.');
        }

        $raw = $request->getContent();
        $signature = (string) $request->header('X-WaLite-Signature');
        if ($signature === '' || ! hash_equals(hash_hmac('sha256', $raw, $secret), $signature)) {
            Log::warning('[WaLite] webhook rejected: bad signature. WALITE_WEBHOOK_SECRET must equal WEBHOOK_SECRET in wa-gateway/.env.');
            abort(401, 'Bad signature');
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload) || empty($payload['event']) || empty($payload['session'])) {
            abort(422, 'Bad payload');
        }

        // Gateway start-up self-test: proves URL + secret are right.
        if ($payload['event'] === 'ping') {
            return response()->json(['ok' => true, 'pong' => true]);
        }

        $account = WaLiteAccount::where('session_key', $payload['session'])->first();
        if (! $account) {
            Log::warning('[WaLite] webhook for unknown session "'.$payload['session'].'" ignored. If this CRM shares a gateway with another CRM, give it its own gateway (own port, own data folder).');

            return response()->json(['ok' => true, 'ignored' => 'unknown session']);
        }

        $ingestor->handle($account, (string) $payload['event'], (array) ($payload['data'] ?? []));

        return response()->json(['ok' => true]);
    }
}
