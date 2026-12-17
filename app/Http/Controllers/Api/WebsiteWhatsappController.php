<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WebsiteEventLog;
use App\Models\WebsiteIntegration;
use App\Services\WebsiteEventPump;
use App\Services\WebsiteWhatsappDelivery;
use App\TransactionLog\TxLog;
use App\WaLite\Models\WaLiteAccount;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * A connected website asks SetuCRM to send one WhatsApp message through the
 * company's WhatsApp Lite number.
 *
 *   POST /api/v1/website-events/{token}/whatsapp     (header X-Webhook-Secret)
 *   GET  /api/v1/website-events/{token}/whatsapp     (check the wiring, list the numbers)
 *
 * Same token + secret as the website's event webhook, so there is nothing new to
 * hand out. Unlike an event, this one is answered AFTER the send: the website is
 * a background job that wants to know whether the customer was reached so it can
 * retry or give up, and a "202 queued" would hide a phone that is switched off.
 *
 * The tenant always comes from the integration row, never from the payload.
 */
class WebsiteWhatsappController extends Controller
{
    /** Verify URL + secret and list the WhatsApp Lite numbers a message can go out from. Writes nothing. */
    public function ping(Request $request, string $token): JsonResponse
    {
        [$integration, $error] = $this->authenticate($request, $token);

        if ($error) {
            return $error;
        }

        $numbers = WaLiteAccount::where('admin_id', $integration->admin_id)
            ->orderBy('id')
            ->get()
            ->map(fn (WaLiteAccount $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'phone' => $a->phone,
                'status' => $a->status,
                'ready' => $a->is_active && $a->isConnected(),
            ])
            ->values();

        $ready = $numbers->where('ready', true)->count();

        return response()->json([
            'success' => true,
            'connected' => true,
            'website' => $integration->name,
            'whatsapp_lite' => ['ready' => $ready > 0, 'numbers' => $numbers],
            'message' => match (true) {
                $numbers->isEmpty() => 'Connection verified, but no WhatsApp Lite number is linked in SetuCRM yet.',
                $ready === 0 => 'Connection verified, but none of the WhatsApp Lite numbers is connected right now.',
                default => 'Connection verified. '.$ready.' WhatsApp Lite number(s) ready.',
            },
        ]);
    }

