<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Every command runs in the background, so schedule:run only starts
        // them and one slow command never delays the others. No lock is left
        // at Laravel's 24-hour default: a run killed part-way (cron time
        // limit, memory, restart) never releases its lock, and a day-long
        // lock once silently stopped every sheet sync until it ran out.

        // Nightly follow-up status maintenance:
        //  - past-due in_progress  -> missed (+ create next-day pending child)
        //  - today's  pending      -> in_progress
        // Run here rather than dispatched to the queue, so a big night's work
        // is not cut off by a queue worker's job timeout.
        $schedule->command('followups-manage --sync')
            ->dailyAt('00:01')
            ->withoutOverlapping(120)
            ->onOneServer()
            ->runInBackground();

        // Queue workers, see config/queue.php "scheduled_workers". Each one
        // has its own --name, so each gets its own overlap lock and they run
        // side by side. A worker stops taking jobs after 50 seconds; the lock
        // only matters if one is killed, and then frees its slot in 10 minutes.
        foreach (config('queue.scheduled_workers', []) as $name => $worker) {
            for ($i = 1; $i <= $worker['processes']; $i++) {
                $schedule->command("queue:work --name={$name}-{$i} --queue={$worker['queues']} --stop-when-empty --max-time=50")
                    ->everyMinute()
                    ->withoutOverlapping(10)
                    ->runInBackground();
            }
        }

        // The two sheet syncs take no command-wide lock. Each sheet is locked
        // on its own while it syncs, so a run that overlaps the previous one
        // works on the other sheets, and one slow or broken sheet only ever
        // holds up itself. Each run stops starting new work after 50 seconds.

        // Data Source → Google Sheet connections (service account).
        $schedule->command('sync:google-sheets')
            ->everyMinute()
            ->runInBackground();

        // Contacts → "Google Sheets Import": new rows from each tenant's
        // connected sheets, imported 100 at a time, so they become leads
        // within a minute or two.
        $schedule->command('sync:google-drive-sheets')
            ->everyMinute()
            ->runInBackground();

        // Website events are processed in the request that receives them, so
        // this normally finds nothing. It only catches events stranded by a
        // restart on a site with no further traffic to sweep them up.
        $schedule->command('website:pump')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->runInBackground();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
