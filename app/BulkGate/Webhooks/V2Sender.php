<?php

namespace App\BulkGate\Webhooks;

use App\BulkGate\Changes\ChangeEvent;
use App\BulkGate\Webhooks\Models\V2Item;
use App\BulkGate\Webhooks\Models\V2Send;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\WebhookUrlGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Sends one v2 POST (a single event or a batch) and records the outcome.
 *
 *  - Claimed atomically, so a send never goes out twice at the same time.
 *  - The body is built on the first attempt and stored: a retry sends the same bytes with
 *    the same X-Setu-Event-Id / X-Setu-Batch-Id, so receivers can ignore duplicates.
 *  - 2xx = done, never retried. 4xx (except 408, 425, 429) = failed at once.
 *    Anything else is retried after 30 s, 2 min, 10 min, 30 min, 2 h, 6 h, then failed.
 *  - A failed send counts as one failure toward the endpoint's auto switch-off (same rule as v1).
 */
class V2Sender
{
    public function __construct(private WebhookUrlGuard $guard) {}

    public function claimAndSend(int $sendId): ?V2Send
    {
        $claimed = V2Send::query()->whereKey($sendId)->whereIn('status', [V2Send::PENDING, V2Send::RETRYING])
            ->update(['status' => V2Send::SENDING, 'attempts' => DB::raw('attempts + 1'), 'last_attempt_at' => now(), 'updated_at' => now()]);
        if (! $claimed) {
            return null;
        }
        $send = V2Send::findOrFail($sendId);
        $endpoint = WebhookEndpoint::withTrashed()->find($send->endpoint_id);

        if (! $endpoint || $endpoint->trashed() || ! $endpoint->is_active || ! $endpoint->isV2()) {
            return $this->finish($send, null, false, null, null, 'The endpoint was deleted, switched off or moved back to v1.', null);
        }
        try {
            $this->guard->assertSafe($endpoint->url);
        } catch (InvalidArgumentException $e) {
            return $this->finish($send, $endpoint, false, null, null, $e->getMessage(), null);
        }

        if ($send->body === null) {
            $send->body = $this->body($send);
            $send->save();
        }
        $timestamp = (string) now()->timestamp;
        $headers = ['User-Agent' => config('webhooks.user_agent'), 'X-Setu-Timestamp' => $timestamp,
            'X-Setu-Attempt' => (string) $send->attempts, 'X-Setu-Delivery' => $send->uuid]
            + self::signatureHeaders((string) $endpoint->signature_scheme, (string) $endpoint->secret, $timestamp, $send->body)
            + ($send->kind === 'batch'
                ? ['X-Setu-Event' => 'batch', 'X-Setu-Batch-Id' => $send->uuid]
                : ['X-Setu-Event' => (string) $send->event, 'X-Setu-Event-Id' => $send->uuid]);

        $started = hrtime(true);
        try {
            $timeout = \App\Services\Webhooks\WebhookLanes::timeout(V2Pump::laneForSend((int) $send->id));
            $response = Http::timeout($timeout)
                ->connectTimeout(min((int) config('webhooks.connect_timeout', 5), $timeout))
                ->withoutRedirecting()
                // hints for the Transaction logs page (ignored by Guzzle, and by everything when logging is off)
                ->withOptions(['setu_log' => [
                    'integration' => 'customer-webhook', 'company_id' => $send->company_id, 'ref_type' => 'webhook_v2_sends',
                    'ref_id' => $send->id, 'attempt' => $send->attempts,
                    'summary' => 'Webhook v2 '.($send->kind === 'batch' ? 'batch of '.$send->item_count : (string) $send->event).' → '.parse_url((string) $endpoint->url, PHP_URL_HOST),
                ]])
                ->withHeaders($headers)
                ->withBody($send->body, 'application/json')
                ->post($endpoint->url);
        } catch (\Throwable $e) {
            return $this->finish($send, $endpoint, false, true, null, 'Could not connect: '.$e->getMessage(), $this->ms($started));
        }

        $ms = $this->ms($started);
        if ($response->successful()) {
            return $this->finish($send, $endpoint, true, null, $response, null, $ms);
        }
        $status = $response->status();
        $retryable = ! ($status >= 400 && $status < 500 && ! in_array($status, [408, 425, 429], true));

        return $this->finish($send, $endpoint, false, $retryable, $response, "The URL answered HTTP {$status}.", $ms);
    }

    /**
     * v2: X-Setu-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, t + "." + raw body)>, plus the same
     * HMAC in the v1 form as X-Setu-Signature-Legacy (for receivers still checking "sha256=").
     * legacy: X-Setu-Signature: sha256=<same HMAC>, exactly as v1 webhooks.
     */
    public static function signatureHeaders(string $scheme, string $secret, string $timestamp, string $body): array
    {
        $hmac = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        return $scheme === 'v2'
            ? ['X-Setu-Signature' => "t={$timestamp},v1={$hmac}", 'X-Setu-Signature-Legacy' => 'sha256='.$hmac]
            : ['X-Setu-Signature' => 'sha256='.$hmac];
    }

    /** One v2 envelope (single) or {batch_id, account, events[]} (batch). */
    private function body(V2Send $send): string
    {
        $ids = V2Item::query()->where('send_id', $send->id)->orderBy('id')->pluck('change_event_id');
        $events = ChangeEvent::query()->whereIn('id', $ids)->orderBy('id')->get()->map(fn (ChangeEvent $e) => $e->envelope())->values()->all();

        $payload = $send->kind === 'batch'
            ? ['batch_id' => $send->uuid, 'account' => ChangeEvent::account((int) $send->company_id), 'events' => $events]
            : ($events[0] ?? ['id' => $send->uuid, 'event' => $send->event, 'data' => null]);

        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function finish(V2Send $send, ?WebhookEndpoint $endpoint, bool $ok, ?bool $retryable, $response, ?string $error, ?int $ms): V2Send
    {
        // Live sends: two quick retries (15 s, 60 s) before the normal ladder.
        $schedule = \App\Services\Webhooks\WebhookLanes::retrySeconds(V2Pump::laneForSend((int) $send->id),
            (array) config('bulkgate.webhooks_v2.retry_seconds', [30, 120, 600, 1800, 7200, 21600]));
        $retry = ! $ok && $retryable && $send->attempts <= count($schedule);

        $send->fill([
            'status' => $ok ? V2Send::SUCCESS : ($retry ? V2Send::RETRYING : V2Send::FAILED),
            'next_attempt_at' => $retry ? now()->addSeconds((int) $schedule[$send->attempts - 1]) : null,
            'delivered_at' => $ok ? now() : $send->delivered_at,
            'response_status' => $response?->status(),
            'response_body' => $response ? Str::limit((string) $response->body(), 2000) : null,
            'error' => $error ? Str::limit($error, 1000) : null,
            'duration_ms' => $ms,
        ])->save();

        if ($ok || ! $retry) {
            // Items of a retrying send stay in flight: later events of the same lead wait for them.
            V2Item::query()->where('send_id', $send->id)->update(['status' => $ok ? V2Item::DONE : V2Item::FAILED, 'updated_at' => now()]);
            if ($ok) {
                $endpoint?->recordSuccess();
            } elseif ($endpoint) {
                $endpoint->recordFailure((string) $error);
            }
        }

        return $send;
    }

    private function ms(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
