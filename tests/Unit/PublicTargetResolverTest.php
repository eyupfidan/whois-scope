<?php

namespace Tests\Unit;

use App\Domain\Whois\Exceptions\UnsafeTargetException;
use App\Infrastructure\Diagnostics\PublicTargetResolver;
use App\Infrastructure\Dns\UdpDnsResolver;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PublicTargetResolverTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function addresses(): array
    {
        return [
            'loopback' => ['127.0.0.1', false],
            'private 10/8' => ['10.1.2.3', false],
            'private 192.168' => ['192.168.1.1', false],
            'cloud metadata' => ['169.254.169.254', false],
            'cgnat' => ['100.64.0.1', false],
            'this network' => ['0.0.0.0', false],
            'ipv6 loopback' => ['::1', false],
            'ipv6 ula' => ['fd00::1', false],
            'ipv6 link local' => ['fe80::1', false],
            'ipv4-mapped loopback' => ['::ffff:127.0.0.1', false],
            'nat64 to private' => ['64:ff9b::a00:1', false],
            'public v4' => ['8.8.8.8', true],
            'public v6' => ['2606:4700::1111', true],
        ];
    }

    #[DataProvider('addresses')]
    public function test_classifies_addresses(string $ip, bool $public): void
    {
        $this->assertSame($public, PublicTargetResolver::isPublic($ip));
    }

    public function test_refuses_host_with_any_private_address(): void
    {
        $dns = Mockery::mock(UdpDnsResolver::class);
        $dns->shouldReceive('lookupMany')->andReturn([
            'a' => ['rcode' => 0, 'records' => [['value' => '93.184.215.14'], ['value' => '10.0.0.5']]],
            'aaaa' => ['rcode' => 0, 'records' => []],
        ]);

        $this->expectException(UnsafeTargetException::class);

        (new PublicTargetResolver($dns))->resolve('rebind.example');
    }

    public function test_refuses_host_without_addresses(): void
    {
        $dns = Mockery::mock(UdpDnsResolver::class);
        $dns->shouldReceive('lookupMany')->andReturn(['a' => null, 'aaaa' => null]);

        $this->expectException(UnsafeTargetException::class);

        (new PublicTargetResolver($dns))->resolve('nothing.example');
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }
}
