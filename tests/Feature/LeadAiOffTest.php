<?php

namespace Tests\Feature;

use App\Exceptions\McpToolException;
use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Services\LeadAi;
use App\Services\Mcp\McpToolRegistry;
use App\SetuPro\Services\Assistant;
use App\SetuPro\Services\LeadContext;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The per-lead AI switch means read-only AI: AI may read, summarise and update the CRM, but never writes to the
 * customer by itself. A message to an AI-off lead goes through MCP only with human_confirmed (a person's own text).
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test (the migrations do not run on sqlite).
 */
class LeadAiOffTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '919876500001';
    private const KEY = '9876500001';

    private User $admin;
    private Pipeline $pipeline;
    private PiplelineStages $stage;
    private WaLiteAccount $account;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Owner']);
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        $this->stage = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'New', 'position' => 1]);
        $this->account = WaLiteAccount::create([
            'admin_id' => $this->admin->id, 'name' => 'Sales phone', 'phone' => '919000000000', 'status' => 'connected', 'created_by' => $this->admin->id,
        ]);
    }

    // ------------------------------------------------------------------------------------ helpers

    private function lead(bool $aiOn, string $phone = self::PHONE): Lead
    {
        $this->n++;
        $contact = Contact::create(['name' => 'Ramesh '.$this->n, 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => '+'.$phone, 'type' => 'Personal']);
        $lead = Lead::create([
            'contact_id' => $contact->id, 'title' => 'Lead '.$this->n, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id,
            'admin_id' => $this->admin->id, 'status' => 'open', 'priority' => 'medium',
        ]);
        if (! $aiOn) {
            LeadAi::set($lead, false, $this->admin->id);
        }
        LeadAi::forget();

        return $lead;
    }

    private function chat(?Lead $lead, string $phone = self::PHONE): WaLiteChat
    {
        return WaLiteChat::create([
            'account_id' => $this->account->id, 'jid' => $phone.'@s.whatsapp.net', 'phone' => $phone, 'phone_key' => substr($phone, -10), 'lead_id' => $lead?->id,
        ]);
    }

    private function message(WaLiteChat $chat): WaLiteMessage
    {
        return WaLiteMessage::create([
            'account_id' => $this->account->id, 'chat_id' => $chat->id, 'wa_message_id' => 'wa'.++$this->n, 'from_me' => true, 'type' => 'text', 'body' => 'Hi', 'sent_at' => now(),
        ]);
    }

    private function refusal(string $tool, array $args, bool $confirmed = false): ?string
    {
        return LeadAi::mcpRefusal($tool, $args, $this->admin, $confirmed);
    }

    private function history(Lead $lead, string $action)
    {
        return LeadHistory::where('lead_id', $lead->id)->where('action', $action);
    }

    // ------------------------------------------------------------------------------------ customer messages

    public function test_a_message_tool_on_an_ai_off_lead_is_refused_and_logged(): void
    {
        $lead = $this->lead(false);

        $msg = $this->refusal('walite_send_to_lead', ['lead_id' => $lead->id, 'account_id' => $this->account->id, 'text' => 'Hello']);

        $this->assertNotNull($msg);
        $this->assertStringContainsString('human_confirmed', $msg);
        $this->assertSame(1, $this->history($lead, 'ai_blocked')->count(), 'the refusal is written to the lead timeline');
    }

    public function test_a_persons_own_message_goes_through_with_human_confirmed(): void
    {
        $lead = $this->lead(false);

        $this->assertNull($this->refusal('walite_send_to_lead', ['lead_id' => $lead->id, 'account_id' => $this->account->id, 'text' => 'Hello'], true));
        $this->assertSame(0, $this->history($lead, 'ai_blocked')->count());
        $this->assertSame(1, $this->history($lead, 'ai_off_person_message')->count(), 'the use of human_confirmed is on the timeline');
    }

    public function test_an_ai_on_lead_needs_no_confirmation(): void
    {
        $lead = $this->lead(true);

        $this->assertNull($this->refusal('walite_send_to_lead', ['lead_id' => $lead->id, 'account_id' => $this->account->id, 'text' => 'Hello']));
        $this->assertNull($this->refusal('whatsapp_send_session_reply', ['lead_id' => $lead->id, 'body' => 'Hello']));
        $this->assertSame(0, LeadHistory::where('lead_id', $lead->id)->count());
    }

    /** @dataProvider messageTools */
    public function test_every_message_tool_is_gated_for_an_ai_off_lead(string $tool, string $how): void
    {
        $lead = $this->lead(false);
        $chat = $this->chat($lead);
        $message = $this->message($chat);

        $args = match ($how) {
            'lead' => ['lead_id' => $lead->id],
            'phone' => ['phone' => '+91 98765 00001'],
            'chat' => ['chat_id' => $chat->id],
            'message' => ['message_id' => $message->id],
            'leads' => ['lead_ids' => [$lead->id]],
        };

        $this->assertNotNull($this->refusal($tool, $args), "{$tool} by {$how}");
        $this->assertNull($this->refusal($tool, $args, true), "{$tool} by {$how} with human_confirmed");
    }

    public static function messageTools(): array
    {
        return [
            'session reply by lead' => ['whatsapp_send_session_reply', 'lead'],
            'session reply by phone' => ['whatsapp_send_session_reply', 'phone'],
            'send to lead' => ['walite_send_to_lead', 'lead'],
            'send by chat' => ['walite_send_message', 'chat'],
            'send by phone' => ['walite_send_message', 'phone'],
            'edit message' => ['walite_edit_message', 'message'],
            'delete message' => ['walite_delete_message', 'message'],
            'run salesbot' => ['walite_run_salesbot', 'leads'],
        ];
    }

    public function test_a_number_is_matched_to_the_lead_through_the_contacts_saved_phone_too(): void
    {
        $this->lead(false);   // saved number only, no WhatsApp chat yet

        $this->assertNotNull($this->refusal('whatsapp_send_session_reply', ['phone' => '098765 00001', 'body' => 'Hi']));
        $this->assertNotNull($this->refusal('walite_send_message', ['phone' => self::PHONE, 'text' => 'Hi']));
    }

    public function test_a_chat_or_number_that_is_no_lead_is_not_gated(): void
    {
        $this->lead(false, '919000000099');                     // some other AI-off lead
        $chat = $this->chat(null, '919111111111');              // not linked to a lead

        $this->assertNull($this->refusal('walite_send_message', ['chat_id' => $chat->id, 'text' => 'Hi']));
        $this->assertNull($this->refusal('walite_send_message', ['phone' => '919111111111', 'text' => 'Hi']));
    }

    // ------------------------------------------------------------------------------------ what stays allowed

    public function test_reading_and_updating_the_crm_stay_allowed_for_an_ai_off_lead(): void
    {
        $lead = $this->lead(false);

        foreach (['get_lead', 'create_lead_note', 'update_lead', 'transfer_lead_stage', 'create_lead_followups', 'create_reminder',
            'create_lead_order', 'submit_call_report', 'create_lead_summary', 'create_lead_ai_card', 'change_leads_pipeline',
            'walite_list_lead_messages', 'list_lead_whatsapp_messages'] as $tool) {
            $this->assertNull($this->refusal($tool, ['lead_id' => $lead->id, 'lead_ids' => [$lead->id]]), $tool);
        }
        $this->assertNull($this->refusal('bulk_update_leads', ['action' => 'change_stage', 'lead_ids' => [$lead->id]]));
    }

    // ------------------------------------------------------------------------------------ deleting and switching on

    public function test_an_agent_may_not_delete_an_ai_off_lead_even_with_human_confirmed(): void
    {
        $lead = $this->lead(false);

        $this->assertNotNull($this->refusal('delete_lead', ['lead_id' => $lead->id], true));
        $this->assertNotNull($this->refusal('delete_contact', ['contact_id' => $lead->contact_id], true));
        $this->assertNotNull($this->refusal('bulk_update_leads', ['action' => 'delete', 'lead_ids' => [$lead->id], 'confirm' => true], true));
        $this->assertNull($this->refusal('delete_lead', ['lead_id' => $this->lead(true, '919222222222')->id]));
    }

    public function test_an_agent_cannot_switch_ai_back_on_but_can_switch_it_off(): void
    {
        $registry = app(McpToolRegistry::class);
        $off = $this->lead(false);
        $on = $this->lead(true, '919333333333');

        try {
            $registry->call('set_lead_ai', ['lead_id' => $off->id, 'enabled' => true], $this->admin);
            $this->fail('switching AI on through MCP should be refused');
        } catch (McpToolException $e) {
            $this->assertStringContainsString('Only a person can switch AI back on', $e->getMessage());
        }
        $this->assertFalse(LeadAi::enabled($off->id));

        $registry->call('set_lead_ai', ['lead_id' => $on->id, 'enabled' => false], $this->admin);
        LeadAi::forget();
        $this->assertFalse(LeadAi::enabled($on->id));
    }

    public function test_the_registry_applies_the_gate_and_the_confirmation_argument(): void
    {
        $registry = app(McpToolRegistry::class);
        $lead = $this->lead(false);

        try {
            $registry->call('walite_edit_message', ['message_id' => $this->message($this->chat($lead))->id, 'text' => 'x'], $this->admin);
            $this->fail('an AI-off lead should refuse an unconfirmed edit');
        } catch (McpToolException $e) {
            $this->assertStringContainsString('AI is switched OFF', $e->getMessage());
        }
    }

    public function test_message_tools_advertise_human_confirmed_and_others_do_not(): void
    {
        $tools = collect(app(McpToolRegistry::class)->definitions())->keyBy('name');

        foreach ([...LeadAi::MCP_MESSAGE_TOOLS, ...LeadAi::MCP_MULTI_LEAD_TOOLS] as $name) {
            $this->assertArrayHasKey(LeadAi::CONFIRM_ARG, (array) $tools[$name]['inputSchema']['properties'], $name);
        }
        $this->assertArrayNotHasKey(LeadAi::CONFIRM_ARG, (array) $tools['update_lead']['inputSchema']['properties']);
    }

    // ------------------------------------------------------------------------------------ Setu AI

    public function test_setu_ai_drops_suggested_actions_on_an_ai_off_lead_only(): void
    {
        $off = $this->lead(false);
        $on = $this->lead(true, '919444444444');
        $actions = fn (Lead $l) => [
            ['type' => 'add_note', 'lead_id' => $l->id, 'text' => 'Call back'],
            ['type' => 'whatsapp_draft', 'lead_id' => $l->id, 'text' => 'Hello'],
        ];

        $this->assertSame([], Assistant::cleanActions($actions($off), $this->admin));
        $this->assertCount(2, Assistant::cleanActions($actions($on), $this->admin));
    }

    public function test_the_lead_context_tells_the_model_the_lead_is_read_only(): void
    {
        $this->assertStringContainsString('AI SWITCH: OFF', LeadContext::text($this->lead(false)->id));
        $this->assertStringNotContainsString('AI SWITCH: OFF', LeadContext::text($this->lead(true, '919555555555')->id));
    }

    // ------------------------------------------------------------------------------------ the timeline note

    public function test_the_same_blocked_note_is_written_once_in_the_dedupe_window(): void
    {
        $lead = $this->lead(false);

        foreach (range(1, 4) as $i) {
            LeadAi::logBlocked($lead->id, 'AI blocked: AI auto-reply not sent because AI is off for this lead', [], 30);
        }

        $this->assertSame(1, $this->history($lead, 'ai_blocked')->count());
    }
}
