<?php

namespace Tests\Unit;

use App\Infrastructure\Dns\UdpDnsResolver;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class UdpDnsResolverTest extends TestCase
{
    public function test_parses_compressed_mx_and_txt_answers(): void
    {
        $id = 0x1234;
        $question = "\x07example\x03com\x00".pack('nn', 15, 1);
        $mx = "\xC0\x0C".pack('nnNn', 15, 1, 300, 9).pack('n', 10)."\x04mail\xC0\x0C";
        $packet = pack('nnnnnn', $id, 0x8180, 1, 1, 0, 0).$question.$mx;

        $parse = new ReflectionMethod(UdpDnsResolver::class, 'parse');
        $records = $parse->invoke(new UdpDnsResolver('127.0.0.1'), $packet, $id, 15);

        $this->assertSame(0, $records['rcode']);
        $this->assertSame([['ttl' => 300, 'value' => 'mail.example.com', 'priority' => 10]], $records['records']);

        $txt = "\xC0\x0C".pack('nnNn', 16, 1, 60, 12)."\x05hello\x05world";
        $packet = pack('nnnnnn', $id, 0x8180, 1, 1, 0, 0)."\x07example\x03com\x00".pack('nn', 16, 1).$txt;

        $this->assertSame('helloworld', $parse->invoke(new UdpDnsResolver('127.0.0.1'), $packet, $id, 16)['records'][0]['value']);
    }

    public function test_reports_nxdomain_rcode(): void
    {
        $id = 0x0BAD;
        $packet = pack('nnnnnn', $id, 0x8183, 1, 0, 0, 0)."\x04nope\x03zzz\x00".pack('nn', 2, 1);

        $parse = new ReflectionMethod(UdpDnsResolver::class, 'parse');
        $result = $parse->invoke(new UdpDnsResolver('127.0.0.1'), $packet, $id, 2);

        $this->assertSame(UdpDnsResolver::RCODE_NXDOMAIN, $result['rcode']);
        $this->assertSame([], $result['records']);
    }
}
