<?php

namespace Tests\Feature\Domains\Orderpick;

use App\Domains\Articles\Article;
use App\Domains\Purchasing\Shipments\Transport\Go\GoClient;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\Support\RecordsApiContract;
use Tests\TestCase;

/**
 * The GO! label step in the orderpick app (TAK-0042): only after "Picken afronden", the colli proposed from the picked
 * pieces, registering once at GO! (the waybill and label kept, GO!'s error literally), the label PDF, and no GO! step for
 * a pickup order or while the link is not ready. GO! itself is faked.
 */
final class GoLabelTest extends TestCase
{
    use OrderpickTestHelpers, RecordsApiContract, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private const string PDF = "%PDF-1.4\n% label\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
        $this->actingAs(User::factory()->staff()->create());
        $this->receive($this->shopArticle('KOP-25', 400), '10');
    }

    /** The link as Beheer saves it. */
    private function configureGo(): void
    {
        $carrier = Supplier::query()->create(['name' => 'GO! Express']);
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/go-express', [
            'enabled' => true, 'test' => true, 'username' => 'aquatech', 'password' => 'Geheim-GO-2026', 'customer_id' => '12345',
            'responsible_station' => 'AMS', 'supplier_id' => $carrier->id, 'default_service' => 'overnight', 'pickup_from' => '13:00', 'pickup_to' => '17:00',
            'address' => ['name' => 'AquaTech Service', 'street' => 'Industrieweg', 'house_number' => '5', 'postcode' => '8071 AA', 'city' => 'Nunspeet', 'country' => 'NL', 'phone' => '0341000000', 'email' => null],
            'services' => [['key' => 'overnight', 'code' => 'ON', 'max_girth_mm' => 3000, 'max_length_mm' => 1750, 'max_weight_grams' => 31500, 'max_pallet_weight_grams' => null]],
        ])->assertOk();
    }

    /**
     * An order that is picked ("Gepickt") by a picker; the picker is acting afterwards.
     *
     * @param  array<string, mixed>  $fields
     */
    private function pickedOrder(array $fields = []): string
    {
        $id = $this->placeOrder([['code' => 'KOP-25', 'qty' => 2]], $fields);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/finish')->assertOk();

        return $id;
    }

    /** @return list<array<string, mixed>> */
    private function units(): array
    {
        return [['kind' => 'colli', 'quantity' => 1, 'length_mm' => 400, 'width_mm' => 300, 'height_mm' => 200, 'weight_grams' => 2500, 'contents' => 'Koppelingen', 'parts' => []]];
    }

    public function test_the_routes_need_the_right_orderpick_and_an_unknown_order_is_404(): void
    {
        $id = $this->placeOrder([['code' => 'KOP-25', 'qty' => 2]]);
        $routes = [['GET', '/go'], ['POST', '/go/prepare'], ['POST', '/go'], ['GET', '/go/label']];
        $this->app['auth']->forgetGuards();
        foreach ($routes as [$method, $path]) {
            $this->json($method, '/api/orderpick/orders/'.$id.$path)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRights('voorraad.volledig')->create());
        foreach ($routes as [$method, $path]) {
            $this->json($method, '/api/orderpick/orders/'.$id.$path)->assertForbidden();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        $unknown = '00000000-0000-4000-8000-000000000000';
        $this->getJson('/api/orderpick/orders/'.$unknown.'/go')->assertNotFound();
        $this->getJson('/api/orderpick/orders/'.$unknown.'/go/label')->assertNotFound();
    }

    public function test_the_label_step_waits_for_picking_to_be_finished_and_for_a_ready_link(): void
    {
        $id = $this->placeOrder([['code' => 'KOP-25', 'qty' => 2]]);
        $line = $this->lineId($id, 'KOP-25');
        $this->actingAs(User::factory()->withRole('picker')->create());
        $body = ['lines' => [['line_id' => $line, 'qty' => 2]]];

        // No link yet: the detail has no GO! step and preparing is refused.
        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.go.available', false);
        $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', $body)->assertStatus(409)->assertJsonPath('code', 'go_not_picked');

        $this->configureGo();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.go.available', true)->assertJsonPath('order.go.registered', false);
        $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', $body)->assertStatus(409)->assertJsonPath('code', 'go_not_picked');
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/finish')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', $body)->assertOk()->assertJsonPath('go.registered', false);
    }

    public function test_a_pickup_order_has_no_go_step(): void
    {
        $this->configureGo();
        $id = $this->pickedOrder(['shipping_method' => 'ophalen']);

        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.go.available', false);
        $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', ['lines' => [['line_id' => $this->lineId($id, 'KOP-25'), 'qty' => 2]]])
            ->assertStatus(409)->assertJsonPath('code', 'go_not_available');
    }

    public function test_registering_books_once_at_go_and_keeps_the_waybill_and_label(): void
    {
        $this->configureGo();
        $id = $this->pickedOrder();
        $line = $this->lineId($id, 'KOP-25');
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::sequence()
            ->push(['message' => 'Zipcode of consignee is invalid'], 400)
            ->push(['hwbNumber' => '123456789012', 'hwbOrPackageLabel' => base64_encode(self::PDF)])]);

        $prepared = $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', ['lines' => [['line_id' => $line, 'qty' => 2]]])->assertOk()
            ->assertJsonPath('go.registered', false);
        // The article has no shipping data: the screen asks for the colli instead of guessing.
        $missing = $prepared->json('go.missing');
        $this->assertIsArray($missing);
        $this->assertContains('KOP-25 Artikel KOP-25', array_values(array_filter($missing, 'is_string')));
        $this->assertSame(1, SalesShipment::query()->where('web_order_id', $id)->count());
        $this->assertSame(1, TransportOrder::query()->count());

        // A second prepare reuses the shipment and the transport order.
        $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', ['lines' => [['line_id' => $line, 'qty' => 2]]])->assertOk();
        $this->assertSame(1, SalesShipment::query()->where('web_order_id', $id)->count());
        $this->assertSame(1, TransportOrder::query()->count());

        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $this->units()])->assertUnprocessable()
            ->assertJsonPath('message', 'GO!: Zipcode of consignee is invalid');
        $this->assertSame('', TransportOrder::query()->firstOrFail()->carrier_reference);

        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $this->units()])->assertOk()
            ->assertJsonPath('go.registered', true)->assertJsonPath('go.reference', '123456789012')->assertJsonPath('go.has_label', true);
        // Tapping again never books a second parcel.
        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $this->units()])->assertOk()->assertJsonPath('go.reference', '123456789012');
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request['customerId'] === '12345');
        $this->assertSame(1, DB::table('audit_log')->where('event', 'orderpick.go_label')->count());

        $this->getJson('/api/orderpick/orders/'.$id.'/go')->assertOk()->assertJsonPath('go.reference', '123456789012');
        $label = $this->get('/api/orderpick/orders/'.$id.'/go/label')->assertOk();
        $this->assertSame(self::PDF, $label->getContent());
        $this->assertSame('application/pdf', $label->headers->get('Content-Type'));
    }

    public function test_an_incomplete_address_stops_the_registration_with_go_failed(): void
    {
        $this->configureGo();
        $id = $this->pickedOrder();
        DB::table('web_orders')->where('id', $id)->update(['address' => json_encode(['name' => 'Jan Tuin', 'street' => '', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'], JSON_THROW_ON_ERROR)]);
        Http::fake();

        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $this->units()])->assertUnprocessable()
            ->assertJsonPath('code', 'go_failed')->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'straat ontbreekt'));
        Http::assertNothingSent();
    }

    public function test_an_order_of_another_organisation_is_404_on_every_go_route(): void
    {
        $this->configureGo();
        $id = $this->pickedOrder();
        $other = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('web_order_lines')->where('web_order_id', $id)->update(['tenant_id' => $other]);
        DB::table('web_orders')->where('id', $id)->update(['tenant_id' => $other]);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->getJson('/api/orderpick/orders/'.$id.'/go')->assertNotFound();
        $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', ['lines' => [['line_id' => (string) Str::uuid(), 'qty' => 1]]])->assertStatus(404);
        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $this->units()])->assertNotFound();
        $this->getJson('/api/orderpick/orders/'.$id.'/go/label')->assertNotFound();
    }

    public function test_the_units_are_checked(): void
    {
        $this->configureGo();
        $id = $this->pickedOrder();

        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => [['kind' => 'raket', 'quantity' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('units.0.kind');
        $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', ['lines' => []])->assertUnprocessable()->assertJsonValidationErrors('lines');
    }

    public function test_the_article_data_is_not_needed_when_it_is_known(): void
    {
        $this->configureGo();
        $article = Article::query()->where('code', 'KOP-25')->firstOrFail();
        $article->forceFill(['weight_grams' => 300, 'shipping_specs' => [['packaging_code' => null, 'shape' => 'doos', 'length_mm' => 100, 'width_mm' => 80, 'height_mm' => 60, 'weight_grams' => null]]])->save();
        $id = $this->pickedOrder();

        $result = $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', ['lines' => [['line_id' => $this->lineId($id, 'KOP-25'), 'qty' => 1]]])->assertOk();
        $this->assertSame([], $result->json('go.missing'));
        $units = $result->json('go.units');
        $this->assertIsArray($units);
        $this->assertSame(1, array_sum(array_column($units, 'quantity')));
    }

    public function test_the_second_delivery_gets_its_own_waybill(): void
    {
        $this->configureGo();
        $id = $this->placeOrder([['code' => 'KOP-25', 'qty' => 4]], ['allow_partial' => true]);
        $line = $this->lineId($id, 'KOP-25');
        $this->actingAs(User::factory()->withRole('picker')->create());
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::sequence()
            ->push(['hwbNumber' => '111111111111', 'hwbOrPackageLabel' => base64_encode(self::PDF)])
            ->push(['hwbNumber' => '222222222222', 'hwbOrPackageLabel' => base64_encode(self::PDF)])]);
        foreach (['111111111111', '222222222222'] as $count => $waybill) {
            $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();
            $this->postJson('/api/orderpick/orders/'.$id.'/picking/finish')->assertOk();
            $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.go.registered', false)->assertJsonPath('order.go.shipment', null);
            $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $this->units()])->assertOk()->assertJsonPath('go.reference', $waybill);
            $this->travel(1)->minutes();
            $this->postJson('/api/orderpick/orders/'.$id.'/pick', ['lines' => [['line_id' => $line, 'qty' => 2]], 'shipment_count' => $count, 'tracking_code' => $waybill])->assertCreated();
            // The label of the shipment that just left can be printed again.
            $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.go.reference', $waybill)->assertJsonPath('order.go.shipment', $count + 1);
            $this->travel(1)->weeks();
        }
        Http::assertSentCount(2);
        $this->assertSame(2, SalesShipment::query()->where('web_order_id', $id)->count());
    }

    /** The office registers the first delivery on the pc after it left; the second one still gets its own label. */
    public function test_a_waybill_registered_on_the_pc_after_the_shipment_left_belongs_to_that_shipment(): void
    {
        $this->configureGo();
        $id = $this->placeOrder([['code' => 'KOP-25', 'qty' => 4]], ['allow_partial' => true]);
        $lines = [['line_id' => $this->lineId($id, 'KOP-25'), 'qty' => 2]];
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', ['lines' => $lines, 'shipment_count' => 0])->assertCreated();
        $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', ['lines' => $lines])->assertOk();
        $this->travel(1)->minutes();
        TransportOrder::query()->update(['carrier_reference' => '111111111111', 'carrier_registered_at' => now()]);
        $this->travel(1)->weeks();

        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/finish')->assertOk();
        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.go.registered', false)->assertJsonPath('order.go.shipment', null)
            ->assertJsonPath('order.shipments.0.tracking_code', '111111111111');
    }

    public function test_the_label_can_still_be_made_after_order_gepickt(): void
    {
        $this->configureGo();
        $id = $this->placeOrder([['code' => 'KOP-25', 'qty' => 2]]);
        $lines = [['line_id' => $this->lineId($id, 'KOP-25'), 'qty' => 2]];
        $this->actingAs(User::factory()->withRole('picker')->create());
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::response(['hwbNumber' => '123456789012', 'hwbOrPackageLabel' => base64_encode(self::PDF)])]);
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', ['lines' => $lines, 'shipment_count' => 0])->assertCreated()->assertJsonPath('complete', true);

        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.go.available', true)->assertJsonPath('order.go.registered', false)->assertJsonPath('order.go.shipment', 1);
        $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', ['lines' => $lines])->assertOk()->assertJsonPath('go.registered', false);
        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $this->units()])->assertOk()->assertJsonPath('go.reference', '123456789012');
        $this->assertSame('123456789012', DB::table('web_order_shipments')->where('web_order_id', $id)->value('tracking_code'));
        $this->assertSame(self::PDF, $this->get('/api/orderpick/orders/'.$id.'/go/label')->assertOk()->getContent());
    }

    public function test_a_shipment_with_another_tracking_code_needs_no_go_label(): void
    {
        $this->configureGo();
        $id = $this->placeOrder([['code' => 'KOP-25', 'qty' => 2]]);
        $lines = [['line_id' => $this->lineId($id, 'KOP-25'), 'qty' => 2]];
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', ['lines' => $lines, 'shipment_count' => 0, 'tracking_code' => 'PALLET-7'])->assertCreated();
        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.go.available', false);
        $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', ['lines' => $lines])->assertStatus(409)->assertJsonPath('code', 'go_not_available');
    }

    /** The screen shows its confirm buttons on these codes. */
    public function test_too_large_and_an_unconfirmed_booking_ask_for_a_confirmation(): void
    {
        $this->configureGo();
        $id = $this->pickedOrder();
        $large = [[...$this->units()[0], 'length_mm' => 2000]];
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::sequence()
            ->push('', 504)
            ->push(['hwbNumber' => '123456789012', 'hwbOrPackageLabel' => base64_encode(self::PDF)])]);

        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $large])->assertStatus(409)->assertJsonPath('code', 'go_oversize');
        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $large, 'confirm_oversize' => true])->assertUnprocessable()->assertJsonPath('code', 'go_failed');
        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $large, 'confirm_oversize' => true])->assertStatus(409)->assertJsonPath('code', 'go_pending');
        $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $large, 'confirm_oversize' => true, 'confirm_pending' => true])->assertOk()->assertJsonPath('go.reference', '123456789012');
    }

    public function test_contract_of_the_go_label_step(): void
    {
        $this->configureGo();
        $id = $this->pickedOrder();
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::response(['hwbNumber' => '123456789012', 'hwbOrPackageLabel' => base64_encode(self::PDF)])]);

        $this->assertContract('go-label-prepared', $this->postJson('/api/orderpick/orders/'.$id.'/go/prepare', ['lines' => [['line_id' => $this->lineId($id, 'KOP-25'), 'qty' => 2]]]));
        $this->assertContract('go-label-registered', $this->postJson('/api/orderpick/orders/'.$id.'/go', ['units' => $this->units()]));
    }
}
