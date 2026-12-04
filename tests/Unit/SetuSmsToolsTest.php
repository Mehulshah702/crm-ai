<?php

namespace Tests\Unit;

use App\Exceptions\McpToolException;
use App\Models\Lead;
use App\Models\SmsTemplate;
use App\Models\User;
use App\Services\Mcp\McpToolRegistry;
use App\SetuSms\SetuSmsTemplate;
use App\SetuSms\SmsAiSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Setu-SMS run from MCP (app/Services/Mcp/Tools/SetuSmsTools.php + send_lead_sms with a template): its own templates, a bare number, campaigns and the
 * AI-by-SMS switches. Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SetuSmsToolsTest.php
 */
class SetuSmsToolsTest extends MessengerTestCase
{
    private function mcp(string $tool, array $args = [], ?User $as = null)
    {
        return app(McpToolRegistry::class)->call($tool, $args, $as ?? $this->owner);
    }

    private function expectError(string $needle, string $tool, array $args = []): void
    {
        try {
            $this->mcp($tool, $args);
            $this->fail("$tool should have been refused ($needle)");
        } catch (McpToolException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
        }
    }

    /** What was posted to Setu-SMS, oldest first: [url, body]. */
    private function posted(): array
    {
        return Http::recorded()->map(fn ($p) => [$p[0]->url(), json_decode($p[0]->body(), true)])->values()->all();
    }

    // ---------------------------------------------------------------- templates

    public function test_a_template_is_made_listed_edited_and_deleted_through_mcp(): void
    {
        $t = $this->mcp('create_setusms_template', ['name' => '  Price ', 'message' => ' Hi ##contact_name##, Rs ##lead_value## per kg. ', 'ai_hint' => 'The customer asks the price']);
        $this->assertSame('Price', $t['name']);
        $this->assertSame('Hi ##contact_name##, Rs ##lead_value## per kg.', $t['message']);
        $this->assertSame(['contact_name', 'lead_value'], $t['placeholders']);
        $this->assertSame([], $t['unknown_placeholders']);
        $this->assertSame($this->owner->id, SetuSmsTemplate::sole()->admin_id);

        $this->assertSame(['Price'], array_column($this->mcp('list_setusms_templates')['templates'], 'name'));
        $this->assertArrayHasKey('contact_city', $this->mcp('get_setusms_template', ['template_id' => $t['id']])['available_placeholders']);

        $u = $this->mcp('update_setusms_template', ['template_id' => $t['id'], 'message' => 'Rs ##lead_value## ##what##']);
        $this->assertSame('Rs ##lead_value## ##what##', $u['message']);
        $this->assertSame(['what'], $u['unknown_placeholders'], 'a typo in a placeholder is called out');
        $this->assertSame('The customer asks the price', $u['ai_hint'], 'a field that was not passed is untouched');
        $this->assertNull($this->mcp('update_setusms_template', ['template_id' => $t['id'], 'ai_hint' => ''])['ai_hint'], 'an empty hint clears it');

        $this->expectError('confirm must be true', 'delete_setusms_template', ['template_id' => $t['id']]);
        $this->assertSame(1, SetuSmsTemplate::count());
        $this->assertSame('Price', $this->mcp('delete_setusms_template', ['template_id' => $t['id'], 'confirm' => true])['name']);
        $this->assertSame(0, SetuSmsTemplate::count());
    }

    public function test_template_input_is_checked(): void
    {
        $this->expectError('name is required', 'create_setusms_template', ['name' => ' ', 'message' => 'x']);
        $this->expectError('message is required', 'create_setusms_template', ['name' => 'A', 'message' => '']);
        $this->expectError('at most 1600', 'create_setusms_template', ['name' => 'A', 'message' => str_repeat('x', 1601)]);
        $this->expectError('at most 300', 'create_setusms_template', ['name' => 'A', 'message' => 'x', 'ai_hint' => str_repeat('x', 301)]);
        $this->mcp('create_setusms_template', ['name' => 'Price', 'message' => 'x']);
        $this->expectError('already exists', 'create_setusms_template', ['name' => 'price', 'message' => 'y']);
        $other = $this->mcp('create_setusms_template', ['name' => 'Other', 'message' => 'y']);
        $this->expectError('already exists', 'update_setusms_template', ['template_id' => $other['id'], 'name' => 'PRICE']);
        $this->assertSame(2, SetuSmsTemplate::count());
    }

