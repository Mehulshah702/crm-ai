<?php

namespace App\Jobs;

use App\Services\FirstCallCard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Makes a new lead's "First call" card a couple of minutes after the lead came into a pipeline, so whatever made the
 * lead (a night call, a Telecaller call, an agent that books its own call) has written its call or follow-up first
 * and no second card is made (App\Services\FirstCallCard::create checks for them).
 */
class CreateFirstCallCard implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $leadId, public bool $fromDataSource = false)
    {
        $this->onQueue('automation');
    }

    public function handle(): void
    {
        FirstCallCard::create($this->leadId, $this->fromDataSource);
    }
}
