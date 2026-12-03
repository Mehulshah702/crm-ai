<?php

namespace App\Services\Webhooks;

/**
 * Which queue ("lane") a webhook send goes to, chosen by its event (config/webhooks.php):
 *
 *   bulk   any send that belongs to a bulk batch (import, telecaller catch-up, sheet sync, bulk action,
 *          the nightly follow-up job), even a live event: a chat-history sync must not flood the live lane;
 *   live   WhatsApp message events and lead.created, which chat bots wait on (webhooks.live_events);
 *   low    follow-up and note events, which come in floods and nobody waits on (webhooks.low_events);
 *   normal everything else.
 *
 * A lane whose queue is not set falls back to the normal queue, which is how it worked before lanes.
 * The legacy path (WebhookDispatcher) and webhooks v2 (V2Pump) use the same choice.
 */
class WebhookLanes
{
    public const LIVE = 'live';

    public const NORMAL = 'normal';

    public const LOW = 'low';

    public const BULK = 'bulk';

    /** Most urgent first. */
    public const ORDER = [self::LIVE, self::NORMAL, self::LOW, self::BULK];

    public static function laneFor(?string $event, ?string $bulkBatchId = null): string
    {
        if ($bulkBatchId !== null && $bulkBatchId !== '') {
            return self::BULK;
        }
        if ($event !== null && in_array($event, (array) config('webhooks.live_events', []), true)) {
            return self::LIVE;
        }
        if ($event !== null && in_array($event, (array) config('webhooks.low_events', []), true)) {
            return self::LOW;
        }

        return self::NORMAL;
    }

    /** Legacy (v1) queue of a lane. */
    public static function queue(string $lane): string
    {
        $normal = (string) (config('webhooks.queue') ?: 'webhooks');
        $queue = match ($lane) {
            self::LIVE => config('webhooks.live_queue'),
            self::LOW => config('webhooks.low_queue'),
            self::BULK => config('bulkgate.webhooks_bulk_queue'),
            default => null,
        };

        return $queue ? (string) $queue : $normal;
    }

    /** Legacy (v1) queue of a delivery. */
    public static function queueFor(?string $event, ?string $bulkBatchId = null): string
    {
        return self::queue(self::laneFor($event, $bulkBatchId));
    }

    /** Webhooks v2 queue of a lane: "webhooks-v2" for normal, "webhooks-v2-live" / "-low" / "-bulk" for the others. */
    public static function v2Queue(string $lane): string
    {
        $base = (string) (config('bulkgate.webhooks_v2.queue') ?: 'webhooks-v2');

        return $lane === self::NORMAL ? $base : $base.'-'.$lane;
    }

    /**
     * The lane of a send that carries several events (a v2 batch): the most urgent one among the items
     * that are not bulk, and bulk only when every item is.
     *
     * @param  iterable<array{event: ?string, bulk_batch_id: ?string}>  $items
     */
    public static function laneForMany(iterable $items): string
    {
        $best = null;
        foreach ($items as $item) {
            $lane = self::laneFor($item['event'] ?? null, $item['bulk_batch_id'] ?? null);
            if ($best === null || array_search($lane, self::ORDER, true) < array_search($best, self::ORDER, true)) {
                $best = $lane;
            }
        }

        return $best ?? self::NORMAL;
    }

    /** HTTP timeout (seconds) for a send in this lane: the live lane waits less for a slow receiver. */
    public static function timeout(string $lane): int
    {
        return max(1, $lane === self::LIVE ? (int) config('webhooks.live_timeout', 5) : (int) config('webhooks.timeout', 10));
    }

    /**
     * Seconds to wait before each retry. Live: the quick retries (15 s, 60 s) first, then the normal ladder.
     *
     * @param  array<int, int>  $ladderSeconds  the lane-independent ladder of the sender (v1 or v2)
     * @return array<int, int>
     */
    public static function retrySeconds(string $lane, array $ladderSeconds): array
    {
        $ladder = array_values(array_map('intval', $ladderSeconds));

        return $lane === self::LIVE
            ? array_merge(array_map('intval', (array) config('webhooks.live_retry_seconds', [15, 60])), $ladder)
            : $ladder;
    }

    /** Alert threshold of a lane in seconds (webhooks:lag). */
    public static function alertAfter(string $lane): int
    {
        $defaults = [self::LIVE => 120, self::NORMAL => 900, self::LOW => 7200, self::BULK => 7200];

        return (int) (config('webhooks.lag_alert_seconds.'.$lane) ?: $defaults[$lane] ?? 900);
    }
}
