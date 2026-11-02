<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\EmailMarketingTemplate;
use App\Models\Followup;
use App\Models\FormulaRule;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\SmsTemplate;
use App\Models\StageChangeRule;
use App\Models\StageFollowupSetting;
use App\Models\Tag;
use App\Models\User;
use App\Models\WebsiteEvent;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsappReplyAutomation;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every automation set on a stage, a pipeline, or all of them at once: the
 * Pipeline Automation page, plus what that page leaves out.
 *
 * Per stage that is its call and WhatsApp follow-up ladders, Submission Rules,
 * Stage Change Rules (with their email / WhatsApp / SMS steps), WhatsApp reply
 * rules scoped to it, and website events that move leads into it. A
 * sub-pipeline stage mirrored from the master is matched through its master
 * stage, as the listeners match it (HandleLeadStageChange, Evaluate*Rules).
 */
class AutomationTools implements ToolModule
{
    use ActsAsAdmin;

    public function tools(): array
    {
        $id = fn (string $d) => ['type' => 'integer', 'description' => $d];

        return [
            'list_automations' => [
                'description' => "List every automation set on one stage (stage_id), one pipeline (pipeline_id), or on all pipelines at once (neither) — the Pipeline Automation page and more. Per stage: call and WhatsApp follow-up ladders (with steps), Submission Rules, Stage Change Rules (actions and email/WhatsApp/SMS steps), WhatsApp reply rules, and website events that move leads into it, with an active count. Pipelines show vacation mode and their pipeline-wide reply rules; account-wide reply rules are listed once. Change any item with its own tool (set_stage_followups, update_submission_rule, update_stage_change_rule, update_whatsapp_rule, set_website_integration_mapping).",
                'schema'      => [
                    'type'       => 'object',
                    'properties' => [
                        'stage_id'    => $id('Only this stage (list_pipelines).'),
                        'pipeline_id' => $id('Only this pipeline (list_pipelines). Omit both for every pipeline.'),
                        'active_only' => ['type' => 'boolean', 'description' => 'Leave out draft / inactive rules and integrations.'],
                        'detail'      => ['type' => 'string', 'enum' => ['full', 'summary'], 'description' => 'full lists ladder steps and rule details; summary gives names and counts. Default full for a stage or pipeline, summary for all pipelines.'],
                    ],
                    'additionalProperties' => false,
                ],
                'handler'     => fn (User $admin, array $args) => $this->list($admin, $args),
            ],
            'delete_automations' => [
                'description' => "Delete the automations on one stage (stage_id) or a whole pipeline (pipeline_id) in one go — what list_automations shows there, or only the kinds you pick. Without confirm:true it is a dry run that lists exactly what would go and changes nothing. Follow-up ladders are detached and their open follow-ups deleted (on the master pipeline also from its sub-pipeline copies); Submission and Stage Change Rules are deleted; a WhatsApp reply rule aimed at several stages only loses this stage, otherwise it is deleted; website events are unmapped from the stage (the integration stays). Automations a sub-pipeline stage inherits from its master stage are reported as skipped — delete them on the master stage. Account-wide reply rules are never touched. To delete a single item use its own tool (delete_submission_rule, delete_stage_change_rule, delete_whatsapp_rule, remove_stage_followups).",
                'schema'      => [
                    'type'       => 'object',
                    'properties' => [
                        'stage_id'    => $id('This stage (list_pipelines).'),
                        'pipeline_id' => $id('Every stage of this pipeline, plus its pipeline-wide reply rules.'),
                        'kinds'       => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::KINDS], 'description' => 'Only these kinds. Default: all of them.'],
                        'confirm'     => ['type' => 'boolean', 'description' => 'true deletes; anything else only previews.'],
                    ],
                    'additionalProperties' => false,
                ],
                'handler'     => fn (User $admin, array $args) => $this->delete($admin, $args),
            ],
        ];
    }

    private const KINDS = ['call_followups', 'whatsapp_followups', 'submission_rules', 'stage_change_rules', 'whatsapp_reply_rules', 'website_events'];

    /**
     * Plan first, then delete exactly the plan, inside one transaction — so the
     * dry run and the real run can never disagree, and a failure part-way
     * leaves every automation in place.
     */
    private function delete(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);

        if (!empty($args['stage_id'])) {
            $stage = $this->ownedStage($adminId, $args['stage_id']);
            if (!empty($args['pipeline_id']) && (int) $args['pipeline_id'] !== (int) $stage->pipeline_id) {
                throw new McpToolException("stage_id {$stage->id} is not in pipeline {$args['pipeline_id']}. Pass one of them.");
            }
            $scope    = 'stage';
            $pipeline = Pipeline::find($stage->pipeline_id);
            $stages   = collect([$stage]);
        } elseif (!empty($args['pipeline_id'])) {
            $scope    = 'pipeline';
            $pipeline = $this->ownedPipeline($adminId, $args['pipeline_id']);
            $stages   = PiplelineStages::where('pipeline_id', $pipeline->id)->orderBy('position')->get();
        } else {
            throw new McpToolException('Pass stage_id or pipeline_id. Deleting across every pipeline at once is not offered — go pipeline by pipeline (list_automations shows them all).');
        }

        $kinds = $args['kinds'] ?? self::KINDS;
        if (!is_array($kinds) || !$kinds || array_diff($kinds, self::KINDS)) {
            throw new McpToolException('kinds must be a non-empty list of: ' . implode(', ', self::KINDS) . '.');
        }

        $plan = $this->plan($adminId, $pipeline, $stages, $scope, $kinds);

        if (($args['confirm'] ?? false) !== true) {
            return ['dry_run' => true, 'scope' => $scope] + $plan + [
                'next' => $plan['totals']['items'] > 0
                    ? 'Nothing was deleted. Call delete_automations again with the same arguments and confirm: true to delete the items above.'
                    : 'There is nothing to delete here.',
            ];
        }

        DB::transaction(fn () => $this->execute($admin, $plan));

        return ['dry_run' => false, 'scope' => $scope] + $plan;
    }

    /** What would go, stage by stage, and what is left alone and why. */
    private function plan(int $adminId, Pipeline $pipeline, Collection $stages, string $scope, array $kinds): array
    {
        $want = fn (string $kind) => in_array($kind, $kinds, true);

        $ids       = $stages->pluck('id');
        $masterIds = $stages->pluck('master_stage_id')->filter()->unique();
        $both      = $ids->merge($masterIds)->unique();

        $settings    = StageFollowupSetting::with(['callTemplate:id,name', 'whatsappTemplate:id,name'])->whereIn('stage_id', $both)->get()->keyBy('stage_id');
        $submission  = FormulaRule::where('admin_id', $adminId)->whereIn('trigger_stage_id', $both)->get(['id', 'name', 'trigger_stage_id'])->groupBy('trigger_stage_id');
        $stageChange = StageChangeRule::where('admin_id', $adminId)
            ->where(fn ($q) => $q->whereNull('trigger_pipeline_type')->orWhere('trigger_pipeline_type', 'sales'))
            ->whereIn('trigger_stage_id', $both)->get(['id', 'name', 'trigger_stage_id'])->groupBy('trigger_stage_id');
        $events      = WebsiteEvent::with('integration:id,name,admin_id')->whereIn('stage_id', $both)
            ->whereHas('integration', fn ($q) => $q->where('admin_id', $adminId))->get()->groupBy('stage_id');
        $reply       = WhatsappReplyAutomation::where('admin_id', $adminId)->where('pipeline_id', $pipeline->id)->get()
            ->reject(fn ($r) => $r->isDataSourceScoped())->values();

        $rows = $stages->map(function (PiplelineStages $s) use ($want, $settings, $submission, $stageChange, $events, $reply, $scope) {
            $delete  = [];
            $skipped = [];
            $master  = $s->master_stage_id;
            $via     = "inherited from master stage {$master}; delete it there with stage_id {$master} (that also clears every sub-pipeline copy)";

            foreach (['call', 'whatsapp'] as $type) {
                $kind = "{$type}_followups";
                if (!$want($kind)) {
                    continue;
                }
                if ($master) {
                    if ($settings->get($master)?->{"{$type}Template"}) {
                        $skipped[] = ['kind' => $kind, 'reason' => $via];
                    }
                    continue;
                }
                if ($template = $settings->get($s->id)?->{"{$type}Template"}) {
                    $stageIds = PiplelineStages::where('master_stage_id', $s->id)->pluck('id')->push($s->id);
                    $delete[$kind] = [
                        'template_id'            => $template->id,
                        'template_name'          => $template->name,
                        'open_followups_deleted' => Followup::whereIn('lead_id', Lead::whereIn('stage_id', $stageIds)->select('id'))
                            ->where('type', $type)->whereIn('status', ['pending', 'in_progress'])->count(),
                    ];
                }
            }

            foreach (['submission_rules' => $submission, 'stage_change_rules' => $stageChange] as $kind => $rules) {
                if (!$want($kind)) {
                    continue;
                }
                if ($found = ($rules[$s->id] ?? collect())->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values()->all()) {
                    $delete[$kind] = $found;
                }
                if ($master && ($rules[$master] ?? collect())->isNotEmpty()) {
                    $skipped[] = ['kind' => $kind, 'count' => $rules[$master]->count(), 'reason' => $via];
                }
            }

            if ($want('website_events')) {
                if ($found = ($events[$s->id] ?? collect())->map(fn ($e) => ['id' => $e->id, 'integration' => $e->integration?->name, 'event' => $e->event])->values()->all()) {
                    $delete['website_events'] = $found;
                }
                if ($master && ($events[$master] ?? collect())->isNotEmpty()) {
                    $skipped[] = ['kind' => 'website_events', 'count' => $events[$master]->count(), 'reason' => $via];
                }
            }

            // On a single stage, a rule aimed at other stages too only loses this one.
            if ($scope === 'stage' && $want('whatsapp_reply_rules')) {
                $found = $reply->filter(fn ($r) => in_array($s->id, array_map('intval', (array) $r->stage_ids), true))
                    ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'action' => count((array) $r->stage_ids) > 1 ? 'remove_this_stage' : 'delete'])
                    ->values()->all();
                if ($found) {
                    $delete['whatsapp_reply_rules'] = $found;
                }
            }

            return ['id' => $s->id, 'name' => $s->name, 'delete' => $delete, 'skipped' => $skipped];
        })->values();

        // A whole pipeline takes every reply rule scoped to it, stage-targeted or not.
        $pipelineReply = $scope === 'pipeline' && $want('whatsapp_reply_rules')
            ? $reply->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'action' => 'delete'])->values()->all()
            : [];

        $count = fn (string $kind) => $rows->sum(fn ($r) => isset($r['delete'][$kind]) ? (str_ends_with($kind, '_followups') ? 1 : count($r['delete'][$kind])) : 0);

        $totals = collect(self::KINDS)->mapWithKeys(fn ($k) => [$k => $count($k)])->all();
        $totals['whatsapp_reply_rules'] += count($pipelineReply);
        $totals['items'] = array_sum($totals);
        $totals['open_followups_deleted'] = $rows->sum(fn ($r) => ($r['delete']['call_followups']['open_followups_deleted'] ?? 0) + ($r['delete']['whatsapp_followups']['open_followups_deleted'] ?? 0));

        return [
            'pipeline'             => ['id' => $pipeline->id, 'name' => $pipeline->name, 'is_master' => (bool) $pipeline->is_master],
            'stages'               => $rows,
            'pipeline_reply_rules' => $pipelineReply,
            'totals'               => $totals,
        ];
    }

    /** Each kind goes through the same code its own delete tool uses. */
    private function execute(User $admin, array $plan): void
    {
        $setup = app(FollowupSetupTools::class);

        foreach ($plan['stages'] as $stage) {
            foreach (['call', 'whatsapp'] as $type) {
                if (isset($stage['delete']["{$type}_followups"])) {
                    $setup->removeStageFollowups($admin, ['stage_id' => $stage['id'], 'followup_type' => $type, 'confirm' => true]);
                }
            }
            foreach ($stage['delete']['submission_rules'] ?? [] as $rule) {
                app(SubmissionRuleTools::class)->delete($admin, ['rule_id' => $rule['id']]);
            }
            foreach ($stage['delete']['stage_change_rules'] ?? [] as $rule) {
                app(StageChangeRuleTools::class)->delete($admin, ['rule_id' => $rule['id']]);
            }
            if ($events = array_column($stage['delete']['website_events'] ?? [], 'id')) {
                WebsiteEvent::whereKey($events)->update(['stage_id' => null]);
            }
            foreach ($stage['delete']['whatsapp_reply_rules'] ?? [] as $rule) {
                $this->dropReplyRule($admin, $rule, $stage['id']);
            }
        }

        foreach ($plan['pipeline_reply_rules'] as $rule) {
            $this->dropReplyRule($admin, $rule, null);
        }
    }

    private function dropReplyRule(User $admin, array $rule, ?int $stageId): void
    {
        if ($rule['action'] === 'delete') {
            app(WhatsappRuleTools::class)->delete($admin, ['rule_id' => $rule['id']]);

            return;
        }

        $automation = WhatsappReplyAutomation::find($rule['id']);
        $automation->update(['stage_ids' => array_values(array_diff(array_map('intval', (array) $automation->stage_ids), [$stageId]))]);
    }

    private function list(User $admin, array $args): array
    {
        $adminId    = $this->adminIdOf($admin);
        $activeOnly = ($args['active_only'] ?? false) === true;

        if (!empty($args['stage_id'])) {
            $stage = $this->ownedStage($adminId, $args['stage_id']);
            if (!empty($args['pipeline_id']) && (int) $args['pipeline_id'] !== (int) $stage->pipeline_id) {
                throw new McpToolException("stage_id {$stage->id} is not in pipeline {$args['pipeline_id']}. Pass one of them.");
            }
            $scope     = 'stage';
            $pipelines = Pipeline::whereKey($stage->pipeline_id)->get();
            $stages    = collect([$stage]);
        } elseif (!empty($args['pipeline_id'])) {
            $scope     = 'pipeline';
            $pipelines = collect([$this->ownedPipeline($adminId, $args['pipeline_id'])]);
            $stages    = PiplelineStages::where('pipeline_id', $pipelines->first()->id)->orderBy('position')->get();
        } else {
            $scope     = 'all';
            $pipelines = Pipeline::where('admin_id', $adminId)->orderByDesc('is_master')->orderBy('name')->get();
            $stages    = PiplelineStages::whereIn('pipeline_id', $pipelines->modelKeys())->orderBy('position')->get();
        }

        $detail = $args['detail'] ?? ($scope === 'all' ? 'summary' : 'full');
        if (!in_array($detail, ['full', 'summary'], true)) {
            throw new McpToolException('detail must be full or summary.');
        }
        $full = $detail === 'full';

        $data = $this->load($adminId, $stages, $activeOnly);

        $byPipeline = $stages->groupBy('pipeline_id');

        $rows = $pipelines->map(function (Pipeline $p) use ($byPipeline, $data, $full, $scope) {
            $stageRows = ($byPipeline[$p->id] ?? collect())->map(fn ($s) => $this->stageRow($s, $data, $full))->values();
            $wide      = $data['reply']->filter(fn ($r) => (int) $r->pipeline_id === $p->id && empty($r->stage_ids))->values();

            return [
                'id'                    => $p->id,
                'name'                  => $p->name,
                'is_master'             => (bool) $p->is_master,
                // A paused pipeline creates, moves and cancels no follow-ups until it resumes.
                'vacation_mode'         => (bool) $p->is_paused,
                'stages'                => $scope === 'stage' ? null : $stageRows->count(),
                'active_automations'    => $stageRows->sum('active_automations') + $wide->where('status', 'active')->count(),
                'pipeline_reply_rules'  => $wide->map(fn ($r) => $this->replyRow($r))->values(),
                'stage_automations'     => $stageRows,
            ];
        })->values();

        return [
            'scope'              => $scope,
            'detail'             => $detail,
            'active_automations' => $rows->sum('active_automations'),
            'pipelines'          => $rows,
            // Unscoped reply rules answer replies in every pipeline.
            'account_wide'       => [
                'whatsapp_reply_rules' => $data['reply']->filter(fn ($r) => !$r->pipeline_id && empty($r->stage_ids))
                    ->map(fn ($r) => $this->replyRow($r))->values(),
            ],
        ];
    }

    /** Everything the stages' automations need, in one query per kind. */
    private function load(int $adminId, Collection $stages, bool $activeOnly): array
    {
        $ownIds   = $stages->pluck('id');
        $matchIds = $stages->map(fn ($s) => $s->master_stage_id ?: $s->id)->merge($ownIds)->unique()->values();

        $stageChange = StageChangeRule::with('steps')->where('admin_id', $adminId)
            ->where(fn ($q) => $q->whereNull('trigger_pipeline_type')->orWhere('trigger_pipeline_type', 'sales'))
            ->whereIn('trigger_stage_id', $matchIds)
            ->when($activeOnly, fn ($q) => $q->where('status', 'active'))
            ->orderBy('name')->get();

        $steps = $stageChange->flatMap->steps;

        return [
            'settings'    => StageFollowupSetting::with(['callTemplate.items', 'whatsappTemplate.items'])
                ->whereIn('stage_id', $matchIds)->get()->keyBy('stage_id'),
            'submission'  => FormulaRule::with(['actionTrueStage:id,name', 'actionTrueUser:id,name', 'actionTrueLabel:id,name'])
                ->where('admin_id', $adminId)->whereIn('trigger_stage_id', $matchIds)
                ->when($activeOnly, fn ($q) => $q->where('status', 'active'))
                ->orderBy('name')->get()->groupBy('trigger_stage_id'),
            'stageChange' => $stageChange->groupBy('trigger_stage_id'),
            'reply'       => WhatsappReplyAutomation::where('admin_id', $adminId)
                ->when($activeOnly, fn ($q) => $q->where('status', 'active'))
                ->orderBy('name')->get()->reject(fn ($r) => $r->isDataSourceScoped())->values(),
            'events'      => WebsiteEvent::with('integration:id,name,is_active,admin_id')
                ->whereIn('stage_id', $matchIds)
                ->whereHas('integration', fn ($q) => $q->where('admin_id', $adminId)
                    ->when($activeOnly, fn ($q) => $q->where('is_active', true)))
                ->orderBy('event')->get()->groupBy('stage_id'),
            'leads'       => Lead::whereIn('stage_id', $ownIds)->selectRaw('stage_id, COUNT(*) as total')
                ->groupBy('stage_id')->pluck('total', 'stage_id'),
            'names'       => [
                'stage'    => PiplelineStages::whereIn('id', $stageChange->pluck('action_move_stage_id')->merge($stageChange->pluck('action_false_stage_id'))->filter()->unique())->pluck('name', 'id'),
                'user'     => User::whereIn('id', $stageChange->pluck('action_user_id')->filter()->unique())->pluck('name', 'id'),
                'tag'      => Tag::whereIn('id', $stageChange->pluck('action_label_id')->filter()->unique())->pluck('name', 'id'),
                'email'    => EmailMarketingTemplate::whereIn('id', $steps->pluck('email_template_id')->filter()->unique())->pluck('name', 'id'),
                'whatsapp' => WhatsappApiTemplate::whereIn('id', $steps->pluck('whatsapp_template_id')->filter()->unique())->pluck('name', 'id'),
                'sms'      => SmsTemplate::whereIn('id', $steps->pluck('sms_template_id')->filter()->unique())->pluck('name', 'id'),
            ],
        ];
    }

    private function stageRow(PiplelineStages $stage, array $data, bool $full): array
    {
        $master   = $stage->master_stage_id;
        $matchId  = $master ?: $stage->id;
        $setting  = $data['settings'][$matchId] ?? null;
        $ladders  = app(FollowupSetupTools::class);
        $ladder   = function ($template, string $type) use ($ladders, $full) {
            if (!$template) {
                return null;
            }
            $row = $ladders->ladder($template, $type);

            return $full ? $row : array_diff_key($row, ['steps' => 1]) + ['steps_count' => count($row['steps'])];
        };

        // Submission Rules match on the master stage; stage-change rules and website events on either.
        $submission  = $data['submission'][$matchId] ?? collect();
        $stageChange = collect([$stage->id, $master])->filter()->unique()
            ->flatMap(fn ($id) => $data['stageChange'][$id] ?? [])->unique('id')->values();
        $events      = collect([$stage->id, $master])->filter()->unique()
            ->flatMap(fn ($id) => $data['events'][$id] ?? [])->unique('id')->values();
        $reply       = $data['reply']->filter(fn ($r) => !empty($r->stage_ids)
            && (int) $r->pipeline_id === (int) $stage->pipeline_id
            && in_array($stage->id, array_map('intval', $r->stage_ids), true))->values();

        $active = ($setting?->callTemplate ? 1 : 0) + ($setting?->whatsappTemplate ? 1 : 0)
            + $submission->where('status', 'active')->count()
            + $stageChange->where('status', 'active')->count()
            + $reply->where('status', 'active')->count()
            + $events->filter(fn ($e) => $e->integration?->is_active)->count();

        return [
            'id'                     => $stage->id,
            'name'                   => $stage->name,
            'pipeline_id'            => $stage->pipeline_id,
            'position'               => $stage->position,
            'leads'                  => (int) ($data['leads'][$stage->id] ?? 0),
            'inherits_from_stage_id' => $master,
            'active_automations'     => $active,
            'followups'              => [
                'lead_limit' => $setting?->lead_limit,
                'call'       => $ladder($setting?->callTemplate, 'call'),
                'whatsapp'   => $ladder($setting?->whatsappTemplate, 'whatsapp'),
            ],
            'submission_rules'       => $submission->map(fn (FormulaRule $r) => $this->submissionRow($r, $full))->values(),
            'stage_change_rules'     => $stageChange->map(fn (StageChangeRule $r) => $this->stageChangeRow($r, $data['names'], $full))->values(),
            'whatsapp_reply_rules'   => $reply->map(fn ($r) => $this->replyRow($r))->values(),
            'website_events'         => $events->map(fn (WebsiteEvent $e) => [
                'integration_id' => $e->website_integration_id,
                'integration'    => $e->integration?->name,
                'active'         => (bool) $e->integration?->is_active,
                'event'          => $e->event,
                'via_master'     => (int) $e->stage_id !== $stage->id,
            ])->values(),
        ];
    }

    private function submissionRow(FormulaRule $r, bool $full): array
    {
        $row = ['id' => $r->id, 'name' => $r->name, 'status' => $r->status, 'condition' => "{$r->condition_count} × {$r->condition_followup_type}"];
        if (!$full) {
            return $row;
        }

        return $row + [
            'when_met' => array_filter([
                'move_to_stage' => $r->actionTrueStage?->name,
                'assign_to'     => $r->actionTrueUser?->name,
                'add_tag'       => $r->actionTrueLabel?->name,
                'priority'      => $r->action_true_priority ?: ($r->action_true_priority_shift ? "shift {$r->action_true_priority_shift}" : null),
                'send_email_template_id' => $r->action_true_email_marketing_template_id,
            ]),
            'when_not_met' => $r->action_false_type,
        ];
    }

    private function stageChangeRow(StageChangeRule $r, array $names, bool $full): array
    {
        $actions = collect($r->getCasts())->filter(fn ($c, $k) => $c === 'boolean' && $r->{$k})->keys()
            ->map(fn ($k) => substr($k, strlen('action_')))->values();

        $row = ['id' => $r->id, 'name' => $r->name, 'status' => $r->status, 'actions' => $actions];
        if (!$full) {
            return $row;
        }

        $details = array_filter([
            'move_to_stage'   => $r->action_move_lead ? ($names['stage'][$r->action_move_stage_id] ?? $r->action_move_stage_id) : null,
            'add_tag'         => $r->action_label_change ? ($names['tag'][$r->action_label_id] ?? $r->action_label_id) : null,
            'assign_to'       => $r->action_transfer_user ? ($names['user'][$r->action_user_id] ?? $r->action_user_id) : null,
            'reminder'        => $r->action_reminder ? ($r->reminder_details ?: 'Auto reminder') : null,
            'priority'        => $r->action_priority_change ? ($r->action_priority ?: ($r->action_priority_shift ? "shift {$r->action_priority_shift}" : null)) : null,
            'otherwise'       => $r->action_false_type && $r->action_false_type !== 'skip'
                ? $r->action_false_type . ($r->action_false_stage_id ? ' → ' . ($names['stage'][$r->action_false_stage_id] ?? $r->action_false_stage_id) : '')
                : null,
        ]);

        $steps = $r->steps->map(function ($s) use ($names) {
            [$templateId, $list] = match ($s->action_type) {
                'email'    => [$s->email_template_id, 'email'],
                'whatsapp' => [$s->whatsapp_template_id, 'whatsapp'],
                default    => [$s->sms_template_id, 'sms'],
            };

            return [
                'channel'  => $s->action_type,
                'template' => $names[$list][$templateId] ?? $templateId,
                'delay'    => $s->delay_unit === 'instant' || !$s->delay_unit ? 'instant' : "{$s->delay_value} {$s->delay_unit}",
            ];
        })->values();

        return $row + ['details' => $details, 'steps' => $steps];
    }

    private function replyRow(WhatsappReplyAutomation $r): array
    {
        return [
            'id'         => $r->id,
            'name'       => $r->name,
            'status'     => $r->status,
            'match_mode' => $r->match_mode,
            'scope'      => !$r->pipeline_id ? 'all pipelines' : (empty($r->stage_ids) ? 'whole pipeline' : 'chosen stages'),
        ];
    }
}
