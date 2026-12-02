<?php

namespace Tests\Unit;

use App\Exceptions\McpToolException;
use App\Models\LeadHistory;
use App\Models\User;
use App\Services\LeadAi;
use App\Services\Mcp\McpToolRegistry;
use App\SetuPro\Services\LeadContext;
use App\SetuSms\SmsFacts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Phase "AI and agents see SMS": the lead's SMS conversation reaches the Summary tab, the AI's context (Setu AI, Ai Lead Card, nudges) and the MCP tools, and an MCP
 * agent cannot text a lead whose AI switch is off.
 * Setu-SMS' tables live in the same database on a real install; here minimal copies are created (through a second connection, so the test's own transaction survives).
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SmsAiContextTest.php
 */
class SmsAiContextTest extends MessengerTestCase
{
    private static bool $siteTables = false;

    protected function setUp(): void
    {
        parent::setUp();
        if ($this->ensureSiteTables()) {
            $this->seedCompany();   // the transaction was restarted, which took the company seeded a moment ago with it
        }
        SmsFacts::forget();
        DB::table('sms_messages')->delete();
        DB::table('sms_threads')->delete();
    }

    /** CREATE TABLE IF NOT EXISTS on its own connection: DDL on the test's connection would commit its transaction. */
    private function ensureSiteTables(): bool
    {
        if (self::$siteTables) {
            return false;
        }
        $c = config('database.connections.'.config('database.default'));
        $pdo = new \PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4", $c['username'], $c['password']);
        $pdo->exec('CREATE TABLE IF NOT EXISTS sms_threads (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id BIGINT UNSIGNED NOT NULL, device_id BIGINT UNSIGNED NULL, user_id BIGINT UNSIGNED NULL,
            phone VARCHAR(20) NOT NULL, phone_key VARCHAR(10) NOT NULL, name VARCHAR(190) NULL, lead_id BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS sms_messages (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id BIGINT UNSIGNED NOT NULL, thread_id BIGINT UNSIGNED NOT NULL, direction VARCHAR(3) NOT NULL,
            body TEXT NOT NULL, status VARCHAR(12) NOT NULL, source VARCHAR(20) NOT NULL DEFAULT \'manual\', sent_by_user_id BIGINT UNSIGNED NULL, is_history TINYINT(1) NOT NULL DEFAULT 0,
            sent_at TIMESTAMP NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL)');
        self::$siteTables = true;
        // the test's transaction began before these tables existed: restart it (MySQL error 1412 otherwise)
        DB::connection()->rollBack();
        DB::connection()->beginTransaction();

        return true;
    }

    private int $thread = 0;

    private function sms(string $dir, string $body, string $status = 'received', string $source = 'manual', ?int $by = null, bool $history = false, ?int $leadId = null, ?string $at = null): int
    {
        $this->thread = $this->thread ?: DB::table('sms_threads')->insertGetId(['admin_id' => $this->owner->id, 'phone' => '919876543210', 'phone_key' => '9876543210', 'lead_id' => $leadId ?? $this->lead->id]);
        $at ??= now()->subMinutes(10 - DB::table('sms_messages')->count())->toDateTimeString();

        return DB::table('sms_messages')->insertGetId(['admin_id' => $this->owner->id, 'thread_id' => $this->thread, 'direction' => $dir, 'body' => $body, 'status' => $status, 'source' => $source,
            'sent_by_user_id' => $by, 'is_history' => $history, 'sent_at' => $at, 'created_at' => $at]);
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

    public function test_only_this_leads_conversation_is_read_and_without_setu_sms_nothing_changes(): void
    {
        $contact2 = \App\Models\Contact::create(['name' => 'Someone Else', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);
        \App\Models\ContactCompanyPhone::create(['contact_id' => $contact2->id, 'phone' => '+919811122233', 'type' => 'Personal']);
        $otherLead = \App\Models\Lead::create(['contact_id' => $contact2->id, 'title' => 'Other', 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id, 'admin_id' => $this->owner->id, 'status' => 'open', 'priority' => 'low']);
        $this->sms('in', 'Hello from the first lead');
        $this->thread = 0;
        $this->sms('in', 'Hello from ANOTHER lead', 'received', 'manual', null, false, $otherLead->id);

        $this->assertStringContainsString('Hello from the first lead', LeadContext::text($this->lead->id));
        $this->assertStringNotContainsString('Hello from ANOTHER lead', LeadContext::text($this->lead->id));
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

    // ---------------------------------------------------------------- MCP

    public function test_an_agent_reads_the_conversation_through_setu_sms(): void
    {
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
        $this->assertSame(['lead_id', 'text'], $defs['send_lead_sms']['inputSchema']['required']);
    }

    public function test_an_agent_is_refused_a_foreign_lead_an_empty_text_and_a_down_setu_sms(): void
    {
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
