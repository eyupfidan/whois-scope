<?php

namespace App\Infrastructure\Diagnostics;

use App\Domain\Whois\Exceptions\UnsafeTargetException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TransferException;
use Psr\Http\Message\ResponseInterface;

/**
 * Requests http://{domain}/ and follows redirects by hand, so every hop's
 * host is checked by the SSRF guard and the connection is pinned to the
 * address that was checked. Reports the redirect chain, timing, server
 * and the security headers of the final response.
 */
class HttpProbe
{
    private const MAX_HOPS = 6;

    private const SECURITY_HEADERS = [
        'strict-transport-security',
        'content-security-policy',
        'x-frame-options',
        'x-content-type-options',
        'referrer-policy',
        'permissions-policy',
    ];

    public function __construct(
        private readonly PublicTargetResolver $targets,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function probe(string $domain): array
    {
        $url = "http://{$domain}/";
        $hops = [];
        $final = null;
        $error = null;

        for ($i = 0; $i < self::MAX_HOPS; $i++) {
            $parts = parse_url($url);
            $scheme = strtolower($parts['scheme'] ?? '');
            $host = strtolower($parts['host'] ?? '');

            if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
                $error = 'unsupported_redirect';
                break;
            }

            try {
                $ips = array_slice($this->targets->resolve($host), 0, 3);
            } catch (UnsafeTargetException $exception) {
                if ($i === 0) {
                    throw $exception;
                }

                $error = 'unsafe_redirect';
                break;
            }

            $started = microtime(true);
            $response = null;
            $failure = null;
            $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

            // Try each address in turn; a dead or slow address should not fail the whole check.
            foreach ($ips as $ip) {
                try {
                    $response = $this->request($url, $host, $ip, $port);
                    break;
                } catch (TransferException $exception) {
                    $failure = $this->describe($exception);

                    if (! in_array($failure, ['timeout', 'connection_refused'], true)) {
                        break;
                    }
                }
            }

            if ($response === null) {
                $hops[] = ['url' => $url, 'status' => null, 'ms' => $this->elapsed($started), 'error' => $failure];
                $error = $failure ?? 'request_failed';
                break;
            }

            $status = $response->getStatusCode();
            $location = $response->getHeaderLine('Location');
            $hops[] = [
                'url' => $url,
                'status' => $status,
                'ms' => $this->elapsed($started),
                'ip' => $ip,
                'http_version' => $response->getProtocolVersion(),
            ];

            if ($status >= 300 && $status < 400 && $location !== '') {
                $url = $this->absolute($url, $location);

                continue;
            }

            $final = $response;
            break;
        }

        if ($final === null && $error === null) {
            $error = 'too_many_redirects';
        }

        $headers = [];
        if ($final) {
            foreach (self::SECURITY_HEADERS as $name) {
                $headers[$name] = $final->hasHeader($name) ? mb_strimwidth($final->getHeaderLine($name), 0, 300, '…') : null;
            }
        }

        $last = end($hops) ?: null;

        return [
            'domain' => $domain,
            'reachable' => $final !== null,
            'error' => $error,
            'status' => $final?->getStatusCode(),
            'final_url' => $last['url'] ?? null,
            'https' => str_starts_with((string) ($last['url'] ?? ''), 'https://'),
            'redirects_to_https' => $this->upgradesToHttps($hops),
            'total_ms' => array_sum(array_column($hops, 'ms')),
            'server' => $final ? (mb_strimwidth($final->getHeaderLine('Server'), 0, 80) ?: null) : null,
            'powered_by' => $final ? (mb_strimwidth($final->getHeaderLine('X-Powered-By'), 0, 80) ?: null) : null,
            'content_type' => $final ? (mb_strimwidth($final->getHeaderLine('Content-Type'), 0, 80) ?: null) : null,
            'security_headers' => $headers,
            'hops' => $hops,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    private function request(string $url, string $host, string $ip, int $port): ResponseInterface
    {
        $timeout = (float) config('whois.diagnostics_timeout', 6);

        $client = new Client([
            'allow_redirects' => false,
            'http_errors' => false,
            'timeout' => $timeout,
            'connect_timeout' => min(4, $timeout),
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (compatible; WhoisScope/1.0; +https://github.com/eyupfidan/whois-scope)',
                'Accept' => 'text/html,*/*;q=0.8',
            ],
            'curl' => [
                // Pin the connection to the address the guard approved.
                CURLOPT_RESOLVE => ["{$host}:{$port}:".(str_contains($ip, ':') ? "[{$ip}]" : $ip)],
            ],
        ]);

        // Only headers matter: capture the response as soon as they arrive and abort
        // the transfer, so large or endless bodies are never downloaded.
        $captured = null;

        try {
            return $client->get($url, [
                'on_headers' => function (ResponseInterface $response) use (&$captured): void {
                    $captured = $response;

                    throw new \RuntimeException('headers received');
                },
            ]);
        } catch (TransferException $exception) {
            if ($captured instanceof ResponseInterface) {
                return $captured;
            }

            throw $exception;
        }
    }

    private function absolute(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        $parts = parse_url($base);
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '//')) {
            return $parts['scheme'].':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $path = $parts['path'] ?? '/';

        return $origin.substr($path, 0, (int) strrpos($path, '/') + 1).$location;
    }

    /**
     * @param  list<array<string, mixed>>  $hops
     */
    private function upgradesToHttps(array $hops): bool
    {
        return isset($hops[0], $hops[1])
            && str_starts_with($hops[0]['url'], 'http://')
            && str_starts_with($hops[1]['url'], 'https://');
    }

    private function elapsed(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }

    private function describe(TransferException $exception): string
    {
        $context = $exception instanceof RequestException ? $exception->getHandlerContext() : [];
        $errno = (int) ($context['errno'] ?? 0);

        if ($errno === 0 && preg_match('/cURL error (\d+)/', $exception->getMessage(), $matches)) {
            $errno = (int) $matches[1];
        }

        // cURL error numbers: 28 timeout, 7 couldn't connect, 35/51/58/60 TLS failures.
        return match (true) {
            $errno === 28 => 'timeout',
            $errno === 7 => 'connection_refused',
            in_array($errno, [35, 51, 58, 60], true) => 'tls_error',
            default => 'request_failed',
        };
    }
}
