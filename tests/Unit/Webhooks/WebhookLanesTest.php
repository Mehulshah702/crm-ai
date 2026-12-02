<?php

namespace Tests\Unit\Webhooks;

use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Webhooks\WebhookLanes;
use Tests\TestCase;

/** Which queue a webhook delivery goes to (config/webhooks.php lanes). */
class WebhookLanesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'webhooks.queue' => 'webhooks',
            'webhooks.live_queue' => 'webhooks-live',
            'webhooks.low_queue' => 'webhooks-low',
            'bulkgate.webhooks_bulk_queue' => 'webhooks-bulk',
        ]);
    }

    public function test_live_whatsapp_events_go_to_the_live_queue(): void
    {
        foreach (['walite.message.received', 'walite.message.sent', 'walite.group.message.received', 'whatsapp.message.received', 'lead.created'] as $event) {
            $this->assertSame('webhooks-live', WebhookDispatcher::queueFor($event, null), $event);
        }
    }

    public function test_follow_up_and_note_events_go_to_the_low_queue(): void
    {
        foreach (['followup.missed', 'followup.created', 'followup.completed', 'followup.updated', 'note.created'] as $event) {
            $this->assertSame('webhooks-low', WebhookDispatcher::queueFor($event, null), $event);
        }
    }

    public function test_other_events_go_to_the_normal_queue(): void
    {
        $this->assertSame('webhooks', WebhookDispatcher::queueFor('lead.updated', null));
        $this->assertSame('webhooks', WebhookDispatcher::queueFor('contact.created', null));
    }

    public function test_bulk_wins_over_every_other_lane(): void
    {
        foreach (['walite.message.received', 'followup.missed', 'lead.updated'] as $event) {
            $this->assertSame('webhooks-bulk', WebhookDispatcher::queueFor($event, 'batch-1'), $event);
        }
    }

    public function test_an_empty_lane_falls_back_to_the_normal_queue(): void
    {
        config(['webhooks.live_queue' => null, 'webhooks.low_queue' => '', 'bulkgate.webhooks_bulk_queue' => null]);

        $this->assertSame('webhooks', WebhookDispatcher::queueFor('walite.message.received', null));
        $this->assertSame('webhooks', WebhookDispatcher::queueFor('followup.missed', null));
        $this->assertSame('webhooks', WebhookDispatcher::queueFor('lead.updated', 'batch-1'));
    }

    public function test_the_event_lists_can_be_changed(): void
    {
        config(['webhooks.live_events' => ['lead.updated'], 'webhooks.low_events' => ['walite.message.received']]);

        $this->assertSame('webhooks-live', WebhookDispatcher::queueFor('lead.updated', null));
        $this->assertSame('webhooks-low', WebhookDispatcher::queueFor('walite.message.received', null));
    }

    public function test_the_defaults_are_the_documented_lanes(): void
    {
        $this->assertContains('walite.message.received', config('webhooks.live_events'));
        $this->assertContains('followup.missed', config('webhooks.low_events'));
        $this->assertSame('webhooks-live', config('queue.scheduled_workers.webhooks-live.queues'));
        $this->assertSame('webhooks-live,webhooks', config('queue.scheduled_workers.webhooks.queues'), 'normal workers help the live lane first');
        $this->assertSame('webhooks-low', config('queue.scheduled_workers.webhooks-low.queues'));
        $this->assertSame('webhooks-bulk', config('queue.scheduled_workers.webhooks-bulk.queues'));
        $this->assertGreaterThan(0, config('queue.scheduled_workers.webhooks-bulk.processes'), 'the bulk lane is on by default');
    }

    public function test_a_v2_batch_takes_the_most_urgent_lane_of_its_items(): void
    {
        $this->assertSame('webhooks-v2-live', WebhookLanes::v2Queue(WebhookLanes::laneForMany([
            ['event' => 'followup.missed', 'bulk_batch_id' => null],
            ['event' => 'walite.message.received', 'bulk_batch_id' => null],
        ])));
        $this->assertSame('webhooks-v2-bulk', WebhookLanes::v2Queue(WebhookLanes::laneForMany([
            ['event' => 'walite.message.received', 'bulk_batch_id' => 'b'],
        ])));
        $this->assertSame('webhooks-v2', WebhookLanes::v2Queue(WebhookLanes::laneForMany([['event' => 'lead.updated', 'bulk_batch_id' => null]])));
    }
}
