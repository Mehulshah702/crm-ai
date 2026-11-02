<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\CallFollowupType;
use App\Models\EmailMarketingTemplate;
use App\Models\FormulaRule;
use App\Models\Lead;
use App\Models\User;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Illuminate\Support\Facades\Validator;

/**
 * "Submission Rules" in the sidebar — stored as FormulaRule. When a report of
 * a given follow-up type has been submitted N times on one lead in a stage,
 * the rule's "true" actions run; otherwise its "false" action does.
 */
class SubmissionRuleTools
{
    use ActsAsAdmin;

    private const FIELDS = [
        'name', 'status', 'trigger_pipeline_id', 'trigger_stage_id',
        'condition_followup_type', 'condition_count',
        'action_true_pipeline_id', 'action_true_stage_id', 'action_true_label_id', 'action_true_user_id',
        'action_true_priority', 'action_true_priority_shift', 'action_true_email_marketing_template_id',
        'action_false_type', 'action_false_pipeline_id', 'action_false_stage_id',
    ];

    public function list(User $admin, array $args): array
    {
        $rules = FormulaRule::with(['triggerPipeline', 'triggerStage'])
            ->where('admin_id', $this->adminIdOf($admin))
            ->when(!empty($args['status']), fn ($q) => $q->where('status', $args['status']))
            ->latest('id')->get();

        return ['rules' => $rules->map(fn (FormulaRule $r) => [
            'id'                      => $r->id,
            'name'                    => $r->name,
            'status'                  => $r->status,
            'trigger_pipeline'        => $r->triggerPipeline?->name,
            'trigger_stage'           => $r->triggerStage?->name,
            'condition_followup_type' => $r->condition_followup_type,
            'condition_count'         => $r->condition_count,
        ])->values()];
    }

    public function get(User $admin, array $args): array
    {
        return $this->row($this->owned($admin, $args));
    }

    public function create(User $admin, array $args): array
    {
        $data = $this->validated($admin, $args + ['status' => 'draft', 'action_false_type' => 'skip'], null);

        return $this->row(FormulaRule::create($data + ['admin_id' => $this->adminIdOf($admin)]));
    }

    public function update(User $admin, array $args): array
    {
        $rule = $this->owned($admin, $args);

        $provided = array_intersect_key($args, array_flip(self::FIELDS));
        if (empty($provided)) {
            throw new McpToolException('Nothing to update — pass at least one rule field.');
        }

        // Partial update: start from what is stored, overlay what was sent.
        $merged = $provided + $rule->only(self::FIELDS);

        $rule->update($this->validated($admin, $merged, $rule));

        return $this->row($rule->fresh());
    }

    public function delete(User $admin, array $args): array
    {
        $rule = $this->owned($admin, $args);
        $rule->delete();

        return ['deleted_rule_id' => $rule->id, 'name' => $rule->name];
    }

    private function owned(User $admin, array $args): FormulaRule
    {
        $id = (int) ($args['rule_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('rule_id is required. Use list_submission_rules.');
        }

        return FormulaRule::where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("Submission rule {$id} was not found for this tenant.");
    }

    private function validated(User $admin, array $input, ?FormulaRule $existing): array
    {
        $adminId    = $this->adminIdOf($admin);
        $priorities = implode(',', Lead::PRIORITIES);

        $data = Validator::make($input, [
            'name'                    => 'required|string|max:255',
            'status'                  => 'required|in:active,draft',
            'trigger_pipeline_id'     => 'required|integer',
            'trigger_stage_id'        => 'required|integer',
            'condition_followup_type' => 'required|string|max:255',
            'condition_count'         => 'required|integer|min:1|max:100',
            'action_true_pipeline_id' => 'nullable|integer',
            'action_true_stage_id'    => 'nullable|integer',
            'action_true_label_id'    => 'nullable|integer',
            'action_true_user_id'     => 'nullable|integer',
            'action_true_priority'    => "nullable|in:{$priorities}",
            'action_true_priority_shift' => 'nullable|in:up,down',
            'action_true_email_marketing_template_id' => 'nullable|integer',
            'action_false_type'       => 'required|in:skip,move,notify',
            'action_false_pipeline_id' => 'nullable|required_if:action_false_type,move|integer',
            'action_false_stage_id'   => 'nullable|required_if:action_false_type,move|integer',
        ])->validate();

        // Every referenced id must belong to this tenant.
        $this->assertStageIn($adminId, $data['trigger_pipeline_id'], $data['trigger_stage_id'], 'trigger');
        if (!empty($data['action_true_stage_id'])) {
            $this->assertStageIn($adminId, $data['action_true_pipeline_id'] ?? null, $data['action_true_stage_id'], 'action_true');
        } elseif (!empty($data['action_true_pipeline_id'])) {
            $this->ownedPipeline($adminId, $data['action_true_pipeline_id'], 'action_true_pipeline_id');
        }
        if (($data['action_false_type'] ?? null) === 'move') {
            $this->assertStageIn($adminId, $data['action_false_pipeline_id'], $data['action_false_stage_id'], 'action_false');
        }
        if (!empty($data['action_true_label_id'])) {
            $this->assertTenantTag($adminId, $data['action_true_label_id'], 'action_true_label_id');
        }
        if (!empty($data['action_true_user_id'])) {
            $this->assertTenantUser($adminId, $data['action_true_user_id'], 'action_true_user_id');
        }
        if (!empty($data['action_true_email_marketing_template_id'])
            && !EmailMarketingTemplate::where('admin_id', $adminId)->whereKey($data['action_true_email_marketing_template_id'])->exists()) {
            throw new McpToolException('action_true_email_marketing_template_id is not an email template on this tenant. Use list_templates.');
        }
        $typeChanged = !$existing || $existing->condition_followup_type !== $data['condition_followup_type'];
        if ($typeChanged && !CallFollowupType::where('admin_id', $adminId)->where('name', $data['condition_followup_type'])->exists()) {
            throw new McpToolException("condition_followup_type \"{$data['condition_followup_type']}\" is not a follow-up type on this tenant. Use list_rule_options.");
        }

        // A "move" false-action keeps its target; any other drops stale ids.
        if ($data['action_false_type'] !== 'move') {
            $data['action_false_pipeline_id'] = $data['action_false_stage_id'] = null;
        }

        return array_intersect_key($data + array_fill_keys(self::FIELDS, null), array_flip(self::FIELDS));
    }

    private function assertStageIn(int $adminId, mixed $pipelineId, mixed $stageId, string $label): void
    {
        $pipeline = $this->ownedPipeline($adminId, $pipelineId, "{$label}_pipeline_id");
        $stage    = $this->ownedStage($adminId, $stageId, "{$label}_stage_id");

        if ($stage->pipeline_id !== $pipeline->id) {
            throw new McpToolException("{$label}_stage_id {$stage->id} does not belong to pipeline {$pipeline->id}.");
        }
    }

    private function row(FormulaRule $r): array
    {
        return ['id' => $r->id] + $r->only(self::FIELDS);
    }
}
