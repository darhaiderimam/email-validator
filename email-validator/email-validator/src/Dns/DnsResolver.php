<?php

declare(strict_types=1);

namespace App\Dns;

interface DnsResolver
{
    /** True when the domain can receive email (MX record, or A/AAAA fallback). */
    public function hasMailServer(string $domain): bool;
}
