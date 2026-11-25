<?php

namespace App\CallFollowups\Services;

use App\CallFollowups\Models\CallFollowupPlanLog;
use App\CallFollowups\Models\CallFollowupRule;
use App\CallFollowups\Models\CallFollowupSetting;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Services\FollowupCompletion;
use App\Traits\FollowupAutomation;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Books call follow-ups from "Auto call follow-ups" rules. One entry point per thing that can happen
 * to a lead; each applies the active rules of the lead's company and writes every decision to
 * call_followup_plan_log. A rule's decision for a lead is made once: the log row claims it.
 * docs/call-followups.md.
 */
class Planner
{
    use FollowupAutomation;

    public const NO_ANSWER = 'No answer';

    /** True while the planner changes a lead itself, so the lead observer does not plan again. */
    public static bool $busy = false;

    public function __construct(private Assigner $assigner)
    {
    }

    // ----------------------------------------------------------------------------- entry points

    /** A lead was assigned, entered a stage, … : apply every active rule for $trigger. */
    public function run(string $trigger, Lead $lead): array
    {
        $rules = CallFollowupRule::active()->where('admin_id', $lead->admin_id)->forTrigger($trigger)->orderBy('id')->get();

        return $rules->map(fn ($rule) => $this->apply($rule, $lead, $trigger, $this->keyFor($trigger, $lead)))->filter()->values()->all();
    }

    /** Hook for LeadHistory::saved: an outgoing call that was not answered. */
    public static function fromHistory(LeadHistory $history): void
    {
        if ($history->action !== 'call_missed' || ! $history->lead_id || self::$busy) {
            return;
        }
        if (! $history->wasRecentlyCreated && ! $history->wasChanged('action')) {
            return;
        }
        try {
            app(self::class)->callNotAnswered($history);
        } catch (\Throwable $e) {
            Log::warning('Auto call follow-up retry failed for lead '.$history->lead_id.': '.$e->getMessage());
        }
    }

    /** One more attempt after a call that was not answered, or the end of the line. */
    public function callNotAnswered(LeadHistory $history): array
    {
        $lead = Lead::withoutGlobalScopes()->find($history->lead_id);
        if (! $lead || $lead->status !== 'open' || $this->pipelineIsPaused($lead)) {
            return [];
        }
        $out = [];
        // "Not answered" is about a phone call, so it only ever drives call rules.
        $rules = CallFollowupRule::active()->where('admin_id', $lead->admin_id)->forTrigger(CallFollowupRule::NOT_ANSWERED)
            ->where('channel', CallFollowupRule::CALL)->orderBy('id')->get();
        foreach ($rules as $rule) {
            if (! $rule->matches($lead)) {
                continue;
            }
            $key = ($rule->dry_run ? 'dry:' : '').'missed:'.$history->id;
            if ($this->claimed($rule, $lead, $key)) {
                continue;
            }

            $open = Followup::where('lead_id', $lead->id)->where('type', 'call')->open()
                ->whereIn('source', [Followup::SOURCE_RULE, Followup::SOURCE_RETRY])
                ->orderByDesc('followup_date')->first();
            $attempt = $open ? ((int) $open->attempt_no ?: 1) + 1 : 2;
            $settings = CallFollowupSetting::forAdmin((int) $lead->admin_id);

            if ($attempt > max(1, (int) $rule->max_attempts)) {
                $out[] = $this->finish($rule, $lead, $key, $open, 'No answer after '.$rule->max_attempts.' calls. Automatic follow-ups for this lead stop here.');
                continue;
            }

            $due = $this->due($rule, now()->addMinutes((int) $rule->retry_delay_minutes), $settings);
            // The same person tries again: whoever was meant to call, else whoever just called.
            $assignment = $open?->assigned_to
                ? new Assignment((int) $open->assigned_to, $open->assign_reason ?: 'Same person as the first call.', $open->assigned_by ?: 'auto')
                : ($history->user_id && $this->assigner->people((int) $lead->admin_id)->has((int) $history->user_id)
                    ? new Assignment((int) $history->user_id, 'The person who made the call that was not answered.', 'owner')
                    : $this->assigner->pick($lead, $settings));

            if ($rule->dry_run) {
                $out[] = $this->log($rule, $lead, $rule->trigger, $key, CallFollowupPlanLog::DRY_RUN, 'Would retry (attempt '.$attempt.') on '.$due->format('j M g:i A').'.', $assignment, null, ['due' => $due->toIso8601String(), 'attempt' => $attempt]);
                continue;
            }

            $decision = DB::transaction(function () use ($rule, $lead, $key, $open, $attempt, $due, $assignment, $history) {
                if (! ($claim = $this->claim($rule, $lead, $rule->trigger, $key))) {
                    return null;
                }
                $title = $this->resolveFollowupVariables($lead, 'Call back {{name}} (attempt '.$attempt.')');
                $overrides = [
                    'source' => Followup::SOURCE_RETRY, 'rule_id' => $rule->id, 'attempt_no' => $attempt, 'title' => $title,
                    'assigned_to' => $assignment->userId, 'assigned_by' => $assignment->by, 'assign_reason' => $assignment->reason,
                ];
                if ($open) {
                    $next = app(FollowupCompletion::class)->complete($open, self::NO_ANSWER, 'The call was not answered. Retry booked for '.$due->format('j M g:i A').'.', $due, null, $overrides);
                } else {
                    $next = Followup::create($overrides + [
                        'lead_id' => $lead->id, 'stage_id' => $lead->stage_id, 'type' => 'call', 'followup_date' => $due,
                        'description' => 'The call was not answered. Retry booked by "'.$rule->name.'".',
                        'priority' => $rule->priority, 'status' => Followup::statusFor($due), 'created_by' => null,
                    ]);
                }
                $this->history($lead, $next, $rule, $assignment);

                return $this->settle($claim, $rule, $lead, $rule->trigger, CallFollowupPlanLog::CREATED, 'Retry (attempt '.$attempt.') booked for '.$due->format('j M g:i A').'.', $assignment, $next);
            });
            if ($decision) {
                $out[] = $decision;
            }
        }

        return array_values(array_filter($out));
    }

