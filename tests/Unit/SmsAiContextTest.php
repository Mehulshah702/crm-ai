<?php

namespace Tests\Unit;

use App\Exceptions\McpToolException;
use App\Models\LeadHistory;
use App\Models\User;
use App\Services\LeadAi;
use App\Services\Mcp\McpToolRegistry;
use App\SetuPro\Services\LeadContext;
use App\SetuSms\SmsFacts;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Phase "AI and agents see SMS": the lead's SMS conversation reaches the Summary tab, the AI's context (Setu AI, Ai Lead Card, nudges) and the MCP tools, and an MCP
 * agent cannot text a lead whose AI switch is off.
 * Setu-SMS has its OWN database: the conversation is ASKED for (the signed lead/conversation call, faked here with Http::fake), never read from tables.
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SmsAiContextTest.php
 */
class SmsAiContextTest extends MessengerTestCase
{
    /** @var array<int, list<array>> lead id => the messages Setu-SMS would answer with (oldest first) */
    private array $conv = [];

    protected function setUp(): void
    {
        parent::setUp();
        SmsFacts::forget();
        // Setu-SMS answers lead/conversation for whichever lead is asked about (history imports are never in its answer, failed messages are)
        Http::fake(['sms.example.com/*' => function ($request) {
            $leadId = (int) json_decode($request->body(), true)['lead_id'];

            return Http::response($this->conversation(['lead_id' => $leadId, 'messages' => $this->conv[$leadId] ?? []]));
        }]);
    }

    private function sms(string $dir, string $body, string $status = 'received', string $source = 'manual', ?int $by = null, bool $history = false, ?int $leadId = null, ?string $at = null): int
    {
        $leadId ??= $this->lead->id;
        if ($history) {
            return 0;   // the phone's imported history is not part of the conversation Setu-SMS answers with
        }
        $n = count($this->conv[$leadId] ?? []);
        $id = 100 + $n;
        $this->conv[$leadId][] = ['id' => $id, 'direction' => $dir, 'body' => $body, 'status' => $status, 'source' => $source, 'sent_by_user_id' => $by,
            'time' => ($at ? \Illuminate\Support\Carbon::parse($at) : now()->subMinutes(10 - $n))->toIso8601String()];
        SmsFacts::forget();
        \Illuminate\Support\Facades\Cache::flush();   // a fresh answer for the next question

        return $id;
    }

    // ---------------------------------------------------------------- what the AI reads

    public function test_the_ai_reads_the_whole_sms_conversation_with_who_wrote_each_message(): void
    {
        $this->sms('in', 'What is the price of wheat seed?');
        $this->sms('out', 'It is Rs 100 per kg.', 'delivered', 'manual', $this->ravi->id);
        $this->sms('out', 'We deliver in 3 days.', 'sent', 'ai');
        $this->sms('out', 'Your order is ready.', 'sent', 'stage_rule');
        $this->sms('out', 'Typed on the phone itself', 'sent', 'phone', null);
        $this->sms('out', 'Waiting for the phone', 'queued', 'manual', $this->ravi->id);
        $this->sms('out', 'This one failed', 'failed', 'manual', $this->ravi->id);              // never reached the customer
        $this->sms('in', 'Imported from the phone long ago', 'received', 'manual', null, true);  // history, not conversation

        $text = LeadContext::text($this->lead->id);
        $this->assertStringContainsString('SMS from customer: What is the price of wheat seed?', $text);
        $this->assertStringContainsString('SMS from us (Ravi): It is Rs 100 per kg.', $text);
        $this->assertStringContainsString('SMS from us (AI auto-reply): We deliver in 3 days.', $text);
        $this->assertStringContainsString('SMS from us (stage rule): Your order is ready.', $text);
        $this->assertStringContainsString("SMS from us (typed on the employee's phone): Typed on the phone itself", $text);
        $this->assertStringContainsString('[not delivered to the phone yet]', $text);
        $this->assertStringNotContainsString('This one failed', $text);
        $this->assertStringNotContainsString('Imported from the phone long ago', $text);
    }

