<?php

namespace App\Infrastructure\Whois;

use App\Domain\Whois\Entities\WhoisRecord;
use App\Domain\Whois\Exceptions\NoWhoisServerException;
use App\Domain\Whois\Exceptions\WhoisLookupException;
use App\Domain\Whois\Exceptions\WhoisParseException;
use App\Domain\Whois\Repositories\WhoisRepositoryInterface;
use App\Domain\Whois\Services\RawWhoisDetailsExtractor;
use App\Domain\Whois\Services\RegistrationStatusDetector;
use App\Domain\Whois\ValueObjects\DomainName;
use Carbon\Carbon;
use Iodev\Whois\Exceptions\ConnectionException;
use Iodev\Whois\Exceptions\ServerMismatchException;
use Iodev\Whois\Exceptions\WhoisException;
use Iodev\Whois\Factory;
use Iodev\Whois\Modules\Tld\TldInfo;
use Iodev\Whois\Modules\Tld\TldServer;
use Iodev\Whois\Whois;

class PhpWhoisRepository implements WhoisRepositoryInterface
{
    private Whois $whois;

    /** @var array<string, true> */
    private array $discoveredZones = [];

    public function __construct(
        private readonly RegistrationStatusDetector $registrationStatusDetector,
        private readonly RawWhoisDetailsExtractor $detailsExtractor,
        private readonly IanaBootstrap $ianaBootstrap,
        FastSocketLoader $loader,
    ) {
        $this->whois = self::withoutDeprecations(function () use ($loader): Whois {
            $whois = Factory::get()->createWhois($loader);
            $this->registerCustomServersOn($whois);

            return $whois;
        });
    }

    public function lookup(DomainName $domain, bool $fresh = false): WhoisRecord
    {
        $domainValue = $domain->toString();

        try {
            return $this->withoutVendorDeprecations(function () use ($domain, $domainValue): WhoisRecord {
                $tldModule = $this->whois->getTldModule();
                [$response, $info] = $tldModule->loadDomainData(
                    $domainValue,
                    $this->serversFor($domain),
                );

                $raw = $response?->text ?? '';

                return $this->mapRecord($domain, $raw, $info);
            });
        } catch (WhoisLookupException $exception) {
            throw $exception;
        } catch (ConnectionException|ServerMismatchException|WhoisException $exception) {
            throw new WhoisLookupException($domainValue, $exception);
        } catch (\Throwable $exception) {
            throw new WhoisParseException($domainValue, $exception);
        }
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function withoutVendorDeprecations(callable $callback): mixed
    {
        return self::withoutDeprecations($callback);
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private static function withoutDeprecations(callable $callback): mixed
    {
        $previousReporting = error_reporting();

        error_reporting($previousReporting & ~E_DEPRECATED);

        try {
            return $callback();
        } finally {
            error_reporting($previousReporting);
        }
    }

    /**
     * Servers from the bundled list, or — for TLDs it does not know — the
     * server IANA's root zone database refers to.
     *
     * @return list<TldServer>
     *
     * @throws NoWhoisServerException
     */
    private function serversFor(DomainName $domain): array
    {
        $tldModule = $this->whois->getTldModule();
        $servers = $tldModule->matchServers($domain->toString(), true);

        if ($servers !== []) {
            return $servers;
        }

        $parts = explode('.', $domain->toString());
        $tld = (string) end($parts);

        if (! isset($this->discoveredZones[$tld])) {
            $host = $this->ianaBootstrap->whoisServerFor($tld);

            if ($host === null) {
                throw new NoWhoisServerException($domain->toString());
            }

            $tldModule->addServers([TldServer::fromData(['zone' => '.'.$tld, 'host' => $host])]);
            $this->discoveredZones[$tld] = true;
        }

        $servers = $tldModule->matchServers($domain->toString(), true);

        if ($servers === []) {
            throw new NoWhoisServerException($domain->toString());
        }

        return $servers;
    }

    private function registerCustomServersOn(Whois $whois): void
    {
        $servers = config('whois.custom_servers', []);

        if ($servers === []) {
            return;
        }

        $whois->getTldModule()->addServers(
            TldServer::fromDataList($servers)
        );
    }

    private function mapRecord(DomainName $domain, string $raw, ?TldInfo $info): WhoisRecord
    {
        if ($info === null) {
            return $this->buildRecord(
                domain: $domain,
                raw: $raw,
                whoisServer: '',
                registrar: null,
                owner: null,
                createdAt: null,
                updatedAt: null,
                expiresAt: null,
                nameServers: [],
                states: [],
                dnssec: null,
            );
        }

        $registrar = $info->registrar ?: null;
        $owner = $info->owner ?: null;
        $createdAt = $this->formatTimestamp($info->creationDate);
        $updatedAt = $this->formatTimestamp($info->updatedDate);
        $expiresAt = $this->formatTimestamp($info->expirationDate);
        $nameServers = array_values($info->nameServers);
        $states = array_values($info->states);
        $dnssec = $info->dnssec ?: null;

        return $this->buildRecord(
            domain: DomainName::fromValidated($info->domainName ?: $domain->toString()),
            raw: $raw,
            whoisServer: $info->whoisServer,
            registrar: $registrar,
            owner: $owner,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
            expiresAt: $expiresAt,
            nameServers: $nameServers,
            states: $states,
            dnssec: $dnssec,
        );
    }

    /**
     * @param  list<string>  $nameServers
     * @param  list<string>  $states
     */
    private function buildRecord(
        DomainName $domain,
        string $raw,
        string $whoisServer,
        ?string $registrar,
        ?string $owner,
        ?string $createdAt,
        ?string $updatedAt,
        ?string $expiresAt,
        array $nameServers,
        array $states,
        ?string $dnssec,
    ): WhoisRecord {
        $registrationStatus = $this->registrationStatusDetector->detect(
            raw: $raw,
            registrar: $registrar,
            createdAt: $createdAt,
            expiresAt: $expiresAt,
            nameServers: $nameServers,
            states: $states,
        );

        $details = $this->detailsExtractor->extract($raw);

        return new WhoisRecord(
            domain: $domain,
            registrationStatus: $registrationStatus,
            whoisServer: $whoisServer,
            registrar: $registrar,
            owner: $owner,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
            expiresAt: $expiresAt,
            nameServers: $nameServers,
            states: $states,
            dnssec: $dnssec,
            raw: $raw,
            source: WhoisRecord::SOURCE_WHOIS,
            registrarIanaId: $details['registrar_iana_id'],
            abuseEmail: $details['abuse_email'],
            abusePhone: $details['abuse_phone'],
            registrarUrl: $details['registrar_url'],
            fetchedAt: Carbon::now()->toIso8601String(),
        );
    }

    private function formatTimestamp(mixed $timestamp): ?string
    {
        if ($timestamp === null || $timestamp === '' || $timestamp === 0 || $timestamp === '0') {
            return null;
        }

        if (is_numeric($timestamp)) {
            $value = (int) $timestamp;

            if ($value <= 0) {
                return null;
            }

            return Carbon::createFromTimestamp($value)->toIso8601String();
        }

        if (is_string($timestamp)) {
            try {
                return Carbon::parse($timestamp)->toIso8601String();
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }
}
