<?php

namespace App\TransactionLog;

use App\Models\Contact;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\Notes;
use App\TransactionLog\Console\PurgeTransactionLogs;
use App\TransactionLog\Http\OutboundMiddleware;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/**
 * Transaction log (super admin → Transaction logs). See docs/transaction-log.md.
 *
 * Incoming requests are logged by the LogRequests middleware (a global middleware, see the HTTP
 * kernel). This provider hooks up everything else: calls out (Http client), mail, queue jobs
 * (the trace id travels with the job), the records a transaction touches, and the hourly purge (everything older than 24 hours goes).
 * Every hook starts with the on/off switch, so with TXLOG_ENABLED=false nothing here does any work.
 */
class TransactionLogServiceProvider extends ServiceProvider
{
    public const PAYLOAD_KEY = 'setu_trace';

    /** Who and which company the job works for, so the calls it makes are filed under them. */
    public const CONTEXT_KEY = 'setu_trace_ctx';

    public function boot(): void
    {
        Http::globalMiddleware(OutboundMiddleware::make());

        // A job queued during a transaction carries its trace id along.
        Queue::createPayloadUsing(function () {
            if (! config('transactionlog.enabled')) {
                return [];
            }
            $id = TraceContext::id();

            return $id ? [self::PAYLOAD_KEY => $id, self::CONTEXT_KEY => Recorder::carry()] : [];
        });

        $running = new \WeakMap;
        Event::listen(JobProcessing::class, function (JobProcessing $event) use ($running) {
            if (! config('transactionlog.enabled')) {
                return;
            }
            $inherited = $event->job->payload()[self::PAYLOAD_KEY] ?? null;
            $inherited = is_string($inherited) && $inherited !== '' ? $inherited : null;
            $id = TraceContext::begin($inherited);
            $carried = $event->job->payload()[self::CONTEXT_KEY] ?? null;
            if ($inherited !== null && is_array($carried)) {
                if (! empty($carried['company'])) {
                    TraceContext::set('company', (int) $carried['company']);
                }
                if (! empty($carried['actor_id'])) {
                    TraceContext::set('actor', ['id' => (int) $carried['actor_id'], 'label' => $carried['actor_label'] ?? null]);
                }
            }
            $running[$event->job] = ['id' => $id, 'inherited' => $inherited !== null, 't0' => microtime(true), 'started' => Carbon::now()];
        });

        $finish = function ($job, ?\Throwable $failure) use ($running) {
            if (! isset($running[$job])) {
                return;
            }
            $s = $running[$job];
            unset($running[$job]);
            try {
                Recorder::job($job->resolveName(), (string) $job->getQueue(), (int) $job->attempts(), $s['t0'], $s['started'], $s['inherited'], $s['id'], $failure);
            } catch (\Throwable) {
            }
            TraceContext::end();
            Writer::flush();
        };
        Event::listen(JobProcessed::class, fn (JobProcessed $e) => $finish($e->job, null));
        Event::listen(JobExceptionOccurred::class, fn (JobExceptionOccurred $e) => $finish($e->job, $e->exception));
        Event::listen(JobFailed::class, fn (JobFailed $e) => $finish($e->job, $e->exception));

        Event::listen(MessageSent::class, function (MessageSent $event) {
            if (config('transactionlog.enabled')) {
                Recorder::mail($event->message);
            }
        });

        // Calls made by artisan commands (sheet sync, poll commands ...) are written when the command ends.
        Event::listen(CommandFinished::class, fn () => Writer::flush());
        $this->app->terminating(fn () => Writer::flush());

        foreach ([Lead::class, Contact::class, Notes::class, Followup::class] as $model) {
            $model::observe(AffectedObserver::class);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            // every hour: deletes everything older than 24 hours from both log tables, then checks that none is left
            $schedule->command('txlog:purge')->hourly()->withoutOverlapping(60)->runInBackground();
        });
        if ($this->app->runningInConsole()) {
            $this->commands([PurgeTransactionLogs::class]);
        }
    }
}
