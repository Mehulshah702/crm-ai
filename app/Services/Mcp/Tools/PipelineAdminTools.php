<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\PipelineController;
use App\Http\Controllers\Admin\TipController;
use App\Http\Requests\Admin\BulkActionLeadRequest;
use App\Models\Branding;
use App\Models\ContactType;
use App\Models\Followup;
use App\Models\FollowupReport;
use App\Models\FormulaRule;
use App\Models\Lead;
use App\Models\LeadReminder;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\PipelineFormSetting;
use App\Models\PiplelineStages;
use App\Models\Source;
use App\Models\StageChangeRule;
use App\Models\Tip;
use App\Models\Transport;
use App\Models\User;
use App\Models\WhatsappReplyAutomation;
use App\Services\Mcp\ToolModule;
use App\Services\PipelineVacationService;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Pipeline management beyond create/rename/stage edits: the board's own lead
 * search (with its "Refine Audience" filters and master-board columns),
 * deleting pipelines and stages, vacation mode, the lead-form field
 * visibility (Form Customize) and stage tips.
 *
 * Deletes go through the web controller so master → sub-pipeline propagation
 * stays identical, but the website's foreign keys cascade: removing a stage
 * or pipeline hard-deletes the leads still in it and every follow-up (with
 * its report) that ever sat on its stages. So the tools here refuse to drop
 * a stage that still holds leads unless told where to move them, move them
 * with the board's own bulk action, and re-point the history that would
 * otherwise be wiped before handing over to the controller.
 */
class PipelineAdminTools implements ToolModule
{
    use ActsAsAdmin;

    /** search sort => the list view's DataTable column index (null = board order). */
    private const SORTS = ['board' => null, 'created' => 5, 'title' => 1, 'contact' => 2, 'stage' => 4, 'responsible' => 14];

    /** MCP filter => the request key PipelineController::applyContactFilters() reads. */
    private const TEXT_FILTERS = [
        'country'     => 'country',
        'state'       => 'state',
        'city'        => 'city',
        'taluka'      => 'taluka',
        'district'    => 'district',
        'zip_code'    => 'zip',
        'destination' => 'destination',
    ];

    /** MCP filter => [request key, lookup model]. */
    private const LOOKUP_FILTERS = [
        'source_id'       => ['source', Source::class],
        'contact_type_id' => ['contacttype', ContactType::class],
        'transport_id'    => ['transport', Transport::class],
        'branding_id'     => ['branding', Branding::class],
    ];

