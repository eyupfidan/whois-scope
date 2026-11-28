<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Whois\Services\DomainNameParser;
use App\Http\Controllers\Controller;
use App\Infrastructure\Diagnostics\EmailSecurityAnalyzer;
use App\Infrastructure\Diagnostics\HostingLookup;
use App\Infrastructure\Diagnostics\HttpProbe;
use App\Infrastructure\Diagnostics\LookalikeScanner;
use App\Infrastructure\Diagnostics\SslInspector;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Live checks beyond WHOIS: TLS certificate, HTTP response, hosting
 * network, email authentication and look-alike domains.
 */
class DiagnosticsController extends Controller
{
    public function __construct(
        private readonly DomainNameParser $domainNameParser,
    ) {}

    public function ssl(string $domain, SslInspector $inspector): JsonResponse
    {
        return $this->respond('ssl', $domain, fn (string $host): array => $inspector->inspect($host));
    }

    public function http(string $domain, HttpProbe $probe): JsonResponse
    {
        return $this->respond('http', $domain, fn (string $host): array => $probe->probe($host));
    }

    public function hosting(string $domain, HostingLookup $lookup): JsonResponse
    {
        return $this->respond('hosting', $domain, fn (string $host): array => $lookup->lookup($host));
    }

    public function email(string $domain, EmailSecurityAnalyzer $analyzer): JsonResponse
    {
        return $this->respond('email', $domain, fn (string $host): array => $analyzer->analyze($host));
    }

    public function lookalikes(string $domain, LookalikeScanner $scanner): JsonResponse
    {
        return $this->respond(
            'lookalikes',
            $domain,
            fn (string $host): array => $scanner->scan($host),
            (int) config('whois.lookalike_cache_ttl', 3600),
        );
    }

    /**
     * @param  Closure(string): array<string, mixed>  $check
     */
    private function respond(string $kind, string $domain, Closure $check, ?int $ttl = null): JsonResponse
    {
        $host = $this->domainNameParser->parse($domain)->toString();

        $data = Cache::remember(
            "diag:v1:{$kind}:".hash('xxh128', $host),
            $ttl ?? (int) config('whois.diagnostics_cache_ttl', 300),
            fn (): array => $check($host),
        );

        return response()->json(['data' => $data]);
    }
}
