<?php

namespace App\BulkGate\Webhooks;

use App\BulkGate\Webhooks\Jobs\SendWebhookV2Job;
use App\BulkGate\Webhooks\Models\V2Item;
use App\BulkGate\Webhooks\Models\V2Send;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\WebhookLanes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The fair scheduler of webhooks v2 (run by webhooks:v2-pump, one process at a time).
 *
 * Each tick it:
 *  1. puts sends that died mid-send, lost jobs and due retries back on the queue;
 *  2. turns pending items into sends, taking turns between companies: one send per company
 *     per round, so a company with 4,000 events waiting never holds up the others;
 *  3. sums up quiet bulk batches as bulk.completed (BulkSummary).
 *
 * An endpoint has at most bulkgate.webhooks_v2.endpoint_inflight sends open at once, and
 * an item never goes out while an earlier item of the same lead is still in flight for that
 * endpoint (events of one lead arrive in order).
 *
 * Lanes (App\Services\Webhooks\WebhookLanes), as for legacy webhooks: an endpoint's live items
 * (WhatsApp messages, lead.created) go out ahead of its follow-up / bulk backlog, and each send is
 * queued on its lane's queue ("webhooks-v2-live", "webhooks-v2", "-low", "-bulk").
 */
class V2Pump
{
    private const SERVED_KEY = 'bulkgate:webhooks_v2:last_served';

    /** @return array{requeued:int, sends:int, summaries:int} */
    public function tick(int $maxSends = 500): array
    {
        $requeued = $this->requeue();
        $sends = 0;
        $served = (array) Cache::get(self::SERVED_KEY, []);

        $companies = V2Item::query()->where('status', V2Item::PENDING)->distinct()->limit(1000)->pluck('company_id')
            ->map(fn ($id) => (int) $id)
            ->sortBy(fn ($id) => $served[$id] ?? 0)->values();

        // Rounds: every company with work gets one send per round, oldest-served first.
        do {
            $progress = false;
            foreach ($companies as $companyId) {
                if ($sends >= $maxSends) {
                    break 2;
                }
                if ($send = $this->nextSend($companyId)) {
                    SendWebhookV2Job::dispatch($send->id)->onQueue(self::queueFor($send->id));
                    $served[$companyId] = microtime(true);
                    $sends++;
                    $progress = true;
                }
            }
        } while ($progress);

        Cache::put(self::SERVED_KEY, array_slice($served, -5000, null, true), 86400);
        $summaries = app(BulkSummary::class)->closeQuietBatches();

        return ['requeued' => $requeued, 'sends' => $sends, 'summaries' => $summaries];
    }

    /** Build the company's next send (one endpoint, one event or one batch), or null. */
    public function nextSend(int $companyId): ?V2Send
    {
        $cap = max(1, (int) config('bulkgate.webhooks_v2.endpoint_inflight', 2));
        $endpointIds = V2Item::query()->where('company_id', $companyId)->where('status', V2Item::PENDING)
            ->select('endpoint_id')->groupBy('endpoint_id')->orderByRaw('MIN(id)')->pluck('endpoint_id');

        foreach ($endpointIds as $endpointId) {
            $endpoint = WebhookEndpoint::query()->find($endpointId);
            if (! $endpoint || ! $endpoint->is_active || ! $endpoint->isV2()) {
                // Switched off, deleted or back on v1: its waiting items will not go out.
                V2Item::query()->where('endpoint_id', $endpointId)->where('status', V2Item::PENDING)
                    ->update(['status' => V2Item::FAILED, 'updated_at' => now()]);

                continue;
            }
            // Live sends may have more open at once (WEBHOOKS_V2_LIVE_ENDPOINT_INFLIGHT), so a burst of live events to one
            // endpoint is not held to the normal limit.
            $liveCap = max($cap, (int) config('bulkgate.webhooks_v2.live_endpoint_inflight', 4));
            $open = V2Send::query()->where('endpoint_id', $endpointId)->whereIn('status', V2Send::OPEN)->count();
            if ($open >= $liveCap) {
                continue;
            }
            $items = $this->pick($endpoint);
            if ($items->isEmpty()) {
                continue;
            }
            if ($open >= $cap && WebhookLanes::laneForMany($items->map(fn ($i) => ['event' => $i->event_type, 'bulk_batch_id' => $i->bulk_batch_id])) !== WebhookLanes::LIVE) {
                continue;   // only live sends may use the extra room
            }

            return $this->claim($endpoint, $items);
        }

        return null;
    }

