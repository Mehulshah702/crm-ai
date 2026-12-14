<?php

namespace App\CallFollowups\Console;

use App\CallFollowups\Telecaller\LeadPusher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Send leads to Telecaller. The one-minute `telecaller:sync-followups` already does this run for every company that
 * switched it on; this command is for doing it by hand: the first full copy after switching the sync on, one company
 * only, or a resend of everything (also scheduled every night as a safety net).
 */
class SyncLeadsCommand extends Command
{
    protected $signature = 'telecaller:sync-leads
        {--admin= : only this SetuCRM admin (company) id}
        {--full : look at every lead, not only those changed since the last run}
        {--resend : forget what Telecaller accepted, so every lead goes out again with its status (implies --full)}';

    protected $description = 'Send pipeline leads to Telecaller (companies that switched lead sync on)';

    public function handle(LeadPusher $pusher): int
    {
        $resend = (bool) $this->option('resend');
        $full = $resend || (bool) $this->option('full');
        $admins = DB::table('telecaller_settings')->where('enabled', true)->where('push_leads', true)
            ->when($this->option('admin'), fn ($q, $id) => $q->where('admin_id', (int) $id))->pluck('admin_id');
        if ($admins->isEmpty()) {
            $this->warn('No company has "Send leads to Telecaller" switched on (Integrations → Telecaller sync).');

            return self::SUCCESS;
        }

        LeadPusher::forgetCache();
        $queued = 0;
        foreach ($admins as $adminId) {
            if (! LeadPusher::enabledFor((int) $adminId)) {
                $this->warn("Company {$adminId}: TELECALLER_API_URL / TELECALLER_API_TOKEN are not set in .env.");
                continue;
            }
            $n = $pusher->catchUp((int) $adminId, $full, $resend);
            $this->line("Company {$adminId}: {$n} lead(s) queued.");
            $queued += $n;
        }

        $r = $pusher->run();
        $this->info("Queued {$queued}, sent {$r['sent']}, failed {$r['failed']}.");

        return $r['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
