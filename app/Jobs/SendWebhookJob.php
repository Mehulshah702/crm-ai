<?php

namespace App\Jobs;

use App\Services\Webhooks\WebhookSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One HTTP attempt for one webhook delivery.
 *
 * $tries = 1 on purpose: retries are not left to the queue. A failed
 * attempt writes next_attempt_at on the delivery row and the
 * webhooks:work command queues it again when that time comes, so retries
 * survive restarts and work the same on every queue driver.
 */
class SendWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public int $deliveryId) {}

    public function handle(WebhookSender $sender): void
    {
        $sender->claimAndSend($this->deliveryId);
    }
}
