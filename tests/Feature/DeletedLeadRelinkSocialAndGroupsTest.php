<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\SetuGroups\Http\GroupsController;
use App\SetuGroups\Services\GroupIngestor;
use App\SetuPro\Services\Settings;
use App\Social\Http\ChatsController;
use App\Social\Models\SocialAccount;
use App\Social\Models\SocialThread;
use App\Social\Services\Meta;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Same bug as WaLiteDeletedLeadRelinkTest, in the other places that remember "this conversation has a
 * lead": Messenger / Instagram threads (social_threads.lead_id) and WhatsApp groups (walite_groups.lead_id,
 * walite_group_members.lead_id). Deleting a lead must not leave them pointing at it.
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test (the migrations do not run on sqlite).
 */
class DeletedLeadRelinkSocialAndGroupsTest extends TestCase
{
    use RefreshDatabase;

    private const GROUP_JID = '120363000000000001@g.us';
    private const MEMBER_PHONE = '919876500009';

    private User $admin;
    private Pipeline $pipeline;
    private PiplelineStages $stage;
    private WaLiteAccount $account;
    private SocialAccount $page;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();   // Meta profile lookups must never reach the network

        $this->admin = User::factory()->create(['name' => 'Owner']);
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        $this->stage = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'New', 'position' => 1]);
        $this->account = WaLiteAccount::create([
            'admin_id' => $this->admin->id, 'name' => 'Sales phone', 'phone' => '919000000000', 'status' => 'connected', 'user_id' => $this->admin->id,
            'pipeline_id' => $this->pipeline->id, 'new_lead_stage_id' => $this->stage->id, 'created_by' => $this->admin->id,
        ]);
        $this->page = SocialAccount::create([
            'admin_id' => $this->admin->id, 'provider' => 'facebook', 'name' => 'Our page', 'external_id' => 'PAGE1', 'status' => 'connected',
            'settings' => ['pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id],
        ]);
        // every group of every linked number is shared into the CRM (so group leads are made)
        Settings::put($this->admin->id, ['groups.auto_share_all' => '1']);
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

    private function liveLeads(): int
    {
        return DB::table('leads')->where('admin_id', $this->admin->id)->whereNull('deleted_at')->count();
    }

    private function manualLead(string $phone = '+919876500777'): Lead
    {
        $contact = Contact::create(['name' => 'Manual', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => $phone, 'type' => 'Personal']);

        return Lead::create([
            'contact_id' => $contact->id, 'title' => 'Manual lead', 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id,
            'admin_id' => $this->admin->id, 'status' => 'open', 'priority' => 'medium',
        ]);
    }

    // ============================================================ Messenger / Instagram

    private function dm(string $mid): void
    {
        Meta::handle(['object' => 'page', 'entry' => [['id' => 'PAGE1', 'messaging' => [[
            'sender' => ['id' => 'USER1'], 'recipient' => ['id' => 'PAGE1'], 'timestamp' => now()->getTimestampMs(),
            'message' => ['mid' => $mid, 'text' => 'Hello'],
        ]]]]]);
    }

    private function thread(): SocialThread
    {
        return SocialThread::where('account_id', $this->page->id)->where('external_user_id', 'USER1')->firstOrFail();
    }

    public function test_a_new_messenger_contact_becomes_a_lead(): void
    {
        $this->dm('m1');

        $this->assertNotNull($this->thread()->lead_id);
        $this->assertSame(1, $this->liveLeads());
    }

    /** @dataProvider deleteStyles */
    public function test_a_messenger_message_after_the_lead_was_deleted_makes_a_new_lead(callable $delete): void
    {
        $this->dm('m1');
        $old = Lead::findOrFail($this->thread()->lead_id);
        $delete($old);

        $this->dm('m2');

        $thread = $this->thread();
        $this->assertNotNull($thread->lead_id);
        $this->assertNotSame($old->id, (int) $thread->lead_id, 'the thread is still linked to the deleted lead');
        $this->assertNotNull(Lead::find($thread->lead_id), 'the thread must point at a live lead');
        $this->assertSame(1, $this->liveLeads());
    }

    public function test_a_messenger_thread_keeps_its_live_lead(): void
    {
        $this->dm('m1');
        $lead = $this->thread()->lead_id;

        $this->dm('m2');

        $this->assertSame($lead, $this->thread()->lead_id);
        $this->assertSame(1, $this->liveLeads());
    }

    public function test_when_the_channel_makes_no_leads_the_dead_link_is_dropped(): void
    {
        $this->dm('m1');
        Lead::findOrFail($this->thread()->lead_id)->delete();
        $this->page->update(['settings' => ['pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id, 'create_leads' => false]]);

        $this->dm('m2');

        $this->assertNull($this->thread()->lead_id);
        $this->assertSame(0, $this->liveLeads());
    }

    public function test_the_inbox_shows_a_deleted_lead_as_no_lead_for_whatsapp_and_messenger(): void
    {
        $this->dm('m1');
        $thread = $this->thread();
        $lead = $this->manualLead();
        $chat = WaLiteChat::create(['account_id' => $this->account->id, 'jid' => '919876500777@s.whatsapp.net', 'phone' => '919876500777', 'phone_key' => '9876500777',
            'lead_id' => $lead->id, 'last_message_at' => now()]);
        $alive = collect($this->inbox())->keyBy('key');
        $this->assertSame($lead->id, $alive['wa:'.$chat->id]['lead_id'], 'sanity: a live lead is shown');
        $this->assertNotNull($alive['facebook:'.$thread->id]['lead_title']);

        Lead::findOrFail($thread->lead_id)->delete();
        $lead->delete();
        $dead = collect($this->inbox())->keyBy('key');

        $this->assertNull($dead['facebook:'.$thread->id]['lead_id']);
        $this->assertNull($dead['facebook:'.$thread->id]['lead_title']);
        $this->assertNull($dead['wa:'.$chat->id]['lead_id']);
        $this->assertNull($dead['wa:'.$chat->id]['lead_title']);
    }

    private function inbox(): array
    {
        $this->actingAs($this->admin);

        return app(ChatsController::class)->list(Request::create('/chats/list', 'GET'))->getData(true)['items'];
    }

    // ============================================================ WhatsApp groups

    private function groupMessage(string $id, bool $history = false): void
    {
        app(GroupIngestor::class)->handle($this->account, 'group_messages', ['messages' => [[
            'id' => $id, 'group_jid' => self::GROUP_JID, 'sender_phone' => self::MEMBER_PHONE, 'from_me' => false,
            'type' => 'text', 'text' => 'hi all', 'timestamp' => time(), 'history' => $history,
        ]]]);
    }

    private function groupMeta(): void
    {
        app(GroupIngestor::class)->handle($this->account, 'group_meta', ['group' => [
            'jid' => self::GROUP_JID, 'subject' => 'Farmers group', 'size' => 2, 'participants' => [
                ['jid' => self::MEMBER_PHONE.'@s.whatsapp.net', 'phone' => self::MEMBER_PHONE, 'name' => 'Member One'],
                ['jid' => '919000000000@s.whatsapp.net', 'phone' => '919000000000', 'name' => 'Sales phone'],
            ],
        ]]);
    }

    private function group(): object
    {
        return DB::table('walite_groups')->where('admin_id', $this->admin->id)->where('jid', self::GROUP_JID)->first();
    }

    public function test_a_shared_group_gets_a_group_lead(): void
    {
        $this->groupMessage('g1');

        $this->assertNotNull($this->group()->lead_id);
        $this->assertNotNull(Lead::find($this->group()->lead_id));
    }

    /** @dataProvider deleteStyles */
    public function test_a_group_message_after_its_lead_was_deleted_makes_a_new_group_lead(callable $delete): void
    {
        $this->groupMessage('g1');
        $old = Lead::findOrFail($this->group()->lead_id);
        $delete($old);

        $this->groupMessage('g2');

        $group = $this->group();
        $this->assertNotNull($group->lead_id);
        $this->assertNotSame($old->id, (int) $group->lead_id, 'the group is still linked to the deleted lead');
        $this->assertNotNull(Lead::find($group->lead_id), 'the group must point at a live lead');
        $this->assertSame(1, $this->liveLeads());
    }

    public function test_a_group_update_after_its_lead_was_deleted_makes_a_new_group_lead(): void
    {
        $this->groupMessage('g1');
        $old = Lead::findOrFail($this->group()->lead_id);
        $old->delete();

        $this->groupMeta();

        $group = $this->group();
        $this->assertNotSame($old->id, (int) $group->lead_id);
        $this->assertNotNull(Lead::find($group->lead_id));
        $this->assertSame(1, $this->liveLeads());
    }

    public function test_a_group_that_keeps_its_live_lead_does_not_get_a_second_one(): void
    {
        $this->groupMessage('g1');
        $lead = $this->group()->lead_id;

        $this->groupMessage('g2');
        $this->groupMeta();

        $this->assertSame($lead, $this->group()->lead_id);
        $this->assertSame(1, $this->liveLeads());
    }

    public function test_a_group_that_is_no_longer_shared_drops_the_dead_link_and_makes_no_lead(): void
    {
        $this->groupMessage('g1');
        Lead::findOrFail($this->group()->lead_id)->delete();
        DB::table('walite_groups')->where('id', $this->group()->id)->update(['removed_at' => now()]);

        $this->groupMessage('g2');

        $this->assertNull($this->group()->lead_id);
        $this->assertSame(0, $this->liveLeads());
    }

    public function test_the_group_list_shows_a_deleted_group_lead_as_no_lead(): void
    {
        $this->groupMessage('g1');
        $this->actingAs($this->admin);
        $groups = fn () => app(GroupsController::class)->list(Request::create('/walite/groups/list', 'GET'))->getData(true)['groups'];
        $this->assertNotNull($groups()[0]['lead'], 'sanity: a live group lead is shown');

        Lead::findOrFail($this->group()->lead_id)->delete();   // the group row still holds the dead id

        $this->assertNull($groups()[0]['lead']);
        $head = new \ReflectionMethod(GroupsController::class, 'groupHead');
        $head->setAccessible(true);
        $this->assertNull($head->invoke(app(GroupsController::class), $this->group())['lead']);
    }

    public function test_make_a_lead_for_a_member_whose_lead_was_deleted(): void
    {
        $this->groupMeta();
        $group = $this->group();
        $member = DB::table('walite_group_members')->where('group_id', $group->id)->where('phone_key', '9876500009')->first();
        $gone = $this->manualLead('+'.self::MEMBER_PHONE);
        DB::table('walite_group_members')->where('id', $member->id)->update(['lead_id' => $gone->id]);
        $gone->delete();   // the member row still holds the dead id until the next group update
        $this->actingAs($this->admin);

        $out = app(GroupsController::class)->memberLead($group->id, $member->id)->getData(true);

        $this->assertStringNotContainsString('already has a lead', $out['message']);
        $this->assertNotSame($gone->id, (int) $out['lead_id']);
        $this->assertNotNull(Lead::find($out['lead_id']));
        $this->assertSame((int) $out['lead_id'], (int) DB::table('walite_group_members')->where('id', $member->id)->value('lead_id'));
    }

    public function test_a_member_with_a_live_lead_is_not_given_a_second(): void
    {
        $this->groupMeta();
        $group = $this->group();
        $member = DB::table('walite_group_members')->where('group_id', $group->id)->where('phone_key', '9876500009')->first();
        $live = $this->manualLead('+'.self::MEMBER_PHONE);
        DB::table('walite_group_members')->where('id', $member->id)->update(['lead_id' => $live->id]);
        $this->actingAs($this->admin);

        $out = app(GroupsController::class)->memberLead($group->id, $member->id)->getData(true);

        $this->assertSame($live->id, (int) $out['lead_id']);
        $this->assertStringContainsString('already has a lead', $out['message']);
    }

    // ============================================================ cleanup migration

    public function test_the_cleanup_migration_unlinks_threads_groups_and_members_whose_lead_is_gone(): void
    {
        $gone = $this->manualLead('+919876500101');
        $alive = $this->manualLead('+919876500102');
        $threads = [];
        foreach (['USERA' => $gone, 'USERB' => $alive] as $uid => $lead) {
            $threads[$uid] = SocialThread::create(['account_id' => $this->page->id, 'admin_id' => $this->admin->id, 'provider' => 'facebook',
                'external_user_id' => $uid, 'lead_id' => $lead->id, 'contact_id' => $lead->contact_id]);
        }
        $groups = [];
        foreach (['a' => $gone, 'b' => $alive] as $k => $lead) {
            $id = DB::table('walite_groups')->insertGetId(['admin_id' => $this->admin->id, 'jid' => "12036300000000009{$k}@g.us", 'subject' => $k, 'lead_id' => $lead->id, 'created_at' => now(), 'updated_at' => now()]);
            $groups[$k] = $id;
            DB::table('walite_group_members')->insert(['group_id' => $id, 'jid' => '9198765001@s.whatsapp.net', 'lead_id' => $lead->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $gone->delete();

        (require base_path('database/migrations/2026_11_25_110000_unlink_threads_and_groups_from_deleted_leads.php'))->up();

        $this->assertNull($threads['USERA']->fresh()->lead_id);
        $this->assertNull($threads['USERA']->fresh()->contact_id);
        $this->assertSame($alive->id, (int) $threads['USERB']->fresh()->lead_id);
        $this->assertNull(DB::table('walite_groups')->where('id', $groups['a'])->value('lead_id'));
        $this->assertSame($alive->id, (int) DB::table('walite_groups')->where('id', $groups['b'])->value('lead_id'));
        $this->assertNull(DB::table('walite_group_members')->where('group_id', $groups['a'])->value('lead_id'));
        $this->assertSame($alive->id, (int) DB::table('walite_group_members')->where('group_id', $groups['b'])->value('lead_id'));
    }
}
