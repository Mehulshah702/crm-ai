<?php

namespace App\Telecaller\Models;

use App\Models\Pipeline;
use App\Models\PiplelineStages;
use Illuminate\Database\Eloquent\Model;

/**
 * One workspace's Telecaller settings: where new leads go and which stage each call result or
 * Telecaller lead status moves a lead to. Rules point at a stage of the master pipeline (or any
 * pipeline); the Receiver maps it onto the same stage in the lead's own pipeline.
 */
class TelecallerSetting extends Model
{
    protected $fillable = ['admin_id', 'enabled', 'pipeline_id', 'new_lead_stage_id', 'default_assignee_id', 'stage_rules',
        'push_leads', 'lead_status_map',
        'night_ai', 'night_settings', 'night_pushed_at', 'night_push_error'];

    protected $casts = ['enabled' => 'boolean', 'stage_rules' => 'array', 'push_leads' => 'boolean', 'lead_status_map' => 'array',
        'night_ai' => 'boolean', 'night_settings' => 'array', 'night_pushed_at' => 'datetime'];

    /** What a rule can react to, grouped as on the settings page. Keys match Telecaller's lists. */
    public const TRIGGERS = [
        'Night answering' => [
            'night_ai' => 'A phone answered a night call by itself (the caller got the recorded greeting)',
        ],
        'Every call' => [
            'call:answered' => 'Call answered (no result chosen)',
            'call:not_answered' => 'Call not answered',
        ],
        'Call result chosen after the call' => [
            'outcome:interested' => 'Interested',
            'outcome:call_back' => 'Call back',
            'outcome:not_interested' => 'Not interested',
            'outcome:no_answer' => 'No answer',
            'outcome:busy' => 'Busy',
            'outcome:switched_off' => 'Switched off',
            'outcome:wrong_number' => 'Wrong number',
            'outcome:converted' => 'Converted',
            'outcome:other' => 'Other',
        ],
        'Lead status set in Telecaller' => [
            'status:new' => 'New',
            'status:contacted' => 'Contacted',
            'status:interested' => 'Interested',
            'status:follow_up' => 'Follow-up',
            'status:converted' => 'Converted',
            'status:lost' => 'Lost',
        ],
    ];

    /**
     * First stage name that matches, per trigger, for a workspace that has not set its rules yet.
     * "Only forward" stops a later, weaker result pulling a lead back (an unanswered call never
     * moves a customer back to "Call not received"); a lost lead may move back.
     */
    private const DEFAULTS = [
        'call:answered' => [['initial contact', 'contacted', 'contact made', 'connected'], true],
        'call:not_answered' => [['cnr', 'call not received', 'not received', 'no answer', 'not answered'], true],
        'outcome:interested' => [['discussion', 'interested', 'qualified', 'negotiation'], true],
        'outcome:call_back' => [['follow-up', 'follow up', 'followup', 'call back', 'callback'], true],
        'outcome:not_interested' => [['not interested', 'lost', 'closed lost', 'junk'], false],
        'outcome:no_answer' => [['cnr', 'call not received', 'not received', 'no answer', 'not answered'], true],
        'outcome:busy' => [['cnr', 'call not received', 'not received', 'no answer', 'not answered'], true],
        'outcome:switched_off' => [['cnr', 'call not received', 'not received', 'no answer', 'not answered'], true],
        'outcome:wrong_number' => [['wrong number', 'junk', 'invalid', 'not interested', 'lost'], false],
        'outcome:converted' => [['order started', 'won', 'converted', 'closed won', 'order', 'customer'], true],
        'status:contacted' => [['initial contact', 'contacted', 'contact made', 'connected'], true],
        'status:interested' => [['discussion', 'interested', 'qualified', 'negotiation'], true],
        'status:follow_up' => [['follow-up', 'follow up', 'followup', 'call back', 'callback'], true],
        'status:converted' => [['order started', 'won', 'converted', 'closed won', 'order', 'customer'], true],
        'status:lost' => [['not interested', 'lost', 'closed lost', 'junk'], false],
    ];

    public static function forAdmin(int $adminId): self
    {
        $setting = self::firstOrCreate(['admin_id' => $adminId], ['enabled' => true]);
        if ($setting->stage_rules === null) {
            $setting->update(['stage_rules' => self::defaultRules($adminId)]);
        }

        return $setting;
    }

    /** Matches the default stage names against the workspace's master pipeline (or first pipeline). */
    public static function defaultRules(int $adminId): array
    {
        $pipeline = self::rulePipeline($adminId);
        $stages = $pipeline ? PiplelineStages::where('pipeline_id', $pipeline->id)->orderBy('position')->get(['id', 'name']) : collect();
        $rules = [];
        foreach (self::DEFAULTS as $trigger => [$names, $forwardOnly]) {
            foreach ($names as $name) {
                $stage = $stages->first(fn ($s) => mb_strtolower(trim($s->name)) === $name);
                if ($stage) {
                    $rules[$trigger] = ['stage_id' => $stage->id, 'forward_only' => $forwardOnly];
                    break;
                }
            }
        }

        return $rules;
    }

    /** The pipeline whose stages the rules pick from: the master pipeline, else the first one. */
    public static function rulePipeline(int $adminId): ?Pipeline
    {
        return Pipeline::where('admin_id', $adminId)->orderByDesc('is_master')->orderBy('id')->first();
    }

    /** @return array{stage_id: int, forward_only: bool}|null */
    public function rule(string $trigger): ?array
    {
        $rule = $this->stage_rules[$trigger] ?? null;

        return $rule && ! empty($rule['stage_id'])
            ? ['stage_id' => (int) $rule['stage_id'], 'forward_only' => (bool) ($rule['forward_only'] ?? true)]
            : null;
    }
}
