<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\SmsTemplate;
use App\Models\User;
use App\SetuSms\SetuSms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The link from SetuCRM's stage rules to Setu-SMS (app/SetuSms, docs/setu-sms.md).
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SetuSmsTest.php
 */
class SetuSmsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Owner']);
        $ravi = User::factory()->create(['name' => 'Ravi', 'admin_id' => $this->admin->id]);
        $pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        $stage = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'Won stage', 'position' => 1]);
        $contact = Contact::create(['name' => 'Asha Patel', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'city' => 'Surat']);
        ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => '+919876543210', 'type' => 'Personal']);
        $this->lead = Lead::create(['contact_id' => $contact->id, 'title' => 'Seed order', 'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'admin_id' => $this->admin->id,
            'assigned_to' => $ravi->id, 'status' => 'open', 'priority' => 'medium']);
    }

    private function template(string $message = 'Hi ##contact_name## from ##contact_city##, thanks for ##lead_title##. ##assigned_to## will call you.', string $provider = SetuSms::PROVIDER): SmsTemplate
    {
        return SmsTemplate::create(['admin_id' => $this->admin->id, 'name' => 'Thanks', 'provider' => $provider, 'message' => $message]);
    }

    private function link(): void
    {
        config(['services.setu_sms.url' => 'https://sms.example.com/', 'services.setu_sms.secret' => 's3cret']);
    }

    public function test_the_link_is_off_until_both_the_address_and_the_secret_are_set(): void
    {
        $this->assertFalse(SetuSms::enabled());
        config(['services.setu_sms.url' => 'https://sms.example.com']);
        $this->assertFalse(SetuSms::enabled());
        config(['services.setu_sms.secret' => 'x']);
        $this->assertTrue(SetuSms::enabled());
        $this->assertTrue(SetuSms::isProvider(SetuSms::PROVIDER));
        $this->assertFalse(SetuSms::isProvider('MSG91'));
        $this->assertFalse(SetuSms::isProvider(null));
    }

    public function test_the_signature_is_the_hmac_of_timestamp_dot_body(): void
    {
        $this->assertSame(hash_hmac('sha256', '1764480000.{"a":1}', 'k'), SetuSms::sign('1764480000', '{"a":1}', 'k'));
        $this->assertNotSame(SetuSms::sign('1764480000', '{"a":1}', 'k'), SetuSms::sign('1764480001', '{"a":1}', 'k'));
    }

    public function test_the_template_is_filled_in_for_the_lead(): void
    {
        $this->assertSame('Hi Asha Patel from Surat, thanks for Seed order. Ravi will call you.', SetuSms::renderTemplate($this->lead, $this->template()));
        $this->assertSame('Hi , ok', SetuSms::renderTemplate($this->lead, $this->template('Hi ##nonsense##,   ok')));
    }

    public function test_a_rule_step_asks_setu_sms_with_a_signed_request(): void
    {
        $this->link();
        Http::fake(['sms.example.com/*' => Http::response(['queued' => true, 'duplicate' => false, 'scheduled_at' => null], 201)]);

        $line = SetuSms::fromRule($this->lead, $this->template(), 7, 2, 0);
        $this->assertStringContainsString('Queued in Setu-SMS', $line);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $r) {
            $body = $r->body();
            $ts = $r->header('X-SetuCRM-Timestamp')[0] ?? '';
            $d = json_decode($body, true);

            return $r->url() === 'https://sms.example.com/api/crm/v1/send'
                && hash_equals(hash_hmac('sha256', $ts.'.'.$body, 's3cret'), $r->header('X-SetuCRM-Signature')[0] ?? '')
                && abs(now()->timestamp - (int) $ts) < 60
                && $d['admin_id'] === $this->admin->id && $d['lead_id'] === $this->lead->id
                && $d['message'] === 'Hi Asha Patel from Surat, thanks for Seed order. Ravi will call you.'
                && str_starts_with($d['ref'], 'rule:7:step:2:lead:'.$this->lead->id.':') && ! array_key_exists('not_before', $d);
        });
    }

    public function test_a_delayed_step_carries_the_time_it_must_wait_for(): void
    {
        $this->link();
        Http::fake(['*' => Http::response(['queued' => true, 'scheduled_at' => '2026-12-01T10:00:00+05:30'], 201)]);

        $line = SetuSms::fromRule($this->lead, $this->template(), 7, 2, 90);
        $this->assertStringContainsString('after 90 total minutes', $line);
        Http::assertSent(function (Request $r) {
            $when = json_decode($r->body(), true)['not_before'] ?? null;

            return $when && abs(\Carbon\Carbon::parse($when)->diffInMinutes(now()->addMinutes(90), false)) < 2;
        });
    }

    public function test_nothing_is_sent_when_the_link_is_off_and_the_rule_goes_on(): void
    {
        Http::fake();
        $line = SetuSms::fromRule($this->lead, $this->template(), 7, 2, 0);
        $this->assertStringStartsWith('Skipped SMS', $line);
        $this->assertStringContainsString('SETU_SMS_URL', $line);
        Http::assertNothingSent();
    }

    public function test_a_refusal_is_reported_in_the_log_with_its_reason_without_breaking_the_rule(): void
    {
        $this->link();
        Http::fake(['*' => Http::response(['message' => 'The lead has no phone number to text.', 'code' => 'no_number'], 422)]);
        $this->assertSame('SMS through Setu-SMS FAILED: Setu-SMS refused: The lead has no phone number to text.', SetuSms::fromRule($this->lead, $this->template(), 7, 2, 0));
    }

    public function test_an_outage_is_reported_in_the_log_without_breaking_the_rule(): void
    {
        $this->link();
        Http::fake(['*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 7: connection refused')]);
        $this->assertStringStartsWith('SMS through Setu-SMS FAILED: Setu-SMS could not be reached', SetuSms::fromRule($this->lead, $this->template(), 7, 2, 0));
    }

    public function test_an_error_page_is_reported_with_its_status(): void
    {
        $this->link();
        Http::fake(['*' => Http::response('boom', 500)]);
        $this->assertStringContainsString('HTTP 500', SetuSms::fromRule($this->lead, $this->template(), 7, 2, 0));
    }

    public function test_an_empty_filled_in_text_is_not_sent(): void
    {
        $this->link();
        Http::fake();
        $this->assertStringContainsString('is empty for lead', SetuSms::fromRule($this->lead, $this->template('##nonsense##'), 7, 2, 0));
        Http::assertNothingSent();
    }

    public function test_the_same_stage_change_is_the_same_sms(): void
    {
        $this->link();
        Http::fake(['*' => Http::response(['queued' => true], 201)]);
        SetuSms::fromRule($this->lead, $this->template(), 7, 2, 0);
        SetuSms::fromRule($this->lead, $this->template(), 7, 2, 0);   // a retry in the same minute
        $refs = [];
        Http::assertSent(function (Request $r) use (&$refs) { $refs[] = json_decode($r->body(), true)['ref']; return true; });
        $this->assertCount(2, $refs);
        $this->assertSame($refs[0], $refs[1]);   // Setu-SMS texts the customer once for a repeated ref
    }
}
