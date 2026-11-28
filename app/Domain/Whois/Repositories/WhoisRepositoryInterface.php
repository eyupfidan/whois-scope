<?php

namespace App\Domain\Whois\Repositories;

use App\Domain\Whois\Entities\WhoisRecord;
use App\Domain\Whois\ValueObjects\DomainName;

interface WhoisRepositoryInterface
{
    /**
     * @param  bool  $fresh  Skip any cached copy and query the registry again.
     */
    public function lookup(DomainName $domain, bool $fresh = false): WhoisRecord;
}
