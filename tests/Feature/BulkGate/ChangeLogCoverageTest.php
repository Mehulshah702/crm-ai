<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\Changes\ChangeEvent;
use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Changes\Raw;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Services\Webhooks\WaLiteWebhooks;
use App\SetuPro\Services\Calls;
use App\WaLite\Automation\Engine;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Bulk gate step 3: calls, WhatsApp Lite, and writes that bypass the model events. */
class ChangeLogCoverageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pipeline $pipeline;

    private PiplelineStages $new;

    private PiplelineStages $demo;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Origin::reset();
        ChangeLog::reset();
        ChangeEvent::forgetAccounts();

        $this->admin = User::factory()->create(['name' => 'Unicrop Test']);
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'created_by' => $this->admin->id, 'admin_id' => $this->admin->id]);
        $this->new = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'New', 'position' => 1]);
        $this->demo = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'Demo', 'position' => 2]);

        config(['bulkgate.flags.change_log' => true]);
        Flags::set($this->admin->id, 'change_log.enabled', true);
    }

    protected function tearDown(): void
    {
        Origin::reset();
        ChangeLog::reset();
        parent::tearDown();
    }

    private function lead(string $title = 'Ravi'): Lead
    {
        $c = Contact::create(['name' => $title, 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);

        return Lead::create(['contact_id' => $c->id, 'title' => $title, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->new->id,
            'status' => 'open', 'admin_id' => $this->admin->id, 'assigned_to' => $this->admin->id]);
    }

    private function types(string $subject, int $id): array
    {
        return ChangeEvent::where('subject_type', $subject)->where('subject_id', $id)->orderBy('id')->pluck('event_type')->all();
    }

    private function last(string $type): ChangeEvent
    {
        return ChangeEvent::where('event_type', $type)->orderByDesc('id')->firstOrFail();
    }

    /* ---------------- calls ---------------- */

    public function test_a_callyzer_call_card_is_call_logged(): void
    {
        $lead = $this->lead();
        $card = LeadHistory::create(['lead_id' => $lead->id, 'user_id' => $this->admin->id, 'action' => 'call_answered', 'description' => 'Outgoing call, 2m 5s',
            'meta' => ['call_type' => 'outgoing', 'direction' => 'outgoing', 'call_duration' => 125, 'customer_number' => '919800000001',
                'callyzer_id' => 'cz-77', 'recording_url' => 'https://rec.example.com/77.mp3']]);

        $e = $this->last('call.logged');
        $this->assertSame(['call', $card->id, $lead->id], [$e->subject_type, $e->subject_id, $e->lead_id]);
        $call = $e->payload['call'];
        $this->assertSame('callyzer', $call['source']);
        $this->assertSame('outbound', $call['direction']);
        $this->assertSame('answered', $call['status']);
        $this->assertSame(125, $call['duration_sec']);
        $this->assertSame('919800000001', $call['phone']);
        $this->assertSame('https://rec.example.com/77.mp3', $call['recording_url']);
        $this->assertSame($this->admin->id, $call['agent']['id']);
        $this->assertSame($lead->id, $e->payload['lead']['id']);
    }

    public function test_telecaller_reusing_the_same_card_logs_the_call_once_and_other_history_is_not_a_call(): void
    {
        $lead = $this->lead();
        $card = LeadHistory::create(['lead_id' => $lead->id, 'action' => 'call_missed', 'description' => 'Missed call',
            'meta' => ['direction' => 'incoming', 'call_duration' => 0, 'callyzer_id' => 'cz-1']]);
        // Telecaller later fills the same card (Receiver::call reuses Callyzer's card).
        $card->fill(['meta' => ['source' => 'telecaller', 'direction' => 'incoming', 'call_duration' => 0, 'callyzer_id' => 'cz-1', 'telecaller_call_id' => 9]])->save();
        LeadHistory::create(['lead_id' => $lead->id, 'action' => 'note_added', 'description' => 'A note']);

        $this->assertSame(1, ChangeEvent::where('event_type', 'call.logged')->count());
        $call = $this->last('call.logged')->payload['call'];
        $this->assertSame('inbound', $call['direction']);
        $this->assertSame('missed', $call['status']);
    }

    public function test_a_telecaller_call_card_says_telecaller(): void
    {
        $lead = $this->lead();
        LeadHistory::create(['lead_id' => $lead->id, 'action' => 'call_answered', 'description' => 'Call',
            'meta' => ['source' => 'telecaller', 'direction' => 'outgoing', 'call_status' => 'answered', 'call_duration' => 40, 'telecaller_call_id' => 55, 'callyzer_id' => 'tc-55']]);

        $call = $this->last('call.logged')->payload['call'];
        $this->assertSame('telecaller', $call['source']);
        $this->assertSame(55, $call['telecaller_call_id']);
    }

    public function test_a_setu_pro_call_from_a_new_number_logs_contact_lead_and_call(): void
    {
        [$row, $leadId, $result] = Calls::log($this->admin, ['phone' => '9800000042', 'direction' => 'in', 'status' => 'answered', 'duration' => 30, 'name' => 'Mahesh']);

        $this->assertSame('created', $result);
        $this->assertSame(['lead.created'], $this->types('lead', (int) $leadId));
        $this->assertSame('+919800000042', $this->last('lead.created')->payload['lead']['contact']['phones'][0] ?? null);
        $call = $this->last('call.logged');
        $this->assertSame((int) $row->id, $call->subject_id);
        $this->assertSame((int) $leadId, $call->lead_id);
        $this->assertSame('setu_pro', $call->payload['call']['source']);
        $this->assertSame('inbound', $call->payload['call']['direction']);
        $this->assertTrue($call->payload['call']['created_lead']);
        $this->assertSame(1, ChangeEvent::where('event_type', 'contact.created')->count());
    }

    /* ---------------- WhatsApp Lite ---------------- */

    private function chat(Lead $lead): array
    {
        $number = WaLiteAccount::create(['admin_id' => $this->admin->id, 'name' => 'Sales 1', 'phone' => '919800000000']);
        $chat = WaLiteChat::create(['account_id' => $number->id, 'jid' => '919876543210@s.whatsapp.net', 'phone' => '919876543210', 'name' => 'Ravi', 'lead_id' => $lead->id]);

        return [$number, $chat];
    }

    public function test_walite_chat_messages_and_their_ticks(): void
    {
        $lead = $this->lead();
        [$number, $chat] = $this->chat($lead);

        $in = WaLiteMessage::create(['account_id' => $number->id, 'chat_id' => $chat->id, 'wa_message_id' => 'A1', 'from_me' => false, 'type' => 'text', 'body' => 'Is 50 kg available?', 'sent_at' => now()]);
        $out = WaLiteMessage::create(['account_id' => $number->id, 'chat_id' => $chat->id, 'wa_message_id' => 'A2', 'from_me' => true, 'type' => 'text', 'body' => 'Yes', 'status' => 'sent', 'sent_at' => now()]);
        WaLiteMessage::create(['account_id' => $number->id, 'chat_id' => $chat->id, 'wa_message_id' => 'OLD', 'from_me' => false, 'type' => 'text', 'body' => 'old', 'is_history' => true, 'sent_at' => now()]);

        $out->update(['status' => 'delivered']);
        $out->update(['status' => 'read']);
        $out->update(['status' => 'played']);   // not a v2 event

        $this->assertSame(['walite.message.received'], $this->types('walite_message', $in->id));
        $this->assertSame(['walite.message.sent', 'walite.message.delivered', 'walite.message.read'], $this->types('walite_message', $out->id));

        $msg = $this->last('walite.message.received');
        $this->assertSame($lead->id, $msg->lead_id);
        $m = $msg->payload['message'];
        $this->assertSame([$in->id, $chat->id, $lead->id, 'inbound', 'Is 50 kg available?', 'text'], [$m['id'], $m['chat_id'], $m['lead_id'], $m['direction'], $m['text'], $m['type']]);
        $this->assertArrayHasKey('media_url', $m);
        $this->assertArrayHasKey('created_at', $m);
        $this->assertSame(['status' => 'delivered'], $this->last('walite.message.read')->payload['previous']);
    }

    public function test_a_failed_send_is_walite_message_failed(): void
    {
        $lead = $this->lead();
        [$number, $chat] = $this->chat($lead);
        $out = WaLiteMessage::create(['account_id' => $number->id, 'chat_id' => $chat->id, 'wa_message_id' => 'F1', 'from_me' => true, 'type' => 'text', 'body' => 'Hi', 'status' => 'pending', 'sent_at' => now()]);
        $out->update(['status' => 'failed']);

        $this->assertSame('failed', $this->last('walite.message.failed')->payload['message']['status']);
    }

    public function test_walite_group_messages_received_only(): void
    {
        $lead = $this->lead('Dealers');
        $number = WaLiteAccount::create(['admin_id' => $this->admin->id, 'name' => 'Sales 1', 'phone' => '919800000000']);
        $groupId = DB::table('walite_groups')->insertGetId(['admin_id' => $this->admin->id, 'jid' => '120363@g.us', 'subject' => 'Dealers Gujarat', 'lead_id' => $lead->id, 'created_at' => now(), 'updated_at' => now()]);
        $row = fn (string $id, bool $fromMe, bool $history = false) => DB::table('walite_group_messages')->insertGetId([
            'group_id' => $groupId, 'wa_message_id' => $id, 'account_id' => $number->id, 'sender_phone' => '919811111111', 'sender_name' => 'Amit',
            'from_me' => $fromMe, 'type' => 'text', 'body' => 'Stock update', 'is_history' => $history, 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $g1 = $row('G1', false);
        WaLiteWebhooks::groupMessage($g1);
        WaLiteWebhooks::groupMessage($row('G2', true));
        WaLiteWebhooks::groupMessage($row('G3', false, true));

        $this->assertSame(1, ChangeEvent::where('event_type', 'walite.group.message.received')->count());
        $e = $this->last('walite.group.message.received');
        $this->assertSame([$g1, $lead->id], [$e->subject_id, $e->lead_id]);
        $this->assertSame('Amit', $e->payload['message']['sender']['name']);
        $this->assertSame('Dealers Gujarat', $e->payload['group']['name']);
    }

    /* ---------------- writes that bypass model events ---------------- */

    public function test_a_raw_stage_move_gives_the_same_events_as_a_model_one(): void
    {
        $lead = $this->lead();
        Raw::update(Lead::class, [$lead->id], fn () => DB::table('leads')->where('id', $lead->id)->update(['stage_id' => $this->demo->id, 'updated_at' => now()]));

        $this->assertSame(['lead.created', 'lead.stage_changed', 'lead.updated'], $this->types('lead', $lead->id));
        $this->assertSame('New', $this->last('lead.stage_changed')->payload['lead']['previous_stage']['name']);
        $this->assertSame(['stage_id'], $this->last('lead.updated')->payload['changed_fields']);
    }

    public function test_a_salesbot_stage_and_assign_step_is_logged(): void
    {
        $lead = $this->lead();
        $ravi = User::factory()->create(['admin_id' => $this->admin->id]);
        $engine = new \ReflectionClass(Engine::class);
        if (! $engine->hasMethod('assign')) {
            $this->markTestSkipped('Salesbot engine changed');
        }
        $assign = $engine->getMethod('assign');
        $assign->setAccessible(true);
        $assign->invoke(null, $lead->id, $ravi->id, $this->admin->id, 'Welcome bot');

        $this->assertSame($ravi->id, $this->last('lead.assigned')->payload['lead']['assigned_to']['id']);
    }

    public function test_raw_soft_and_hard_deletes_and_mass_deletes(): void
    {
        $soft = $this->lead('Soft');
        $hard = $this->lead('Hard');
        Raw::update(Lead::class, [$soft->id], fn () => DB::table('leads')->where('id', $soft->id)->update(['deleted_at' => now()]));
        Raw::update(Lead::class, [$hard->id], fn () => DB::table('leads')->where('id', $hard->id)->delete());

        $this->assertFalse(ChangeEvent::where('event_type', 'lead.deleted')->where('subject_id', $soft->id)->sole()->payload['permanent']);
        $this->assertTrue(ChangeEvent::where('event_type', 'lead.deleted')->where('subject_id', $hard->id)->sole()->payload['permanent']);
        $this->assertSame(0, ChangeEvent::where('event_type', 'lead.updated')->count(), 'a delete is not also an update');

        $ids = [$soft->contact_id, $hard->contact_id];
        $count = Raw::update(Contact::class, $ids, fn () => Contact::whereIn('id', $ids)->delete());
        $this->assertSame(2, $count, 'returns what the write returns');
        $this->assertSame(2, ChangeEvent::where('event_type', 'contact.deleted')->count());
    }

    public function test_rows_inserted_with_the_query_builder_are_logged_as_created(): void
    {
        $now = now();
        $contactId = DB::table('contacts')->insertGetId(['name' => 'Raw', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'created_at' => $now, 'updated_at' => $now]);
        $leadId = DB::table('leads')->insertGetId(['title' => 'Raw', 'contact_id' => $contactId, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->new->id,
            'admin_id' => $this->admin->id, 'status' => 'open', 'created_at' => $now, 'updated_at' => $now]);
        Raw::created(Contact::class, $contactId);
        Raw::created(Lead::class, $leadId);
        $noteId = DB::table('notes')->insertGetId(['lead_id' => $leadId, 'created_by' => $this->admin->id, 'note' => 'raw note', 'created_at' => $now, 'updated_at' => $now]);
        Raw::created(Notes::class, $noteId);

        $this->assertSame(['contact.created', 'lead.created', 'note.created'], ChangeEvent::orderBy('id')->pluck('event_type')->all());
        $this->assertSame('raw note', $this->last('note.created')->payload['note']['note']);
    }

    public function test_the_note_edit_through_the_timeline_is_logged(): void
    {
        $lead = $this->lead();
        $note = Notes::create(['lead_id' => $lead->id, 'created_by' => $this->admin->id, 'note' => 'first']);
        Raw::update(Notes::class, [$note->id], fn () => Notes::where('id', $note->id)->update(['note' => 'second']));

        $this->assertSame(['note' => 'first'], $this->last('note.updated')->payload['previous']);
    }

    public function test_with_the_change_log_off_raw_writes_still_happen_and_nothing_is_read_or_logged(): void
    {
        config(['bulkgate.flags.change_log' => false]);
        $lead = $this->lead();
        DB::enableQueryLog();
        Raw::update(Lead::class, [$lead->id], fn () => DB::table('leads')->where('id', $lead->id)->update(['stage_id' => $this->demo->id]));

        $this->assertCount(1, DB::getQueryLog(), 'only the write itself');
        $this->assertSame($this->demo->id, (int) DB::table('leads')->where('id', $lead->id)->value('stage_id'));
        $this->assertSame(0, ChangeEvent::count());
    }
}
