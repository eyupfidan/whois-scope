<?php

namespace App\Infrastructure\Diagnostics;

use App\Domain\Whois\Services\LookalikeGenerator;
use App\Infrastructure\Dns\UdpDnsResolver;

/**
 * Checks generated look-alike domains over DNS (not WHOIS, which would
 * hammer registries): a name that exists in DNS is registered; for those
 * we also note whether it has a website (A) or can receive mail (MX).
 */
class LookalikeScanner
{
    public function __construct(
        private readonly LookalikeGenerator $generator,
        private readonly UdpDnsResolver $resolver,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function scan(string $domain): array
    {
        $variants = $this->generator->generate($domain, (int) config('whois.lookalike_limit', 80));

        $queries = [];
        foreach ($variants as $i => $variant) {
            $queries["ns{$i}"] = [$variant['domain'], 'NS'];
        }

        $exists = $queries === [] ? [] : $this->resolver->lookupMany($queries);

        $registered = [];
        $details = [];
        foreach ($variants as $i => $variant) {
            $answer = $exists["ns{$i}"] ?? null;

            if ($answer !== null && $answer['rcode'] === UdpDnsResolver::RCODE_NOERROR) {
                $registered[$i] = true;
                $details["a{$i}"] = [$variant['domain'], 'A'];
                $details["mx{$i}"] = [$variant['domain'], 'MX'];
            }
        }

        $extra = $details === [] ? [] : $this->resolver->lookupMany($details);

        $results = [];
        foreach ($variants as $i => $variant) {
            $answer = $exists["ns{$i}"] ?? null;
            $status = match (true) {
                $answer === null => 'unknown',
                isset($registered[$i]) => 'registered',
                $answer['rcode'] === UdpDnsResolver::RCODE_NXDOMAIN => 'available',
                default => 'unknown',
            };

            $results[] = [
                'domain' => $variant['domain'],
                'kind' => $variant['kind'],
                'status' => $status,
                'website' => isset($registered[$i]) && ! empty($extra["a{$i}"]['records']),
                'mail' => isset($registered[$i]) && ! empty($extra["mx{$i}"]['records']),
            ];
        }

        // Registered ones first — those are what the user needs to look at.
        usort($results, fn (array $a, array $b): int => [$a['status'] !== 'registered', ! $a['mail'], ! $a['website']]
            <=> [$b['status'] !== 'registered', ! $b['mail'], ! $b['website']]);

        return [
            'domain' => $domain,
            'checked' => count($results),
            'registered' => count($registered),
            'results' => $results,
            'checked_at' => now()->toIso8601String(),
        ];
    }
}
