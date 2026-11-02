<?php

namespace App\Events;

use App\Models\StageFollowupSetting;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TemplateCreated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $setting;
    public $type;
    public $mode;

    /**
     * Create a new event instance.
     */
    public function __construct(StageFollowupSetting $setting, string $type, string $mode = 'replace')
    {
        $this->setting = $setting;
        $this->type = $type;
        $this->mode = $mode;
    }
}