    /**
     * New leads: the leads created since each "new lead" rule was switched on (and not yet decided),
     * a limited number per run so a big import is worked through gradually, not all at once.
     * Run every minute by followups:plan. Catches leads from every source, including the ones
     * created by raw inserts that no model event ever sees.
     */
    public function sweepNewLeads(): int
    {
        $handled = 0;
        $paused = Pipeline::pausedIds();
        $rules = CallFollowupRule::active()->forTrigger(CallFollowupRule::NEW_LEAD)->orderBy('id')->get()->groupBy('admin_id');

        foreach ($rules as $adminId => $adminRules) {
            $cap = max(1, (int) CallFollowupSetting::forAdmin((int) $adminId)->per_run_cap);
            $left = $cap;
            foreach ($adminRules as $rule) {
                if ($left <= 0) {
                    break;
                }
                $since = max($rule->activated_at ?? now(), now()->subDay());
                $key = ($rule->dry_run ? 'dry:' : '').'lead_created';

                $leads = $rule->filterLeads(Lead::where('admin_id', $adminId)->where('status', 'open'))
                    ->where('created_at', '>=', $since)->where('created_at', '<=', now()->subSeconds(20))
                    ->when($paused, fn ($q) => $q->whereNotIn('pipeline_id', $paused))
                    ->whereNotExists(function ($q) use ($rule, $key) {
                        $q->select(DB::raw(1))->from('call_followup_plan_log')
                            ->where('rule_id', $rule->id)->where('trigger_key', $key)
                            ->whereColumn('call_followup_plan_log.lead_id', 'leads.id');
                    })
                    ->orderBy('id')->limit($left)->get();

                foreach ($leads as $lead) {
                    $this->apply($rule, $lead, CallFollowupRule::NEW_LEAD, 'lead_created');
                    $handled++;
                    $left--;
                }
            }
        }

        return $handled;
    }

