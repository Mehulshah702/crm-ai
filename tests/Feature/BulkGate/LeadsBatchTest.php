<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\Leads\LeadBatch;
use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bulk gate step 5: get_leads_batch. */
class LeadsBatchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pipeline $pipeline;

    private PiplelineStages $stage;

    private WaLiteAccount $number;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create(['name' => 'Unicrop Test']);
        $this->admin->assignRole('Admin');
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'created_by' => $this->admin->id, 'admin_id' => $this->admin->id]);
        $this->stage = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'New', 'position' => 1]);
        $this->number = WaLiteAccount::create(['admin_id' => $this->admin->id, 'name' => 'Sales 1', 'phone' => '919800000000']);
        config(['mcp.master_token' => 'test-master', 'mcp.connections.main.token' => 'test-master']);
    }

    private function lead(string $title, ?User $company = null): Lead
    {
        $company ??= $this->admin;
        $c = Contact::create(['name' => $title, 'admin_id' => $company->id, 'created_by' => $company->id, 'city' => 'Surat', 'pan_no' => 'ABCDE1234F']);
        ContactCompanyPhone::create(['contact_id' => $c->id, 'phone' => '9198000'.str_pad((string) $c->id, 5, '0', STR_PAD_LEFT)]);

        return Lead::create(['contact_id' => $c->id, 'title' => $title, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id,
            'status' => 'open', 'admin_id' => $company->id, 'assigned_to' => $company->id]);
    }

    /** A lead with 3 notes, 2 follow-ups, 2 WhatsApp Lite and 1 WhatsApp messages. */
    private function busyLead(string $title): Lead
    {
        $lead = $this->lead($title);
        foreach (['first', 'second', 'third'] as $i => $text) {
            $n = Notes::create(['lead_id' => $lead->id, 'created_by' => $this->admin->id, 'note' => "{$title} {$text}"]);
        }
        Followup::create(['lead_id' => $lead->id, 'stage_id' => $this->stage->id, 'type' => 'call', 'title' => 'Done one',
            'followup_date' => now()->addDays(5), 'status' => 'completed', 'priority' => 'medium']);
        Followup::create(['lead_id' => $lead->id, 'stage_id' => $this->stage->id, 'type' => 'call', 'title' => 'Call back',
            'followup_date' => now()->addDay(), 'status' => 'pending', 'priority' => 'high']);
        $chat = WaLiteChat::create(['account_id' => $this->number->id, 'jid' => $lead->id.'@s.whatsapp.net', 'phone' => '91'.$lead->id, 'name' => $title, 'lead_id' => $lead->id]);
        WaLiteMessage::create(['account_id' => $this->number->id, 'chat_id' => $chat->id, 'wa_message_id' => 'L'.$lead->id.'a', 'from_me' => false, 'type' => 'text', 'body' => 'oldest', 'sent_at' => now()->subHours(3)]);
        WaLiteMessage::create(['account_id' => $this->number->id, 'chat_id' => $chat->id, 'wa_message_id' => 'L'.$lead->id.'b', 'from_me' => true, 'type' => 'text', 'body' => 'newest', 'sent_at' => now()->subMinutes(5)]);
        WhatsappMessage::create(['admin_id' => $this->admin->id, 'lead_id' => $lead->id, 'phone' => '91'.$lead->id, 'direction' => 'outbound', 'body' => 'middle', 'status' => 'sent', 'sent_at' => now()->subHour()]);

        return $lead;
    }

    private function mcp(string $tool, array $args): array
    {
        return $this->withToken('test-master')->postJson('/api/mcp/main', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => ['admin_email' => $this->admin->email] + $args],
        ])->assertOk()->json('result');
    }

    public function test_each_lead_has_its_contact_notes_messages_and_followups(): void
    {
        $lead = $this->busyLead('Ravi');
        $res = $this->mcp('get_leads_batch', ['lead_ids' => [$lead->id]]);
        $this->assertFalse($res['isError'], json_encode($res));
        $row = $res['structuredContent']['leads'][0];

        $this->assertSame(['lead', 'contact', 'notes', 'last_messages', 'followups'], array_keys($row));
        $this->assertSame('Surat', $row['contact']['city']);
        $this->assertArrayNotHasKey('pan_no', $row['contact']);
        $this->assertSame(['Ravi third', 'Ravi second', 'Ravi first'], array_column($row['notes'], 'note'));
        $this->assertSame('Unicrop Test', $row['notes'][0]['created_by']['name']);
        $this->assertSame(['newest', 'middle', 'oldest'], array_column($row['last_messages'], 'body'));
        $this->assertSame(['walite', 'whatsapp', 'walite'], array_column($row['last_messages'], 'channel'));
        $this->assertSame([$lead->id], array_unique(array_column($row['last_messages'], 'lead_id')));
        $this->assertSame(['Call back', 'Done one'], array_column($row['followups'], 'title'), 'open follow-ups first');
        $this->assertSame([], $res['structuredContent']['missing_ids']);
    }

    public function test_the_lead_block_is_exactly_get_leads_shape(): void
    {
        $lead = $this->busyLead('Ravi');
        $one = $this->mcp('get_lead', ['lead_id' => $lead->id])['structuredContent'];
        unset($one['recent_notes'], $one['recent_activity']);

        $batch = $this->mcp('get_leads_batch', ['lead_ids' => [$lead->id], 'include' => []])['structuredContent']['leads'][0];
        $this->assertSame(['lead'], array_keys($batch));
        $this->assertSame($one, $batch['lead']);
    }

    public function test_per_lead_limit_include_and_order(): void
    {
        $a = $this->busyLead('A');
        $b = $this->busyLead('B');

        $res = LeadBatch::read($this->admin->id, [$b->id, $a->id], ['notes'], 2);
        $this->assertSame([$b->id, $a->id], array_map(fn ($r) => $r['lead']['id'], $res['leads']));
        $this->assertSame(['lead', 'notes'], array_keys($res['leads'][0]));
        $this->assertSame(['B third', 'B second'], array_column($res['leads'][0]['notes'], 'note'));
        $this->assertSame(['A third', 'A second'], array_column($res['leads'][1]['notes'], 'note'));
    }

    public function test_other_companies_deleted_and_unknown_ids_are_missing(): void
    {
        $mine = $this->lead('Mine');
        $other = User::factory()->create();
        $theirs = $this->lead('Theirs', $other);
        $gone = $this->lead('Gone');
        $gone->delete();

        $res = LeadBatch::read($this->admin->id, [$mine->id, $theirs->id, $gone->id, 987654, $mine->id]);
        $this->assertSame([$mine->id], array_map(fn ($r) => $r['lead']['id'], $res['leads']), 'duplicates collapse');
        $this->assertEqualsCanonicalizing([$theirs->id, $gone->id, 987654], $res['missing_ids']);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_leads(): void
    {
        $one = [$this->busyLead('Solo')->id];
        $many = [];
        for ($i = 0; $i < 30; $i++) {
            $many[] = $this->busyLead("L{$i}")->id;
        }

        $count = function (array $ids) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $res = LeadBatch::read($this->admin->id, $ids);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertCount(count($ids), $res['leads']);

            return $n;
        };

        $this->assertSame($count($one), $count($many));
        $this->assertLessThanOrEqual(12, $count($many));
    }

    public function test_bad_calls_are_refused_clearly(): void
    {
        $tooMany = range(1, 101);
        $this->assertStringContainsString('At most 100', $this->mcp('get_leads_batch', ['lead_ids' => $tooMany])['content'][0]['text']);
        $this->assertTrue($this->mcp('get_leads_batch', ['lead_ids' => []])['isError']);
        $this->assertTrue($this->mcp('get_leads_batch', ['lead_ids' => [1], 'include' => ['orders']])['isError']);
        $this->assertTrue($this->mcp('get_leads_batch', ['lead_ids' => [1], 'per_lead_limit' => 51])['isError']);
        $this->assertTrue($this->mcp('get_leads_batch', ['lead_ids' => ['abc']])['isError']);
    }

    public function test_it_is_listed_and_the_existing_lead_tools_are_unchanged(): void
    {
        $tools = collect($this->withToken('test-master')->postJson('/api/mcp/main', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'))->keyBy('name');
        $this->assertTrue($tools->has('get_leads_batch'));
        $this->assertSame(['lead_id', 'admin_email'], array_keys($tools['get_lead']['inputSchema']['properties']));
    }
}
