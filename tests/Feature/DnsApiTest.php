<?php

namespace Tests\Feature;

use App\Domain\Whois\ValueObjects\DomainName;
use App\Infrastructure\Dns\DnsRecordLookup;
use Tests\TestCase;

class DnsApiTest extends TestCase
{
    public function test_returns_dns_records(): void
    {
        $this->mock(DnsRecordLookup::class, function ($mock): void {
            $mock->shouldReceive('lookup')
                ->withArgs(fn (DomainName $d) => $d->toString() === 'example.com')
                ->andReturn([
                    'domain' => 'example.com',
                    'records' => ['A' => [['ttl' => 60, 'value' => '93.184.215.14']]],
                    'resolved_at' => '2026-01-01T00:00:00+00:00',
                ]);
        });

        $this->getJson('/api/v1/dns/example.com')
            ->assertOk()
            ->assertJsonPath('data.records.A.0.value', '93.184.215.14');
    }

    public function test_rejects_invalid_domain(): void
    {
        $this->getJson('/api/v1/dns/not-a-domain')
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_domain');
    }
}
