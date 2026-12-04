<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\SetuSms\SetuSms;
use App\SetuSms\SetuSmsTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The link from SetuCRM to Setu-SMS (app/SetuSms, docs/setu-sms.md): the signed calls and the template renderer.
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

    private function template(string $message = 'Hi ##contact_name## from ##contact_city##, thanks for ##lead_title##. ##assigned_to## will call you.'): SetuSmsTemplate
    {
        return SetuSmsTemplate::create(['admin_id' => $this->admin->id, 'name' => 'Thanks', 'message' => $message]);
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

    public function test_a_number_send_is_a_signed_request_that_says_whose_phone_sends_it(): void
    {
        $this->link();
        Http::fake(['sms.example.com/*' => Http::response(['queued' => true, 'duplicate' => false, 'message_id' => 5, 'status' => 'queued'], 201)]);
        $from = User::where('admin_id', $this->admin->id)->first();

        [$ok, $r] = SetuSms::numberSend($from, '+919000000009', 'Hello', 'ref-1', 'Meena', 7);
        $this->assertTrue($ok);
        $this->assertSame(5, $r['message_id']);
        Http::assertSent(function (Request $r) use ($from) {
            $body = $r->body();
            $ts = $r->header('X-SetuCRM-Timestamp')[0] ?? '';
            $d = json_decode($body, true);

            return $r->url() === 'https://sms.example.com/api/crm/v1/number/send'
                && hash_equals(hash_hmac('sha256', $ts.'.'.$body, 's3cret'), $r->header('X-SetuCRM-Signature')[0] ?? '')
                && $d === ['admin_id' => $this->admin->id, 'user_id' => $from->id, 'phone' => '+919000000009', 'text' => 'Hello', 'ref' => 'ref-1', 'name' => 'Meena', 'template_id' => 7];
        });
    }

    public function test_a_campaign_call_names_the_company_and_the_person_and_keeps_its_filters(): void
    {
        $this->link();
        Http::fake(['sms.example.com/*' => Http::response(['count' => 3, 'too_many' => false, 'sample' => []], 200)]);

        [$ok] = SetuSms::campaign('preview', $this->admin, ['filters' => ['stage_ids' => [4, 5]], 'exclude_lead_ids' => [9]]);
        $this->assertTrue($ok);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://sms.example.com/api/crm/v1/campaign/preview'
            && json_decode($r->body(), true) === ['admin_id' => $this->admin->id, 'user_id' => $this->admin->id, 'filters' => ['stage_ids' => [4, 5]], 'exclude_lead_ids' => [9]]);
    }

    public function test_a_refusal_or_an_outage_comes_back_as_an_error_never_an_exception(): void
    {
        $this->link();
        Http::fake(['*' => Http::response(['message' => 'No lead with a saved phone number matches these filters.', 'code' => 'invalid'], 422)]);
        [$ok, $r] = SetuSms::campaign('start', $this->admin, ['name' => 'x']);
        $this->assertFalse($ok);
        $this->assertSame('No lead with a saved phone number matches these filters.', $r['message']);
        $this->assertSame(422, $r['status']);

        Http::fake(['*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 7: connection refused')]);
        [$ok, $r] = SetuSms::numberSend($this->admin, '+919000000009', 'Hi', 'r');
        $this->assertFalse($ok);
        $this->assertSame('unreachable', $r['code']);
        $this->assertSame(502, $r['status']);
    }

    public function test_with_the_link_off_nothing_is_sent_and_the_answer_says_why(): void
    {
        Http::fake();
        [$ok, $r] = SetuSms::numberSend($this->admin, '+919000000009', 'Hi', 'r');
        $this->assertFalse($ok);
        $this->assertSame('disabled', $r['code']);
        Http::assertNothingSent();
    }
}
