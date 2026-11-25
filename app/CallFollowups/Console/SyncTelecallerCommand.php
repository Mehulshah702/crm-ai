<?php

namespace App\CallFollowups\Console;

use App\CallFollowups\Telecaller\Pusher;
use Illuminate\Console\Command;

/** Every minute: send call follow-ups that changed to the Telecaller app. */
class SyncTelecallerCommand extends Command
{
    protected $signature = 'telecaller:sync-followups';

    protected $description = 'Send new and changed call follow-ups to Telecaller';

    public function handle(Pusher $pusher): int
    {
        $r = $pusher->run();
        $this->info("Queued {$r['queued']}, sent {$r['sent']}, failed {$r['failed']}.");

        return self::SUCCESS;
    }
}
