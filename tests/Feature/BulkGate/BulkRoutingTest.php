<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\Bulk\BulkWorker;
use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Bulk\Routed\CampaignSend;
use App\BulkGate\Changes\ChangeEvent;
use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Changes\OpenWrites;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Telecaller\Models\TelecallerEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bulk gate step 8b: existing bulk processes in the bulk lane, one company setting each. */
class BulkRoutingTest extends TestCase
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
        Cache::flush();
        RecipientProbeJob::$handled = [];
        config(['bulkgate.flags.change_log' => true, 'bulkgate.flags.bulk_lane' => true, 'bulkgate.bulk_lane.board_threshold' => 2,
            'mcp.master_token' => 'test-master', 'mcp.connections.main.token' => 'test-master', 'telecaller.webhook_secret' => 'tc-secret']);

        $perms = ['lead.view', 'lead.edit', 'lead.assign', 'lead.delete', 'pipeline.view'];
        foreach ($perms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web'])->givePermissionTo($perms);
        $this->admin = User::factory()->create(['name' => 'Unicrop Test']);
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

    private function lead(string $title): Lead
    {
        $c = Contact::create(['name' => $title, 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);

        return Lead::create(['contact_id' => $c->id, 'title' => $title, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->new->id,
            'status' => 'open', 'admin_id' => $this->admin->id, 'assigned_to' => $this->admin->id]);
    }

    private function work(): void
    {
        for ($i = 0; $i < 5; $i++) {
            app(BulkWorker::class)->round();
        }
    }

    /* ---------------- bulk SMS / WhatsApp / email campaigns ---------------- */

    public function test_without_the_setting_a_campaign_queues_one_job_per_recipient_as_before(): void
    {
        CampaignSend::queue($this->admin->id, [11, 12], fn ($id) => new RecipientProbeJob($id));

        Queue::assertPushed(RecipientProbeJob::class, 2);
        $this->assertSame(0, BulkJob::count());
    }

    public function test_with_the_setting_a_campaign_is_one_lane_job_running_the_same_per_recipient_jobs(): void
    {
        Flags::set($this->admin->id, 'bulk_lane.bulk_messages', true);
        $job = Origin::run('bulk_action', 'bulk_whatsapp_batches:42',
            fn () => CampaignSend::queue($this->admin->id, [11, 12, 13], fn ($id) => new RecipientProbeJob($id, $id === 12)));

        Queue::assertNothingPushed();
        $this->assertSame(['campaign_send', 'bulk_whatsapp_batches:42', 3], [$job->type, $job->bulk_batch_id, (int) $job->total]);
        $this->assertStringNotContainsString('secret-key', (string) \DB::table('bulk_job_items')->value('payload'), 'jobs are encrypted at rest');

        $this->work();

        $this->assertSame([11, 12, 13], RecipientProbeJob::$handled);
        $this->assertSame([12], RecipientProbeJob::$failed, "the job's own failed() ran");
        $this->assertSame(['done', 2, 1], [$job->fresh()->status, (int) $job->fresh()->done_count, (int) $job->fresh()->failed_count]);
    }

    /* ---------------- board bulk moves ---------------- */

    public function test_a_big_board_move_goes_to_the_lane_and_a_small_one_runs_now(): void
    {
        Flags::set($this->admin->id, 'bulk_lane.bulk_moves', true);
        $leads = [$this->lead('A'), $this->lead('B'), $this->lead('C')];
        $ids = array_map(fn ($l) => $l->id, $leads);

        $res = $this->actingAs($this->admin)->postJson('/leads/bulk-action', ['action' => 'change_stage', 'lead_ids' => $ids, 'stage_id' => $this->demo->id])
            ->assertOk()->json();
        $this->assertTrue($res['success']);
        $this->assertTrue($res['queued']);
        $this->assertSame([$this->new->id], Lead::whereIn('id', $ids)->pluck('stage_id')->unique()->values()->all(), 'not moved yet');

        $this->work();

        $this->assertSame([$this->demo->id], Lead::whereIn('id', $ids)->pluck('stage_id')->unique()->values()->all());
        $job = BulkJob::where('uuid', $res['job_id'])->sole();
        $moves = ChangeEvent::where('event_type', 'lead.stage_changed')->get();
        $this->assertCount(3, $moves);
        $this->assertSame([$job->bulk_batch_id], $moves->pluck('bulk_batch_id')->unique()->values()->all());
        $this->assertSame('done', $job->fresh()->status);

        // Two leads (at the threshold) run straight away.
        $this->actingAs($this->admin)->postJson('/leads/bulk-action', ['action' => 'change_stage', 'lead_ids' => [$ids[0], $ids[1]], 'stage_id' => $this->new->id])
            ->assertOk()->assertJsonMissingPath('queued');
        $this->assertSame($this->new->id, (int) $leads[0]->fresh()->stage_id);
    }

    public function test_the_mcp_bulk_tool_is_never_queued(): void
    {
        Flags::set($this->admin->id, 'bulk_lane.bulk_moves', true);
        $ids = [$this->lead('A')->id, $this->lead('B')->id, $this->lead('C')->id];

        $res = $this->withToken('test-master')->postJson('/api/mcp/main', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'bulk_update_leads', 'arguments' => ['admin_email' => $this->admin->email, 'action' => 'change_stage', 'lead_ids' => $ids, 'stage_id' => $this->demo->id]]])
            ->assertOk()->json('result');

        $this->assertFalse($res['isError'], json_encode($res));
        $this->assertSame(0, BulkJob::count());
        $this->assertSame([$this->demo->id], Lead::whereIn('id', $ids)->pluck('stage_id')->unique()->values()->all(), 'moved at once, as before');
    }

    /* ---------------- Telecaller catch-up ---------------- */

    private function telecaller(array $envelope): TestResponse
    {
        $raw = json_encode($envelope);
        $ts = time();

        return $this->call('POST', '/api/v1/telecaller/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TELECALLER_TIMESTAMP' => (string) $ts,
            'HTTP_X_TELECALLER_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$raw, 'tc-secret'),
        ], $raw);
    }

    private function leadEvent(string $eventId, int $tcLeadId, string $phone, \DateTimeInterface $updated): array
    {
        return ['event' => 'lead.created', 'event_id' => $eventId, 'company' => ['name' => 'Unicrop', 'setucrm_admin_email' => $this->admin->email],
            'data' => ['lead' => ['id' => $tcLeadId, 'name' => 'Farmer '.$tcLeadId, 'phone' => $phone, 'updated_at' => $updated->format(DATE_ATOM)]]];
    }

    public function test_telecaller_catch_up_is_queued_and_filed_by_the_lane_while_fresh_events_file_at_once(): void
    {
        Flags::set($this->admin->id, 'bulk_lane.telecaller', true);

        $this->telecaller($this->leadEvent('ev-old-1', 501, '9800000501', now()->subHours(3)))->assertOk();
        $this->telecaller($this->leadEvent('ev-old-2', 502, '9800000502', now()->subHours(3)))->assertOk();
        $this->telecaller($this->leadEvent('ev-new', 503, '9800000503', now()->subMinute()))->assertOk();

        $this->assertSame(['Farmer 503'], Lead::pluck('title')->all(), 'only the fresh one is filed straight away');
        $job = BulkJob::where('type', 'telecaller_events')->sole();
        $this->assertSame([2, 'telecaller_sync'], [(int) $job->total, $job->origin], 'both catch-up events joined one job');
        $this->assertStringContainsString('queued in the bulk lane', TelecallerEvent::where('event_id', 'ev-old-1')->value('message'));

        $this->work();

        $this->assertEqualsCanonicalizing(['Farmer 501', 'Farmer 502', 'Farmer 503'], Lead::pluck('title')->all());
        $this->assertNotNull(TelecallerEvent::where('event_id', 'ev-old-1')->value('lead_id'), 'the log row is completed by the lane');
        $this->assertSame([$job->bulk_batch_id], ChangeEvent::where('event_type', 'lead.created')->whereIn('subject_id', Lead::where('title', '!=', 'Farmer 503')->pluck('id'))->pluck('bulk_batch_id')->unique()->values()->all());
    }

    public function test_without_the_setting_telecaller_catch_up_files_at_once(): void
    {
        $this->telecaller($this->leadEvent('ev-old', 601, '9800000601', now()->subHours(3)))->assertOk();

        $this->assertSame(['Farmer 601'], Lead::pluck('title')->all());
        $this->assertSame(0, BulkJob::count());
    }
}

/** Stands in for SendBulkWhatsappJob in tests. */
class RecipientProbeJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public static array $handled = [];

    public static array $failed = [];

    public string $authKey = 'secret-key';

    public function __construct(public int $recipientId, public bool $explode = false) {}

    public function handle(): void
    {
        self::$handled[] = $this->recipientId;
        if ($this->explode) {
            throw new \RuntimeException('provider down');
        }
    }

    public function failed(\Throwable $e): void
    {
        self::$failed[] = $this->recipientId;
    }
}
