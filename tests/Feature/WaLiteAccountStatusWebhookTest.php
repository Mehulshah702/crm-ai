<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\MessageIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Gateway spec of 11 Dec 2026, Change 4.3 and 4.4:
 *   walite.account.status_changed fires on a real status change only;
 *   the gateway's periodic status report never moves "connected since" / "status changed";
 *   walite.gateway.memory reaches every company with a number.
 */
class WaLiteAccountStatusWebhookTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private WaLiteAccount $number;

    protected function setUp(): void
    {
        parent::setUp();
        config(['webhooks.allow_private_hosts' => true, 'walite.webhook_secret' => 'gw-secret']);
        Queue::fake();
        $this->admin = User::factory()->create();
        WebhookEndpoint::create(['admin_id' => $this->admin->id, 'name' => 'Spark', 'url' => 'https://spark.example.com/hook',
            'secret' => 'whsec_test', 'events' => ['walite.account.status_changed', 'walite.gateway.memory'], 'is_active' => true]);
        $this->number = WaLiteAccount::create(['admin_id' => $this->admin->id, 'user_id' => $this->admin->id, 'name' => 'Sales 1',
            'phone' => '919800000000', 'session_key' => 'k1', 'status' => 'connected', 'is_active' => true]);
        $this->number->update(['connected_at' => Carbon::parse('2026-12-12 04:00:00'), 'status_changed_at' => Carbon::parse('2026-12-12 04:00:00')]);
    }

    private function gateway(array $data): void
    {
        app(MessageIngestor::class)->handle($this->number->fresh(), 'connection', $data);
    }

    private function statusDeliveries()
    {
        return WebhookDelivery::where('event', 'walite.account.status_changed')->orderBy('id')->get();
    }

    public function test_a_real_change_fires_the_webhook_with_old_and_new_status_and_reason(): void
    {
        $this->gateway(['status' => 'reconnecting', 'code' => 428, 'reason' => 'Connection Closed', 'at' => now()->toIso8601String()]);

        $d = $this->statusDeliveries();
        $this->assertCount(1, $d);
        $data = $d[0]->payload['data'];
        $this->assertSame('connected', $data['old_status']);
        $this->assertSame('reconnecting', $data['new_status']);
        $this->assertSame(428, $data['code']);
        $this->assertSame('Connection Closed', $data['reason']);
        $this->assertSame('gateway', $data['source']);
        $this->assertSame($this->number->id, $data['number']['id']);
        $this->assertSame('919800000000', $data['number']['phone']);
    }

    public function test_the_periodic_report_changes_nothing_when_the_status_is_the_same(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 09:00:00'));
        $this->gateway(['status' => 'connected', 'report' => true, 'at' => now()->toIso8601String(), 'phone' => '919800000000']);

        $n = $this->number->fresh();
        $this->assertSame('2026-12-12 04:00:00', $n->connected_at->format('Y-m-d H:i:s'), 'connected since keeps its real time');
        $this->assertSame('2026-12-12 04:00:00', $n->status_changed_at->format('Y-m-d H:i:s'));
        $this->assertCount(0, $this->statusDeliveries());
    }

    public function test_the_periodic_report_corrects_a_wrong_status(): void
    {
        // The CRM still says connected, the gateway reports the number is reconnecting.
        $this->gateway(['status' => 'reconnecting', 'report' => true, 'at' => now()->toIso8601String()]);

        $this->assertSame('reconnecting', $this->number->fresh()->status);
        $this->assertCount(1, $this->statusDeliveries());
    }

    public function test_a_corrected_connected_status_keeps_the_gateways_connected_since_time(): void
    {
        $this->number->update(['status' => 'reconnecting']);
        $this->gateway(['status' => 'connected', 'report' => true, 'at' => now()->toIso8601String(),
            'connected_at' => '2026-12-12T03:00:00Z']);

        $n = $this->number->fresh();
        $this->assertSame('connected', $n->status);
        $this->assertSame(Carbon::parse('2026-12-12T03:00:00Z')->format('Y-m-d H:i:s'), $n->connected_at->format('Y-m-d H:i:s'), 'stored like every other gateway time');
    }

    public function test_saving_the_same_status_from_the_crm_fires_nothing_and_a_crm_change_does(): void
    {
        $this->number->update(['status' => 'connected']);
        $this->assertCount(0, $this->statusDeliveries());

        $this->number->update(['status' => 'logged_out', 'status_changed_at' => now()]);
        $d = $this->statusDeliveries();
        $this->assertCount(1, $d);
        $this->assertSame('crm', $d[0]->payload['data']['source']);
        $this->assertSame('logged_out', $d[0]->payload['data']['new_status']);
    }

    public function test_gateway_memory_event_reaches_every_company_with_a_number(): void
    {
        $other = User::factory()->create();
        WebhookEndpoint::create(['admin_id' => $other->id, 'name' => 'Other', 'url' => 'https://other.example.com/hook',
            'secret' => 'whsec_test', 'events' => ['*'], 'is_active' => true]);
        WaLiteAccount::create(['admin_id' => $other->id, 'user_id' => $other->id, 'name' => 'Other 1', 'session_key' => 'k2', 'status' => 'connected', 'is_active' => true]);

        $body = json_encode(['event' => 'gateway_memory', 'session' => '_gateway', 'data' => ['from' => 'normal', 'to' => 'clean', 'rss_mb' => 1234]]);
        $this->call('POST', route('walite.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WALITE_SIGNATURE' => hash_hmac('sha256', $body, 'gw-secret'),
        ], $body)->assertOk();

        $d = WebhookDelivery::where('event', 'walite.gateway.memory')->get();
        $this->assertEqualsCanonicalizing([$this->admin->id, $other->id], $d->pluck('admin_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1234, $d[0]->payload['data']['rss_mb']);
        $this->assertSame('clean', $d[0]->payload['data']['to']);
    }
}
