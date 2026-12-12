<?php

namespace App\WaLite\Http\Controllers;

use App\Services\Webhooks\WaLiteWebhooks;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\IngestRetryException;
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
        $signatureOk = $signature !== '' && hash_equals(hash_hmac('sha256', $raw, $secret), $signature);
        \App\TransactionLog\TxLog::signature($signatureOk);   // shown on the Transaction logs page
        if (! $signatureOk) {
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

        // Gateway-wide memory level change (not about one number): walite.gateway.memory to every company.
        if ($payload['event'] === 'gateway_memory') {
            WaLiteWebhooks::gatewayMemory((array) ($payload['data'] ?? []));

            return response()->json(['ok' => true]);
        }

        $account = WaLiteAccount::where('session_key', $payload['session'])->first();
        if (! $account) {
            Log::warning('[WaLite] webhook for unknown session "'.$payload['session'].'" ignored. If this CRM shares a gateway with another CRM, give it its own gateway (own port, own data folder).');

            return response()->json(['ok' => true, 'ignored' => 'unknown session']);
        }

        \App\TransactionLog\TxLog::company((int) $account->admin_id);

        try {
            $ingestor->handle($account, (string) $payload['event'], (array) ($payload['data'] ?? []));
        } catch (IngestRetryException $e) {
            // Not stored yet (deadlock, busy customer lock...). Answering 200 here would make the gateway
            // forget the event for good; 503 makes it send the same event again (stored messages are skipped).
            Log::warning('[WaLite] webhook "'.$payload['event'].'" for session "'.$payload['session'].'" answered 503 so the gateway retries: '.$e->getMessage());

            return response()->json(['ok' => false, 'retry' => true], 503);
        }

        return response()->json(['ok' => true]);
    }
}
