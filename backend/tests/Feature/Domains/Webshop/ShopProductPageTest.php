<?php

namespace Tests\Feature\Domains\Webshop;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The shop product page rendered with Inertia SSR at /test/product/ (ADR 0154, Melding: TAK-0151).
 */
class ShopProductPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        // The storefront path; ShopProductNativePageTest covers the model built here.
    }

    public function test_refuses_an_address_with_other_characters(): void
    {
        Http::fake();

        $this->get('/test/product/a%20b/')->assertNotFound();
        // Dot segments never become a path step on the storefront.
        $this->get('/test/product/%2E%2E/')->assertNotFound();
        $this->get('/test/product/druppelslang-16/%2E%2E/')->assertNotFound();
        Http::assertNothingSent();
    }
}
