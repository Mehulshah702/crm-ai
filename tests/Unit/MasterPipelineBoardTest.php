<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\SetuPro\Services\Perm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * The master (Default) pipeline's board shows its own leads plus the leads of the EMPLOYEE pipelines linked to it
 * (every stage copied from the master, master_stage_id set). SUB pipelines (any stage of their own) keep their leads
 * on their own board only. Each employee or sub pipeline's board shows only its own leads.
 */
class MasterPipelineBoardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Pipeline $master;

    private PiplelineStages $masterStage;

    private PiplelineStages $masterStage2;

    private Pipeline $employee;

    private PiplelineStages $employeeStage;

    private PiplelineStages $employeeStage2;

    private Pipeline $sub;

    private PiplelineStages $subLinkedStage;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Perm::seedDefaults();
        Permission::firstOrCreate(['name' => 'lead.edit', 'guard_name' => 'web']);
        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->owner->givePermissionTo('pipeline.view', 'lead.edit');

        $this->master = Pipeline::create(['name' => 'default', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => true]);
        $this->masterStage = PiplelineStages::create(['pipeline_id' => $this->master->id, 'name' => 'Incoming', 'position' => 0]);
        $this->masterStage2 = PiplelineStages::create(['pipeline_id' => $this->master->id, 'name' => 'Discussion', 'position' => 1]);

        // Employee pipeline: every stage is a copy of a master stage.
        $this->employee = Pipeline::create(['name' => "Humic's Pipeline", 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => false]);
        $this->employeeStage = PiplelineStages::create(['pipeline_id' => $this->employee->id, 'master_stage_id' => $this->masterStage->id, 'name' => 'Incoming', 'position' => 0]);
        $this->employeeStage2 = PiplelineStages::create(['pipeline_id' => $this->employee->id, 'master_stage_id' => $this->masterStage2->id, 'name' => 'Discussion', 'position' => 1]);

        // Sub pipeline: one linked stage and one of its own.
        $this->sub = Pipeline::create(['name' => "Hardik's Pipeline", 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => false]);
        $this->subLinkedStage = PiplelineStages::create(['pipeline_id' => $this->sub->id, 'master_stage_id' => $this->masterStage->id, 'name' => 'Incoming', 'position' => 0]);
        PiplelineStages::create(['pipeline_id' => $this->sub->id, 'master_stage_id' => null, 'name' => 'Own stage', 'position' => 1]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function lead(PiplelineStages $stage, string $title): Lead
    {
        $contact = Contact::create(['name' => $title, 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);

        return Lead::create([
            'contact_id' => $contact->id, 'title' => $title, 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id,
            'admin_id' => $this->owner->id, 'assigned_to' => $this->owner->id, 'status' => 'open', 'priority' => 'medium',
        ]);
    }

    public function test_employee_and_sub_pipelines_are_told_apart(): void
    {
        $this->assertSame([$this->employee->id], Pipeline::employeePipelineIds($this->owner->id));
    }

    public function test_master_board_shows_its_own_and_employee_pipeline_leads_but_not_sub_pipeline_leads(): void
    {
        $this->lead($this->masterStage, 'Default lead');
        $this->lead($this->employeeStage, 'Employee lead');
        $this->lead($this->subLinkedStage, 'Sub lead');

        $response = $this->actingAs($this->owner)
            ->getJson(route('admin.pipelines.board_columns', $this->master))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('columns.0.total', 2);

        $html = $response->json('columns.0.html');
        $this->assertStringContainsString('Default lead', $html);
        $this->assertStringContainsString('Employee lead', $html);
        $this->assertStringNotContainsString('Sub lead', $html);
    }

    public function test_employee_and_sub_pipeline_boards_still_show_only_their_own_leads(): void
    {
        $this->lead($this->masterStage, 'Default lead');
        $this->lead($this->employeeStage, 'Employee lead');
        $this->lead($this->subLinkedStage, 'Sub lead');

        $employee = $this->actingAs($this->owner)->getJson(route('admin.pipelines.board_columns', $this->employee))
            ->assertOk()->assertJsonPath('total', 1);
        $this->assertStringContainsString('Employee lead', $employee->json('columns.0.html'));
        $this->assertStringNotContainsString('Default lead', $employee->json('columns.0.html'));

        $sub = $this->actingAs($this->owner)->getJson(route('admin.pipelines.board_columns', $this->sub))
            ->assertOk()->assertJsonPath('total', 1);
        $this->assertStringContainsString('Sub lead', $sub->json('columns.0.html'));
    }

    public function test_dragging_an_employee_lead_on_the_master_board_keeps_it_in_its_own_pipeline(): void
    {
        $lead = $this->lead($this->employeeStage, 'Employee lead');

        // Dropped on the master board's "Discussion" column.
        $this->actingAs($this->owner)
            ->patchJson(route('admin.leads.update_stage', $lead), ['stage_id' => $this->masterStage2->id])
            ->assertOk();

        $lead->refresh();
        $this->assertSame($this->employee->id, (int) $lead->pipeline_id, 'still in the employee pipeline');
        $this->assertSame($this->employeeStage2->id, (int) $lead->stage_id, 'in its own Discussion stage');

        // ...and it still shows in the master board's Discussion column.
        $this->actingAs($this->owner)->getJson(route('admin.pipelines.board_columns', $this->master))
            ->assertOk()->assertJsonPath('columns.1.total', 1);
    }
}
