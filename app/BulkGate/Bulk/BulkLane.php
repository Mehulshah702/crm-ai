<?php

namespace App\BulkGate\Bulk;

use App\BulkGate\Bulk\Handlers\CreateNotes;
use App\BulkGate\Bulk\Handlers\ImportContacts;
use App\BulkGate\Bulk\Handlers\JobHandler;
use App\BulkGate\Bulk\Handlers\ReadLeads;
use App\BulkGate\Bulk\Handlers\UpdateLeads;
use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Bulk\Models\BulkJobItem;
use App\BulkGate\Origin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The bulk lane (bulk gate, part 5): big jobs go in here and are worked off 50 items at a
 * time by bulk:work, taking turns between companies, within per-minute caps and slowing
 * down when live traffic needs the room.
 */
class BulkLane
{
    /** Job types open to bulk_submit. */
    public const TYPES = [
        'read_leads' => ReadLeads::class,
        'create_notes' => CreateNotes::class,
        'update_leads' => UpdateLeads::class,
        'import_contacts' => ImportContacts::class,
    ];

    /** Internal types (existing bulk processes routed into the lane); registered by step 8b. */
    private static array $internal = [];

    public static function registerType(string $type, string $handler): void
    {
        self::$internal[$type] = $handler;
    }

    public static function handler(string $type): JobHandler
    {
        $class = self::TYPES[$type] ?? self::$internal[$type] ?? null;
        if (! $class) {
            throw new InvalidArgumentException("Unknown job type \"{$type}\". Known: ".implode(', ', array_keys(self::TYPES)).'.');
        }

        return app($class);
    }

    /**
     * Queue a job. Validates everything up front, so a bad job is refused rather than failing later.
     *
     * @throws InvalidArgumentException
     */
    public static function submit(int $companyId, string $type, array $items, array $params = [], array $options = []): BulkJob
    {
        $internal = (bool) ($options['internal'] ?? false);
        if (! $internal && ! isset(self::TYPES[$type])) {
            throw new InvalidArgumentException('type must be one of: '.implode(', ', array_keys(self::TYPES)).'.');
        }
        $handler = self::handler($type);
        $items = array_values($items);
        $max = (int) config('bulkgate.bulk_lane.max_items_per_job', 10000);
        if ($items === []) {
            throw new InvalidArgumentException('items is empty.');
        }
        if (count($items) > $max) {
            throw new InvalidArgumentException("At most {$max} items per job; split it into several jobs.");
        }
        $open = BulkJob::query()->where('company_id', $companyId)->whereIn('status', BulkJob::OPEN)->count();
        if (! $internal && $open >= (int) config('bulkgate.bulk_lane.max_open_jobs_per_company', 20)) {
            throw new InvalidArgumentException("This account already has {$open} jobs waiting or running; wait for some to finish.");
        }
        $handler->validate($params, $items, $companyId);

        return DB::transaction(function () use ($companyId, $type, $items, $params, $options) {
            // An import job is an import; everything else is a bulk action (unless the caller says).
            $origin = (string) ($options['origin'] ?? ($type === 'import_contacts' ? Origin::IMPORT : Origin::BULK_ACTION));
            $job = BulkJob::create([
                'uuid' => (string) Str::uuid(),
                'company_id' => $companyId,
                'type' => $type,
                'params' => $params,
                'status' => BulkJob::QUEUED,
                'total' => count($items),
                'priority' => max(1, min(9, (int) ($options['priority'] ?? 5))),
                'origin' => in_array($origin, Origin::ALL, true) ? $origin : Origin::BULK_ACTION,
                'bulk_batch_id' => (string) ($options['bulk_batch_id'] ?? Origin::newBatchId()),
                'source' => (string) ($options['source'] ?? 'api'),
                'created_by' => $options['created_by'] ?? null,
            ]);
            $now = now();
            foreach (array_chunk($items, 500, true) as $chunk) {
                $rows = [];
                foreach ($chunk as $seq => $payload) {
                    $rows[] = ['bulk_job_id' => $job->id, 'seq' => $seq + 1, 'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                        'status' => BulkJobItem::PENDING, 'attempts' => 0, 'updated_at' => $now];
                }
                BulkJobItem::query()->insert($rows);
            }

            return $job;
        });
    }

    public static function find(int $companyId, string $uuid): ?BulkJob
    {
        return BulkJob::query()->where('company_id', $companyId)->where('uuid', $uuid)->first();
    }

    /** Cancel: waiting items are skipped; a chunk already running finishes. */
    public static function cancel(BulkJob $job): BulkJob
    {
        if ($job->isFinished()) {
            return $job;
        }
        DB::transaction(function () use ($job) {
            BulkJobItem::query()->where('bulk_job_id', $job->id)->where('status', BulkJobItem::PENDING)
                ->update(['status' => BulkJobItem::SKIPPED, 'error' => 'Cancelled', 'updated_at' => now()]);
            $job->forceFill(['status' => BulkJob::CANCELLED, 'finished_at' => now()])->save();
        });

        return $job->refresh();
    }

    /** A signed, expiring link to the job's results as JSONL (one line per item). */
    public static function resultUrl(BulkJob $job): array
    {
        $expires = now()->addHours(max(1, (int) config('bulkgate.bulk_lane.result_ttl_hours', 72)));

        return [
            'result_url' => URL::temporarySignedRoute('api.v2.bulk.result_file', $expires, ['uuid' => $job->uuid]),
            'expires_at' => $expires->toIso8601String(),
        ];
    }
}
