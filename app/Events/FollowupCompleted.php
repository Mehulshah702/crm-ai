<?php

namespace App\Events;

use App\Models\Followup;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FollowupCompleted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $followup;
    public $outcome;

    /**
     * Create a new event instance.
     */
    public function __construct(Followup $followup, $outcome = null)
    {
        $this->followup = $followup;
        $this->outcome = $outcome;
    }
}
