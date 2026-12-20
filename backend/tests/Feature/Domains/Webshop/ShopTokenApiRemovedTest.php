<?php

namespace Tests\Feature\Domains\Webshop;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The old token API for the Node storefront is gone (Melding: TAK-0304): every /api/shop/* address is a 404, whatever the
 * method or header, and the shop-client table and Beheer endpoints no longer exist. This test does not load the test-only
 * copy of the routes (WebshopTestHelpers), so it shows what production answers.
 */
final class ShopTokenApiRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_shop_api_address_is_not_found_even_with_an_old_token(): void
    {
        $order = '019b0000-0000-7000-8000-000000000000';
        $headers = ['Authorization' => 'Bearer shp_'.str_repeat('a', 48), 'X-Shop-Session' => 'sps_x'];

        foreach (['catalogue', 'account', 'staff', 'content', "orders/{$order}", "orders/{$order}/returns", 'articles/'.$order.'/image'] as $path) {
            $this->getJson('/api/shop/'.$path, $headers)->assertNotFound();
        }
        foreach (['prices', 'orders', 'account/login', 'account/register', 'contact', 'events', 'search-misses', 'stock-alerts', "orders/{$order}/returns"] as $path) {
            $this->postJson('/api/shop/'.$path, [], $headers)->assertNotFound();
        }
    }

    public function test_the_client_admin_endpoints_and_table_are_gone(): void
    {
        $this->getJson('/api/webshop/clients')->assertNotFound();
        $this->postJson('/api/webshop/clients', ['name' => 'x'])->assertNotFound();
        $this->assertFalse(Schema::hasTable('shop_clients'));
    }
}
