<?php

namespace App\TransactionLog\Http;

use App\TransactionLog\Recorder;
use App\TransactionLog\TraceContext;
use App\TransactionLog\Writer;
use Closure;
use Illuminate\Http\Request;

/**
 * Global middleware: opens a transaction (a trace id) when a request that should be logged
 * comes in, and writes its row afterwards. The row is written in terminate(), after the
 * response has gone out, so the caller never waits for the log. Nothing in here can throw.
 */
class LogRequests
{
    public function handle(Request $request, Closure $next)
    {
        $id = null;
        try {
            if (config('transactionlog.enabled')) {
                TraceContext::reset();   // a new request never inherits what an earlier one left behind
                if (Recorder::wantsInbound($request)) {
                    $id = TraceContext::begin();
                    $request->attributes->set('txlog.id', $id);
                }
            }
        } catch (\Throwable) {
        }

        $response = $next($request);

        try {
            if ($id !== null && config('transactionlog.response_header')) {
                $response->headers->set('X-Setu-Trace-Id', $id);
            }
        } catch (\Throwable) {
        }

        return $response;
    }

    public function terminate(Request $request, $response): void
    {
        if (! $request->attributes->has('txlog.id')) {
            return;
        }
        try {
            $ctx = TraceContext::end();
            if ($ctx) {
                Recorder::inbound($request, $response, $ctx);
            }
            Writer::flush();
        } catch (\Throwable) {
        }
    }
}
