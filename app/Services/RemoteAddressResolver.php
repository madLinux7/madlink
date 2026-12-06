<?php

declare(strict_types=1);

namespace App\Services;

class RemoteAddressResolver
{
    /** @return list<string> */
    public function resolve(string $host): array
    {
        // A resolver failure (SERVFAIL, timeout) raises a warning; callers reject the empty answer.
        $records = @dns_get_record($host.'.', DNS_A | DNS_AAAA);
        $addresses = [];
        foreach ($records ?: [] as $record) {
            if (isset($record['ip'])) {
                $addresses[] = $record['ip'];
            } elseif (isset($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($addresses));
    }
}
