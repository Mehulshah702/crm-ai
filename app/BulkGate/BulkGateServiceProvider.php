<?php

namespace App\BulkGate;

use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/**
 * Bulk gate: change log, webhooks v2, bulk lane and rate limits (docs/PLAN-bulk-gate.md).
 *
 * Step 1 only wires the change-origin context through the queue: a job dispatched inside
 * Origin::run() runs with the same origin and bulk batch id. Jobs dispatched outside a
 * run() get nothing extra in their payload, so existing jobs are untouched.
 */
class BulkGateServiceProvider extends ServiceProvider
{
    public const PAYLOAD_KEY = 'setu_origin';

    public function boot(): void
    {
        // Jobs whose context was pushed, so exactly those pop it again.
        $pushed = new \WeakMap();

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
    }
}
