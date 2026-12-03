<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

use RuntimeException;

class PublicHostResolver
{
    public function resolve(string $host): string
    {
        $addresses = $this->lookup($host);
        if ($addresses === []) {
            throw new RuntimeException('Repository host has no public address.');
        }
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
                throw new RuntimeException('Repository host resolves to a non-public address.');
            }
        }

        return $addresses[0];
    }

    /** @return list<string> */
    protected function lookup(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if ($records === false) {
            throw new RuntimeException('Cannot resolve repository host.');
        }
        $addresses = [];
        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($address)) {
                $addresses[] = $address;
            }
        }

        return array_values(array_unique($addresses));
    }
}