    public function test_the_tools_never_see_msg91_templates_or_another_companys(): void
    {
        $gateway = $this->msg91Template('Gateway', 'Hello');
        $theirs = $this->template('Theirs', 'Not yours', null, User::factory()->create(['name' => 'Other co'])->id);
        $mine = $this->template('Mine', 'Hi');

        $this->assertSame(['Mine'], array_column($this->mcp('list_setusms_templates')['templates'], 'name'));
        $this->expectError('not found', 'get_setusms_template', ['template_id' => $gateway->id + 1000]);
        $this->expectError('not found', 'get_setusms_template', ['template_id' => $theirs->id]);
        $this->expectError('not found', 'update_setusms_template', ['template_id' => $theirs->id, 'name' => 'x']);
        $this->expectError('not found', 'delete_setusms_template', ['template_id' => $theirs->id, 'confirm' => true]);

        // the MSG91 tools are untouched and still list only the MSG91 template
        $this->assertSame(['Gateway'], array_column($this->mcp('list_templates', ['channel' => 'sms'])['templates']->all(), 'name'));
        $this->assertSame(2, SetuSmsTemplate::count());
        $this->assertSame(1, SmsTemplate::count());
        $this->assertNotNull($mine->id);
    }

    public function test_a_template_can_be_previewed_for_a_lead_without_sending(): void
    {
        Http::fake();
        $t = $this->template('Hi', 'Hi ##contact_name##, ##contact_city## ##contact_phone##');
        $r = $this->mcp('preview_setusms_template', ['template_id' => $t->id, 'lead_id' => $this->lead->id, 'phone' => '+919000000001']);
        $this->assertSame('Hi Asha Patel, +919000000001', $r['text']);
        $this->assertSame(['contact_city'], $r['empty_placeholders']);
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- one lead, with a template

    public function test_send_lead_sms_can_use_a_setu_sms_template_filled_in_for_the_lead(): void
    {
        Http::fake(['sms.example.com/*' => Http::response(['message' => ['id' => 7, 'status' => 'queued', 'number' => '+919876543210'], 'duplicate' => false], 201)]);
        $t = $this->template('Hello', 'Hi ##contact_name##, call us on ##contact_phone##.');

        $r = $this->mcp('send_lead_sms', ['lead_id' => $this->lead->id, 'template_id' => $t->id]);
        $this->assertTrue($r['queued']);
        [[$url, $body]] = $this->posted();
        $this->assertSame('https://sms.example.com/api/crm/v1/lead/send', $url);
        $this->assertSame('Hi Asha Patel, call us on '.self::PHONE.'.', $body['text']);
        $this->assertSame($t->id, $body['template_id']);
        $this->assertSame($this->owner->id, $body['user_id']);
    }

    public function test_send_lead_sms_refuses_unusable_template_choices(): void
    {
        Http::fake();
        $gateway = $this->msg91Template('Gateway', 'Hello');
        $blank = $this->template('Blank', '##lead_value##');
        $t = $this->template('Hello', 'Hi');

        $this->expectError('not a Setu-SMS template', 'send_lead_sms', ['lead_id' => $this->lead->id, 'template_id' => $gateway->id + 5000]);
        $this->expectError('comes out empty', 'send_lead_sms', ['lead_id' => $this->lead->id, 'template_id' => $blank->id]);
        $this->expectError('not both', 'send_lead_sms', ['lead_id' => $this->lead->id, 'template_id' => $t->id, 'text' => 'Hi']);
        $this->expectError('text is required (or give a template_id)', 'send_lead_sms', ['lead_id' => $this->lead->id]);
        Http::assertNothingSent();
        $this->assertNotNull($gateway->id);
    }

    public function test_an_ai_off_lead_still_needs_a_person_for_a_template_send(): void
    {
        Http::fake();
        $t = $this->template('Hello', 'Hi');
        DB::table('leads')->where('id', $this->lead->id)->update(['ai_enabled' => false]);
        \App\Services\LeadAi::forget();
        $this->expectError('AI is switched OFF', 'send_lead_sms', ['lead_id' => $this->lead->id, 'template_id' => $t->id]);
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- a number that is not a lead

    public function test_a_bare_number_is_texted_from_the_chosen_employees_phone(): void
    {
        Http::fake(['sms.example.com/*' => Http::response(['queued' => true, 'duplicate' => false, 'message_id' => 31, 'status' => 'queued', 'number' => '+919000000009'], 201)]);

        $r = $this->mcp('send_sms_to_number', ['phone' => '+91 90000 00009', 'from_user_id' => $this->ravi->id, 'text' => ' Hello there ', 'name' => 'Meena']);
        $this->assertTrue($r['queued']);
        $this->assertSame(31, $r['sms_id']);
        [[$url, $body]] = $this->posted();
        $this->assertSame('https://sms.example.com/api/crm/v1/number/send', $url);
        $this->assertSame([$this->owner->id, $this->ravi->id, '+91 90000 00009', 'Hello there', 'Meena'], [$body['admin_id'], $body['user_id'], $body['phone'], $body['text'], $body['name']]);
        $this->assertSame(1, preg_match('/^mcp-number:[0-9a-f]{40}:\d{12}$/', $body['ref']));
    }

    public function test_a_number_send_with_a_template_fills_only_what_it_can_know(): void
    {
        Http::fake(['sms.example.com/*' => Http::response(['queued' => true, 'message_id' => 1], 201)]);
        $t = $this->template('Hi', 'Hi ##contact_name## (##contact_phone##) from ##contact_city##');

        $this->mcp('send_sms_to_number', ['phone' => '+919000000009', 'from_user_id' => $this->ravi->id, 'template_id' => $t->id, 'name' => 'Meena']);
        [[, $body]] = $this->posted();
        $this->assertSame('Hi Meena (+919000000009) from', $body['text']);
        $this->assertSame($t->id, $body['template_id']);
    }

    public function test_a_number_send_refuses_what_it_should(): void
    {
        Http::fake();
        $this->expectError('must be a phone number', 'send_sms_to_number', ['phone' => 'abc', 'from_user_id' => $this->ravi->id, 'text' => 'x']);
        $this->expectError('not a person of this company', 'send_sms_to_number', ['phone' => '+919000000009', 'from_user_id' => User::factory()->create()->id, 'text' => 'x']);
        $this->expectError('exactly one of text or template_id', 'send_sms_to_number', ['phone' => '+919000000009', 'from_user_id' => $this->ravi->id]);
        $this->expectError('exactly one of text or template_id', 'send_sms_to_number', ['phone' => '+919000000009', 'from_user_id' => $this->ravi->id, 'text' => 'x', 'template_id' => 1]);
        $this->expectError('not found', 'send_sms_to_number', ['phone' => '+919000000009', 'from_user_id' => $this->ravi->id, 'template_id' => 999999]);
        Http::assertNothingSent();
    }

    public function test_the_two_refusals_setu_sms_can_give_are_explained(): void
    {
        Http::fake(['sms.example.com/*' => Http::sequence()
            ->push(['message' => 'opted out', 'code' => 'opted_out_confirm'], 409)
            ->push(['message' => 'belongs to a lead', 'code' => 'is_lead', 'lead_id' => 55], 409)
            ->push(['message' => 'Your role may not send SMS.', 'code' => 'no_permission'], 403)]);
        $args = ['phone' => '+919000000009', 'from_user_id' => $this->ravi->id, 'text' => 'x'];
        $this->expectError('texted STOP', 'send_sms_to_number', $args);
        $this->expectError('saved on a lead (#55). Use send_lead_sms', 'send_sms_to_number', $args);
        $this->expectError('Your role may not send SMS.', 'send_sms_to_number', $args);
    }

    // ---------------------------------------------------------------- campaigns

    private function ai_off_lead(): Lead
    {
        $contact = \App\Models\Contact::create(['name' => 'Meena', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);
        \App\Models\ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => '+919888800077', 'type' => 'Personal']);
        $lead = Lead::create(['contact_id' => $contact->id, 'title' => 'AI off lead', 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id, 'admin_id' => $this->owner->id,
            'assigned_to' => $this->ravi->id, 'status' => 'open', 'priority' => 'medium']);
        DB::table('leads')->where('id', $lead->id)->update(['ai_enabled' => false]);
        \App\Services\LeadAi::forget();

        return $lead;
    }

    public function test_a_campaign_preview_leaves_ai_off_leads_out_unless_a_person_said_otherwise(): void
    {
        Http::fake(['sms.example.com/*' => Http::response(['count' => 1, 'too_many' => false, 'sample' => ['Seed order']], 200)]);
        $off = $this->ai_off_lead();

        $r = $this->mcp('preview_setusms_campaign', ['pipeline_id' => $this->pipeline->id, 'stage_ids' => [$this->stage->id], 'status' => 'open']);
        $this->assertSame(1, $r['count']);
        $this->assertStringContainsString('AI switch is off are left out', $r['note']);
        [[$url, $body]] = $this->posted();
        $this->assertSame('https://sms.example.com/api/crm/v1/campaign/preview', $url);
        $this->assertSame(['pipeline_id' => $this->pipeline->id, 'stage_ids' => [$this->stage->id], 'status' => 'open'], $body['filters']);
        $this->assertSame([$off->id], $body['exclude_lead_ids']);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['sms.example.com/*' => Http::response(['count' => 2, 'too_many' => false, 'sample' => []], 200)]);
        $this->mcp('preview_setusms_campaign', ['include_ai_off_leads' => true]);
        $this->assertArrayNotHasKey('exclude_lead_ids', $this->posted()[0][1]);
    }

