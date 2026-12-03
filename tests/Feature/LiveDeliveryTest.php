<?php

namespace Tests\Feature;

use App\Jobs\SendWebhookJob;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Webhooks\WebhookSender;
use App\SetuSms\SmsEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Part C: SMS events on the live lane, the live timeout / retry, and the burst guard end to end.
 * Needs MySQL (DB_CONNECTION=mysql DB_DATABASE=setucrm_test).
 */
class LiveDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['webhooks.allow_private_hosts' => true, 'webhooks.queue' => 'webhooks', 'webhooks.live_queue' => 'webhooks-live',
            'webhooks.low_queue' => 'webhooks-low', 'bulkgate.webhooks_bulk_queue' => 'webhooks-bulk']);
        $this->admin = User::factory()->create();
        WebhookEndpoint::create(['admin_id' => $this->admin->id, 'name' => 'Bot', 'url' => 'https://bot.example.com/hook',
            'secret' => 'whsec_test', 'events' => ['*'], 'is_active' => true]);
    }

    public function test_an_incoming_sms_is_a_live_webhook(): void
    {
        $pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        $stage = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'New', 'position' => 1]);
        $contact = Contact::create(['name' => 'Ravi', 'admin_id' => $this->admin->id]);
        $lead = Lead::create(['contact_id' => $contact->id, 'title' => 'Ravi', 'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id,
            'status' => 'open', 'admin_id' => $this->admin->id, 'assigned_to' => $this->admin->id]);
        WebhookDelivery::query()->delete();
        Queue::fake();

        SmsEvents::inbound(['admin_id' => $this->admin->id, 'lead_id' => $lead->id, 'message_id' => 41, 'phone' => '+919876500001', 'body' => 'Price?']);
        SmsEvents::inbound(['admin_id' => $this->admin->id, 'lead_id' => $lead->id, 'message_id' => 41, 'phone' => '+919876500001', 'body' => 'Price?']);   // repeat

        $d = WebhookDelivery::where('event', 'sms.received')->sole();
        $this->assertSame('Price?', $d->payload['data']['sms']['body']);
        $this->assertSame('inbound', $d->payload['data']['sms']['direction']);
        Queue::assertPushedOn('webhooks-live', SendWebhookJob::class);

        SmsEvents::delivered(['admin_id' => $this->admin->id, 'lead_id' => $lead->id, 'message_id' => 42]);
        Queue::assertPushedOn('webhooks', SendWebhookJob::class);   // the tick: normal lane
        $this->assertSame(1, WebhookDelivery::where('event', 'sms.delivered')->count());
    }

    public function test_a_failed_live_delivery_retries_after_15_s_then_60_s_then_the_normal_ladder(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);
        app(WebhookDispatcher::class)->dispatchData($this->admin->id, 'walite.message.received', ['message' => ['id' => 1]]);
        $id = WebhookDelivery::value('id');
        $sender = app(WebhookSender::class);

        foreach ([15, 60, 60, 300] as $wait) {
            $d = $sender->claimAndSend($id);
            $this->assertSame('retrying', $d->status);
            $this->assertEqualsWithDelta($wait, now()->diffInSeconds($d->next_attempt_at), 2, "retry after {$wait} s");
        }
        Queue::assertPushedOn('webhooks-live', SendWebhookJob::class);   // queued at once with its delay
    }

    public function test_a_normal_delivery_keeps_its_ladder(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);
        app(WebhookDispatcher::class)->dispatchData($this->admin->id, 'lead.updated', ['lead' => ['id' => 1]]);
        $d = app(WebhookSender::class)->claimAndSend(WebhookDelivery::value('id'));

        $this->assertEqualsWithDelta(60, now()->diffInSeconds($d->next_attempt_at), 2);
    }

    public function test_the_burst_guard_puts_an_untagged_flood_in_the_bulk_lane_but_not_live_events(): void
    {
        $dispatcher = app(WebhookDispatcher::class);
        for ($i = 1; $i <= 100; $i++) {
            $dispatcher->dispatchData($this->admin->id, 'lead.updated', ['lead' => ['id' => $i]]);
            $dispatcher->dispatchData($this->admin->id, 'walite.message.received', ['message' => ['id' => $i]]);
        }

        $updates = WebhookDelivery::where('event', 'lead.updated')->orderBy('id')->get();
        $this->assertSame(60, $updates->whereNull('bulk_batch_id')->count());
        $this->assertSame(40, $updates->filter(fn ($d) => str_starts_with((string) $d->bulk_batch_id, 'burst:'))->count());
        $this->assertSame(100, WebhookDelivery::where('event', 'walite.message.received')->whereNull('bulk_batch_id')->count(), 'live never');
    }
}
