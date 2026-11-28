<?php

namespace Tests\Feature;

use App\Domain\Whois\Entities\WhoisRecord;
use App\Domain\Whois\Exceptions\NoWhoisServerException;
use App\Domain\Whois\Exceptions\UnsupportedTldException;
use App\Domain\Whois\Exceptions\WhoisLookupException;
use App\Domain\Whois\Repositories\WhoisRepositoryInterface;
use App\Domain\Whois\ValueObjects\DomainName;
use App\Domain\Whois\ValueObjects\DomainRegistrationStatus;
use App\Infrastructure\Whois\IanaBootstrap;
use App\Infrastructure\Whois\RdapClient;
use App\Infrastructure\Whois\ResilientWhoisRepository;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class WhoisFallbackTest extends TestCase
{
    public function test_rdap_response_is_mapped_to_a_record(): void
    {
        Http::fake([
            'rdap.example.test/*' => Http::response($this->rdapPayload()),
        ]);

        $record = $this->rdapClient()->lookup(DomainName::fromValidated('example.zz'));

        $this->assertSame(DomainRegistrationStatus::Registered, $record->registrationStatus);
        $this->assertSame(WhoisRecord::SOURCE_RDAP, $record->source);
        $this->assertSame('Example Registrar LLC', $record->registrar);
        $this->assertSame('1234', $record->registrarIanaId);
        $this->assertSame('abuse@registrar.test', $record->abuseEmail);
        $this->assertSame('2030-01-01T00:00:00+00:00', $record->expiresAt);
        $this->assertSame(['ns1.example.zz', 'ns2.example.zz'], $record->nameServers);
        $this->assertSame('signedDelegation', $record->dnssec);
    }

    public function test_rdap_404_means_available(): void
    {
        Http::fake(['rdap.example.test/*' => Http::response(['errorCode' => 404], 404)]);

        $record = $this->rdapClient()->lookup(DomainName::fromValidated('free.zz'));

        $this->assertSame(DomainRegistrationStatus::Available, $record->registrationStatus);
    }

    public function test_falls_back_to_rdap_when_tld_has_no_whois_server(): void
    {
        Http::fake(['rdap.example.test/*' => Http::response($this->rdapPayload())]);

        $whois = Mockery::mock(WhoisRepositoryInterface::class);
        $whois->shouldReceive('lookup')->andThrow(new NoWhoisServerException('example.zz'));

        $record = (new ResilientWhoisRepository($whois, $this->rdapClient()))
            ->lookup(DomainName::fromValidated('example.zz'));

        $this->assertSame(WhoisRecord::SOURCE_RDAP, $record->source);
    }

    public function test_falls_back_to_rdap_when_whois_server_is_down(): void
    {
        Http::fake(['rdap.example.test/*' => Http::response($this->rdapPayload())]);

        $whois = Mockery::mock(WhoisRepositoryInterface::class);
        $whois->shouldReceive('lookup')->andThrow(new WhoisLookupException('example.zz'));

        $record = (new ResilientWhoisRepository($whois, $this->rdapClient()))
            ->lookup(DomainName::fromValidated('example.zz'));

        $this->assertSame('Example Registrar LLC', $record->registrar);
    }

    public function test_tld_without_whois_or_rdap_is_reported_as_unsupported(): void
    {
        $whois = Mockery::mock(WhoisRepositoryInterface::class);
        $whois->shouldReceive('lookup')->andThrow(new NoWhoisServerException('example.zz'));

        $bootstrap = Mockery::mock(IanaBootstrap::class);
        $bootstrap->shouldReceive('rdapBaseUrlsFor')->andReturn([]);

        $this->expectException(UnsupportedTldException::class);

        (new ResilientWhoisRepository($whois, new RdapClient($bootstrap)))
            ->lookup(DomainName::fromValidated('example.zz'));
    }

    public function test_unsupported_tld_returns_422_from_api(): void
    {
        $this->mock(WhoisRepositoryInterface::class, function ($mock): void {
            $mock->shouldReceive('lookup')->andThrow(new UnsupportedTldException('nic.zz'));
        });

        $this->getJson('/api/v1/whois/nic.zz')
            ->assertStatus(422)
            ->assertJsonPath('code', 'unsupported_tld');
    }

    private function rdapClient(): RdapClient
    {
        $bootstrap = Mockery::mock(IanaBootstrap::class);
        $bootstrap->shouldReceive('rdapBaseUrlsFor')->with('zz')->andReturn(['https://rdap.example.test/']);

        return new RdapClient($bootstrap);
    }

    /**
     * @return array<string, mixed>
     */
    private function rdapPayload(): array
    {
        return [
            'objectClassName' => 'domain',
            'ldhName' => 'EXAMPLE.ZZ',
            'status' => ['client transfer prohibited'],
            'events' => [
                ['eventAction' => 'registration', 'eventDate' => '2020-01-01T00:00:00Z'],
                ['eventAction' => 'expiration', 'eventDate' => '2030-01-01T00:00:00Z'],
            ],
            'secureDNS' => ['delegationSigned' => true],
            'nameservers' => [
                ['objectClassName' => 'nameserver', 'ldhName' => 'NS1.EXAMPLE.ZZ'],
                ['objectClassName' => 'nameserver', 'ldhName' => 'ns2.example.zz'],
            ],
            'entities' => [[
                'objectClassName' => 'entity',
                'roles' => ['registrar'],
                'publicIds' => [['type' => 'IANA Registrar ID', 'identifier' => '1234']],
                'vcardArray' => ['vcard', [['version', [], 'text', '4.0'], ['fn', [], 'text', 'Example Registrar LLC']]],
                'entities' => [[
                    'roles' => ['abuse'],
                    'vcardArray' => ['vcard', [['email', [], 'text', 'abuse@registrar.test'], ['tel', ['type' => 'voice'], 'uri', 'tel:+1.5555550100']]],
                ]],
            ]],
        ];
    }
}
