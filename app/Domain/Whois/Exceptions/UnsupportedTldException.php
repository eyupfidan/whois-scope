<?php

namespace App\Domain\Whois\Exceptions;

use Exception;
use Throwable;

class UnsupportedTldException extends Exception implements UserFacingException
{
    public function __construct(private readonly string $domain, ?Throwable $previous = null)
    {
        parent::__construct("No WHOIS or RDAP service is published for: {$domain}", 422, $previous);
    }

    public function errorCode(): string
    {
        return 'unsupported_tld';
    }

    public function userMessage(): string
    {
        return 'The registry for this extension does not publish a public WHOIS or RDAP service.';
    }
}
