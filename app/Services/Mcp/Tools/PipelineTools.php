<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\PipelineController;
use App\Models\Pipeline;
use App\Models\PipelineResponsible;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Illuminate\Support\Facades\DB;

/**
 * Pipeline and stage create/read/update. Deleting them lives in
 * PipelineAdminTools (delete_pipeline / delete_stage), which moves the leads
 * out first and asks for confirmation, because removing a stage reshuffles leads.
 *
 * Editing the master pipeline's stages mirrors them onto every sub-pipeline,
 * by running the same propagation the web controller uses. A company starts
 * with no pipelines; create_pipeline with is_master makes its master, as the
 * sidebar's "Make this the Master Pipeline" does.
 */
class PipelineTools
{
    use ActsAsAdmin;

    public function create(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $name     = $this->uniqueName($adminId, $args['name'] ?? null);
        $isMaster = !empty($args['is_master']);

        if ($isMaster && Pipeline::where('admin_id', $adminId)->where('is_master', true)->exists()) {
            throw new McpToolException('This company already has a master pipeline (see list_pipelines) — create a sub-pipeline instead, or change the master\'s stages with create_stage / update_stage.');
        }
        if ($isMaster && !empty($args['responsibles'])) {
            throw new McpToolException('The master pipeline takes no responsibles: only admins and managers see it, and it shows every lead. Give responsibles to sub-pipelines instead.');
        }

        $custom = $this->stageNames($args['stages'] ?? []);
        $linked = [];

        $pipeline = DB::transaction(function () use ($adminId, $admin, $name, $custom, $args, $isMaster, &$linked) {
            $pipeline = Pipeline::create([
                'name'       => $name,
                'is_master'  => $isMaster,
                'created_by' => $admin->id,
                'admin_id'   => $adminId,
            ]);

            $controller = app(PipelineController::class);

            if ($isMaster) {
                // As the web's "Make this the Master Pipeline": the stages given, else the default set.
                $stageNames = $custom->isNotEmpty() ? $custom : collect(config('pipeline.default_stages'));
                foreach ($stageNames->values() as $i => $stageName) {
                    PiplelineStages::create(['pipeline_id' => $pipeline->id, 'master_stage_id' => null, 'name' => $stageName, 'position' => $i]);
                }

                if ($args['link_existing_pipelines'] ?? true) {
                    $linked = $this->linkSubPipelinesToMaster($pipeline);
                }
            } elseif ($custom->isNotEmpty()) {
                foreach ($custom as $i => $stageName) {
                    PiplelineStages::create(['pipeline_id' => $pipeline->id, 'master_stage_id' => null, 'name' => $stageName, 'position' => $i]);
                }
            } else {
                $master = Pipeline::where('admin_id', $adminId)->where('is_master', true)->with('stages')->first();

                if ($master && $master->stages->isNotEmpty()) {
                    foreach ($master->stages as $ms) {
                        $child = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'master_stage_id' => $ms->id, 'name' => $ms->name, 'position' => $ms->position]);
                        $this->invoke($controller, 'copyStageSettingsToChild', $ms, $child);
                    }
                } else {
                    foreach (config('pipeline.default_stages') as $i => $stageName) {
                        PiplelineStages::create(['pipeline_id' => $pipeline->id, 'master_stage_id' => null, 'name' => $stageName, 'position' => $i]);
                    }
                }
            }

            if (!empty($args['responsibles'])) {
                $this->syncResponsibles($pipeline, $adminId, $admin, (array) $args['responsibles']);
            }

            return $pipeline;
        });

        $result = $this->describe($pipeline);
        if ($isMaster) {
            $result['linked_sub_pipelines'] = $linked;
        }

        return $result;
    }

    /**
     * Point the stages of the company's existing sub-pipelines at the new
     * master's stage of the same name (case-insensitive). A sub-pipeline made
     * before any master exists has stages linked to nothing. Linking them puts
     * their leads on the master board, and lets later edits to the master's
     * stages update these stages. Unlinked, a master edit would add a second
     * copy of each stage. Stages already linked are left alone, and a
     * master stage gets at most one stage per sub-pipeline. Stages with no
     * matching name stay the sub-pipeline's own and are reported back.
     */
    private function linkSubPipelinesToMaster(Pipeline $master): array
    {
        $masterStageIds = PiplelineStages::where('pipeline_id', $master->id)->pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => [mb_strtoupper(trim($name)) => $id]);

        $report = [];
        $subPipelines = Pipeline::where('admin_id', $master->admin_id)->where('is_master', false)
            ->with(['stages' => fn ($q) => $q->orderBy('position')->orderBy('id')])
            ->orderBy('id')
            ->get();

        foreach ($subPipelines as $sub) {
            $taken = $sub->stages->pluck('master_stage_id')->filter()->flip();
            $linked = 0;
            $unmatched = [];

            foreach ($sub->stages->whereNull('master_stage_id') as $stage) {
                $masterStageId = $masterStageIds[mb_strtoupper(trim($stage->name))] ?? null;

                if ($masterStageId && !isset($taken[$masterStageId])) {
                    $stage->update(['master_stage_id' => $masterStageId]);
                    $taken[$masterStageId] = true;
                    $linked++;
                } else {
                    $unmatched[] = $stage->name;
                }
            }

            $report[] = ['pipeline_id' => $sub->id, 'name' => $sub->name, 'stages_linked' => $linked, 'stages_not_linked' => $unmatched];
        }

        return $report;
    }

    /** Trimmed, non-empty stage names from the tool's stages list; refuses duplicates and over-long names. */
    private function stageNames(mixed $stages)
    {
        $names = collect((array) $stages)->map(fn ($s) => trim((string) $s))->filter()->values();

        if ($long = $names->first(fn ($n) => mb_strlen($n) > 255)) {
            throw new McpToolException('Stage names can be at most 255 characters: "'.mb_substr($long, 0, 40).'…".');
        }

        $dupes = $names->countBy(fn ($n) => mb_strtoupper($n))->filter(fn ($count) => $count > 1)->keys();
        if ($dupes->isNotEmpty()) {
            throw new McpToolException('Each stage needs a different name; repeated: '.$dupes->implode(', ').'.');
        }

        return $names;
    }

    public function get(User $admin, array $args): array
    {
        return $this->describe($this->ownedPipeline($this->adminIdOf($admin), $args['pipeline_id'] ?? 0));
    }

    public function update(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $pipeline = $this->ownedPipeline($adminId, $args['pipeline_id'] ?? 0);

        if (!array_key_exists('name', $args) && !array_key_exists('responsibles', $args)) {
            throw new McpToolException('Nothing to update — pass name and/or responsibles.');
        }

        DB::transaction(function () use ($pipeline, $adminId, $admin, $args) {
            if (array_key_exists('name', $args)) {
                $pipeline->update(['name' => $this->uniqueName($adminId, $args['name'], $pipeline->id)]);
            }

            if (array_key_exists('responsibles', $args)) {
                if ($pipeline->is_master) {
                    throw new McpToolException('Responsibles cannot be modified for the master pipeline.');
                }
                $this->syncResponsibles($pipeline, $adminId, $admin, (array) $args['responsibles']);
            }
        });

        return $this->describe($pipeline->fresh());
    }

    public function createStage(User $admin, array $args): array
    {
        $adminId  = $this->adminIdOf($admin);
        $pipeline = $this->ownedPipeline($adminId, $args['pipeline_id'] ?? 0);
        $name     = trim((string) ($args['name'] ?? ''));

        if ($name === '' || mb_strlen($name) > 255) {
            throw new McpToolException('name is required (max 255 characters).');
        }

        $stage = DB::transaction(function () use ($pipeline, $name, $args) {
            $stage = PiplelineStages::create([
                'pipeline_id' => $pipeline->id,
                'name'        => $name,
                'position'    => (int) PiplelineStages::where('pipeline_id', $pipeline->id)->max('position') + 1,
            ]);

            $this->place($pipeline, $stage, $args['position'] ?? null);

            return $stage->fresh();
        });

        return ['stage' => $this->stageRow($stage)] + $this->describe($pipeline);
    }

    public function updateStage(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $stage   = $this->ownedStage($adminId, $args['stage_id'] ?? 0);

        if (!array_key_exists('name', $args) && !array_key_exists('position', $args)) {
            throw new McpToolException('Nothing to update — pass name and/or position.');
        }

        $name = null;
        if (array_key_exists('name', $args)) {
            $name = trim((string) $args['name']);
            if ($name === '' || mb_strlen($name) > 255) {
                throw new McpToolException('name cannot be empty (max 255 characters).');
            }
        }

        $pipeline = $stage->pipeline;

        DB::transaction(function () use ($stage, $pipeline, $args, $name) {
            if ($name !== null) {
                $stage->update(['name' => $name]);
            }

            $this->place($pipeline, $stage, $args['position'] ?? null, move: array_key_exists('position', $args));
        });

        return ['stage' => $this->stageRow($stage->fresh())] + $this->describe($pipeline);
    }

    /**
     * Put a stage at a 0-based position (null = end) and rewrite the whole
     * pipeline's positions to 0..n-1, as the web reorder does. A master
     * pipeline's result is then mirrored onto its sub-pipelines.
     */
    private function place(Pipeline $pipeline, PiplelineStages $stage, mixed $position, bool $move = true): void
    {
        if ($move) {
            $ordered = PiplelineStages::where('pipeline_id', $pipeline->id)
                ->where('id', '!=', $stage->id)
                ->orderBy('position')->orderBy('id')
                ->get()->all();

            $at = $position === null ? count($ordered) : max(0, min(count($ordered), (int) $position));
            array_splice($ordered, $at, 0, [$stage]);

            foreach ($ordered as $i => $s) {
                if ((int) $s->position !== $i) {
                    $s->update(['position' => $i]);
                }
            }
        }

        if ($pipeline->is_master) {
            $this->invoke(app(PipelineController::class), 'propagateMasterStagesToChildren', $pipeline);
        }
    }

    private function syncResponsibles(Pipeline $pipeline, int $adminId, User $admin, array $ids): void
    {
        $valid = User::whereIn('id', array_filter($ids, 'is_numeric'))
            ->where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))
            ->pluck('id');

        $existing = PipelineResponsible::where('pipeline_id', $pipeline->id)->pluck('responsible_id');

        PipelineResponsible::where('pipeline_id', $pipeline->id)->whereIn('responsible_id', $existing->diff($valid))->delete();

        foreach ($valid->diff($existing) as $userId) {
            PipelineResponsible::create(['pipeline_id' => $pipeline->id, 'responsible_id' => $userId, 'assigned_by' => $admin->id]);
        }
    }

    private function uniqueName(int $adminId, mixed $name, ?int $ignoreId = null): string
    {
        $name = trim((string) $name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new McpToolException('name is required (max 255 characters).');
        }

        $taken = Pipeline::where('admin_id', $adminId)->where('name', $name)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();

        if ($taken) {
            throw new McpToolException("A pipeline named \"{$name}\" already exists.");
        }

        return $name;
    }

    private function describe(Pipeline $pipeline): array
    {
        $pipeline->load(['stages', 'responsibleUsers']);

        return [
            'id'           => $pipeline->id,
            'name'         => $pipeline->name,
            'is_master'    => (bool) $pipeline->is_master,
            'is_paused'    => (bool) $pipeline->is_paused,
            'responsibles' => $pipeline->responsibleUsers->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'stages'       => $pipeline->stages->map(fn ($s) => $this->stageRow($s))->values(),
        ];
    }

    private function stageRow(PiplelineStages $s): array
    {
        return ['id' => $s->id, 'name' => $s->name, 'position' => $s->position, 'master_stage_id' => $s->master_stage_id];
    }
}
