<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\StageChangeRuleController;
use App\Models\DataSourcePipeline;
use App\Models\DataSourceStage;
use App\Models\EmailMarketingTemplate;
use App\Models\SmsProvider;
use App\Models\SmsTemplate;
use App\Models\StageChangeRule;
use App\Models\StageChangeRuleStep;
use App\Models\User;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsAppAccount;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stage Change Rules: when a lead enters a stage, run a set of actions
 * (move it, relabel, reassign, remind, re-prioritise, and timed email /
 * WhatsApp / SMS steps). Step syncing and validation are the web
 * controller's own, so a rule saved here behaves exactly like one from the UI.
 */
class StageChangeRuleTools
{
    use ActsAsAdmin;

    private const BOOLS = [
        'action_move_lead', 'action_label_change', 'action_transfer_user', 'action_reminder',
        'action_priority_change', 'action_send_email', 'action_courier', 'action_whatsapp_followup',
        'action_whatsapp_api', 'action_sms', 'action_delete_contact',
    ];

    private const SCALARS = [
        'name', 'status', 'trigger_pipeline_type', 'trigger_pipeline_id', 'trigger_stage_id',
        'action_move_pipeline_id', 'action_move_stage_id', 'action_label_id', 'action_user_id',
        'reminder_details', 'action_priority', 'action_priority_shift',
        'action_false_type', 'action_false_pipeline_id', 'action_false_stage_id',
    ];

    private const STEP_KEYS = ['email_steps', 'whatsapp_steps', 'sms_steps'];

    public function list(User $admin, array $args): array
    {
        $rules = StageChangeRule::where('admin_id', $this->adminIdOf($admin))
            ->when(!empty($args['status']), fn ($q) => $q->where('status', $args['status']))
            ->latest('id')->get();

        return ['rules' => $rules->map(fn (StageChangeRule $r) => [
            'id'                    => $r->id,
            'name'                  => $r->name,
            'status'                => $r->status,
            'trigger_pipeline_type' => $r->trigger_pipeline_type,
            'trigger_pipeline_id'   => $r->trigger_pipeline_id,
            'trigger_stage_id'      => $r->trigger_stage_id,
            'enabled_actions'       => array_values(array_filter(self::BOOLS, fn ($b) => $r->{$b})),
        ])->values()];
    }

    public function get(User $admin, array $args): array
    {
        return $this->row($this->owned($admin, $args));
    }

    public function create(User $admin, array $args): array
    {
        $input = $this->normalise($args + ['status' => 'draft', 'action_false_type' => 'skip']);

        $rule = $this->actingAs($admin, function () use ($admin, $input) {
            $this->check($admin, $input);

            return DB::transaction(function () use ($admin, $input) {
                $rule = StageChangeRule::create($this->attributes($input) + ['admin_id' => $this->adminIdOf($admin)]);
                $this->syncSteps($rule, $input);

                return $rule;
            });
        });

        return $this->row($rule->fresh());
    }

    public function update(User $admin, array $args): array
    {
        $rule = $this->owned($admin, $args);

        $provided = array_intersect_key($args, array_flip([...self::SCALARS, ...self::BOOLS, ...self::STEP_KEYS]));
        if (empty($provided)) {
            throw new McpToolException('Nothing to update — pass at least one rule field.');
        }

        // Partial update: start from what is stored (steps included), overlay what was sent.
        $input = $this->normalise($provided + $this->toInput($rule));

        $this->actingAs($admin, function () use ($admin, $input, $rule) {
            $this->check($admin, $input);

            DB::transaction(function () use ($input, $rule) {
                $rule->update($this->attributes($input));
                $this->syncSteps($rule, $input);
            });
        });

        return $this->row($rule->fresh());
    }

    public function delete(User $admin, array $args): array
    {
        $rule = $this->owned($admin, $args);
        $rule->delete();

        return ['deleted_rule_id' => $rule->id, 'name' => $rule->name];
    }

