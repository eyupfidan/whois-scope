<?php

namespace App\Infrastructure\Diagnostics;

use Carbon\Carbon;

/**
 * Opens a TLS connection to port 443 and reports the certificate the
 * server presents: who issued it, validity window, covered names, and
 * whether it is trusted for this hostname.
 */
class SslInspector
{
    public function __construct(
        private readonly PublicTargetResolver $targets,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function inspect(string $host): array
    {
        $ip = $this->targets->resolve($host)[0];
        $timeout = (float) config('whois.diagnostics_timeout', 6);

        // First try with full verification; if that fails, connect again without it
        // so we can still show what the server presents, and report why it is untrusted.
        [$socket, $verifyError] = $this->connect($ip, $host, true, $timeout);
        $trusted = $socket !== null;

        if ($socket === null) {
            [$socket, $error] = $this->connect($ip, $host, false, $timeout);

            if ($socket === null) {
                return [
                    'host' => $host,
                    'ip' => $ip,
                    'reachable' => false,
                    'error' => $error ?? $verifyError,
                    'checked_at' => now()->toIso8601String(),
                ];
            }
        }

        $params = stream_context_get_params($socket);
        $meta = stream_get_meta_data($socket);
        fclose($socket);

        $chain = $params['options']['ssl']['peer_certificate_chain'] ?? [];
        $leaf = $params['options']['ssl']['peer_certificate'] ?? ($chain[0] ?? null);
        $parsed = $leaf ? openssl_x509_parse($leaf) : false;

        if (! is_array($parsed)) {
            return [
                'host' => $host,
                'ip' => $ip,
                'reachable' => true,
                'error' => 'The server did not present a readable certificate.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        $validTo = Carbon::createFromTimestamp((int) $parsed['validTo_time_t']);
        $validFrom = Carbon::createFromTimestamp((int) $parsed['validFrom_time_t']);
        $names = $this->subjectAltNames($parsed);
        $publicKey = openssl_pkey_get_public($leaf);
        $key = $publicKey ? (openssl_pkey_get_details($publicKey) ?: []) : [];

        $problems = [];
        if ($validTo->isPast()) {
            $problems[] = 'expired';
        }
        if ($validFrom->isFuture()) {
            $problems[] = 'not_yet_valid';
        }
        if (! $this->coversHost($names ?: array_filter([$parsed['subject']['CN'] ?? null]), $host)) {
            $problems[] = 'name_mismatch';
        }
        if (! $trusted && $problems === []) {
            $problems[] = ($parsed['subject'] ?? null) == ($parsed['issuer'] ?? null) ? 'self_signed' : 'untrusted_chain';
        }

        return [
            'host' => $host,
            'ip' => $ip,
            'reachable' => true,
            'trusted' => $trusted,
            'problems' => $problems,
            'error' => null,
            'subject' => $parsed['subject']['CN'] ?? null,
            'issuer' => $parsed['issuer']['O'] ?? ($parsed['issuer']['CN'] ?? null),
            'issuer_cn' => $parsed['issuer']['CN'] ?? null,
            'valid_from' => $validFrom->toIso8601String(),
            'valid_to' => $validTo->toIso8601String(),
            'days_left' => (int) floor(now()->diffInDays($validTo, false)),
            'names' => $names,
            'serial' => $parsed['serialNumberHex'] ?? null,
            'signature' => $parsed['signatureTypeSN'] ?? null,
            'key' => $this->describeKey($key),
            'protocol' => $meta['crypto']['protocol'] ?? null,
            'cipher' => $meta['crypto']['cipher_name'] ?? null,
            'chain' => array_values(array_filter(array_map(function ($cert): ?array {
                $info = openssl_x509_parse($cert);

                return is_array($info) ? [
                    'subject' => $info['subject']['CN'] ?? ($info['subject']['O'] ?? null),
                    'issuer' => $info['issuer']['CN'] ?? ($info['issuer']['O'] ?? null),
                    'valid_to' => Carbon::createFromTimestamp((int) $info['validTo_time_t'])->toIso8601String(),
                ] : null;
            }, $chain))),
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{0: resource|null, 1: string|null}
     */
    private function connect(string $ip, string $host, bool $verify, float $timeout): array
    {
        $context = stream_context_create(['ssl' => [
            'peer_name' => $host,
            'SNI_enabled' => true,
            'verify_peer' => $verify,
            'verify_peer_name' => $verify,
            'allow_self_signed' => ! $verify,
            'capture_peer_cert' => true,
            'capture_peer_cert_chain' => true,
        ]]);

        $address = str_contains($ip, ':') ? "[{$ip}]" : $ip;
        $errno = 0;
        $errstr = '';
        $previous = set_error_handler(static fn (): bool => true);

        try {
            $socket = stream_socket_client("ssl://{$address}:443", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        } finally {
            set_error_handler($previous);
        }

        if ($socket === false) {
            $message = trim((string) $errstr) !== '' ? $errstr : 'TLS handshake failed';

            return [null, $this->cleanError($message)];
        }

        return [$socket, null];
    }

    /**
     * @param  array<int, string>  $names
     */
    private function coversHost(array $names, string $host): bool
    {
        foreach ($names as $name) {
            $name = strtolower($name);

            if ($name === $host) {
                return true;
            }

            // Wildcards cover exactly one label: *.example.com matches www.example.com, not example.com.
            if (str_starts_with($name, '*.') && substr_count($host, '.') === substr_count($name, '.')
                && str_ends_with($host, substr($name, 1))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return list<string>
     */
    private function subjectAltNames(array $parsed): array
    {
        $raw = (string) ($parsed['extensions']['subjectAltName'] ?? '');

        return array_values(array_filter(array_map(
            fn (string $entry): ?string => str_starts_with($entry, 'DNS:') ? substr($entry, 4) : null,
            array_map('trim', explode(',', $raw)),
        )));
    }

    /**
     * @param  array<string, mixed>  $key
     */
    private function describeKey(array $key): ?string
    {
        if (! isset($key['bits'])) {
            return null;
        }

        $type = match ($key['type'] ?? null) {
            OPENSSL_KEYTYPE_RSA => 'RSA',
            OPENSSL_KEYTYPE_EC => 'EC',
            default => 'Key',
        };

        return "{$type} {$key['bits']}";
    }

    private function cleanError(string $message): string
    {
        $message = preg_replace('/^stream_socket_client\(\):\s*/', '', $message) ?? $message;

        return mb_strimwidth($message, 0, 200, '…');
    }
}
