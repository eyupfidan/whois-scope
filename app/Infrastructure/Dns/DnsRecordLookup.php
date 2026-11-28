<?php

namespace App\Infrastructure\Dns;

use App\Domain\Whois\ValueObjects\DomainName;
use Illuminate\Support\Facades\Cache;

/**
 * Resolves the common public DNS record types for a domain using the
 * system resolver, normalised into a JSON-friendly shape.
 */
class DnsRecordLookup
{
    public function __construct(
        private readonly UdpDnsResolver $resolver,
    ) {}

    /**
     * @return array{domain: string, records: array<string, list<array<string, mixed>>>, resolved_at: string}
     */
    public function lookup(DomainName $domain): array
    {
        $host = $domain->toString();

        return Cache::remember(
            'dns:v1:'.hash('xxh128', $host),
            (int) config('whois.dns_cache_ttl', 300),
            fn (): array => [
                'domain' => $host,
                'records' => $this->resolveAll($host),
                'resolved_at' => now()->toIso8601String(),
            ],
        );
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function resolveAll(string $host): array
    {
        $records = [];

        foreach (['A', 'AAAA', 'CNAME', 'MX', 'NS', 'TXT', 'SOA', 'CAA'] as $type) {
            $records[$type] = [];

            // UDP can drop a packet; one retry keeps a lone loss from hiding a record set.
            for ($attempt = 0; $attempt < 2; $attempt++) {
                try {
                    $records[$type] = $this->resolver->query($host, $type);
                    break;
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        usort($records['MX'], fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return $records;
    }
}
