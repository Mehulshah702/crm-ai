<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Tag;
use App\Models\User;
use App\SetuPro\Services\Perm;
use App\WaLite\Automation\Broadcaster;
use App\WaLite\Automation\Http\BroadcastController;
use App\WaLite\Automation\Models\Broadcast;
use App\WaLite\Automation\Models\BroadcastRecipient;
use App\WaLite\Models\WaLiteAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * WhatsApp Lite → Broadcasts → "Who should get it": one pipeline or All pipelines, then stages, tags (any / all /
 * not / none), lead status and "how many leads" (newest, oldest or random first).
 */
class WaLiteBroadcastAudienceFiltersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Pipeline $master;

    private PiplelineStages $mIncoming;

    private PiplelineStages $mDiscussion;

    private PiplelineStages $eIncoming;

    private PiplelineStages $eDiscussion;

    private Pipeline $other;

    private PiplelineStages $oDiscussion;

    private Tag $hot;

    private Tag $cold;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Perm::seedDefaults();
        foreach (['pipeline.view', 'whatsapp_lite.broadcasts'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->owner->givePermissionTo('pipeline.view', 'whatsapp_lite.broadcasts');

        $this->master = Pipeline::create(['name' => 'Default', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => true]);
        $this->mIncoming = PiplelineStages::create(['pipeline_id' => $this->master->id, 'name' => 'Incoming', 'position' => 0]);
        $this->mDiscussion = PiplelineStages::create(['pipeline_id' => $this->master->id, 'name' => 'Discussion', 'position' => 1]);
        $employee = Pipeline::create(['name' => "Pallavi's Pipeline", 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => false]);
        $this->eIncoming = PiplelineStages::create(['pipeline_id' => $employee->id, 'master_stage_id' => $this->mIncoming->id, 'name' => 'Incoming', 'position' => 0]);
        $this->eDiscussion = PiplelineStages::create(['pipeline_id' => $employee->id, 'master_stage_id' => $this->mDiscussion->id, 'name' => 'Discussion', 'position' => 1]);
        $this->other = Pipeline::create(['name' => 'Export', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => false]);
        $this->oDiscussion = PiplelineStages::create(['pipeline_id' => $this->other->id, 'name' => ' discussion ', 'position' => 0]);

        $this->hot = Tag::create(['name' => 'Hot', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);
        $this->cold = Tag::create(['name' => 'Cold', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function lead(PiplelineStages $stage, string $title, array $tags = [], string $status = 'open', string $created = '2026-12-01 10:00:00'): int
    {
        $contact = Contact::create(['name' => $title, 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);
        $lead = Lead::create([
            'contact_id' => $contact->id, 'title' => $title, 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id,
            'admin_id' => $this->owner->id, 'assigned_to' => $this->owner->id, 'status' => $status, 'priority' => 'medium',
        ]);
        $lead->timestamps = false;
        $lead->forceFill(['created_at' => $created])->saveQuietly();
        if ($tags) {
            $lead->tags()->attach(array_map(fn (Tag $t) => $t->id, $tags));
        }

        return $lead->id;
    }

    /** The audience the form would send to (private leadIds, as the controller computes it). */
    private function audience($pipeline, array $filters = []): array
    {
        $this->actingAs($this->owner);
        $req = Request::create('/', 'POST', ['pipeline_id' => $pipeline, 'filters' => json_encode($filters)]);
        $req->setUserResolver(fn () => $this->owner);
        $m = new \ReflectionMethod(BroadcastController::class, 'leadIds');
        $m->setAccessible(true);
        $ids = $m->invoke(app(BroadcastController::class), $req);
        sort($ids);

        return $ids;
    }

    public function test_one_pipeline_and_a_stage_includes_that_stage_of_the_employee_pipelines(): void
    {
        $a = $this->lead($this->mIncoming, 'master incoming');
        $b = $this->lead($this->eIncoming, 'employee incoming');
        $this->lead($this->mDiscussion, 'master discussion');

        $this->assertSame([$a, $b], $this->audience($this->master->id, ['x_stages' => (string) $this->mIncoming->id]));
    }

    public function test_all_pipelines_with_a_stage_name_reaches_every_pipeline_once(): void
    {
        $this->lead($this->mIncoming, 'master incoming');
        $a = $this->lead($this->mDiscussion, 'master discussion');
        $b = $this->lead($this->eDiscussion, 'employee discussion');   // on the master board AND its own board
        $c = $this->lead($this->oDiscussion, 'export discussion');

        $this->assertSame([$a, $b, $c], $this->audience('all', ['x_stage_names' => ['Discussion']]));
    }

    public function test_all_pipelines_without_filters_is_every_lead(): void
    {
        $ids = [$this->lead($this->mIncoming, 'a'), $this->lead($this->eDiscussion, 'b'), $this->lead($this->oDiscussion, 'c')];
        sort($ids);

        $this->assertSame($ids, $this->audience('all'));
    }

    public function test_tag_filters(): void
    {
        $hot = $this->lead($this->mIncoming, 'hot', [$this->hot]);
        $both = $this->lead($this->mIncoming, 'both', [$this->hot, $this->cold]);
        $cold = $this->lead($this->oDiscussion, 'cold', [$this->cold]);
        $none = $this->lead($this->oDiscussion, 'none');

        $this->assertSame([$hot, $both], $this->audience('all', ['x_tags' => (string) $this->hot->id, 'x_tag_mode' => 'any']));
        $this->assertSame([$both], $this->audience('all', ['x_tags' => $this->hot->id.','.$this->cold->id, 'x_tag_mode' => 'all']));
        $this->assertSame([$hot, $none], $this->audience('all', ['x_exclude_tags' => (string) $this->cold->id]));
        $this->assertSame([$none], $this->audience('all', ['x_no_tags' => '1']));
        $this->assertSame([$cold], $this->audience($this->other->id, ['x_tags' => (string) $this->cold->id, 'x_tag_mode' => 'any']));
    }

    public function test_status_filter(): void
    {
        $open = $this->lead($this->mIncoming, 'open');
        $this->lead($this->mIncoming, 'won', [], 'won');

        $this->assertSame([$open], $this->audience('all', ['x_status' => 'open']));
    }

    public function test_how_many_leads_and_which_first(): void
    {
        $old = $this->lead($this->mIncoming, 'old', [], 'open', '2026-01-01 10:00:00');
        $mid = $this->lead($this->oDiscussion, 'mid', [], 'open', '2026-06-01 10:00:00');
        $new = $this->lead($this->eDiscussion, 'new', [], 'open', '2026-12-01 10:00:00');

        $this->assertSame([$mid, $new], $this->audience('all', ['limit' => 2]));                       // newest first
        $this->assertSame([$old, $mid], $this->audience('all', ['limit' => 2, 'order' => 'oldest']));
        $this->assertCount(2, $this->audience('all', ['limit' => 2, 'order' => 'random']));
        $this->assertCount(3, $this->audience('all', ['order' => 'random']));
    }

    public function test_a_stage_of_another_pipeline_does_not_widen_one_pipeline(): void
    {
        $this->lead($this->mIncoming, 'master incoming');
        $this->lead($this->oDiscussion, 'export discussion');

        $this->assertSame([], $this->audience($this->master->id, ['x_stages' => (string) $this->oDiscussion->id]));
    }

    public function test_the_audience_endpoint_counts_with_the_filters(): void
    {
        $this->lead($this->mIncoming, 'a', [$this->hot]);
        $this->lead($this->oDiscussion, 'b');

        $this->actingAs($this->owner)
            ->postJson(route('walite.broadcasts.audience'), ['pipeline_id' => 'all', 'filters' => json_encode(['x_tags' => (string) $this->hot->id, 'x_tag_mode' => 'any'])])
            ->assertOk()->assertJsonPath('leads', 1);
    }

    public function test_the_new_broadcast_page_shows_the_filters(): void
    {
        $this->actingAs($this->owner)->get(route('walite.broadcasts.create'))
            ->assertOk()
            ->assertSee('All pipelines')
            ->assertSee('Has any of the ticked tags')
            ->assertSee('How many leads')
            ->assertSee('Hot');
    }

    public function test_a_broadcast_can_carry_several_files_and_each_recipient_gets_them_all(): void
    {
        Storage::fake('local');
        config(['walite.media_disk' => 'local', 'walite.auto_create_leads' => false, 'walite.gateway.url' => 'http://gw.test', 'walite.gateway.key' => 'k']);
        $account = WaLiteAccount::create(['admin_id' => $this->owner->id, 'name' => 'Sales 1', 'phone' => '919000000001',
            'session_key' => 's1', 'status' => 'connected', 'is_active' => true]);
        $leadId = $this->lead($this->mIncoming, 'Ramesh');
        Lead::find($leadId)->contact->phones()->create(['phone' => '9800000000', 'type' => 'Other']);

        $res = $this->actingAs($this->owner)->post(route('walite.broadcasts.store'), [
            'pipeline_id' => $this->master->id, 'filters' => json_encode([]),
            'name' => 'Price list', 'account_id' => $account->id, 'body' => 'Hi {first_name}, new price list',
            'files' => [UploadedFile::fake()->image('offer.jpg'), UploadedFile::fake()->create('price-list.pdf', 20, 'application/pdf')],
            'per_minute' => 4, 'daily_cap' => 100, 'when' => 'now', 'confirm' => '1',
        ], ['Accept' => 'application/json']);
        $res->assertOk();

        $b = Broadcast::latest('id')->first();
        $this->assertSame('offer.jpg', $b->media_name);
        $this->assertCount(1, $b->extraMedia());
        $this->assertSame('price-list.pdf', $b->extraMedia()[0]['name']);

        Http::fake(['gw.test/*' => Http::sequence()
            ->push(['id' => 'M1', 'jid' => '919800000000@s.whatsapp.net', 'phone' => '919800000000', 'timestamp' => 1])
            ->push(['id' => 'M2', 'jid' => '919800000000@s.whatsapp.net', 'phone' => '919800000000', 'timestamp' => 2])]);
        $r = BroadcastRecipient::where('broadcast_id', $b->id)->firstOrFail();
        $m = new \ReflectionMethod(Broadcaster::class, 'sendOne');
        $m->setAccessible(true);

        $this->assertSame('sent', $m->invoke(null, $b, $account, $r));
        Http::assertSentCount(2);                 // the message with the photo, then the PDF
        $this->assertNull($r->fresh()->error);
    }

    public function test_more_than_five_files_is_refused(): void
    {
        Storage::fake('local');
        $account = WaLiteAccount::create(['admin_id' => $this->owner->id, 'name' => 'Sales 1', 'phone' => '919000000001',
            'session_key' => 's1', 'status' => 'connected', 'is_active' => true]);
        $this->lead($this->mIncoming, 'Ramesh');
        $files = array_map(fn ($i) => UploadedFile::fake()->create("f$i.pdf", 5, 'application/pdf'), range(1, 6));

        $this->actingAs($this->owner)->post(route('walite.broadcasts.store'), [
            'pipeline_id' => $this->master->id, 'name' => 'Too many', 'account_id' => $account->id, 'body' => 'Hi',
            'files' => $files, 'per_minute' => 4, 'daily_cap' => 100, 'when' => 'now', 'confirm' => '1',
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }
}
