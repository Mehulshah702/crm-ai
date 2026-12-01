<?php

namespace Tests\Feature;

use App\Models\User;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\ConnectionError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** WhatsApp Lite: why a number cannot connect, on the Connect page and in walite_account_status. */
class WaLiteConnectionErrorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private WaLiteAccount $number;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['walite.gateway.url' => 'http://gateway.test', 'walite.gateway.key' => 'k',
            'mcp.master_token' => 'test-master', 'mcp.connections.main.token' => 'test-master']);
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->number = WaLiteAccount::create(['admin_id' => $this->admin->id, 'user_id' => $this->admin->id, 'name' => 'Sales 1',
            'phone' => '919800000000', 'session_key' => 'k1', 'status' => 'connecting', 'is_active' => true]);
    }

    private function gatewaySays(array $session): void
    {
        Http::fake(['gateway.test/sessions/k1' => Http::response(['id' => 'k1', 'qr' => null, 'pairing_code' => null] + $session)]);
    }

    public function test_405_is_explained_as_a_server_update(): void
    {
        $e = ConnectionError::describe(['code' => 405, 'message' => 'Connection Failure', 'at' => '2026-12-01T06:00:00Z']);

        $this->assertSame([405, 'server', 'Connection Failure'], [$e['code'], $e['fix'], $e['detail']]);
        $this->assertStringContainsString('out-of-date WhatsApp Web version', $e['message']);
        $this->assertStringContainsString('restart', $e['message']);
        $this->assertSame('2026-12-01T11:30:00+05:30', $e['at']);
    }

    public function test_other_codes_and_nothing_to_report(): void
    {
        $this->assertSame('phone', ConnectionError::describe(['code' => 401])['fix']);
        $this->assertSame('wait', ConnectionError::describe(['code' => 428])['fix']);
        $this->assertSame('wait', ConnectionError::describe(['code' => 999, 'message' => 'odd'])['fix']);
        $this->assertNull(ConnectionError::describe(['code' => 515]), 'restart required is a normal linking step');
        $this->assertNull(ConnectionError::describe(null));
        $this->assertNull(ConnectionError::describe([]));
    }

    public function test_the_connect_page_status_carries_the_reason(): void
    {
        $this->gatewaySays(['status' => 'connecting', 'last_error' => ['code' => 405, 'message' => 'Connection Failure', 'at' => now()->toIso8601String()]]);

        $res = $this->actingAs($this->admin)->getJson(route('walite.accounts.status', $this->number))->assertOk();

        $res->assertJsonPath('status', 'connecting')
            ->assertJsonPath('last_error.code', 405)
            ->assertJsonPath('last_error.fix', 'server');
    }

    public function test_no_reason_once_connected_or_when_an_older_gateway_does_not_say(): void
    {
        $this->gatewaySays(['status' => 'connected', 'phone' => '919800000000', 'last_error' => ['code' => 405]]);
        $this->actingAs($this->admin)->getJson(route('walite.accounts.status', $this->number))->assertOk()->assertJsonPath('last_error', null);

        $this->number->update(['status' => 'connecting']);
        $this->gatewaySays(['status' => 'connecting']);   // a gateway without the last_error field
        $this->actingAs($this->admin)->getJson(route('walite.accounts.status', $this->number))->assertOk()->assertJsonPath('last_error', null);
    }

    public function test_walite_account_status_says_waiting_will_not_help(): void
    {
        $this->gatewaySays(['status' => 'connecting', 'last_error' => ['code' => 405, 'message' => 'Connection Failure']]);

        $out = $this->withToken('test-master')->postJson('/api/mcp/main', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'walite_account_status', 'arguments' => ['admin_email' => $this->admin->email, 'account_id' => $this->number->id]]])
            ->assertOk()->json('result.structuredContent');

        $this->assertSame(405, $out['last_error']['code']);
        $this->assertStringStartsWith('Waiting will not help', $out['next']);
    }

    public function test_the_connect_page_has_the_error_box(): void
    {
        $this->actingAs($this->admin)->get(route('walite.accounts.connect', $this->number))->assertOk()->assertSee('function showError', false);
    }
}
