<?php

namespace Tests\Unit;

use App\Infrastructure\Diagnostics\EmailSecurityAnalyzer;
use App\Infrastructure\Dns\UdpDnsResolver;
use Mockery;
use Tests\TestCase;

class EmailSecurityAnalyzerTest extends TestCase
{
    public function test_grades_a_well_configured_domain(): void
    {
        $result = $this->analyze([
            'mx' => [['value' => 'mx.example.com', 'priority' => 10]],
            'txt' => [['value' => 'v=spf1 include:_spf.example.net -all']],
            'dmarc' => [['value' => 'v=DMARC1; p=reject; rua=mailto:d@example.com']],
            'dkim:google' => [['value' => 'v=DKIM1; k=rsa; p=MIIBIjANBg']],
        ]);

        $this->assertTrue($result['accepts_mail']);
        $this->assertSame('strict', $result['spf']['status']);
        $this->assertSame('enforced', $result['dmarc']['status']);
        $this->assertSame(['google'], $result['dkim']['selectors_found']);
        $this->assertSame('A', $result['grade']);
    }

    public function test_flags_dangerous_and_missing_records(): void
    {
        $result = $this->analyze([
            'mx' => [['value' => 'mx.example.com', 'priority' => 10]],
            'txt' => [['value' => 'v=spf1 +all']],
        ]);

        $this->assertSame('pass_all', $result['spf']['status']);
        $this->assertSame('missing', $result['dmarc']['status']);
        $this->assertSame('F', $result['grade']);
    }

    public function test_ignores_dkim_hits_from_a_wildcard_record(): void
    {
        $key = [['value' => 'v=DKIM1; p=MIIBIjANBg']];
        $result = $this->analyze(['dkim:google' => $key, 'dkim:__probe' => $key]);

        $this->assertSame([], $result['dkim']['selectors_found']);
    }

    public function test_recognises_a_domain_that_sends_no_mail(): void
    {
        $result = $this->analyze([
            'mx' => [['value' => '', 'priority' => 0]],
            'txt' => [['value' => 'v=spf1 -all']],
            'dmarc' => [['value' => 'v=DMARC1;p=reject;sp=reject']],
        ]);

        $this->assertTrue($result['null_mx']);
        $this->assertFalse($result['accepts_mail']);
        $this->assertSame('A', $result['grade']);
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $records
     * @return array<string, mixed>
     */
    private function analyze(array $records): array
    {
        $dns = Mockery::mock(UdpDnsResolver::class);
        $dns->shouldReceive('lookupMany')->andReturnUsing(function (array $queries) use ($records): array {
            $out = [];
            foreach (array_keys($queries) as $key) {
                $out[$key] = ['rcode' => 0, 'records' => $records[$key] ?? []];
            }

            return $out;
        });

        return (new EmailSecurityAnalyzer($dns))->analyze('example.com');
    }
}
