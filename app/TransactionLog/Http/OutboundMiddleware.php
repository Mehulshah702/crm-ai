<?php

namespace App\TransactionLog\Http;

use App\TransactionLog\Recorder;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\RejectedPromise;
use Illuminate\Support\Carbon;
use Psr\Http\Message\RequestInterface;

/**
 * Guzzle middleware that records every call made through Laravel's Http client (WhatsApp, SMS,
 * AI, Google, customers' webhooks ...). Register it once with Http::globalMiddleware().
 * Callers can add hints with ->withOptions(['setu_log' => ['integration' => ..., 'company_id' => ...,
 * 'ref_type' => ..., 'ref_id' => ..., 'attempt' => ..., 'summary' => ...]]), or ['skip' => true].
 *
 * The caller always gets exactly what it would have got without this: the response, or the exception.
 */
final class OutboundMiddleware
{
    public static function make(): callable
    {
        return static function (callable $handler): callable {
            return static function (RequestInterface $request, array $options) use ($handler) {
                if (! config('transactionlog.enabled') || ! empty($options['setu_log']['skip'])) {
                    return $handler($request, $options);
                }

                $t0 = microtime(true);
                $startedAt = Carbon::now();

                try {
                    $promise = $handler($request, $options);
                } catch (\Throwable $e) {
                    Recorder::outbound($request, $options, null, $e, $t0, $startedAt);

                    throw $e;
                }

                return $promise->then(
                    function ($response) use ($request, $options, $t0, $startedAt) {
                        Recorder::outbound($request, $options, $response, null, $t0, $startedAt);

                        return $response;
                    },
                    function ($reason) use ($request, $options, $t0, $startedAt) {
                        $response = ($reason instanceof RequestException && $reason->hasResponse()) ? $reason->getResponse() : null;
                        Recorder::outbound($request, $options, $response, $reason instanceof \Throwable ? $reason : null, $t0, $startedAt);

                        return new RejectedPromise($reason);
                    }
                );
            };
        };
    }
}