    public function tools(): array
    {
        $id   = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str  = fn (string $d) => ['type' => 'string', 'description' => $d];
        $obj  = fn (array $props, array $required = []) => array_filter([
            'type'                 => 'object',
            'properties'           => $props ?: (object) [],
            'required'             => $required,
            'additionalProperties' => false,
        ], fn ($v) => $v !== []);
        $fieldKeys = array_keys(PipelineFormSetting::$fields);

        $searchProps = [
            'pipeline_id' => $id('From list_pipelines.'),
            'stage_id'    => $id('One board column. On the master pipeline a column also holds the leads in the linked sub-pipeline stages.'),
            'q'           => $str('Board search: lead title, contact name, company name, phone or email.'),
            'status'      => ['type' => 'string', 'enum' => ['open', 'won', 'lost']],
            'priority'    => ['type' => 'string', 'enum' => Lead::PRIORITIES],
            'assigned_to' => $id('User id, from list_rule_options.'),
        ];
        foreach (array_keys(self::LOOKUP_FILTERS) as $key) {
            $searchProps[$key] = $id('Refine Audience: id from the matching lookup list (sources, contact types, transports, brandings).');
        }
        foreach (array_keys(self::TEXT_FILTERS) as $key) {
            $searchProps[$key] = $str(in_array($key, ['country', 'state', 'city'], true) ? 'Refine Audience: exact match.' : 'Refine Audience: contains.');
        }
        $searchProps += [
            'sort'      => ['type' => 'string', 'enum' => array_keys(self::SORTS), 'description' => 'board = priority then newest (the kanban order). Default created.'],
            'direction' => ['type' => 'string', 'enum' => ['asc', 'desc'], 'description' => 'Default desc. Ignored for board.'],
            'ids_only'  => ['type' => 'boolean', 'description' => 'Return just the matching lead ids (up to 5000), for bulk_update_leads.'],
            'limit'     => $id('Page size, default 25, max 100.'),
            'page'      => $id('1-based page number.'),
        ];

        return [
            'search_pipeline_leads' => [
                'description' => "Search one pipeline's leads exactly as its board and list view do: the search box (also matches company names), the Refine Audience contact filters, and master-board columns that include the linked sub-pipeline leads. Returns per-column totals for the same filters. Use list_leads for searches across pipelines.",
                'schema'      => $obj($searchProps, ['pipeline_id']),
                'handler'     => fn (User $admin, array $args) => $this->search($admin, $args),
            ],
            'delete_pipeline' => [
                'description' => "Delete a sub-pipeline (pipeline menu → Delete). As on the website, its stages and every lead still in it are deleted permanently; pass move_leads_to_stage_id to move its leads into another pipeline's stage first (like Change Pipeline). Notes, reminders and follow-up history of leads that now live elsewhere are kept. The master pipeline cannot be deleted. Needs confirm: true.",
                'schema'      => $obj([
                    'pipeline_id'            => $id('From list_pipelines.'),
                    'move_leads_to_stage_id' => $id('Optional: a stage in another pipeline to move the leads to first.'),
                    'confirm'                => ['type' => 'boolean', 'description' => 'Must be true.'],
                ], ['pipeline_id', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->deletePipeline($admin, $args),
            ],
            'delete_stage' => [
                'description' => "Delete a stage (pipeline settings → remove a stage row). Deleting a master-pipeline stage removes its linked stage from every sub-pipeline too. If the stage (or a linked sub-pipeline stage) still holds leads, give move_leads_to_stage_id, a stage of the same pipeline: they are moved there with the board's Change Stage first (fires the stage-change automation), because the website would delete them. The stage's follow-up ladder and tips go with it; rules pointing at it are listed. Needs confirm: true.",
                'schema'      => $obj([
                    'stage_id'               => $id('From get_pipeline.'),
                    'move_leads_to_stage_id' => $id('Another stage of the same pipeline. Required when the stage has leads.'),
                    'confirm'                => ['type' => 'boolean', 'description' => 'Must be true.'],
                ], ['stage_id', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->deleteStage($admin, $args),
            ],
            'get_pipeline_vacation' => [
                'description' => "Vacation mode status of a pipeline and what toggling it would do right now (the confirm dialog's numbers): how many follow-ups/reminders would freeze, or on resume how far they move and how many leads get follow-ups.",
                'schema'      => $obj(['pipeline_id' => $id('From list_pipelines.')], ['pipeline_id']),
                'handler'     => fn (User $admin, array $args) => $this->vacation($admin, $args),
            ],
            'set_pipeline_vacation' => [
                'description' => "Turn vacation mode on or off for a sub-pipeline. On: its follow-ups freeze (nothing goes missed, entering leads get no follow-ups) for every responsible user. Off: open follow-ups and pending reminders move forward by the days paused, and leads that arrived meanwhile get their follow-ups. No change if it is already in that state.",
                'schema'      => $obj([
                    'pipeline_id' => $id('From list_pipelines. Not the master pipeline.'),
                    'on'          => ['type' => 'boolean'],
                    'note'        => $str('Optional reason, stored with the vacation when turning it on.'),
                ], ['pipeline_id', 'on']),
                'handler'     => fn (User $admin, array $args) => $this->setVacation($admin, $args),
            ],
            'get_lead_form_fields' => [
                'description' => 'Which fields the Add/Edit Lead form shows (Pipeline → Form Customize). One setting for the whole account.',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->formFields($admin),
            ],
            'set_lead_form_fields' => [
                'description' => 'Show or hide fields on the Add/Edit Lead form for every pipeline (Form Customize). Fields not named keep their setting.',
                'schema'      => $obj([
                    'hide' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $fieldKeys], 'description' => 'Field keys to hide.'],
                    'show' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $fieldKeys], 'description' => 'Field keys to show.'],
                ]),
                'handler'     => fn (User $admin, array $args) => $this->setFormFields($admin, $args),
            ],
            'list_stage_tips' => [
                'description' => "Tips shown for a stage (stage menu → Tips, and the lead panel's tips button), newest first. A sub-pipeline stage also shows its master stage's tips (inherited: true).",
                'schema'      => $obj(['stage_id' => $id('From get_pipeline.')], ['stage_id']),
                'handler'     => fn (User $admin, array $args) => $this->tips($admin, $args),
            ],
            'create_stage_tip' => [
                'description' => 'Add a tip to a stage. A tip on a master-pipeline stage also shows on the linked stage of every sub-pipeline.',
                'schema'      => $obj([
                    'stage_id' => $id('From get_pipeline.'),
                    'title'    => $str('Up to 255 characters.'),
                    'content'  => $str('Optional plain text.'),
                ], ['stage_id', 'title']),
                'handler'     => fn (User $admin, array $args) => $this->createTip($admin, $args),
            ],
            'update_stage_tip' => [
                'description' => 'Edit a stage tip. Send only what changes.',
                'schema'      => $obj([
                    'tip_id'  => $id('From list_stage_tips.'),
                    'title'   => $str('Up to 255 characters.'),
                    'content' => $str('Plain text; empty string clears it.'),
                ], ['tip_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateTip($admin, $args),
            ],
            'delete_stage_tip' => [
                'description' => 'Delete a stage tip.',
                'schema'      => $obj(['tip_id' => $id('From list_stage_tips.')], ['tip_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteTip($admin, $args),
            ],
        ];
    }

    // --- Board / list search

    /**
     * Built on PipelineController's own leadQuery() and stage-column helpers
     * (run as the admin), so a filter here returns exactly the cards the board
     * would show. status/priority/assigned_to narrow on top, as list_leads does.
     */
    public function search(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $pipeline = $this->ownedPipeline($adminId, $args['pipeline_id'] ?? 0);
        $pipeline->load('stages');

        $stage = null;
        if (!empty($args['stage_id'])) {
            $stage = $this->ownedStage($adminId, $args['stage_id']);
            if ((int) $stage->pipeline_id !== $pipeline->id) {
                throw new McpToolException("stage_id {$stage->id} is not a stage of pipeline {$pipeline->id}. Use get_pipeline.");
            }
        }

        $filters = ['q' => trim((string) ($args['q'] ?? ''))];
        foreach (self::LOOKUP_FILTERS as $arg => [$key, $model]) {
            if (!empty($args[$arg])) {
                if (!$model::where('admin_id', $adminId)->whereKey((int) $args[$arg])->exists()) {
                    throw new McpToolException("{$arg} {$args[$arg]} was not found for this tenant.");
                }
                $filters[$key] = (int) $args[$arg];
            }
        }
        foreach (self::TEXT_FILTERS as $arg => $key) {
            if (isset($args[$arg]) && trim((string) $args[$arg]) !== '') {
                $filters[$key] = trim((string) $args[$arg]);
            }
        }

        $extra = [];
        if (!empty($args['status'])) {
            if (!in_array($args['status'], ['open', 'won', 'lost'], true)) {
                throw new McpToolException('status must be open, won or lost.');
            }
            $extra['status'] = $args['status'];
        }
        if (!empty($args['priority'])) {
            if (!in_array($args['priority'], Lead::PRIORITIES, true)) {
                throw new McpToolException('priority must be one of: ' . implode(', ', Lead::PRIORITIES) . '.');
            }
            $extra['priority'] = $args['priority'];
        }
        if (!empty($args['assigned_to'])) {
            $this->assertTenantUser($adminId, $args['assigned_to'], 'assigned_to');
            $extra['assigned_to'] = (int) $args['assigned_to'];
        }

        $sort = $args['sort'] ?? 'created';
        if (!array_key_exists($sort, self::SORTS)) {
            throw new McpToolException('sort must be one of: ' . implode(', ', array_keys(self::SORTS)) . '.');
        }
        $direction = $args['direction'] ?? 'desc';
        if (!in_array($direction, ['asc', 'desc'], true)) {
            throw new McpToolException('direction must be asc or desc.');
        }

        $limit      = max(1, min(100, (int) ($args['limit'] ?? 25)));
        $page       = max(1, (int) ($args['page'] ?? 1));
        $controller = app(PipelineController::class);

        return $this->actingAs($admin, function () use ($controller, $pipeline, $stage, $filters, $extra, $sort, $direction, $limit, $page, $args) {
            $request  = Request::create('/internal/mcp-pipeline-leads', 'GET', $filters);
            $childMap = $this->invoke($controller, 'childStageMap', $pipeline);
            $narrowed = function (array $stageIds) use ($controller, $request, $extra) {
                $query = $this->invoke($controller, 'leadQuery', $request, $stageIds);
                foreach ($extra as $col => $value) {
                    $query->where($col, $value);
                }

                return $query;
            };

            $query = $narrowed($stage
                ? $this->invoke($controller, 'stageSourceIds', $stage, $childMap)
                : $this->invoke($controller, 'boardStageIds', $pipeline));
            $total = (clone $query)->count();

            if ($sort === 'board') {
                $query->orderByRaw((new \ReflectionClassConstant(PipelineController::class, 'PRIORITY_ORDER'))->getValue())->latest();
            } else {
                $this->invoke($controller, 'applyListOrder', $query, Request::create('/internal', 'GET', [
                    'order' => [['column' => self::SORTS[$sort], 'dir' => $direction]],
                ]));
            }

            $result = [
                'pipeline' => ['id' => $pipeline->id, 'name' => $pipeline->name, 'is_master' => (bool) $pipeline->is_master],
                'total'    => $total,
            ];

            if (!empty($args['ids_only'])) {
                $ids = $query->limit(5000)->pluck('id')->all();

                return $result + ['truncated' => $total > count($ids), 'ids' => $ids];
            }

            $labels = $this->invoke($controller, 'stageLabelMap', $pipeline);
            $leads  = $query->with([...$this->invoke($controller, 'leadRelations'), 'pipeline:id,name', 'stage:id,name'])
                ->forPage($page, $limit)->get();

            return $result + [
                'page'    => $page,
                'limit'   => $limit,
                'columns' => $pipeline->stages->map(fn (PiplelineStages $s) => [
                    'stage_id' => $s->id,
                    'name'     => $s->name,
                    'total'    => $narrowed($this->invoke($controller, 'stageSourceIds', $s, $childMap))->count(),
                ])->values(),
                'leads'   => $leads->map(fn (Lead $l) => $this->leadRow($l, $labels))->values(),
            ];
        });
    }

    // --- Deleting pipelines and stages

    public function deletePipeline(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $pipeline = $this->ownedPipeline($adminId, $args['pipeline_id'] ?? 0);

        if ($pipeline->is_master) {
            throw new McpToolException('The master pipeline cannot be deleted.');
        }
        if (($args['confirm'] ?? null) !== true) {
            throw new McpToolException('delete_pipeline needs confirm: true. It permanently deletes the pipeline, its stages and every lead still in it; pass move_leads_to_stage_id to keep the leads.');
        }

        $target = null;
        if (!empty($args['move_leads_to_stage_id'])) {
            $target = $this->ownedStage($adminId, $args['move_leads_to_stage_id'], 'move_leads_to_stage_id');
            if ((int) $target->pipeline_id === $pipeline->id) {
                throw new McpToolException('move_leads_to_stage_id must be a stage in another pipeline. Use list_pipelines.');
            }
        }

        $stageIds = PiplelineStages::where('pipeline_id', $pipeline->id)->pluck('id')->all();
        $leadIds  = Lead::where('pipeline_id', $pipeline->id)->pluck('id')->all();
        $trashed  = Lead::onlyTrashed()->where('pipeline_id', $pipeline->id)->count();
        $rules    = $this->rulesPointingAt($adminId, $stageIds, $pipeline->id);

        $kept = DB::transaction(function () use ($admin, $pipeline, $target, $leadIds, $stageIds) {
            if ($target && $leadIds) {
                $this->bulkMove($admin, $leadIds, [
                    'action'      => 'change_pipeline',
                    'pipeline_id' => $target->pipeline_id,
                    'stage_id'    => $target->id,
                ]);
            }

            $kept = $this->keepHistoryOfLeadsElsewhere($pipeline, $stageIds);

            $this->run($admin, fn () => app(PipelineController::class)->destroy($pipeline), 'Could not delete the pipeline.');

            return $kept;
        });

        return array_filter([
            'deleted_pipeline'     => ['id' => $pipeline->id, 'name' => $pipeline->name],
            'stages_deleted'       => count($stageIds),
            'leads_moved'          => $target ? count($leadIds) : 0,
            'moved_to'             => $target ? ['pipeline_id' => $target->pipeline_id, 'stage_id' => $target->id, 'stage' => $target->name] : null,
            'leads_deleted'        => $target ? 0 : count($leadIds),
            'trashed_leads_purged' => $trashed,
            'history_kept'         => $kept,
        ] + $rules, fn ($v) => $v !== null);
    }

    public function deleteStage(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $stage    = $this->ownedStage($adminId, $args['stage_id'] ?? 0);
        $pipeline = Pipeline::find($stage->pipeline_id);

        if (($args['confirm'] ?? null) !== true) {
            throw new McpToolException('delete_stage needs confirm: true.');
        }

        $stages = PiplelineStages::where('pipeline_id', $pipeline->id)->orderBy('position')->orderBy('id')->get();
        if ($stages->count() <= 1) {
            throw new McpToolException("Stage {$stage->id} is the only stage of pipeline {$pipeline->id}; a pipeline needs at least one stage.");
        }

        // A master stage takes its linked sub-pipeline stages with it.
        $childIds = $pipeline->is_master ? PiplelineStages::where('master_stage_id', $stage->id)->pluck('id')->all() : [];
        $affected = [$stage->id, ...$childIds];

        $own     = Lead::where('stage_id', $stage->id)->pluck('id')->all();
        $inChild = $childIds ? Lead::whereIn('stage_id', $childIds)->pluck('id')->all() : [];
        $trashed = Lead::onlyTrashed()->whereIn('stage_id', $affected)->count();

        $target = null;
        if (!empty($args['move_leads_to_stage_id'])) {
            $target = $this->ownedStage($adminId, $args['move_leads_to_stage_id'], 'move_leads_to_stage_id');
            if ((int) $target->pipeline_id !== $pipeline->id || $target->id === $stage->id) {
                throw new McpToolException("move_leads_to_stage_id must be another stage of pipeline {$pipeline->id}. Use get_pipeline.");
            }
        }

        if (($own || $inChild) && !$target) {
            $where = count($own) . ' lead(s) in it' . ($inChild ? ' and ' . count($inChild) . ' in the linked sub-pipeline stages' : '');
            throw new McpToolException("Stage \"{$stage->name}\" still has {$where}. Deleting it on the website would permanently delete them, so pass move_leads_to_stage_id (another stage of pipeline {$pipeline->id}) to move them first. search_pipeline_leads shows them.");
        }

        $rules    = $this->rulesPointingAt($adminId, $affected);
        $warnings = [];
        if (!$pipeline->is_master && $stage->master_stage_id) {
            $warnings[] = 'This stage mirrors a master-pipeline stage; the next edit to the master pipeline\'s stages will add it back.';
        }

        $remaining = $stages->reject(fn ($s) => $s->id === $stage->id)
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values()->all();

        $kept = DB::transaction(function () use ($admin, $pipeline, $target, $own, $inChild, $affected, $remaining) {
            if ($target && ($own || $inChild)) {
                $this->bulkMove($admin, [...$own, ...$inChild], ['action' => 'change_stage', 'stage_id' => $target->id]);
            }

            $kept = $this->keepFollowupHistory($affected);

            $this->run($admin, fn () => app(PipelineController::class)->updateStages(
                Request::create('/internal/mcp-stages', 'POST', ['stages' => $remaining]),
                $pipeline
            ), 'Could not delete the stage.');

            return $kept;
        });

        return array_filter([
            'deleted_stage'               => ['id' => $stage->id, 'name' => $stage->name, 'pipeline_id' => $pipeline->id],
            'sub_pipeline_stages_deleted' => count($childIds),
            'leads_moved'                 => count($own) + count($inChild),
            'moved_to'                    => $target ? ['stage_id' => $target->id, 'stage' => $target->name] : null,
            'trashed_leads_purged'        => $trashed,
            'followup_history_kept'       => $kept,
            'warnings'                    => $warnings ?: null,
            'stages'                      => PiplelineStages::where('pipeline_id', $pipeline->id)->orderBy('position')->get()
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'position' => $s->position])->values(),
        ] + $rules, fn ($v) => $v !== null);
    }

    // --- Vacation mode

    public function vacation(User $admin, array $args): array
    {
        $pipeline = $this->ownedPipeline($this->adminIdOf($admin), $args['pipeline_id'] ?? 0);

        $data = $this->run($admin, fn () => app(PipelineController::class)->vacationPreview($pipeline, app(PipelineVacationService::class)), 'Could not read vacation mode.');
        $open = $pipeline->currentVacation();

        return [
            'pipeline'          => ['id' => $pipeline->id, 'name' => $pipeline->name],
            'can_take_vacation' => $pipeline->canTakeVacation(),
            'is_paused'         => $data['is_paused'],
            'paused_at'         => $open?->paused_at?->toDateTimeString(),
            'note'              => $open?->note,
            'preview'           => $data['preview'],
        ];
    }

    public function setVacation(User $admin, array $args): array
    {
        $pipeline = $this->ownedPipeline($this->adminIdOf($admin), $args['pipeline_id'] ?? 0);

        if (!array_key_exists('on', $args) || !is_bool($args['on'])) {
            throw new McpToolException('on is required: true to pause the pipeline, false to resume it.');
        }
        if (!$pipeline->canTakeVacation()) {
            throw new McpToolException('The master pipeline cannot be put into vacation mode.');
        }

        if ((bool) $pipeline->is_paused === $args['on']) {
            return ['pipeline_id' => $pipeline->id, 'is_paused' => (bool) $pipeline->is_paused, 'changed' => false];
        }

        $note = trim((string) ($args['note'] ?? ''));
        $data = $this->run($admin, fn () => app(PipelineController::class)->toggleVacation(
            Request::create('/internal/mcp-vacation', 'PUT', $note === '' ? [] : ['note' => $note]),
            $pipeline,
            app(PipelineVacationService::class)
        ), 'Could not change vacation mode.');

        return [
            'pipeline_id' => $pipeline->id,
            'is_paused'   => $data['is_paused'],
            'changed'     => true,
            'result'      => $data['result'],
            'message'     => $data['message'],
        ];
    }

    // --- Lead form fields (Form Customize)

    public function formFields(User $admin): array
    {
        $master = $this->masterOf($admin);
        $hidden = PipelineFormSetting::hiddenFieldsForPipeline($master->id);

        return [
            'master_pipeline_id' => $master->id,
            'fields'             => collect(PipelineFormSetting::$fields)
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'hidden' => in_array($key, $hidden, true)])
                ->values(),
        ];
    }

