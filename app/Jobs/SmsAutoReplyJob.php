<?php

namespace App\Jobs;

use App\SetuSms\SmsAutoReply;
use App\SetuSms\SmsInboundEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** The AI's automatic SMS answer to one announced customer text (App\SetuSms\SmsAutoReply). Delayed on purpose: a person who is already typing gets there first. */
class SmsAutoReplyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 30;
    public int $timeout = 150;   // the model can take a while

    public function __construct(public int $eventId)
    {
        $this->onQueue('automation');
    }

    public function handle(): void
    {
        $e = SmsInboundEvent::find($this->eventId);
        if (! $e || $e->ai_outcome !== 'pending') {
            return;   // already decided (a retry after the SMS was queued), or not meant for the AI
        }
        SmsAutoReply::handle($e);
    }

    public function failed(\Throwable $e): void
    {
        SmsInboundEvent::where('id', $this->eventId)->where('ai_outcome', 'pending')->update(['ai_outcome' => 'failed', 'ai_detail' => mb_substr($e->getMessage(), 0, 250)]);
    }
}