    /** Idle leads: no activity for the rule's number of days. Run once a day by followups:plan --idle. */
    public function sweepIdleLeads(): int
    {
        $handled = 0;
        $paused = Pipeline::pausedIds();
        $rules = CallFollowupRule::active()->forTrigger(CallFollowupRule::IDLE)->whereNotNull('idle_days')->orderBy('id')->get();

        // Every rule's idle leads are found BEFORE any rule books anything: a booked follow-up writes a timeline entry on the lead
        // (and is an open follow-up), which the queries below read as "not idle", so a rule that ran second would never fire.
        // It does not touch last_activity_at, though: only the customer's and the team's own doing moves a lead up the board.
        $batches = [];
        foreach ($rules as $rule) {
            $cutoff = now()->subDays(max(1, (int) $rule->idle_days));
            $key = ($rule->dry_run ? 'dry:' : '').'idle:'.now()->toDateString();
            $cap = max(1, (int) CallFollowupSetting::forAdmin((int) $rule->admin_id)->per_run_cap) * 4;

            $leads = $rule->filterLeads(Lead::where('admin_id', $rule->admin_id)->where('status', 'open'))
                ->where('created_at', '<', $cutoff)
                ->where(fn ($q) => $q->whereNull('last_activity_at')->orWhere('last_activity_at', '<', $cutoff))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('lead_histories')
                    ->whereColumn('lead_histories.lead_id', 'leads.id')->where('lead_histories.created_at', '>=', $cutoff))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('followups')
                    ->whereColumn('followups.lead_id', 'leads.id')->where('followups.type', $rule->type())->whereIn('followups.status', Followup::OPEN))
                ->when($paused, fn ($q) => $q->whereNotIn('pipeline_id', $paused))
                ->orderBy('id')->limit($cap)->get();

