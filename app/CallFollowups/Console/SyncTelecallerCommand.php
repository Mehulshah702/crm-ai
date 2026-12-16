<?php

namespace App\CallFollowups\Console;

use App\CallFollowups\Telecaller\LeadPusher;
use App\CallFollowups\Telecaller\Pusher;
use Illuminate\Console\Command;

/** Every minute: send call follow-ups that changed to the Telecaller app. */
class SyncTelecallerCommand extends Command
{
    protected $signature = 'telecaller:sync-followups';

    protected $description = 'Send new and changed leads and call follow-ups to Telecaller';

    public function handle(Pusher $pusher, LeadPusher $leads): int
    {
        // Bulk gate: a run that changes more than 20 records is one bulk batch from then on.
        return (int) \App\BulkGate\Burst::within((int) config('bulkgate.run_bulk_after', 20), \App\BulkGate\Origin::SYSTEM, fn () => $this->work($pusher, $leads));
    }

    protected function work(Pusher $pusher, LeadPusher $leads): int
    {
        // Leads first, so Telecaller has the lead (its owner, stage and status) before a follow-up for it arrives.
        $l = $leads->run();
        if ($l['queued'] || $l['sent'] || $l['failed']) {
            $this->info("Leads: queued {$l['queued']}, sent {$l['sent']}, failed {$l['failed']}.");
        }

        $r = $pusher->run();
        $this->info("Queued {$r['queued']}, sent {$r['sent']}, failed {$r['failed']}.");

        return self::SUCCESS;
    }
}
