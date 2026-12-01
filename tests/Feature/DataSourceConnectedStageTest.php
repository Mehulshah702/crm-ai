<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\DataSourcePipeline;
use App\Models\DataSourceStage;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * A Data Source stage connected to a sales pipeline stage: contacts its
 * webhook brings in become leads in that stage.
 */
class DataSourceConnectedStageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pipeline $pipeline;

    private PiplelineStages $stage;

    private DataSourceStage $dsStage;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->admin = User::factory()->create(['name' => 'Owner']);
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'New', 'position' => 1]);
        $this->stage = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'Call Back', 'position' => 2]);

        $ds = DataSourcePipeline::create(['name' => 'Data Source', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        $this->dsStage = DataSourceStage::create([
            'datasource_pipeline_id' => $ds->id,
            'name' => 'Call Back Request',
            'position' => 1,
            'connection_type' => 'webhook',
            'webhook_url' => url('api/v1/webhooks/receive/sekret123'),
            'webhook_secret' => 'sekret123',
        ]);
    }

    private function hook(array $payload)
    {
        return $this->postJson('/api/v1/webhooks/receive/sekret123', $payload);
    }

    public function test_unconnected_stage_keeps_the_contact_on_the_data_source_board(): void
    {
        $this->hook(['full_name' => 'Asha', 'phone' => '9876543210'])->assertCreated();

        $contact = Contact::where('name', 'Asha')->firstOrFail();
        $this->assertSame($this->dsStage->id, (int) $contact->datasource_stage_id);
        $this->assertFalse($contact->leads()->exists());
    }

    public function test_connected_stage_makes_the_contact_a_lead_in_the_target_stage(): void
    {
        $this->dsStage->update(['target_pipeline_id' => $this->pipeline->id, 'target_stage_id' => $this->stage->id]);

        $res = $this->hook(['full_name' => 'Ravi', 'phone' => '9123456780'])->assertCreated();

        $contact = Contact::where('name', 'Ravi')->firstOrFail();
        $lead = Lead::where('contact_id', $contact->id)->firstOrFail();
        $this->assertSame($this->pipeline->id, (int) $lead->pipeline_id);
        $this->assertSame($this->stage->id, (int) $lead->stage_id);
        $this->assertSame($lead->id, $res->json('lead_id'));
    }

    public function test_a_number_already_a_lead_is_not_duplicated(): void
    {
        $this->dsStage->update(['target_pipeline_id' => $this->pipeline->id, 'target_stage_id' => $this->stage->id]);

        $this->hook(['full_name' => 'Meena', 'phone' => '9000000001'])->assertCreated();
        $this->hook(['full_name' => 'Meena again', 'phone' => '9000000001'])->assertCreated();

        $this->assertSame(1, Lead::where('admin_id', $this->admin->id)->count());
    }

    public function test_a_deleted_target_stage_is_ignored(): void
    {
        $this->dsStage->update(['target_pipeline_id' => $this->pipeline->id, 'target_stage_id' => 999999]);

        $this->hook(['full_name' => 'Kiran', 'phone' => '9000000002'])->assertCreated();

        $this->assertSame(0, Lead::where('admin_id', $this->admin->id)->count());
    }
}
