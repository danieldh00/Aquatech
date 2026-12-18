<?php

namespace Tests\Feature\Fundament;

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Behind the web container the client IP and HTTPS come from X-Forwarded-* headers.
 */
final class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/proxy', static fn (Request $request): array => [
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
            'url' => url('/wachtwoord'),
        ]);
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();

        parent::tearDown();
    }

    public function test_wildcard_trusts_the_calling_proxy(): void
    {
        $this->bootWithProxies(['*']);

        $this->proxiedRequest()->assertJson(['ip' => '203.0.113.7', 'secure' => true]);
    }

    /** Melding: TAK-0189. A forged X-Forwarded-Host, -Port or -Prefix never reaches generated URLs. */
    public function test_forged_forwarded_host_port_and_prefix_do_not_change_urls(): void
    {
        $this->bootWithProxies(['*']);

        $url = $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example', 'X-Forwarded-Port' => '8443', 'X-Forwarded-Prefix' => '/evil'])
            ->getJson('/_test/proxy')->json('url');

        $this->assertSame('https://localhost/wachtwoord', $url);
    }

    public function test_no_trusted_proxies_ignores_forwarded_headers(): void
    {
        $this->bootWithProxies([]);

        $this->proxiedRequest()->assertJson(['ip' => '172.18.0.5', 'secure' => false]);
    }

    /** @param list<string> $proxies */
    private function bootWithProxies(array $proxies): void
    {
        config(['app.trusted_proxies' => $proxies]);
        TrustProxies::flushState();
        (new AppServiceProvider($this->app))->boot();
    }

    /** @return TestResponse<Response> */
    private function proxiedRequest(): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
            ->getJson('/_test/proxy');
    }
}