    public function test_a_campaign_starts_only_with_the_confirmed_audience_size_and_a_template_or_a_message(): void
    {
        $t = $this->template('Offer', 'Hi ##contact_name##, new stock is in.');
        $base = ['name' => 'December offer', 'expected_count' => 1, 'confirm' => true, 'template_id' => $t->id];

        Http::fake();
        $this->expectError('confirm must be true', 'start_setusms_campaign', array_diff_key($base, ['confirm' => 1]));
        $this->expectError('exactly one of template_id or message', 'start_setusms_campaign', $base + ['message' => 'x']);
        $this->expectError('exactly one of template_id or message', 'start_setusms_campaign', array_diff_key($base, ['template_id' => 1]));
        $this->expectError('not found', 'start_setusms_campaign', ['template_id' => 99999] + $base);
        Http::assertNothingSent();

        // the audience is a different size now than the person was shown: nothing starts
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['sms.example.com/*' => Http::response(['count' => 4, 'too_many' => false, 'sample' => []], 200)]);
        $this->expectError('4 leads now', 'start_setusms_campaign', $base);
        $this->assertCount(1, $this->posted(), 'only the preview went out');

        // the same size: it starts, with the template's own text and the company/person
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['sms.example.com/*campaign/preview' => Http::response(['count' => 1, 'too_many' => false, 'sample' => []], 200),
            'sms.example.com/*campaign/start' => Http::response(['campaign' => ['id' => 12, 'name' => 'December offer', 'status' => 'preparing'], 'audience' => 1], 201)]);
        $r = $this->mcp('start_setusms_campaign', $base);
        $this->assertSame(12, $r['campaign']['id']);
        [, [$url, $body]] = $this->posted();
        $this->assertSame('https://sms.example.com/api/crm/v1/campaign/start', $url);
        $this->assertSame(['December offer', 'Hi ##contact_name##, new stock is in.', $t->id, $this->owner->id], [$body['name'], $body['message'], $body['template_id'], $body['user_id']]);
    }

    public function test_campaigns_are_listed_shown_and_stopped_only_with_confirmation(): void
    {
        Http::fake(['sms.example.com/*campaign/list' => Http::response(['campaigns' => [['id' => 3]]], 200),
            'sms.example.com/*campaign/show' => Http::response(['campaign' => ['id' => 3], 'progress' => ['sent' => 2]], 200),
            'sms.example.com/*campaign/cancel' => Http::response(['stopped' => 40, 'campaign' => ['id' => 3, 'status' => 'cancelled']], 200)]);

        $this->assertSame([['id' => 3]], $this->mcp('list_setusms_campaigns', ['limit' => 500])['campaigns']);
        $this->assertSame(50, $this->posted()[0][1]['limit'], 'the page size is capped');
        $this->assertSame(2, $this->mcp('get_setusms_campaign', ['campaign_id' => 3])['progress']['sent']);
        $this->expectError('confirm must be true', 'cancel_setusms_campaign', ['campaign_id' => 3]);
        $this->assertSame(40, $this->mcp('cancel_setusms_campaign', ['campaign_id' => 3, 'confirm' => true])['stopped']);
    }

    public function test_a_setu_sms_refusal_reaches_the_caller_in_words(): void
    {
        Http::fake(['*' => Http::response(['message' => 'That is 6000 leads. A campaign takes at most 5000; narrow it by stage or owner.', 'code' => 'invalid'], 422)]);
        $this->expectError('narrow it by stage or owner', 'preview_setusms_campaign', []);
    }

    // ---------------------------------------------------------------- the AI-by-SMS switches

    public function test_the_ai_settings_are_read_and_changed_and_auto_reply_needs_a_confirmation(): void
    {
        $this->template('Price', 'Rs 100');
        $r = $this->mcp('get_setusms_ai_settings');
        $this->assertSame([true, false, 2, 45, 30, 1], [$r['draft_enabled'], $r['auto_reply'], $r['auto_max_per_day'], $r['auto_delay_seconds'], $r['human_cooldown_minutes'], $r['setusms_templates_the_ai_may_use']]);

        $r = $this->mcp('update_setusms_ai_settings', ['draft_enabled' => false, 'auto_max_per_day' => 4, 'instructions' => ' Be polite. ']);
        $this->assertSame([false, false, 4, 'Be polite.'], [$r['draft_enabled'], $r['auto_reply'], $r['auto_max_per_day'], $r['instructions']]);
        $this->assertSame(1, SmsAiSettings::count());

        $this->expectError('lets the AI text customers by itself', 'update_setusms_ai_settings', ['auto_reply' => true]);
        $this->assertFalse(SmsAiSettings::forAdmin($this->owner->id)->auto_reply);
        $this->assertTrue($this->mcp('update_setusms_ai_settings', ['auto_reply' => true, 'confirm' => true])['auto_reply']);
        $this->assertFalse($this->mcp('update_setusms_ai_settings', ['auto_reply' => false])['auto_reply'], 'turning it off needs no confirmation');
        $this->assertNull($this->mcp('update_setusms_ai_settings', ['instructions' => ''])['instructions']);

        $this->expectError('between 0 and 10', 'update_setusms_ai_settings', ['auto_max_per_day' => 11]);
        $this->expectError('between 10 and 900', 'update_setusms_ai_settings', ['auto_delay_seconds' => 5]);
        $this->expectError('between 0 and 1440', 'update_setusms_ai_settings', ['human_cooldown_minutes' => 2000]);
    }

    // ---------------------------------------------------------------- what is on offer

    public function test_the_tools_are_listed_and_the_dangerous_ones_demand_a_confirmation(): void
    {
        $defs = collect(app(McpToolRegistry::class)->definitions())->keyBy('name');
        foreach (['list_setusms_templates', 'get_setusms_template', 'create_setusms_template', 'update_setusms_template', 'delete_setusms_template', 'preview_setusms_template',
            'send_sms_to_number', 'preview_setusms_campaign', 'start_setusms_campaign', 'list_setusms_campaigns', 'get_setusms_campaign', 'cancel_setusms_campaign',
            'get_setusms_ai_settings', 'update_setusms_ai_settings'] as $name) {
            $this->assertTrue($defs->has($name), $name);
        }
        $this->assertSame(['template_id', 'confirm'], $defs['delete_setusms_template']['inputSchema']['required']);
        $this->assertSame(['name', 'expected_count', 'confirm'], $defs['start_setusms_campaign']['inputSchema']['required']);
        $this->assertSame(['campaign_id', 'confirm'], $defs['cancel_setusms_campaign']['inputSchema']['required']);
        $this->assertSame(['lead_id'], $defs['send_lead_sms']['inputSchema']['required']);
        $this->assertArrayHasKey('template_id', $defs['send_lead_sms']['inputSchema']['properties']);
    }
}
