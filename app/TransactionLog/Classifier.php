<?php

namespace App\TransactionLog;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Which integration a request or call belongs to, and what to call it. */
final class Classifier
{
    public static function inbound(Request $request): string
    {
        $path = $request->path();
        foreach ((array) config('transactionlog.inbound', []) as [$pattern, $key]) {
            if (Str::is($pattern, $path)) {
                return $key;
            }
        }

        return str_starts_with($path, 'api/') ? 'api' : 'web-ui';
    }

    /** A machine-to-machine path (API, webhook): every method is logged, with full bodies. */
    public static function isMachine(Request $request): bool
    {
        return Str::is((array) config('transactionlog.machine_paths', []), $request->path());
    }

    public static function outbound(string $host, ?int $port = null): string
    {
        $host = strtolower($host);
        $hostPort = $port ? $host.':'.$port : $host;

        foreach ((array) config('transactionlog.hosts', []) as [$pattern, $key]) {
            if (fnmatch($pattern, $host) || fnmatch($pattern, $hostPort)) {
                return $key;
            }
        }
        // hosts that come from this installation's own settings
        foreach ([
            'whatsapp-lite-gateway' => config('walite.gateway.url'),
            'telecaller-api' => config('telecaller.api_url'),
        ] as $key => $url) {
            if (! $url) {
                continue;
            }
            $h = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
            $p = parse_url((string) $url, PHP_URL_PORT);
            if ($h !== '' && $h === $host && (! $p || ! $port || (int) $p === (int) $port)) {
                return $key;
            }
        }

        return 'external';
    }

    public static function kind(string $integration, string $direction): string
    {
        if ($direction === 'out') {
            // Meta, MSG91 ... also send webhooks *to* us; a call *to* them is a plain call. Only a customer's webhook is a webhook going out.
            return $integration === 'customer-webhook' ? 'webhook' : 'http';
        }

        return (string) (config('transactionlog.kinds.'.$integration) ?? 'api');
    }

    public static function label(?string $key): string
    {
        if ($key === null || $key === '') {
            return '—';
        }

        return (string) (config('transactionlog.labels.'.$key) ?? $key);
    }

    /** @return array<string, string> key => label, for the filter drop-down */
    public static function options(): array
    {
        $labels = (array) config('transactionlog.labels', []);
        asort($labels);

        return $labels;
    }
}
