<?php

namespace App\Services\Mcp\Tools;

use App\Events\TemplateCreated;
use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\PipelineController;
use App\Http\Requests\Admin\StageSettingsRequest;
use App\Models\CallFollowupTemplate;
use App\Models\CallFollowupType;
use App\Models\Followup;
use App\Models\FormulaRule;
use App\Models\Lead;
use App\Models\PiplelineStages;
use App\Models\StageFollowupSetting;
use App\Models\User;
use App\Models\WhatsappFollowupTemplate;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * How follow-ups get generated and judged: the follow-up (report) types a
 * report is filed under, the Default Followup Setups, each stage's call and
 * WhatsApp ladder (pipeline → stage menu → Call/WhatsApp Followup), and the
 * per-pipeline automation overview that puts those ladders beside the rules
 * that fire on each stage.
 */
class FollowupSetupTools
{
    use ActsAsAdmin;

    private const TYPES = ['call', 'whatsapp'];

    // --- Follow-up types (sidebar: Call Followup → Report Type)

    public function listTypes(User $admin): array
    {
        return [
            'followup_types' => CallFollowupType::where('admin_id', $this->adminIdOf($admin))
                ->orderBy('name')->get(['id', 'name'])->values(),
        ];
    }

    public function createType(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);

        $type = CallFollowupType::create([
            'name'       => $this->validTypeName($adminId, $args, null),
            'created_by' => $admin->id,
            'admin_id'   => $adminId,
        ]);

