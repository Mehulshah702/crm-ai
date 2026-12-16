<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WebsiteEventLog;
use App\Models\WebsiteIntegration;
use App\Services\LeadAi;
use App\Services\WebsiteEventPump;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A connected website (Shri Hari Tiffin) asks SetuCRM to send one WhatsApp message through the company's
 * WhatsApp Lite number: POST /api/v1/website-events/{token}/whatsapp. SetuCRM sends it by running the
 * walite_send_message MCP tool, and answers after the send so the website's retry logic reads the truth.
 *
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test (the migrations do not run on sqlite).
 * It refuses to run on any database whose name does not contain "test", because RefreshDatabase wipes it.
 */
class WebsiteWhatsappWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '16475551234';

    private User $admin;

    private WebsiteIntegration $site;

    private WaLiteAccount $number;

    /**
     * Runs before RefreshDatabase wipes and migrates anything, on both of its paths (an in-memory
     * database and a real one), so a developer's own database can never be touched by this class.
     */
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

        config(['walite.gateway.url' => 'http://gateway.test', 'walite.gateway.key' => 'test-key']);

        $this->admin = User::factory()->create(['name' => 'Shri Hari']);
        $pipeline = Pipeline::create(['name' => 'Customers', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        $this->stage = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'Customers', 'position' => 1]);
        $this->pipeline = $pipeline;

        $this->site = WebsiteIntegration::create([
            'admin_id' => $this->admin->id,
            'created_by' => $this->admin->id,
            'name' => 'Shri Hari Tiffin',
            'webhook_token' => 'tok_test',
            'webhook_secret' => 'whsec_test',
            'pipeline_id' => $pipeline->id,
            'is_active' => true,
        ]);

        $this->number = $this->makeNumber('Kitchen phone');
    }

    private Pipeline $pipeline;

    private PiplelineStages $stage;

    // ------------------------------------------------------------------------------------ helpers

    private function makeNumber(string $name, string $status = 'connected'): WaLiteAccount
    {
        return WaLiteAccount::create([
            'admin_id' => $this->admin->id, 'name' => $name, 'phone' => '1647000'.random_int(1000, 9999),
            'status' => $status, 'is_active' => true, 'created_by' => $this->admin->id,
        ]);
    }

    private bool $gatewayIsDown = false;

    /**
     * The WhatsApp gateway accepts every message and answers with a fresh WhatsApp message id.
     * One stub for the whole test (a second Http::fake() would not replace the first), switched
     * by gatewayDown() / gatewayAccepts().
     */
    private function gatewayAccepts(): void
    {
        $this->gatewayIsDown = false;

        Http::fake(['gateway.test/*' => fn () => $this->gatewayIsDown
            ? Http::response(['error' => 'Session not ready'], 500)
            : Http::response(['id' => 'WA'.uniqid(), 'jid' => self::PHONE.'@s.whatsapp.net', 'phone' => self::PHONE, 'timestamp' => time()])]);
    }

    private function gatewayDown(): void
    {
        $this->gatewayIsDown = true;
    }

    private function body(array $over = []): array
    {
        return $over + [
            'event' => 'order.delivered',
            'event_id' => 'delivery:7:2026-12-16',
            'customer_id' => '7',
            'phone' => '+1 647 555 1234',
            'name' => 'Asha',
            'text' => 'Hi Asha, your Shri Hari tiffin was delivered today.',
        ];
    }

    private function send(array $over = [], string $secret = 'whsec_test', string $token = 'tok_test')
    {
        return $this->postJson("/api/v1/website-events/{$token}/whatsapp", $this->body($over), ['X-Webhook-Secret' => $secret]);
    }

    private function sentToGateway(): int
    {
        return Http::recorded(fn ($request) => str_contains($request->url(), '/send'))->count();
    }

    private function makeLead(bool $aiOn): Lead
    {
        $contact = Contact::create(['name' => 'Asha', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => '+'.self::PHONE, 'type' => 'Personal']);
        $lead = Lead::create([
            'contact_id' => $contact->id, 'title' => 'Asha', 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id,
            'admin_id' => $this->admin->id, 'status' => 'open', 'priority' => 'medium',
        ]);

        if (! $aiOn) {
            LeadAi::set($lead, false, $this->admin->id);
        }
        LeadAi::forget();

        return $lead;
    }

    // ------------------------------------------------------------------------------------ the door

    public function test_a_wrong_secret_or_unknown_token_is_turned_away_and_nothing_is_sent(): void
    {
        $this->gatewayAccepts();

        $this->send([], 'nope')->assertStatus(401)->assertJsonPath('error', 'bad_secret');
        $this->send([], 'whsec_test', 'tok_other')->assertStatus(404)->assertJsonPath('error', 'unknown_token');

        $this->assertSame(0, $this->sentToGateway());
        $this->assertSame(0, WebsiteEventLog::count());
    }

    public function test_a_switched_off_website_cannot_send(): void
    {
        $this->gatewayAccepts();
        $this->site->update(['is_active' => false]);

        $this->send()->assertStatus(403)->assertJsonPath('error', 'integration_disabled');

        $this->assertSame(0, $this->sentToGateway());
    }

    public function test_the_ping_lists_the_numbers_a_message_can_go_out_from(): void
    {
        $offline = $this->makeNumber('Spare phone', 'idle');

        $response = $this->getJson('/api/v1/website-events/tok_test/whatsapp', ['X-Webhook-Secret' => 'whsec_test'])
            ->assertOk()
            ->assertJsonPath('connected', true)
            ->assertJsonPath('whatsapp_lite.ready', true);

        $numbers = collect($response->json('whatsapp_lite.numbers'))->keyBy('id');
        $this->assertTrue($numbers[$this->number->id]['ready']);
        $this->assertFalse($numbers[$offline->id]['ready']);
    }

    // ------------------------------------------------------------------------------------ sending

    public function test_the_message_goes_out_through_the_whatsapp_lite_number(): void
    {
        $this->gatewayAccepts();

        $response = $this->send()->assertOk()->assertJsonPath('status', 'sent');

        $this->assertNotEmpty($response->json('message_id'));

        Http::assertSent(fn ($request) => str_contains($request->url(), "/sessions/{$this->number->session_key}/send")
            && $request['to'] === self::PHONE                       // spaces and + stripped
            && $request['text'] === 'Hi Asha, your Shri Hari tiffin was delivered today.');

        $message = WaLiteMessage::sole();
        $this->assertTrue((bool) $message->from_me);
        $this->assertSame('Hi Asha, your Shri Hari tiffin was delivered today.', $message->body);
        $this->assertSame($this->number->id, $message->account_id);

        $log = WebsiteEventLog::sole();
        $this->assertSame('processed', $log->status);
        $this->assertSame('whatsapp.send', $log->event);
        $this->assertSame('order.delivered', $log->payload['about']);
        $this->assertSame($message->id, $log->payload['_sent']['message_id']);
    }

    public function test_asking_again_for_the_same_event_does_not_send_a_second_message(): void
    {
        $this->gatewayAccepts();

        $this->send()->assertOk()->assertJsonPath('status', 'sent');
        $this->send()->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, $this->sentToGateway());
        $this->assertSame(1, WaLiteMessage::count());
        $this->assertSame(1, WebsiteEventLog::count());
    }

    public function test_a_different_day_is_a_new_message(): void
    {
        $this->gatewayAccepts();

        $this->send(['event_id' => 'delivery:7:2026-12-16'])->assertOk();
        $this->send(['event_id' => 'delivery:7:2026-12-17'])->assertOk()->assertJsonPath('status', 'sent');

        $this->assertSame(2, $this->sentToGateway());
    }

    public function test_a_customer_whose_lead_has_ai_switched_off_still_gets_their_notice(): void
    {
        $this->gatewayAccepts();
        $lead = $this->makeLead(false);

        $this->send()->assertOk()->assertJsonPath('status', 'sent');

        $this->assertSame(1, WaLiteMessage::count());
        $this->assertSame(1, LeadHistory::where('lead_id', $lead->id)->where('action', 'ai_off_person_message')->count(),
            'the timeline notes that the text was the business\'s own');
    }

    // ------------------------------------------------------------------------------------ when it cannot go yet

    public function test_an_offline_number_is_a_retry_later_and_the_same_request_succeeds_once_it_is_back(): void
    {
        $this->gatewayAccepts();
        $this->number->update(['status' => 'idle']);

        $this->send()->assertStatus(503)->assertJsonPath('error', 'try_again')->assertHeader('Retry-After');

        $this->assertSame(0, $this->sentToGateway());
        $this->assertSame('queued', WebsiteEventLog::sole()->status);

        $this->number->update(['status' => 'connected']);

        $this->send()->assertOk()->assertJsonPath('status', 'sent');

        $this->assertSame(1, $this->sentToGateway());
        $this->assertSame(1, WebsiteEventLog::count(), 'the retry reuses the same row');
        $this->assertSame('processed', WebsiteEventLog::sole()->status);
    }

    public function test_no_connected_number_at_all_is_also_a_retry_later(): void
    {
        $this->gatewayAccepts();
        $this->number->update(['status' => 'logged_out']);

        $this->send()->assertStatus(503);

        $this->assertStringContainsString('No WhatsApp Lite number is connected', WebsiteEventLog::sole()->outcome);
    }

    public function test_a_gateway_that_is_down_is_a_retry_later_and_nothing_is_recorded_as_sent(): void
    {
        $this->gatewayAccepts();
        $this->gatewayDown();

        $this->send()->assertStatus(503)->assertJsonPath('error', 'try_again');

        $this->assertSame(0, WaLiteMessage::count());
        $this->assertSame('queued', WebsiteEventLog::sole()->status);

        $this->gatewayIsDown = false;

        $this->send()->assertOk()->assertJsonPath('status', 'sent');
        $this->assertSame(1, WaLiteMessage::count());
    }

    // ------------------------------------------------------------------------------------ choosing the number

    public function test_two_connected_numbers_and_no_choice_is_reported_not_guessed(): void
    {
        $this->gatewayAccepts();
        $second = $this->makeNumber('Second phone');

        $this->send()->assertStatus(422)->assertJsonPath('error', 'not_sent');
        $this->assertSame(0, $this->sentToGateway());

        $this->send(['account_id' => $second->id])->assertOk()->assertJsonPath('status', 'sent');

        Http::assertSent(fn ($request) => str_contains($request->url(), "/sessions/{$second->session_key}/send"));
        $this->assertSame($second->id, WaLiteMessage::sole()->account_id);
    }

    public function test_a_number_that_belongs_to_another_company_is_refused(): void
    {
        $this->gatewayAccepts();

        $other = User::factory()->create(['name' => 'Someone else']);
        $theirs = WaLiteAccount::create(['admin_id' => $other->id, 'name' => 'Theirs', 'phone' => '1999', 'status' => 'connected', 'is_active' => true, 'created_by' => $other->id]);

        $this->send(['account_id' => $theirs->id])->assertStatus(422)->assertJsonPath('error', 'not_sent');

        $this->assertSame(0, $this->sentToGateway());
    }

    // ------------------------------------------------------------------------------------ bad requests

    public function test_a_request_that_can_never_work_is_refused_before_anything_is_stored(): void
    {
        $this->gatewayAccepts();

        $this->send(['text' => ''])->assertStatus(422)->assertJsonPath('error', 'invalid');
        $this->send(['phone' => '12345'])->assertStatus(422)->assertJsonPath('error', 'invalid');
        $this->send(['event_id' => ''])->assertStatus(422);
        $this->send(['text' => str_repeat('a', 4097)])->assertStatus(422);
        $this->send(['event' => 'has spaces!'])->assertStatus(422);

        $this->assertSame(0, WebsiteEventLog::count());
        $this->assertSame(0, $this->sentToGateway());
    }

    // ------------------------------------------------------------------------------------ out of date

    public function test_a_request_that_waited_too_long_is_not_sent_late(): void
    {
        $this->gatewayAccepts();

        $log = WebsiteEventLog::create([
            'website_integration_id' => $this->site->id,
            'admin_id' => $this->admin->id,
            'event' => 'whatsapp.send',
            'event_id' => 'delivery:9:2026-12-10',
            'customer_id' => '9',
            'payload' => [
                'event' => 'whatsapp.send',
                'data' => ['phone' => self::PHONE],
                'whatsapp' => ['text' => 'Your tiffin was delivered today.'],
                '_requested_at' => now()->subHours(5)->toIso8601String(),
            ],
            'payload_hash' => 'x',
            'status' => 'queued',
        ]);

        (new WebsiteEventPump)->pump($log->id);

        $log->refresh();
        $this->assertSame('ignored', $log->status);
        $this->assertStringContainsString('out of date', $log->outcome);
        $this->assertSame(0, $this->sentToGateway());
    }

    public function test_a_request_already_sent_is_never_sent_again_by_a_sweep(): void
    {
        $this->gatewayAccepts();

        $log = WebsiteEventLog::create([
            'website_integration_id' => $this->site->id,
            'admin_id' => $this->admin->id,
            'event' => 'whatsapp.send',
            'event_id' => 'delivery:9:2026-12-16',
            'customer_id' => '9',
            'payload' => [
                'event' => 'whatsapp.send',
                'data' => ['phone' => self::PHONE],
                'whatsapp' => ['text' => 'Your tiffin was delivered today.'],
                '_requested_at' => now()->toIso8601String(),
                '_sent' => ['message_id' => 99],   // it went out, then the process died before settling the row
            ],
            'payload_hash' => 'y',
            'status' => 'processing',
            'claimed_at' => now()->subMinutes(30),
        ]);

        (new WebsiteEventPump)->pumpPending();

        $this->assertSame('processed', $log->refresh()->status);
        $this->assertSame(0, $this->sentToGateway());
    }
}
