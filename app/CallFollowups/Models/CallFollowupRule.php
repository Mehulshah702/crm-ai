<?php

namespace App\CallFollowups\Models;

use App\Models\Lead;
use App\Models\PiplelineStages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One "Auto follow-ups" rule: when something happens to a lead, book a call or WhatsApp follow-up.
 * The rules in use are built in (is_system, written by Services\BuiltInRules); nobody writes them. See docs/call-followups.md.
 */
class CallFollowupRule extends Model
{
    public const NEW_LEAD = 'lead_created';
    public const ASSIGNED = 'lead_assigned';
    public const STAGE = 'stage_entered';
    public const NOT_ANSWERED = 'call_not_answered';
    public const IDLE = 'lead_idle';

    public const TRIGGERS = [
        self::NEW_LEAD => 'A new lead arrives',
        self::ASSIGNED => 'A lead is assigned or reassigned',
        self::STAGE => 'A lead enters a stage',
        self::NOT_ANSWERED => 'A call is not answered',
        self::IDLE => 'A lead has had no activity for some days',
    ];

    /** What the rule asks a person to do: place a call, or send a WhatsApp message (the same follow-up engine for both). */
    public const CALL = 'call';
    public const WHATSAPP = 'whatsapp';
    public const CHANNELS = [self::CALL => 'Call', self::WHATSAPP => 'WhatsApp'];

    /** Used when a WhatsApp rule has no message of its own. */
    public const DEFAULT_MESSAGE = 'Hello {{name}}, thank you for your interest. This is {{rep_name}}. How can I help you?';

    protected $table = 'call_followup_rules';

    protected $fillable = [
        'admin_id', 'name', 'trigger', 'channel', 'is_system', 'is_active', 'dry_run', 'activated_at',
        'pipeline_id', 'stage_id', 'source_id', 'priorities',
        'delay_minutes', 'business_hours', 'max_attempts', 'retry_delay_minutes', 'idle_days',
        'title', 'message', 'priority', 'daily_cap', 'created_by',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
        'dry_run' => 'boolean',
        'business_hours' => 'boolean',
        'activated_at' => 'datetime',
        'priorities' => 'array',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForTrigger(Builder $query, string $trigger): Builder
    {
        return $query->where('trigger', $trigger);
    }

    /** "call" or "whatsapp": the type of follow-up this rule books. Rules from before channels existed are calls. */
    public function type(): string
    {
        return $this->channel === self::WHATSAPP ? self::WHATSAPP : self::CALL;
    }

    public function isWhatsapp(): bool
    {
        return $this->type() === self::WHATSAPP;
    }

    public function channelLabel(): string
    {
        return self::CHANNELS[$this->type()];
    }

    /**
     * Does this lead fit the rule's filters? A rule on a master pipeline or stage also covers the
     * employee pipelines built from it (their stages point back through master_stage_id).
     */
    public function matches(Lead $lead): bool
    {
        if ((int) $lead->admin_id !== (int) $this->admin_id || $lead->status !== 'open') {
            return false;
        }

        $stage = $this->stage_id || $this->pipeline_id ? PiplelineStages::find($lead->stage_id) : null;
        $master = $stage && $stage->master_stage_id ? PiplelineStages::find($stage->master_stage_id) : null;

        if ($this->stage_id) {
            $stageIds = array_filter([(int) $lead->stage_id, (int) ($stage?->master_stage_id ?? 0)]);
            if (! in_array((int) $this->stage_id, $stageIds, true)) {
                return false;
            }
        }
        if ($this->pipeline_id) {
            $pipelineIds = array_filter([(int) $lead->pipeline_id, (int) ($master?->pipeline_id ?? 0)]);
            if (! in_array((int) $this->pipeline_id, $pipelineIds, true)) {
                return false;
            }
        }
        if ($this->source_id && (int) $lead->source_id !== (int) $this->source_id) {
            return false;
        }
        if (! empty($this->priorities) && ! in_array($lead->priority, $this->priorities, true)) {
            return false;
        }

        return true;
    }

    /**
     * The same filters as matches(), as SQL, so a sweep only loads leads the rule can apply to.
     * A rule on a master pipeline or stage covers the employee pipelines built from it.
     */
    public function filterLeads(Builder $leads): Builder
    {
        if ($this->stage_id) {
            $leads->whereIn('stage_id', PiplelineStages::where('id', $this->stage_id)->orWhere('master_stage_id', $this->stage_id)->select('id'));
        }
        if ($this->pipeline_id) {
            $mine = PiplelineStages::where('pipeline_id', $this->pipeline_id)->select('id');
            $leads->where(function ($q) use ($mine) {
                $q->where('pipeline_id', $this->pipeline_id)
                    ->orWhereIn('stage_id', PiplelineStages::whereIn('master_stage_id', $mine)->select('id'));
            });
        }
        if ($this->source_id) {
            $leads->where('source_id', $this->source_id);
        }
        if (! empty($this->priorities)) {
            $leads->whereIn('priority', $this->priorities);
        }

        return $leads;
    }

    public function triggerLabel(): string
    {
        return self::TRIGGERS[$this->trigger] ?? $this->trigger;
    }
}
