<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One reported outcome against a lead.
 *
 * Two things produce a report: completing a call/WhatsApp followup, and a user
 * logging one directly from the lead panel with no followup behind it. Both
 * land here so "the reports for this lead" is a single ordered query.
 */
class FollowupReport extends Model
{
    use HasFactory;

    public const CHANNEL_CALL     = 'call';
    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const CHANNELS = [self::CHANNEL_CALL, self::CHANNEL_WHATSAPP];

    /** Produced by completing a followup. */
    public const SOURCE_FOLLOWUP = 'followup';
    /** Logged straight against the lead. */
    public const SOURCE_MANUAL   = 'manual';

    protected $fillable = [
        'followup_id',
        'lead_id',
        'outcome_type',
        'channel',
        'source',
        'report_note',
        'reported_at',
        'created_by',
    ];

    protected $casts = [
        'reported_at' => 'datetime',
    ];

    public function followup()
    {
        return $this->belongsTo(Followup::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Every report for a lead, newest first, ordered by when the interaction
     * happened rather than when the row was written — a manual report can be
     * backdated, so created_at is the wrong clock to read.
     */
    public function scopeTimelineForLead($query, int $leadId)
    {
        return $query->where('lead_id', $leadId)
            ->orderByRaw('COALESCE(reported_at, created_at) DESC')
            ->orderByDesc('id');
    }

    public function scopeChannel($query, string $channel)
    {
        return $query->where('channel', $channel);
    }
}
