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

        // Setu-SMS sync: drop change-log rows older than 7 days and timeline keys older than 90 days (does nothing useful while the link is off)
        $schedule->command('setusms:prune')->dailyAt('03:20')->onOneServer();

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
        // side by side. A worker stays up for 55 seconds, checking for jobs
        // every second, so a new lead's messages go out within seconds rather
        // than at the next minute's start. The lock only matters if one is
        // killed, and then frees its slot in 10 minutes.
        foreach (config('queue.scheduled_workers', []) as $name => $worker) {
            for ($i = 1; $i <= $worker['processes']; $i++) {
                $schedule->command("queue:work --name={$name}-{$i} --queue={$worker['queues']} --sleep=1 --max-time=55")
                    ->everyMinute()
                    ->withoutOverlapping(10)
                    ->runInBackground();
            }
        }

        // The two sheet syncs take no command-wide lock. Each sheet is locked
        // on its own while it syncs, so a run that overlaps the previous one
        // works on the other sheets, and one slow or broken sheet only ever
        // holds up itself. Each run lasts 55 seconds and checks every sheet
        // every 5 seconds (less often when one Google account has many
        // sheets, to stay inside Google's read quota), so a new row is in the
        // CRM within seconds. A sheet that fails waits for the next run.

        // Data Source → Google Sheet connections (service account).
        $schedule->command('sync:google-sheets --seconds=55 --every=5')
            ->everyMinute()
            ->runInBackground();

        // Contacts → "Google Sheets Import": new rows from each tenant's
        // connected sheets, imported 100 at a time.
        $schedule->command('sync:google-drive-sheets --seconds=55 --every=5')
            ->everyMinute()
            ->runInBackground();

        // Website events are processed in the request that receives them, so
        // this normally finds nothing. It only catches events stranded by a
        // restart on a site with no further traffic to sweep them up.
        $schedule->command('website:pump')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->runInBackground();

        // Outgoing webhooks: queue retries that are due and rescue sends a
        // crashed worker left behind. Sending itself runs on the "webhooks"
        // queue worker (config/queue.php scheduled_workers).
        $schedule->command('webhooks:work')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->runInBackground();

        // How far behind each webhook lane is (live / normal / low / bulk): logged every minute,
        // with a warning when the live lane is over 2 minutes late. See WebhookLagCommand.
        $schedule->command('webhooks:lag')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->runInBackground();

        // Auto call follow-ups (app/CallFollowups): book follow-ups for new leads (any source), a few
        // at a time, and for idle leads once a day. See docs/call-followups.md.
        $schedule->command('followups:plan')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->runInBackground();

        $schedule->command('followups:plan --idle')
            ->dailyAt('10:20')
            ->withoutOverlapping(60)
            ->onOneServer()
            ->runInBackground();

        // Auto call follow-ups → Telecaller: send new and changed call follow-ups to the app, and catch
        // the changes SetuCRM makes without a model event. Only companies that switched it on.
        $schedule->command('telecaller:sync-followups')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->runInBackground();

        // Night AI: the bell alert for night calls waiting to be answered first (each company's own morning time; once a day per person)
        $schedule->command('night:morning-alert')
            ->everyTenMinutes()
            ->withoutOverlapping(5)
            ->runInBackground();

        // Leads → Telecaller safety net: a full look at every lead of the companies that switched it on, for the changes
        // that fire no model event and fall outside the one-minute catch-up. Only what changed is sent.
        $schedule->command('telecaller:sync-leads --full')
            ->dailyAt('03:30')
            ->withoutOverlapping(120)
            ->onOneServer()
            ->runInBackground();

        // Keep the webhook delivery log to config('webhooks.keep_days').
        $schedule->command('webhooks:prune')
            ->dailyAt('02:15')
            ->withoutOverlapping(60)
            ->onOneServer()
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