    public function test_a_person_is_named_when_setu_sms_names_them_and_is_just_a_person_when_it_does_not(): void
    {
        $this->sms('out', 'Named by Setu-SMS', 'sent', 'manual', $this->ravi->id);
        $this->conv[$this->lead->id][] = ['id' => 300, 'direction' => 'out', 'body' => 'No author in the answer', 'status' => 'sent', 'source' => 'manual', 'time' => now()->toIso8601String()];
        SmsFacts::forget();

        $text = LeadContext::text($this->lead->id);
        $this->assertStringContainsString('SMS from us (Ravi): Named by Setu-SMS', $text);
        $this->assertStringContainsString('SMS from us (a person): No author in the answer', $text);
    }

    public function test_the_one_line_timeline_rows_are_not_repeated_next_to_the_full_conversation(): void
    {
        $this->sms('in', 'What is the price?');
        LeadHistory::create(['lead_id' => $this->lead->id, 'user_id' => $this->ravi->id, 'action' => 'SMS Received', 'description' => 'SMS from Asha on Ravi\'s phone: What is the price?']);
        LeadHistory::create(['lead_id' => $this->lead->id, 'user_id' => $this->ravi->id, 'action' => 'SMS Sent', 'description' => 'SMS to Asha from Ravi\'s phone: Rs 100']);
        LeadHistory::create(['lead_id' => $this->lead->id, 'user_id' => $this->ravi->id, 'action' => 'SMS Sent (Stage Rule)', 'description' => 'Successfully dispatched SMS template "Welcome" to 1 number(s).']);

        $text = LeadContext::text($this->lead->id);
        $this->assertSame(1, substr_count($text, 'What is the price?'));
        $this->assertStringNotContainsString('SMS Received:', $text);
        $this->assertStringNotContainsString('SMS Sent:', $text);
        $this->assertStringContainsString('SMS Sent (Stage Rule)', $text, 'a gateway SMS (MSG91) has no conversation: its row stays');
    }

    public function test_when_setu_sms_cannot_be_asked_the_one_line_rows_stay_and_nobody_waits_for_it_again(): void
    {
        Http::swap(new Factory);   // a second Http::fake() would MERGE with the one of setUp (the first stub wins)
        Http::fake(['sms.example.com/*' => Http::response(['message' => 'down'], 503)]);
        LeadHistory::create(['lead_id' => $this->lead->id, 'user_id' => $this->ravi->id, 'action' => 'SMS Received', 'description' => 'SMS from Asha: What is the price?']);

        $text = LeadContext::text($this->lead->id);
        $this->assertStringContainsString('SMS Received: SMS from Asha: What is the price?', $text, 'the conversation could not be fetched: the timeline row is all there is');
        $this->assertNull(SmsFacts::stats($this->lead->id));

        // for the next 30 seconds nothing asks again, for any lead
        $before = count(Http::recorded());
        SmsFacts::forget();
        LeadContext::text($this->lead->id);
        $this->assertCount($before, Http::recorded());
    }

    public function test_only_this_leads_conversation_is_read_and_without_setu_sms_nothing_changes(): void
    {
        $contact2 = \App\Models\Contact::create(['name' => 'Someone Else', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);
        \App\Models\ContactCompanyPhone::create(['contact_id' => $contact2->id, 'phone' => '+919811122233', 'type' => 'Personal']);
        $otherLead = \App\Models\Lead::create(['contact_id' => $contact2->id, 'title' => 'Other', 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id, 'admin_id' => $this->owner->id, 'status' => 'open', 'priority' => 'low']);
        $this->sms('in', 'Hello from the first lead');
        $this->sms('in', 'Hello from ANOTHER lead', 'received', 'manual', null, false, $otherLead->id);

        $this->assertStringContainsString('Hello from the first lead', LeadContext::text($this->lead->id));
        $this->assertStringNotContainsString('Hello from ANOTHER lead', LeadContext::text($this->lead->id));

        // the link off: nothing is asked and nothing is added
        config(['services.setu_sms.url' => '', 'services.setu_sms.secret' => '']);
        SmsFacts::forget();
        $this->assertFalse(SmsFacts::available());
        $this->assertNull(SmsFacts::stats($this->lead->id));
        $this->assertSame([], SmsFacts::lines($this->lead->id));
    }

    public function test_the_summary_tab_counts_the_sms_and_shows_the_latest(): void
    {
        $this->owner->givePermissionTo('lead.view');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner)->getJson('/leads/'.$this->lead->id.'/summary')->assertOk()->assertJsonPath('summary.sms', null);   // no conversation: nothing added

        $this->sms('in', 'What is the price?');
        $this->sms('out', 'Rs 100 per kg', 'delivered', 'manual', $this->ravi->id);
        $this->sms('in', 'Thanks, I will order');
        $this->sms('out', 'Not delivered', 'failed', 'manual', $this->ravi->id);

        $r = $this->actingAs($this->owner)->getJson('/leads/'.$this->lead->id.'/summary')->assertOk();
        $this->assertSame(['received' => 2, 'sent' => 1], ['received' => $r->json('summary.sms.received'), 'sent' => $r->json('summary.sms.sent')]);
        $this->assertSame('received', $r->json('summary.sms.last.direction'));
        $this->assertSame('Thanks, I will order', $r->json('summary.sms.last.text'));
        $this->assertStringContainsString('3 SMS (2 received, 1 sent).', $r->json('summary.narrative'));
    }

