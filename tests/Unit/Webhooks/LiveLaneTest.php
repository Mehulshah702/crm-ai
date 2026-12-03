<?php

namespace Tests\Unit\Webhooks;

use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Webhooks\WebhookLanes;
use Tests\TestCase;

/** Real conversations (WhatsApp, SMS, new leads) are live: own workers, short timeout, quick retries. */
class LiveLaneTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['webhooks.queue' => 'webhooks', 'webhooks.live_queue' => 'webhooks-live', 'webhooks.low_queue' => 'webhooks-low',
            'bulkgate.webhooks_bulk_queue' => 'webhooks-bulk']);
    }

    public function test_sms_conversation_events_are_live_and_the_delivered_tick_is_not(): void
    {
        foreach (['sms.received', 'sms.sent', 'sms.failed'] as $event) {
            $this->assertSame('webhooks-live', WebhookDispatcher::queueFor($event, null), $event);
        }
        $this->assertSame('webhooks', WebhookDispatcher::queueFor('sms.delivered', null));
        $this->assertSame('webhooks-bulk', WebhookDispatcher::queueFor('sms.received', 'batch-1'), 'bulk wins');
    }

    public function test_whatsapp_and_new_leads_stay_live(): void
    {
        foreach (['walite.message.received', 'walite.message.sent', 'whatsapp.message.received', 'lead.created'] as $event) {
            $this->assertSame('webhooks-live', WebhookDispatcher::queueFor($event, null), $event);
        }
    }

    public function test_live_timeout_is_shorter(): void
    {
        $this->assertSame(5, WebhookLanes::timeout(WebhookLanes::LIVE));
        $this->assertSame(10, WebhookLanes::timeout(WebhookLanes::NORMAL));
        $this->assertSame(10, WebhookLanes::timeout(WebhookLanes::BULK));
    }

    public function test_live_retries_after_15_and_60_seconds_then_the_normal_ladder(): void
    {
        $ladder = [60, 300, 900, 3600, 21600, 86400];

        $this->assertSame([15, 60, 60, 300, 900, 3600, 21600, 86400], WebhookLanes::retrySeconds(WebhookLanes::LIVE, $ladder));
        $this->assertSame($ladder, WebhookLanes::retrySeconds(WebhookLanes::NORMAL, $ladder));
    }

    public function test_capacity_defaults(): void
    {
        $this->assertSame(4, config('queue.scheduled_workers.webhooks-live.processes'));
        $this->assertSame('webhooks-live,webhooks', config('queue.scheduled_workers.webhooks.queues'), 'normal workers take live first');
        $this->assertSame(4, config('bulkgate.webhooks_v2.live_endpoint_inflight'));
        $this->assertSame(2, config('bulkgate.webhooks_v2.endpoint_inflight'));
        $this->assertSame(600, config('bulkgate.rate_limit.live_per_min'));
        $this->assertSame(60, config('bulkgate.rate_limit.bulk_per_min'));
        $this->assertSame(2000, config('bulkgate.rate_limit.server_per_min'));
        $this->assertSame(6, config('walite.catchup_live_max_hours'));
    }
}
