<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The shipping-class cost for the lines of a quote or a manual order (Melding: TAK-0080, ADR 0152): heaviest class
 * once, threshold per customer type, island surcharge, unknown codes skipped, rights and tenant checks.
 */
final class DocumentShippingClassTest extends TestCase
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
        $this->shopArticle('GRIND', 1000, ['shipping_class_id' => $this->classes['Alleen afhalen']]);
        $this->shopArticle('PALLET', 9000, ['shipping_class_id' => $this->classes['Europallet']], published: false);
    }

    public function test_a_quote_gets_the_heaviest_class_with_the_threshold_of_its_customer(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $lines = [['code' => 'POMP', 'qty' => 1], ['code' => 'SLANG', 'qty' => 2], ['code' => 'ARBEID-UUR', 'qty' => 3]];

        $private = $this->postJson('/api/quotes/shipping-class', ['customer_id' => null, 'lines' => $lines, 'subtotal_excl_cents' => 10000, 'postcode' => null])->assertOk();
        $this->assertSame('Losse bulk', $private->json('shipping_class.class.name'));
        $this->assertSame(3500, $private->json('shipping_class.total_excl_cents'));
        $this->assertSame(40000, $private->json('shipping_class.remaining_cents'));

        $business = $this->postJson('/api/quotes/shipping-class', ['customer_id' => $this->customer('zakelijk')->id, 'lines' => $lines, 'subtotal_excl_cents' => 80000, 'postcode' => '1792 AB'])->assertOk();
        $this->assertTrue($business->json('shipping_class.free'));
        $this->assertSame(2500, $business->json('shipping_class.island_surcharge_cents'));
        $this->assertSame(2500, $business->json('shipping_class.total_excl_cents'));

        // The address text of a quote decides the country, as when the quote becomes an order: abroad = no class.
        $this->postJson('/api/quotes/shipping-class', ['lines' => $lines, 'subtotal_excl_cents' => 10000, 'address' => "Rue 1\n1000 Brussel\nBE"])->assertOk()->assertJsonPath('shipping_class.active', false);
        $this->postJson('/api/quotes/shipping-class', ['lines' => $lines, 'subtotal_excl_cents' => 10000, 'address' => "Rue 1\n1000 Brussel\nBelgië"])->assertOk()->assertJsonPath('shipping_class.active', false);
        $this->postJson('/api/quotes/shipping-class', ['lines' => $lines, 'subtotal_excl_cents' => 10000, 'address' => "Dorpsstraat 1\n8071 AA Nunspeet\nNederland"])->assertOk()->assertJsonPath('shipping_class.active', true);
        $this->postJson('/api/quotes/shipping-class', ['lines' => $lines, 'subtotal_excl_cents' => 10000, 'address' => 'Rue 1, 1000 Brussel, Belgium'])->assertOk()->assertJsonPath('shipping_class.active', false);
        $this->postJson('/api/quotes/shipping-class', ['lines' => $lines, 'subtotal_excl_cents' => 10000, 'address' => "Dorpsstraat 1\n8071 AA Nunspeet\nt.a.v. inkoop"])->assertOk()->assertJsonPath('shipping_class.active', true);
        $texel = $this->postJson('/api/quotes/shipping-class', ['lines' => $lines, 'subtotal_excl_cents' => 10000, 'address' => "Dorpsstraat 1\n1792 AB Oosterend"])->assertOk();
        $this->assertSame('Texel', $texel->json('shipping_class.island'));
        $this->postJson('/api/webshop/manual-orders/shipping-class', ['lines' => $lines, 'subtotal_excl_cents' => 10000, 'country' => 'DE'])->assertOk()->assertJsonPath('shipping_class.active', false);
        $this->postJson('/api/quotes/shipping-class', ['lines' => $lines, 'subtotal_excl_cents' => 0, 'country' => 'nl'])->assertUnprocessable()->assertJsonValidationErrors('country');

        // An article that is not in the shop still has its class on a quote.
        $hidden = $this->postJson('/api/quotes/shipping-class', ['lines' => [...$lines, ['code' => 'pallet', 'qty' => 1]], 'subtotal_excl_cents' => 10000])->assertOk();
        $this->assertSame('Europallet', $hidden->json('shipping_class.class.name'));
    }

    public function test_a_manual_order_sees_pickup_only_and_free_lines_count_for_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $blocked = $this->postJson('/api/webshop/manual-orders/shipping-class', ['lines' => [['code' => 'GRIND', 'qty' => 1]], 'subtotal_excl_cents' => 1000])->assertOk();
        $this->assertFalse($blocked->json('shipping_class.delivery_possible'));
        $this->assertSame('alleen_afhalen', $blocked->json('shipping_class.blocked_reason'));

        $none = $this->postJson('/api/webshop/manual-orders/shipping-class', ['lines' => [['code' => 'ONBEKEND', 'qty' => 1]], 'subtotal_excl_cents' => 1000])->assertOk();
        $this->assertFalse($none->json('shipping_class.active'));
        $this->postJson('/api/webshop/manual-orders/shipping-class', ['lines' => [], 'subtotal_excl_cents' => 0])->assertOk()->assertJsonPath('shipping_class.active', false);
    }

    public function test_rights_input_and_other_organisations_are_checked(): void
    {
        $body = ['lines' => [['code' => 'POMP', 'qty' => 1]], 'subtotal_excl_cents' => 0];
        $this->postJson('/api/quotes/shipping-class', $body)->assertUnauthorized();
        $this->postJson('/api/webshop/manual-orders/shipping-class', $body)->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/quotes/shipping-class', $body)->assertForbidden();
        $this->postJson('/api/webshop/manual-orders/shipping-class', $body)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/quotes/shipping-class', ['lines' => [['code' => 'POMP', 'qty' => 0]], 'subtotal_excl_cents' => 0])->assertUnprocessable()->assertJsonValidationErrors('lines.0.qty');
        $this->postJson('/api/quotes/shipping-class', ['lines' => 'POMP', 'subtotal_excl_cents' => 0])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->postJson('/api/webshop/manual-orders/shipping-class', ['lines' => [['code' => 'POMP', 'qty' => 1, 'price' => 5]], 'subtotal_excl_cents' => 0])->assertUnprocessable()->assertJsonValidationErrors('lines.0');
        $this->postJson('/api/webshop/manual-orders/shipping-class', [...$body, 'customer_id' => '00000000-0000-4000-8000-000000000099'])->assertNotFound();

        $foreign = $this->customer('zakelijk');
        DB::table('customers')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->postJson('/api/quotes/shipping-class', [...$body, 'customer_id' => $foreign->id])->assertNotFound();
        $this->postJson('/api/webshop/manual-orders/shipping-class', [...$body, 'customer_id' => $foreign->id])->assertNotFound();
    }
}