    /**
     * The page posts the complete hidden list; this takes a partial change,
     * folds it into the stored set and posts that through saveFormCustomize().
     */
    public function setFormFields(User $admin, array $args): array
    {
        $master = $this->masterOf($admin);
        $keys   = array_keys(PipelineFormSetting::$fields);
        $hide   = array_values(array_unique((array) ($args['hide'] ?? [])));
        $show   = array_values(array_unique((array) ($args['show'] ?? [])));

        if (!$hide && !$show) {
            throw new McpToolException('Nothing to change — pass hide and/or show. get_lead_form_fields lists the field keys.');
        }
        if ($unknown = array_diff([...$hide, ...$show], $keys)) {
            throw new McpToolException('Unknown field key(s): ' . implode(', ', $unknown) . '. Valid keys: ' . implode(', ', $keys) . '.');
        }
        if ($both = array_intersect($hide, $show)) {
            throw new McpToolException('A field cannot be both hidden and shown: ' . implode(', ', $both) . '.');
        }

        $hidden = array_values(array_diff(
            array_unique([...PipelineFormSetting::hiddenFieldsForPipeline($master->id), ...$hide]),
            $show
        ));

        $this->actingAsChecked($admin, fn () => app(PipelineController::class)->saveFormCustomize(
            Request::create('/internal/mcp-form-customize', 'POST', ['hidden_fields' => $hidden]),
            $master
        ));

        return $this->formFields($admin);
    }

