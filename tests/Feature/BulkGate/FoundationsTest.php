<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\BulkGateServiceProvider;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\Models\User;
use App\SetuPro\Services\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tests\TestCase;

/** Step 1 of the bulk gate: switches, the change-origin context, and its trip through the queue. */
class FoundationsTest extends TestCase
{
    use RefreshDatabase;

    public static array $seen = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$seen = [];
        Origin::reset();
    }

    protected function tearDown(): void
    {
        Origin::reset();
        parent::tearDown();
    }

    /* ---------------- switches ---------------- */

    public function test_everything_is_off_by_default(): void
    {
        $admin = User::factory()->create();

        foreach (['change_log', 'webhooks_v2', 'bulk_lane', 'ops_alerts'] as $flag) {
            $this->assertFalse(Flags::global($flag), $flag);
        }
        $this->assertFalse(Flags::changeLog($admin->id));
        $this->assertFalse(Flags::webhooksV2($admin->id));
        $this->assertFalse(Flags::bulkLane($admin->id, 'imports'));
        $this->assertSame('off', Flags::rateLimitMode());
        // The one exception: bulk webhooks have their own queue by default (webhook lanes, config/webhooks.php).
        $this->assertSame('webhooks-bulk', config('bulkgate.webhooks_bulk_queue'));
    }

    public function test_a_feature_needs_both_the_global_switch_and_the_company_setting(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        Flags::set($a->id, 'change_log.enabled', true);
        $this->assertFalse(Flags::changeLog($a->id), 'company on, global off');

        config(['bulkgate.flags.change_log' => true]);
        $this->assertTrue(Flags::changeLog($a->id));
        $this->assertFalse(Flags::changeLog($b->id), 'global on, other company off');

        Flags::set($a->id, 'change_log.enabled', false);
        $this->assertFalse(Flags::changeLog($a->id));
        $this->assertSame('0', DB::table('setu_settings')->where('admin_id', $a->id)->where('key', 'change_log.enabled')->value('value'));
    }

    public function test_bulk_lane_paths_are_switched_one_by_one(): void
    {
        $admin = User::factory()->create();
        config(['bulkgate.flags.bulk_lane' => true]);
        Flags::set($admin->id, 'bulk_lane.imports', true);

        $this->assertTrue(Flags::bulkLane($admin->id, 'imports'));
        $this->assertFalse(Flags::bulkLane($admin->id, 'telecaller'));
    }

    public function test_unknown_settings_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Flags::enabled(1, 'something.else');
    }

    public function test_company_numbers_fall_back_to_the_default(): void
    {
        $admin = User::factory()->create();
        $this->assertSame(120, Flags::companyInt($admin->id, 'rate_limit.live_per_min', 120));

        Settings::put($admin->id, ['rate_limit.live_per_min' => '300']);
        $this->assertSame(300, Flags::companyInt($admin->id, 'rate_limit.live_per_min', 120));

        Settings::put($admin->id, ['rate_limit.live_per_min' => 'abc']);
        $this->assertSame(120, Flags::companyInt($admin->id, 'rate_limit.live_per_min', 120));
    }

    public function test_a_bad_rate_limit_mode_counts_as_off(): void
    {
        config(['bulkgate.rate_limit.mode' => 'ENFORCE']);
        $this->assertSame('enforce', Flags::rateLimitMode());
        config(['bulkgate.rate_limit.mode' => 'loud']);
        $this->assertSame('off', Flags::rateLimitMode());
    }

    /* ---------------- origin of HTTP requests ---------------- */

    public function test_requests_get_their_origin_from_the_route(): void
    {
        Route::get('api/mcp/zz-origin-probe', fn () => Origin::origin());
        Route::get('api/v1/zz-origin-probe', fn () => Origin::origin());
        Route::get('zz-origin-probe', fn () => Origin::origin());

        $this->get('/api/mcp/zz-origin-probe')->assertSeeText('mcp');
        $this->get('/api/v1/zz-origin-probe')->assertSeeText('api');
        $this->get('/zz-origin-probe')->assertSeeText('user');
    }

    /* ---------------- origin through the queue ---------------- */

    public function test_a_job_dispatched_inside_a_run_keeps_the_context_on_the_sync_queue(): void
    {
        Origin::run('import', 'batch-sync', fn () => OriginProbeJob::dispatch('inside'));
        OriginProbeJob::dispatch('outside');

        $this->assertSame(['origin' => 'import', 'bulk_batch_id' => 'batch-sync'], self::$seen['inside']);
        $this->assertSame(['origin' => 'system', 'bulk_batch_id' => null], self::$seen['outside']);
        $this->assertFalse(Origin::isExplicit(), 'the worker context is popped after the job');
    }

    public function test_a_job_on_the_database_queue_runs_with_the_context_it_was_dispatched_with(): void
    {
        config(['queue.default' => 'database']);

        Origin::run('telecaller_sync', 'batch-db', fn () => OriginProbeJob::dispatch('queued'));
        OriginProbeJob::dispatch('plain');

        $payloads = DB::table('jobs')->orderBy('id')->pluck('payload')->map(fn ($p) => json_decode($p, true));
        $this->assertSame(['origin' => 'telecaller_sync', 'bulk_batch_id' => 'batch-db'], $payloads[0][BulkGateServiceProvider::PAYLOAD_KEY]);
        $this->assertArrayNotHasKey(BulkGateServiceProvider::PAYLOAD_KEY, $payloads[1], 'jobs outside a run are unchanged');

        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);

        $this->assertSame(['origin' => 'telecaller_sync', 'bulk_batch_id' => 'batch-db'], self::$seen['queued']);
        $this->assertSame(['origin' => 'system', 'bulk_batch_id' => null], self::$seen['plain']);
        $this->assertFalse(Origin::isExplicit());
    }

    public function test_a_failing_job_still_pops_its_context(): void
    {
        try {
            Origin::run('bulk_action', 'batch-fail', fn () => OriginProbeJob::dispatch('fail', true));
        } catch (\RuntimeException $e) {
            // the sync queue rethrows
        }
        $this->assertSame('bulk_action', self::$seen['fail']['origin']);
        $this->assertFalse(Origin::isExplicit());
    }
}

class OriginProbeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public function __construct(public string $name, public bool $fail = false) {}

    public function handle(): void
    {
        FoundationsTest::$seen[$this->name] = Origin::current();
        if ($this->fail) {
            throw new \RuntimeException('probe failure');
        }
    }
}
