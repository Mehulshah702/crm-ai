<?php

namespace App\CallFollowups\Models;

use App\Models\Followup;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Model;

/** Every decision the planner made: a follow-up booked, a dry run, or why it did nothing. */
class CallFollowupPlanLog extends Model
{
    public const CREATED = 'created';
    public const DRY_RUN = 'dry_run';
    public const SKIPPED = 'skipped';

    public const UPDATED_AT = null;

    protected $table = 'call_followup_plan_log';

    protected $fillable = [
        'admin_id', 'rule_id', 'lead_id', 'followup_id', 'trigger', 'trigger_key',
        'outcome', 'reason', 'assignee_id', 'details',
    ];

    protected $casts = ['details' => 'array'];

    public function rule()
    {
        return $this->belongsTo(CallFollowupRule::class, 'rule_id');
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class)->withoutGlobalScopes()->withTrashed();
    }

    public function followup()
    {
        return $this->belongsTo(Followup::class);
    }
}
