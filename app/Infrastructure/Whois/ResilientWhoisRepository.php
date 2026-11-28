<?php

namespace App\Infrastructure\Whois;

use App\Domain\Whois\Entities\WhoisRecord;
use App\Domain\Whois\Exceptions\NoWhoisServerException;
use App\Domain\Whois\Exceptions\UnsupportedTldException;
use App\Domain\Whois\Exceptions\WhoisLookupException;
use App\Domain\Whois\Repositories\WhoisRepositoryInterface;
use App\Domain\Whois\ValueObjects\DomainName;
use App\Domain\Whois\ValueObjects\DomainRegistrationStatus;

/**
 * Tries port-43 WHOIS first and falls back to RDAP when the TLD has no
 * WHOIS server, the server is unreachable, or its answer is unusable.
 */
class ResilientWhoisRepository implements WhoisRepositoryInterface
{
    public function __construct(
        private readonly WhoisRepositoryInterface $whois,
        private readonly RdapClient $rdap,
    ) {}

    public function lookup(DomainName $domain, bool $fresh = false): WhoisRecord
    {
        try {
            $record = $this->whois->lookup($domain);
        } catch (NoWhoisServerException $exception) {
            if (! $this->rdap->supports($domain)) {
                throw new UnsupportedTldException($domain->toString(), $exception);
            }

            return $this->rdap->lookup($domain);
        } catch (WhoisLookupException $exception) {
            if (! $this->rdap->supports($domain)) {
                throw $exception;
            }

            return $this->rdap->lookup($domain);
        }

        if ($record->registrationStatus === DomainRegistrationStatus::Unknown && $this->rdap->supports($domain)) {
            try {
                return $this->rdap->lookup($domain);
            } catch (WhoisLookupException) {
                return $record;
            }
        }

        return $record;
    }
}
