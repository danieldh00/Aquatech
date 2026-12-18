<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Shipping classes in the shop (Melding: TAK-0080, ADR 0152): the price answer carries the class quote, and placing
 * an order charges the class cost (not what the shop sent), refuses delivery of a pickup-only article or to an island
 * a class does not go to, and leaves pickup and carts without a class alone.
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
        $this->app->instance(OrderStock::class, new NoOrderStock);
        $this->classes = array_column(app(ShippingClasses::class)->all(), 'id', 'name');
        $this->shopArticle('POMP', 16900, ['shipping_class_id' => $this->classes['Doos/rol (DPD)']]);
        $this->shopArticle('SLANG', 6400, ['shipping_class_id' => $this->classes['Losse bulk']]);
        $this->shopArticle('BAK', 5000, ['shipping_class_id' => $this->classes['Europallet']]);
        $this->shopArticle('GRIND', 1000, ['shipping_class_id' => $this->classes['Alleen afhalen']]);
        $this->shopArticle('LOS', 1000);
    }

    /**
     * An order for a business customer to this postcode.
     *
     * @param  list<array{code: string, qty: int}>  $lines
     * @return array<string, mixed>
     */
    private function order(array $lines, string $method = 'dpd', string $postcode = '8071AA'): array
    {
        return [
            'customer_id' => $this->customer('zakelijk')->id, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => $postcode, 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => $method, 'shipping_excl_cents' => 0, 'payment_method' => 'rekening', 'lines' => $lines,
        ];
    }

    public function test_the_price_answer_carries_the_heaviest_class_once(): void
    {
        $business = $this->customer('zakelijk');
        $prices = $this->postJson('/api/shop/prices', ['customer_id' => $business->id, 'lines' => [['code' => 'POMP', 'qty' => 1], ['code' => 'SLANG', 'qty' => 1]]], $this->customerSession($business))->assertOk();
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

    public function test_placing_charges_the_class_cost_and_refuses_what_cannot_be_delivered(): void
    {
        $headers = $this->shopHeaders();
        $this->postJson('/api/shop/orders', $body = $this->order([['code' => 'POMP', 'qty' => 1], ['code' => 'SLANG', 'qty' => 1]]), ShopCustomerSession::forBody($headers, $body))
            ->assertCreated()->assertJsonPath('order.shipping_excl_cents', 3500);
        $this->postJson('/api/shop/orders', $body = $this->order([['code' => 'SLANG', 'qty' => 1]], 'dpd', '1791AB'), ShopCustomerSession::forBody($headers, $body))
            ->assertCreated()->assertJsonPath('order.shipping_excl_cents', 6000);
        $this->postJson('/api/shop/orders', $body = $this->order([['code' => 'BAK', 'qty' => 1]], 'dpd', '9163AB'), ShopCustomerSession::forBody($headers, $body))
            ->assertConflict()->assertJsonPath('code', 'shipping_class_blocked')->assertJsonPath('articles.0', 'Artikel BAK');
        $this->postJson('/api/shop/orders', $body = $this->order([['code' => 'GRIND', 'qty' => 1], ['code' => 'POMP', 'qty' => 1]]), ShopCustomerSession::forBody($headers, $body))
            ->assertConflict()->assertJsonPath('reason', 'alleen_afhalen');
        $this->postJson('/api/shop/orders', $body = $this->order([['code' => 'GRIND', 'qty' => 1]], 'ophalen'), ShopCustomerSession::forBody($headers, $body))
            ->assertCreated()->assertJsonPath('order.shipping_excl_cents', 0);
        $this->postJson('/api/shop/orders', $body = [...$this->order([['code' => 'LOS', 'qty' => 1]]), 'shipping_excl_cents' => 595], ShopCustomerSession::forBody($headers, $body))
            ->assertCreated()->assertJsonPath('order.shipping_excl_cents', 595);
    }
}
