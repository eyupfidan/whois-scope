<?php

namespace App\Domain\Whois\Entities;

use App\Domain\Whois\ValueObjects\DomainName;
use App\Domain\Whois\ValueObjects\DomainRegistrationStatus;

final readonly class WhoisRecord
{
    public const SOURCE_WHOIS = 'whois';

    public const SOURCE_RDAP = 'rdap';

    /**
     * @param  list<string>  $nameServers
     * @param  list<string>  $states
     */
    public function __construct(
        public DomainName $domain,
        public DomainRegistrationStatus $registrationStatus,
        public string $whoisServer,
        public ?string $registrar,
        public ?string $owner,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $expiresAt,
        public array $nameServers,
        public array $states,
        public ?string $dnssec,
        public string $raw,
        public string $source = self::SOURCE_WHOIS,
        public ?string $registrarIanaId = null,
        public ?string $abuseEmail = null,
        public ?string $abusePhone = null,
        public ?string $registrarUrl = null,
        public ?string $fetchedAt = null,
    ) {}

    public function isRegistered(): bool
    {
        return $this->registrationStatus === DomainRegistrationStatus::Registered;
    }

    public function isAvailable(): bool
    {
        return $this->registrationStatus === DomainRegistrationStatus::Available;
    }

    public function withRegistrationStatus(DomainRegistrationStatus $registrationStatus): self
    {
        return self::fromCacheArray([
            ...$this->toCacheArray(),
            'registration_status' => $registrationStatus->value,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSummary(): array
    {
        return [
            'domain' => $this->domain->toString(),
            'registration_status' => $this->registrationStatus->value,
            'registrar' => $this->registrar,
            'created_at' => $this->createdAt,
            'expires_at' => $this->expiresAt,
            'states' => $this->states,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toFull(): array
    {
        return [
            'domain' => $this->domain->toString(),
            'registration_status' => $this->registrationStatus->value,
            'source' => $this->source,
            'whois_server' => $this->whoisServer,
            'registrar' => $this->registrar,
            'registrar_iana_id' => $this->registrarIanaId,
            'registrar_url' => $this->registrarUrl,
            'abuse_email' => $this->abuseEmail,
            'abuse_phone' => $this->abusePhone,
            'owner' => $this->owner,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'expires_at' => $this->expiresAt,
            'name_servers' => $this->nameServers,
            'states' => $this->states,
            'dnssec' => $this->dnssec,
            'fetched_at' => $this->fetchedAt,
            'raw' => $this->raw,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toCacheArray(): array
    {
        return $this->toFull();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromCacheArray(array $data): self
    {
        return new self(
            domain: DomainName::fromValidated((string) $data['domain']),
            registrationStatus: DomainRegistrationStatus::from(
                (string) ($data['registration_status'] ?? DomainRegistrationStatus::Unknown->value),
            ),
            whoisServer: (string) ($data['whois_server'] ?? ''),
            registrar: $data['registrar'] ?? null,
            owner: $data['owner'] ?? null,
            createdAt: $data['created_at'] ?? null,
            updatedAt: $data['updated_at'] ?? null,
            expiresAt: $data['expires_at'] ?? null,
            nameServers: array_values($data['name_servers'] ?? []),
            states: array_values($data['states'] ?? []),
            dnssec: $data['dnssec'] ?? null,
            raw: (string) ($data['raw'] ?? ''),
            source: (string) ($data['source'] ?? self::SOURCE_WHOIS),
            registrarIanaId: $data['registrar_iana_id'] ?? null,
            abuseEmail: $data['abuse_email'] ?? null,
            abusePhone: $data['abuse_phone'] ?? null,
            registrarUrl: $data['registrar_url'] ?? null,
            fetchedAt: $data['fetched_at'] ?? null,
        );
    }
}
