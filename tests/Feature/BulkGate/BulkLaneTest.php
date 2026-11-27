<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\Bulk\BulkLane;
use App\BulkGate\Bulk\BulkWorker;
use App\BulkGate\Bulk\Handlers\JobHandler;
use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Bulk\Models\BulkJobItem;
use App\BulkGate\Bulk\Throttle;
use App\BulkGate\Changes\ChangeEvent;
use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Changes\OpenWrites;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WebhookEndpoint;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bulk gate step 8a: the bulk lane. */
class BulkLaneTest extends TestCase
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
        config(['bulkgate.flags.change_log' => true, 'bulkgate.flags.bulk_lane' => true,
            'mcp.master_token' => 'test-master', 'mcp.connections.main.token' => 'test-master']);
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $this->admin = $this->company('Unicrop Test');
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

    private function company(string $name): User
    {
        $u = User::factory()->create(['name' => $name]);
        $u->assignRole('Admin');
        Flags::set($u->id, 'change_log.enabled', true);
        Flags::set($u->id, 'bulk_lane.api', true);

        return $u;
    }

    private function lead(string $title, ?User $company = null): Lead
    {
        $company ??= $this->admin;
        $c = Contact::create(['name' => $title, 'admin_id' => $company->id, 'created_by' => $company->id]);

        return Lead::create(['contact_id' => $c->id, 'title' => $title, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->new->id,
            'status' => 'open', 'admin_id' => $company->id, 'assigned_to' => $company->id]);
    }

    private function mcp(string $tool, array $args): array
    {
        return $this->withToken('test-master')->postJson('/api/mcp/main', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => ['admin_email' => $this->admin->email] + $args],
        ])->assertOk()->json('result');
    }

    private function work(int $rounds = 5): void
    {
        for ($i = 0; $i < $rounds; $i++) {
            app(BulkWorker::class)->round();
        }
    }

    /** @return array<int, array> */
    private function resultLines(string $url): array
    {
        return array_map(fn ($l) => json_decode($l, true), array_values(array_filter(explode("\n", $this->get($url)->assertOk()->streamedContent()))));
    }

    /* ---------------- the four job types ---------------- */

    public function test_read_leads_over_mcp_with_status_result_and_job_completed(): void
    {
        $a = $this->lead('A');
        $b = $this->lead('B');
        $sub = $this->mcp('bulk_submit', ['type' => 'read_leads', 'items' => [$a->id, 987654, $b->id], 'params' => ['include' => ['notes']]]);
        $this->assertFalse($sub['isError'], json_encode($sub));
        $jobId = $sub['structuredContent']['job_id'];
        $this->assertSame(['queued', 3], [$sub['structuredContent']['status'], $sub['structuredContent']['total']]);

        Artisan::call('bulk:work', ['--once' => true]);

        $status = $this->mcp('bulk_status', ['job_id' => $jobId])['structuredContent'];
        $this->assertSame(['done', 3, 2, 1, 0], [$status['status'], $status['total'], $status['done'], $status['failed'], $status['pending']]);
        $this->assertEquals(100, $status['percent']);

        $lines = $this->resultLines($this->mcp('bulk_result', ['job_id' => $jobId])['structuredContent']['result_url']);
        $this->assertSame([1, 2, 3], array_column($lines, 'seq'));
        $this->assertSame(['done', 'failed', 'done'], array_column($lines, 'status'));
        $this->assertSame($a->id, $lines[0]['result']['lead']['id']);
        $this->assertSame(['lead', 'notes'], array_keys($lines[0]['result']));
        $this->assertSame('Lead not found in this account.', $lines[1]['error']);

        $done = ChangeEvent::where('event_type', 'job.completed')->sole();
        $this->assertSame($jobId, $done->payload['job']['job_id']);
        $this->assertNull($done->bulk_batch_id, 'summary-mode webhooks still get it');
        $this->assertArrayHasKey('result_url', $done->payload['job']);
    }

    public function test_create_notes_over_rest_are_one_bulk_batch(): void
    {
        $a = $this->lead('A');
        $b = $this->lead('B');
        $res = $this->withToken('test-master')->postJson('/api/v2/bulk?admin_email='.$this->admin->email, [
            'type' => 'create_notes', 'items' => [['lead_id' => $a->id, 'content' => 'Called A'], ['lead_id' => $b->id, 'content' => 'Called B']],
        ])->assertStatus(202)->json();

        $this->work();

        $this->assertSame(['Called A', 'Called B'], Notes::orderBy('id')->pluck('note')->all());
        $job = BulkJob::where('uuid', $res['job_id'])->sole();
        $events = ChangeEvent::where('event_type', 'note.created')->get();
        $this->assertSame(['bulk_action'], $events->pluck('origin')->unique()->values()->all());
        $this->assertSame([$job->bulk_batch_id], $events->pluck('bulk_batch_id')->unique()->values()->all());
        $this->withToken('test-master')->getJson("/api/v2/bulk/{$job->uuid}?admin_email=".$this->admin->email)->assertOk()->assertJsonPath('done', 2);
    }

    public function test_update_leads_moves_stages_and_sets_fields_and_reports_bad_items(): void
    {
        $a = $this->lead('A');
        $job = BulkLane::submit($this->admin->id, 'update_leads', [
            ['lead_id' => $a->id, 'stage_id' => $this->demo->id, 'priority' => 'high'],
            ['lead_id' => 987654, 'title' => 'Ghost'],
        ]);
        $this->work();

        $this->assertSame([$this->demo->id, 'high'], [(int) $a->fresh()->stage_id, $a->fresh()->priority]);
        $this->assertSame(1, ChangeEvent::where('event_type', 'lead.stage_changed')->where('subject_id', $a->id)->count());
        $items = BulkJobItem::where('bulk_job_id', $job->id)->orderBy('seq')->get();
        $this->assertSame(['done', 'failed'], $items->pluck('status')->all());
        $this->assertStringContainsString('987654', $items[1]->error);
        $this->assertSame('done', $job->fresh()->status);
    }

    public function test_import_contacts_maps_skipped_rows_back_to_items(): void
    {
        $job = BulkLane::submit($this->admin->id, 'import_contacts',
            [['Ravi', '9800000001'], ['', '9800000002'], ['Mahesh', '9800000003']],
            ['mapping' => ['0' => 'name', '1' => 'phone_1'], 'file_name' => 'farmers.csv']);
        $this->work();

        $this->assertSame(['Ravi', 'Mahesh'], Contact::orderBy('id')->pluck('name')->all());
        $items = BulkJobItem::where('bulk_job_id', $job->id)->orderBy('seq')->get();
        $this->assertSame(['done', 'failed', 'done'], $items->pluck('status')->all());
        $this->assertSame('Full Name is empty', $items[1]->error);
        $this->assertSame(['import'], ChangeEvent::where('event_type', 'contact.created')->pluck('origin')->unique()->values()->all());
    }

    /* ---------------- submit checks ---------------- */

    public function test_bad_jobs_are_refused_before_they_are_queued(): void
    {
        $bad = [
            [['type' => 'drop_tables', 'items' => [1]], 'type must be one of'],
            [['type' => 'read_leads', 'items' => []], 'items is empty'],
            [['type' => 'read_leads', 'items' => ['x']], 'items[0] must be a lead id'],
            [['type' => 'create_notes', 'items' => [['lead_id' => 1]]], 'items[0] must be {lead_id, content}'],
            [['type' => 'update_leads', 'items' => [['lead_id' => 1]]], 'changes nothing'],
            [['type' => 'import_contacts', 'items' => [['a', 'b']], 'params' => ['mapping' => ['0' => 'name']]], 'phone_1'],
        ];
        foreach ($bad as [$args, $message]) {
            $res = $this->mcp('bulk_submit', $args);
            $this->assertTrue($res['isError'], json_encode($args));
            $this->assertStringContainsString($message, $res['content'][0]['text']);
        }
        config(['bulkgate.bulk_lane.max_items_per_job' => 2]);
        $this->assertStringContainsString('At most 2 items', $this->mcp('bulk_submit', ['type' => 'read_leads', 'items' => [1, 2, 3]])['content'][0]['text']);
        $this->assertSame(0, BulkJob::count());

        Flags::set($this->admin->id, 'bulk_lane.api', false);
        $this->assertStringStartsWith('bulk_lane_disabled', $this->mcp('bulk_submit', ['type' => 'read_leads', 'items' => [1]])['content'][0]['text']);
        $this->withToken('test-master')->postJson('/api/v2/bulk?admin_email='.$this->admin->email, ['type' => 'read_leads', 'items' => [1]])
            ->assertStatus(403)->assertJsonPath('error.code', 'bulk_lane_disabled');
    }

    public function test_another_companys_job_is_not_visible(): void
    {
        $other = $this->company('Other');
        $job = BulkLane::submit($other->id, 'read_leads', [1]);

        $this->assertTrue($this->mcp('bulk_status', ['job_id' => $job->uuid])['isError']);
        $this->withToken('test-master')->getJson("/api/v2/bulk/{$job->uuid}?admin_email=".$this->admin->email)->assertNotFound();
    }

    /* ---------------- fairness, caps, throttle ---------------- */

    public function test_companies_take_turns_a_small_job_is_not_stuck_behind_a_big_one(): void
    {
        $big = $this->company('Big Co');
        $bigJob = BulkLane::submit($big->id, 'read_leads', range(1, 120));
        $small = BulkLane::submit($this->admin->id, 'read_leads', [1, 2, 3]);

        app(BulkWorker::class)->round();

        $this->assertTrue($small->fresh()->isFinished(), 'served in the first round');
        $this->assertSame(0, BulkJobItem::where('bulk_job_id', $small->id)->where('status', 'pending')->count());
        $this->assertSame(50, BulkJobItem::where('bulk_job_id', $bigJob->id)->where('status', '!=', 'pending')->count(), 'one chunk of 50');
        $this->assertSame('running', $bigJob->fresh()->status);
    }

    public function test_per_company_minute_cap_and_priority(): void
    {
        config(['bulkgate.bulk_lane.company_max_items_per_min' => 50]);
        $low = BulkLane::submit($this->admin->id, 'read_leads', range(1, 60), [], ['priority' => 2]);
        $high = BulkLane::submit($this->admin->id, 'read_leads', range(1, 60), [], ['priority' => 8]);

        app(BulkWorker::class)->round();
        app(BulkWorker::class)->round();

        $this->assertSame(50, BulkJobItem::where('bulk_job_id', $high->id)->where('status', '!=', 'pending')->count(), 'higher priority first');
        $this->assertSame(0, BulkJobItem::where('bulk_job_id', $low->id)->where('status', '!=', 'pending')->count(), 'cap of 50 a minute reached');

        $this->travel(61)->seconds();
        app(BulkWorker::class)->round();
        $this->assertSame(60, BulkJobItem::where('bulk_job_id', $high->id)->where('status', '!=', 'pending')->count());
    }

    public function test_the_lane_slows_down_when_webhooks_back_up(): void
    {
        $throttle = app(Throttle::class);
        $throttle->reset();
        $this->assertSame(50, $throttle->chunkSize());

        config(['bulkgate.bulk_lane.throttle.webhook_backlog' => 0]);
        $ep = WebhookEndpoint::create(['admin_id' => $this->admin->id, 'name' => 'X', 'url' => 'https://hooks.example.com/x', 'secret' => 's', 'events' => ['*'], 'is_active' => true]);
        DB::table('webhook_deliveries')->insert(['webhook_endpoint_id' => $ep->id, 'admin_id' => $this->admin->id, 'event' => 'lead.created', 'event_id' => 'e', 'delivery_id' => 'd',
            'payload' => '{}', 'status' => 'pending', 'attempts' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $throttle->reset();

        $this->assertSame(['webhook backlog 1'], $throttle->pressure());
        $this->assertGreaterThan(0, $throttle->afterChunk(100));
        $this->assertSame(25, $throttle->chunkSize());
        $throttle->afterChunk(100);
        $this->assertSame(12, $throttle->chunkSize());

        config(['bulkgate.bulk_lane.throttle.webhook_backlog' => 2000]);
        $throttle->reset();
        Cache::put('bulkgate:bulk_lane:chunk_size', 12, 60);
        $this->assertSame(0, $throttle->afterChunk(100));
        $this->assertSame(22, $throttle->chunkSize(), 'grows back by 10');
    }

    /* ---------------- cancel, crashes, resume ---------------- */

    public function test_cancel_skips_what_has_not_run(): void
    {
        $job = BulkLane::submit($this->admin->id, 'read_leads', range(1, 120));
        app(BulkWorker::class)->round();

        $res = $this->mcp('bulk_cancel', ['job_id' => $job->uuid])['structuredContent'];
        $this->assertSame(['cancelled', 0], [$res['status'], $res['pending']]);
        $this->assertSame(70, BulkJobItem::where('bulk_job_id', $job->id)->where('status', 'skipped')->count());
        $this->work();
        $this->assertSame(50, BulkJobItem::where('bulk_job_id', $job->id)->whereIn('status', ['done', 'failed'])->count(), 'nothing more ran');
    }

    public function test_a_chunk_that_crashes_is_retried_and_its_items_fail_after_three_tries(): void
    {
        BulkLane::registerType('test_crash', CrashingHandler::class);
        CrashingHandler::$crashes = 1;
        $job = BulkLane::submit($this->admin->id, 'test_crash', [1, 2], [], ['internal' => true]);

        app(BulkWorker::class)->round();       // crashes after recording item 1
        $this->assertSame(['done', 'pending'], BulkJobItem::where('bulk_job_id', $job->id)->orderBy('seq')->pluck('status')->all());
        app(BulkWorker::class)->round();       // resumes at item 2
        $this->assertSame('done', $job->fresh()->status);

        CrashingHandler::$crashes = 99;
        $stuck = BulkLane::submit($this->admin->id, 'test_crash', [7], [], ['internal' => true]);
        $this->work(4);
        $this->assertSame(['failed', 'Gave up after 3 tries.'], [BulkJobItem::where('bulk_job_id', $stuck->id)->value('status'), BulkJobItem::where('bulk_job_id', $stuck->id)->value('error')]);
        $this->assertSame('failed', $stuck->fresh()->status);
        $this->assertSame(1, ChangeEvent::where('event_type', 'job.failed')->count());
    }

    public function test_tools_are_listed(): void
    {
        $names = array_column($this->withToken('test-master')->postJson('/api/mcp/main', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'), 'name');
        foreach (['bulk_submit', 'bulk_status', 'bulk_result', 'bulk_cancel'] as $tool) {
            $this->assertContains($tool, $names);
        }
    }
}

/** Records the first item, then crashes while $crashes > 0 (test only). */
class CrashingHandler implements JobHandler
{
    public static int $crashes = 0;

    public function validate(array $params, array $items, int $companyId): void {}

    public function run(BulkJob $job, User $admin, Collection $items, Closure $record): void
    {
        foreach ($items as $i => $item) {
            if ($i > 0 && self::$crashes > 0 || (self::$crashes > 50)) {
                self::$crashes--;
                throw new \RuntimeException('boom');
            }
            $record($item->seq, true, ['ok' => $item->payload]);
        }
    }
}
