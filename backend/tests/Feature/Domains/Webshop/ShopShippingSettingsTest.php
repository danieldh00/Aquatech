<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\SeoSettings;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Shipping methods and findability of the shop in Beheer (ADR 0123): rights and checks of the routes, the cleaning of
 * the values, the values in the shop catalogue and a switched-off method that the API refuses when an order is placed.
 */
final class ShopShippingSettingsTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
    }

    public function test_the_shipping_settings_need_beheer_and_are_checked(): void
    {
        $valid = ShippingSettings::defaults();

        $this->getJson('/api/webshop/shipping')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->putJson('/api/webshop/shipping', $valid)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/shipping')->assertOk()->assertJsonPath('shipping.carriers.dpd.zones.0.tiers.0.price_cents', 695)
            ->assertJsonPath('shipping.carriers.pallet.enabled', false)->assertJsonPath('shipping.pickup.label', 'Afhalen in Nunspeet')
            // Delivery is leading: pickup is off until switched on.
            ->assertJsonPath('shipping.pickup.enabled', false);

        $bad = $valid;
        $bad['carriers']['dpd']['zones'][0]['tiers'][0]['price_cents'] = -1;
        $this->putJson('/api/webshop/shipping', $bad)->assertUnprocessable()->assertJsonValidationErrors('carriers.dpd.zones.0.tiers.0.price_cents');
        $bad = $valid;
        $bad['carriers']['dpd']['zones'][] = $valid['carriers']['dpd']['zones'][0];
        $this->putJson('/api/webshop/shipping', $bad)->assertUnprocessable()->assertJsonValidationErrors('carriers.dpd.zones.0.country');
        $bad = $valid;
        $bad['carriers']['dpd']['lead_days'] = ['min' => 5, 'max' => 2];
        $this->putJson('/api/webshop/shipping', $bad)->assertUnprocessable()->assertJsonValidationErrors('carriers.dpd.lead_days.max');
        $bad = $valid;
        $bad['carriers']['dpd']['zones'][0]['qty_tiers'] = [['up_to_qty' => 5, 'price_cents' => 100]];
        $this->putJson('/api/webshop/shipping', $bad)->assertUnprocessable()->assertJsonValidationErrors('carriers.dpd.zones.0.qty_tiers');

        $changed = $valid;
        $changed['carriers']['pallet']['enabled'] = true;
        $changed['carriers']['pallet']['lead_days'] = null;
        $changed['carriers']['pallet']['zones'] = [['country' => 'NL', 'name' => '', 'free_from_cents' => 0, 'tiers' => [], 'qty_tiers' => [['up_to_qty' => 100, 'price_cents' => 9500], ['up_to_qty' => 10, 'price_cents' => 4500]]]];
        $changed['carriers']['dpd']['zones'][0]['tiers'] = [['up_to_grams' => 9000, 'price_cents' => 900], ['up_to_grams' => 1000, 'price_cents' => 500]];
        $this->putJson('/api/webshop/shipping', $changed)->assertOk()
            ->assertJsonPath('shipping.carriers.pallet.zones.0.name', 'Nederland')
            ->assertJsonPath('shipping.carriers.pallet.zones.0.qty_tiers.0.up_to_qty', 10)
            ->assertJsonPath('shipping.carriers.pallet.lead_days', null)
            ->assertJsonPath('shipping.carriers.dpd.zones.0.tiers.0.up_to_grams', 1000);
        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.shipping_updated')->count());

        $catalogue = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk();
        $this->assertTrue($catalogue->json('shipping.carriers.pallet.enabled'));
        $this->assertFalse($catalogue->json('seo.indexing'));
    }

    public function test_indexing_needs_beheer_and_stays_off_until_switched_on(): void
    {
        $this->getJson('/api/webshop/seo')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->putJson('/api/webshop/seo', ['indexing' => true])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/seo')->assertOk()->assertJsonPath('seo.indexing', false);
        $this->putJson('/api/webshop/seo', ['indexing' => 'ja'])->assertUnprocessable()->assertJsonValidationErrors('indexing');
        $this->putJson('/api/webshop/seo', ['indexing' => true])->assertOk()->assertJsonPath('seo.indexing', true);
        $this->assertTrue(app(SeoSettings::class)->indexing());
        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.seo_updated')->count());
    }

    public function test_an_order_with_a_switched_off_method_is_refused(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $order = fn (string $method): array => [
            'customer_id' => $this->customer('zakelijk')->id, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => $method, 'shipping_excl_cents' => 0, 'payment_method' => 'rekening', 'lines' => [['code' => 'SPR-1', 'qty' => 1]],
        ];
        $headers = $this->shopHeaders();

        // Not yet set here: the shop still decides (old value).
        $this->postJson('/api/shop/orders', $body = $order('eigen'), ShopCustomerSession::forBody($headers, $body))->assertCreated();

        $config = ShippingSettings::defaults();
        $config['pickup']['enabled'] = false;
        app(ShippingSettings::class)->save($config);
        $this->postJson('/api/shop/orders', $body = $order('eigen'), ShopCustomerSession::forBody($headers, $body))->assertConflict()->assertJsonPath('code', 'shipping_method_off');
        $this->postJson('/api/shop/orders', $body = $order('ophalen'), ShopCustomerSession::forBody($headers, $body))->assertConflict()->assertJsonPath('code', 'shipping_method_off');
        $this->postJson('/api/shop/orders', $body = $order('dpd'), ShopCustomerSession::forBody($headers, $body))->assertCreated();
    }

    public function test_cleaning_keeps_values_within_bounds(): void
    {
        $clean = ShippingSettings::clean([
            'default_weight_grams' => -5,
            'pickup' => ['enabled' => true, 'label' => "  Afhalen\n", 'lead_days' => ['min' => 900, 'max' => 2], 'day_type' => 'zondag'],
            'carriers' => ['dpd' => ['enabled' => false, 'zones' => [['country' => 'xx1'], ['country' => 'de', 'tiers' => [['up_to_grams' => 10, 'price_cents' => 5], ['up_to_grams' => 10, 'price_cents' => 9]]]]]],
        ]);

        $this->assertSame(1000, $clean['default_weight_grams']);
        $this->assertSame('Afhalen', $clean['pickup']['label']);
        $this->assertSame(['min' => 365, 'max' => 365], $clean['pickup']['lead_days']);
        // Every lead time is in working days, whatever an older page or setting says (Melding: TAK-0633).
        $this->assertSame('working', $clean['pickup']['day_type']);
        $this->assertSame(ShippingSettings::LEAD_HELP, $clean['lead_help']);
        $this->assertSame('Eigen uitleg', ShippingSettings::clean(['lead_help' => " Eigen uitleg\n"])['lead_help']);
        $this->assertFalse($clean['carriers']['dpd']['enabled']);
        $this->assertSame([['country' => 'DE', 'name' => 'Duitsland', 'free_from_cents' => 0, 'tiers' => [['up_to_grams' => 10, 'price_cents' => 5]], 'qty_tiers' => []]], $clean['carriers']['dpd']['zones']);
        $this->assertFalse($clean['carriers']['eigen']['enabled']);
        $this->assertNull(ShippingSettings::fromLegacy('nee'));
    }
}
