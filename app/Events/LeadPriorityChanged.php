<?php

namespace App\Events;

use App\Models\Lead;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LeadPriorityChanged
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $lead;
    public $oldPriority;

    /**
     * Create a new event instance.
     */
    public function __construct(Lead $lead, string $oldPriority = null)
    {
        $this->lead = $lead;
        $this->oldPriority = $oldPriority;
    }
}