    public function test_the_conversation_is_asked_once_a_minute_per_lead_not_for_every_question(): void
    {
        $this->sms('in', 'What is the price?');
        LeadContext::text($this->lead->id);
        SmsFacts::stats($this->lead->id);
        SmsFacts::forget();   // a new request
        SmsFacts::lines($this->lead->id);
        Http::assertSentCount(1);
    }

    public function test_the_conversation_is_never_read_from_setu_smss_tables(): void
    {
        // Setu-SMS has its own database: no file of this application may query its tables
        $bad = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = file_get_contents($file->getPathname());
            if (preg_match("/(table|from|join|into|update|delete)\\s*\\(?\\s*['\"`]sms_(messages|threads|devices|optouts|excluded_numbers|campaigns)\\b/i", $code)
                || preg_match('/hasTable\\(\\s*[\'"]sms_(messages|threads|devices|optouts)/', $code)) {
                $bad[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }
        $this->assertSame([], $bad, 'These files query Setu-SMS tables directly: ask Setu-SMS (SetuSms::conversation) instead');
    }

    // ---------------------------------------------------------------- MCP

    public function test_an_agent_reads_the_conversation_through_setu_sms(): void
    {
        Http::swap(new Factory);   // a second Http::fake() would MERGE with the one of setUp (the first stub wins)
        \Illuminate\Support\Carbon::setTestNow(now()->startOfSecond());   // the fake answer and the assertion both read now(): a second ticking between them made this test flaky
        Http::fake(['sms.example.com/*' => Http::response($this->conversation(['opted_out' => true, 'last_human_out_at' => '2026-12-01T10:00:00+05:30']))]);

        $r = app(McpToolRegistry::class)->call('list_lead_sms_messages', ['lead_id' => $this->lead->id, 'limit' => 5], $this->owner);
        $this->assertSame($this->lead->id, $r['lead_id']);
        $this->assertTrue($r['opted_out']);
        $this->assertSame('2026-12-01T10:00:00+05:30', $r['last_human_out_at']);
        $this->assertSame([['id' => 5, 'direction' => 'received', 'text' => 'What is the price?', 'at' => now()->toIso8601String(), 'source' => 'manual', 'status' => 'received']], $r['messages']);
        Http::assertSent(fn ($q) => str_ends_with($q->url(), '/crm/v1/lead/conversation') && json_decode($q->body(), true)['limit'] === 5);
    }

    public function test_an_agent_texts_a_lead_with_ai_on_and_it_is_written_on_the_timeline(): void
    {
        Http::swap(new Factory);   // a second Http::fake() would MERGE with the one of setUp (the first stub wins)
        Http::fake(['sms.example.com/*' => Http::response(['message' => ['id' => 9, 'status' => 'queued', 'number' => self::PHONE], 'warning' => null, 'duplicate' => false], 201)]);

        $r = app(McpToolRegistry::class)->call('send_lead_sms', ['lead_id' => $this->lead->id, 'text' => '  Your order ships today.  '], $this->owner);
        $this->assertSame(['queued' => true, 'duplicate' => false, 'sms_id' => 9, 'status' => 'queued', 'to' => self::PHONE, 'warning' => null], $r);
        Http::assertSent(function ($q) {
            $b = json_decode($q->body(), true);

            return str_ends_with($q->url(), '/crm/v1/lead/send') && $b['text'] === 'Your order ships today.' && $b['lead_id'] === $this->lead->id && $b['user_id'] === $this->owner->id && str_starts_with($b['ref'], 'mcp:');
        });
        $this->assertSame(1, LeadHistory::where('lead_id', $this->lead->id)->where('action', 'sms_queued_mcp')->count());
    }

    public function test_an_agent_cannot_text_a_lead_whose_ai_is_off_unless_a_person_dictated_it(): void
    {
        Http::swap(new Factory);   // a second Http::fake() would MERGE with the one of setUp (the first stub wins)
        Http::fake(['sms.example.com/*' => Http::response(['message' => ['id' => 9, 'status' => 'queued'], 'warning' => null, 'duplicate' => false], 201)]);
        DB::table('leads')->where('id', $this->lead->id)->update(['ai_enabled' => false]);
        LeadAi::forget();
        $registry = app(McpToolRegistry::class);

        try {
            $registry->call('send_lead_sms', ['lead_id' => $this->lead->id, 'text' => 'I decided to write this'], $this->owner);
            $this->fail('AI is off for this lead: an agent may not message it by itself');
        } catch (McpToolException $e) {
            $this->assertStringContainsString('human_confirmed', $e->getMessage());
        }
        Http::assertNothingSent();
        $this->assertSame(1, LeadHistory::where('lead_id', $this->lead->id)->where('action', 'ai_blocked')->count());

        // a person dictated it
        $registry->call('send_lead_sms', ['lead_id' => $this->lead->id, 'text' => 'The owner told me to send this', 'human_confirmed' => true], $this->owner);
        Http::assertSentCount(1);
        $this->assertSame(1, LeadHistory::where('lead_id', $this->lead->id)->where('action', 'ai_off_person_message')->count(), 'the use of human_confirmed is on the timeline');

        // reading is always fine
        Http::swap(new Factory);
        Http::fake(['sms.example.com/*' => Http::response($this->conversation())]);
        $registry->call('list_lead_sms_messages', ['lead_id' => $this->lead->id], $this->owner);
    }

    public function test_the_agents_sms_tools_are_advertised_and_the_send_tool_asks_for_human_confirmed(): void
    {
        $defs = collect(app(McpToolRegistry::class)->definitions())->keyBy('name');
        $this->assertTrue($defs->has('list_lead_sms_messages'));
        $this->assertTrue($defs->has('send_lead_sms'));
        $this->assertArrayHasKey('human_confirmed', $defs['send_lead_sms']['inputSchema']['properties']);
        $this->assertArrayNotHasKey('human_confirmed', $defs['list_lead_sms_messages']['inputSchema']['properties']);
        $this->assertSame(['lead_id'], $defs['send_lead_sms']['inputSchema']['required'], 'text or template_id: the tool checks which');
    }

    public function test_an_agent_is_refused_a_foreign_lead_an_empty_text_and_a_down_setu_sms(): void
    {
        Http::swap(new Factory);   // a second Http::fake() would MERGE with the one of setUp (the first stub wins)
        Http::fake(['sms.example.com/*' => Http::response(['message' => 'Setu-SMS is down', 'code' => 'x'], 503)]);
        $registry = app(McpToolRegistry::class);
        $other = User::factory()->create(['name' => 'Another company']);

        foreach ([[$this->owner, ['lead_id' => 999999, 'text' => 'Hi'], 'was not found'], [$other, ['lead_id' => $this->lead->id, 'text' => 'Hi'], 'was not found'],
            [$this->owner, ['lead_id' => $this->lead->id, 'text' => '   '], 'text is required'], [$this->owner, ['lead_id' => $this->lead->id, 'text' => 'Hi'], 'down']] as [$who, $args, $why]) {
            try {
                $registry->call('send_lead_sms', $args, $who);
                $this->fail('should have been refused: '.$why);
            } catch (McpToolException $e) {
                $this->assertStringContainsString($why, $e->getMessage());
            }
        }
        $this->assertSame(0, LeadHistory::where('action', 'sms_queued_mcp')->count());
    }
}
