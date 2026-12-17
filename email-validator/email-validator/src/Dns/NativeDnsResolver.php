<?php

declare(strict_types=1);

namespace App\Dns;

final class NativeDnsResolver implements DnsResolver
{
    public function hasMailServer(string $domain): bool
    {
        $host = rtrim($domain, '.') . '.';

        // RFC 5321: with no MX record, mail falls back to the domain's A/AAAA record.
        return checkdnsrr($host, 'MX') || checkdnsrr($host, 'A') || checkdnsrr($host, 'AAAA');
    }
}
