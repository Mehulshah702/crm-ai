<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WebsiteEventLog;
use App\Models\WebsiteIntegration;
use App\Services\WebsiteEventPump;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Inbound website events. Public on purpose — websites call this directly and
 * carry no app session. The token in the URL says which website is speaking;
 * the X-Webhook-Secret header proves it really is them.
 *
 * The tenant always comes from the integration row, never from the payload, so
 * no field a website sends can steer its data into another admin's CRM.
 */
class WebsiteEventController extends Controller
{
    /**
     * Confirm the connection without sending anything real. A 200 here proves
     * the URL and the secret are both correct. It writes nothing.
     */
    public function ping(Request $request, string $token): JsonResponse
    {
        [$integration, $error] = $this->authenticate($request, $token);

        if ($error) {
            return $error;
        }

        return response()->json([
            'success'   => true,
            'connected' => true,
            'message'   => 'Connection verified. The URL and secret are both correct.',
            'website'   => $integration->name,
            'events'    => $integration->events()->with('stage')->get()
                ->map(fn ($e) => ['event' => $e->event, 'moves_lead_to' => $e->stage?->name])
                ->values(),
        ]);
    }

    /**
     * Accept an event. Validates and deduplicates now, queues the real work so
     * a slow WhatsApp rule never delays a checkout page.
     */
    public function receive(Request $request, string $token): JsonResponse
    {
        [$integration, $error] = $this->authenticate($request, $token);

        if ($error) {
            return $error;
        }

        \App\TransactionLog\TxLog::company($integration->admin_id ? (int) $integration->admin_id : null);   // shown on the Transaction logs page

        if (!$integration->is_active) {
            return $this->fail(403, 'integration_disabled', 'This website is switched off in SetuCRM.');
        }

        $event = trim((string) $request->input('event', ''));

        if ($event === '') {
            return $this->fail(422, 'missing_event', 'The "event" field is required.');
        }

        // A website may retry and must be able to do so safely. Auto-generating
        // when absent means a site that has not implemented event ids yet still
        // works; it just loses replay protection.
        $eventId    = $this->trimmed($request->input('event_id')) ?? (string) Str::uuid();
        $customerId = $this->trimmed($request->input('customer_id'));
        $data       = is_array($request->input('data')) ? $request->input('data') : [];

        // "Duplicate" means the same event about the same person. An id reused
        // for somebody else is a new shopper, not a retry, and must not be
        // swallowed — see WebsiteEventLog::fingerprint().
        $fingerprint = WebsiteEventLog::fingerprint($event, $customerId, $data);

        $reusedId = WebsiteEventLog::where('website_integration_id', $integration->id)
            ->where('event_id', $eventId)
            ->where('payload_hash', '!=', $fingerprint)
            ->exists();

        try {
            $log = WebsiteEventLog::create([
                'website_integration_id' => $integration->id,
                'admin_id'               => $integration->admin_id,
                'event'                  => $event,
                'event_id'               => $eventId,
                'customer_id'            => $customerId,
                'payload'                => $request->all(),
                'payload_hash'           => $fingerprint,
                'status'                 => 'queued',
            ]);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return response()->json([
                    'success'  => true,
                    'status'   => 'duplicate',
                    'event_id' => $eventId,
                    'message'  => 'Already received. Nothing was done again.',
                ]);
            }

            throw $e;
        }

        // Answer the website now, do the work the instant the response is
        // flushed. The shopper's page is never held open, and nothing depends
        // on a queue worker being running — the row is already committed, so
        // even if this process dies the event is only delayed, never lost.
        $this->processAfterResponse($log->id);

        return response()->json(array_filter([
            'success'  => true,
            'status'   => 'queued',
            'event_id' => $eventId,
            // Not an error, but the website developer almost always wants to
            // know: their id generator is producing collisions, and the only
            // reason no lead was lost is that we looked past the id.
            'note' => $reusedId
                ? 'This event_id was already used for a different shopper, so it was treated as a new event. Make event_id unique per occurrence.'
                : null,
        ], fn ($value) => $value !== null), 202);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Run this event once the response has gone back to the website, plus a
     * small sweep of anything left over from an earlier failure.
     *
     * The sweep is what removes the standing operational chore: an event
     * stranded by a restart is picked up by the next shopper action on any
     * connected site, so the system recovers from its own traffic instead of
     * waiting for someone to notice.
     */
    private function processAfterResponse(int $logId): void
    {
        app()->terminating(function () use ($logId) {
            $pump = new WebsiteEventPump();

            try {
                $pump->pump($logId);
            } catch (\Throwable $e) {
                report($e);
            }

            try {
                $pump->pumpPending(10);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * @return array{0: ?WebsiteIntegration, 1: ?JsonResponse}
     */
    private function authenticate(Request $request, string $token): array
    {
        $integration = WebsiteIntegration::where('webhook_token', $token)->first();

        if (!$integration) {
            return [null, $this->fail(404, 'unknown_token', 'No website matches this URL. Copy the webhook URL again from SetuCRM.')];
        }

        $supplied = (string) $request->header('X-Webhook-Secret', '');

        if ($supplied === '' || !hash_equals($integration->webhook_secret, $supplied)) {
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

    private function fail(int $code, string $error, string $message): JsonResponse
    {
        return response()->json(['success' => false, 'error' => $error, 'message' => $message], $code);
    }
}
