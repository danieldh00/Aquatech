<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Shipping classes in the shop (Melding: TAK-0080, ADR 0152): the price answer carries the class quote (heaviest
 * class once, island surcharge), and is inactive outside the Netherlands or without a class.
 */
final class ShopShippingClassesTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    /** @var array<string, string> class name => id (the start set) */
    private array $classes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->classes = array_column(app(ShippingClasses::class)->all(), 'id', 'name');
        $this->shopArticle('POMP', 16900, ['shipping_class_id' => $this->classes['Doos/rol (DPD)']]);
        $this->shopArticle('SLANG', 6400, ['shipping_class_id' => $this->classes['Losse bulk']]);
        $this->shopArticle('BAK', 5000, ['shipping_class_id' => $this->classes['Europallet']]);
        $this->shopArticle('GRIND', 1000, ['shipping_class_id' => $this->classes['Alleen afhalen']]);
        $this->shopArticle('LOS', 1000);
    }

    public function test_the_price_answer_carries_the_heaviest_class_once(): void
    {
        $prices = $this->postJson('/api/shop/prices', ['customer_id' => $this->customer('zakelijk')->id, 'lines' => [['code' => 'POMP', 'qty' => 1], ['code' => 'SLANG', 'qty' => 1]]], $this->shopHeaders())->assertOk();
        $this->assertTrue($prices->json('shipping_class.active'));
        $this->assertSame('Losse bulk', $prices->json('shipping_class.class.name'));
        $this->assertSame(3500, $prices->json('shipping_class.shipping_excl_cents'));
        $subtotal = $prices->json('totals.excl_cents');
        $this->assertIsInt($subtotal);
        $this->assertSame(75000 - $subtotal, $prices->json('shipping_class.remaining_cents'));

        $texel = $this->postJson('/api/shop/prices', ['lines' => [['code' => 'SLANG', 'qty' => 1]], 'country' => 'NL', 'postcode' => '1791 AB'], $this->shopHeaders())->assertOk();
        $this->assertSame(2500, $texel->json('shipping_class.island_surcharge_cents'));
        $this->assertSame(6000, $texel->json('shipping_class.total_excl_cents'));

        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'SLANG', 'qty' => 1]], 'country' => 'BE'], $this->shopHeaders())->assertOk()->assertJsonPath('shipping_class.active', false);
        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'LOS', 'qty' => 1]]], $this->shopHeaders())->assertOk()->assertJsonPath('shipping_class.active', false);
    }
}
