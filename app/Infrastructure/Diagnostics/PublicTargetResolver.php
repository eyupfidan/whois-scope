<?php

namespace App\Infrastructure\Diagnostics;

use App\Domain\Whois\Exceptions\UnsafeTargetException;
use App\Infrastructure\Dns\UdpDnsResolver;

/**
 * Resolves a host for an outbound connection and refuses anything that is
 * not a public address. Callers must connect to the returned IP (not the
 * name again) so a second DNS answer cannot redirect them (DNS rebinding).
 */
class PublicTargetResolver
{
    public function __construct(
        private readonly UdpDnsResolver $resolver,
    ) {}

    /**
     * @return list<string> public IP addresses, IPv4 first
     *
     * @throws UnsafeTargetException when the host has no address, or any address is not public
     */
    public function resolve(string $host): array
    {
        $host = strtolower(rtrim($host, '.'));

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $answers = $this->resolver->lookupMany([
                'a' => [$host, 'A'],
                'aaaa' => [$host, 'AAAA'],
            ]);

            $ips = array_values(array_unique(array_merge(
                array_column($answers['a']['records'] ?? [], 'value'),
                array_column($answers['aaaa']['records'] ?? [], 'value'),
            )));
        }

        if ($ips === []) {
            throw new UnsafeTargetException($host);
        }

        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                throw new UnsafeTargetException($host);
            }
        }

        return $ips;
    }

    public static function isPublic(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        // Ranges PHP's filter does not cover: CGNAT, "this network", benchmarking, IPv6 NAT64/6to4 to private space.
        foreach (['100.64.0.0/10', '0.0.0.0/8', '198.18.0.0/15', '192.0.0.0/24', '64:ff9b::/96', '2002::/16'] as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private static function inCidr(string $ip, string $cidr): bool
    {
        [$network, $bits] = explode('/', $cidr);
        $ipBin = @inet_pton($ip);
        $netBin = @inet_pton($network);

        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if (substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
            return false;
        }

        if ($remainder === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($ipBin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask);
    }
}
