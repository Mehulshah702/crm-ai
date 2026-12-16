<?php

namespace App\Telecaller\Console;

use App\Telecaller\Services\NightAlerts;
use Illuminate\Console\Command;

/**
 * night:morning-alert: raises the bell alert "N night calls to answer first" for the night follow-ups due today, once the
 * company's morning time (Night AI settings, default 09:00, India time) has come. It is scheduled every ten minutes
 * and is safe to run any number of times: each person is alerted once per day (telecaller_night_alerts).
 */
class MorningAlertCommand extends Command
{
    protected $signature = 'night:morning-alert';

    protected $description = 'Bell alert for the night calls waiting to be answered first thing in the morning';

    public function handle(): int
    {
        $n = NightAlerts::morning();
        $this->info($n ? "Raised {$n} night-call alert".($n === 1 ? '' : 's').'.' : 'Nothing to alert.');

        return self::SUCCESS;
    }
}
