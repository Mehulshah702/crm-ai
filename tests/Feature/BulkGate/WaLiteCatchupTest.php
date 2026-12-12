<?php

namespace Tests\Feature\BulkGate;

use App\BulkGate\Changes\ChangeEvent;
use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Changes\OpenWrites;
use App\BulkGate\Flags;
use App\BulkGate\Origin;
use App\BulkGate\Webhooks\V2Pump;
use App\Jobs\SendWebhookJob;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\MessageIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Part A: WhatsApp Lite reconnect catch-up goes through the bulk lane. Only a recent customer message from the offline
 * gap is live. Needs MySQL (DB_CONNECTION=mysql DB_DATABASE=setucrm_test): the migrations do not run on plain sqlite.
 */
class WaLiteCatchupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private WaLiteAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake(['*' => Http::response('ok', 200)]);
        Origin::reset();
        ChangeLog::reset();
        ChangeEvent::forgetAccounts();
        OpenWrites::$baseLevel = 1;
        OpenWrites::reset();
        config(['webhooks.allow_private_hosts' => true, 'webhooks.live_queue' => 'webhooks-live', 'bulkgate.webhooks_bulk_queue' => 'webhooks-bulk',
            'bulkgate.flags.change_log' => true, 'bulkgate.flags.webhooks_v2' => true]);

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create(['name' => 'Rank Mario']);
        $this->admin->assignRole('Admin');
        Flags::set($this->admin->id, 'change_log.enabled', true);
        Flags::set($this->admin->id, 'webhooks_v2.enabled', true);
        $pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id, 'is_master' => true]);
        PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'New', 'position' => 1]);
        // A legacy endpoint and a v2 endpoint that wants bulk work summed up.
        WebhookEndpoint::create(['admin_id' => $this->admin->id, 'name' => 'Bot v1', 'url' => 'https://bot.example.com/v1', 'secret' => 'whsec_test',
            'events' => ['*'], 'is_active' => true]);
        WebhookEndpoint::create(['admin_id' => $this->admin->id, 'name' => 'Bot v2', 'url' => 'https://bot.example.com/v2', 'secret' => 'whsec_test',
            'events' => ['*'], 'is_active' => true, 'api_version' => 2, 'delivery_mode' => 'single', 'batch_interval_seconds' => 10,
            'batch_max' => 50, 'bulk_events' => 'summary', 'signature_scheme' => 'v2']);
        $this->account = WaLiteAccount::create(['admin_id' => $this->admin->id, 'name' => 'Number 45', 'phone' => '919000000045',
            'status' => 'connected', 'created_by' => $this->admin->id]);
        // Dropped 10 minutes ago, back 1 minute ago.
        $this->gateway('connection', ['status' => 'reconnecting', 'at' => now()->subMinutes(10)->toIso8601String()]);
        $this->gateway('connection', ['status' => 'connected', 'at' => now()->subMinute()->toIso8601String(),
            'last_disconnected_at' => now()->subMinutes(10)->toIso8601String()]);
    }

    protected function tearDown(): void
    {
        OpenWrites::reset();
        OpenWrites::$baseLevel = 0;
        Origin::reset();
        ChangeLog::reset();
        parent::tearDown();
    }

    private function gateway(string $event, array $data): void
    {
        app(MessageIngestor::class)->handle($this->account->fresh(), $event, $data);
    }

    private function msg(string $id, string $phone, $sentAt, bool $fromMe = false): array
    {
        return ['id' => $id, 'jid' => $phone.'@s.whatsapp.net', 'phone' => $phone, 'from_me' => $fromMe, 'type' => 'text',
            'body' => 'msg '.$id, 'push_name' => 'Customer', 'timestamp' => $sentAt->getTimestamp()];
    }

    private function batchId(): string
    {
        return 'walite:'.$this->account->id.':'.$this->account->fresh()->connected_at->getTimestamp();
    }

    public function test_append_catch_up_goes_to_the_bulk_lane_as_one_batch_with_one_bulk_completed(): void
    {
        $this->gateway('messages', ['history' => false, 'catchup' => true, 'messages' => [
            $this->msg('OLD1', '919876500001', now()->subDays(3)),
            $this->msg('OLD2', '919876500002', now()->subDays(2)),
            $this->msg('OLD3', '919876500002', now()->subDays(2)->addMinute(), true),
        ]]);

        $this->assertSame(3, WaLiteMessage::where('catchup', true)->count());
        $v1 = WebhookDelivery::where('event', 'like', 'walite.message.%')->get();
        $this->assertCount(3, $v1);
        $this->assertSame([$this->batchId()], $v1->pluck('bulk_batch_id')->unique()->values()->all(), 'one batch per reconnect');
        Queue::assertNotPushed(SendWebhookJob::class, fn ($job, $queue) => $queue === 'webhooks-live' && ! $this->isStatusEvent($job));
        $this->assertSame(0, DB::table('leads')->where('admin_id', $this->admin->id)->count(), 'no auto-lead');
        $this->assertSame(0, (int) WaLiteChat::sum('unread_count'));
        $this->assertTrue((bool) $v1->first()->payload['data']['message']['catchup']);
        $this->assertNotNull($v1->first()->payload['data']['message']['created_in_setu_at']);

        $events = ChangeEvent::where('event_type', 'like', 'walite.message.%')->get();
        $this->assertSame(['walite_sync'], $events->pluck('origin')->unique()->values()->all());
        $this->assertSame([$this->batchId()], $events->pluck('bulk_batch_id')->unique()->values()->all());

        $this->travel(61)->seconds();
        app(V2Pump::class)->tick();
        app(V2Pump::class)->tick();
        $this->assertSame(1, ChangeEvent::where('event_type', 'bulk.completed')->where('bulk_batch_id', $this->batchId())->count());
    }

    public function test_a_recent_customer_message_from_the_offline_gap_is_live(): void
    {
        $this->gateway('messages', ['history' => false, 'catchup' => true, 'messages' => [
            $this->msg('GAP1', '919876500003', now()->subMinutes(5)),
        ]]);

        $m = WaLiteMessage::where('wa_message_id', 'GAP1')->sole();
        $this->assertFalse((bool) $m->catchup);
        $d = WebhookDelivery::where('event', 'walite.message.received')->sole();
        $this->assertNull($d->bulk_batch_id);
        $this->assertFalse($d->payload['data']['message']['catchup']);
        Queue::assertPushedOn('webhooks-live', SendWebhookJob::class);
        $this->assertSame(1, DB::table('leads')->where('admin_id', $this->admin->id)->count(), 'a new number still becomes a lead');
        $this->assertSame(1, (int) WaLiteChat::sum('unread_count'));
    }

    public function test_a_3_day_old_customer_message_is_bulk_only(): void
    {
        $this->gateway('messages', ['history' => false, 'catchup' => true, 'messages' => [
            $this->msg('OLD9', '919876500004', now()->subDays(3)),
        ]]);

        $this->assertTrue((bool) WaLiteMessage::where('wa_message_id', 'OLD9')->value('catchup'));
        $this->assertSame($this->batchId(), WebhookDelivery::where('event', 'walite.message.received')->value('bulk_batch_id'));
        Queue::assertNotPushed(SendWebhookJob::class, fn ($job, $queue) => $queue === 'webhooks-live' && ! $this->isStatusEvent($job));
    }

    /** The reconnect in setUp fires walite.account.status_changed (live by design): not a catch-up message. */
    private function isStatusEvent(SendWebhookJob $job): bool
    {
        return WebhookDelivery::whereKey($job->deliveryId)->value('event') === 'walite.account.status_changed';
    }

    public function test_our_own_messages_in_catch_up_are_never_live(): void
    {
        $this->gateway('messages', ['history' => false, 'catchup' => true, 'messages' => [
            $this->msg('MINE1', '919876500005', now()->subMinutes(5), true),   // in the gap, but ours
        ]]);

        $this->assertTrue((bool) WaLiteMessage::where('wa_message_id', 'MINE1')->value('catchup'));
        $this->assertSame($this->batchId(), WebhookDelivery::where('event', 'walite.message.sent')->value('bulk_batch_id'));
    }

    public function test_a_gap_message_older_than_the_live_limit_is_bulk(): void
    {
        config(['walite.catchup_live_max_hours' => 6]);
        $this->gateway('connection', ['status' => 'reconnecting', 'at' => now()->subHours(9)->toIso8601String()]);
        $this->gateway('connection', ['status' => 'connected', 'at' => now()->toIso8601String(), 'last_disconnected_at' => now()->subHours(9)->toIso8601String()]);
        $this->gateway('messages', ['history' => false, 'catchup' => true, 'messages' => [
            $this->msg('GAP8H', '919876500006', now()->subHours(8)),
            $this->msg('GAP1H', '919876500007', now()->subHour()),
        ]]);

        $this->assertTrue((bool) WaLiteMessage::where('wa_message_id', 'GAP8H')->value('catchup'), 'in the gap but older than 6 h');
        $this->assertFalse((bool) WaLiteMessage::where('wa_message_id', 'GAP1H')->value('catchup'));
    }

    public function test_a_live_notify_message_is_unchanged(): void
    {
        $this->gateway('messages', ['history' => false, 'messages' => [$this->msg('LIVE1', '919876500008', now())]]);

        $d = WebhookDelivery::where('event', 'walite.message.received')->sole();
        $this->assertNull($d->bulk_batch_id);
        Queue::assertPushedOn('webhooks-live', SendWebhookJob::class);
        foreach (['id', 'wa_message_id', 'direction', 'type', 'body', 'edited', 'deleted', 'media_name', 'media_mime', 'status', 'sent_at', 'sent_by', 'is_reply', 'reply_to', 'catchup', 'created_in_setu_at'] as $field) {
            $this->assertArrayHasKey($field, $d->payload['data']['message'], $field);
        }
    }
}
