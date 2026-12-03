<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Changes\OpenWrites;
use App\BulkGate\Flags;
use App\BulkGate\Ops\DeliveryAlertMail;
use App\BulkGate\Origin;
use App\BulkGate\RateLimit\TokenBucket;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\SetuPro\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Bulk gate step 9: rate limits, the delivery-health screen and alert emails. */
class RateLimitAndHealthTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Origin::reset();
        ChangeLog::reset();
        OpenWrites::$baseLevel = 1;
        OpenWrites::reset();
        Cache::flush();
        config(['mcp.master_token' => 'test-master', 'mcp.connections.main.token' => 'test-master',
            'bulkgate.flags.change_log' => true, 'bulkgate.flags.bulk_lane' => true]);
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        foreach (['admin', 'other'] as $who) {
            $u = User::factory()->create(['name' => ucfirst($who).' Co']);
            $u->assignRole('Admin');
            Flags::set($u->id, 'change_log.enabled', true);
            Flags::set($u->id, 'bulk_lane.api', true);
            $this->{$who} = $u;
        }
    }

    protected function tearDown(): void
    {
        OpenWrites::reset();
        OpenWrites::$baseLevel = 0;
        parent::tearDown();
    }

    private function call_(string $tool, array $args = [], ?User $as = null): TestResponse
    {
        $as ??= $this->admin;

        return $this->withToken('test-master')->postJson('/api/mcp/main', ['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => ['admin_email' => $as->email] + $args]]);
    }

    /* ---------------- rate limits ---------------- */

    public function test_off_by_default_nothing_changes(): void
    {
        $res = $this->call_('sync_changes')->assertOk();

        $this->assertFalse($res->headers->has('X-RateLimit-Limit'));
        $this->assertSame(0, DB::table('rate_limit_buckets')->count());
    }

    public function test_observe_mode_adds_headers_counts_but_never_refuses(): void
    {
        config(['bulkgate.rate_limit.mode' => 'observe', 'bulkgate.rate_limit.live_per_min' => 3]);

        $first = $this->call_('sync_changes')->assertOk();
        $this->assertSame('3', $first->headers->get('X-RateLimit-Limit'));
        $this->assertSame('2', $first->headers->get('X-RateLimit-Remaining'));
        $this->assertGreaterThan(time(), (int) $first->headers->get('X-RateLimit-Reset'));

        for ($i = 0; $i < 4; $i++) {
            $this->call_('sync_changes')->assertOk();
        }
        $this->assertSame(2, (int) DB::table('rate_limit_hits')->where('company_id', $this->admin->id)->value('observed'));
        $this->assertSame(0, (int) DB::table('rate_limit_hits')->where('company_id', $this->admin->id)->value('refused'));
    }

    public function test_enforce_mode_answers_429_with_retry_after_for_mcp_and_rest(): void
    {
        config(['bulkgate.rate_limit.mode' => 'enforce', 'bulkgate.rate_limit.live_per_min' => 2]);
        $this->call_('sync_changes')->assertOk();
        $this->call_('sync_changes')->assertOk();

        $refused = $this->call_('sync_changes')->assertStatus(429);
        $retry = (int) $refused->headers->get('Retry-After');
        $this->assertGreaterThanOrEqual(1, $retry);
        $this->assertSame(-32029, $refused->json('error.code'));
        $this->assertSame(7, $refused->json('id'));
        $this->assertSame("Rate limit exceeded: retry after {$retry} s.", $refused->json('error.message'));
        $this->assertSame($retry, $refused->json('error.data.retry_after'));
        $this->assertSame('0', $refused->headers->get('X-RateLimit-Remaining'));

        $this->withToken('test-master')->getJson('/api/v2/changes?admin_email='.$this->admin->email)
            ->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
        $this->assertSame(2, (int) DB::table('rate_limit_hits')->where('company_id', $this->admin->id)->value('refused'));

        // Handshakes are free, and another company has its own bucket.
        $this->withToken('test-master')->postJson('/api/mcp/main', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk();
        $this->call_('sync_changes', [], $this->other)->assertOk();
    }

    public function test_a_busy_server_refuses_bulk_calls_first_and_live_calls_last(): void
    {
        // Server bucket of 4 with half kept for live: bulk calls stop at 2 left, live calls only at 0.
        config(['bulkgate.rate_limit.mode' => 'enforce', 'bulkgate.rate_limit.server_per_min' => 4, 'bulkgate.rate_limit.server_live_reserve' => 0.5,
            'bulkgate.rate_limit.live_per_min' => 100, 'bulkgate.rate_limit.bulk_per_min' => 100]);

        $this->call_('bulk_status', ['job_id' => 'nope'])->assertOk();
        $this->call_('bulk_status', ['job_id' => 'nope'])->assertOk();
        $this->call_('bulk_status', ['job_id' => 'nope'])->assertStatus(429);   // 2 left = the live reserve
        $this->call_('sync_changes')->assertOk();
        $this->call_('sync_changes')->assertOk();
        $this->call_('sync_changes')->assertStatus(429);                         // now the server is full
        $this->call_('sync_changes', [], $this->other)->assertStatus(429);       // for every company
    }

    public function test_the_bucket_refills_and_bulk_tools_have_their_own_bucket(): void
    {
        config(['bulkgate.rate_limit.mode' => 'enforce', 'bulkgate.rate_limit.live_per_min' => 1, 'bulkgate.rate_limit.bulk_per_min' => 5]);
        $this->call_('sync_changes')->assertOk();
        $this->call_('sync_changes')->assertStatus(429);

        $this->call_('bulk_status', ['job_id' => 'nope'])->assertOk()->assertHeader('X-RateLimit-Limit', '5');

        DB::table('rate_limit_buckets')->where('key', 'live:'.$this->admin->id)->update(['updated_at' => DB::raw('NOW(6) - INTERVAL 61 SECOND')]);
        $this->call_('sync_changes')->assertOk();
    }

    public function test_a_company_can_get_its_own_limit(): void
    {
        config(['bulkgate.rate_limit.mode' => 'observe']);
        Settings::put($this->admin->id, ['rate_limit.live_per_min' => '500']);

        $this->call_('sync_changes')->assertHeader('X-RateLimit-Limit', '500');
        $this->call_('sync_changes', [], $this->other)->assertHeader('X-RateLimit-Limit', '600');
    }

    public function test_token_bucket_takes_and_refuses_atomically(): void
    {
        $b = app(TokenBucket::class);
        $first = $b->take('t:1', 2);
        $this->assertSame([true, 1], [$first['allowed'], $first['remaining']]);
        $this->assertTrue($b->take('t:1', 2)['allowed']);
        $no = $b->take('t:1', 2);
        $this->assertFalse($no['allowed']);
        $this->assertSame(30, $no['retry_after'], '2 a minute = one token every 30 s');
        $this->assertSame(0, $b->peek('t:1', 2)['remaining']);
    }

    /* ---------------- delivery health ---------------- */

    private function superAdmin(): User
    {
        return User::factory()->create(['is_super_admin' => true]);
    }

    private function lateDelivery(User $company, int $minutesOld): void
    {
        $ep = WebhookEndpoint::create(['admin_id' => $company->id, 'name' => 'Spark', 'url' => 'https://hooks.example.com/s', 'secret' => 's', 'events' => ['*'], 'is_active' => true]);
        DB::table('webhook_deliveries')->insert(['webhook_endpoint_id' => $ep->id, 'admin_id' => $company->id, 'event' => 'lead.created',
            'event_id' => 'e'.$minutesOld, 'delivery_id' => 'd'.$minutesOld.$company->id, 'payload' => '{}', 'status' => 'pending', 'attempts' => 0,
            'created_at' => now()->subMinutes($minutesOld), 'updated_at' => now()]);
    }

    public function test_the_health_screen_shows_late_companies_and_saves_switches(): void
    {
        $this->lateDelivery($this->admin, 12);
        $sa = $this->superAdmin();

        $this->actingAs($sa)->get(route('superadmin.delivery-health.index'))->assertOk()
            ->assertSee('Admin Co')->assertSee('12 min')->assertDontSee('Other Co</td>', false);
        $this->actingAs($this->admin)->get(route('superadmin.delivery-health.index'))->assertForbidden();

        $this->actingAs($sa)->get(route('superadmin.delivery-health.company', $this->other->id))->assertOk()->assertSee('webhooks_v2.enabled');
        $this->actingAs($sa)->post(route('superadmin.delivery-health.update', $this->other->id), [
            'switches' => ['webhooks_v2__enabled' => '1', 'change_log__enabled' => '1'],
            'numbers' => ['rate_limit__live_per_min' => '300'],
        ])->assertRedirect();

        $this->assertTrue(Flags::company($this->other->id, 'webhooks_v2.enabled'));
        $this->assertFalse(Flags::company($this->other->id, 'bulk_lane.api'), 'unticked = off');
        $this->assertSame('300', Settings::get($this->other->id, 'rate_limit.live_per_min'));
    }

    public function test_alert_emails_for_late_webhooks_once_per_cooldown(): void
    {
        Mail::fake();
        User::factory()->create(['is_super_admin' => true, 'email' => 'ops@example.com']);
        $this->lateDelivery($this->admin, 3);
        Artisan::call('ops:delivery-health');
        Mail::assertNothingSent();

        $this->lateDelivery($this->admin, 9);
        Artisan::call('ops:delivery-health');
        Mail::assertSent(DeliveryAlertMail::class, fn ($m) => $m->hasTo('ops@example.com')
            && $m->alerts[0]['company'] === 'Admin Co' && $m->alerts[0]['problem'] === 'Webhooks delayed');

        Artisan::call('ops:delivery-health');
        Mail::assertSent(DeliveryAlertMail::class, 1);
    }

    public function test_alert_when_an_endpoint_is_switched_off_and_custom_recipients(): void
    {
        Mail::fake();
        config(['bulkgate.ops_alerts.emails' => ['oncall@example.com']]);
        WebhookEndpoint::create(['admin_id' => $this->other->id, 'name' => 'Dead', 'url' => 'https://hooks.example.com/dead', 'secret' => 's', 'events' => ['*'],
            'is_active' => false, 'disabled_reason' => 'Switched off automatically after 25 failed events in a row.']);

        Artisan::call('ops:delivery-health');

        Mail::assertSent(DeliveryAlertMail::class, fn ($m) => $m->hasTo('oncall@example.com') && str_starts_with($m->alerts[0]['problem'], 'Webhook switched off'));
    }
}
