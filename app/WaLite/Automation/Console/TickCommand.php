<?php

namespace App\WaLite\Automation\Console;

use App\WaLite\Automation\Broadcaster;
use App\WaLite\Automation\Engine;
use Illuminate\Console\Command;

/** Resumes waiting Salesbot runs and sends the next broadcast messages. Scheduled every 15 seconds. */
class TickCommand extends Command
{
    protected $signature = 'walite:automation-tick';

    protected $description = 'WhatsApp Lite: resume Salesbot waits and send queued broadcast messages';

    public function handle(): int
    {
        $runs = Engine::tick();
        $sent = Broadcaster::tick();
        if ($runs || $sent) {
            $this->line("bot runs resumed: $runs, broadcast messages sent: $sent");
        }

        return self::SUCCESS;
    }
}
