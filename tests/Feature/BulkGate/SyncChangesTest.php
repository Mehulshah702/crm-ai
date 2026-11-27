<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\Changes\ChangeEvent;
use App\BulkGate\Changes\ChangeFeed;
use App\BulkGate\Changes\ChangeFeedException;
use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Changes\OpenWrites;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bulk gate step 4: sync_changes (REST + MCP) and the retention purge. */
class SyncChangesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $other;

    private Pipeline $pipeline;

    private PiplelineStages $stage;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Origin::reset();
        ChangeLog::reset();
        ChangeEvent::forgetAccounts();
        OpenWrites::$baseLevel = 1;          // RefreshDatabase runs each test inside one transaction
        OpenWrites::reset();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create(['name' => 'Unicrop Test']);
        $this->admin->assignRole('Admin');
        $this->other = User::factory()->create(['name' => 'Other Co']);
        $this->other->assignRole('Admin');
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'created_by' => $this->admin->id, 'admin_id' => $this->admin->id]);
        $this->stage = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'New', 'position' => 1]);

        config(['bulkgate.flags.change_log' => true, 'bulkgate.change_log_settle_seconds' => 0,
            'mcp.master_token' => 'test-master', 'mcp.connections.main.token' => 'test-master']);
        Flags::set($this->admin->id, 'change_log.enabled', true);
        Flags::set($this->other->id, 'change_log.enabled', true);
    }

    protected function tearDown(): void
    {
        OpenWrites::reset();
        OpenWrites::$baseLevel = 0;
        Origin::reset();
        ChangeLog::reset();
        parent::tearDown();
    }

    private function lead(string $title, ?User $company = null): Lead
    {
        $company ??= $this->admin;
        $c = Contact::create(['name' => $title, 'admin_id' => $company->id, 'created_by' => $company->id]);

        return Lead::create(['contact_id' => $c->id, 'title' => $title, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id,
            'status' => 'open', 'admin_id' => $company->id, 'assigned_to' => $company->id]);
    }

    private function sync(array $query = []): TestResponse
    {
        return $this->withToken('test-master')->getJson('/api/v2/changes?'.http_build_query(['admin_email' => $this->admin->email] + $query));
    }

    private function mcp(array $args): array
    {
        return $this->withToken('test-master')->postJson('/api/mcp/main', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'sync_changes', 'arguments' => ['admin_email' => $this->admin->email] + $args],
        ])->assertOk()->json('result');
    }

    /* ---------------- paging ---------------- */

    public function test_following_next_cursor_returns_every_change_of_the_company_once_in_order(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->lead("Mine {$i}");
            $this->lead("Theirs {$i}", $this->other);
        }

        $seen = [];
        $cursor = '';
        $pages = 0;
        do {
            $page = $this->sync(['since' => $cursor, 'limit' => 4])->assertOk()->json();
            $pages++;
            foreach ($page['changes'] as $c) {
                $this->assertSame($this->admin->id, $c['account']['id']);
                $seen[] = $c['sequence'];
            }
            $cursor = $page['next_cursor'];
        } while ($page['has_more']);

        $this->assertSame(3, $pages);                        // 10 changes, 4 per page
        $this->assertCount(10, $seen);
        $this->assertSame($seen, array_values(array_unique($seen)));
        $sorted = $seen;
        sort($sorted);
        $this->assertSame($sorted, $seen);

        // Nothing new: an empty page, the cursor stays usable.
        $again = $this->sync(['since' => $cursor])->assertOk()->json();
        $this->assertSame([], $again['changes']);
        $this->assertFalse($again['has_more']);

        $this->lead('Mine 6');
        $this->assertSame(['contact.created', 'lead.created'], array_column($this->sync(['since' => $again['next_cursor']])->json('changes'), 'event'));
    }

    public function test_the_envelope_has_the_v2_shape(): void
    {
        $lead = $this->lead('Ravi');
        $c = collect($this->sync()->json('changes'))->firstWhere('event', 'lead.created');

        $this->assertSame(['id', 'event', 'account', 'created_at', 'sequence', 'origin', 'bulk_batch_id', 'data'], array_keys($c));
        $this->assertSame($lead->id, $c['data']['lead']['id']);
        $this->assertSame(['id' => $this->admin->id, 'name' => 'Unicrop Test'], $c['account']);
    }

    public function test_types_filter_and_deleted_ids(): void
    {
        $keep = $this->lead('Keep');
        $gone = $this->lead('Gone');
        $gone->delete();

        $page = $this->sync(['types' => 'lead.created,lead.deleted'])->json();
        $this->assertSame(['lead.created', 'lead.created', 'lead.deleted'], array_column($page['changes'], 'event'));
        $this->assertSame([$gone->id], $page['deleted']['leads']);
        $this->assertSame([], $page['deleted']['contacts']);
        $this->assertNotContains($keep->id, $page['deleted']['leads']);
    }

    public function test_since_empty_is_the_last_24_hours_and_an_iso_time_works(): void
    {
        $old = $this->lead('Old');
        DB::table('change_events')->where('subject_id', $old->id)->orWhere('subject_id', $old->contact_id)->update(['occurred_at' => now()->subHours(30)]);
        $this->lead('New');

        $this->assertSame(['New', 'New'], collect($this->sync()->json('changes'))->map(fn ($c) => $c['data']['lead']['title'] ?? $c['data']['contact']['name'])->all());
        $this->assertCount(4, $this->sync(['since' => now()->subHours(31)->toIso8601String()])->json('changes'));
    }

    /* ---------------- safety: never skip a change still being committed ---------------- */

    public function test_changes_inside_an_open_transaction_hold_the_cursor_back_until_commit(): void
    {
        $this->lead('Committed');
        DB::beginTransaction();
        $this->lead('Pending');

        $page = ChangeFeed::read($this->admin->id, '', 100);
        $this->assertSame(['Committed', 'Committed'], collect($page['changes'])->map(fn ($c) => $c['data']['lead']['title'] ?? $c['data']['contact']['name'])->all());

        DB::commit();
        $next = ChangeFeed::read($this->admin->id, $page['next_cursor'], 100);
        $this->assertSame(['contact.created', 'lead.created'], array_column($next['changes'], 'event'));
        $this->assertNull(OpenWrites::horizon(), 'the marker is gone after commit');
    }

    public function test_a_rolled_back_transaction_releases_the_cursor_and_a_dead_process_marker_is_ignored(): void
    {
        DB::beginTransaction();
        $this->lead('Ghost');
        $this->assertNotNull(OpenWrites::horizon());
        DB::rollBack();
        $this->assertNull(OpenWrites::horizon());

        Cache::forever('bulkgate:change_log:open_writes', ['dead' => ['first_id' => 1, 'seen' => time() - 3600]]);
        $this->assertNull(OpenWrites::horizon());
    }

    public function test_changes_younger_than_the_settle_time_wait_for_the_next_call(): void
    {
        config(['bulkgate.change_log_settle_seconds' => 2]);
        $this->lead('Fresh');

        $page = $this->sync()->json();
        $this->assertSame([], $page['changes']);

        DB::table('change_events')->update(['occurred_at' => now()->subSeconds(5)]);
        $this->assertCount(2, $this->sync(['since' => $page['next_cursor']])->json('changes'), 'the cursor did not move past them');
    }

    /* ---------------- errors ---------------- */

    public function test_errors_are_clear(): void
    {
        $this->sync(['since' => 'not a cursor or time'])->assertStatus(422)->assertJsonPath('error.code', 'invalid_cursor');
        $this->sync(['types' => 'lead.exploded'])->assertStatus(422)->assertJsonPath('error.code', 'invalid_types');
        $this->sync(['limit' => 501])->assertStatus(422)->assertJsonPath('error.code', 'invalid_limit');
        $this->sync(['since' => now()->subDays(40)->toIso8601String()])->assertStatus(410)->assertJsonPath('error.code', 'cursor_expired');

        $this->withToken('test-master')->getJson('/api/v2/changes')->assertStatus(422)->assertJsonPath('error.code', 'admin_email_required');
        $this->withToken('wrong')->getJson('/api/v2/changes?admin_email='.$this->admin->email)->assertStatus(401);

        Flags::set($this->admin->id, 'change_log.enabled', false);
        $this->sync()->assertStatus(403)->assertJsonPath('error.code', 'change_log_disabled');
    }

    public function test_an_employee_email_is_not_an_account(): void
    {
        $employee = User::factory()->create(['admin_id' => $this->admin->id]);
        $employee->assignRole('Admin');
        $this->withToken('test-master')->getJson('/api/v2/changes?admin_email='.$employee->email)->assertStatus(404);
    }

    /* ---------------- MCP ---------------- */

    public function test_the_mcp_tool_is_listed_and_returns_the_same_feed(): void
    {
        $tools = $this->withToken('test-master')->postJson('/api/mcp/main', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools');
        $this->assertContains('sync_changes', array_column($tools, 'name'));

        $this->lead('Ravi');
        $result = $this->mcp(['limit' => 1]);
        $this->assertFalse($result['isError']);
        $this->assertSame('contact.created', $result['structuredContent']['changes'][0]['event']);
        $this->assertTrue($result['structuredContent']['has_more']);

        $next = $this->mcp(['since' => $result['structuredContent']['next_cursor']]);
        $this->assertSame(['lead.created'], array_column($next['structuredContent']['changes'], 'event'));

        $bad = $this->mcp(['since' => 'nope']);
        $this->assertTrue($bad['isError']);
        $this->assertStringStartsWith('invalid_cursor:', $bad['content'][0]['text']);
    }

    /* ---------------- retention ---------------- */

    public function test_purge_keeps_recent_rows_and_an_old_cursor_then_expires(): void
    {
        $this->lead('Old');
        $cursorBefore = ChangeFeed::encode(0);
        DB::table('change_events')->update(['occurred_at' => now()->subDays(40)]);
        $this->lead('New');

        Artisan::call('changes:purge');

        $this->assertSame(2, ChangeEvent::count());
        $this->sync(['since' => $cursorBefore])->assertStatus(410)->assertJsonPath('error.code', 'cursor_expired');
        $this->assertCount(2, $this->sync()->json('changes'));

        try {
            ChangeFeed::read($this->admin->id, $cursorBefore);
            $this->fail('expected cursor_expired');
        } catch (ChangeFeedException $e) {
            $this->assertSame('cursor_expired', $e->reason);
        }
    }
}
