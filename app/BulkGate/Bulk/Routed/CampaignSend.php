<?php

namespace App\BulkGate\Bulk\Routed;

use App\BulkGate\Bulk\BulkLane;
use App\BulkGate\Bulk\Handlers\JobHandler;
use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;

/**
 * Bulk SMS / WhatsApp / email campaigns in the bulk lane (company setting bulk_lane.bulk_messages).
 *
 * Without the setting a campaign start queues one job per recipient, as before. With it, the
 * same per-recipient jobs become the items of one lane job and run 50 at a time, taking turns
 * with other companies. Each item is the existing job object, encrypted at rest; it runs its
 * own handle(), so sending, logging and the campaign's counts (refreshCounts) are unchanged
 * and the progress screen works as before.
 */
class CampaignSend implements JobHandler
{
    public const TYPE = 'campaign_send';

    /**
     * @param  iterable<int>  $recipientIds
     * @param  Closure(int):object  $make  builds the queued job for one recipient
     */
    public static function queue(int $companyId, iterable $recipientIds, Closure $make, ?int $userId = null): ?BulkJob
    {
        $ids = collect($recipientIds)->map(fn ($id) => (int) $id)->values();
        if ($ids->isEmpty()) {
            return null;
        }
        if (! Flags::bulkLane($companyId, 'bulk_messages')) {
            foreach ($ids as $id) {
                dispatch($make($id));
            }

            return null;
        }

        return BulkLane::submit($companyId, self::TYPE,
            $ids->map(fn ($id) => ['recipient_id' => $id, 'job' => Crypt::encryptString(serialize($make($id)))])->all(),
            [], ['internal' => true, 'origin' => Origin::BULK_ACTION, 'bulk_batch_id' => Origin::bulkBatchId() ?? Origin::newBatchId(),
                'source' => 'ui', 'created_by' => $userId]);
    }

    public function validate(array $params, array $items, int $companyId): void {}

    public function run(BulkJob $job, User $admin, Collection $items, Closure $record): void
    {
        foreach ($items as $item) {
            $queued = null;
            try {
                $queued = unserialize(Crypt::decryptString((string) $item->payload['job']));
                app()->call([$queued, 'handle']);
                $record($item->seq, true, ['recipient_id' => $item->payload['recipient_id'] ?? null]);
            } catch (\Throwable $e) {
                if ($queued && method_exists($queued, 'failed')) {
                    try {
                        $queued->failed($e);
                    } catch (\Throwable) {
                    }
                }
                $record($item->seq, false, ['recipient_id' => $item->payload['recipient_id'] ?? null], $e->getMessage());
            }
        }
    }
}
