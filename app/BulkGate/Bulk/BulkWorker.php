<?php

namespace App\BulkGate\Bulk;

use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Bulk\Models\BulkJobItem;
use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Origin;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Works off bulk lane jobs (run by bulk:work). Each round every company with open jobs gets
 * one chunk of its best job (highest priority, least recently served), oldest-served company
 * first. A chunk runs inside the job's origin and bulk batch, so its changes are tagged and
 * summed up like any other bulk work. Items are marked one by one as they finish, so a
 * restarted worker resumes at the first pending item; an item tried 3 times is failed.
 */
class BulkWorker
{
    private const SERVED_KEY = 'bulkgate:bulk_lane:last_served';

    private const MAX_ATTEMPTS = 3;

    public function __construct(private Throttle $throttle) {}

    /** One round over the companies. @return array{chunks:int, items:int, pause:int} */
    public function round(): array
    {
        $served = (array) Cache::get(self::SERVED_KEY, []);
        $jobs = BulkJob::query()->whereIn('status', BulkJob::OPEN)
            ->orderByDesc('priority')->orderByRaw('last_served_at IS NOT NULL')->orderBy('last_served_at')->orderBy('id')
            ->limit(500)->get()
            ->unique('company_id')                                   // each company's best job
            ->sortBy(fn ($j) => $served[$j->company_id] ?? 0)->values();

        $chunks = 0;
        $items = 0;
        $pause = 0;
        foreach ($jobs as $job) {
            if ($this->throttle->globalExhausted()) {
                break;
            }
            $size = $this->throttle->chunkSize();
            if (! $this->throttle->take((int) $job->company_id, $size)) {
                continue;                                            // this company's minute is used up
            }
            $started = hrtime(true);
            $n = $this->chunk($job, $size);
            $served[$job->company_id] = microtime(true);
            if ($n > 0) {
                $chunks++;
                $items += $n;
                $pause = max($pause, $this->throttle->afterChunk((int) round((hrtime(true) - $started) / 1_000_000)));
            }
        }
        Cache::put(self::SERVED_KEY, array_slice($served, -5000, null, true), 86400);

        return ['chunks' => $chunks, 'items' => $items, 'pause' => $pause];
    }

    /** Run up to $size items of $job; returns how many were handled. */
    public function chunk(BulkJob $job, int $size): int
    {
        $lock = Cache::lock('bulkgate:bulk_job:'.$job->id, 600);
        if (! $lock->get()) {
            return 0;                                                // another worker has it
        }
        try {
            $job->refresh();
            if (! in_array($job->status, BulkJob::OPEN, true)) {
                return 0;
            }
            $items = BulkJobItem::query()->where('bulk_job_id', $job->id)->where('status', BulkJobItem::PENDING)
                ->orderBy('seq')->limit($size)->get();
            if ($items->isEmpty()) {
                $this->finish($job);

                return 0;
            }
            $job->forceFill(['status' => BulkJob::RUNNING, 'started_at' => $job->started_at ?? now(), 'last_served_at' => now()])->save();

            // Give up on items that keep crashing the chunk.
            $tired = $items->filter(fn ($i) => $i->attempts >= self::MAX_ATTEMPTS);
            if ($tired->isNotEmpty()) {
                BulkJobItem::query()->whereIn('id', $tired->pluck('id'))
                    ->update(['status' => BulkJobItem::FAILED, 'error' => 'Gave up after '.self::MAX_ATTEMPTS.' tries.', 'updated_at' => now()]);
                $items = $items->diff($tired);
            }
            BulkJobItem::query()->whereIn('id', $items->pluck('id'))->increment('attempts');

            $admin = User::find($job->company_id);
            $record = function (int $seq, bool $ok, ?array $result = null, ?string $error = null) use ($job) {
                BulkJobItem::query()->where('bulk_job_id', $job->id)->where('seq', $seq)->where('status', BulkJobItem::PENDING)->update([
                    'status' => $ok ? BulkJobItem::DONE : BulkJobItem::FAILED,
                    'result' => $result === null ? null : json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                    'error' => $error === null ? null : mb_substr($error, 0, 1000),
                    'updated_at' => now(),
                ]);
            };

            if (! $admin) {
                foreach ($items as $i) {
                    $record($i->seq, false, null, 'The account no longer exists.');
                }
            } elseif ($items->isNotEmpty()) {
                try {
                    Origin::run($job->origin, $job->bulk_batch_id,
                        fn () => BulkLane::handler($job->type)->run($job, $admin, $items, $record));
                } catch (\Throwable $e) {
                    // Items already marked stay marked; the rest are tried again next round.
                    Log::warning('[bulk lane] chunk of job '.$job->uuid.' failed: '.$e->getMessage());
                    $job->forceFill(['error' => mb_substr($e->getMessage(), 0, 1000)])->save();
                }
            }

            $this->recount($job);
            if (! BulkJobItem::query()->where('bulk_job_id', $job->id)->where('status', BulkJobItem::PENDING)->exists()) {
                $this->finish($job);
            }

            return $items->count() + $tired->count();
        } finally {
            $lock->release();
        }
    }

    private function recount(BulkJob $job): void
    {
        $counts = BulkJobItem::query()->where('bulk_job_id', $job->id)
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $job->forceFill([
            'done_count' => (int) ($counts[BulkJobItem::DONE] ?? 0),
            'failed_count' => (int) ($counts[BulkJobItem::FAILED] ?? 0),
        ])->save();
    }

    /** No items left: done (or failed when nothing succeeded), then job.completed / job.failed. */
    private function finish(BulkJob $job): void
    {
        $this->recount($job);
        $failed = $job->total > 0 && $job->done_count === 0 && $job->failed_count > 0;
        $job->forceFill(['status' => $failed ? BulkJob::FAILED : BulkJob::DONE, 'finished_at' => now()])->save();

        try {
            // No bulk batch on the event itself: summary-mode webhooks still get it.
            Origin::run($job->origin, null, fn () => ChangeLog::record((int) $job->company_id,
                $failed ? 'job.failed' : 'job.completed', 'job', (int) $job->id, null,
                ['job' => $job->present() + BulkLane::resultUrl($job)]));
        } catch (\Throwable $e) {
            Log::warning('[bulk lane] could not record the end of job '.$job->uuid.': '.$e->getMessage());
        }
    }
}