        return ['id' => $type->id, 'name' => $type->name];
    }

    /**
     * Renames only the type, as the web form does. Past reports keep the name
     * they were filed under, and Submission Rules match on the name — so any
     * rule still pointing at the old one is returned for the caller to fix.
     */
    public function updateType(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $type    = $this->ownedType($adminId, $args);
        $old     = $type->name;

        $type->update(['name' => $this->validTypeName($adminId, $args, $type->id)]);

        // Names compare case-insensitively in the database, so a change of
        // case alone leaves rules matching.
        $renamed = strcasecmp($old, $type->name) !== 0;

        return ['id' => $type->id, 'name' => $type->name, 'previous_name' => $old]
            + ($renamed ? $this->rulesStillUsing($adminId, $old, 'renamed') : []);
    }

    public function deleteType(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $type    = $this->ownedType($adminId, $args);
        $type->delete();

        return ['deleted_type_id' => $type->id, 'name' => $type->name]
            + $this->rulesStillUsing($adminId, $type->name, 'deleted');
    }

    // --- Default Followup Setups (sidebar: Call / Whatsapp Followup → Default Followup Setup)

    public function listTemplates(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $type    = $args['type'] ?? null;
        if ($type !== null && !in_array($type, self::TYPES, true)) {
            throw new McpToolException('type must be call or whatsapp.');
        }

        $out = [];
        foreach (self::TYPES as $t) {
            if ($type && $type !== $t) {
                continue;
            }
            $out[$t] = $this->templateModel($t)::with('items')
                ->where('admin_id', $adminId)->where('is_default', 1)
                ->orderBy('name')->get()
                ->map(fn ($tpl) => $this->ladder($tpl, $t))->values();
        }

        return $out;
    }

    /**
     * The web pages' setup_store / whatsapp_setup_store, done directly so the
     * new id comes back (the controller only redirects). A Default Followup
     * Setup is a reusable ladder; a stage picks one with set_stage_followups.
     */
    public function createTemplate(User $admin, array $args): array
    {
        $type  = $this->followupType($args, 'type');
        $data  = $this->validTemplate($args, $type);
        $model = $this->templateModel($type);

        $template = DB::transaction(function () use ($admin, $model, $data, $type) {
            $template = $model::create([
                'name'       => $data['name'],
                'is_default' => true,
                'created_by' => $admin->id,
                'admin_id'   => $this->adminIdOf($admin),
            ]);
            $this->writeItems($template, $data['steps'], $type);

            return $template;
        });

        return $this->ladder($template->load('items'), $type) + ['type' => $type];
    }

    /**
     * Replace a Default Followup Setup's name and steps, then re-ladder the
     * leads in every stage that uses it — setup_update fires TemplateCreated
     * per stage setting with the chosen sync mode, and so does this.
     */
    public function updateTemplate(User $admin, array $args): array
    {
        $type     = $this->followupType($args, 'type');
        $template = $this->ownedTemplate($admin, $args, $type);

        $syncMode = $args['sync_mode'] ?? 'replace';
        if (!in_array($syncMode, ['replace', 'add', 'merge'], true)) {
            throw new McpToolException('sync_mode must be replace, add or merge.');
        }

        $data = $this->validTemplate($args + ['name' => $template->name], $type);

        DB::transaction(function () use ($template, $data, $type) {
            $template->update(['name' => $data['name']]);
            $template->items()->delete();
            $this->writeItems($template, $data['steps'], $type);
        });

        $column   = "{$type}_followup_template_id";
        $settings = StageFollowupSetting::where($column, $template->id)->get();
        $this->actingAs($admin, fn () => $settings->each(fn ($s) => event(new TemplateCreated($s, $type, $syncMode))));

        return $this->ladder($template->fresh('items'), $type) + ['type' => $type, 'stages_resynced' => $settings->count(), 'sync_mode' => $syncMode];
    }

    /**
     * setup_destroy: the open follow-ups of that type for leads in the stages
     * using the setup are deleted, then the setup; those stages' setting
     * drops it (the column is nulled on delete).
     */
    public function deleteTemplate(User $admin, array $args): array
    {
        $type     = $this->followupType($args, 'type');
        $template = $this->ownedTemplate($admin, $args, $type);

        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('confirm must be true: this also deletes the open follow-ups this setup created in every stage using it.');
        }

        $stageIds = StageFollowupSetting::where("{$type}_followup_template_id", $template->id)->pluck('stage_id');

        $deleted = DB::transaction(function () use ($template, $stageIds, $type) {
            $count = Followup::whereIn('lead_id', Lead::whereIn('stage_id', $stageIds)->select('id'))
                ->stageLadder()
                ->where('type', $type)->whereIn('status', ['pending', 'in_progress'])->delete();
            $template->delete();

            return $count;
        });

        return ['deleted_template_id' => $template->id, 'name' => $template->name, 'stages_cleared' => $stageIds->count(), 'open_followups_deleted' => $deleted];
    }

    private function ownedTemplate(User $admin, array $args, string $type): CallFollowupTemplate|WhatsappFollowupTemplate
    {
        $id = (int) ($args['template_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('template_id is required. Use list_followup_templates.');
        }

        // Only Default Followup Setups; a stage's custom ladder is edited through set_stage_followups.
        return $this->templateModel($type)::where('admin_id', $this->adminIdOf($admin))->where('is_default', 1)->find($id)
            ?? throw new McpToolException("template_id {$id} is not a {$type} Default Followup Setup on this tenant. Use list_followup_templates.");
    }

    /** FollowUpSetupRequest / WhatsappFollowUpSetupRequest, with the step delay named day_offset as everywhere else here. */
    private function validTemplate(array $input, string $type): array
    {
        $priorities = implode(',', Lead::PRIORITIES);

        return Validator::make($input, [
            'name'               => 'required|string|max:255',
            'steps'              => 'required|array|min:1|max:50',
            'steps.*.day_offset' => 'required|integer|min:0',
            'steps.*.title'      => 'required|string|max:255',
            'steps.*.priority'   => "nullable|string|in:{$priorities}",
            'steps.*.description' => 'nullable|string',
            'steps.*.ai_notes'   => 'nullable|string',
        ] + ($type === 'whatsapp' ? ['steps.*.link' => 'nullable|string|max:255'] : []))->validate();
    }

    private function writeItems(CallFollowupTemplate|WhatsappFollowupTemplate $template, array $steps, string $type): void
    {
        foreach (array_values($steps) as $step) {
            $template->items()->create([
                'day_offset'  => (int) $step['day_offset'],
                'title'       => $step['title'],
                'priority'    => $step['priority'] ?? 'medium',
                'description' => $step['description'] ?? null,
                'ai_notes'    => $step['ai_notes'] ?? null,
            ] + ($type === 'whatsapp' ? ['link' => $step['link'] ?? null] : []));
        }
    }

    // --- A stage's follow-up ladder

    public function getStageFollowups(User $admin, array $args): array
    {
        $stage = $this->ownedStage($this->adminIdOf($admin), $args['stage_id'] ?? 0);

        return $this->stageFollowups($stage);
    }

    /**
     * Save a stage's call or WhatsApp ladder: the pipeline board's stage menu
     * → Call/WhatsApp Followup. Runs the web controller's saveStageSettings()
     * as the admin, so the ladder is (re)built for the leads already in the
     * stage and, on the master pipeline, mirrored to every sub-pipeline stage.
     */
    public function setStageFollowups(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $stage   = $this->ownedStage($adminId, $args['stage_id'] ?? 0);
        $this->assertOwnSettings($stage);
        $type = $this->followupType($args);

        $syncMode = $args['sync_mode'] ?? 'replace';
        if (!in_array($syncMode, ['replace', 'add', 'merge'], true)) {
            throw new McpToolException('sync_mode must be replace, add or merge.');
        }

        $hasTemplate = !empty($args['template_id']);
        $hasSteps    = !empty($args['steps']);
        if ($hasTemplate === $hasSteps) {
            throw new McpToolException('Pass either template_id (a Default Followup Setup, from list_followup_templates) or steps (a custom ladder), not both.');
        }

        $existing = StageFollowupSetting::where('stage_id', $stage->id)->first();
        $payload  = [
            'followup_type' => $type,
            // The web form always posts the stage's current limit; do the same
            // so leaving it out does not reset it to the default.
            'lead_limit'    => $args['lead_limit'] ?? $existing?->lead_limit ?? 50,
            'sync_mode'     => $syncMode,
        ];

        if ($hasTemplate) {
            $template = $this->templateModel($type)::where('admin_id', $adminId)->where('is_default', 1)
                ->find((int) $args['template_id'])
                ?? throw new McpToolException("template_id {$args['template_id']} is not a {$type} Default Followup Setup on this tenant. Use list_followup_templates.");

            $payload += ['use_default' => 1, 'template_id' => (string) $template->id];
        } else {
            $label = $type === 'call' ? 'Call' : 'WhatsApp';
            $payload += [
                'use_default'          => 0,
                'custom_template_name' => trim((string) ($args['template_name'] ?? '')) ?: "{$stage->name} {$label} Followups",
                'steps'                => $this->validSteps((array) $args['steps'], $type),
            ];
        }

        $this->callAsAdmin($admin, function () use ($payload, $stage) {
            $request = StageSettingsRequest::create('/internal/mcp-stage-settings', 'POST', $payload);
            $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

            return app(PipelineController::class)->saveStageSettings($request, $stage);
        }, 'Could not save the stage follow-ups.');

        return $this->stageFollowups($stage->fresh()) + [
            'sync_mode'      => $syncMode,
            'leads_in_stage' => Lead::where('stage_id', $stage->id)->count(),
        ];
    }

    /**
     * Detach a stage's call or WhatsApp ladder. Like the web action, this also
     * deletes the open (pending / today's) follow-ups of that type for every
     * lead in the stage — and in its sub-pipeline copies on the master pipeline.
     */
    public function removeStageFollowups(User $admin, array $args): array
    {
        $stage = $this->ownedStage($this->adminIdOf($admin), $args['stage_id'] ?? 0);
        $this->assertOwnSettings($stage);
        $type = $this->followupType($args);

        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('confirm must be true: this deletes the open follow-ups of that type for every lead in the stage.');
        }

        $stageIds = PiplelineStages::where('master_stage_id', $stage->id)->pluck('id')->push($stage->id);
        $open     = Followup::whereIn('lead_id', Lead::whereIn('stage_id', $stageIds)->select('id'))
            ->where('type', $type)->whereIn('status', ['pending', 'in_progress'])->count();

        $this->callAsAdmin(
            $admin,
            fn () => app(PipelineController::class)->removeStageFollowup(new Request(), $stage, $type),
            'Could not remove the stage follow-ups.'
        );

        return ['stage_id' => $stage->id, 'removed' => $type, 'open_followups_deleted' => $open];
    }

    private function stageFollowups(PiplelineStages $stage): array
    {
        // New arrivals in a mirrored sub-pipeline stage get the master stage's ladder.
        $sourceId = $stage->master_stage_id ?: $stage->id;
        $setting  = StageFollowupSetting::with(['callTemplate.items', 'whatsappTemplate.items'])
            ->where('stage_id', $sourceId)->first();

        return [
            'stage'                  => ['id' => $stage->id, 'name' => $stage->name, 'pipeline_id' => $stage->pipeline_id],
            'inherits_from_stage_id' => $stage->master_stage_id,
            'lead_limit'             => $setting?->lead_limit,
            'call'                   => $setting?->callTemplate ? $this->ladder($setting->callTemplate, 'call') : null,
            'whatsapp'               => $setting?->whatsappTemplate ? $this->ladder($setting->whatsappTemplate, 'whatsapp') : null,
        ];
    }

    /** One ladder as the tools show it; also used by the automation overview. */
    public function ladder(CallFollowupTemplate|WhatsappFollowupTemplate $template, string $type): array
    {
        return [
            'template_id'      => $template->id,
            'template_name'    => $template->name,
            'is_default_setup' => (bool) $template->is_default,
            'steps'            => $template->items->map(fn ($item) => [
                'day_offset'  => (int) $item->day_offset,
                'title'       => $item->title,
                'priority'    => $item->priority,
                'description' => $item->description,
                'ai_notes'    => $item->ai_notes,
            ] + ($type === 'whatsapp' ? ['link' => $item->link] : []))->values(),
        ];
    }

    /** The web UI only offers ladders on stages that are not mirrored from the master pipeline. */
    private function assertOwnSettings(PiplelineStages $stage): void
    {
        if ($stage->master_stage_id) {
            throw new McpToolException("Stage {$stage->id} mirrors master stage {$stage->master_stage_id} and follows its follow-ups. Set them on stage {$stage->master_stage_id} instead; that also updates this stage.");
        }
    }

    private function validSteps(array $steps, string $type): array
    {
        if (count($steps) > 50) {
            throw new McpToolException('A ladder can have at most 50 steps.');
        }

        $out = [];
        foreach (array_values($steps) as $i => $step) {
            $step     = (array) $step;
            $n        = $i + 1;
            $priority = $step['priority'] ?? 'medium';
            if (!in_array($priority, Lead::PRIORITIES, true)) {
                throw new McpToolException("steps[{$n}].priority must be one of: " . implode(', ', Lead::PRIORITIES) . '.');
            }

            $out[] = [
                'day_offset'  => $step['day_offset'] ?? null,
                'title'       => $step['title'] ?? null,
                'priority'    => $priority,
                'description' => $step['description'] ?? null,
                'ai_notes'    => $step['ai_notes'] ?? null,
            ] + ($type === 'whatsapp' ? ['link' => $step['link'] ?? null] : []);
        }

        return $out;
    }

    /**
     * Run a web controller action as the admin and turn its JSON failure (the
     * stage actions answer errors with a JSON body, not an exception) into a
     * tool error.
     */
    private function callAsAdmin(User $admin, \Closure $action, string $fallback): array
    {
        try {
            /** @var JsonResponse $response */
            $response = $this->actingAs($admin, $action);
        } catch (AuthorizationException) {
            throw new McpToolException('The tenant admin account does not have permission to change stage follow-ups.');
        }

        $data = json_decode($response->getContent(), true) ?: [];
        if ($response->getStatusCode() >= 400 || empty($data['success'])) {
            throw new McpToolException($data['message'] ?? $fallback);
        }

        return $data;
    }

    private function followupType(array $args, string $field = 'followup_type'): string
    {
        $type = $args[$field] ?? null;
        if (!in_array($type, self::TYPES, true)) {
            throw new McpToolException("{$field} must be call or whatsapp.");
        }

        return $type;
    }

    /** @return class-string<CallFollowupTemplate|WhatsappFollowupTemplate> */
    private function templateModel(string $type): string
    {
        return $type === 'call' ? CallFollowupTemplate::class : WhatsappFollowupTemplate::class;
    }

    private function ownedType(int $adminId, array $args): CallFollowupType
    {
        $id = (int) ($args['type_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('type_id is required. Use list_followup_types.');
        }

        return CallFollowupType::where('admin_id', $adminId)->find($id)
            ?? throw new McpToolException("Follow-up type {$id} was not found for this tenant.");
    }

    private function validTypeName(int $adminId, array $args, ?int $ignoreId): string
    {
        $data = Validator::make(['name' => trim((string) ($args['name'] ?? ''))], [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('call_followup_types', 'name')->ignore($ignoreId)->where('admin_id', $adminId),
            ],
        ], ['name.unique' => 'A follow-up type with this name already exists.'])->validate();

        return $data['name'];
    }

    private function rulesStillUsing(int $adminId, string $name, string $verb): array
    {
        $rules = FormulaRule::where('admin_id', $adminId)->where('condition_followup_type', $name)->get(['id', 'name', 'status']);
        if ($rules->isEmpty()) {
            return [];
        }

        return [
            'warning'                    => "These Submission Rules still count \"{$name}\" reports, which the {$verb} type no longer produces. Point them at another type with update_submission_rule.",
            'submission_rules_affected'  => $rules->values(),
        ];
    }
}
