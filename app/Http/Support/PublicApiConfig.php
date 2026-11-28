<?php

namespace App\Http\Support;

/**
 * The API facts clients may rely on (endpoints, limits, cache times),
 * read from config so the /api/v1 index and the docs page never drift.
 */
class PublicApiConfig
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(): array
    {
        $diagnostics = (int) config('whois.diagnostics_rate_limit');

        return [
            'version' => 'v1',
            'bulk_limit' => (int) config('whois.bulk_limit'),
            'cache_ttl' => [
                'whois' => (int) config('whois.cache_ttl'),
                'dns' => (int) config('whois.dns_cache_ttl'),
                'diagnostics' => (int) config('whois.diagnostics_cache_ttl'),
                'lookalikes' => (int) config('whois.lookalike_cache_ttl'),
            ],
            'endpoints' => [
                ['method' => 'GET', 'path' => '/whois/{domain}', 'rate_limit' => (int) config('whois.rate_limit'), 'params' => ['format' => 'summary|full', 'refresh' => '1']],
                ['method' => 'GET', 'path' => '/whois/{domain}?refresh=1', 'rate_limit' => (int) config('whois.refresh_rate_limit')],
                ['method' => 'POST', 'path' => '/whois/bulk', 'rate_limit' => (int) config('whois.bulk_rate_limit')],
                ['method' => 'GET', 'path' => '/dns/{domain}', 'rate_limit' => (int) config('whois.dns_rate_limit')],
                ['method' => 'GET', 'path' => '/ssl/{domain}', 'rate_limit' => $diagnostics, 'shared_limit' => 'diagnostics'],
                ['method' => 'GET', 'path' => '/http/{domain}', 'rate_limit' => $diagnostics, 'shared_limit' => 'diagnostics'],
                ['method' => 'GET', 'path' => '/hosting/{domain}', 'rate_limit' => $diagnostics, 'shared_limit' => 'diagnostics'],
                ['method' => 'GET', 'path' => '/email/{domain}', 'rate_limit' => $diagnostics, 'shared_limit' => 'diagnostics'],
                ['method' => 'GET', 'path' => '/lookalikes/{domain}', 'rate_limit' => (int) config('whois.lookalike_rate_limit')],
            ],
        ];
    }
}
