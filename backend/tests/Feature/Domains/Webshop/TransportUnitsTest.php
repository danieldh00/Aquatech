<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Shipment units of a transport order (Melding: TAK-0035): rights and tenant, saving the list, the proposal from the
 * sales order lines (a small roll inside a big roll, pieces without measures by weight) and the stacking options.
 */
final class TransportUnitsTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     */
    private function idOf(TestResponse $response, string $path = 'id'): string
    {
        $id = $response->json($path);
        $this->assertIsString($id);

        return $id;
    }

    /**
     * A transport order for a sales shipment of an order with the given lines.
     *
     * @param  list<array{code: string, qty: int}>  $lines
     */
    private function transportOrder(array $lines): string
    {
        $customer = $this->customer('particulier', ['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"])->id;
        $order = $this->idOf($this->postJson('/api/webshop/manual-orders', [
            'customer_id' => $customer, 'shipping_method' => 'ophalen', 'source' => 'telefoon', 'send_confirmation' => false, 'lines' => $lines,
        ])->assertCreated());
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $order, 'transport_mode' => 'transporteur'])->assertCreated());
        $carrier = Supplier::query()->create(['name' => 'GO! Express']);

        return $this->idOf($this->postJson("/api/webshop/sales-shipments/{$shipment}/transport-orders", ['supplier_id' => $carrier->id])->assertCreated(), 'transport_orders.0.id');
    }

    public function test_every_route_needs_login_and_the_right_voorraad(): void
    {
        $id = (string) Str::uuid7();
        $routes = [
            ['GET', "/api/purchasing/transport-orders/{$id}/units"], ['PUT', "/api/purchasing/transport-orders/{$id}/units"],
            ['POST', "/api/purchasing/transport-orders/{$id}/units/suggest"], ['POST', '/api/purchasing/transport-units/stack'],
        ];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_units_are_saved_checked_and_not_found_in_another_organisation(): void
    {
        $this->shopArticle('KOP-25', 400);
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->transportOrder([['code' => 'KOP-25', 'qty' => 2]]);
        $url = "/api/purchasing/transport-orders/{$id}/units";

        $this->getJson($url)->assertOk()->assertJsonPath('units', [])->assertJsonPath('limits.max_girth_mm', null);
        $this->putJson($url, ['units' => [['kind' => 'kist', 'quantity' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('units.0.kind');
        $this->putJson($url, ['units' => [['kind' => 'colli', 'quantity' => 0]]])->assertUnprocessable()->assertJsonValidationErrors('units.0.quantity');
        $this->putJson($url, ['units' => [
            ['kind' => 'europallet', 'quantity' => 2, 'height_mm' => 1400, 'weight_grams' => 320000, 'contents' => 'Koppelingen'],
            ['kind' => 'colli', 'quantity' => 1, 'length_mm' => 500, 'width_mm' => 500, 'height_mm' => 400, 'weight_grams' => 16000,
                'parts' => [['kind' => 'colli', 'quantity' => 1, 'length_mm' => 500, 'width_mm' => 500, 'height_mm' => 200, 'weight_grams' => 8000]]],
        ]])->assertOk()
            ->assertJsonPath('units.0.length_mm', 1200)
            ->assertJsonPath('units.0.width_mm', 800)
            ->assertJsonPath('units.1.parts.0.weight_grams', 8000)
            ->assertJsonPath('warnings', []);
        $this->assertSame(1, DB::table('audit_log')->where('event', 'purchasing.transport_units_updated')->count());

        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('shipment_transport_orders')->where('id', $id)->update(['tenant_id' => $other->id]);
        foreach ([$id, (string) Str::uuid7()] as $missing) {
            $this->getJson("/api/purchasing/transport-orders/{$missing}/units")->assertNotFound();
            $this->putJson("/api/purchasing/transport-orders/{$missing}/units", ['units' => []])->assertNotFound();
            $this->postJson("/api/purchasing/transport-orders/{$missing}/units/suggest")->assertNotFound();
        }
    }

    public function test_the_proposal_nests_a_small_roll_in_a_big_one_and_adds_up_pieces_without_measures(): void
    {
        $roll = fn (int $outer, int $inner, int $height): array => [['packaging_code' => null, 'shape' => 'rol', 'length_mm' => null, 'width_mm' => null, 'height_mm' => $height, 'outer_diameter_mm' => $outer, 'inner_diameter_mm' => $inner, 'weight_grams' => null]];
        $this->shopArticle('SLANG-100', 5000, ['name' => 'Slang 100m', 'weight_grams' => 8000, 'shipping_specs' => $roll(600, 300, 200)]);
        $this->shopArticle('SLANG-25', 1500, ['name' => 'Slang 25m', 'weight_grams' => 2000, 'shipping_specs' => $roll(280, 100, 150)]);
        $this->shopArticle('KOP-25', 400, ['name' => 'Koppeling', 'weight_grams' => 250]);
        $this->shopArticle('LOS-1', 100, ['name' => 'Los artikel']);
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->transportOrder([['code' => 'SLANG-100', 'qty' => 1], ['code' => 'SLANG-25', 'qty' => 2], ['code' => 'KOP-25', 'qty' => 4], ['code' => 'LOS-1', 'qty' => 1]]);

        $proposal = $this->postJson("/api/purchasing/transport-orders/{$id}/units/suggest")->assertOk();

        $proposal->assertJsonPath('units.0.contents', 'Slang 100m met Slang 25m erin')
            ->assertJsonPath('units.0.weight_grams', 10000)
            ->assertJsonPath('units.0.length_mm', 600)
            ->assertJsonPath('units.1.contents', 'Slang 25m')
            ->assertJsonPath('units.1.quantity', 1)
            ->assertJsonPath('units.2.weight_grams', 1000)
            ->assertJsonPath('units.2.length_mm', null)
            ->assertJsonPath('missing', ['LOS-1 Los artikel']);
        // A proposal is never saved by itself.
        $this->getJson("/api/purchasing/transport-orders/{$id}/units")->assertJsonPath('units', []);
    }

    public function test_the_stacking_options_need_two_pieces_with_measures(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $piece = ['length_mm' => 500, 'width_mm' => 500, 'height_mm' => 200];

        $this->postJson('/api/purchasing/transport-units/stack', ['pieces' => [$piece]])->assertUnprocessable()->assertJsonValidationErrors('pieces');
        $this->postJson('/api/purchasing/transport-units/stack', ['pieces' => [$piece, ['length_mm' => 500]]])->assertUnprocessable()->assertJsonValidationErrors('pieces.1.width_mm');
        $this->postJson('/api/purchasing/transport-units/stack', ['pieces' => [$piece, $piece]])->assertOk()
            ->assertJsonPath('options.0.label', 'Op elkaar')
            ->assertJsonPath('options.0.height_mm', 400)
            ->assertJsonPath('options.0.girth_mm', 2300);
    }
}
