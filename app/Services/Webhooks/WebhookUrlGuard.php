<?php

namespace App\Services\Webhooks;

use InvalidArgumentException;

/**
 * Stops a company from pointing a webhook at the CRM's own server or
 * private network (SSRF): only public https URLs are allowed.
 *
 * Checked when the URL is saved AND before every send, because a domain
 * can be re-pointed at a private address after it was saved. Redirects are
 * never followed when sending, for the same reason.
 */
class WebhookUrlGuard
{
    private const BLOCKED_HOSTS = ['localhost', 'localhost.localdomain', 'metadata.google.internal'];

    /** @throws InvalidArgumentException with a message fit to show the admin */
    public function assertSafe(string $url): void
    {
        $parts = parse_url($url);

        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            throw new InvalidArgumentException('Enter a full URL, for example https://example.com/webhooks/setu.');
        }

        $scheme = strtolower($parts['scheme']);
        $allowed = config('webhooks.allow_http') ? ['https', 'http'] : ['https'];

        if (! in_array($scheme, $allowed, true)) {
            throw new InvalidArgumentException('The URL must start with https://.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Do not put a username or password in the URL. Check the signature header instead.');
        }

        if (config('webhooks.allow_private_hosts')) {
            return;
        }

        $host = strtolower(trim($parts['host'], '[]'));

        if (in_array($host, self::BLOCKED_HOSTS, true) || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new InvalidArgumentException('Internal addresses are not allowed.');
        }

        foreach ($this->resolve($host) as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new InvalidArgumentException('The URL points to a private or internal address, which is not allowed.');
            }
        }
    }

    /** @return string[] */
    private function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $ips = [];

        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            if (! empty($record['ip'])) {
                $ips[] = $record['ip'];
            }
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        if ($ips === []) {
            $ips = @gethostbynamel($host) ?: [];
        }

        if ($ips === []) {
            throw new InvalidArgumentException("The domain {$host} could not be found.");
        }

        return $ips;
    }

    private function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}