            $batches[] = [$rule, $key, $leads];
        }

        foreach ($batches as [$rule, $key, $leads]) {
            foreach ($leads as $lead) {
                // Read again: an earlier rule of this sweep may just have given the lead its owner.
                if (! ($current = $lead->fresh())) {
                    continue;
                }
                $this->apply($rule, $current, CallFollowupRule::IDLE, $key);
                $handled++;
            }
        }

        return $handled;
    }

    // ------------------------------------------------------------------------------- one decision

    /**
     * @param  string  $key  what makes this decision unique for the lead, e.g. "lead_created" or "stage:12:2026-11-24"
     * @return array|null the decision, or null when the rule does not apply or was decided before
     */
    public function apply(CallFollowupRule $rule, Lead $lead, string $trigger, string $key): ?array
    {
        if ($lead->status !== 'open' || ! $rule->matches($lead) || $this->pipelineIsPaused($lead)) {
            return null;
        }
        $key = ($rule->dry_run && ! str_starts_with($key, 'dry:') ? 'dry:' : '').$key;
        if ($this->claimed($rule, $lead, $key)) {
            return null;
        }
        $settings = CallFollowupSetting::forAdmin((int) $lead->admin_id);
        $type = $rule->type();                         // "call" or "whatsapp": every guard below is per channel
        $label = $type === CallFollowupRule::WHATSAPP ? 'WhatsApp' : 'call';

        // A lead that arrived because somebody already spoke with the customer (a call from the Telecaller app
        // creates the lead) does not need a "first call"; one somebody already messaged does not need a first WhatsApp.
        if ($trigger === CallFollowupRule::NEW_LEAD && $type === CallFollowupRule::CALL
            && LeadHistory::where('lead_id', $lead->id)->where('action', 'call_answered')->exists()) {
            return $this->log($rule, $lead, $trigger, $key, CallFollowupPlanLog::SKIPPED, 'A call with this customer already connected.');
        }
        if ($trigger === CallFollowupRule::NEW_LEAD && $type === CallFollowupRule::WHATSAPP && $this->recentlyMessaged($lead)) {
            return $this->log($rule, $lead, $trigger, $key, CallFollowupPlanLog::SKIPPED, 'A WhatsApp message was already sent to this customer lately.');
        }

        // A lead already waiting for this kind of follow-up does not need another.
        if (Followup::where('lead_id', $lead->id)->where('type', $type)->open()->exists()) {
            return $this->log($rule, $lead, $trigger, $key, CallFollowupPlanLog::SKIPPED, 'The lead already has an open '.$label.' follow-up.');
        }
        $today = Followup::where('lead_id', $lead->id)->where('type', $type)->whereIn('source', [Followup::SOURCE_RULE, Followup::SOURCE_RETRY])
            ->where('created_at', '>=', now()->startOfDay())->count();
        if ($today >= max(1, (int) $rule->daily_cap)) {
            return $this->log($rule, $lead, $trigger, $key, CallFollowupPlanLog::SKIPPED, 'Daily limit of '.$rule->daily_cap.' automatic follow-ups for this lead reached.');
        }

        $due = $this->due($rule, now()->addMinutes((int) $rule->delay_minutes), $settings);
        $assignment = $this->assigner->pick($lead, $settings);

        if ($rule->dry_run) {
            return $this->log($rule, $lead, $trigger, $key, CallFollowupPlanLog::DRY_RUN,
                'Would book a '.$label.' for '.$due->format('j M g:i A').' for '.($assignment->userId ? 'user #'.$assignment->userId : 'nobody').'. '.$assignment->reason,
                $assignment, null, ['due' => $due->toIso8601String()]);
        }

        return DB::transaction(function () use ($rule, $lead, $trigger, $key, $due, $assignment, $settings, $type) {
            // Claim the decision first: of two overlapping runs, only one gets past this line.
            if (! ($claim = $this->claim($rule, $lead, $trigger, $key))) {
                return null;
            }
            $whatsapp = $type === CallFollowupRule::WHATSAPP;
            $followup = Followup::create([
                'lead_id' => $lead->id,
                'stage_id' => $lead->stage_id,
                'type' => $type,
                'followup_date' => $due,
                'title' => $this->resolveFollowupVariables($lead, $rule->title ?: ($whatsapp ? 'WhatsApp {{name}}' : 'Call {{name}}')),
                // A WhatsApp follow-up carries the text to send; the rule that booked it is shown next to it (and in the lead's timeline).
                'description' => $whatsapp
                    ? $this->composeMessage($rule, $lead, $assignment)
                    : 'Booked automatically by "'.$rule->name.'" ('.$rule->triggerLabel().').',
                'priority' => $rule->priority ?: 'medium',
                'status' => Followup::statusFor($due),
                'source' => Followup::SOURCE_RULE,
                'rule_id' => $rule->id,
                'attempt_no' => 1,
                'assigned_to' => $assignment->userId,
                'assigned_by' => $assignment->by,
                'assign_reason' => $assignment->reason,
                'created_by' => null,
            ]);
            $this->giveLeadAnOwner($lead, $assignment, $settings);
            $this->history($lead, $followup, $rule, $assignment);

            return $this->settle($claim, $rule, $lead, $trigger, CallFollowupPlanLog::CREATED, 'Booked for '.$due->format('j M g:i A').'.', $assignment, $followup);
        });
    }

    // ----------------------------------------------------------------------------------- helpers

    private function keyFor(string $trigger, Lead $lead): string
    {
        return match ($trigger) {
            CallFollowupRule::ASSIGNED => 'assigned:'.(int) $lead->assigned_to.':'.now()->toDateString(),
            CallFollowupRule::STAGE => 'stage:'.(int) $lead->stage_id.':'.now()->toDateString(),
            default => $trigger.':'.now()->toDateString(),
        };
    }

    private function due(CallFollowupRule $rule, Carbon $at, CallFollowupSetting $settings): Carbon
    {
        return $rule->business_hours ? BusinessHours::adjust($at, $settings) : $at;
    }

    /**
     * The text a rep is asked to send: the rule's message (or the default one) with the customer's details filled in,
     * and {{rep_name}} (or {{agent}}) as the person the follow-up is for. Unknown {{tags}} stay visible, as everywhere else.
     */
    public function composeMessage(CallFollowupRule $rule, Lead $lead, Assignment $assignment): string
    {
        $text = trim((string) $rule->message) !== '' ? (string) $rule->message : CallFollowupRule::DEFAULT_MESSAGE;
        $rep = $assignment->userId ? (string) User::whereKey($assignment->userId)->value('name') : '';
        $text = preg_replace('/\{\{\s*(rep_name|agent)\s*\}\}/', $rep !== '' ? $rep : 'our team', $text);

        return trim((string) $this->resolveFollowupVariables($lead, $text));
    }

    /** Has anybody on the team already sent this customer a WhatsApp message in the last week? */
    private function recentlyMessaged(Lead $lead): bool
    {
        return DB::table('whatsapp_messages')->where('lead_id', $lead->id)->where('direction', 'outbound')
            ->where('created_at', '>=', now()->subDays(7))->exists();
    }

    private function claimed(CallFollowupRule $rule, Lead $lead, string $key): bool
    {
        return CallFollowupPlanLog::where('rule_id', $rule->id)->where('lead_id', $lead->id)->where('trigger_key', $key)->exists();
    }

    /** The end of a retry chain: close the last open follow-up without booking another. */
    private function finish(CallFollowupRule $rule, Lead $lead, string $key, ?Followup $open, string $why): ?array
    {
        $decision = $this->log($rule, $lead, $rule->trigger, $key, CallFollowupPlanLog::SKIPPED, $why, null, $open);
        if ($decision && $open && ! $rule->dry_run) {
            app(FollowupCompletion::class)->complete($open, self::NO_ANSWER, $why);
        }

        return $decision;
    }

    /**
     * Take the decision for (rule, lead, key). Null when another run already has: the unique key on
     * the log table lets exactly one insert through.
     */
    private function claim(CallFollowupRule $rule, Lead $lead, string $trigger, string $key): ?CallFollowupPlanLog
    {
        try {
            return CallFollowupPlanLog::create([
                'admin_id' => $lead->admin_id, 'rule_id' => $rule->id, 'lead_id' => $lead->id,
                'trigger' => $trigger, 'trigger_key' => $key, 'outcome' => CallFollowupPlanLog::CREATED, 'reason' => 'In progress.',
            ]);
        } catch (QueryException $e) {
            return null;
        }
    }

    /** Fill in what the run decided on a row taken with claim(). */
    private function settle(CallFollowupPlanLog $row, CallFollowupRule $rule, Lead $lead, string $trigger, string $outcome, string $reason, ?Assignment $a = null, ?Followup $followup = null, array $details = []): array
    {
        $row->update([
            'followup_id' => $followup?->id, 'outcome' => $outcome, 'reason' => $reason, 'assignee_id' => $a?->userId,
            'details' => $details ?: ($a ? ['assigned_by' => $a->by, 'assign_reason' => $a->reason] : null),
        ]);

        return ['rule' => $rule, 'lead' => $lead, 'outcome' => $outcome, 'reason' => $reason, 'followup' => $followup, 'log' => $row];
    }

    /** A decision with no side effects (a skip or a dry run): claim and settle in one go. */
    private function log(CallFollowupRule $rule, Lead $lead, string $trigger, string $key, string $outcome, string $reason, ?Assignment $a = null, ?Followup $followup = null, array $details = []): ?array
    {
        $row = $this->claim($rule, $lead, $trigger, $key);

        return $row ? $this->settle($row, $rule, $lead, $trigger, $outcome, $reason, $a, $followup, $details) : null;
    }

    /** A lead with no owner gets the person the follow-up is for, when the settings say so and the pipeline allows it. */
    private function giveLeadAnOwner(Lead $lead, Assignment $a, CallFollowupSetting $settings): void
    {
        if (! $settings->move_lead || $lead->assigned_to || ! $a->userId) {
            return;
        }
        // A lead in an employee's pipeline may only belong to someone responsible for that pipeline.
        $pipeline = $lead->pipeline;
        $responsible = $lead->pipeline_id && DB::table('pipeline_responsibles')
            ->where('pipeline_id', $lead->pipeline_id)->where('responsible_id', $a->userId)->exists();
        if ($pipeline && ! $pipeline->is_master && ! $responsible) {
            return;
        }

        self::$busy = true;
        try {
            $lead->forceFill(['assigned_to' => $a->userId])->save();
            LeadHistory::create([
                'lead_id' => $lead->id, 'user_id' => null, 'action' => 'lead_assigned',
                'description' => 'Assigned automatically for the follow-up. '.$a->reason,
                'meta' => ['source' => 'auto_call_followup', 'assigned_to' => $a->userId],
            ]);
        } finally {
            self::$busy = false;
        }
    }

    private function history(Lead $lead, Followup $followup, CallFollowupRule $rule, Assignment $a): void
    {
        LeadHistory::create([
            'lead_id' => $lead->id, 'user_id' => null, 'action' => 'followup_scheduled',
            'description' => 'Auto '.($followup->type === 'whatsapp' ? 'WhatsApp' : 'call').' follow-up: '.($followup->title ?: ($followup->type === 'whatsapp' ? 'WhatsApp' : 'Call')).' on '.$followup->followup_date->format('j M Y g:i A')
                .' ('.$rule->name.'). '.$a->reason,
            'meta' => ['followup_id' => $followup->id, 'rule_id' => $rule->id, 'source' => 'auto_call_followup'],
        ]);
    }
}
