<?php

namespace Tests\Feature\Domains\Webshop;

use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Since Melding TAK-0183 every shop address is answered by this app: the helpers fake only the SSR server (the old
 * storefront fails the test when asked) and check that an answer is no hand-over to the old storefront.
 */
trait AnswersWithoutOldShop
{
    /**
     * Page models built here, the SSR server faked, and the old storefront failing the test when asked.
     */
    private function withoutOldShop(): void
    {
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Http::fake([
            'ssr.test:13714/*' => Http::response(['head' => ['<title>x</title>'], 'body' => '<body>drawn</body>']),
        ]);
    }

    /**
     * Checks that the answer comes from this app, with this status.
     *
     * @param  TestResponse<Response>  $response
     * @return TestResponse<Response>
     */
    private static function answeredHere(TestResponse $response, int $status): TestResponse
    {
        $response->assertStatus($status)->assertHeaderMissing('X-Accel-Redirect');

        return $response;
    }
}
