<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Followup extends Model
{
    use HasFactory;

    /** Made by an "Auto call follow-ups" rule. */
    public const SOURCE_RULE = 'rule';

    /** A retry after "no answer". It survives a stage change. */
    public const SOURCE_RETRY = 'rule_retry';

    /** A scheduled call (or next follow-up date) that came from the Telecaller app. */
    public const SOURCE_TELECALLER = 'telecaller';

    /** The morning call-back after a night call that a Telecaller phone answered by itself (App\Telecaller\Services\NightCall). */
    public const SOURCE_NIGHT = 'night_ai';

    /** Statuses that still need somebody to act. */
    public const OPEN = ['pending', 'in_progress'];

    /**
     * Call outcomes (the name chosen in the report, any case) that mean the call went out and was not answered. The same
     * words App\Telecaller\Models\TelecallerSetting uses to find a "not answered" stage; 'No answer' is what the auto
     * retry rule writes (App\CallFollowups\Services\Planner::NO_ANSWER). Outcome types are only names a company makes up,
     * so a name outside this list (say "Not Reachable") is not counted.
     */
    public const NOT_ANSWERED_OUTCOMES = ['cnr', 'call not received', 'not received', 'no answer', 'not answered'];

    protected $fillable = [
        'lead_id',
        'stage_id',
        'type',
        'followup_date',
        'title',
        'description',
        'ai_notes',
        'link',
        'priority',
        'status',
        'is_manual',
        'source',
        'rule_id',
        'attempt_no',
        'assigned_to',
        'assigned_by',
        'assign_reason',
        'parent_followup_id',
        'completed_at',
        'created_by',
    ];

    protected $casts = [
        'followup_date' => 'datetime',
        'is_manual' => 'boolean',
        'attempt_no' => 'integer',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function stage()
    {
        return $this->belongsTo(PiplelineStages::class, 'stage_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function parentFollowup()
    {
        return $this->belongsTo(Followup::class, 'parent_followup_id');
    }

    /**
     * The follow-ups a stage's ladder owns: not booked by hand, not made by a rule, not from Telecaller.
     * Template and stage removal may delete these; they must leave everything else alone.
     */
    public function scopeStageLadder(Builder $query): Builder
    {
        return $query->where('is_manual', false)->whereNull('source');
    }

    /** Still waiting for a call. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }

    /** "today" follow-ups are in_progress, later ones pending. */
    /**
     * The text to pre-fill when a person sends this WhatsApp follow-up from their phone. Only the ones an auto rule booked
     * carry one (their description IS the message); on a stage-ladder or hand-made follow-up the description is a note
     * for the team, which must never end up in a customer's chat. Null: the phone opens the chat with a plain greeting.
     */
    public function whatsappMessage(): ?string
    {
        if ($this->type !== 'whatsapp' || $this->source !== self::SOURCE_RULE) {
            return null;
        }

        return trim((string) $this->description) !== '' ? (string) $this->description : null;
    }

    public static function statusFor(Carbon $due): string
    {
        return $due->isToday() ? 'in_progress' : 'pending';
    }

    /**
     * What a follow-up passes on to the one that replaces it (a reschedule, a retry, the nightly
     * carry-over of a missed one): who it is for and where it came from.
     */
    public function carriedOver(): array
    {
        return [
            'is_manual' => $this->is_manual,
            'source' => $this->source,
            'rule_id' => $this->rule_id,
            'attempt_no' => $this->attempt_no,
            'assigned_to' => $this->assigned_to,
            'assigned_by' => $this->assigned_by,
            'assign_reason' => $this->assign_reason,
        ];
    }
}
