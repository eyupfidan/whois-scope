<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiIndexTest extends TestCase
{
    public function test_base_url_lists_endpoints_and_limits(): void
    {
        config(['whois.rate_limit' => 20, 'whois.bulk_limit' => 25]);

        $this->getJson('/api/v1')
            ->assertOk()
            ->assertJsonPath('version', 'v1')
            ->assertJsonPath('bulk_limit', 25)
            ->assertJsonPath('endpoints.0.path', '/whois/{domain}')
            ->assertJsonPath('endpoints.0.rate_limit', 20);
    }

    public function test_unknown_api_routes_return_clean_json_even_in_debug(): void
    {
        config(['app.debug' => true]);

        $this->getJson('/api/v1/does-not-exist/x')
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'Not found. See /api/v1 for the list of endpoints.',
                'code' => 'not_found',
            ]);
    }

    public function test_wrong_method_returns_clean_json(): void
    {
        config(['app.debug' => true]);

        $this->deleteJson('/api/v1/whois/example.com')
            ->assertStatus(405)
            ->assertJsonPath('code', 'method_not_allowed')
            ->assertJsonMissingPath('trace');
    }
}
