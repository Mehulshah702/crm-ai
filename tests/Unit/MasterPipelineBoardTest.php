<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\SetuPro\Services\Perm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * A master pipeline's board shows only the leads in its own stages, not the
 * leads of the sub-pipelines whose stages are linked to it (master_stage_id).
 */
class MasterPipelineBoardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Pipeline $master;

    private Pipeline $sub;

    private PiplelineStages $masterStage;

    private PiplelineStages $subStage;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Perm::seedDefaults();
        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->owner->givePermissionTo('pipeline.view');

        $this->master = Pipeline::create(['name' => 'default', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => true]);
        $this->masterStage = PiplelineStages::create(['pipeline_id' => $this->master->id, 'name' => 'Incoming', 'position' => 0]);

        $this->sub = Pipeline::create(['name' => 'Manager pipeline', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => false]);
        $this->subStage = PiplelineStages::create(['pipeline_id' => $this->sub->id, 'master_stage_id' => $this->masterStage->id, 'name' => 'Incoming', 'position' => 0]);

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

    public function test_master_board_shows_only_its_own_leads(): void
    {
        $this->lead($this->masterStage, 'Default lead');
        $this->lead($this->subStage, 'Manager lead');

        $response = $this->actingAs($this->owner)
            ->getJson(route('admin.pipelines.board_columns', $this->master))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('columns.0.total', 1);

        $this->assertStringContainsString('Default lead', $response->json('columns.0.html'));
        $this->assertStringNotContainsString('Manager lead', $response->json('columns.0.html'));
    }

    public function test_sub_pipeline_board_still_shows_its_own_leads(): void
    {
        $this->lead($this->masterStage, 'Default lead');
        $this->lead($this->subStage, 'Manager lead');

        $response = $this->actingAs($this->owner)
            ->getJson(route('admin.pipelines.board_columns', $this->sub))
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->assertStringContainsString('Manager lead', $response->json('columns.0.html'));
        $this->assertStringNotContainsString('Default lead', $response->json('columns.0.html'));
    }
}
