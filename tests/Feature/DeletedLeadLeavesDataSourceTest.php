<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\DataSourcePipeline;
use App\Models\DataSourceStage;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Services\DataSourceLeads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * A deleted lead stays deleted: its contact does not fall back onto the
 * Data Source board (where it was opened / converted again as a new lead).
 */
class DeletedLeadLeavesDataSourceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private PiplelineStages $stage;

    private DataSourceStage $dsStage;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->admin = User::factory()->create(['name' => 'Owner']);
        $pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        $this->stage = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'Database', 'position' => 1]);

        $ds = DataSourcePipeline::create(['name' => 'Data Source', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        $this->dsStage = DataSourceStage::create([
            'datasource_pipeline_id' => $ds->id,
            'name' => 'INDIAMART',
            'position' => 1,
            'connection_type' => 'webhook',
            'webhook_url' => url('api/v1/webhooks/receive/sekret123'),
            'webhook_secret' => 'sekret123',
        ]);
    }

    private function contact(string $name, string $phone): Contact
    {
        $contact = Contact::create(['name' => $name, 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'datasource_stage_id' => $this->dsStage->id]);
        $contact->phones()->create(['phone' => $phone, 'type' => 'Other']);

        return $contact;
    }

    private function lead(Contact $contact): Lead
    {
        return Lead::create([
            'contact_id' => $contact->id,
            'title' => $contact->name,
            'assigned_to' => $this->admin->id,
            'pipeline_id' => $this->stage->pipeline_id,
            'stage_id' => $this->stage->id,
            'status' => 'open',
            'admin_id' => $this->admin->id,
        ]);
    }

    private function onBoard(Contact $contact): bool
    {
        return Contact::whereKey($contact->id)
            ->whereIn('datasource_stage_id', [$this->dsStage->id])
            ->whereDoesntHave('leads')
            ->exists();
    }

    public function test_deleting_the_only_lead_takes_the_contact_off_the_data_source_board(): void
    {
        $contact = $this->contact('Tripal', '9119393483');
        $lead = $this->lead($contact);
        $this->assertFalse($this->onBoard($contact));

        $lead->delete();

        $this->assertNull($contact->fresh()->datasource_stage_id);
        $this->assertFalse($this->onBoard($contact));
        $this->assertTrue(LeadHistory::where('lead_id', $lead->id)->where('action', 'datasource_removed')->exists());
    }

    public function test_the_deleted_contact_cannot_be_opened_as_a_new_data_source_lead(): void
    {
        $contact = $this->contact('Tripal', '9119393483');
        $this->lead($contact)->delete();

        $this->expectException(HttpException::class);
        DataSourceLeads::leadFor($contact->fresh(), $this->admin->id);
    }

    public function test_a_contact_with_another_lead_left_is_not_touched(): void
    {
        $contact = $this->contact('Asha', '9876543210');
        $first = $this->lead($contact);
        // a second lead of the same person (bypassing the duplicate guard)
        $second = $first->replicate();
        $second->saveQuietly();

        $first->delete();

        $this->assertSame($this->dsStage->id, (int) $contact->fresh()->datasource_stage_id);
    }

    public function test_a_new_enquiry_after_deletion_still_comes_in(): void
    {
        $contact = $this->contact('Ravi', '9123456780');
        $this->lead($contact)->delete();

        $this->postJson('/api/v1/webhooks/receive/sekret123', ['full_name' => 'Ravi', 'phone' => '9123456780'])->assertSuccessful();

        $this->assertTrue(
            Contact::where('admin_id', $this->admin->id)
                ->where('datasource_stage_id', $this->dsStage->id)
                ->whereDoesntHave('leads')
                ->exists()
        );
    }
}
