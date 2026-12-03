<?php

namespace Tests\Unit;

use App\Jobs\SmsAutoReplyJob;
use App\Models\Lead;
use App\Models\Notification;
use App\Models\User;
use App\SetuSms\SetuSms;
use App\SetuSms\SmsAiSettings;
use App\SetuSms\SmsInboundEvent;
use App\SetuSms\SmsUnread;
use Illuminate\Support\Facades\Queue;

/**
 * Setu-SMS announces a customer's text (POST /api/setusms/events, signed). SetuCRM raises the lead's notification once, and queues the AI auto-reply only when
 * the company has switched it on.
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SetuSmsEventsTest.php
 */
class SetuSmsEventsTest extends MessengerTestCase
{
    private function event(array $over = []): array
    {
        return $over + ['event' => 'sms.inbound', 'admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'message_id' => 41, 'thread_id' => 7, 'phone' => self::PHONE,
            'name' => 'Asha Patel', 'body' => 'What is the price?', 'received_at' => now()->toIso8601String(), 'device_user_id' => $this->ravi->id];
    }

    private function announce(array $body, ?string $secret = 's3cret', ?string $sig = null, ?int $ts = null)
    {
        $json = json_encode($body);
        $ts ??= now()->timestamp;
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SETUSMS_TIMESTAMP' => (string) $ts,
            'HTTP_X_SETUSMS_SIGNATURE' => $sig ?? SetuSms::signEvent((string) $ts, $json, (string) $secret)];

