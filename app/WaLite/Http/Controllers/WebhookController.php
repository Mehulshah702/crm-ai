<?php

namespace App\WaLite\Http\Controllers;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\MessageIngestor;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Receives signed events from the Node.js gateway. */
class WebhookController extends Controller
{
    public function __invoke(Request $request, MessageIngestor $ingestor)
    {
        $secret = (string) config('walite.webhook_secret');
        abort_if($secret === '', 503, 'WALITE_WEBHOOK_SECRET is not configured.');

        $raw = $request->getContent();
        $signature = (string) $request->header('X-WaLite-Signature');
        if ($signature === '' || ! hash_equals(hash_hmac('sha256', $raw, $secret), $signature)) {
            abort(401, 'Bad signature');
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload) || empty($payload['event']) || empty($payload['session'])) {
            abort(422, 'Bad payload');
        }

        $account = WaLiteAccount::where('session_key', $payload['session'])->first();
        if (! $account) {
            return response()->json(['ok' => true, 'ignored' => 'unknown session']);
        }

        $ingestor->handle($account, (string) $payload['event'], (array) ($payload['data'] ?? []));

        return response()->json(['ok' => true]);
    }
}
