<?php

namespace App\Services\Webhooks;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How far behind each webhook lane is (WebhookLanes): the age of the oldest delivery that is waiting to go out.
 *
 *   pending   waiting since it was created;
 *   retrying  waiting since its retry fell due (a retry planned for later is not late, so a customer URL that is
 *             down does not make its lane look stuck).
 *
 * Legacy deliveries and webhooks v2 items both count. webhooks:lag measures it every minute and keeps the last
 * result in the cache for Super admin → Delivery health and ops:delivery-health.
 */
class WebhookLag
{
    public const CACHE_KEY = 'webhooks:lag';

    /**
     * @return array<string, array{lane: string, queue: string, waiting: int, oldest_seconds: int, alert_after: int, late: bool}>
     */
    public function measure(): array
    {
        $now = now();
        $lanes = [];
        foreach (WebhookLanes::ORDER as $lane) {
            $lanes[$lane] = ['lane' => $lane, 'queue' => WebhookLanes::queue($lane), 'waiting' => 0, 'oldest_at' => null];
        }
        $add = function (string $lane, int $n, $oldest) use (&$lanes) {
            $lanes[$lane]['waiting'] += $n;
            if ($oldest !== null) {
                $at = Carbon::parse($oldest);
                if ($lanes[$lane]['oldest_at'] === null || $at->lt($lanes[$lane]['oldest_at'])) {
                    $lanes[$lane]['oldest_at'] = $at;
                }
            }
        };

        $hasBulk = Schema::hasColumn('webhook_deliveries', 'bulk_batch_id');
        $bulkExpr = $hasBulk ? 'CASE WHEN bulk_batch_id IS NULL THEN 0 ELSE 1 END' : '0';
        $groups = [
            DB::table('webhook_deliveries')->where('status', 'pending')
                ->selectRaw("event, {$bulkExpr} AS is_bulk, COUNT(*) AS n, MIN(created_at) AS oldest"),
            DB::table('webhook_deliveries')->where('status', 'retrying')->where('next_attempt_at', '<=', $now)
                ->selectRaw("event, {$bulkExpr} AS is_bulk, COUNT(*) AS n, MIN(next_attempt_at) AS oldest"),
        ];
        foreach ($groups as $query) {
            foreach ($query->groupBy('event', DB::raw($bulkExpr))->get() as $r) {
                $add(WebhookLanes::laneFor($r->event, (int) $r->is_bulk ? 'bulk' : null), (int) $r->n, $r->oldest);
            }
        }

        if (Schema::hasTable('webhook_v2_items') && Schema::hasTable('change_events')) {
            $rows = DB::table('webhook_v2_items')->where('webhook_v2_items.status', 'pending')
                ->join('change_events', 'change_events.id', '=', 'webhook_v2_items.change_event_id')
                ->groupBy('change_events.event_type', DB::raw('CASE WHEN change_events.bulk_batch_id IS NULL THEN 0 ELSE 1 END'))
                ->selectRaw('change_events.event_type AS event, CASE WHEN change_events.bulk_batch_id IS NULL THEN 0 ELSE 1 END AS is_bulk, COUNT(*) AS n, MIN(webhook_v2_items.created_at) AS oldest')
                ->get();
            foreach ($rows as $r) {
                $add(WebhookLanes::laneFor($r->event, (int) $r->is_bulk ? 'bulk' : null), (int) $r->n, $r->oldest);
            }
        }

        // Delivered in the last minute, per lane (legacy deliveries; v2 sends by their event).
        $delivered = array_fill_keys(WebhookLanes::ORDER, 0);
        foreach (DB::table('webhook_deliveries')->where('status', 'success')->where('delivered_at', '>=', $now->copy()->subMinute())
            ->groupBy('event', DB::raw($bulkExpr))->selectRaw("event, {$bulkExpr} AS is_bulk, COUNT(*) AS n")->get() as $r) {
            $delivered[WebhookLanes::laneFor($r->event, (int) $r->is_bulk ? 'bulk' : null)] += (int) $r->n;
        }
        if (Schema::hasTable('webhook_v2_sends')) {
            foreach (DB::table('webhook_v2_sends')->where('status', 'success')->where('delivered_at', '>=', $now->copy()->subMinute())
                ->groupBy('event')->selectRaw('event, SUM(item_count) AS n')->get() as $r) {
                $delivered[WebhookLanes::laneFor($r->event)] += (int) $r->n;
            }
        }
        $workers = self::workersPerQueue();

        $out = [];
        foreach ($lanes as $lane => $l) {
            $age = $l['oldest_at'] ? max(0, (int) $l['oldest_at']->diffInSeconds($now)) : 0;
            $limit = WebhookLanes::alertAfter($lane);
            $out[$lane] = ['lane' => $lane, 'queue' => $l['queue'], 'waiting' => $l['waiting'], 'oldest_seconds' => $age,
                'alert_after' => $limit, 'late' => $age > $limit,
                'delivered_1m' => $delivered[$lane] ?? 0, 'workers' => $workers[$l['queue']] ?? 0];
        }

        return $out;
    }

    /**
     * Worker processes that take jobs from each queue (config/queue.php scheduled_workers, as the scheduler starts
     * them; workers run by Supervisor are not counted).
     *
     * @return array<string, int>
     */
    public static function workersPerQueue(): array
    {
        $out = [];
        foreach ((array) config('queue.scheduled_workers', []) as $worker) {
            foreach (explode(',', (string) ($worker['queues'] ?? '')) as $queue) {
                $queue = trim($queue);
                if ($queue !== '') {
                    $out[$queue] = ($out[$queue] ?? 0) + (int) ($worker['processes'] ?? 0);
                }
            }
        }

        return $out;
    }

    /** Measure and keep the result for the health screen. */
    public function measureAndStore(): array
    {
        $lanes = $this->measure();
        Cache::put(self::CACHE_KEY, ['at' => now()->toIso8601String(), 'lanes' => $lanes], now()->addMinutes(10));

        return $lanes;
    }

    /** The last measurement (webhooks:lag), or a fresh one when there is none. */
    public function latest(): array
    {
        $cached = Cache::get(self::CACHE_KEY);

        return is_array($cached) && isset($cached['lanes']) ? $cached['lanes'] : $this->measureAndStore();
    }

    public static function human(int $seconds): string
    {
        return $seconds === 0 ? '—' : ($seconds < 120 ? $seconds.' s' : ($seconds < 7200 ? round($seconds / 60).' min' : round($seconds / 3600, 1).' h'));
    }
}
