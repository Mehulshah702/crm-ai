<?php

namespace App\BulkGate\Webhooks;

use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Changes\OpenWrites;
use App\BulkGate\Origin;
use App\BulkGate\Webhooks\Models\V2BulkBatch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Sums up a bulk batch (an import, a telecaller catch-up, a sheet sync, a bulk action) as
 * one bulk.completed change event once it has been quiet for
 * bulkgate.webhooks_v2.bulk_idle_seconds:
 *
 *   {bulk_batch_id, origin, counts: {lead.created: 1390, …}, total, started_at, finished_at,
 *    result_file_url}   ← signed, expiring link to every change of the batch as JSONL
 *
 * It then goes to v2 endpoints like any other event (summary-mode endpoints get it instead
 * of the individual events). If the same batch gets more changes later, a second
 * bulk.completed covers only those.
 */
class BulkSummary
{
    public function closeQuietBatches(int $limit = 50): int
    {
        $idle = max(5, (int) config('bulkgate.webhooks_v2.bulk_idle_seconds', 60));
        $horizon = OpenWrites::horizon();
        $done = 0;

        $batches = V2BulkBatch::query()->whereNull('completed_at')
            ->where('last_event_at', '<', now()->subSeconds($idle)->format('Y-m-d H:i:s.v'))
            ->orderBy('last_event_at')->limit($limit)->get();

        foreach ($batches as $batch) {
            // Changes of this batch may still be inside an open transaction: wait for it.
            if ($horizon !== null && $horizon < $batch->last_event_id) {
                continue;
            }
            $this->close($batch);
            $done++;
        }

        return $done;
    }

    public function close(V2BulkBatch $batch): ?int
    {
        $from = (int) $batch->summarized_through_id;
        $to = (int) $batch->last_event_id;
        $counts = DB::table('change_events')
            ->where('company_id', $batch->company_id)->where('bulk_batch_id', $batch->bulk_batch_id)
            ->where('id', '>', $from)->where('id', '<=', $to)->where('event_type', '!=', 'bulk.completed')
            ->selectRaw('event_type, COUNT(*) AS n')->groupBy('event_type')->orderBy('event_type')
            ->pluck('n', 'event_type')->map(fn ($n) => (int) $n)->all();

        $id = null;
        if ($counts !== []) {
            $range = DB::table('change_events')->where('company_id', $batch->company_id)->where('bulk_batch_id', $batch->bulk_batch_id)
                ->where('id', '>', $from)->where('id', '<=', $to)
                ->selectRaw('MIN(occurred_at) AS started, MAX(occurred_at) AS finished')->first();
            $iso = fn ($v) => $v ? Carbon::parse($v)->toIso8601String() : null;
            $data = [
                'bulk_batch_id' => $batch->bulk_batch_id,
                'origin' => $batch->origin,
                'counts' => $counts,
                'total' => array_sum($counts),
                'started_at' => $iso($range->started ?? null),
                'finished_at' => $iso($range->finished ?? null),
                'result_file_url' => self::resultFileUrl($batch, $from, $to),
                'result_file_expires_at' => now()->addDays(self::ttlDays())->toIso8601String(),
            ];
            $origin = in_array($batch->origin, Origin::ALL, true) ? $batch->origin : Origin::SYSTEM;
            $id = Origin::run($origin, $batch->bulk_batch_id,
                fn () => ChangeLog::record((int) $batch->company_id, 'bulk.completed', 'bulk', (int) $batch->id, null, ['bulk' => $data]));
        }

        $batch->forceFill(['summarized_through_id' => $to, 'completed_at' => now()])->save();

        return $id;
    }

    public static function resultFileUrl(V2BulkBatch $batch, int $from, int $to): string
    {
        return URL::temporarySignedRoute('api.v2.bulk_result_file', now()->addDays(self::ttlDays()),
            ['batch' => $batch->id, 'from' => $from, 'to' => $to]);
    }

    private static function ttlDays(): int
    {
        return max(1, (int) config('bulkgate.webhooks_v2.result_file_ttl_days', 7));
    }
}
