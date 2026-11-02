<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One vacation period taken by a pipeline. See PipelineVacationService for the
 * pause/resume flow that writes these rows.
 */
class PipelineVacation extends Model
{
    use HasFactory;

    protected $fillable = [
        'pipeline_id',
        'paused_at',
        'resumed_at',
        'paused_by',
        'resumed_by',
        'shifted_days',
        'note',
    ];

    protected $casts = [
        'paused_at'  => 'datetime',
        'resumed_at' => 'datetime',
    ];

    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class, 'pipeline_id');
    }

    public function pausedBy()
    {
        return $this->belongsTo(User::class, 'paused_by');
    }

    public function resumedBy()
    {
        return $this->belongsTo(User::class, 'resumed_by');
    }

    /** The vacation that has not ended yet — at most one per pipeline. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resumed_at');
    }

    /**
     * Whole days this vacation has run, measured on day boundaries so a pause
     * and resume inside the same day shifts nothing. This is the amount every
     * follow-up in the pipeline moves forward when the vacation ends.
     */
    public function daysElapsed(): int
    {
        return (int) $this->paused_at->startOfDay()->diffInDays(now()->startOfDay());
    }
}
