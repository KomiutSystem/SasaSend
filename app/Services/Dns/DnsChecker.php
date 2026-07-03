<?php

namespace App\Services\Dns;

/**
 * Looks up the TXT records published for a host.
 *
 * Custom-domain ownership is proven by having the tenant publish a DNS TXT
 * record containing a per-provider verification token; the verify flow reads
 * the records via this contract and checks the token is present. Abstracting
 * the lookup lets tests bind a fake that returns a controlled record set
 * without touching real DNS.
 */
interface DnsChecker
{
    /**
     * Return the list of TXT record strings published for $host.
     *
     * Each element is a single TXT record's full string value. When the host
     * has no TXT records (or does not resolve), an empty array is returned.
     *
     * @return array<int, string>
     */
    public function txtRecords(string $host): array;
}
