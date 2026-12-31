<?php

namespace Tests\Feature\Domains\Webshop;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The home page in Vue with Inertia SSR (ADR 0154, Melding: TAK-0163). The test address /test/ always draws the new
 * page; the real address draw the same page (the old storefront and its switches are gone, TAK-0201).
 */
final class ShopHomePageTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, WebshopOn;

    /** GET that keeps the trailing slash: the test client trims it from the URI, nginx never does. */
    /** @return TestResponse<Response> */
    private function getRaw(string $uri): TestResponse
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $request = new Request($query, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost']);

        return TestResponse::fromBaseResponse($this->app->handle($request));
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
    }

    /**
     * Fakes only the SSR server: the page model comes from this app.
     */
    private function fakeSsr(): void
    {
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => ['<title>Pagina</title>'], 'body' => '<body></body>'])]);
    }

    /**
     * The model the SSR server was asked to draw.
     *
     * @return array<string, mixed>
     */
    private static function drawnModel(): array
    {
        $model = null;
        Http::assertSent(function (ClientRequest $request) use (&$model): bool {
            $model = data_get($request->data(), 'props.model');

            return str_starts_with($request->url(), 'http://ssr.test:13714/render');
        });
        self::assertIsArray($model);

        /** @var array<string, mixed> $model */
        return $model;
    }

    public function test_the_home_page_model_is_built_here_without_asking_the_storefront(): void
    {
        $this->fakeSsr();

        $response = $this->getRaw('/');

        $response->assertOk();
        $this->assertStringContainsString('model;dur=', (string) $response->headers->get('Server-Timing'));
        $model = self::drawnModel();
        $this->assertSame('home', data_get($model, 'page.kind'));
        $this->assertSame('', data_get($model, 'root'));
        $this->assertSame('hero', data_get($model, 'page.blocks.0.type'));
    }

    public function test_the_home_test_address_builds_the_model_here_with_one_step_up(): void
    {
        $this->fakeSsr();

        $this->getRaw('/test/')->assertOk();

        Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->url(), 'http://ssr.test:13714/render') && data_get($request->data(), 'props.rootPrefix') === '../' && $request['component'] === 'Shop/HomePage');
    }

    public function test_when_drawing_the_home_model_built_here_fails_a_short_503_answers_never_the_old_page(): void
    {
        Http::fake(['ssr.test:13714/*' => Http::response(['error' => 'kapot'], 500)]);

        self::answeredHere($this->getRaw('/'), 503);
    }
}
