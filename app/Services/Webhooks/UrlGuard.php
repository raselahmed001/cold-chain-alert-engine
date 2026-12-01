<?php

namespace App\Services\Webhooks;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * SSRF protection: only public http(s) targets are allowed.
 */
class UrlGuard
{
    /**
     * Ranges not covered, or not covered on every PHP build, by the global-range filter.
     */
    private const BLOCKED_RANGES = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '2002::/16', 'fc00::/7',
        'fe80::/10', 'ff00::/8',
    ];

    public function __construct(private readonly DnsResolver $resolver) {}

    /**
     * @throws UnsafeUrlException
     */
    public function inspect(string $url): WebhookTarget
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new UnsafeUrlException('The URL must be an absolute http or https URL.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('The URL must not contain credentials.');
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        if ($this->privateTargetsAllowed()) {
            return new WebhookTarget($host, $port);
        }

        if ($host === 'localhost' || preg_match('/\.(localhost|local|internal)$/', $host)) {
            throw new UnsafeUrlException('The URL must point to a public host.');
        }

        $literal = trim($host, '[]');
        $isIp = filter_var($literal, FILTER_VALIDATE_IP) !== false;
        $addresses = $isIp ? [$literal] : $this->resolver->resolve($host);

        if ($addresses === []) {
            throw new UnsafeUrlException('The URL host could not be resolved.');
        }

        foreach ($addresses as $address) {
            if (! $this->isPublic($address)) {
                throw new UnsafeUrlException('The URL must point to a public host.');
            }
        }

        // The request is pinned to the addresses checked here (no DNS rebinding).
        return new WebhookTarget($host, $port, $isIp ? [] : $addresses);
    }

    private function isPublic(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && ! IpUtils::checkIp($address, self::BLOCKED_RANGES);
    }

    private function privateTargetsAllowed(): bool
    {
        return config('coldchain.webhooks.allow_private_targets')
            && app()->environment('local', 'testing');
    }
}
