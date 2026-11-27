<?php

namespace App\BulkGate;

use App\BulkGate\Bulk\BulkLane;
use App\BulkGate\Bulk\Routed\BoardBulkAction;
use App\BulkGate\Bulk\Routed\CampaignSend;
use App\BulkGate\Bulk\Routed\TelecallerEvents;
use App\BulkGate\Changes\ChangeLog;
use App\BulkGate\Changes\Observers;
use App\BulkGate\Changes\OpenWrites;
use App\BulkGate\Console\CheckDeliveryHealth;
use App\BulkGate\Console\PumpWebhooksV2;
use App\BulkGate\Console\PurgeChanges;
use App\BulkGate\Console\WorkBulkLane;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/**
 * Bulk gate: change log, webhooks v2, bulk lane and rate limits (docs/PLAN-bulk-gate.md).
 *
 * - The change-origin context travels through the queue: a job dispatched inside
 *   Origin::run() runs with the same origin and bulk batch id. Jobs dispatched outside a
 *   run() get nothing extra in their payload, so existing jobs are untouched.
 * - The change log observers (they do nothing while the change log is switched off), and
 *   the end-of-work refresh of *.created events (end of request, job or command).
 */
class BulkGateServiceProvider extends ServiceProvider
{
    public const PAYLOAD_KEY = 'setu_origin';

    public function boot(): void
    {
        // Jobs whose context was pushed, so exactly those pop it again.
        $pushed = new \WeakMap;

        Queue::createPayloadUsing(function () {
            if (! Origin::isExplicit()) {
                return [];
            }

            return [self::PAYLOAD_KEY => Origin::current()];
        });

        Event::listen(JobProcessing::class, function (JobProcessing $event) use ($pushed) {
            $ctx = $event->job->payload()[self::PAYLOAD_KEY] ?? null;
            if (is_array($ctx) && in_array($ctx['origin'] ?? null, Origin::ALL, true)) {
                Origin::push($ctx['origin'], $ctx['bulk_batch_id'] ?? null);
                $pushed[$event->job] = true;
            }
        });

        $restore = function ($event) use ($pushed) {
            if (isset($pushed[$event->job])) {
                unset($pushed[$event->job]);
                Origin::pop();
            }
        };
        Event::listen(JobProcessed::class, $restore);
        Event::listen(JobExceptionOccurred::class, $restore);

        Observers::register();

        // Existing bulk processes that can run in the bulk lane (per-company settings bulk_lane.*).
        BulkLane::registerType(CampaignSend::TYPE, CampaignSend::class);
        BulkLane::registerType(BoardBulkAction::TYPE, BoardBulkAction::class);
        BulkLane::registerType(TelecallerEvents::TYPE, TelecallerEvents::class);
        $flush = fn () => ChangeLog::flushPending();
        Event::listen(JobProcessed::class, $flush);
        Event::listen(JobExceptionOccurred::class, $flush);
        $this->app->terminating($flush);

        // A transaction that wrote change events has ended: sync_changes may read past them now.
        $ended = fn ($event) => OpenWrites::transactionEnded($event->connection->transactionLevel());
        Event::listen(TransactionCommitted::class, $ended);
        Event::listen(TransactionRolledBack::class, $ended);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('changes:purge')->dailyAt('02:40')->withoutOverlapping(60)->runInBackground();
            if (config('bulkgate.flags.ops_alerts')) {
                $schedule->command('ops:delivery-health')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
            }
            if (config('bulkgate.flags.bulk_lane')) {
                for ($i = 1; $i <= max(1, (int) config('bulkgate.bulk_lane.workers', 1)); $i++) {
                    $schedule->command("bulk:work --seconds=55 --name={$i}")->everyMinute()->withoutOverlapping(10)->runInBackground();
                }
            }
            if (config('bulkgate.flags.webhooks_v2')) {
                $schedule->command('webhooks:v2-pump --seconds=55')->everyMinute()->withoutOverlapping(5)->runInBackground();
            }
        });
        if ($this->app->runningInConsole()) {
            $this->commands([PurgeChanges::class, PumpWebhooksV2::class, WorkBulkLane::class, CheckDeliveryHealth::class]);
        }
    }
}
