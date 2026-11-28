<?php

namespace App\Infrastructure\Whois;

use App\Domain\Whois\Entities\WhoisRecord;
use App\Domain\Whois\Exceptions\WhoisLookupException;
use App\Domain\Whois\ValueObjects\DomainName;
use App\Domain\Whois\ValueObjects\DomainRegistrationStatus;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Minimal RDAP (RFC 9083) domain client. Used for TLDs that have no
 * port-43 WHOIS service, or whose WHOIS server is unreachable.
 */
class RdapClient
{
    public function __construct(
        private readonly IanaBootstrap $bootstrap,
    ) {}

    public function supports(DomainName $domain): bool
    {
        return $this->bootstrap->rdapBaseUrlsFor($this->tldOf($domain)) !== [];
    }

    /**
     * @throws WhoisLookupException
     */
    public function lookup(DomainName $domain): WhoisRecord
    {
        $baseUrls = $this->bootstrap->rdapBaseUrlsFor($this->tldOf($domain));
        $lastError = null;

        foreach ($baseUrls as $baseUrl) {
            try {
                $response = Http::timeout((int) config('whois.timeout', 8))
                    ->connectTimeout((int) config('whois.connect_timeout', 3))
                    ->withHeaders(['Accept' => 'application/rdap+json, application/json'])
                    ->get($baseUrl.'domain/'.$domain->toString());

                if ($response->status() === 404) {
                    return $this->availableRecord($domain, $baseUrl);
                }

                if ($response->successful() && is_array($response->json())) {
                    return $this->mapRecord($domain, $response->json(), $baseUrl);
                }

                $lastError = new \RuntimeException("RDAP {$baseUrl} responded with HTTP {$response->status()}");
            } catch (Throwable $exception) {
                $lastError = $exception;
            }
        }

        throw new WhoisLookupException($domain->toString(), $lastError);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function mapRecord(DomainName $domain, array $data, string $baseUrl): WhoisRecord
    {
        $events = $this->events($data['events'] ?? []);
        $registrar = $this->entityWithRole($data['entities'] ?? [], 'registrar');
        $abuse = $registrar ? $this->entityWithRole($registrar['entities'] ?? [], 'abuse') : null;
        $abuse ??= $this->entityWithRole($data['entities'] ?? [], 'abuse');
        $registrant = $this->entityWithRole($data['entities'] ?? [], 'registrant');

        $nameServers = array_values(array_filter(array_map(
            fn ($ns): ?string => is_array($ns) && isset($ns['ldhName']) ? strtolower((string) $ns['ldhName']) : null,
            $data['nameservers'] ?? [],
        )));

        $states = array_values(array_map('strval', $data['status'] ?? []));
        $signed = $data['secureDNS']['delegationSigned'] ?? null;

        return new WhoisRecord(
            domain: DomainName::fromValidated(strtolower((string) ($data['ldhName'] ?? $domain->toString()))),
            registrationStatus: DomainRegistrationStatus::Registered,
            whoisServer: (string) parse_url($baseUrl, PHP_URL_HOST),
            registrar: $registrar ? $this->vcardValue($registrar, 'fn') : null,
            owner: $registrant ? ($this->vcardValue($registrant, 'org') ?? $this->vcardValue($registrant, 'fn')) : null,
            createdAt: $events['registration'] ?? null,
            updatedAt: $events['last changed'] ?? null,
            expiresAt: $events['expiration'] ?? null,
            nameServers: $nameServers,
            states: $states,
            dnssec: $signed === null ? null : ($signed ? 'signedDelegation' : 'unsigned'),
            raw: (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            source: WhoisRecord::SOURCE_RDAP,
            registrarIanaId: $registrar ? $this->ianaId($registrar) : null,
            abuseEmail: $abuse ? $this->vcardValue($abuse, 'email') : null,
            abusePhone: $abuse ? $this->vcardValue($abuse, 'tel') : null,
            registrarUrl: $registrar ? $this->registrarUrl($registrar) : null,
            fetchedAt: now()->toIso8601String(),
        );
    }

    private function availableRecord(DomainName $domain, string $baseUrl): WhoisRecord
    {
        return new WhoisRecord(
            domain: $domain,
            registrationStatus: DomainRegistrationStatus::Available,
            whoisServer: (string) parse_url($baseUrl, PHP_URL_HOST),
            registrar: null,
            owner: null,
            createdAt: null,
            updatedAt: null,
            expiresAt: null,
            nameServers: [],
            states: [],
            dnssec: null,
            raw: 'RDAP: object not found (HTTP 404)',
            source: WhoisRecord::SOURCE_RDAP,
            fetchedAt: now()->toIso8601String(),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $events
     * @return array<string, string>
     */
    private function events(array $events): array
    {
        $map = [];

        foreach ($events as $event) {
            $action = strtolower((string) ($event['eventAction'] ?? ''));
            $date = $event['eventDate'] ?? null;

            if ($action === '' || ! is_string($date) || isset($map[$action])) {
                continue;
            }

            try {
                $map[$action] = Carbon::parse($date)->toIso8601String();
            } catch (Throwable) {
                continue;
            }
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $entities
     * @return array<string, mixed>|null
     */
    private function entityWithRole(array $entities, string $role): ?array
    {
        foreach ($entities as $entity) {
            if (is_array($entity) && in_array($role, $entity['roles'] ?? [], true)) {
                return $entity;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    private function vcardValue(array $entity, string $property): ?string
    {
        foreach ($entity['vcardArray'][1] ?? [] as $entry) {
            if (! is_array($entry) || ($entry[0] ?? null) !== $property) {
                continue;
            }

            $value = $entry[3] ?? null;

            if (is_array($value)) {
                $value = implode(' ', array_filter($value, 'is_string'));
            }

            $value = trim(preg_replace('/^(mailto|tel):/i', '', (string) $value) ?? '');

            return $value === '' ? null : $value;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    private function ianaId(array $entity): ?string
    {
        foreach ($entity['publicIds'] ?? [] as $publicId) {
            if (stripos((string) ($publicId['type'] ?? ''), 'IANA') !== false) {
                return (string) $publicId['identifier'];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    private function registrarUrl(array $entity): ?string
    {
        $url = $this->vcardValue($entity, 'url');

        if ($url === null) {
            foreach ($entity['links'] ?? [] as $link) {
                if (($link['rel'] ?? null) === 'about' && isset($link['href'])) {
                    $url = (string) $link['href'];
                    break;
                }
            }
        }

        return $url !== null && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    private function tldOf(DomainName $domain): string
    {
        $parts = explode('.', $domain->toString());

        return (string) end($parts);
    }
}
