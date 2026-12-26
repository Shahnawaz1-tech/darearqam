<?php

namespace App\Services;

/** Reads DNS. On its own, so that tests need no network. */
class DnsRecords
{
    /** @return list<string>|null the TXT records of a name, or null when the lookup itself failed */
    public function txt(string $name): ?array
    {
        // A server that does not answer gives a warning and false.
        $records = @dns_get_record($name, DNS_TXT);

        if ($records === false) {
            return null;
        }

        return array_values(array_filter(
            array_map(static fn (array $record): mixed => $record['txt'] ?? null, $records),
            is_string(...),
        ));
    }
}
