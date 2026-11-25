<?php

namespace App\CallFollowups\Telecaller;

use App\Models\Followup;
use Illuminate\Support\Facades\Log;

/** A call follow-up was created or changed: tell the pusher. Never breaks saving the follow-up. */
class FollowupPushObserver
{
    public function created(Followup $followup): void
    {
        $this->touch($followup);
    }

    public function updated(Followup $followup): void
    {
        $this->touch($followup);
    }

    private function touch(Followup $followup): void
    {
        try {
            app(Pusher::class)->touch($followup);
        } catch (\Throwable $e) {
            Log::warning('Telecaller follow-up push could not queue follow-up #'.$followup->id.': '.$e->getMessage());
        }
    }
}