    // --- Stage tips

    public function tips(User $admin, array $args): array
    {
        $stage = $this->ownedStage($this->adminIdOf($admin), $args['stage_id'] ?? 0);

        $data = $this->run($admin, fn () => app(TipController::class)->index(Request::create('/internal/mcp-tips', 'GET'), $stage), 'Could not load the tips.');
        $ids  = array_column($data['tips'] ?? [], 'id');
        $tips = Tip::with('creator:id,name')->whereIn('id', $ids)->get()->keyBy('id');

        return [
            'stage' => ['id' => $stage->id, 'name' => $stage->name, 'pipeline_id' => $stage->pipeline_id],
            'tips'  => collect($ids)->map(fn ($id) => $this->tipRow($tips[$id], $stage->id))->values(),
        ];
    }

    public function createTip(User $admin, array $args): array
    {
        $stage = $this->ownedStage($this->adminIdOf($admin), $args['stage_id'] ?? 0);

        $data = $this->run($admin, fn () => app(TipController::class)->store(
            Request::create('/internal/mcp-tips', 'POST', $this->tipInput($args)),
            $stage
        ), 'Could not create the tip.');

        return $this->tipRow(Tip::with('creator:id,name')->findOrFail($data['tip']['id']), $stage->id);
    }

    /** The web form always sends both fields, so unsent ones are filled from the tip. */
    public function updateTip(User $admin, array $args): array
    {
        $tip = $this->ownedTip($admin, $args);
        if (!array_key_exists('title', $args) && !array_key_exists('content', $args)) {
            throw new McpToolException('Nothing to update — pass title and/or content.');
        }

        $this->run($admin, fn () => app(TipController::class)->update(
            Request::create('/internal/mcp-tips', 'PUT', $this->tipInput($args) + ['title' => $tip->title, 'content' => $tip->content]),
            $tip
        ), 'Could not update the tip.');

        return $this->tipRow($tip->fresh('creator:id,name'), $tip->stage_id);
    }

