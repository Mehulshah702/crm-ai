<?php

namespace App\Services\Webhooks;

use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Makes one HTTP attempt for one delivery and records the outcome.
 * Used by the queue job, the retry command and the "Send test" / "Resend"
 * buttons, so all of them behave the same.
 */
class WebhookSender
{
    public function __construct(private WebhookUrlGuard $guard) {}

    /**
     * Claim the delivery (so two workers never send it twice) and send it.
     * Returns null when it was already sent / being sent by someone else.
     */
    public function claimAndSend(int $deliveryId): ?WebhookDelivery
    {
        $claimed = WebhookDelivery::whereKey($deliveryId)
            ->whereIn('status', [WebhookDelivery::PENDING, WebhookDelivery::RETRYING])
            ->increment('attempts', 1, [
                'status' => WebhookDelivery::SENDING,
                'last_attempt_at' => now(),
            ]);

        if (! $claimed) {
            return null;
        }

        $delivery = WebhookDelivery::with('endpoint')->find($deliveryId);

        return $delivery ? $this->send($delivery) : null;
    }

    private function send(WebhookDelivery $delivery): WebhookDelivery
    {
        $endpoint = $delivery->endpoint;

        if (! $endpoint || $endpoint->trashed()) {
            return $this->giveUp($delivery, null, 'The endpoint was deleted.');
        }

        if (! $endpoint->is_active && $delivery->event !== 'webhook.test') {
            return $this->giveUp($delivery, null, 'The endpoint is switched off.');
        }

        try {
            $this->guard->assertSafe($endpoint->url);
        } catch (InvalidArgumentException $e) {
            return $this->giveUp($delivery, $endpoint, $e->getMessage());
        }

        $this->refreshCreatedPayload($delivery);

        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) now()->timestamp;

        // Signature = HMAC-SHA256 of "<timestamp>.<raw body>" with the
        // endpoint secret. The timestamp inside it stops replays.
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $endpoint->secret);

        $started = hrtime(true);

        try {
            // The live lane waits less for a slow receiver (WebhookLanes::timeout).
            $timeout = WebhookLanes::timeout(WebhookLanes::laneFor($delivery->event, $delivery->bulk_batch_id ?? null));
            $response = Http::timeout($timeout)
                ->connectTimeout(min((int) config('webhooks.connect_timeout', 5), $timeout))
                ->withoutRedirecting()
                // hints for the Transaction logs page (ignored by Guzzle, and by everything when logging is off)
                ->withOptions(['setu_log' => [
                    'integration' => 'customer-webhook', 'company_id' => $delivery->admin_id, 'ref_type' => 'webhook_deliveries',
                    'ref_id' => $delivery->id, 'attempt' => $delivery->attempts, 'summary' => 'Webhook v1 '.$delivery->event.' → '.parse_url((string) $endpoint->url, PHP_URL_HOST),
                ]])
                ->withHeaders([
                    'User-Agent' => config('webhooks.user_agent'),
                    'X-Setu-Event' => $delivery->event,
                    'X-Setu-Event-Id' => $delivery->event_id,
                    'X-Setu-Delivery' => $delivery->delivery_id,
                    'X-Setu-Timestamp' => $timestamp,
                    'X-Setu-Signature' => 'sha256='.$signature,
                    'X-Setu-Attempt' => (string) $delivery->attempts,
                ])
                ->withBody($body, 'application/json')
                ->post($endpoint->url);
        } catch (\Throwable $e) {
            return $this->attemptFailed($delivery, $endpoint, null, null, 'Could not connect: '.$e->getMessage(), $this->ms($started));
        }

        $ms = $this->ms($started);
        $responseBody = Str::limit((string) $response->body(), 2000);

        if ($response->successful()) {
            $delivery->update([
                'status' => WebhookDelivery::SUCCESS,
                'delivered_at' => now(),
                'next_attempt_at' => null,
                'response_status' => $response->status(),
                'response_body' => $responseBody,
                'error' => null,
                'duration_ms' => $ms,
            ]);
            $endpoint->recordSuccess();

            return $delivery;
        }

        return $this->attemptFailed(
            $delivery,
            $endpoint,
            $response->status(),
            $responseBody,
            "The URL answered HTTP {$response->status()}.",
            $ms
        );
    }

    private function attemptFailed(
        WebhookDelivery $delivery,
        WebhookEndpoint $endpoint,
        ?int $status,
        ?string $responseBody,
        string $error,
        int $ms
    ): WebhookDelivery {
        // Seconds before each retry: live deliveries get two quick ones (15 s, 60 s), then the normal ladder.
        $lane = WebhookLanes::laneFor($delivery->event, $delivery->bulk_batch_id ?? null);
        $schedule = WebhookLanes::retrySeconds($lane, array_map(fn ($m) => (int) $m * 60, (array) config('webhooks.retry_minutes', [1, 5, 15, 60, 360, 1440])));

        // 4xx means the receiver rejected the request itself (wrong URL,
        // bad signature check...). Retrying will not help, except for
        // "timeout", "too early" and "too many requests".
        $permanent = $status !== null && $status >= 400 && $status < 500 && ! in_array($status, [408, 425, 429], true);
        $final = $permanent || $delivery->attempts > count($schedule) || $delivery->event === 'webhook.test';

        $delivery->update([
            'status' => $final ? WebhookDelivery::FAILED : WebhookDelivery::RETRYING,
            'next_attempt_at' => $final ? null : now()->addSeconds($schedule[$delivery->attempts - 1]),
            'response_status' => $status,
            'response_body' => $responseBody,
            'error' => Str::limit($error, 1000),
            'duration_ms' => $ms,
        ]);

        if ($final && $delivery->event !== 'webhook.test') {
            $endpoint->recordFailure($error);
        }

        // A live retry is due in seconds: queue it now with that delay instead of waiting for webhooks:work's next
        // minute. (Both may queue it; claimAndSend lets only one of them send.)
        if (! $final && $lane === WebhookLanes::LIVE && $delivery->event !== 'webhook.test') {
            try {
                \App\Jobs\SendWebhookJob::dispatch($delivery->id)->onQueue(WebhookLanes::queue($lane))->delay($delivery->next_attempt_at);
            } catch (\Throwable $e) {
                // webhooks:work queues it at its next run.
            }
        }

        return $delivery;
    }

    private function giveUp(WebhookDelivery $delivery, ?WebhookEndpoint $endpoint, string $error): WebhookDelivery
    {
        $delivery->update([
            'status' => WebhookDelivery::FAILED,
            'next_attempt_at' => null,
            'error' => $error,
        ]);

        return $delivery;
    }

    /**
     * A *.created event is sent with the record as it is on the first
     * attempt, a few seconds after creation, so the phones, emails and
     * tags saved just after the lead/contact row are included. Retries
     * then send exactly the same body.
     */
    private function refreshCreatedPayload(WebhookDelivery $delivery): void
    {
        if (! $delivery->refresh_on_send || $delivery->attempts !== 1 || ! $delivery->subject_type) {
            return;
        }

        try {
            $subject = $delivery->subject; // null if deleted since
            if ($subject) {
                $payload = $delivery->payload;
                $payload['data'] = array_merge($payload['data'] ?? [], WebhookPayload::forSubject($subject));
                $delivery->update(['payload' => $payload]);
            }
        } catch (\Throwable) {
            // keep the snapshot taken at event time
        }
    }

    private function ms(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
