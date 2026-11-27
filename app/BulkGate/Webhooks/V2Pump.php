<?php

namespace App\BulkGate\Webhooks;

use App\BulkGate\Webhooks\Jobs\SendWebhookV2Job;
use App\BulkGate\Webhooks\Models\V2Item;
use App\BulkGate\Webhooks\Models\V2Send;
use App\Models\WebhookEndpoint;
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
                    SendWebhookV2Job::dispatch($send->id)->onQueue(config('bulkgate.webhooks_v2.queue', 'webhooks-v2'));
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
            if (V2Send::query()->where('endpoint_id', $endpointId)->whereIn('status', V2Send::OPEN)->count() >= $cap) {
                continue;
            }
            $items = $this->pick($endpoint);
            if ($items->isNotEmpty()) {
                return $this->claim($endpoint, $items);
            }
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
        $pending = V2Item::query()->where('endpoint_id', $endpoint->id)->where('status', V2Item::PENDING)
            ->orderBy('id')->limit($batch ? 500 : 200)->get(['id', 'lead_key', 'change_event_id', 'created_at']);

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

        // Items of a lead with an event still in flight wait (and so do that lead's later items).
        return $pending->reject(fn ($i) => $busyLeads->has($i->lead_key))->take($max)->values();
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
            SendWebhookV2Job::dispatch($id)->onQueue(config('bulkgate.webhooks_v2.queue', 'webhooks-v2'));
        }

        return $due->count();
    }
}
