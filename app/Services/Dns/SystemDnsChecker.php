<?php

namespace App\Services\Dns;

/**
 * Real DnsChecker backed by the system resolver via dns_get_record().
 *
 * dns_get_record($host, DNS_TXT) returns one entry per TXT record. PHP exposes
 * the value under 'txt' (the joined string) and, for multi-string records, the
 * individual chunks under 'entries'. We flatten both so a record split across
 * several quoted strings still surfaces as usable values.
 */
class SystemDnsChecker implements DnsChecker
{
    /**
     * {@inheritDoc}
     */
    public function txtRecords(string $host): array
    {
        // @ silences the E_WARNING dns_get_record emits when a host does not
        // resolve; we treat any failure as "no records published yet".
        $records = @dns_get_record($host, DNS_TXT);

        if ($records === false || $records === []) {
            return [];
        }

        $values = [];

        foreach ($records as $record) {
            if (isset($record['txt']) && $record['txt'] !== '') {
                $values[] = (string) $record['txt'];
            }

            // Some resolvers split a long TXT record into multiple strings; the
            // individual chunks are exposed under 'entries'.
            if (isset($record['entries']) && is_array($record['entries'])) {
                foreach ($record['entries'] as $entry) {
                    if ($entry !== '') {
                        $values[] = (string) $entry;
                    }
                }
            }
        }

        return array_values(array_unique($values));
    }
}
