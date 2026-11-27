<?php

namespace App\BulkGate\Ops;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-company health of webhook delivery, the bulk lane and rate limits (super-admin screen
 * and alert emails). A handful of grouped queries, whatever the number of companies.
 */
class DeliveryHealth
{
    /** @return array<int, array> company id => row, busiest first */
    public function rows(): array
    {
        $since = now()->subDay();
        $rows = [];
        $row = function &(int $id) use (&$rows) {
            if (! isset($rows[$id])) {
                $rows[$id] = ['company_id' => $id, 'pending' => 0, 'oldest_pending_at' => null, 'delivered_24h' => 0, 'failed_24h' => 0,
                    'failed_1h' => 0, 'bulk_running' => 0, 'bulk_queued' => 0, 'bulk_progress' => null, 'rate_refused' => 0, 'rate_observed' => 0];
            }

            return $rows[$id];
        };
        $older = fn ($a, $b) => $a === null ? $b : ($b === null ? $a : min($a, $b));

        // v1 webhooks
        foreach (DB::table('webhook_deliveries')->whereIn('status', ['pending', 'sending', 'retrying'])
            ->groupBy('admin_id')->selectRaw('admin_id, COUNT(*) n, MIN(created_at) oldest')->get() as $r) {
            $x = &$row((int) $r->admin_id);
            $x['pending'] += (int) $r->n;
            $x['oldest_pending_at'] = $older($x['oldest_pending_at'], $r->oldest);
            unset($x);
        }
        foreach (DB::table('webhook_deliveries')->where('created_at', '>=', $since)->whereIn('status', ['success', 'failed'])
            ->groupBy('admin_id', 'status')->selectRaw('admin_id, status, COUNT(*) n')->get() as $r) {
            $x = &$row((int) $r->admin_id);
            $x[$r->status === 'success' ? 'delivered_24h' : 'failed_24h'] += (int) $r->n;
            unset($x);
        }
        foreach (DB::table('webhook_deliveries')->where('updated_at', '>=', now()->subHour())->where('status', 'failed')
            ->groupBy('admin_id')->selectRaw('admin_id, COUNT(*) n')->get() as $r) {
            $x = &$row((int) $r->admin_id);
            $x['failed_1h'] += (int) $r->n;
            unset($x);
        }

        // v2 webhooks
        if (Schema::hasTable('webhook_v2_items')) {
            foreach (DB::table('webhook_v2_items')->whereIn('status', ['pending', 'in_flight'])
                ->groupBy('company_id')->selectRaw('company_id, COUNT(*) n, MIN(created_at) oldest')->get() as $r) {
                $x = &$row((int) $r->company_id);
                $x['pending'] += (int) $r->n;
                $x['oldest_pending_at'] = $older($x['oldest_pending_at'], $r->oldest);
                unset($x);
            }
            foreach (DB::table('webhook_v2_sends')->where('created_at', '>=', $since)->whereIn('status', ['success', 'failed'])
                ->groupBy('company_id', 'status')->selectRaw('company_id, status, SUM(item_count) n')->get() as $r) {
                $x = &$row((int) $r->company_id);
                $x[$r->status === 'success' ? 'delivered_24h' : 'failed_24h'] += (int) $r->n;
                unset($x);
            }
            foreach (DB::table('webhook_v2_sends')->where('updated_at', '>=', now()->subHour())->where('status', 'failed')
                ->groupBy('company_id')->selectRaw('company_id, SUM(item_count) n')->get() as $r) {
                $x = &$row((int) $r->company_id);
                $x['failed_1h'] += (int) $r->n;
                unset($x);
            }
        }

        // bulk lane
        if (Schema::hasTable('bulk_jobs')) {
            foreach (DB::table('bulk_jobs')->whereIn('status', ['queued', 'running'])
                ->groupBy('company_id', 'status')->selectRaw('company_id, status, COUNT(*) n, SUM(total) total, SUM(done_count + failed_count) handled')->get() as $r) {
                $x = &$row((int) $r->company_id);
                $x[$r->status === 'running' ? 'bulk_running' : 'bulk_queued'] += (int) $r->n;
                if ($r->status === 'running' && $r->total > 0) {
                    $x['bulk_progress'] = round(100 * $r->handled / $r->total, 1);
                }
                unset($x);
            }
        }

        // rate limits today
        if (Schema::hasTable('rate_limit_hits')) {
            foreach (DB::table('rate_limit_hits')->where('day', now()->toDateString())
                ->groupBy('company_id')->selectRaw('company_id, SUM(refused) r, SUM(observed) o')->get() as $r) {
                $x = &$row((int) $r->company_id);
                $x['rate_refused'] += (int) $r->r;
                $x['rate_observed'] += (int) $r->o;
                unset($x);
            }
        }

        $names = User::query()->whereIn('id', array_keys($rows))->pluck('name', 'id');
        foreach ($rows as $id => &$r) {
            $r['company_name'] = $names[$id] ?? ('#'.$id);
            $r['oldest_pending_seconds'] = $r['oldest_pending_at'] ? max(0, now()->diffInSeconds(Carbon::parse($r['oldest_pending_at']))) : 0;
        }
        unset($r);
        uasort($rows, fn ($a, $b) => [$b['oldest_pending_seconds'], $b['pending']] <=> [$a['oldest_pending_seconds'], $a['pending']]);

        return $rows;
    }
}
