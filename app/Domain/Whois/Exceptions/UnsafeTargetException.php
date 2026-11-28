<?php

namespace App\Domain\Whois\Exceptions;

use Exception;

class UnsafeTargetException extends Exception implements UserFacingException
{
    public function __construct(private readonly string $host)
    {
        parent::__construct("Refusing to connect to {$host}: it resolves to a private or reserved address.", 422);
    }

    public function errorCode(): string
    {
        return 'unsafe_target';
    }

    public function userMessage(): string
    {
        return 'This domain points to a private or reserved address, so it cannot be checked.';
    }
}
