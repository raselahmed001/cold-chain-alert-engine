<?php

namespace App\Services\Webhooks;

class DnsResolver
{
    /**
     * @return list<string> Every IPv4 and IPv6 address of the host.
     */
    public function resolve(string $host): array
    {
        $ipv4 = gethostbynamel($host) ?: [];
        $ipv6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return array_values(array_unique([...$ipv4, ...$ipv6]));
    }
}
