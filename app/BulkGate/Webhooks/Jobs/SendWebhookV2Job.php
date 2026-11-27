<?php

namespace App\BulkGate\Webhooks\Jobs;

use App\BulkGate\Webhooks\V2Sender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One webhooks v2 POST. Retries are scheduled by the pump, not by the queue. */
class SendWebhookV2Job implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 30;

    public function __construct(public int $sendId) {}

    public function handle(V2Sender $sender): void
    {
        $sender->claimAndSend($this->sendId);
    }
}