    private function owned(User $admin, array $args): StageChangeRule
    {
        $id = (int) ($args['rule_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('rule_id is required. Use list_stage_change_rules.');
        }

        return StageChangeRule::where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("Stage change rule {$id} was not found for this tenant.");
    }

    /** Coerce booleans so a missing flag means "off", as an unchecked toggle does. */
    private function normalise(array $input): array
    {
        foreach (self::BOOLS as $b) {
            $input[$b] = filter_var($input[$b] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        // An action that is off keeps no steps — the controller clears them the same way.
        foreach ([['action_send_email', 'email_steps'], ['action_whatsapp_api', 'whatsapp_steps'], ['action_sms', 'sms_steps']] as [$flag, $steps]) {
            $input[$steps] = $input[$flag] ? (array) ($input[$steps] ?? []) : [];
        }

        return $input;
    }

    /**
     * Tenant ownership, provider presence, then the controller's own
     * validation (which covers required fields and every step).
     */
    private function check(User $admin, array $input): void
    {
        $adminId = $this->adminIdOf($admin);

        $type = $input['trigger_pipeline_type'] ?? null;
        if ($type !== null && $type !== '' && !in_array($type, ['sales', 'datasource'], true)) {
            throw new McpToolException('trigger_pipeline_type must be "sales" or "datasource".');
        }

        if (!empty($input['trigger_pipeline_id'])) {
            if ($type === 'datasource') {
                if (!DataSourcePipeline::where('admin_id', $adminId)->whereKey($input['trigger_pipeline_id'])->exists()) {
                    throw new McpToolException("trigger_pipeline_id {$input['trigger_pipeline_id']} is not a data source on this tenant.");
                }
                if (!empty($input['trigger_stage_id'])
                    && !DataSourceStage::where('datasource_pipeline_id', $input['trigger_pipeline_id'])->whereKey($input['trigger_stage_id'])->exists()) {
                    throw new McpToolException("trigger_stage_id {$input['trigger_stage_id']} is not in that data source.");
                }
            } else {
                $pipeline = $this->ownedPipeline($adminId, $input['trigger_pipeline_id'], 'trigger_pipeline_id');
                if (!empty($input['trigger_stage_id']) && $this->ownedStage($adminId, $input['trigger_stage_id'], 'trigger_stage_id')->pipeline_id !== $pipeline->id) {
                    throw new McpToolException("trigger_stage_id {$input['trigger_stage_id']} does not belong to pipeline {$pipeline->id}.");
                }
            }
        }

        if ($input['action_move_lead']) {
            $this->ownedPipeline($adminId, $input['action_move_pipeline_id'] ?? 0, 'action_move_pipeline_id');
            $this->ownedStage($adminId, $input['action_move_stage_id'] ?? 0, 'action_move_stage_id');
        }
        if (($input['action_false_type'] ?? null) === 'move') {
            $this->ownedPipeline($adminId, $input['action_false_pipeline_id'] ?? 0, 'action_false_pipeline_id');
            $this->ownedStage($adminId, $input['action_false_stage_id'] ?? 0, 'action_false_stage_id');
        }
        if ($input['action_label_change'] && !empty($input['action_label_id'])) {
            $this->assertTenantTag($adminId, $input['action_label_id'], 'action_label_id');
        }
        if ($input['action_transfer_user'] && !empty($input['action_user_id'])) {
            $this->assertTenantUser($adminId, $input['action_user_id'], 'action_user_id');
        }

        $this->assertStepTemplates($adminId, 'email_steps', 'email_template', EmailMarketingTemplate::class, $input);
        $this->assertStepTemplates($adminId, 'whatsapp_steps', 'whatsapp_template', WhatsappApiTemplate::class, $input);
        $this->assertStepTemplates($adminId, 'sms_steps', 'sms_template', SmsTemplate::class, $input);

        if ($input['action_whatsapp_api'] && !WhatsAppAccount::where('admin_id', $adminId)->where('is_active', true)->exists()) {
            throw new McpToolException('WhatsApp action is enabled but no active WhatsApp account is configured for this tenant.');
        }
        if ($input['action_sms'] && !SmsProvider::where('admin_id', $adminId)->where('is_active', true)->exists()) {
            throw new McpToolException('SMS action is enabled but no active SMS provider is configured for this tenant.');
        }

        $this->invoke(app(StageChangeRuleController::class), 'validateRuleRequest', $this->request($input));
    }

    private function assertStepTemplates(int $adminId, string $stepsKey, string $field, string $model, array $input): void
    {
        foreach (array_values($input[$stepsKey]) as $i => $step) {
            $id = $step[$field] ?? null;
            if ($id && !$model::where('admin_id', $adminId)->whereKey($id)->exists()) {
                throw new McpToolException(sprintf('%s step %d: %s %s is not available on this tenant. Use list_templates.', explode('_', $stepsKey)[0], $i + 1, $field, $id));
            }
        }
    }

    private function request(array $input): Request
    {
        $payload = $input;
        foreach (self::STEP_KEYS as $key) {
            $payload[$key] = json_encode($input[$key] ?? []);
        }

        return new Request($payload);
    }

    private function attributes(array $in): array
    {
        $blank = fn ($v) => ($v === '' || $v === null) ? null : $v;

        return [
            'name'                     => $in['name'],
            'status'                   => $in['status'],
            'trigger_pipeline_type'    => $blank($in['trigger_pipeline_type'] ?? null),
            'trigger_pipeline_id'      => $blank($in['trigger_pipeline_id'] ?? null),
            'trigger_stage_id'         => $blank($in['trigger_stage_id'] ?? null),
            'action_move_lead'         => $in['action_move_lead'],
            'action_move_pipeline_id'  => $in['action_move_lead'] ? $blank($in['action_move_pipeline_id'] ?? null) : null,
            'action_move_stage_id'     => $in['action_move_lead'] ? $blank($in['action_move_stage_id'] ?? null) : null,
            'action_label_change'      => $in['action_label_change'],
            'action_label_id'          => $blank($in['action_label_id'] ?? null),
            'action_transfer_user'     => $in['action_transfer_user'],
            'action_user_id'           => $blank($in['action_user_id'] ?? null),
            'action_reminder'          => $in['action_reminder'],
            'reminder_details'         => $blank($in['reminder_details'] ?? null),
            'action_priority_change'   => $in['action_priority_change'],
            'action_priority'          => $blank($in['action_priority'] ?? null),
            'action_priority_shift'    => $blank($in['action_priority_shift'] ?? null),
            'action_send_email'        => $in['action_send_email'],
            'action_courier'           => $in['action_courier'],
            'action_whatsapp_followup' => $in['action_whatsapp_followup'],
            'action_whatsapp_api'      => $in['action_whatsapp_api'],
            'action_sms'               => $in['action_sms'],
            'action_delete_contact'    => $in['action_delete_contact'],
            'action_false_type'        => $in['action_false_type'],
            'action_false_pipeline_id' => $blank($in['action_false_pipeline_id'] ?? null),
            'action_false_stage_id'    => $blank($in['action_false_stage_id'] ?? null),
        ];
    }

    private function syncSteps(StageChangeRule $rule, array $input): void
    {
        $controller = app(StageChangeRuleController::class);
        $req        = $this->request($input);

        $this->invoke($controller, 'syncEmailSteps', $rule, $input['action_send_email'] ? $req->email_steps : null);
        $this->invoke($controller, 'syncWhatsappSteps', $rule, $input['action_whatsapp_api'] ? $req->whatsapp_steps : null);
        $this->invoke($controller, 'syncSmsSteps', $rule, $input['action_sms'] ? $req->sms_steps : null);
    }

    /** A stored rule back in the shape create takes, so a partial update can overlay it. */
    private function toInput(StageChangeRule $rule): array
    {
        $rule->load('steps');

        $steps = fn (string $type, callable $map) => $rule->steps->where('action_type', $type)
            ->map(fn (StageChangeRuleStep $s) => ['delay_unit' => $s->delay_unit, 'delay_value' => $s->delay_value] + $map($s))
            ->values()->all();

        return $rule->only([...self::SCALARS, ...self::BOOLS]) + [
            'email_steps'    => $steps('email', fn ($s) => ['email_template' => $s->email_template_id]),
            'whatsapp_steps' => $steps('whatsapp', fn ($s) => [
                'whatsapp_template' => $s->whatsapp_template_id,
                'variable_mappings' => $s->whatsapp_variable_mappings,
                'header_media_url'  => $s->whatsapp_header_media_url,
                'header_media_name' => $s->whatsapp_header_media_name,
            ]),
            'sms_steps'      => $steps('sms', fn ($s) => ['sms_template' => $s->sms_template_id]),
        ];
    }

    private function row(StageChangeRule $rule): array
    {
        return ['id' => $rule->id] + $this->toInput($rule);
    }
}
