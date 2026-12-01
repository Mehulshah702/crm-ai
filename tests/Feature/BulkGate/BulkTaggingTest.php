<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\Bulk\TelecallerBatch;
use App\BulkGate\Changes\ChangeEvent;
use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Changes\OpenWrites;
use App\BulkGate\Flags;
use App\BulkGate\Http\BulkRequest;
use App\BulkGate\Origin;
use App\Jobs\SendWebhookJob;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\ContactImportService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bulk gate step 6: every bulk path carries origin + bulk batch; optional separate queue for bulk webhooks. */
class BulkTaggingTest extends TestCase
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
        OpenWrites::$baseLevel = 1;
        OpenWrites::reset();
        config(['webhooks.allow_private_hosts' => true, 'bulkgate.flags.change_log' => true,
            'mcp.master_token' => 'test-master', 'mcp.connections.main.token' => 'test-master']);

        $perms = ['lead.view', 'lead.edit', 'lead.assign', 'lead.delete', 'pipeline.view'];
        foreach ($perms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web'])->givePermissionTo($perms);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        Flags::set($this->admin->id, 'change_log.enabled', true);
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'created_by' => $this->admin->id, 'admin_id' => $this->admin->id]);
        $this->new = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'New', 'position' => 1]);
        $this->demo = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'Demo', 'position' => 2]);
    }

    protected function tearDown(): void
    {
        OpenWrites::reset();
        OpenWrites::$baseLevel = 0;
        Origin::reset();
        ChangeLog::reset();
        parent::tearDown();
    }

    private function endpoint(): WebhookEndpoint
    {
        return WebhookEndpoint::create(['admin_id' => $this->admin->id, 'name' => 'Spark', 'url' => 'https://hooks.example.com/spark',
            'secret' => 'whsec_test', 'events' => ['*'], 'is_active' => true]);
    }

    private function lead(string $title): Lead
    {
        $c = Contact::create(['name' => $title, 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);

        return Lead::create(['contact_id' => $c->id, 'title' => $title, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->new->id,
            'status' => 'open', 'admin_id' => $this->admin->id, 'assigned_to' => $this->admin->id]);
    }

    /* ---------------- legacy webhooks: separate queue for bulk ---------------- */

    public function test_without_the_setting_every_delivery_stays_on_the_normal_queue(): void
    {
        // Every lane switched off in .env (WEBHOOKS_BULK_QUEUE= etc.): everything on the normal queue, as before lanes.
        config(['bulkgate.webhooks_bulk_queue' => null, 'webhooks.live_queue' => null, 'webhooks.low_queue' => null]);
        $this->endpoint();
        Origin::runBatch('import', fn () => $this->lead('Bulk'));
        $this->lead('Live');

        Queue::assertPushedOn('webhooks', SendWebhookJob::class);
        Queue::assertNotPushed(SendWebhookJob::class, fn ($job, $queue) => $queue !== 'webhooks');
    }

    public function test_with_the_setting_bulk_deliveries_go_to_their_own_queue_and_payloads_do_not_change(): void
    {
        config(['bulkgate.webhooks_bulk_queue' => 'webhooks-bulk']);
        $this->endpoint();

        $batch = Origin::runBatch('import', function ($id) {
            $this->lead('Bulk');

            return $id;
        });
        $this->lead('Live');

        $bulk = WebhookDelivery::where('bulk_batch_id', $batch)->get();
        $live = WebhookDelivery::whereNull('bulk_batch_id')->get();
        $this->assertSame(['contact.created', 'lead.created'], $bulk->pluck('event')->all());
        $this->assertSame(['import', 'import'], $bulk->pluck('origin')->all());
        $this->assertSame(['contact.created', 'lead.created'], $live->pluck('event')->all());

        $queues = [];
        Queue::assertPushed(SendWebhookJob::class, function ($job, $queue) use (&$queues) {
            $queues[$job->deliveryId ?? $job->id ?? count($queues)] = $queue;

            return true;
        });
        // Live: contact.created on the normal queue, lead.created on the live lane; bulk: both on the bulk queue.
        $this->assertSame(['webhooks', 'webhooks-bulk', 'webhooks-bulk', 'webhooks-live'], collect($queues)->values()->sort()->values()->all());

        // The body a receiver gets is exactly the v1 envelope: no origin, no batch.
        $payload = $bulk->first()->payload;
        $this->assertSame(['id', 'event', 'created_at', 'account', 'data'], array_keys($payload));
    }

    public function test_retries_of_bulk_deliveries_stay_on_the_bulk_queue(): void
    {
        config(['bulkgate.webhooks_bulk_queue' => 'webhooks-bulk']);
        $this->endpoint();
        Origin::runBatch('import', fn () => $this->lead('Bulk'));
        WebhookDelivery::query()->update(['status' => WebhookDelivery::RETRYING, 'next_attempt_at' => now()->subMinute()]);
        Queue::fake();

        Artisan::call('webhooks:work');

        Queue::assertPushedOn('webhooks-bulk', SendWebhookJob::class);
        Queue::assertNotPushed(SendWebhookJob::class, fn ($job, $queue) => $queue === 'webhooks');
    }

    /* ---------------- imports ---------------- */

    public function test_an_import_is_one_batch_and_the_import_row_remembers_it(): void
    {
        $result = app(ContactImportService::class)->importRows(
            [['Ravi', '9800000001'], ['Mahesh', '9800000002']], 'farmers.csv', $this->admin, [0 => 'name', 1 => 'phone_1'],
            ContactImportService::ON_DUPLICATE_SKIP, [], $this->pipeline->id, $this->new->id);

        $events = ChangeEvent::orderBy('id')->get();
        $this->assertNotEmpty($events);
        $this->assertSame(['import'], $events->pluck('origin')->unique()->values()->all());
        $this->assertCount(1, $events->pluck('bulk_batch_id')->unique());
        $batchId = $events->first()->bulk_batch_id;
        $this->assertNotNull($batchId);
        $this->assertSame($batchId, DB::table('contact_import_batches')->value('bulk_batch_id'));
        $this->assertSame(2, ChangeEvent::where('event_type', 'contact.created')->count());
        $this->assertFalse(Origin::isExplicit(), 'context restored');
        $this->assertIsArray($result);
    }

    public function test_an_import_inside_a_sheet_sync_keeps_the_sync_batch(): void
    {
        $sync = Origin::runBatch('sheet_sync', function ($id) {
            app(ContactImportService::class)->importRows([['Ravi', '9800000001']], 'Sheet', $this->admin, [0 => 'name', 1 => 'phone_1']);

            return $id;
        });

        $this->assertSame(['sheet_sync'], ChangeEvent::pluck('origin')->unique()->values()->all());
        $this->assertSame([$sync], ChangeEvent::pluck('bulk_batch_id')->unique()->values()->all());
    }

    /* ---------------- telecaller ---------------- */

    public function test_old_telecaller_events_share_a_catch_up_batch_and_fresh_ones_stay_live(): void
    {
        $old = ['data' => ['call' => ['updated_at' => now()->subHours(3)->toIso8601String()]]];
        $fresh = ['data' => ['call' => ['updated_at' => now()->subMinute()->toIso8601String()]]];

        $a = TelecallerBatch::run(7, $old, fn () => Origin::current());
        $b = TelecallerBatch::run(7, $old, fn () => Origin::current());
        $live = TelecallerBatch::run(7, $fresh, fn () => Origin::current());
        $otherCompany = TelecallerBatch::run(8, $old, fn () => Origin::current());

        $this->assertSame('telecaller_sync', $a['origin']);
        $this->assertNotNull($a['bulk_batch_id']);
        $this->assertSame($a['bulk_batch_id'], $b['bulk_batch_id']);
        $this->assertSame(['origin' => 'telecaller_sync', 'bulk_batch_id' => null], $live);
        $this->assertNotSame($a['bulk_batch_id'], $otherCompany['bulk_batch_id']);

        // After the idle gap a new catch-up batch starts.
        $this->travel(config('bulkgate.telecaller.batch_idle_seconds') + 5)->seconds();
        $this->assertNotSame($a['bulk_batch_id'], TelecallerBatch::run(7, $old, fn () => Origin::bulkBatchId()));
    }

    public function test_telecaller_event_time_comes_from_the_record(): void
    {
        $this->assertSame('2026-01-02', TelecallerBatch::eventTime(['data' => ['lead' => ['updated_at' => '2026-01-02T10:00:00+05:30']]])->toDateString());
        $this->assertSame('2026-01-03', TelecallerBatch::eventTime(['data' => ['note' => ['created_at' => '2026-01-03 09:00:00']]])->toDateString());
        $this->assertNull(TelecallerBatch::eventTime(['data' => []]));
        $this->assertNull(TelecallerBatch::eventTime(['data' => ['call' => ['updated_at' => 'not a date']]]));
    }

    /* ---------------- bulk actions (screens and MCP) ---------------- */

    public function test_a_bulk_stage_move_from_the_board_is_one_batch(): void
    {
        $a = $this->lead('A');
        $b = $this->lead('B');
        ChangeEvent::query()->delete();

        $this->actingAs($this->admin)->postJson('/leads/bulk-action', ['action' => 'change_stage', 'lead_ids' => [$a->id, $b->id], 'stage_id' => $this->demo->id])
            ->assertSuccessful();

        $moves = ChangeEvent::where('event_type', 'lead.stage_changed')->get();
        $this->assertSame([$a->id, $b->id], $moves->pluck('subject_id')->sort()->values()->all());
        $this->assertSame(['bulk_action'], $moves->pluck('origin')->unique()->values()->all());
        $this->assertCount(1, $moves->pluck('bulk_batch_id')->unique());
        $this->assertNotNull($moves->first()->bulk_batch_id);
    }

    public function test_an_mcp_bulk_tool_is_one_batch_and_a_single_tool_is_not(): void
    {
        $a = $this->lead('A');
        $b = $this->lead('B');
        ChangeEvent::query()->delete();
        $call = fn (string $tool, array $args) => $this->withToken('test-master')->postJson('/api/mcp/main', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => ['admin_email' => $this->admin->email] + $args],
        ])->assertOk()->json('result');

        $res = $call('bulk_update_leads', ['action' => 'won', 'lead_ids' => [$a->id, $b->id]]);
        $this->assertFalse($res['isError'], json_encode($res));
        $won = ChangeEvent::where('event_type', 'lead.status_changed')->get();
        $this->assertCount(2, $won);
        $this->assertSame(['bulk_action'], $won->pluck('origin')->unique()->values()->all());
        $this->assertCount(1, $won->pluck('bulk_batch_id')->unique());

        $call('create_lead_note', ['lead_id' => $a->id, 'content' => 'single']);
        $note = ChangeEvent::where('event_type', 'note.created')->sole();
        $this->assertSame(['mcp', null], [$note->origin, $note->bulk_batch_id]);
    }

    public function test_the_bulk_middleware_uses_the_campaign_batch_id(): void
    {
        $mw = new BulkRequest;
        $request = Request::create('/x', 'POST');
        $batch = new class extends Model
        {
            protected $table = 'bulk_whatsapp_batches';
        };
        $batch->id = 42;
        $route = new Route('POST', '/x/{batch}', []);
        $route->bind($request);
        $route->setParameter('batch', $batch);
        $request->setRouteResolver(fn () => $route);

        $seen = $mw->handle($request, fn () => Origin::current());
        $this->assertSame(['origin' => 'bulk_action', 'bulk_batch_id' => 'bulk_whatsapp_batches:42'], $seen);
        $this->assertFalse(Origin::isExplicit());
    }
}
