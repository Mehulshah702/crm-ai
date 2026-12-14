<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Tag;
use App\Models\User;
use App\Telecaller\Models\TelecallerSetting;
use App\Telecaller\Services\NightCall;
use App\Telecaller\Services\Receiver;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A Telecaller phone answered a call itself at night (answered_by "ai"): the Receiver files the call card, then NightCall
 * adds the "Night AI" tag, one note with what the caller said and one first-priority follow-up for the morning.
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/TelecallerNightCallTest.php
 */
class TelecallerNightCallTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ravi;

    private Pipeline $pipeline;

    /** @var array<string, PiplelineStages> */
    private array $stages = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 21:00:00'));
        config(['telecaller.api_url' => '', 'telecaller.api_token' => '']);

        $this->admin = User::factory()->create(['name' => 'Unicrop IT', 'email' => 'admin@unicropit.test']);
        $this->ravi = User::factory()->create(['name' => 'Ravi', 'admin_id' => $this->admin->id, 'phone' => '9000000001']);
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        foreach (['DATABASE', 'NEW', 'NIGHT CALLS', 'DISCUSSION'] as $i => $name) {
            $this->stages[$name] = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => $name, 'position' => $i + 1]);
        }
        TelecallerSetting::forAdmin($this->admin->id)->forceFill([
            'enabled' => true, 'pipeline_id' => $this->pipeline->id, 'new_lead_stage_id' => $this->stages['NEW']->id,
            'default_assignee_id' => $this->ravi->id,
            'stage_rules' => [
                // Nobody spoke to a night caller: "call answered" must not apply, only the night rule does.
                'call:answered' => ['stage_id' => $this->stages['DISCUSSION']->id, 'forward_only' => false],
                'night_ai' => ['stage_id' => $this->stages['NIGHT CALLS']->id, 'forward_only' => false],
            ],
        ])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------ helpers

    private function nightCall(array $over = [], ?array $message = null, array $night = []): array
    {
        $call = array_replace_recursive([
            'id' => 901, 'callyzer_id' => 'tc-901', 'source' => 'sim', 'type' => 'INCOMING', 'callyzer_type' => 'Incoming',
            'direction' => 'incoming', 'status' => 'answered', 'connected' => true,
            'customer' => ['number' => '9825012345', 'number_raw' => '+919825012345', 'country_code' => '91', 'name' => null],
            'agent' => ['id' => 5, 'name' => 'Ravi', 'phone' => '9000000001'],
            'started_at' => '2026-12-09T20:15:00+05:30', 'ended_at' => '2026-12-09T20:16:10+05:30', 'date' => '2026-12-09', 'time' => '20:15:00',
            'duration_sec' => 70, 'duration_text' => '01:10', 'outcome' => null, 'notes' => null, 'recording' => null, 'summary' => null,
            'answered_by' => 'ai',
            'night_ai' => $night + ['outcome' => 'complete', 'outcome_label' => 'Greeting played, call ended normally', 'has_recording' => true, 'message' => $message],
            'updated_at' => '2026-12-09T20:17:00+05:30',
        ], $over);

        return $call;
    }

    private function send(array $call, string $event = 'call.created'): array
    {
        return (new Receiver([
            'event' => $event, 'company' => ['name' => 'Unicrop', 'setucrm_admin_email' => $this->admin->email], 'data' => ['call' => $call],
        ]))->handle();
    }

    private function said(array $over = []): array
    {
        return $over + [
            'message_captured' => true, 'caller_name' => 'Ramesh Patel', 'need' => 'Wants a bio fertiliser for cotton', 'town' => 'Rajkot',
            'product' => 'Bio fertiliser', 'quantity' => '200 litres', 'best_time' => 'morning', 'urgency' => 'high', 'caller_phone' => null,
            'language' => 'Hinglish', 'summary' => 'Ramesh Patel from Rajkot wants a bio fertiliser for cotton.',
        ];
    }

    private function lead(): Lead
    {
        return Lead::where('admin_id', $this->admin->id)->firstOrFail();
    }

    // ------------------------------------------------------------------------------------ filing

    public function test_a_night_call_makes_the_lead_with_the_tag_a_note_and_a_first_priority_morning_follow_up(): void
    {
        $r = $this->send($this->nightCall());

        $this->assertSame('processed', $r['status']);
        $lead = $this->lead();
        $this->assertSame(['Night AI'], $lead->tags()->pluck('name')->all());

        $note = Notes::where('lead_id', $lead->id)->firstOrFail();
        $this->assertStringContainsString('Night AI call', $note->note);
        $this->assertStringContainsString('being read', $note->note);

        $f = Followup::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame(Followup::SOURCE_NIGHT, $f->source);
        $this->assertSame('call', $f->type);
        $this->assertSame('urgent_high', $f->priority);
        $this->assertSame('2026-12-10 09:00:00', $f->followup_date->format('Y-m-d H:i:s'), 'a call at 8:15 pm is called back at 9 the next morning');
        $this->assertSame('pending', $f->status);
        $this->assertSame($this->ravi->id, (int) $f->assigned_to);
    }

    public function test_the_card_says_the_ai_answered_and_nobody_is_credited_with_the_call(): void
    {
        $this->send($this->nightCall());

        $card = LeadHistory::where('lead_id', $this->lead()->id)->where('action', 'call_answered')->firstOrFail();
        $this->assertStringContainsString('Answered by the Night AI greeting (Duration: 01:10)', $card->description);
        $this->assertNull($card->user_id);
        $this->assertSame('ai', $card->meta['answered_by']);
    }

    public function test_what_the_caller_said_arrives_later_and_updates_the_same_note_and_follow_up(): void
    {
        $this->send($this->nightCall());
        $first = Followup::firstOrFail();

        $r = $this->send($this->nightCall(message: $this->said()), 'call.updated');

        $this->assertSame('processed', $r['status']);
        $this->assertSame(1, Notes::count());
        $this->assertSame(1, Followup::count());
        $this->assertSame($first->id, Followup::firstOrFail()->id);
        $this->assertSame(1, LeadHistory::where('action', 'call_answered')->count());

        $note = Notes::firstOrFail()->note;
        foreach (['Name: Ramesh Patel', 'Town: Rajkot', 'Needs: Wants a bio fertiliser for cotton', 'Quantity: 200 litres', 'Best time to call: morning', 'Urgent'] as $part) {
            $this->assertStringContainsString($part, $note);
        }
        $this->assertStringNotContainsString('being read', $note);
        $this->assertSame('Call back Ramesh Patel (night call)', Followup::firstOrFail()->title);
        $this->assertStringContainsString('URGENT', Followup::firstOrFail()->description);
        // The note in the lead's history is the same text.
        $this->assertSame($note, LeadHistory::where('action', 'note_added')->firstOrFail()->description);
    }

    public function test_a_lead_that_is_only_a_number_gets_the_callers_name_and_town(): void
    {
        $this->send($this->nightCall());
        $this->assertSame('+91 9825012345', $this->lead()->title);

        $this->send($this->nightCall(message: $this->said()), 'call.updated');

        $lead = $this->lead()->fresh();
        $this->assertSame('Ramesh Patel', $lead->title);
        $this->assertSame('Ramesh Patel', $lead->contact->name);
        $this->assertSame('Rajkot', $lead->contact->city);
    }

    public function test_a_name_somebody_chose_is_never_replaced(): void
    {
        $this->send($this->nightCall());
        $lead = $this->lead();
        $lead->contact->update(['name' => 'Ramesh Bhai (dealer)', 'city' => 'Morbi']);
        $lead->update(['title' => 'Ramesh Bhai (dealer)']);

        $this->send($this->nightCall(message: $this->said()), 'call.updated');

        $lead = $this->lead()->fresh();
        $this->assertSame('Ramesh Bhai (dealer)', $lead->title);
        $this->assertSame('Ramesh Bhai (dealer)', $lead->contact->name);
        $this->assertSame('Morbi', $lead->contact->city);
    }

    public function test_a_call_with_no_message_says_so_and_still_books_the_call_back(): void
    {
        $this->send($this->nightCall(message: ['message_captured' => false]));

        $this->assertStringContainsString('did not leave a message', Notes::firstOrFail()->note);
        $f = Followup::firstOrFail();
        $this->assertStringContainsString('left no message', $f->description);
        $this->assertSame('Call back 9825012345 (night call)', $f->title);
    }

    public function test_a_call_with_no_recording_still_makes_the_lead_and_the_call_back(): void
    {
        $this->send($this->nightCall(night: ['has_recording' => false]));

        $this->assertStringContainsString('No recording of the call was found', Notes::firstOrFail()->note);
        $this->assertSame(1, Followup::count());
        $this->assertNotNull($this->lead());
    }

    public function test_a_call_after_midnight_is_called_back_the_same_morning(): void
    {
        $this->send($this->nightCall(['started_at' => '2026-12-10T03:10:00+05:30', 'date' => '2026-12-10', 'time' => '03:10:00']));

        $this->assertSame('2026-12-10 09:00:00', Followup::firstOrFail()->followup_date->format('Y-m-d H:i:s'));
    }

    public function test_the_company_can_choose_the_morning_time(): void
    {
        $this->send($this->nightCall(night: ['followup_time' => '08:30']));

        $this->assertSame('2026-12-10 08:30:00', Followup::firstOrFail()->followup_date->format('Y-m-d H:i:s'));
    }

    public function test_the_same_person_calling_twice_in_a_night_gets_one_follow_up(): void
    {
        $this->send($this->nightCall());
        $this->send($this->nightCall(['id' => 902, 'callyzer_id' => 'tc-902', 'started_at' => '2026-12-09T22:40:00+05:30', 'time' => '22:40:00'], $this->said()));

        $this->assertSame(1, Followup::count());
        $this->assertSame(1, Lead::count());
        $this->assertSame(2, Notes::count(), 'each call keeps its own note');
        $this->assertStringContainsString('Ramesh Patel', Followup::firstOrFail()->title);
    }

    public function test_a_follow_up_somebody_finished_is_never_reopened(): void
    {
        $this->send($this->nightCall());
        Followup::firstOrFail()->update(['status' => 'completed']);

        $this->send($this->nightCall(message: $this->said()), 'call.updated');

        $f = Followup::firstOrFail();
        $this->assertSame('completed', $f->status);
        $this->assertSame(1, Followup::count());
        $this->assertSame('Call back 9825012345 (night call)', $f->title);
    }

    public function test_the_same_event_sent_twice_changes_nothing(): void
    {
        $call = $this->nightCall(message: $this->said());
        $this->send($call);
        $counts = [Notes::count(), Followup::count(), LeadHistory::count(), Tag::count(), Lead::count()];

        $this->send($call, 'call.updated');

        $this->assertSame($counts, [Notes::count(), Followup::count(), LeadHistory::count(), Tag::count(), Lead::count()]);
    }

    public function test_the_night_stage_rule_applies_and_the_answered_rule_does_not(): void
    {
        $this->send($this->nightCall());

        $this->assertSame($this->stages['NIGHT CALLS']->id, (int) $this->lead()->stage_id);
    }

    public function test_an_ordinary_call_is_untouched(): void
    {
        $this->send($this->nightCall(['answered_by' => null, 'night_ai' => null]));

        $lead = $this->lead();
        $this->assertSame(0, $lead->tags()->count());
        $this->assertSame(0, Notes::count());
        $this->assertSame(0, Followup::count());
        $this->assertSame($this->stages['DISCUSSION']->id, (int) $lead->stage_id, 'an ordinary answered call still follows the answered rule');
        $this->assertSame(1, Contact::count());
        $card = LeadHistory::where('action', 'call_answered')->firstOrFail();
        $this->assertStringContainsString('Incoming call: Answered (Duration: 01:10)', $card->description);
    }

    // ------------------------------------------------------------------------------------ wording

    public function test_the_morning_time_is_the_next_one_after_the_call(): void
    {
        $at = fn (string $when, string $time = '09:00') => NightCall::dueAt(Carbon::parse($when), $time)->format('Y-m-d H:i');

        $this->assertSame('2026-12-10 09:00', $at('2026-12-09 20:15'));
        $this->assertSame('2026-12-10 09:00', $at('2026-12-10 03:10'));
        $this->assertSame('2026-12-11 09:00', $at('2026-12-10 09:00'), 'at exactly 9 the next 9 is tomorrow');
        $this->assertSame('2026-12-10 07:30', $at('2026-12-10 03:10', '07:30'));
        $this->assertSame('2026-12-10 09:00', $at('2026-12-10 03:10', 'garbage'), 'a bad time falls back to 9');
    }
}