    public function deleteTip(User $admin, array $args): array
    {
        $tip = $this->ownedTip($admin, $args);

        $this->run($admin, fn () => app(TipController::class)->destroy($tip), 'Could not delete the tip.');

        return ['deleted_tip_id' => $tip->id, 'stage_id' => $tip->stage_id];
    }

    // --- Helpers

    /**
     * Move leads with the board's own bulk action, so they get the same
     * timeline rows and stage-change automation as a move made in the UI.
     */
    private function bulkMove(User $admin, array $leadIds, array $payload): void
    {
        $this->run($admin, function () use ($leadIds, $payload) {
            $request = BulkActionLeadRequest::create('/internal/mcp-bulk-leads', 'POST', $payload + ['lead_ids' => implode(',', $leadIds)]);
            $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

            return app(LeadController::class)->bulkAction($request);
        }, 'Could not move the leads out first.');
    }

    /**
     * Follow-ups cascade-delete with their stage, and their reports with
     * them — taking with it the history (and the report counts Submission
     * Rules read) of every lead that ever passed through the stage. Re-point
     * those rows to the lead's current stage instead. Raw query builder, so
     * updated_at (which orders the Followups tab) is left alone.
     */
    private function keepFollowupHistory(array $stageIds): int
    {
        return DB::table('followups')
            ->join('leads', 'leads.id', '=', 'followups.lead_id')
            ->whereIn('followups.stage_id', $stageIds)
            ->whereNotIn('leads.stage_id', $stageIds)
            ->update(['followups.stage_id' => DB::raw('leads.stage_id')]);
    }

