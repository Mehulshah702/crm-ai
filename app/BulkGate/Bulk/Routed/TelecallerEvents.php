<?php

namespace App\BulkGate\Bulk\Routed;

use App\BulkGate\Bulk\BulkLane;
use App\BulkGate\Bulk\Handlers\JobHandler;
use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Bulk\Models\BulkJobItem;
use App\BulkGate\Bulk\TelecallerBatch;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\Models\User;
use App\Telecaller\Models\TelecallerEvent;
use App\Telecaller\Services\Receiver;
use App\Telecaller\Services\Refusal;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Telecaller catch-up ("Send older records") in the bulk lane (company setting
 * bulk_lane.telecaller). A catch-up event is acknowledged at once and added to the
 * company's open catch-up job (one job per catch-up batch); the lane files them 50 at a
 * time, in order. Fresh events (a call that just ended) are still filed straight away.
 * The event's log row (telecaller_events) is updated when the lane has filed it.
 */
class TelecallerEvents implements JobHandler
{
    public const TYPE = 'telecaller_events';

    private static bool $running = false;

    /** Queue the event if it should go to the lane; returns the receiver's result, or null to file it now. */
    public static function maybeQueue(int $companyId, array $envelope): ?array
    {
        if (self::$running || ! Flags::bulkLane($companyId, 'telecaller')) {
            return null;
        }
        $when = TelecallerBatch::eventTime($envelope);
        if (! $when || ! $when->lt(now()->subMinutes((int) config('bulkgate.telecaller.catchup_after_minutes', 15)))) {
            return null;
        }
        $batchId = TelecallerBatch::run($companyId, $envelope, fn () => Origin::bulkBatchId());
        $item = ['event_id' => (string) ($envelope['event_id'] ?? ''), 'envelope' => $envelope];

        $job = BulkJob::query()->where('company_id', $companyId)->where('type', self::TYPE)->where('bulk_batch_id', $batchId)
            ->whereIn('status', BulkJob::OPEN)->latest('id')->first();
        if ($job) {
            $lock = Cache::lock('bulkgate:bulk_job:'.$job->id, 600);
            if ($lock->block(5)) {
                try {
                    if (in_array($job->fresh()->status, BulkJob::OPEN, true)) {
                        $seq = (int) BulkJobItem::query()->where('bulk_job_id', $job->id)->max('seq') + 1;
                        BulkJobItem::query()->create(['bulk_job_id' => $job->id, 'seq' => $seq, 'payload' => $item, 'status' => BulkJobItem::PENDING, 'attempts' => 0]);
                        $job->increment('total');

                        return self::queued($companyId, $job);
                    }
                } finally {
                    $lock->release();
                }
            }
        }
        $job = BulkLane::submit($companyId, self::TYPE, [$item], [],
            ['internal' => true, 'origin' => Origin::TELECALLER_SYNC, 'bulk_batch_id' => $batchId, 'source' => 'telecaller']);

        return self::queued($companyId, $job);
    }

    private static function queued(int $companyId, BulkJob $job): array
    {
        return ['status' => TelecallerEvent::PROCESSED, 'message' => 'Catch-up event queued in the bulk lane (job '.$job->uuid.').', 'lead_id' => null, 'admin_id' => $companyId];
    }

    public function validate(array $params, array $items, int $companyId): void {}

    public function run(BulkJob $job, User $admin, Collection $items, Closure $record): void
    {
        self::$running = true;
        try {
            foreach ($items as $item) {
                $envelope = (array) ($item->payload['envelope'] ?? []);
                $log = TelecallerEvent::query()->where('event_id', (string) ($item->payload['event_id'] ?? ''))->first();
                try {
                    $result = (new Receiver($envelope))->handle();
                    $log?->fill(['status' => $result['status'], 'message' => mb_substr((string) $result['message'], 0, 500) ?: null, 'lead_id' => $result['lead_id']])->save();
                    $record($item->seq, true, ['status' => $result['status'], 'lead_id' => $result['lead_id']]);
                } catch (Refusal $e) {
                    $log?->fill(['status' => TelecallerEvent::FAILED, 'message' => mb_substr($e->getMessage(), 0, 500)])->save();
                    $record($item->seq, false, null, $e->getMessage());
                } catch (\Throwable $e) {
                    $log?->fill(['status' => TelecallerEvent::FAILED, 'message' => mb_substr('Error: '.$e->getMessage(), 0, 500)])->save();
                    $record($item->seq, false, null, $e->getMessage());
                }
            }
        } finally {
            self::$running = false;
        }
    }
}
