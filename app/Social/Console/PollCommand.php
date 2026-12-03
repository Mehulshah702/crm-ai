<?php

namespace App\Social\Console;

use App\Social\Models\SocialAccount;
use App\Social\Services\IndiaMart;
use App\Social\Services\LinkedIn;
use Illuminate\Console\Command;

/** Fetches new LinkedIn form leads and IndiaMART enquiries. Scheduled every 10 minutes. */
class PollCommand extends Command
{
    protected $signature = 'social:poll {--provider=}';

    protected $description = 'Fetch new leads from LinkedIn Lead Gen Forms and IndiaMART';

    public function handle(): int
    {
        // Bulk gate: a run that creates more than 20 records (a backlog) turns into one bulk batch from then on.
        return (int) \App\BulkGate\Burst::within((int) config('bulkgate.run_bulk_after', 20), \App\BulkGate\Origin::SYSTEM, fn () => $this->work());
    }

    protected function work(): int
    {
        $q = SocialAccount::whereIn('provider', ['linkedin', 'indiamart'])->whereIn('status', ['connected', 'error']);
        if ($p = $this->option('provider')) {
            $q->where('provider', $p);
        }
        foreach ($q->get() as $a) {
            if ($a->provider === 'indiamart' && ! $a->access_token) {
                continue;   // push-only channel: IndiaMART sends leads to us
            }
            try {
                $n = $a->provider === 'linkedin' ? LinkedIn::poll($a) : IndiaMart::poll($a);
                $this->line("{$a->provider} #{$a->id}: $n new");
            } catch (\Throwable $e) {
                $a->forceFill(['status' => $a->status === 'reconnect' ? 'reconnect' : 'error', 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
                $this->warn("{$a->provider} #{$a->id}: ".$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
