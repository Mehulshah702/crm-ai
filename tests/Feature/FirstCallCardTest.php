<?php

namespace Tests\Feature;

use App\Jobs\CreateFirstCallCard;
use App\Models\Contact;
use App\Models\DataSourcePipeline;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PipelineResponsible;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Services\FirstCallCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Owner rule 19 Dec 2026: a lead coming into a pipeline gets one "First call" manual call card for the pipeline's responsible user. */
class FirstCallCardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $pallavi;

    private PiplelineStages $database;

    private PiplelineStages $discussion;

    private PiplelineStages $dsStage;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['queue.default' => 'database']);              // as on the server (a queue worker runs the job)
        FirstCallCard::flush();
        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->pallavi = User::factory()->create(['name' => 'Pallavi', 'admin_id' => $this->owner->id]);

        $pipeline = Pipeline::create(['name' => "Pallavi's Pipeline", 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => false]);
        PipelineResponsible::create(['pipeline_id' => $pipeline->id, 'responsible_id' => $this->pallavi->id, 'assigned_by' => $this->owner->id]);
        $this->database = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'Database', 'position' => 0]);
        $this->discussion = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'Discussion', 'position' => 1]);

        $ds = DataSourcePipeline::create(['name' => 'Data Source', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);
        $mirror = Pipeline::create(['name' => 'Data Source', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'datasource_pipeline_id' => $ds->id]);
        $this->dsStage = PiplelineStages::create(['pipeline_id' => $mirror->id, 'name' => 'INDIAMART', 'position' => 0]);
    }

    private function lead(PiplelineStages $stage, string $status = 'open', ?int $assignedTo = null): Lead
    {
        $contact = Contact::create(['name' => 'Ramesh', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);

        return Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->create([
            'contact_id' => $contact->id, 'title' => 'Ramesh', 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id,
            'admin_id' => $this->owner->id, 'assigned_to' => $assignedTo ?? $this->owner->id, 'status' => $status, 'priority' => 'medium',
        ]);
    }

    private function cards(Lead $lead)
    {
        return Followup::where('lead_id', $lead->id)->where('type', 'call')->where('is_manual', true)->get();
    }

    private function pushedFor(Lead $lead): int
    {
        return Queue::pushed(CreateFirstCallCard::class, fn ($job) => $job->leadId === $lead->id)->count();
    }

    public function test_a_new_lead_in_a_pipeline_gets_one_first_call_card_for_the_responsible_user(): void
    {
        $lead = $this->lead($this->database);
        $this->assertSame(1, $this->pushedFor($lead));
        $this->assertCount(0, $this->cards($lead));           // made by the job, a couple of minutes later

        FirstCallCard::create($lead->id);
        FirstCallCard::create($lead->id);                     // the job twice: still one card

        $cards = $this->cards($lead);
        $this->assertCount(1, $cards);
        $this->assertSame('First call', $cards[0]->title);
        $this->assertSame('in_progress', $cards[0]->status);
        $this->assertSame($this->pallavi->id, (int) $cards[0]->assigned_to);
        $this->assertTrue(LeadHistory::where('lead_id', $lead->id)->where('action', FirstCallCard::ACTION)->exists());
    }

    public function test_moving_inside_the_pipelines_is_not_a_new_lead(): void
    {
        $lead = $this->lead($this->database);
        $lead->update(['stage_id' => $this->discussion->id]);
        $lead->update(['stage_id' => $this->database->id]);

        $this->assertSame(1, $this->pushedFor($lead));
    }

    public function test_a_data_source_lead_gets_its_card_when_it_comes_into_a_pipeline(): void
    {
        $lead = $this->lead($this->dsStage);
        $this->assertSame(0, $this->pushedFor($lead));
        $this->assertNull(FirstCallCard::create($lead->id));  // still in the Data Source

        $lead->update(['pipeline_id' => $this->database->pipeline_id, 'stage_id' => $this->database->id]);
        $this->assertSame(1, $this->pushedFor($lead));

        FirstCallCard::create($lead->id, true);
        $this->assertStringContainsString('from the Data Source', (string) $this->cards($lead)[0]->description);
    }

    public function test_no_card_when_a_call_was_made_or_a_call_follow_up_is_open(): void
    {
        $called = $this->lead($this->database);
        LeadHistory::create(['lead_id' => $called->id, 'user_id' => null, 'action' => 'call_answered', 'description' => 'Incoming call: Answered']);
        $this->assertNull(FirstCallCard::create($called->id));
        $this->assertCount(0, $this->cards($called));

        $booked = $this->lead($this->database);
        Followup::create(['lead_id' => $booked->id, 'stage_id' => $this->database->id, 'type' => 'call', 'followup_date' => now()->addDay(),
            'title' => 'Night call back', 'priority' => 'high', 'status' => 'pending', 'is_manual' => false, 'source' => Followup::SOURCE_NIGHT]);
        $this->assertNull(FirstCallCard::create($booked->id));
        $this->assertSame(1, Followup::where('lead_id', $booked->id)->count());
    }

    public function test_won_or_lost_leads_get_no_card(): void
    {
        $won = $this->lead($this->database, 'won');
        $this->assertSame(0, $this->pushedFor($won));
        $this->assertNull(FirstCallCard::create($won->id));
    }

    public function test_the_leads_own_user_gets_it_when_they_are_a_responsible(): void
    {
        $second = User::factory()->create(['name' => 'Second', 'admin_id' => $this->owner->id]);
        PipelineResponsible::create(['pipeline_id' => $this->database->pipeline_id, 'responsible_id' => $second->id, 'assigned_by' => $this->owner->id]);

        $lead = $this->lead($this->database, 'open', $second->id);
        FirstCallCard::create($lead->id);

        $this->assertSame($second->id, (int) $this->cards($lead)[0]->assigned_to);
    }

    public function test_switched_off(): void
    {
        config(['features.first_call_card' => false]);

        $lead = $this->lead($this->database);
        $this->assertSame(0, $this->pushedFor($lead));
        $this->assertNull(FirstCallCard::create($lead->id));
    }
}
