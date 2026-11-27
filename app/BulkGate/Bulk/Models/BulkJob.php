<?php

namespace App\BulkGate\Bulk\Models;

use Illuminate\Database\Eloquent\Model;

/** A bulk lane job. */
class BulkJob extends Model
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const PAUSED = 'paused';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const OPEN = [self::QUEUED, self::RUNNING];

    protected $table = 'bulk_jobs';

    protected $guarded = ['id'];

    protected $casts = [
        'params' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'last_served_at' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(BulkJobItem::class, 'bulk_job_id');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::DONE, self::FAILED, self::CANCELLED], true);
    }

    /** What bulk_status / job.completed show. */
    public function present(): array
    {
        $pending = max(0, $this->total - $this->done_count - $this->failed_count);
        $elapsed = $this->started_at ? max(1, now()->diffInSeconds($this->finished_at ?? now())) : null;
        $handled = $this->done_count + $this->failed_count;

        return [
            'job_id' => $this->uuid,
            'type' => $this->type,
            'status' => $this->status,
            'total' => (int) $this->total,
            'done' => (int) $this->done_count,
            'failed' => (int) $this->failed_count,
            'pending' => $this->status === self::CANCELLED ? 0 : $pending,
            'percent' => $this->total > 0 ? round(100 * $handled / $this->total, 1) : 100.0,
            'eta_seconds' => (! $this->isFinished() && $elapsed && $handled > 0) ? (int) ceil($elapsed / $handled * $pending) : null,
            'origin' => $this->origin,
            'bulk_batch_id' => $this->bulk_batch_id,
            'source' => $this->source,
            'error' => $this->error,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'started_at' => optional($this->started_at)->toIso8601String(),
            'finished_at' => optional($this->finished_at)->toIso8601String(),
        ];
    }
}
