<?php

namespace App\Providers;

use App\Domain\Whois\Repositories\WhoisRepositoryInterface;
use App\Domain\Whois\Services\RegistrationStatusDetector;
use App\Infrastructure\Dns\UdpDnsResolver;
use App\Infrastructure\Whois\CachedWhoisRepository;
use App\Infrastructure\Whois\FastSocketLoader;
use App\Infrastructure\Whois\PhpWhoisRepository;
use App\Infrastructure\Whois\RdapClient;
use App\Infrastructure\Whois\ResilientWhoisRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class WhoisServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FastSocketLoader::class, fn () => new FastSocketLoader(
            connectTimeout: (int) config('whois.connect_timeout', 3),
            readTimeout: (int) config('whois.timeout', 8),
        ));

        $this->app->singleton(UdpDnsResolver::class, fn () => new UdpDnsResolver(
            server: (string) (config('whois.dns_resolver') ?: UdpDnsResolver::systemServer()),
            timeout: (float) config('whois.dns_timeout', 2),
        ));

        $this->app->singleton(PhpWhoisRepository::class);

        $this->app->singleton(CachedWhoisRepository::class, function ($app) {
            return new CachedWhoisRepository(
                new ResilientWhoisRepository(
                    $app->make(PhpWhoisRepository::class),
                    $app->make(RdapClient::class),
                ),
                $app->make(RegistrationStatusDetector::class),
            );
        });

        $this->app->singleton(WhoisRepositoryInterface::class, fn ($app) => $app->make(CachedWhoisRepository::class));
    }

    public function boot(): void
    {
        RateLimiter::for('whois', function (Request $request) {
            return Limit::perMinute((int) config('whois.rate_limit', 60))
                ->by($request->ip());
        });

        RateLimiter::for('dns', function (Request $request) {
            return Limit::perMinute((int) config('whois.dns_rate_limit', 60))
                ->by($request->ip());
        });

        RateLimiter::for('diagnostics', function (Request $request) {
            return Limit::perMinute((int) config('whois.diagnostics_rate_limit', 24))
                ->by($request->ip());
        });

        RateLimiter::for('lookalikes', function (Request $request) {
            return Limit::perMinute((int) config('whois.lookalike_rate_limit', 3))
                ->by($request->ip());
        });

        RateLimiter::for('whois-bulk', function (Request $request) {
            return Limit::perMinute((int) config('whois.bulk_rate_limit', 10))
                ->by($request->ip());
        });
    }
}
