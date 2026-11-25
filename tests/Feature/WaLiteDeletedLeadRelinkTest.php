<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Services\LeadSettings;
use App\WaLite\Services\MessageIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A WhatsApp number that messages us becomes a lead. When an admin deletes that lead and the same
 * number writes again, it must become a lead again: the chat must not keep pointing at the deleted one.
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test (the migrations do not run on sqlite).
 */
class WaLiteDeletedLeadRelinkTest extends TestCase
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

    private function payload(string $id, array $over = []): array
    {
        return $over + [
            'id' => $id, 'jid' => self::PHONE.'@s.whatsapp.net', 'phone' => self::PHONE, 'from_me' => false,
            'type' => 'text', 'text' => 'Hello', 'push_name' => 'Ramesh', 'timestamp' => time(), 'history' => false,
        ];
    }

    private function receive(string $id, array $over = []): void
    {
        app(MessageIngestor::class)->handle($this->account, 'messages', ['messages' => [$this->payload($id, $over)]]);
    }

    private function chat(): WaLiteChat
    {
        return WaLiteChat::where('account_id', $this->account->id)->where('phone_key', self::KEY)->firstOrFail();
    }

    private function liveLeads(): int
    {
        return DB::table('leads')->where('admin_id', $this->admin->id)->whereNull('deleted_at')->count();
    }

    /** The lead the first message created. */
    private function firstLead(): Lead
    {
        $this->receive('m1');
        $lead = Lead::findOrFail($this->chat()->lead_id);
        $this->assertSame(1, $this->liveLeads(), 'the first message should have made one lead');

        return $lead;
    }

    /** A lead for the same number that somebody made by hand. */
    private function manualLead(): Lead
    {
        $this->n++;
        $contact = Contact::create(['name' => 'Ramesh (manual)', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => '+'.self::PHONE, 'type' => 'Personal']);

        return Lead::create([
            'contact_id' => $contact->id, 'title' => 'Manual lead', 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id,
            'admin_id' => $this->admin->id, 'status' => 'open', 'priority' => 'medium',
        ]);
    }

    // ------------------------------------------------------------------------------------ tests

    public function test_a_new_number_becomes_a_lead(): void
    {
        $lead = $this->firstLead();

        $this->assertSame($lead->id, (int) $this->chat()->lead_id);
    }

    public function test_a_linked_number_keeps_its_lead_and_does_not_get_a_second_one(): void
    {
        $lead = $this->firstLead();

        $this->receive('m2');

        $this->assertSame($lead->id, (int) $this->chat()->lead_id);
        $this->assertSame(1, $this->liveLeads());
    }

    /** @dataProvider deleteStyles */
    public function test_a_message_after_the_lead_was_deleted_makes_a_new_lead(callable $delete): void
    {
        $old = $this->firstLead();
        $delete($old);

        $this->receive('m2');

        $chat = $this->chat();
        $this->assertNotNull($chat->lead_id);
        $this->assertNotSame($old->id, (int) $chat->lead_id, 'the chat is still linked to the deleted lead');
        $this->assertSame(1, $this->liveLeads());
        $this->assertNotNull(Lead::find($chat->lead_id), 'the chat must point at a live lead');
        $this->assertNotNull($chat->contact_id);
    }

    public static function deleteStyles(): array
    {
        return [
            'delete one lead' => [fn (Lead $l) => $l->delete()],
            'mass delete (query builder, no model events)' => [fn (Lead $l) => Lead::whereKey($l->id)->delete()],
            'raw soft delete (no model events)' => [fn (Lead $l) => DB::table('leads')->where('id', $l->id)->update(['deleted_at' => now()])],
            'hard delete' => [fn (Lead $l) => $l->forceDelete()],
        ];
    }

    public function test_the_new_lead_reuses_the_contact_when_only_the_lead_was_deleted(): void
    {
        $old = $this->firstLead();
        $old->delete();

        $this->receive('m2');

        $this->assertSame((int) $old->contact_id, (int) Lead::findOrFail($this->chat()->lead_id)->contact_id);
        $this->assertSame(1, Contact::where('admin_id', $this->admin->id)->count(), 'no duplicate contact');
    }

    public function test_the_old_messages_stay_in_the_chat_and_move_to_the_new_lead(): void
    {
        $old = $this->firstLead();
        $old->delete();

        $this->receive('m2');

        $chat = $this->chat();
        $this->assertSame(2, $chat->messages()->count(), 'the whole conversation is still in the chat');
        $this->assertNotSame($old->id, (int) $chat->lead_id);
        $this->assertNull(Lead::onlyTrashed()->where('id', $chat->lead_id)->first(), 'the chat points at a live lead, not the deleted one');
        $this->assertSame(1, $this->liveLeads());
    }

    public function test_the_chat_joins_another_live_lead_of_the_number_instead_of_making_one(): void
    {
        $old = $this->firstLead();
        $old->delete();
        $manual = $this->manualLead();

        $this->receive('m2');

        $this->assertSame($manual->id, (int) $this->chat()->lead_id);
        $this->assertSame(1, $this->liveLeads(), 'no extra lead');
    }

    public function test_when_leads_from_new_chats_is_off_the_dead_link_is_dropped_and_no_lead_is_made(): void
    {
        $old = $this->firstLead();
        $old->delete();
        LeadSettings::put($this->admin->id, ['enabled' => false]);

        $this->receive('m2');

        $this->assertNull($this->chat()->lead_id);
        $this->assertSame(0, $this->liveLeads());
    }

    public function test_a_history_import_message_never_makes_a_lead(): void
    {
        $old = $this->firstLead();
        $old->delete();

        $this->receive('old1', ['history' => true]);

        $this->assertNull($this->chat()->lead_id);
        $this->assertSame(0, $this->liveLeads());
    }

    public function test_a_message_we_send_first_makes_a_new_lead_when_that_setting_is_on(): void
    {
        LeadSettings::put($this->admin->id, ['outgoing' => true]);
        $old = $this->firstLead();
        $old->delete();

        app(MessageIngestor::class)->recordOutgoing($this->account, ['id' => 'out1', 'jid' => self::PHONE.'@s.whatsapp.net', 'phone' => self::PHONE, 'timestamp' => time()], 'Hi again', null, $this->admin->id);

        $chat = $this->chat();
        $this->assertNotSame($old->id, (int) $chat->lead_id);
        $this->assertNotNull(Lead::find($chat->lead_id));
        $this->assertSame(1, $this->liveLeads());
    }

    public function test_the_cleanup_migration_unlinks_only_chats_whose_lead_is_gone(): void
    {
        $gone = $this->firstLead();
        $otherContact = Contact::create(['name' => 'Someone else', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        ContactCompanyPhone::create(['contact_id' => $otherContact->id, 'phone' => '+919876500002', 'type' => 'Personal']);
        $healthy = Lead::create([
            'contact_id' => $otherContact->id, 'title' => 'Healthy', 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id,
            'admin_id' => $this->admin->id, 'status' => 'open', 'priority' => 'medium',
        ]);
        $strandedChat = $this->chat();
        $okChat = WaLiteChat::create(['account_id' => $this->account->id, 'jid' => '919876500002@s.whatsapp.net', 'phone' => '919876500002', 'phone_key' => '9876500002', 'lead_id' => $healthy->id, 'contact_id' => $healthy->contact_id]);
        $freeChat = WaLiteChat::create(['account_id' => $this->account->id, 'jid' => '919876500003@s.whatsapp.net', 'phone' => '919876500003', 'phone_key' => '9876500003']);
        $gone->delete();

        (require base_path('database/migrations/2026_11_25_100000_unlink_walite_chats_from_deleted_leads.php'))->up();

        $this->assertNull($strandedChat->fresh()->lead_id);
        $this->assertNull($strandedChat->fresh()->contact_id);
        $this->assertSame($healthy->id, (int) $okChat->fresh()->lead_id);
        $this->assertNull($freeChat->fresh()->lead_id);
    }
}
