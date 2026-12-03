<?php

namespace Tests\Unit;

use App\Exceptions\McpToolException;
use App\Models\Notification;
use App\Models\User;
use App\Services\Mcp\McpToolRegistry;
use App\SetuSms\SetuSms;
use App\SetuSms\SmsFailedEvent;
use App\SetuSms\SmsUnread;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * The alerts release, SetuCRM's side: a bell when an SMS failed for good (event sms.failed, addressed to the person who wrote it), the read signal from the
 * Setu-SMS app / Chats page (event sms.read), and "Send anyway?" for a customer who texted STOP (409 opted_out_confirm, confirm_opted_out) in the tab and for agents.
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SmsAlertsTest.php
 */
class SmsAlertsTest extends MessengerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->ravi->givePermissionTo('notification.view');   // the board's glow and the bell are for people who may see notifications
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function failedEvent(array $over = []): array
    {
        return $over + ['event' => 'sms.failed', 'admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'message_id' => 71, 'thread_id' => 7, 'phone' => self::PHONE,
            'name' => 'Asha Patel', 'body' => 'Your order is ready', 'error' => 'No service: the SIM has no signal.', 'source' => 'manual', 'author_user_id' => $this->asha->id,
            'failed_at' => now()->toIso8601String()];
    }

    private function announce(array $body, ?string $secret = 's3cret')
    {
        $json = json_encode($body);
        $ts = now()->timestamp;

        return $this->call('POST', '/api/setusms/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SETUSMS_TIMESTAMP' => (string) $ts,
            'HTTP_X_SETUSMS_SIGNATURE' => SetuSms::signEvent((string) $ts, $json, (string) $secret)], $json);
    }

    private function seen(User $u): int
    {
        return Notification::visibleTo($u)->where('type', 'sms_failed')->count();
    }

    // ---------------------------------------------------------------- sms.failed: the bell

    public function test_a_failed_sms_rings_the_bell_of_the_person_who_wrote_it_and_nobody_elses(): void
    {
        $this->announce($this->failedEvent())->assertStatus(202)->assertJson(['ok' => true]);

        $n = Notification::where('type', 'sms_failed')->sole();
        $this->assertSame('sms', $n->channel);
        $this->assertSame('SMS to Asha Patel failed', $n->title);
        $this->assertStringContainsString('No service: the SIM has no signal.', (string) $n->body);
        $this->assertStringContainsString('Your order is ready', (string) $n->body);
        $this->assertSame([$this->asha->id], $n->meta['notify_user_ids']);
        $this->assertStringContainsString('open_tab=sms', (string) $n->deepLinkUrl());   // the bell opens the Messenger tab

        // addressed to Asha alone: Asha sees it (though the lead is Ravi's), Ravi the lead's owner and the account owner do not
        $this->assertSame([1, 0, 0], [$this->seen($this->asha), $this->seen($this->ravi), $this->seen($this->owner)]);
        $this->assertSame(1, SmsFailedEvent::count());
    }

    public function test_when_the_ai_or_a_stage_rule_sent_it_the_leads_owner_gets_the_bell(): void
    {
        $this->announce($this->failedEvent(['source' => 'ai', 'author_user_id' => null, 'message_id' => 72]))->assertStatus(202);
        $this->announce($this->failedEvent(['source' => 'stage_rule', 'author_user_id' => null, 'message_id' => 73]))->assertStatus(202);

        $this->assertSame(2, $this->seen($this->ravi), 'Ravi owns the lead');
        $this->assertSame([0, 0], [$this->seen($this->asha), $this->seen($this->owner)]);
        $this->assertSame([$this->ravi->id], Notification::where('type', 'sms_failed')->first()->meta['notify_user_ids']);
    }

    public function test_an_author_who_left_the_company_falls_back_to_the_owner_and_no_owner_falls_back_to_everyone_who_may_see_the_lead(): void
    {
        $stranger = User::factory()->create(['name' => 'Someone else']);   // another company's user, or a deleted one
        $this->announce($this->failedEvent(['author_user_id' => $stranger->id, 'message_id' => 74]))->assertStatus(202);
        $this->assertSame([$this->ravi->id], Notification::where('type', 'sms_failed')->latest('id')->first()->meta['notify_user_ids']);

        $this->lead->update(['assigned_to' => null]);
        $this->announce($this->failedEvent(['author_user_id' => null, 'source' => 'ai', 'message_id' => 75]))->assertStatus(202);
        $n = Notification::where('type', 'sms_failed')->latest('id')->first();
        $this->assertArrayNotHasKey('notify_user_ids', $n->meta ?? []);
        $this->assertSame(1, Notification::visibleTo($this->owner)->where('id', $n->id)->count(), 'a lead nobody owns: privileged people see it');
    }

    public function test_the_same_failure_announced_twice_rings_once(): void
    {
        $this->announce($this->failedEvent())->assertStatus(202);
        $this->announce($this->failedEvent())->assertOk()->assertJson(['duplicate' => true]);
        $this->assertSame(1, Notification::where('type', 'sms_failed')->count());
        $this->assertSame(1, SmsFailedEvent::count());

        $this->announce($this->failedEvent(['message_id' => 76]))->assertStatus(202);   // the next failure is a new one
        $this->assertSame(2, Notification::where('type', 'sms_failed')->count());
    }

    public function test_a_recreated_setu_sms_database_reuses_message_numbers_without_being_mistaken_for_the_old_one(): void
    {
        // failed SMS number 71 from the first Setu-SMS database
        $this->announce($this->failedEvent(['instance' => 'aaaaaaaaaaaa']))->assertStatus(202);
        // the same number again from the SAME database: a retry, answered "seen"
        $this->announce($this->failedEvent(['instance' => 'aaaaaaaaaaaa']))->assertOk()->assertJson(['duplicate' => true]);
        // the same number from a RECREATED database (another instance): a different SMS, it must ring
        $this->announce($this->failedEvent(['instance' => 'bbbbbbbbbbbb', 'body' => 'A new one']))->assertStatus(202);
        // an older Setu-SMS that sends no instance keeps the old key ('') and does not collide with either
        $this->announce($this->failedEvent())->assertStatus(202);
        $this->announce($this->failedEvent())->assertOk()->assertJson(['duplicate' => true]);

        $this->assertSame(3, Notification::where('type', 'sms_failed')->count());
        $this->assertSame(['', 'aaaaaaaaaaaa', 'bbbbbbbbbbbb'], SmsFailedEvent::orderBy('instance')->pluck('instance')->all());
    }

    public function test_a_lead_that_is_gone_is_a_final_404_and_a_bad_call_is_refused(): void
    {
        $this->announce($this->failedEvent(['lead_id' => 999999]))->assertStatus(404)->assertJsonPath('code', 'no_lead');
        $other = User::factory()->create(['name' => 'Another company']);
        $this->announce($this->failedEvent(['admin_id' => $other->id]))->assertStatus(404);   // the lead is not that company's
        $this->announce(['event' => 'sms.failed', 'admin_id' => $this->owner->id, 'lead_id' => $this->lead->id])->assertStatus(422);   // no message_id
        $this->announce(['event' => 'sms.nonsense'] + $this->failedEvent())->assertStatus(422);
        $this->announce($this->failedEvent(), 'wrong-secret')->assertStatus(401);
        $this->assertSame(0, Notification::where('type', 'sms_failed')->count());
    }

    public function test_the_failed_bell_lights_the_card_for_its_person_and_opening_the_tab_clears_it(): void
    {
        $this->announce($this->failedEvent(['author_user_id' => $this->ravi->id, 'message_id' => 77]))->assertStatus(202);

        $this->actingAs($this->ravi);
        SmsUnread::forget();
        $this->assertTrue(SmsUnread::has($this->lead->id));
        $this->getJson("/setusms/lead/{$this->lead->id}/badge")->assertOk()->assertJsonPath('unread', 1);

        Http::fake(['sms.example.com/*' => Http::response(['lead' => ['id' => $this->lead->id], 'numbers' => [], 'messages' => [], 'statuses' => []])]);
        $this->getJson("/setusms/lead/{$this->lead->id}/messages?mark_read=1")->assertOk();
        SmsUnread::forget();
        $this->assertFalse(SmsUnread::has($this->lead->id));
        $this->getJson("/setusms/lead/{$this->lead->id}/badge")->assertOk()->assertJsonPath('unread', 0);
    }

    public function test_someone_elses_failed_bell_does_not_count_on_my_tab_badge(): void
    {
        $this->announce($this->failedEvent(['author_user_id' => $this->asha->id, 'message_id' => 78]))->assertStatus(202);   // addressed to Asha
        $this->actingAs($this->ravi)->getJson("/setusms/lead/{$this->lead->id}/badge")->assertOk()->assertJsonPath('unread', 0);
        SmsUnread::forget();
        $this->assertFalse(SmsUnread::has($this->lead->id));
    }

    // ---------------------------------------------------------------- sms.read

    public function test_reading_the_chat_elsewhere_stops_the_card_glowing_for_that_person_only(): void
    {
        $this->announce(['event' => 'sms.inbound', 'admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'message_id' => 90, 'thread_id' => 7, 'phone' => self::PHONE,
            'name' => 'Asha Patel', 'body' => 'Price?'])->assertStatus(202);

        foreach ([$this->ravi, $this->owner] as $u) {
            SmsUnread::forget();
            $this->actingAs($u);
            $this->assertTrue(SmsUnread::has($this->lead->id), $u->name.' has an unread SMS');
        }

        $this->announce(['event' => 'sms.read', 'admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'thread_id' => 7, 'user_id' => $this->ravi->id])
            ->assertOk()->assertJson(['ok' => true, 'marked' => 1]);

        SmsUnread::forget();
        $this->actingAs($this->ravi);
        $this->assertFalse(SmsUnread::has($this->lead->id));
        SmsUnread::forget();
        $this->actingAs($this->owner);
        $this->assertTrue(SmsUnread::has($this->lead->id), 'the account owner has not read it');

        // again: nothing left to mark
        $this->announce(['event' => 'sms.read', 'admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'thread_id' => 7, 'user_id' => $this->ravi->id])->assertOk()->assertJson(['marked' => 0]);
    }

    public function test_a_read_for_an_unknown_person_or_lead_changes_nothing_and_is_not_an_error(): void
    {
        $other = User::factory()->create(['name' => 'Another company']);
        $this->announce(['event' => 'sms.inbound', 'admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'message_id' => 91, 'phone' => self::PHONE, 'body' => 'Hi'])->assertStatus(202);

        foreach ([['user_id' => $other->id], ['user_id' => 999999], ['user_id' => $this->ravi->id, 'lead_id' => 999999]] as $over) {
            $this->announce($over + ['event' => 'sms.read', 'admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'thread_id' => 7])->assertOk()->assertJson(['ignored' => true]);
        }
        $this->actingAs($this->ravi);
        SmsUnread::forget();
        $this->assertTrue(SmsUnread::has($this->lead->id));
    }

    // ---------------------------------------------------------------- STOP: "Send anyway?"

    public function test_the_tab_passes_the_confirmation_only_when_the_person_gave_it(): void
    {
        Http::fake(['sms.example.com/*' => Http::response(['message' => ['id' => 9, 'status' => 'queued'], 'warning' => 'confirmed', 'duplicate' => false], 201)]);
        $url = "/setusms/lead/{$this->lead->id}/send";

        $this->actingAs($this->ravi)->postJson($url, ['text' => 'Hi', 'ref' => 'r1'])->assertCreated();
        $this->actingAs($this->ravi)->postJson($url, ['text' => 'Hi', 'ref' => 'r1', 'confirm_opted_out' => true])->assertCreated();
        $this->actingAs($this->ravi)->postJson($url, ['text' => 'Hi', 'ref' => 'r1', 'confirm_opted_out' => 'maybe'])->assertStatus(422);

        $sent = collect(Http::recorded())->map(fn ($p) => json_decode($p[0]->body(), true))->values();
        $this->assertArrayNotHasKey('confirm_opted_out', $sent[0]);
        $this->assertTrue($sent[1]['confirm_opted_out']);
        $this->assertCount(2, $sent, 'an invalid flag never reaches Setu-SMS');
    }

    public function test_the_stop_question_from_setu_sms_reaches_the_screen_with_its_code(): void
    {
        Http::fake(['sms.example.com/*' => Http::response(['message' => 'This customer texted STOP earlier. Send anyway?', 'code' => 'opted_out_confirm'], 409)]);
        $this->actingAs($this->ravi)->postJson("/setusms/lead/{$this->lead->id}/send", ['text' => 'Hi', 'ref' => 'r1'])
            ->assertStatus(409)->assertJsonPath('code', 'opted_out_confirm')->assertJsonPath('error', 'This customer texted STOP earlier. Send anyway?');
    }

    public function test_the_conversation_answer_keeps_the_opted_out_flag_of_each_number_for_the_banner(): void
    {
        $answer = ['lead' => ['id' => $this->lead->id], 'numbers' => [['phone' => self::PHONE, 'key' => '9876543210', 'opted_out' => true]], 'messages' => [], 'statuses' => [], 'can_send' => true];
        Http::fake(['sms.example.com/*' => Http::response($answer)]);
        $this->actingAs($this->ravi)->getJson("/setusms/lead/{$this->lead->id}/messages")->assertOk()->assertJsonPath('numbers.0.opted_out', true);
    }

    public function test_an_agent_is_not_allowed_to_text_a_customer_who_sent_stop_until_a_person_says_so(): void
    {
        $stop = Http::response(['message' => 'This customer texted STOP earlier. Send anyway?', 'code' => 'opted_out_confirm'], 409);
        Http::fake(['sms.example.com/*' => $stop]);
        $registry = app(McpToolRegistry::class);

        try {
            $registry->call('send_lead_sms', ['lead_id' => $this->lead->id, 'text' => 'Hello again'], $this->owner);
            $this->fail('a customer who texted STOP must not be texted by an agent on its own');
        } catch (McpToolException $e) {
            $this->assertStringContainsString('NOT sent', $e->getMessage());
            $this->assertStringContainsString('confirm_opted_out', $e->getMessage());
        }

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['sms.example.com/*' => Http::response(['message' => ['id' => 9, 'status' => 'queued', 'number' => self::PHONE], 'warning' => 'confirmed', 'duplicate' => false], 201)]);
        $r = $registry->call('send_lead_sms', ['lead_id' => $this->lead->id, 'text' => 'Hello again', 'confirm_opted_out' => true], $this->owner);
        $this->assertTrue($r['queued']);
        Http::assertSent(fn (Request $q) => (json_decode($q->body(), true)['confirm_opted_out'] ?? false) === true);

        $defs = collect($registry->definitions())->keyBy('name');
        $this->assertSame('boolean', $defs['send_lead_sms']['inputSchema']['properties']['confirm_opted_out']['type']);
    }

    public function test_the_tab_shows_the_stop_banner_and_asks_before_sending(): void
    {
        $page = $this->actingAs($this->owner)->app->make('view')->make('setusms.partials.lead-panel')->render();
        foreach (['data-stop', 'This customer texted STOP', 'opted_out_confirm', 'confirm_opted_out', "window.confirm(STOP_Q)", 'refreshStop'] as $needle) {
            $this->assertStringContainsString($needle, $page, "the tab lost: $needle");
        }
    }
}
