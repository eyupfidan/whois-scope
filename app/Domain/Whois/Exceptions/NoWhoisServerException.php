<?php

namespace App\Domain\Whois\Exceptions;

/**
 * Raised when no port-43 WHOIS server is known for a TLD, even after asking IANA.
 * Callers are expected to fall back to RDAP.
 */
class NoWhoisServerException extends WhoisLookupException {}
