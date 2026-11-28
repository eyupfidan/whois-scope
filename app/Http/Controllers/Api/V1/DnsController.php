<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Whois\Services\DomainNameParser;
use App\Http\Controllers\Controller;
use App\Infrastructure\Dns\DnsRecordLookup;
use Illuminate\Http\JsonResponse;

class DnsController extends Controller
{
    public function __construct(
        private readonly DomainNameParser $domainNameParser,
        private readonly DnsRecordLookup $dnsRecordLookup,
    ) {}

    public function show(string $domain): JsonResponse
    {
        $parsed = $this->domainNameParser->parse($domain);

        return response()->json(['data' => $this->dnsRecordLookup->lookup($parsed)]);
    }
}
