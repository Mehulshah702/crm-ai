<?php

namespace App\BulkGate\Webhooks;

use App\BulkGate\Flags;
use App\BulkGate\Webhooks\Models\V2BulkBatch;
use App\BulkGate\Webhooks\Models\V2Item;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * After a change event commits: one outbox row (webhook_v2_items) per v2 endpoint of the
 * company whose event filter matches. In summary mode a bulk event is written as
 * "skipped" (kept for the record, never sent one by one), and its batch is tracked so
 * the pump can sum it up as bulk.completed. Never throws.
 */
class V2FanOut
{
    /** @param array{id:int, company_id:int, type:string, subject_type:string, subject_id:int, lead_id:?int, bulk_batch_id:?string, origin:string} $e */
    public static function handle(array $e): void
    {
        try {
            $endpoints = self::endpoints($e['company_id']);
            if ($endpoints === []) {
                return;
            }
            $bulk = $e['bulk_batch_id'] !== null && $e['type'] !== 'bulk.completed';
            $leadKey = $e['lead_id'] ? 'lead:'.$e['lead_id'] : $e['subject_type'].':'.$e['subject_id'];
            $now = now();

            $rows = [];
            foreach ($endpoints as $ep) {
                if (! in_array('*', $ep['events'], true) && ! in_array($e['type'], $ep['events'], true)) {
                    continue;
                }
                $rows[] = [
                    'endpoint_id' => $ep['id'], 'company_id' => $e['company_id'], 'change_event_id' => $e['id'],
                    'lead_key' => mb_substr($leadKey, 0, 48),
                    'status' => ($bulk && $ep['bulk_events'] === 'summary') ? V2Item::SKIPPED : V2Item::PENDING,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
            if ($rows !== []) {
                V2Item::query()->insertOrIgnore($rows);
            }

            if ($bulk) {
                $at = $now->format('Y-m-d H:i:s.v');
                V2BulkBatch::query()->upsert([[
                    'bulk_batch_id' => $e['bulk_batch_id'], 'company_id' => $e['company_id'], 'origin' => $e['origin'],
                    'first_event_id' => $e['id'], 'last_event_id' => $e['id'], 'summarized_through_id' => 0,
                    'started_at' => $at, 'last_event_at' => $at, 'completed_at' => null,
                    'created_at' => $now, 'updated_at' => $now,
                ]], ['company_id', 'bulk_batch_id'], ['last_event_id', 'last_event_at', 'completed_at', 'updated_at']);
            }
        } catch (\Throwable $ex) {
            Log::warning('[webhooks v2] fan-out failed for change event '.$e['id'], ['error' => $ex->getMessage()]);
        }
    }

    /** @return array<int, array{id:int, events:array, bulk_events:string}> active v2 endpoints, cached 5 min */
    public static function endpoints(int $companyId): array
    {
        if (! Flags::webhooksV2($companyId)) {
            return [];
        }

        return Cache::remember(WebhookEndpoint::v2CacheKey($companyId), 300, fn () => WebhookEndpoint::query()
            ->where('admin_id', $companyId)->where('is_active', true)->where('api_version', 2)
            ->get(['id', 'events', 'bulk_events'])
            ->map(fn ($ep) => ['id' => (int) $ep->id, 'events' => (array) ($ep->events ?? []), 'bulk_events' => (string) $ep->bulk_events])
            ->all());
    }
}
