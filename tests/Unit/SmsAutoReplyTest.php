<?php

namespace Tests\Unit;

use App\Jobs\SmsAutoReplyJob;
use App\Models\LeadHistory;
use App\SetuSms\SetuSms;
use App\SetuSms\SmsAiSettings;
use App\SetuSms\SmsAutoReply;
use App\SetuSms\SmsInboundEvent;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The AI's automatic SMS answer: it may only PICK one of the approved templates (provider Setu-SMS), and only when every guard passes. Each refusal is
 * written on the event, so "why did it not answer?" always has an answer. Setu-SMS and the AI provider are faked.
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SmsAutoReplyTest.php
 */
class SmsAutoReplyTest extends MessengerTestCase
{
    private const SENT = ['queued' => true, 'duplicate' => false, 'message_id' => 88, 'thread_id' => 3, 'scheduled_at' => null];

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableAi();
        SmsAiSettings::create(['admin_id' => $this->owner->id, 'auto_reply' => true, 'auto_max_per_day' => 2, 'human_cooldown_minutes' => 30, 'instructions' => 'Be brief.']);
    }

    private function fake(string $modelSays, ?array $conversation = null, $send = null): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());   // a second Http::fake() would only ADD stubs after the first, which keep winning: start clean
        Http::fake([
            'sms.example.com/api/crm/v1/lead/conversation' => Http::response($conversation ?? $this->conversation()),
            'sms.example.com/api/crm/v1/send' => $send ?? Http::response(self::SENT, 201),
            'ai.example.com/*' => Http::response($this->aiAnswer($modelSays)),
        ]);
    }

    private function pending(int $messageId = 5): SmsInboundEvent
    {
        return SmsInboundEvent::create(['admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'sms_message_id' => $messageId, 'phone' => self::PHONE, 'ai_outcome' => 'pending']);
    }

    private function answer(?SmsInboundEvent $e = null): SmsInboundEvent
    {
        $e ??= $this->pending();
        SmsAutoReply::handle($e);

        return $e->fresh();
    }

    private function sentToSetuSms(): array
    {
        return Http::recorded()->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/crm/v1/send'))->map(fn ($pair) => json_decode($pair[0]->body(), true))->values()->all();
    }

    private function askedTheAi(): int
    {
        return Http::recorded()->filter(fn ($pair) => str_contains($pair[0]->url(), 'ai.example.com'))->count();
    }

    // ---------------------------------------------------------------- the happy path

    public function test_it_sends_the_template_the_ai_picked_filled_in_for_the_lead_from_the_phone_that_got_the_text(): void
    {
        $price = $this->template('Price', 'Hi ##contact_name##, our price is Rs 100/kg.', SetuSms::PROVIDER, 'The customer asks about price');
        $this->template('Delivery', 'We deliver in 3 days.', SetuSms::PROVIDER, 'The customer asks about delivery');
        $this->fake('{"id": "t'.$price->id.'"}');

        $e = $this->answer();

        $this->assertSame('sent', $e->ai_outcome);
        $this->assertSame($price->id, (int) $e->ai_template_id);
        $this->assertSame(88, (int) $e->ai_sms_id);
        $sent = $this->sentToSetuSms();
        $this->assertCount(1, $sent);
        $this->assertSame(['admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'message' => 'Hi Asha Patel, our price is Rs 100/kg.', 'ref' => 'ai:5', 'source' => 'ai',
            'reply_to_message_id' => 5, 'template_id' => $price->id], $sent[0]);
        Http::assertSent(function (Request $r) {   // signed as every other call to Setu-SMS
            if (! str_ends_with($r->url(), '/crm/v1/send')) {
                return true;
            }
            $ts = $r->header('X-SetuCRM-Timestamp')[0] ?? '';

            return ($r->header('X-SetuCRM-Signature')[0] ?? '') === SetuSms::sign($ts, $r->body(), 's3cret');
        });
    }

    public function test_the_ai_is_shown_the_conversation_the_hints_and_the_businesss_instructions_but_only_approved_templates(): void
    {
        $price = $this->template('Price', 'Price is Rs 100.', SetuSms::PROVIDER, 'asks about price');
        $this->template('Gateway promo', 'MSG91 PROMO TEXT', 'MSG91');   // another provider: never offered
        $this->fake('{"id": "t'.$price->id.'"}');
        $this->answer();

        Http::assertSent(function (Request $r) use ($price) {
            if (! str_contains($r->url(), 'ai.example.com')) {
                return false;
            }
            $prompt = json_encode(json_decode($r->body(), true)['messages']);

            return str_contains($prompt, 'What is the price?') && str_contains($prompt, 'use when: asks about price') && str_contains($prompt, 'Be brief.')
                && str_contains($prompt, 'id t'.$price->id) && ! str_contains($prompt, 'MSG91 PROMO TEXT');
        });
    }

    // ---------------------------------------------------------------- it never writes text of its own and never guesses

    public function test_a_model_that_says_fallback_or_names_a_template_that_was_not_offered_sends_nothing(): void
    {
        $this->template('Price', 'Price is Rs 100.');
        $other = $this->template('Other company', 'Not yours', SetuSms::PROVIDER, null, \App\Models\User::factory()->create(['name' => 'Another co'])->id);

        $this->fake('{"id": "fallback"}');
        $this->assertSame('skipped:no_match', $this->answer()->ai_outcome);

        $this->fake('{"id": "t'.$other->id.'"}');   // a real template, but another company's
        $this->assertSame('skipped:no_match', $this->answer($this->pending(6))->ai_outcome);

        $this->fake('I think the price one, Rs 100.');   // prose is not a choice
        $this->assertSame('skipped:no_match', $this->answer($this->pending(7))->ai_outcome);
        $this->assertSame([], $this->sentToSetuSms());
    }

    public function test_a_failed_ai_provider_sends_nothing_and_does_not_crash(): void
    {
        $this->template('Price', 'Price is Rs 100.');
        Http::fake(['sms.example.com/api/crm/v1/lead/conversation' => Http::response($this->conversation()), 'ai.example.com/*' => Http::response('boom', 500), 'sms.example.com/*' => Http::response(self::SENT, 201)]);
        $this->assertSame('skipped:no_match', $this->answer()->ai_outcome);
        $this->assertSame([], $this->sentToSetuSms());
    }

    // ---------------------------------------------------------------- the guards

    public function test_a_lead_whose_ai_switch_is_off_gets_nothing_and_the_timeline_says_why(): void
    {
        $this->template('Price', 'Price is Rs 100.');
        $this->fake('{"id": "t1"}');
        DB::table('leads')->where('id', $this->lead->id)->update(['ai_enabled' => false]);

        $this->assertSame('skipped:ai_off', $this->answer()->ai_outcome);
        Http::assertNothingSent();   // not even a look at the conversation
        $this->assertSame(1, LeadHistory::where('lead_id', $this->lead->id)->where('action', 'ai_blocked')->where('description', 'like', '%automatic SMS reply%')->count());
    }

    public function test_the_switch_is_read_fresh_not_remembered_by_a_long_running_worker(): void
    {
        $t = $this->template('Price', 'Price is Rs 100.');
        $this->fake('{"id": "t'.$t->id.'"}');
        $this->assertTrue(\App\Services\LeadAi::enabled($this->lead->id));   // remembered as on in this process…
        DB::table('leads')->where('id', $this->lead->id)->update(['ai_enabled' => false]);   // …and then a person switches it off
        $this->assertSame('skipped:ai_off', $this->answer()->ai_outcome);
    }

    public function test_a_customer_who_texted_stop_gets_no_automatic_answer(): void
    {
        $this->template('Price', 'Price is Rs 100.');
        $this->fake('{"id": "t1"}', $this->conversation(['opted_out' => true]));
        $this->assertSame('skipped:opted_out', $this->answer()->ai_outcome);
        $this->assertSame(0, $this->askedTheAi());
        $this->assertSame([], $this->sentToSetuSms());
    }

    public function test_a_newer_text_is_left_to_its_own_event(): void
    {
        $this->template('Price', 'Price is Rs 100.');
        $this->fake('{"id": "t1"}', $this->conversation(['newest_inbound_id' => 6]));
        $this->assertSame('skipped:newer_message', $this->answer($this->pending(5))->ai_outcome);
        $this->assertSame(0, $this->askedTheAi());
    }

    public function test_a_person_who_just_replied_keeps_the_ai_quiet_until_the_cooldown_passes(): void
    {
        $t = $this->template('Price', 'Price is Rs 100.');
        $this->fake('{"id": "t'.$t->id.'"}', $this->conversation(['last_human_out_at' => now()->subMinutes(5)->toIso8601String()]));
        $e = $this->answer();
        $this->assertSame('skipped:human_replied', $e->ai_outcome);
        $this->assertSame(0, $this->askedTheAi());

        $this->fake('{"id": "t'.$t->id.'"}', $this->conversation(['last_human_out_at' => now()->subMinutes(45)->toIso8601String()]));
        $this->assertSame('sent', $this->answer($this->pending(6))->ai_outcome);
    }

    public function test_at_most_n_automatic_answers_per_customer_per_day(): void
    {
        $t = $this->template('Price', 'Price is Rs 100.');
        $this->fake('{"id": "t'.$t->id.'"}');
        foreach ([1, 2] as $i) {
            $this->assertSame('sent', $this->answer($this->pending(10 + $i))->ai_outcome);
        }
        $this->assertSame('skipped:daily_cap', $this->answer($this->pending(13))->ai_outcome);
        $this->assertCount(2, $this->sentToSetuSms());

        // a day later the count starts again
        $this->travel(25)->hours();
        $this->assertSame('sent', $this->answer($this->pending(14))->ai_outcome);
    }

    public function test_without_a_template_the_ai_may_send_nothing_is_asked_and_nothing_is_sent(): void
    {
        $this->template('Gateway only', 'MSG91 text', 'MSG91');
        $this->fake('{"id": "t1"}');
        $e = $this->answer();
        $this->assertSame('skipped:no_templates', $e->ai_outcome);
        $this->assertSame(0, $this->askedTheAi());
    }

    public function test_it_does_nothing_unless_every_switch_is_on(): void
    {
        $t = $this->template('Price', 'Price is Rs 100.');
        $this->fake('{"id": "t'.$t->id.'"}');

        SmsAiSettings::where('admin_id', $this->owner->id)->update(['auto_reply' => false]);
        $this->assertSame('skipped:auto_off', $this->answer()->ai_outcome);
        SmsAiSettings::where('admin_id', $this->owner->id)->update(['auto_reply' => true]);

        config(['services.ai_reply.enabled' => false]);
        $this->assertSame('skipped:ai_not_configured', $this->answer($this->pending(6))->ai_outcome);
        config(['services.ai_reply.enabled' => true, 'services.setu_sms.secret' => '']);
        $this->assertSame('skipped:link_off', $this->answer($this->pending(7))->ai_outcome);
        config(['services.setu_sms.secret' => 's3cret']);

        $this->lead->delete();
        $this->assertSame('skipped:lead_gone', $this->answer($this->pending(8))->ai_outcome);
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- Setu-SMS has the last word

    public function test_when_setu_sms_refuses_for_good_the_reason_is_kept_and_nothing_is_retried(): void
    {
        $t = $this->template('Price', 'Price is Rs 100.');
        $this->fake('{"id": "t'.$t->id.'"}', null, Http::response(['message' => 'This customer texted STOP', 'code' => 'opted_out'], 422));
        $e = $this->answer();
        $this->assertSame('skipped:opted_out', $e->ai_outcome);
        $this->assertSame('This customer texted STOP', $e->ai_detail);
    }

    public function test_when_setu_sms_is_down_the_job_is_tried_again_and_finally_marked_failed(): void
    {
        $t = $this->template('Price', 'Price is Rs 100.');
        $this->fake('{"id": "t'.$t->id.'"}', null, Http::response('down', 503));
        $e = $this->pending();
        try {
            (new SmsAutoReplyJob($e->id))->handle();
            $this->fail('a temporary trouble must throw so the queue retries');
        } catch (\RuntimeException $x) {
            $this->assertSame('pending', $e->fresh()->ai_outcome, 'still waiting for its retry');
            (new SmsAutoReplyJob($e->id))->failed($x);   // what the queue does after the last try
        }
        $this->assertSame('failed', $e->fresh()->ai_outcome);
    }

    public function test_a_retry_after_the_reply_was_queued_does_not_send_again(): void
    {
        $t = $this->template('Price', 'Price is Rs 100.');
        $this->fake('{"id": "t'.$t->id.'"}');
        $e = $this->pending();
        (new SmsAutoReplyJob($e->id))->handle();
        (new SmsAutoReplyJob($e->id))->handle();   // the queue ran it a second time
        $this->assertCount(1, $this->sentToSetuSms());
        $this->assertSame('sent', $e->fresh()->ai_outcome);
    }
}
