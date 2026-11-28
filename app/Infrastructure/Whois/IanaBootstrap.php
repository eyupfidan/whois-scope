<?php

namespace App\Infrastructure\Whois;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Discovers WHOIS and RDAP endpoints for a TLD from IANA, so extensions
 * missing from the bundled server list can still be looked up.
 */
class IanaBootstrap
{
    private const IANA_WHOIS_HOST = 'whois.iana.org';

    private const RDAP_BOOTSTRAP_URL = 'https://data.iana.org/rdap/dns.json';

    public function __construct(
        private readonly FastSocketLoader $loader,
    ) {}

    /**
     * Port-43 WHOIS host IANA lists for the TLD, or null when the registry publishes none.
     */
    public function whoisServerFor(string $tld): ?string
    {
        $tld = $this->normalizeTld($tld);

        $host = Cache::remember(
            "iana:whois:{$tld}",
            now()->addDays(7),
            fn (): string => $this->queryIanaWhois($tld) ?? '',
        );

        return $host === '' ? null : $host;
    }

    /**
     * RDAP base URLs (with trailing slash) registered for the TLD.
     *
     * @return list<string>
     */
    public function rdapBaseUrlsFor(string $tld): array
    {
        $tld = $this->normalizeTld($tld);

        return $this->rdapServices()[$tld] ?? [];
    }

    /**
     * @return array<string, list<string>>
     */
    private function rdapServices(): array
    {
        $services = Cache::get('iana:rdap:dns');

        if (is_array($services) && $services !== []) {
            return $services;
        }

        $services = $this->fetchRdapServices();

        // Cache failures briefly so an IANA outage does not hammer the endpoint.
        Cache::put('iana:rdap:dns', $services, $services === [] ? now()->addMinutes(5) : now()->addDay());

        return $services;
    }

    /**
     * @return array<string, list<string>>
     */
    private function fetchRdapServices(): array
    {
        try {
            $response = Http::timeout((int) config('whois.timeout', 8))
                ->acceptJson()
                ->get(self::RDAP_BOOTSTRAP_URL);

            if (! $response->successful()) {
                return [];
            }

            $map = [];

            foreach ($response->json('services', []) as $service) {
                [$tlds, $urls] = [$service[0] ?? [], $service[1] ?? []];
                $urls = array_values(array_map(
                    fn (string $url): string => rtrim($url, '/').'/',
                    array_filter($urls, fn ($url): bool => is_string($url) && str_starts_with($url, 'https://')),
                ));

                foreach ($tlds as $tld) {
                    $map[strtolower((string) $tld)] = $urls;
                }
            }

            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    private function queryIanaWhois(string $tld): ?string
    {
        try {
            $text = $this->loader->loadText(self::IANA_WHOIS_HOST, $tld."\r\n");
        } catch (Throwable) {
            return null;
        }

        if (preg_match('/^whois:[ \t]*([a-z0-9.-]+\.[a-z0-9-]+)[ \t]*$/mi', $text, $matches)) {
            return strtolower($matches[1]);
        }

        return null;
    }

    private function normalizeTld(string $tld): string
    {
        return strtolower(ltrim(trim($tld), '.'));
    }
}
