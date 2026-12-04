<?php

namespace Tests\Unit;

use App\SetuSms\SetuSmsTemplate;
use App\SetuSms\SetuSms;
use Illuminate\Support\Facades\DB;

/**
 * SetuCRM's half of the template contract. SetuCRM (stage rules, the Messenger tab, the AI) and Setu-SMS (its website and the phone app) fill ##placeholders##
 * with their own code, so both repos render the SAME fixture, tests/fixtures/sms_template_contract.json (its twin lives in setu-sms/tests/fixtures: keep them
 * identical), and must produce the same text.
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SetuSmsRenderContractTest.php
 */
class SetuSmsRenderContractTest extends MessengerTestCase
{
    private function fixture(): array
    {
        return json_decode(file_get_contents(base_path('tests/fixtures/sms_template_contract.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Make the setUp customer into the fixture's customer; returns the lead. */
    private function become(array $f, ?string $value)
    {
        $now = now();
        $id = fn (string $table, array $row) => DB::table($table)->insertGetId($row + ['created_at' => $now, 'updated_at' => $now]);
        $this->ravi->update(['name' => $f['refs']['assignee']]);
        $this->pipeline->update(['name' => $f['refs']['pipeline']]);
        $this->stage->update(['name' => $f['refs']['stage']]);
        $leadSource = $id('sources', ['name' => $f['refs']['source'], 'admin_id' => $this->owner->id]);
        $contactSource = $id('sources', ['name' => $f['contact']['source'], 'admin_id' => $this->owner->id]);
        $c = $f['contact'];
        DB::table('contacts')->where('id', $this->contact->id)->update(['name' => $c['name'], 'source_id' => $contactSource, 'address' => $c['address'], 'city' => $c['city'], 'taluka' => $c['taluka'],
            'district' => $c['district'], 'state' => $c['state'], 'country' => $c['country'], 'zip_code' => $c['zip_code'], 'pan_no' => $c['pan_no']]);
        DB::table('contact_company_phones')->where('contact_id', $this->contact->id)->update(['phone' => $c['phone']]);
        DB::table('contact_company_emails')->where('contact_id', $this->contact->id)->delete();
        $id('contact_company_emails', ['contact_id' => $this->contact->id, 'email' => $c['email']]);
        $l = $f['lead'];
        DB::table('leads')->where('id', $this->lead->id)->update(['title' => $l['title'], 'source_id' => $leadSource, 'status' => $l['status'], 'priority' => $l['priority'], 'value' => $value,
            'created_at' => $l['created_at'], 'updated_at' => $l['created_at']]);

        return $this->lead->fresh();
    }

    public function test_every_case_of_the_shared_contract_renders_the_same_text(): void
    {
        $f = $this->fixture();
        $this->assertNotEmpty($f['cases']);
        foreach ($f['cases'] as $i => $case) {
            $lead = $this->become($f, array_key_exists('lead_value', $case) ? $case['lead_value'] : $f['lead']['value']);
            $template = new SetuSmsTemplate(['message' => $case['template']]);

            $this->assertSame($case['expected'], SetuSms::renderTemplate($lead, $template, $case['phone'] ?? null), 'case '.($i + 1).': '.$case['name']);
        }
    }

    public function test_many_templates_for_one_lead_give_what_one_at_a_time_gives(): void
    {
        $f = $this->fixture();
        $lead = $this->become($f, '1500.00');
        $a = $this->template('A', 'Hi ##contact_name##, Rs ##lead_value##');
        $b = $this->template('B', 'Call ##contact_phone##');

        $many = SetuSms::renderMany($lead, [$a, $b], '+919000000001');
        $this->assertSame([$a->id => 'Hi Sunita Devi, Rs 1500', $b->id => 'Call +919000000001'], $many);
        $this->assertSame($many[$a->id], SetuSms::renderTemplate($lead, $a, '+919000000001'));
    }
}