    public function send(Request $request, string $token): JsonResponse
    {
        [$integration, $error] = $this->authenticate($request, $token);

        if ($error) {
            return $error;
        }

        TxLog::company($integration->admin_id ? (int) $integration->admin_id : null);

        if (! $integration->is_active) {
            return $this->fail(403, 'integration_disabled', 'This website is switched off in SetuCRM.');
        }

        $validator = Validator::make($request->all(), [
            'event' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/'],
            'event_id' => ['required', 'string', 'max:150'],
            'customer_id' => ['nullable', 'max:100'],
            'phone' => ['required', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:150'],
            'text' => ['required', 'string', 'max:4096'],
            'account_id' => ['nullable', 'integer', 'min:1'],
            'data' => ['nullable', 'array'],
            // One plain line for the lead's Timeline: what this message was about ("Order delivered Wed, Dec 16 · ...").
            'timeline' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return $this->fail(422, 'invalid', $validator->errors()->first());
        }

        $phone = preg_replace('/\D/', '', (string) $request->input('phone'));
        $text = trim((string) $request->input('text'));

        if (strlen($phone) < 8) {
            return $this->fail(422, 'invalid', 'The phone number needs its country code, e.g. 16475551234.');
        }

        if ($text === '') {
            return $this->fail(422, 'invalid', 'The "text" to send is empty.');
        }

        $eventId = trim((string) $request->input('event_id'));
        $customerId = $this->trimmed($request->input('customer_id'));

        $payload = [
            'event' => WebsiteWhatsappDelivery::EVENT,
            'event_id' => $eventId,
            'customer_id' => $customerId,
            // What the website calls this occurrence (order.delivered, wallet.low…).
            'about' => (string) $request->input('event'),
            'data' => array_filter(['phone' => $phone, 'name' => $this->trimmed($request->input('name'))]) + (array) $request->input('data', []),
            'timeline' => $this->trimmed($request->input('timeline')),
            'whatsapp' => array_filter([
                'text' => $text,
                'account_id' => $request->input('account_id'),
            ], fn ($v) => $v !== null && $v !== ''),
            '_requested_at' => now()->toIso8601String(),
        ];

        $fingerprint = WebsiteEventLog::fingerprint(WebsiteWhatsappDelivery::EVENT, $customerId, ['phone' => $phone]);

        try {
            $log = WebsiteEventLog::create([
                'website_integration_id' => $integration->id,
                'admin_id' => $integration->admin_id,
                'event' => WebsiteWhatsappDelivery::EVENT,
                'event_id' => $eventId,
                'customer_id' => $customerId,
                'payload' => $payload,
                'payload_hash' => $fingerprint,
                'status' => 'queued',
            ]);
        } catch (QueryException $e) {
            $log = WebsiteEventLog::where('website_integration_id', $integration->id)
                ->where('event_id', $eventId)
                ->where('payload_hash', $fingerprint)
                ->first();

            if (! $log) {
                throw $e;   // not a duplicate: a real database problem
            }

            // The same message asked for again. Sent already: say so and do nothing.
            if ($log->status === 'processed') {
                return $this->answer($log, 'duplicate');
            }

            // Being sent right now by another request.
            if ($log->status === 'processing' && $log->claimed_at && $log->claimed_at->gt(now()->subMinutes(2))) {
                return $this->fail(503, 'in_progress', 'This message is already being sent.', 30);
            }

            // Failed, waiting or turned down earlier, and the website asks again (its
            // retry, or after somebody fixed the cause): a fresh attempt. Keep the
            // sent-marker so a message that did go out is never sent twice.
            $sent = $log->payload['_sent'] ?? null;

            $log->forceFill([
                'payload' => $payload + ($sent ? ['_sent' => $sent] : []),
                'status' => 'queued',
                'attempts' => 0,
                'claimed_at' => null,
                'outcome' => null,
            ])->save();
        }

        // Send now, in this request. Nothing needs a queue worker.
        try {
            (new WebsiteEventPump)->pump($log->id);
        } catch (\Throwable $e) {
            report($e);
        }

        return $this->answer($log->refresh());
    }

    // ------------------------------------------------------------------ helpers

    /** Turn where the log row ended up into the answer the website's retry logic reads. */
    private function answer(WebsiteEventLog $log, ?string $status = null): JsonResponse
    {
        if ($log->status === 'processed') {
            return response()->json(array_filter([
                'success' => true,
                'status' => $status ?? 'sent',
                'event_id' => $log->event_id,
                'message_id' => $log->payload['_sent']['message_id'] ?? null,
                'lead_id' => $log->lead_id,
                'message' => $log->outcome,
            ], fn ($v) => $v !== null));
        }

        // Turned down on purpose: asking again unchanged will not help.
        if ($log->status === 'ignored') {
            return $this->fail(422, 'not_sent', (string) $log->outcome);
        }

        // Anything else is "not yet": the number is offline, the gateway is down, another process holds it.
        return $this->fail(503, 'try_again', (string) ($log->outcome ?: 'The message could not be sent yet.'), 60);
    }

    /**
     * @return array{0: ?WebsiteIntegration, 1: ?JsonResponse}
     */
    private function authenticate(Request $request, string $token): array
    {
        $integration = WebsiteIntegration::where('webhook_token', $token)->first();

        if (! $integration) {
            return [null, $this->fail(404, 'unknown_token', 'No website matches this URL. Copy the webhook URL again from SetuCRM.')];
        }

        $supplied = (string) $request->header('X-Webhook-Secret', '');

        if ($supplied === '' || ! hash_equals($integration->webhook_secret, $supplied)) {
            return [null, $this->fail(401, 'bad_secret', 'Send your secret in the X-Webhook-Secret header.')];
        }

        return [$integration, null];
    }

    private function trimmed(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function fail(int $code, string $error, string $message, ?int $retryAfter = null): JsonResponse
    {
        $response = response()->json(['success' => false, 'error' => $error, 'message' => $message], $code);

        return $retryAfter ? $response->header('Retry-After', (string) $retryAfter) : $response;
    }
}
