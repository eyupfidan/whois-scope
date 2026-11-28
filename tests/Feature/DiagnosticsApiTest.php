<?php

namespace Tests\Feature;

use App\Infrastructure\Diagnostics\HostingLookup;
use App\Infrastructure\Diagnostics\PublicTargetResolver;
use App\Infrastructure\Dns\UdpDnsResolver;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DiagnosticsApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_ssl_and_http_refuse_private_targets(): void
    {
        $this->mock(UdpDnsResolver::class, function ($mock): void {
            $mock->shouldReceive('lookupMany')->andReturn([
                'a' => ['rcode' => 0, 'records' => [['value' => '169.254.169.254']]],
                'aaaa' => ['rcode' => 0, 'records' => []],
            ]);
        });
        $this->app->forgetInstance(PublicTargetResolver::class);

        foreach (['ssl', 'http'] as $check) {
            $this->getJson("/api/v1/{$check}/internal.example.com")
                ->assertStatus(422)
                ->assertJsonPath('code', 'unsafe_target');
        }
    }

    public function test_rejects_invalid_domains(): void
    {
        foreach (['ssl', 'http', 'hosting', 'email', 'lookalikes'] as $check) {
            $this->getJson("/api/v1/{$check}/not-a-domain")
                ->assertStatus(422)
                ->assertJsonPath('code', 'invalid_domain');
        }
    }

    public function test_hosting_reports_asn_and_reverse_dns(): void
    {
        $this->mock(UdpDnsResolver::class, function ($mock): void {
            $mock->shouldReceive('lookupMany')->andReturnUsing(fn (array $queries): array => array_map(
                fn (array $query): array => ['rcode' => 0, 'records' => match ($query[0]) {
                    'example.com' => $query[1] === 'A' ? [['value' => '93.184.215.14']] : [],
                    '14.215.184.93.in-addr.arpa' => [['value' => 'edge.example.net']],
                    '14.215.184.93.origin.asn.cymru.com' => [
                        ['value' => '15133 | 93.184.0.0/16 | EU | ripencc | 2008-06-02'],
                        ['value' => '15133 | 93.184.215.0/24 | US | ripencc | 2008-06-02'],
                    ],
                    'AS15133.asn.cymru.com' => [['value' => '15133 | US | arin | 2000-03-01 | EDGECAST, US']],
                    default => [],
                }],
                $queries,
            ));
        });
        $this->app->forgetInstance(HostingLookup::class);

        $this->getJson('/api/v1/hosting/example.com')
            ->assertOk()
            ->assertJsonPath('data.addresses.0.ptr', 'edge.example.net')
            ->assertJsonPath('data.addresses.0.asn', 15133)
            ->assertJsonPath('data.addresses.0.prefix', '93.184.215.0/24')
            ->assertJsonPath('data.addresses.0.country', 'US')
            ->assertJsonPath('data.addresses.0.network', 'EDGECAST, US');
    }

    public function test_lookalikes_sorts_registered_first(): void
    {
        $this->mock(UdpDnsResolver::class, function ($mock): void {
            $mock->shouldReceive('lookupMany')->andReturnUsing(fn (array $queries): array => array_map(
                fn (array $query): array => in_array($query[0], ['gthub.com', 'github.net'], true)
                    ? ['rcode' => 0, 'records' => $query[1] === 'MX' && $query[0] === 'gthub.com' ? [['value' => 'mx.gthub.com', 'priority' => 1]] : []]
                    : ['rcode' => UdpDnsResolver::RCODE_NXDOMAIN, 'records' => []],
                $queries,
            ));
        });

        $response = $this->getJson('/api/v1/lookalikes/github.com')->assertOk();

        $this->assertSame(2, $response->json('data.registered'));
        $this->assertSame('gthub.com', $response->json('data.results.0.domain'));
        $this->assertTrue($response->json('data.results.0.mail'));
        $this->assertSame('available', $response->json('data.results.2.status'));
    }
}
