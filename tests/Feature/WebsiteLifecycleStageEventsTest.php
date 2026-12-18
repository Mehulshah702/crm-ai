<?php

namespace Tests\Feature;

use App\Events\LeadStageChanged;
use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WebsiteEventLog;
use App\Models\WebsiteIntegration;
use App\Support\WebsiteEventCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A recurring-service website (Shri Hari Tiffin) reports where each customer stands with one "stage.*" event per
 * stage: POST /api/v1/website-events/{token}. SetuCRM only moves the lead; what is sent is up to the stage's rules.
 *
 * What these pin down:
 *  - the events wire themselves to the stages of the same name, with no mapping step;
 *  - they move a lead in EITHER direction and never open a second lead for a customer who was delivered before;
 *  - a website that has no stage of that name just records the event;
 *  - one company's events can never reach another company's leads.
 *
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test (the migrations do not run on sqlite).
 * It refuses to run on any database whose name does not contain "test", because RefreshDatabase wipes it.
 */
class WebsiteLifecycleStageEventsTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+1 647 555 1234';

    private User $admin;

    private Pipeline $pipeline;

    private WebsiteIntegration $site;

    /** @var array<string, PiplelineStages> */
    private array $stages = [];

    protected function beforeRefreshingDatabase()
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (config('database.default') !== 'mysql' || ! str_contains($database, 'test')) {
            $this->markTestSkipped("Needs the MySQL test database (DB_CONNECTION=mysql DB_DATABASE=setucrm_test); this run uses \"{$database}\".");
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Shri Hari']);
        $this->pipeline = Pipeline::create(['name' => 'Shri Hari Tiffin', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);

        // The board as it is on the live account: the old first stage, the ordered lifecycle stages after it.
        foreach (['Customers', 'Delivered', 'Paused', 'Payment Due', 'Unsubscribed / Opted Out'] as $position => $name) {
            $this->stages[$name] = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => $name, 'position' => $position]);
        }

        $this->site = WebsiteIntegration::create([
            'admin_id' => $this->admin->id, 'created_by' => $this->admin->id,
            'name' => 'Shri Hari Tiffin', 'webhook_token' => 'tok_test', 'webhook_secret' => 'whsec_test',
            'pipeline_id' => $this->pipeline->id, 'is_active' => true,
        ]);

        $this->site->syncEventsWithCatalogue();
    }

    // ------------------------------------------------------------------------------------ helpers

    private function makeLead(string $stage = 'Customers', string $phone = self::PHONE, ?User $owner = null, ?Pipeline $pipeline = null): Lead
    {
        $owner ??= $this->admin;
        $pipeline ??= $this->pipeline;

        $contact = Contact::create(['name' => 'Asha', 'admin_id' => $owner->id, 'created_by' => $owner->id]);
        ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => $phone, 'type' => 'Personal']);

        $stageId = $pipeline->id === $this->pipeline->id
            ? $this->stages[$stage]->id
            : PiplelineStages::where('pipeline_id', $pipeline->id)->where('name', $stage)->value('id');

        return Lead::create([
            'contact_id' => $contact->id, 'title' => 'Asha', 'pipeline_id' => $pipeline->id, 'stage_id' => $stageId,
            'admin_id' => $owner->id, 'status' => 'open', 'priority' => 'medium',
        ]);
    }

    private static int $eventNumber = 0;

    private function report(string $event, string $phone = self::PHONE, array $data = []): void
    {
        $this->postJson('/api/v1/website-events/tok_test', [
            'event' => $event,
            'event_id' => 'e'.(++self::$eventNumber),
            'customer_id' => '7',
            'data' => $data + ['name' => 'Asha', 'phone' => $phone, 'reason' => 'test'],
        ], ['X-Webhook-Secret' => 'whsec_test'])->assertStatus(202);
    }

    private function stageOf(Lead $lead): string
    {
        return $lead->fresh()->stage->name;
    }

    // ------------------------------------------------------------------------------------ wiring

    public function test_every_stage_event_is_listed_and_wires_itself_to_the_stage_with_the_same_name(): void
    {
        $mapped = $this->site->events()->with('stage')->get()->keyBy('event');

        foreach (WebsiteEventCatalogue::stageKeys() as $key) {
            $this->assertTrue($mapped->has($key), "{$key} is not on the integration");
        }

        $this->assertSame('Delivered', $mapped['stage.delivered']->stage?->name);
        $this->assertSame('Paused', $mapped['stage.paused']->stage?->name);
        $this->assertSame('Payment Due', $mapped['stage.payment_due']->stage?->name);

        // A stage the board does not have yet stays unmapped: it is recorded, it moves nothing.
        $this->assertNull($mapped['stage.at_risk']->stage_id);
    }

    public function test_existing_events_keep_their_stage_and_are_not_pulled_onto_the_new_ones(): void
    {
        $this->assertNull($this->site->events()->where('event', 'customer.updated')->value('stage_id'));
        $this->assertSame($this->stages['Unsubscribed / Opted Out']->id, $this->site->events()->where('event', 'customer.unsubscribed')->value('stage_id'));
        $this->assertNull($this->site->events()->where('event', 'order.delivered')->value('stage_id'));
    }

    // ------------------------------------------------------------------------------------ moving

    public function test_a_stage_event_moves_the_lead_and_can_move_it_back(): void
    {
        $lead = $this->makeLead();

        $this->report('stage.paused');
        $this->assertSame('Paused', $this->stageOf($lead));

        // Back to an EARLIER column: allowed, because a stage event states where the customer is now.
        $this->report('stage.delivered');
        $this->assertSame('Delivered', $this->stageOf($lead));

        $this->report('stage.payment_due');
        $this->assertSame('Payment Due', $this->stageOf($lead));

        $this->report('stage.delivered');
        $this->assertSame('Delivered', $this->stageOf($lead));

        $this->assertSame(
            ['Paused', 'Delivered', 'Payment Due', 'Delivered'],
            LeadHistory::where('lead_id', $lead->id)->where('action', 'stage_changed')->orderBy('id')->get()
                ->map(fn ($h) => $h->meta['to'] ? PiplelineStages::find($h->meta['to'])->name : null)->all()
        );
    }

    public function test_a_customer_who_was_delivered_before_never_gets_a_second_lead(): void
    {
        // The worst case: the old delivered event is ALSO pointed at the Delivered stage, which makes it the
        // finish line. A one-off order that reaches it is done, and its next event would open a fresh lead.
        // A customer delivered every day must never be treated that way.
        $this->site->events()->where('event', 'order.delivered')->update(['stage_id' => $this->stages['Delivered']->id]);

        $lead = $this->makeLead();

        foreach (['stage.delivered', 'stage.payment_due', 'stage.delivered', 'stage.paused', 'stage.delivered'] as $event) {
            $this->report($event);
        }

        $this->assertSame(1, Lead::count());
        $this->assertSame('Delivered', $this->stageOf($lead));
    }

    public function test_an_event_for_someone_with_no_lead_opens_one_in_the_mapped_stage(): void
    {
        $this->report('stage.delivered', '+1 416 555 9999', ['name' => 'Ravi']);

        $lead = Lead::sole();
        $this->assertSame('Delivered', $this->stageOf($lead));
        $this->assertSame($this->pipeline->id, $lead->pipeline_id);
        $this->assertSame($this->admin->id, $lead->admin_id);
    }

    public function test_the_stage_rules_run_every_time_even_when_the_lead_is_already_there(): void
    {
        $lead = $this->makeLead('Delivered');

        Event::fake([LeadStageChanged::class]);

        $this->report('stage.delivered');
        $this->report('stage.delivered');
        $this->report('stage.payment_due');

        Event::assertDispatchedTimes(LeadStageChanged::class, 3);
        $this->assertSame('Payment Due', $this->stageOf($lead));
    }

    public function test_an_event_with_no_matching_stage_is_recorded_and_moves_nothing(): void
    {
        $lead = $this->makeLead();

        $this->report('stage.at_risk');

        $this->assertSame('Customers', $this->stageOf($lead));
        $this->assertSame('processed', WebsiteEventLog::latest('id')->first()->status);
    }

    private function movedByHand(Lead $lead, string $stage, int $daysAgo = 0): void
    {
        $lead->update(['stage_id' => $this->stages[$stage]->id]);

        $history = LeadHistory::create(['lead_id' => $lead->id, 'user_id' => $this->admin->id, 'action' => 'stage_changed', 'description' => 'by hand', 'meta' => ['to' => $this->stages[$stage]->id, 'source' => 'manual']]);
        $history->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
    }

    public function test_a_hand_move_by_staff_keeps_stage_events_away_for_seven_days(): void
    {
        // A person parked the lead in Paused. A stage event states a fact about the customer, but it must not
        // undo a deliberate placement within a minute.
        $lead = $this->makeLead();
        $this->movedByHand($lead, 'Paused', 2);

        $this->report('stage.delivered');

        $this->assertSame('Paused', $this->stageOf($lead), 'moved by hand 2 days ago: the event waits');
        $log = WebsiteEventLog::latest('id')->first();
        $this->assertSame('ignored', $log->status);
        $this->assertStringContainsString('by hand 2 days ago', $log->outcome);
        $this->assertTrue(LeadHistory::where('lead_id', $lead->id)->where('action', 'website_activity')->exists(), 'the event is still written on the timeline');
    }

    public function test_after_the_week_is_up_the_next_stage_event_moves_the_lead_again(): void
    {
        $lead = $this->makeLead();
        $this->movedByHand($lead, 'Paused', 8);

        $this->report('stage.delivered');

        $this->assertSame('Delivered', $this->stageOf($lead));
    }

    public function test_only_a_persons_move_counts_a_website_move_never_freezes_anything(): void
    {
        $lead = $this->makeLead();

        $this->report('stage.paused');      // the website's own move: user_id is null
        $this->report('stage.delivered');   // so the next stage event is not held back
        $this->report('stage.payment_due');

        $this->assertSame('Payment Due', $this->stageOf($lead));
    }

    public function test_the_freeze_ends_the_moment_a_person_is_no_longer_the_last_to_move_it(): void
    {
        // Staff move it, a week later the website moves it, and nothing is held any more.
        $lead = $this->makeLead();
        $this->movedByHand($lead, 'Paused', 9);
        $this->report('stage.delivered');
        $this->assertSame('Delivered', $this->stageOf($lead));

        $this->report('stage.payment_due');
        $this->assertSame('Payment Due', $this->stageOf($lead));
    }

    public function test_the_freeze_is_for_stage_events_only_every_other_event_behaves_as_before(): void
    {
        // The old delivered event (repeatable) still follows the customer, exactly as it did before stage events existed.
        $this->site->events()->where('event', 'order.delivered')->update(['stage_id' => $this->stages['Delivered']->id]);
        $lead = $this->makeLead();
        $this->movedByHand($lead, 'Paused', 1);

        $this->report('order.delivered');

        $this->assertSame('Delivered', $this->stageOf($lead));
    }

    // ------------------------------------------------------------------------------------ isolation

    public function test_another_companys_leads_are_never_touched_even_for_the_same_phone(): void
    {
        $other = User::factory()->create(['name' => 'Other Co']);
        $otherPipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $other->id, 'created_by' => $other->id, 'is_master' => true]);
        foreach (['New', 'Delivered', 'Paused'] as $position => $name) {
            PiplelineStages::create(['pipeline_id' => $otherPipeline->id, 'name' => $name, 'position' => $position]);
        }

        $theirs = $this->makeLead('New', self::PHONE, $other, $otherPipeline);
        $ours = $this->makeLead();

        $this->report('stage.delivered');

        $this->assertSame('Delivered', $this->stageOf($ours));
        $this->assertSame('New', $this->stageOf($theirs), "Another company's lead must not move.");
        $this->assertSame(2, Lead::count());
    }

    public function test_stage_events_do_not_change_what_the_older_events_do(): void
    {
        // The old opt-out still moves the lead to its stage, exactly as before.
        $lead = $this->makeLead('Delivered');

        $this->report('customer.unsubscribed');

        $this->assertSame('Unsubscribed / Opted Out', $this->stageOf($lead));
    }
}