    /** @return Collection<int, V2Item> the items of the endpoint's next send, in order */
    private function pick(WebhookEndpoint $endpoint): Collection
    {
        $batch = $endpoint->delivery_mode === 'batch';
        $max = $batch ? max(1, min(50, (int) $endpoint->batch_max)) : 1;
        $busyLeads = V2Item::query()->where('endpoint_id', $endpoint->id)->where('status', V2Item::IN_FLIGHT)
            ->distinct()->pluck('lead_key')->flip();
        $columns = ['webhook_v2_items.id', 'webhook_v2_items.lead_key', 'webhook_v2_items.change_event_id', 'webhook_v2_items.created_at',
            'change_events.event_type', 'change_events.bulk_batch_id'];
        $pendingQuery = fn () => V2Item::query()->where('webhook_v2_items.endpoint_id', $endpoint->id)
            ->where('webhook_v2_items.status', V2Item::PENDING)
            ->leftJoin('change_events', 'change_events.id', '=', 'webhook_v2_items.change_event_id')
            ->orderBy('webhook_v2_items.id');
        $pending = $pendingQuery()->limit($batch ? 500 : 200)->get($columns);
        // Live items further back than the window above (behind a flood of follow-up events) are looked at too,
        // together with the earlier pending items of their leads, which must still go first.
        $liveKeys = $pendingQuery()->whereIn('change_events.event_type', (array) config('webhooks.live_events', []))
            ->whereNull('change_events.bulk_batch_id')->whereNotIn('webhook_v2_items.id', $pending->pluck('id'))
            ->limit(50)->pluck('webhook_v2_items.lead_key')->unique()->values();
        if ($liveKeys->isNotEmpty()) {
            $pending = $pending->concat($pendingQuery()->whereIn('webhook_v2_items.lead_key', $liveKeys)->limit(500)->get($columns))
                ->unique('id')->sortBy('id')->values();
        }

        if ($pending->isEmpty()) {
            return collect();
        }
        if ($batch) {
            // A batch goes when it is full or its oldest event has waited the interval.
            $interval = max(5, min(30, (int) $endpoint->batch_interval_seconds));
            if ($pending->count() < $max && $pending->first()->created_at->gt(now()->subSeconds($interval))) {
                return collect();
            }
        }

        // Items of a lead with an event still in flight wait (and so do that lead's later items). A lead's own
        // items always go in order; the leads take turns by their most urgent pending item (live before normal
        // before low before bulk), then by their oldest one.
        $rank = fn ($i) => array_search(WebhookLanes::laneFor($i->event_type, $i->bulk_batch_id), WebhookLanes::ORDER, true);
        $leads = $pending->reject(fn ($i) => $busyLeads->has($i->lead_key))->groupBy('lead_key')
            ->sortBy([fn ($a, $b) => $a->min($rank) <=> $b->min($rank), fn ($a, $b) => $a->first()->id <=> $b->first()->id]);

        $out = collect();
        foreach ($leads as $items) {
            foreach ($items as $item) {
                if ($out->count() >= $max) {
                    break 2;
                }
                $out->push($item);
            }
        }

        return $out;
    }

    /** The lane of a v2 send: the most urgent lane of its item(s) (WebhookLanes). */
    public static function laneForSend(int $sendId): string
    {
        $items = V2Item::query()->where('webhook_v2_items.send_id', $sendId)
            ->leftJoin('change_events', 'change_events.id', '=', 'webhook_v2_items.change_event_id')
            ->get(['change_events.event_type', 'change_events.bulk_batch_id'])
            ->map(fn ($r) => ['event' => $r->event_type, 'bulk_batch_id' => $r->bulk_batch_id]);

        return WebhookLanes::laneForMany($items);
    }

    /** The queue of a v2 send: the lane of its event(s) (WebhookLanes). */
    public static function queueFor(int $sendId): string
    {
        $items = V2Item::query()->where('webhook_v2_items.send_id', $sendId)
            ->leftJoin('change_events', 'change_events.id', '=', 'webhook_v2_items.change_event_id')
            ->get(['change_events.event_type', 'change_events.bulk_batch_id'])
            ->map(fn ($r) => ['event' => $r->event_type, 'bulk_batch_id' => $r->bulk_batch_id]);

        return WebhookLanes::v2Queue(WebhookLanes::laneForMany($items));
    }

    private function claim(WebhookEndpoint $endpoint, Collection $items): ?V2Send
    {
        return DB::transaction(function () use ($endpoint, $items) {
            $batch = $endpoint->delivery_mode === 'batch';
            $send = V2Send::create([
                'uuid' => (string) Str::uuid(), 'endpoint_id' => $endpoint->id, 'company_id' => $endpoint->admin_id,
                'kind' => $batch ? 'batch' : 'single',
                'event' => $batch ? null : DB::table('change_events')->where('id', $items->first()->change_event_id)->value('event_type'),
                'item_count' => $items->count(), 'status' => V2Send::PENDING,
            ]);
            $claimed = V2Item::query()->whereIn('id', $items->pluck('id'))->where('status', V2Item::PENDING)
                ->update(['status' => V2Item::IN_FLIGHT, 'send_id' => $send->id, 'updated_at' => now()]);
            if ($claimed !== $items->count()) {
                throw new \RuntimeException('webhooks v2: items changed while claiming');   // rolls back; next tick retries
            }

            return $send;
        });
    }

    /** Sends to (re)queue: died mid-send, job lost, or a retry that is due. */
    private function requeue(): int
    {
        V2Send::query()->where('status', V2Send::SENDING)->where('last_attempt_at', '<', now()->subMinutes(5))
            ->update(['status' => V2Send::RETRYING, 'next_attempt_at' => now(), 'updated_at' => now()]);

        $due = V2Send::query()
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('status', V2Send::RETRYING)->where('next_attempt_at', '<=', now()))
                ->orWhere(fn ($q) => $q->where('status', V2Send::PENDING)->where('updated_at', '<', now()->subMinutes(5))))
            ->orderBy('id')->limit(500)->pluck('id');

        foreach ($due as $id) {
            // Back to "pending" (queued) so the next tick does not queue it again.
            V2Send::query()->whereKey($id)->update(['status' => V2Send::PENDING, 'next_attempt_at' => null, 'updated_at' => now()]);
            SendWebhookV2Job::dispatch($id)->onQueue(self::queueFor((int) $id));
        }

        return $due->count();
    }
}
