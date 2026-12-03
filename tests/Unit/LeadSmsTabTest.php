<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\SetuPro\Services\Perm;
use App\SetuSms\SetuSms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * The SMS tab of a lead (pipelines → lead): SetuCRM checks who may open the lead and holds which permission, then asks Setu-SMS (signed).
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/LeadSmsTabTest.php
 */
class LeadSmsTabTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $ravi;   // the lead's employee
    private User $asha;   // another employee
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Perm::seedDefaults();
        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->ravi = User::factory()->create(['name' => 'Ravi', 'admin_id' => $this->owner->id]);
        $this->asha = User::factory()->create(['name' => 'Asha', 'admin_id' => $this->owner->id]);
        foreach ([$this->ravi, $this->asha] as $u) {
            $u->givePermissionTo(['sms_chat.view', 'sms_chat.send']);
        }
        $pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => true]);
        $stage = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'New', 'position' => 1]);
        $contact = Contact::create(['name' => 'Asha Patel', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);
        ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => '+919876543210', 'type' => 'Personal']);
        $this->lead = Lead::create(['contact_id' => $contact->id, 'title' => 'Seed order', 'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'admin_id' => $this->owner->id,
            'assigned_to' => $this->ravi->id, 'status' => 'open', 'priority' => 'medium']);
        config(['services.setu_sms.url' => 'https://sms.example.com/', 'services.setu_sms.secret' => 's3cret', 'services.setu_sms.nudge' => false]);   // this test counts the requests made to Setu-SMS
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function url(string $what = 'messages', ?Lead $lead = null): string
    {
        return "/setusms/lead/".($lead ?? $this->lead)->id."/$what";
    }

    private const CONVERSATION = ['lead' => ['id' => 1, 'title' => 'Seed order'], 'numbers' => [['phone' => '+919876543210', 'key' => '9876543210', 'type' => 'Personal']],
        'default_phone' => '+919876543210', 'can_send' => true, 'send_note' => null, 'via_note' => "SMS goes out from Ravi's phone · online",
        'messages' => [['id' => 5, 'direction' => 'in', 'body' => 'Hello', 'status' => 'received', 'from_me' => false, 'time' => '2026-11-30T10:00:00+05:30', 'sender' => 'Asha Patel', 'number' => '+919876543210']],
        'statuses' => []];

    public function test_the_conversation_is_asked_from_setu_sms_signed_and_passed_on(): void
    {
        Http::fake(['sms.example.com/*' => Http::response(self::CONVERSATION)]);

        $r = $this->actingAs($this->owner)->getJson($this->url().'?after_id=4&mark_read=1')->assertOk();
        $this->assertSame(self::CONVERSATION, $r->json());

        Http::assertSent(function (Request $q) {
            $ts = $q->header('X-SetuCRM-Timestamp')[0] ?? '';
            $body = json_decode($q->body(), true);

            return $q->url() === 'https://sms.example.com/api/crm/v1/lead/messages' && $q->method() === 'POST'
                && ($q->header('X-SetuCRM-Signature')[0] ?? '') === SetuSms::sign($ts, $q->body(), 's3cret')
                && $body === ['admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'user_id' => $this->owner->id, 'after_id' => 4, 'mark_read' => true];
        });
    }

    public function test_a_plain_read_sends_only_who_what_and_where(): void
    {
        Http::fake(['*' => Http::response(self::CONVERSATION)]);
        $this->actingAs($this->owner)->getJson($this->url())->assertOk();
        Http::assertSent(fn (Request $q) => json_decode($q->body(), true) === ['admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'user_id' => $this->owner->id]);
    }

    public function test_sending_passes_the_text_the_click_and_the_number(): void
    {
        $answer = ['message' => ['id' => 9, 'body' => 'Thanks', 'status' => 'queued', 'from_me' => true], 'warning' => null, 'duplicate' => false];
        Http::fake(['sms.example.com/*' => Http::response($answer, 201)]);

        $r = $this->actingAs($this->ravi)->postJson($this->url('send'), ['text' => '  Thanks  ', 'ref' => 'lead1-abc', 'phone' => '+919876543210'])->assertCreated();
        $this->assertSame($answer, $r->json());
        Http::assertSent(function (Request $q) {
            $ts = $q->header('X-SetuCRM-Timestamp')[0] ?? '';

            return $q->url() === 'https://sms.example.com/api/crm/v1/lead/send' && ($q->header('X-SetuCRM-Signature')[0] ?? '') === SetuSms::sign($ts, $q->body(), 's3cret')
                && json_decode($q->body(), true) === ['admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'user_id' => $this->ravi->id, 'text' => 'Thanks', 'ref' => 'lead1-abc', 'phone' => '+919876543210'];
        });
    }

    public function test_the_same_click_twice_is_answered_ok_not_created_again(): void
    {
        Http::fake(['*' => Http::response(['message' => ['id' => 9], 'warning' => null, 'duplicate' => true], 200)]);
        $this->actingAs($this->owner)->postJson($this->url('send'), ['text' => 'Hi', 'ref' => 'r1'])->assertOk()->assertJsonPath('duplicate', true);
    }

    public function test_an_empty_text_or_a_missing_ref_never_reaches_setu_sms(): void
    {
        Http::fake();
        $this->actingAs($this->owner)->postJson($this->url('send'), ['text' => '   ', 'ref' => 'r1'])->assertStatus(422);
        $this->actingAs($this->owner)->postJson($this->url('send'), ['text' => 'Hi'])->assertStatus(422);
        $this->actingAs($this->owner)->postJson($this->url('send'), ['text' => str_repeat('x', 1601), 'ref' => 'r1'])->assertStatus(422);
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- who may

    public function test_only_people_who_may_open_the_lead_get_through_and_nothing_is_asked_for_the_others(): void
    {
        Http::fake(['*' => Http::response(self::CONVERSATION)]);
        $this->actingAs($this->ravi)->getJson($this->url())->assertOk();   // assigned to Ravi
        Http::assertSentCount(1);

        $this->actingAs($this->asha)->getJson($this->url())->assertNotFound();                        // another employee's lead
        $this->actingAs($this->asha)->postJson($this->url('send'), ['text' => 'Hi', 'ref' => 'x'])->assertNotFound();
        $this->actingAs($this->owner)->getJson('/setusms/lead/999999/messages')->assertNotFound();
        Http::assertSentCount(1);

        $other = User::factory()->create(['name' => 'Other company']);   // another company's owner
        $this->actingAs($other)->getJson($this->url())->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_the_role_permissions_are_enforced_before_anything_is_asked(): void
    {
        Http::fake(['*' => Http::response(self::CONVERSATION)]);
        $nobody = User::factory()->create(['name' => 'No SMS role', 'admin_id' => $this->owner->id]);
        $nobody->givePermissionTo([]);
        $this->lead->update(['assigned_to' => $nobody->id]);
        $this->actingAs($nobody)->getJson($this->url())->assertForbidden();
        $this->actingAs($nobody)->postJson($this->url('send'), ['text' => 'Hi', 'ref' => 'x'])->assertForbidden();

        $viewOnly = User::factory()->create(['name' => 'View only', 'admin_id' => $this->owner->id]);
        $viewOnly->givePermissionTo('sms_chat.view');
        $this->lead->update(['assigned_to' => $viewOnly->id]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($viewOnly)->getJson($this->url())->assertOk();
        $this->actingAs($viewOnly)->postJson($this->url('send'), ['text' => 'Hi', 'ref' => 'x'])->assertForbidden();
        Http::assertSentCount(1);   // only the permitted read
    }

    // ---------------------------------------------------------------- when Setu-SMS says no, or is not there

    public function test_a_refusal_from_setu_sms_reaches_the_screen_with_its_reason(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Sign in to the SMS app on your phone first: SMS goes out from your own SIM.', 'code' => 'no_phone'], 422)]);
        $r = $this->actingAs($this->ravi)->postJson($this->url('send'), ['text' => 'Hi', 'ref' => 'x'])->assertStatus(422);
        $this->assertSame('Sign in to the SMS app on your phone first: SMS goes out from your own SIM.', $r->json('error'));
        $this->assertSame('no_phone', $r->json('code'));
    }

    public function test_setu_sms_being_down_is_a_clear_message_not_an_error_page(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException('connection refused')]);
        $r = $this->actingAs($this->owner)->getJson($this->url())->assertStatus(502);
        $this->assertSame('Setu-SMS could not be reached. Check that its website is running.', $r->json('error'));

        Http::fake(['*' => Http::response('<html>boom</html>', 500)]);
        $this->actingAs($this->owner)->postJson($this->url('send'), ['text' => 'Hi', 'ref' => 'x'])->assertStatus(502);
    }

    public function test_with_the_link_switched_off_the_tab_says_so_and_calls_nothing(): void
    {
        Http::fake();
        config(['services.setu_sms.url' => '', 'services.setu_sms.secret' => '']);
        $r = $this->actingAs($this->owner)->getJson($this->url())->assertStatus(503);
        $this->assertSame('disabled', $r->json('code'));
        Http::assertNothingSent();
    }

    public function test_the_tab_script_is_on_the_page_only_when_the_link_is_on_and_the_role_allows_it(): void
    {
        $render = fn (User $u) => $this->actingAs($u)->app->make('view')->make('setusms.partials.lead-panel')->render();

        $on = $render($this->owner);
        $this->assertStringContainsString('window.SetuSmsLead', $on);
        $this->assertStringContainsString("tab.style.display = ''", $on);   // reveals the hidden tab
        $this->assertStringContainsString('setusms\/lead\/__ID__\/messages', $on);   // @json writes the slashes escaped
        $this->assertStringContainsString('setusms\/lead\/__ID__\/send', $on);

        $nobody = User::factory()->create(['name' => 'No SMS role', 'admin_id' => $this->owner->id]);
        $this->assertSame('', trim($render($nobody)));   // without "Setu-SMS: open" nothing is on the page, so the tab stays hidden

        config(['services.setu_sms.url' => '', 'services.setu_sms.secret' => '']);
        $this->assertSame('', trim($render($this->owner)));   // link off
    }

    public function test_the_pipeline_page_still_includes_the_script_and_the_drawer_still_has_the_tab_and_its_hooks(): void
    {
        $page = file_get_contents(resource_path('views/admin/pipeline/index.blade.php'));
        $this->assertStringContainsString("@include('setusms.partials.lead-panel')", $page);

        $drawer = file_get_contents(resource_path('views/admin/pipeline/partials/lead_panel.blade.php'));
        foreach (['id="tabSms"', "switchRightTab('sms')", 'id="leadSmsView"', "sms:      { tab: 'tabSms',      view: 'leadSmsView' }",
            'SetuSmsLead.unmount()', 'SetuSmsLead.mount(document.getElementById(\'leadSmsView\')'] as $needle) {
            $this->assertStringContainsString($needle, $drawer, "the lead drawer lost: $needle");
        }
    }
}