    /**
     * Notes and reminders carry the pipeline they were written in and
     * cascade-delete with it, even when their lead has since moved on. Hand
     * them to the lead's current pipeline, and keep its follow-up history.
     *
     * @return array{followups:int, notes:int, reminders:int}
     */
    private function keepHistoryOfLeadsElsewhere(Pipeline $pipeline, array $stageIds): array
    {
        $kept = ['followups' => $this->keepFollowupHistory($stageIds), 'notes' => 0, 'reminders' => 0];

        foreach (['notes' => Notes::class, 'reminders' => LeadReminder::class] as $key => $model) {
            $homes = Lead::withTrashed()
                ->whereIn('id', $model::where('pipeline_id', $pipeline->id)->whereNotNull('lead_id')->select('lead_id'))
                ->where('pipeline_id', '!=', $pipeline->id)
                ->pluck('pipeline_id', 'id');

            foreach ($homes->groupBy(fn ($pipelineId) => $pipelineId, true) as $pipelineId => $leads) {
                $kept[$key] += $model::where('pipeline_id', $pipeline->id)
                    ->whereIn('lead_id', $leads->keys())
                    ->toBase()
                    ->update(['pipeline_id' => $pipelineId]);
            }
        }

        return $kept;
    }

    /** Rules that name a stage (or pipeline) about to go, so the caller can repoint them. */
    private function rulesPointingAt(int $adminId, array $stageIds, ?int $pipelineId = null): array
    {
        $stageRules = StageChangeRule::where('admin_id', $adminId)
            ->where(function ($q) use ($stageIds) {
                $q->where(fn ($t) => $t->where(fn ($s) => $s->whereNull('trigger_pipeline_type')->orWhere('trigger_pipeline_type', 'sales'))
                    ->whereIn('trigger_stage_id', $stageIds))
                    ->orWhereIn('action_move_stage_id', $stageIds)
                    ->orWhereIn('action_false_stage_id', $stageIds);
            })
            ->orderBy('name')->get(['id', 'name', 'status']);

        $submissionRules = FormulaRule::where('admin_id', $adminId)
            ->where(fn ($q) => $q->whereIn('trigger_stage_id', $stageIds)
                ->orWhereIn('action_true_stage_id', $stageIds)
                ->orWhereIn('action_false_stage_id', $stageIds))
            ->orderBy('name')->get(['id', 'name', 'status']);

        $replyRules = WhatsappReplyAutomation::where('admin_id', $adminId)->orderBy('name')->get()
            ->reject(fn ($r) => $r->isDataSourceScoped())
            ->filter(fn ($r) => ($pipelineId && (int) $r->pipeline_id === $pipelineId)
                || array_intersect(array_map('intval', (array) $r->stage_ids), $stageIds))
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'status' => $r->status])->values();

        if ($stageRules->isEmpty() && $submissionRules->isEmpty() && $replyRules->isEmpty()) {
            return [];
        }

        return array_filter([
            'rules_warning'      => 'These rules point at what was deleted and will not fire as before. Repoint them with update_stage_change_rule / update_submission_rule / update_whatsapp_rule.',
            'stage_change_rules' => $stageRules->isEmpty() ? null : $stageRules->values(),
            'submission_rules'   => $submissionRules->isEmpty() ? null : $submissionRules->values(),
            'whatsapp_rules'     => $replyRules->isEmpty() ? null : $replyRules,
        ]);
    }

    /**
     * Run a web controller action as the admin and return its JSON body,
     * turning a refusal (4xx/5xx, success:false or an abort) into a tool error.
     */
    private function run(User $admin, Closure $action, string $fallback): array
    {
        $response = $this->actingAsChecked($admin, $action, $fallback);

        $data = json_decode((string) $response->getContent(), true) ?: [];
        if ($response->getStatusCode() >= 400 || (array_key_exists('success', $data) && !$data['success'])) {
            throw new McpToolException($data['message'] ?? $fallback);
        }

        return $data;
    }

    private function actingAsChecked(User $admin, Closure $action, string $fallback = 'Not allowed.'): mixed
    {
        try {
            return $this->actingAs($admin, $action);
        } catch (HttpExceptionInterface $e) {
            throw new McpToolException(trim($fallback . ' ' . ($e->getMessage() ?: 'The admin account is not allowed to do this.')));
        } catch (AuthorizationException) {
            throw new McpToolException("{$fallback} The admin account is not allowed to do this.");
        }
    }

    private function masterOf(User $admin): Pipeline
    {
        return PipelineFormSetting::masterPipelineForAdmin($this->adminIdOf($admin))
            ?? throw new McpToolException('This account has no master pipeline yet, so there is no lead form to customize.');
    }

    private function ownedTip(User $admin, array $args): Tip
    {
        $id = (int) ($args['tip_id'] ?? 0);

        return Tip::where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("Tip {$id} was not found for this tenant. Use list_stage_tips.");
    }

    /**
     * title/content as the tip form posts them; the web's empty-string
     * middleware turns a cleared content box into null, so do the same.
     */
    private function tipInput(array $args): array
    {
        $input = array_intersect_key($args, array_flip(['title', 'content']));
        if (array_key_exists('content', $input) && trim((string) $input['content']) === '') {
            $input['content'] = null;
        }

        return $input;
    }

    private function tipRow(Tip $t, int $stageId): array
    {
        return [
            'id'         => $t->id,
            'stage_id'   => $t->stage_id,
            'inherited'  => (int) $t->stage_id !== $stageId,
            'title'      => $t->title,
            'content'    => $t->content,
            'created_by' => $t->creator?->name,
            'created_at' => $t->created_at?->toDateTimeString(),
        ];
    }

    private function leadRow(Lead $l, array $labels): array
    {
        $contact = $l->contact;

        return [
            'id'          => $l->id,
            'title'       => $l->title,
            'status'      => $l->status,
            'priority'    => $l->priority,
            'value'       => $l->value,
            'pipeline'    => ['id' => $l->pipeline_id, 'name' => $l->pipeline?->name],
            'stage'       => ['id' => $l->stage_id, 'name' => $l->stage?->name],
            'column'      => $labels[$l->stage_id] ?? null,
            'assigned_to' => ['id' => $l->assigned_to, 'name' => $l->assignee?->name],
            'source'      => $l->source?->name ?? $contact?->source?->name,
            'tags'        => $l->tags->pluck('name')->values(),
            'contact'     => $contact ? [
                'id'           => $contact->id,
                'name'         => $contact->name,
                'company'      => $contact->companies->first()?->name,
                'phones'       => $contact->phones->pluck('phone')->values(),
                'emails'       => $contact->emails->pluck('email')->values(),
                'contact_type' => $contact->contactType?->name,
                'city'         => $contact->city,
                'state'        => $contact->state,
            ] : null,
            'created_at'  => $l->created_at?->toDateTimeString(),
        ];
    }
}