        return $this->call('POST', '/api/setusms/events', [], [], [], $headers, $json);
    }

    // ---------------------------------------------------------------- the notification

    public function test_a_customers_text_raises_the_leads_notification_once(): void
    {
        $this->announce($this->event())->assertStatus(202)->assertJson(['ok' => true]);

        $n = Notification::where('channel', 'sms')->where('lead_id', $this->lead->id)->sole();
        $this->assertSame('New SMS reply from Asha Patel', $n->title);
        $this->assertSame('What is the price?', $n->body);
        $this->assertSame('sms_reply', $n->type);
        $this->assertSame($this->owner->id, (int) $n->admin_id);
        $this->assertSame($this->contact->id, (int) $n->contact_id);
        $this->assertStringContainsString('open_tab=sms', (string) $n->deepLinkUrl());   // the bell opens the lead on its Messenger tab
        $this->assertSame(1, SmsInboundEvent::where('sms_message_id', 41)->count());

        // Setu-SMS retries a call it did not hear back from: nothing is raised twice
        $this->announce($this->event())->assertOk()->assertJson(['duplicate' => true]);
        $this->assertSame(1, Notification::where('channel', 'sms')->count());
        $this->assertSame(1, SmsInboundEvent::count());

        // the next text is a new event
        $this->announce($this->event(['message_id' => 42, 'body' => 'And delivery?']))->assertStatus(202);
        $this->assertSame(2, Notification::where('channel', 'sms')->count());
    }

    public function test_a_recreated_setu_sms_database_reuses_message_numbers_and_its_texts_are_still_announced(): void
    {
        $this->announce($this->event(['instance' => 'aaaaaaaaaaaa']))->assertStatus(202);
        $this->announce($this->event(['instance' => 'aaaaaaaaaaaa']))->assertOk()->assertJson(['duplicate' => true]);   // a retry from the same database

        // Setu-SMS's database was recreated: its message numbers start again, message 41 is a DIFFERENT text now
        $this->announce($this->event(['instance' => 'bbbbbbbbbbbb', 'body' => 'A brand new question']))->assertStatus(202);
        $this->assertSame(2, Notification::where('channel', 'sms')->where('lead_id', $this->lead->id)->count());
        $this->assertSame(2, SmsInboundEvent::where('sms_message_id', 41)->count());
        $this->assertSame('A brand new question', Notification::where('channel', 'sms')->latest('id')->value('body'));

        // a Setu-SMS that sends no instance (older than the separate database) keeps working with the old key
        $this->announce($this->event(['message_id' => 60]))->assertStatus(202);
        $this->announce($this->event(['message_id' => 60]))->assertOk()->assertJson(['duplicate' => true]);
    }

    public function test_the_title_falls_back_to_the_contacts_name_then_the_number(): void
    {
        $this->announce($this->event(['name' => null, 'message_id' => 50]))->assertStatus(202);
        $this->assertSame('New SMS reply from Asha Patel', Notification::where('channel', 'sms')->latest('id')->value('title'));
        $this->contact->update(['name' => '']);
        $this->announce($this->event(['name' => null, 'message_id' => 51]))->assertStatus(202);
        $this->assertSame('New SMS reply from '.self::PHONE, Notification::where('channel', 'sms')->latest('id')->value('title'));
    }

    public function test_the_unread_state_is_per_person_and_lights_the_lead_for_those_who_may_see_it(): void
    {
        $this->announce($this->event())->assertStatus(202);

        $this->actingAs($this->owner);
        $this->assertTrue(SmsUnread::has($this->lead->id));
        $this->assertSame([$this->lead->id], $this->actingAs($this->owner)->getJson('/notifications/sms-unread-leads')->assertOk()->json('lead_ids'));

        // another employee's lead is not theirs to see
        $this->actingAs($this->asha);
        SmsUnread::forget();
        $this->assertFalse(SmsUnread::has($this->lead->id));
    }

    // ---------------------------------------------------------------- who may call

    public function test_only_setu_sms_with_the_shared_secret_may_announce(): void
    {
        $this->announce($this->event(), 'wrong')->assertStatus(401)->assertJson(['code' => 'bad_signature']);
        $this->announce($this->event(), 's3cret', 'deadbeef')->assertStatus(401);
        $this->announce($this->event(), 's3cret', null, now()->subMinutes(10)->timestamp)->assertStatus(401);   // too old: a replay
        $this->postJson('/api/setusms/events', $this->event())->assertStatus(401);                           // unsigned

        // the signature SetuCRM makes TOWARDS Setu-SMS does not open this door
        $json = json_encode($this->event());
        $ts = (string) now()->timestamp;
        $this->announce($this->event(), 's3cret', SetuSms::sign($ts, $json, 's3cret'), (int) $ts)->assertStatus(401);

        $this->assertSame(0, Notification::count());
    }

    public function test_with_the_link_switched_off_the_door_is_shut(): void
    {
        config(['services.setu_sms.secret' => '']);
        $this->announce($this->event(), '')->assertStatus(503)->assertJson(['code' => 'disabled']);
    }

    public function test_a_lead_that_is_gone_or_not_of_that_company_is_refused_for_good(): void
    {
        $this->announce($this->event(['lead_id' => 999999]))->assertStatus(404)->assertJson(['code' => 'no_lead']);

        $other = User::factory()->create(['name' => 'Another company']);
        $this->announce($this->event(['admin_id' => $other->id]))->assertStatus(404);   // a lead of ANOTHER company is not found for it
        $this->lead->delete();
        $this->announce($this->event(['message_id' => 77]))->assertStatus(404);
        $this->assertSame(0, Notification::count());
    }

    public function test_a_malformed_event_is_refused(): void
    {
        $this->announce($this->event(['event' => 'sms.deleted']))->assertStatus(422);
        $bad = $this->event();
        unset($bad['message_id']);
        $this->announce($bad)->assertStatus(422);
    }

    // ---------------------------------------------------------------- the AI is only asked when the company said so

    public function test_the_ai_is_not_asked_while_auto_reply_is_off(): void
    {
        Queue::fake();
        $this->enableAi();   // configured, but the company has not switched auto-reply on (the default)
        $this->announce($this->event())->assertStatus(202);
        Queue::assertNothingPushed();
        $this->assertSame('skipped:auto_off', SmsInboundEvent::sole()->ai_outcome);
    }

    public function test_with_auto_reply_on_the_reply_is_queued_after_the_configured_wait(): void
    {
        Queue::fake();
        $this->enableAi();
        SmsAiSettings::create(['admin_id' => $this->owner->id, 'auto_reply' => true, 'auto_delay_seconds' => 90]);

        $this->announce($this->event())->assertStatus(202);
        $e = SmsInboundEvent::sole();
        $this->assertSame('pending', $e->ai_outcome);
        Queue::assertPushedOn('automation', SmsAutoReplyJob::class, fn (SmsAutoReplyJob $j) => $j->eventId === $e->id && $j->delay && $j->delay->diffInSeconds(now(), true) >= 85);
    }

    public function test_auto_reply_on_but_no_ai_on_the_server_says_so_instead_of_queueing(): void
    {
        Queue::fake();
        SmsAiSettings::create(['admin_id' => $this->owner->id, 'auto_reply' => true]);   // AI_REPLY_ENABLED is off (MessengerTestCase default)
        $this->announce($this->event())->assertStatus(202);
        Queue::assertNothingPushed();
        $this->assertSame('skipped:ai_not_configured', SmsInboundEvent::sole()->ai_outcome);
        $this->assertSame(1, Notification::where('channel', 'sms')->count(), 'the person is still told');
    }
}
