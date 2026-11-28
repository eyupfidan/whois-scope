<?php

namespace App\Infrastructure\Diagnostics;

use App\Infrastructure\Dns\UdpDnsResolver;

/**
 * Who hosts a domain: for each address it resolves to, the reverse DNS
 * name and the announcing network (ASN, prefix, country, operator).
 * ASN data comes from Team Cymru's IP-to-ASN DNS service, so it needs
 * nothing but DNS.
 */
class HostingLookup
{
    private const MAX_ADDRESSES = 6;

    public function __construct(
        private readonly UdpDnsResolver $resolver,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function lookup(string $domain): array
    {
        $answers = $this->resolver->lookupMany([
            'a' => [$domain, 'A'],
            'aaaa' => [$domain, 'AAAA'],
            'www' => ["www.{$domain}", 'CNAME'],
        ]);

        $ips = array_slice(array_values(array_unique(array_merge(
            array_column($answers['a']['records'] ?? [], 'value'),
            array_column($answers['aaaa']['records'] ?? [], 'value'),
        ))), 0, self::MAX_ADDRESSES);

        $queries = [];
        foreach ($ips as $i => $ip) {
            $queries["ptr{$i}"] = [$this->reverseName($ip), 'PTR'];

            if (PublicTargetResolver::isPublic($ip)) {
                $queries["origin{$i}"] = [$this->originName($ip), 'TXT'];
            }
        }

        $first = $queries === [] ? [] : $this->resolver->lookupMany($queries);

        $addresses = [];
        $asnQueries = [];
        foreach ($ips as $i => $ip) {
            // "13335 | 104.16.0.0/13 | US | arin | 2014-03-28" — several lines when prefixes overlap; take the most specific.
            $origins = array_map(
                fn (array $record): array => array_map('trim', explode('|', (string) $record['value'])),
                $first["origin{$i}"]['records'] ?? [],
            );
            usort($origins, fn (array $a, array $b): int => $this->prefixLength($b[1] ?? '') <=> $this->prefixLength($a[1] ?? ''));
            $origin = $origins[0] ?? null;
            $asn = $origin ? (explode(' ', $origin[0])[0] ?? null) : null;

            $addresses[] = [
                'ip' => $ip,
                'version' => str_contains($ip, ':') ? 6 : 4,
                'public' => PublicTargetResolver::isPublic($ip),
                'ptr' => $first["ptr{$i}"]['records'][0]['value'] ?? null,
                'asn' => $asn ? (int) $asn : null,
                'prefix' => $origin[1] ?? null,
                'country' => isset($origin[2]) && $origin[2] !== '' ? strtoupper($origin[2]) : null,
                'registry' => isset($origin[3]) ? strtoupper($origin[3]) : null,
                'network' => null,
            ];

            if ($asn) {
                $asnQueries["as{$asn}"] = ["AS{$asn}.asn.cymru.com", 'TXT'];
            }
        }

        // "13335 | US | arin | 2010-07-14 | CLOUDFLARENET, US"
        $names = $asnQueries === [] ? [] : $this->resolver->lookupMany($asnQueries);
        foreach ($addresses as &$address) {
            $record = $names['as'.$address['asn']]['records'][0]['value'] ?? null;

            if ($record) {
                $parts = array_map('trim', explode('|', (string) $record));
                $address['network'] = $parts[4] ?? null;
            }
        }
        unset($address);

        return [
            'domain' => $domain,
            'addresses' => $addresses,
            'www_cname' => $answers['www']['records'][0]['value'] ?? null,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    private function reverseName(string $ip): string
    {
        if (! str_contains($ip, ':')) {
            return implode('.', array_reverse(explode('.', $ip))).'.in-addr.arpa';
        }

        return implode('.', array_reverse(str_split(bin2hex((string) inet_pton($ip))))).'.ip6.arpa';
    }

    private function originName(string $ip): string
    {
        if (! str_contains($ip, ':')) {
            return implode('.', array_reverse(explode('.', $ip))).'.origin.asn.cymru.com';
        }

        return implode('.', array_reverse(str_split(bin2hex((string) inet_pton($ip))))).'.origin6.asn.cymru.com';
    }

    private function prefixLength(string $prefix): int
    {
        return (int) (explode('/', $prefix)[1] ?? 0);
    }
}
