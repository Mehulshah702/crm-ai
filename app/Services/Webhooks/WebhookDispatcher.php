<?php

namespace App\Services\Webhooks;

use App\BulkGate\Origin;
use App\Jobs\SendWebhookJob;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The one entry point: "this happened in company X". It finds the
 * company's endpoints subscribed to the event, writes one delivery row
 * per endpoint and queues the sending.
 *
 * Never throws: a webhook problem must never break saving a lead.
 */
class WebhookDispatcher
{
    /**
     * @param  int  $adminId  the company (users.id of the admin account)
     * @param  string  $event  a key of WebhookEventCatalogue::EVENTS
     * @param  Model  $subject  the lead / contact / follow-up the event is about
     * @param  array  $extra  added to "data", e.g. ['changes' => ...]
     */
    public function dispatch(int $adminId, string $event, Model $subject, array $extra = []): void
    {
        if (! config('webhooks.enabled') || $adminId <= 0) {
            return;
        }

        try {
            $endpointIds = $this->endpointIdsFor($adminId, $event);

            if ($endpointIds === []) {
                return; // the common case: this company has no webhook for it
            }

            // Built now, while the request still has the old values in hand.
            $envelope = WebhookPayload::envelope(
                $adminId,
                $event,
                WebhookPayload::forSubject($subject) + $extra
            );

            $subjectType = $subject->getMorphClass();
            $subjectId = $subject->getKey();

            // Written only once the surrounding transaction commits, so a
            // rolled-back lead never reaches anyone. Outside a transaction
            // this runs straight away.
            // Taken now (the commit may run outside the bulk context). Burst: a run past its limit, or a flood nobody
            // tagged, is put in the bulk lane here (App\BulkGate\Burst).
            $origin = \App\BulkGate\Burst::contextFor($adminId, $event, 'v1');
            DB::afterCommit(function () use ($endpointIds, $adminId, $event, $envelope, $subjectType, $subjectId, $origin) {
                $this->createDeliveries($endpointIds, $adminId, $event, $envelope, $subjectType, $subjectId, $origin);
            });
        } catch (\Throwable $e) {
            Log::warning('Webhook dispatch failed', [
                'admin_id' => $adminId,
                'event' => $event,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * For events that are not about a lead / contact / follow-up model, such
     * as a WALite chat or group message. The caller hands over the "data"
     * part of the body itself. Pass a closure to build it only when this
     * company actually has a URL for the event:
     *
     *   app(WebhookDispatcher::class)->dispatchData($adminId, 'walite.group.message.received',
     *       fn () => ['message' => [...], 'group' => [...]]);
     *
     * Same guarantees as dispatch(): company-scoped, sent after the
     * transaction commits, and never throws.
     *
     * @param  array|\Closure():array  $data
     */
    public function dispatchData(int $adminId, string $event, array|\Closure $data): void
    {
        if (! config('webhooks.enabled') || $adminId <= 0) {
            return;
        }

        try {
            $endpointIds = $this->endpointIdsFor($adminId, $event);

            if ($endpointIds === []) {
                return;
            }

            $envelope = WebhookPayload::envelope($adminId, $event, $data instanceof \Closure ? $data() : $data);

            $origin = \App\BulkGate\Burst::contextFor($adminId, $event, 'v1');
            DB::afterCommit(function () use ($endpointIds, $adminId, $event, $envelope, $origin) {
                $this->createDeliveries($endpointIds, $adminId, $event, $envelope, null, null, $origin);
            });
        } catch (\Throwable $e) {
            Log::warning('Webhook dispatch failed', [
                'admin_id' => $adminId,
                'event' => $event,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Used by the "Send test" button: one endpoint, sent right away. */
    public function createTestDelivery(WebhookEndpoint $endpoint): WebhookDelivery
    {
        $envelope = WebhookPayload::envelope($endpoint->admin_id, 'webhook.test', [
            'message' => 'This is a test event from SetuCRM. If you can read this, your webhook works.',
            'endpoint' => ['id' => $endpoint->id, 'name' => $endpoint->name],
        ]);

        return WebhookDelivery::create([
            'webhook_endpoint_id' => $endpoint->id,
            'admin_id' => $endpoint->admin_id,
            'event' => 'webhook.test',
            'event_id' => $envelope['id'],
            'delivery_id' => (string) Str::uuid(),
            'payload' => $envelope,
            'status' => WebhookDelivery::PENDING,
        ]);
    }

    private function createDeliveries(array $endpointIds, int $adminId, string $event, array $envelope, ?string $subjectType, $subjectId, ?array $origin = null): void
    {
        // Bulk gate: remember where the delivery came from, only to choose its queue (never sent).
        $tags = self::hasOriginColumns() && $origin
            ? ['origin' => $origin['origin'], 'bulk_batch_id' => $origin['bulk_batch_id']]
            : [];

        try {
            foreach ($endpointIds as $endpointId) {
                $delivery = WebhookDelivery::create([
                    'webhook_endpoint_id' => $endpointId,
                    'admin_id' => $adminId,
                    'event' => $event,
                    'event_id' => $envelope['id'],
                    'delivery_id' => (string) Str::uuid(),
                    'subject_type' => $subjectType,
                    'subject_id' => $subjectId,
                    'refresh_on_send' => $subjectType !== null && str_ends_with($event, '.created'),
                    'payload' => $envelope,
                    'status' => WebhookDelivery::PENDING,
                ] + $tags);

                SendWebhookJob::dispatch($delivery->id)->onQueue(self::queueFor($event, $origin['bulk_batch_id'] ?? null));
            }
        } catch (\Throwable $e) {
            // Rows already written are picked up by webhooks:work.
            Log::warning('Webhook delivery could not be queued', ['event' => $event, 'error' => $e->getMessage()]);
        }
    }

    /**
     * The queue for a delivery (WebhookLanes): bulk ones (an import, a telecaller catch-up, a sheet
     * sync, a bulk action, the nightly follow-up job) > live WhatsApp events and lead.created > low
     * (follow-ups, notes) > normal. A lane with no queue set uses the normal webhooks queue.
     */
    public static function queueFor(string $event, ?string $bulkBatchId = null): string
    {
        return WebhookLanes::queueFor($event, $bulkBatchId);
    }

    private static function hasV2Columns(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('webhook_endpoints', 'api_version');
    }

    /** The origin columns exist once the bulk gate migration has run. */
    private static function hasOriginColumns(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('webhook_deliveries', 'bulk_batch_id');
    }

    /**
     * IDs of the company's active endpoints that listen to $event.
     * Cached for 5 minutes per company (cleared whenever an endpoint
     * changes), so a 5,000-row import does not run 5,000 lookups.
     *
     * @return int[]
     */
    private function endpointIdsFor(int $adminId, string $event): array
    {
        $endpoints = Cache::remember(
            WebhookEndpoint::cacheKey($adminId),
            300,
            fn () => WebhookEndpoint::where('admin_id', $adminId)
                ->where('is_active', true)
                // A v2 endpoint gets the v2 format from App\BulkGate\Webhooks, never this one.
                ->when(self::hasV2Columns(), fn ($q) => $q->where(fn ($q) => $q->whereNull('api_version')->orWhere('api_version', '<', 2)))
                ->get(['id', 'events'])
                ->map(fn ($e) => ['id' => $e->id, 'events' => $e->events ?? []])
                ->all()
        );

        return collect($endpoints)
            ->filter(fn ($e) => in_array('*', $e['events'], true) || in_array($event, $e['events'], true))
            ->pluck('id')
            ->all();
    }
}
