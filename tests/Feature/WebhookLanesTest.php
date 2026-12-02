<?php

namespace Tests\Feature;

use App\Jobs\ProcessFollowupStatuses;
use App\Jobs\SendWebhookJob;
use App\Models\Contact;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Webhooks\WebhookLag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** A flood of follow-up events never delays a live WhatsApp event (config/webhooks.php lanes). */
class WebhookLanesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'webhooks.allow_private_hosts' => true,
            'webhooks.queue' => 'webhooks',
            'webhooks.live_queue' => 'webhooks-live',
            'webhooks.low_queue' => 'webhooks-low',
            'bulkgate.webhooks_bulk_queue' => 'webhooks-bulk',
        ]);
        $this->admin = User::factory()->create();
        WebhookEndpoint::create([
            'admin_id' => $this->admin->id, 'name' => 'Spark', 'url' => 'https://spark.example.com/hook',
            'secret' => 'whsec_test', 'events' => ['*'], 'is_active' => true,
        ]);
    }

    public function test_a_live_event_after_500_missed_follow_ups_is_on_the_live_queue_and_sent_first(): void
    {
        config(['queue.default' => 'database']);
        $dispatcher = app(WebhookDispatcher::class);

        for ($i = 1; $i <= 500; $i++) {
            $dispatcher->dispatchData($this->admin->id, 'followup.missed', ['followup' => ['id' => $i]]);
        }
        $dispatcher->dispatchData($this->admin->id, 'walite.message.received', ['message' => ['id' => 1, 'body' => 'Hello']]);

        $this->assertSame(501, WebhookDelivery::count());
        $this->assertSame(500, DB::table('jobs')->where('queue', 'webhooks-low')->count());
        $this->assertSame(1, DB::table('jobs')->where('queue', 'webhooks-live')->count());
        $this->assertSame(0, DB::table('jobs')->where('queue', 'webhooks')->count());

        // The live worker takes the WhatsApp event at once, although it was queued last.
        $sent = [];
        Http::fake(function (Request $request) use (&$sent) {
            $sent[] = $request['event'];

            return Http::response('ok', 200);
        });
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => config('queue.scheduled_workers.webhooks-live.queues'), '--once' => true]);

        $this->assertSame(['walite.message.received'], $sent);
        $this->assertSame('success', WebhookDelivery::where('event', 'walite.message.received')->value('status'));
        $this->assertSame(500, WebhookDelivery::where('event', 'followup.missed')->where('status', 'pending')->count());

        // A normal worker also takes live jobs before its own: here the live queue is empty, and it does not touch the low lane.
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => config('queue.scheduled_workers.webhooks.queues'), '--once' => true]);
        $this->assertSame(['walite.message.received'], $sent);
        $this->assertSame(500, DB::table('jobs')->where('queue', 'webhooks-low')->count());
    }

    public function test_retries_go_back_to_their_own_lane_live_first(): void
    {
        Queue::fake();
        $dispatcher = app(WebhookDispatcher::class);
        $dispatcher->dispatchData($this->admin->id, 'followup.missed', ['followup' => ['id' => 1]]);
        $dispatcher->dispatchData($this->admin->id, 'walite.message.received', ['message' => ['id' => 1]]);
        $dispatcher->dispatchData($this->admin->id, 'lead.updated', ['lead' => ['id' => 1]]);
        WebhookDelivery::query()->update(['status' => WebhookDelivery::RETRYING, 'next_attempt_at' => now()->subMinute()]);
        Queue::fake();

        Artisan::call('webhooks:work', ['--limit' => 1]);
        Queue::assertPushedOn('webhooks-live', SendWebhookJob::class);
        Queue::assertPushed(SendWebhookJob::class, 1);

        Queue::fake();
        Artisan::call('webhooks:work');
        Queue::assertPushedOn('webhooks-low', SendWebhookJob::class);
        Queue::assertPushedOn('webhooks', SendWebhookJob::class);
    }

    public function test_the_nightly_job_is_a_bulk_batch_and_built_in_follow_ups_send_no_missed_webhook(): void
    {
        Queue::fake();
        $pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->admin->id, 'created_by' => $this->admin->id]);
        $stage = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'New', 'position' => 1]);
        $contact = Contact::create(['name' => 'Ravi', 'admin_id' => $this->admin->id]);
        $lead = Lead::create(['contact_id' => $contact->id, 'title' => 'Ravi', 'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id,
            'status' => 'open', 'admin_id' => $this->admin->id, 'assigned_to' => $this->admin->id]);
        $yesterday = now()->subDay();
        $builtIn = Followup::create(['lead_id' => $lead->id, 'stage_id' => $stage->id, 'type' => 'call', 'followup_date' => $yesterday,
            'title' => 'Call Ravi', 'description' => 'Booked automatically by "Built-in: new lead - call" (A new lead arrives).',
            'priority' => 'high', 'status' => 'in_progress']);
        $manual = Followup::create(['lead_id' => $lead->id, 'stage_id' => $stage->id, 'type' => 'call', 'followup_date' => $yesterday,
            'title' => 'Call back', 'description' => 'Asked for a price', 'priority' => 'medium', 'status' => 'in_progress']);
        WebhookDelivery::query()->delete();
        Queue::fake();

        (new ProcessFollowupStatuses)->handle();

        $missed = WebhookDelivery::where('event', 'followup.missed')->get();
        $this->assertSame([$manual->id], $missed->pluck('subject_id')->map(fn ($id) => (int) $id)->all(), 'no webhook for the built-in one');
        $this->assertStringStartsWith('followups-nightly-', (string) $missed->first()->bulk_batch_id);
        Queue::assertPushedOn('webhooks-bulk', SendWebhookJob::class);
        Queue::assertNotPushed(SendWebhookJob::class, fn ($job, $queue) => $queue !== 'webhooks-bulk');
        $this->assertSame('missed', $builtIn->fresh()->status);

        // Outside the nightly job a built-in follow-up going missed still sends its webhook as before.
        $other = Followup::create(['lead_id' => $lead->id, 'stage_id' => $stage->id, 'type' => 'call', 'followup_date' => now(),
            'title' => 'Call Ravi', 'description' => 'Booked automatically by "Built-in: new lead - call".', 'priority' => 'high', 'status' => 'in_progress']);
        $other->update(['status' => 'missed']);
        $this->assertTrue(WebhookDelivery::where('event', 'followup.missed')->where('subject_id', $other->id)->exists());
    }

    public function test_the_lag_monitor_flags_a_late_live_lane(): void
    {
        Queue::fake();
        $dispatcher = app(WebhookDispatcher::class);
        $dispatcher->dispatchData($this->admin->id, 'walite.message.received', ['message' => ['id' => 1]]);
        $dispatcher->dispatchData($this->admin->id, 'followup.missed', ['followup' => ['id' => 1]]);
        WebhookDelivery::query()->update(['created_at' => now()->subMinutes(5)]);

        $this->assertSame(0, Artisan::call('webhooks:lag'));
        $lanes = app(WebhookLag::class)->latest();

        $this->assertTrue($lanes['live']['late'], 'live over 2 minutes');
        $this->assertSame(1, $lanes['live']['waiting']);
        $this->assertGreaterThanOrEqual(300, $lanes['live']['oldest_seconds']);
        $this->assertFalse($lanes['low']['late'], 'low may wait 2 hours');
        $this->assertSame(0, $lanes['bulk']['waiting']);
    }
}
