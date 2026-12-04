<?php

namespace Tests\Unit;

use App\Models\Notification;
use App\Models\NotificationRead;
use App\Models\SmsTemplate;
use App\Models\User;
use App\Services\NotificationService;
use App\SetuSms\SetuSms;
use App\SetuSms\SetuSmsTemplate;
use App\SetuSms\SmsAiDraft;
use App\SetuSms\SmsAiSettings;
use App\SetuSms\SmsUnread;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The Messenger tab beyond reading and sending: SMS templates filled in for the lead, the AI draft, the unread badge, the AI settings screen.
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/LeadMessengerTest.php
 */
class LeadMessengerTest extends MessengerTestCase
{
    private function url(string $what, ?int $leadId = null): string
    {
        return '/setusms/lead/'.($leadId ?? $this->lead->id).'/'.$what;
    }

    private function fakeSetuSms(array $conversation = null): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['sms.example.com/api/crm/v1/lead/conversation' => Http::response($conversation ?? $this->conversation()), 'sms.example.com/*' => Http::response(['messages' => [], 'numbers' => [], 'statuses' => []])]);
    }

    private function raiseSms(string $body = 'Price?'): Notification
    {
        return NotificationService::raise(['admin_id' => $this->owner->id, 'channel' => 'sms', 'type' => 'sms_reply', 'lead_id' => $this->lead->id, 'contact_id' => $this->contact->id,
            'title' => 'New SMS reply from Asha Patel', 'body' => $body]);
    }

    // ---------------------------------------------------------------- templates

    public function test_the_picker_gets_the_templates_already_filled_in_for_this_lead_and_the_number_being_texted(): void
    {
        $this->template('Hello', 'Hi ##contact_name##, call us on ##contact_phone##.');
        $this->msg91Template('Gateway due', 'Rs ##lead_value## due');   // MSG91's own table: never offered here
        $this->template('Blank for this lead', '##lead_value##');   // comes out empty here: not offered
        $this->template('Someone else\'s', 'Not yours', null, User::factory()->create(['name' => 'Other co'])->id);

        $r = $this->actingAs($this->ravi)->getJson($this->url('templates').'?phone='.urlencode('+919000000001'))->assertOk();
        $this->assertSame(['Hello'], array_column($r->json('templates'), 'name'));
        $this->assertSame('Hi Asha Patel, call us on +919000000001.', $r->json('templates.0.text'));

        $this->actingAs($this->ravi)->getJson($this->url('templates'))->assertOk()->assertJsonPath('templates.0.text', 'Hi Asha Patel, call us on '.self::PHONE.'.');
    }

    public function test_the_picker_is_only_for_people_who_may_open_the_lead(): void
    {
        $this->template('Hello', 'Hi');
        $this->actingAs($this->asha)->getJson($this->url('templates'))->assertNotFound();   // another employee's lead
        $nobody = User::factory()->create(['admin_id' => $this->owner->id]);
        $this->actingAs($nobody)->getJson($this->url('templates'))->assertForbidden();      // no "Setu-SMS: open"
    }

    public function test_sending_a_template_tells_setu_sms_which_one_but_never_a_foreign_one(): void
    {
        Http::fake(['sms.example.com/*' => Http::response(['message' => ['id' => 9], 'warning' => null, 'duplicate' => false], 201)]);
        $mine = $this->template('Hello', 'Hi');
        $foreign = $this->template('Foreign', 'Hi', null, User::factory()->create(['name' => 'Other co'])->id);

        $this->actingAs($this->ravi)->postJson($this->url('send'), ['text' => 'Hi', 'ref' => 'a1', 'template_id' => $mine->id])->assertCreated();
        $this->actingAs($this->ravi)->postJson($this->url('send'), ['text' => 'Hi', 'ref' => 'a2', 'template_id' => $foreign->id])->assertCreated();
        $this->actingAs($this->ravi)->postJson($this->url('send'), ['text' => 'Hi', 'ref' => 'a3'])->assertCreated();

        $bodies = Http::recorded()->map(fn ($p) => json_decode($p[0]->body(), true))->values()->all();
        $this->assertSame($mine->id, $bodies[0]['template_id']);
        $this->assertArrayNotHasKey('template_id', $bodies[1], 'another company\'s template id is dropped');
        $this->assertArrayNotHasKey('template_id', $bodies[2]);
    }

    // ---------------------------------------------------------------- unread

    public function test_the_badge_counts_this_persons_unread_sms_and_opening_the_conversation_reads_them_for_that_person_only(): void
    {
        $this->fakeSetuSms();
        $this->raiseSms('one');
        $this->raiseSms('two');

        $this->actingAs($this->ravi)->getJson($this->url('badge'))->assertOk()->assertJson(['unread' => 2]);
        $this->actingAs($this->owner)->getJson($this->url('badge'))->assertOk()->assertJson(['unread' => 2]);

        // a plain read (no mark_read) does not clear
        $this->actingAs($this->ravi)->getJson($this->url('messages'))->assertOk();
        $this->actingAs($this->ravi)->getJson($this->url('badge'))->assertJson(['unread' => 2]);

        // opening the tab does, for Ravi
        $this->actingAs($this->ravi)->getJson($this->url('messages').'?mark_read=1')->assertOk();
        $this->actingAs($this->ravi)->getJson($this->url('badge'))->assertJson(['unread' => 0]);
        $this->assertSame(2, NotificationRead::where('user_id', $this->ravi->id)->count());
        $this->actingAs($this->owner)->getJson($this->url('badge'))->assertJson(['unread' => 2]);   // the owner has not looked yet

        // a new reply after that is unread again
        $this->raiseSms('three');
        $this->actingAs($this->ravi)->getJson($this->url('badge'))->assertJson(['unread' => 1]);
        // reading twice is harmless
        $this->actingAs($this->ravi)->getJson($this->url('messages').'?mark_read=1')->assertOk();
        $this->actingAs($this->ravi)->getJson($this->url('messages').'?mark_read=1')->assertOk();
        $this->assertSame(3, NotificationRead::where('user_id', $this->ravi->id)->count());
    }

    public function test_if_setu_sms_could_not_be_read_the_replies_stay_unread(): void
    {
        Http::fake(['sms.example.com/*' => Http::response(['message' => 'down'], 503)]);
        $this->raiseSms();
        $this->actingAs($this->ravi)->getJson($this->url('messages').'?mark_read=1')->assertStatus(502);
        $this->actingAs($this->ravi)->getJson($this->url('badge'))->assertJson(['unread' => 1]);
    }

    public function test_the_board_lights_the_lead_until_its_messenger_is_opened(): void
    {
        $this->fakeSetuSms();
        $this->raiseSms();
        SmsUnread::forget();
        $this->actingAs($this->owner);
        $this->assertTrue(SmsUnread::has($this->lead->id));
        $this->assertSame([$this->lead->id], $this->getJson('/notifications/sms-unread-leads')->assertOk()->json('lead_ids'));

        $this->getJson($this->url('messages').'?mark_read=1')->assertOk();
        SmsUnread::forget();
        $this->assertFalse(SmsUnread::has($this->lead->id));
        $this->assertSame([], $this->getJson('/notifications/sms-unread-leads')->json('lead_ids'));
    }

    public function test_the_badge_is_not_for_other_peoples_leads(): void
    {
        $this->raiseSms();
        $this->actingAs($this->asha)->getJson($this->url('badge'))->assertNotFound();
    }

    // ---------------------------------------------------------------- AI availability + draft

    public function test_the_ai_button_says_why_it_is_not_available(): void
    {
        $this->actingAs($this->ravi)->getJson($this->url('ai'))->assertOk()->assertJson(['available' => false, 'reason' => 'AI is not set up on this server.']);

        $this->enableAi();
        $this->actingAs($this->ravi)->getJson($this->url('ai'))->assertJson(['available' => true, 'reason' => null]);

        SmsAiSettings::create(['admin_id' => $this->owner->id, 'draft_enabled' => false]);
        $this->actingAs($this->ravi)->getJson($this->url('ai'))->assertJson(['available' => false, 'reason' => 'The AI draft is switched off for your company.']);
        SmsAiSettings::where('admin_id', $this->owner->id)->update(['draft_enabled' => true]);

        DB::table('leads')->where('id', $this->lead->id)->update(['ai_enabled' => false]);
        \App\Services\LeadAi::forget($this->lead->id);
        $this->actingAs($this->ravi)->getJson($this->url('ai'))->assertJson(['available' => false, 'reason' => 'AI is switched off for this lead.']);
    }

    public function test_the_ai_draft_is_text_for_a_person_to_review_and_sends_nothing(): void
    {
        $this->enableAi();
        $this->template('Price', 'The price is Rs 100/kg.', 'asks about price');
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['sms.example.com/*' => Http::response($this->conversation()), 'ai.example.com/*' => Http::response($this->aiAnswer('{"sms": "Hi Asha, the price is Rs 100/kg. Shall I send you the details?"}'))]);

        $r = $this->actingAs($this->ravi)->postJson($this->url('draft'), ['phone' => self::PHONE])->assertOk();
        $this->assertSame('Hi Asha, the price is Rs 100/kg. Shall I send you the details?', $r->json('text'));

        // it read the conversation and nothing else of Setu-SMS: nothing went out
        $urls = Http::recorded()->map(fn ($p) => $p[0]->url())->values()->all();
        $this->assertNotContains('https://sms.example.com/api/crm/v1/send', $urls);
        $this->assertNotContains('https://sms.example.com/api/crm/v1/lead/send', $urls);
        Http::assertSent(function (Request $q) {
            if (! str_contains($q->url(), 'ai.example.com')) {
                return false;
            }
            $prompt = json_encode(json_decode($q->body(), true)['messages'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            return str_contains($prompt, 'What is the price?') && str_contains($prompt, 'The price is Rs 100/kg.') && str_contains($prompt, 'Seed order') && str_contains($prompt, "customer's last message");
        });
    }

    public function test_a_draft_can_open_a_conversation_that_has_not_started(): void
    {
        $this->enableAi();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['sms.example.com/*' => Http::response($this->conversation(['messages' => [], 'newest_inbound_id' => null])), 'ai.example.com/*' => Http::response($this->aiAnswer('{"sms":"Hello! Thanks for your interest."}'))]);
        $this->actingAs($this->ravi)->postJson($this->url('draft'))->assertOk()->assertJson(['text' => 'Hello! Thanks for your interest.']);
        Http::assertSent(fn (Request $q) => str_contains($q->url(), 'ai.example.com') && str_contains($q->body(), 'Write the opening SMS'));
    }

    public function test_a_lead_with_ai_off_gets_no_draft_and_the_ai_is_not_even_asked(): void
    {
        $this->enableAi();
        DB::table('leads')->where('id', $this->lead->id)->update(['ai_enabled' => false]);
        Http::fake();
        $this->actingAs($this->ravi)->postJson($this->url('draft'))->assertStatus(422)->assertJson(['code' => 'ai_off']);
        Http::assertNothingSent();
    }

    public function test_drafts_switched_off_or_ai_not_set_up_say_so(): void
    {
        Http::fake();
        $this->actingAs($this->ravi)->postJson($this->url('draft'))->assertStatus(422)->assertJson(['code' => 'ai_not_configured']);
        $this->enableAi();
        SmsAiSettings::create(['admin_id' => $this->owner->id, 'draft_enabled' => false]);
        $this->actingAs($this->ravi)->postJson($this->url('draft'))->assertStatus(422)->assertJson(['code' => 'draft_off']);
        Http::assertNothingSent();
    }

    public function test_a_provider_that_fails_or_says_nothing_gives_a_clear_error_not_a_blank_message(): void
    {
        $this->enableAi();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['sms.example.com/*' => Http::response($this->conversation()), 'ai.example.com/*' => Http::response('boom', 500)]);
        $this->actingAs($this->ravi)->postJson($this->url('draft'))->assertStatus(422)->assertJson(['code' => 'ai_failed']);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['sms.example.com/*' => Http::response($this->conversation()), 'ai.example.com/*' => Http::response($this->aiAnswer('{"sms": "  "}'))]);
        $this->actingAs($this->ravi)->postJson($this->url('draft'))->assertStatus(422)->assertJson(['code' => 'ai_empty']);
    }

    public function test_a_draft_needs_the_send_permission_and_a_lead_the_person_may_open(): void
    {
        $this->enableAi();
        Http::fake();
        $viewer = User::factory()->create(['name' => 'Viewer', 'admin_id' => $this->owner->id]);
        $viewer->givePermissionTo(['sms_chat.view']);   // may read, not text
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($viewer)->postJson($this->url('draft'))->assertForbidden();
        $this->actingAs($this->asha)->postJson($this->url('draft'))->assertNotFound();   // not Asha's lead
        Http::assertNothingSent();
    }

    public function test_the_ai_answer_is_tidied_into_a_plain_sms(): void
    {
        $this->assertSame('Hello there', SmsAiDraft::clean('{"sms": "Hello there"}'));
        $this->assertSame('Hello there', SmsAiDraft::clean("```json\n{\"sms\": \"Hello there\"}\n```"));
        $this->assertSame('Hello there', SmsAiDraft::clean('{"message": "Hello there"}'));
        $this->assertSame('Hello there', SmsAiDraft::clean('<think>hmm, what to say</think>{"sms": "Hello there"}'));
        $this->assertSame('Hello there', SmsAiDraft::clean('"Hello there"'));
        $this->assertSame('Rs 100 per kg, "special" price', SmsAiDraft::clean('{"sms": "Rs 100 per kg, \"special\" price"}'));
        $this->assertSame("Line one\nLine two", SmsAiDraft::clean('{"sms": "Line one\nLine two"}'));
        $this->assertSame('', SmsAiDraft::clean('{"sms": ""}'));
        $this->assertSame(600, mb_strlen(SmsAiDraft::clean('{"sms": "'.str_repeat('x', 900).'"}')));
    }

    // ---------------------------------------------------------------- the Setu-SMS settings page (its own page: MSG91's SMS Templates screen has none of this)

    /** The company owner as a real company has them: through a role that holds the Setu-SMS permissions. */
    private function ownerMaySms(): void
    {
        $this->owner->givePermissionTo(['sms_chat.view', 'sms_chat.manage_phones', 'sms.view', 'sms.create', 'sms.edit', 'sms.delete']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_the_owner_saves_the_ai_settings_and_the_page_shows_them(): void
    {
        $this->ownerMaySms();
        $this->template('Hello', 'Hi ##contact_name##');
        $this->actingAs($this->owner)->get('/setusms/settings')->assertOk()->assertSee('AI replies by SMS')->assertSee('Hello')->assertSee('create_setusms_template');

        $this->actingAs($this->owner)->post('/setusms/settings/ai', ['draft_enabled' => '1', 'auto_reply' => '1', 'auto_max_per_day' => 3, 'auto_delay_seconds' => 60,
            'human_cooldown_minutes' => 20, 'instructions' => 'Be polite.'])->assertRedirect(route('admin.setusms.settings'));
        $s = SmsAiSettings::forAdmin($this->owner->id);
        $this->assertTrue($s->draft_enabled);
        $this->assertTrue($s->auto_reply);
        $this->assertSame([3, 60, 20, 'Be polite.'], [$s->auto_max_per_day, $s->auto_delay_seconds, $s->human_cooldown_minutes, $s->instructions]);

        // unticked boxes are "off", and saving again updates the one row
        $this->actingAs($this->owner)->post('/setusms/settings/ai', ['auto_max_per_day' => 2, 'auto_delay_seconds' => 45, 'human_cooldown_minutes' => 30])->assertRedirect();
        $s = SmsAiSettings::forAdmin($this->owner->id);
        $this->assertFalse($s->draft_enabled);
        $this->assertFalse($s->auto_reply);
        $this->assertSame(1, SmsAiSettings::count());
    }

    public function test_the_defaults_are_drafts_on_and_auto_reply_off(): void
    {
        $s = SmsAiSettings::forAdmin($this->owner->id);
        $this->assertFalse($s->exists);
        $this->assertTrue($s->draft_enabled);
        $this->assertFalse($s->auto_reply);
        $this->assertSame([2, 45, 30], [$s->auto_max_per_day, $s->auto_delay_seconds, $s->human_cooldown_minutes]);
    }

    public function test_the_ai_settings_have_sane_limits_and_a_stranger_cannot_save_them(): void
    {
        $this->ownerMaySms();
        $ok = ['auto_max_per_day' => 2, 'auto_delay_seconds' => 45, 'human_cooldown_minutes' => 30];
        foreach ([['auto_max_per_day' => 11], ['auto_max_per_day' => -1], ['auto_delay_seconds' => 5], ['human_cooldown_minutes' => 2000], ['instructions' => str_repeat('x', 2001)]] as $bad) {
            $this->actingAs($this->owner)->post('/setusms/settings/ai', $bad + $ok)->assertSessionHasErrors();
        }
        $this->assertSame(0, SmsAiSettings::count());

        $this->actingAs($this->ravi)->post('/setusms/settings/ai', $ok)->assertForbidden();   // an employee without "Setu-SMS: company SMS settings"
        $this->assertSame(0, SmsAiSettings::count());
    }

    public function test_the_msg91_template_screen_knows_nothing_of_setu_sms(): void
    {
        $this->ownerMaySms();
        $this->actingAs($this->owner)->get('/sms-templates')->assertOk()->assertDontSee('AI replies by SMS')->assertDontSee('Setu-SMS link');
        $this->actingAs($this->owner)->get('/sms-templates/create')->assertOk()->assertDontSee('Setu-SMS (employee phones)')->assertDontSee('When should the AI use this?');

        // the old provider name is just an unknown provider to the MSG91 form now; an ai_hint posted to it is not kept
        $this->actingAs($this->owner)->post('/sms-templates', ['name' => 'Gateway', 'provider' => 'MSG91', 'message' => 'x', 'template_id' => 'abc', 'ai_hint' => 'ignored'])->assertRedirect();
        $t = SmsTemplate::where('name', 'Gateway')->sole();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('sms_templates', 'ai_hint'), 'MSG91 templates have no AI hint column any more');
        $this->assertSame('MSG91', $t->provider);
        $this->assertSame(0, SetuSmsTemplate::count(), 'making an MSG91 template never makes a Setu-SMS one');
    }

    public function test_the_bulk_sms_screen_is_back_to_all_msg91_templates(): void
    {
        $this->ownerMaySms();
        $this->msg91Template('Gateway', 'Hello');
        $this->template('Setu only', 'Hello');
        $src = file_get_contents(base_path('app/Http/Controllers/Admin/BulkActionController.php'));
        $this->assertStringNotContainsString('SetuSms', $src);
        $this->assertSame(['Gateway'], \App\Models\SmsTemplate::where('admin_id', $this->owner->id)->pluck('name')->all());
    }
}
