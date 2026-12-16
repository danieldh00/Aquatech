<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Purchasing\Shipments\Transport\Go\AddressText;
use App\Domains\Purchasing\Shipments\Transport\Go\GoClient;
use App\Domains\Purchasing\Shipments\Transport\Go\GoShipments;
use App\Domains\Purchasing\Shipments\Transport\Go\GoTracking;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * GO! Express (Melding: TAK-0035): the link in Beheer > Koppelingen (rights, password never back), registering a
 * transport order (waybill and label stored, GO!'s error literally, oversize needs a confirmation, never twice),
 * the label download and cancelling until two hours before pickup. GO! itself is faked.
 */
final class GoExpressTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string PDF = "%PDF-1.4\n% label\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** Sets the clock to a local time in Europe/Amsterdam. */
    private function at(string $time): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($time, 'Europe/Amsterdam'));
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
     * The link as Beheer saves it.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function settings(string $supplierId, array $overrides = []): array
    {
        return [
            'enabled' => true, 'test' => true, 'username' => 'aquatech', 'password' => 'Geheim-GO-2026', 'customer_id' => '12345',
            'responsible_station' => 'AMS', 'supplier_id' => $supplierId, 'default_service' => 'overnight', 'pickup_from' => '13:00', 'pickup_to' => '17:00',
            'address' => ['name' => 'AquaTech Service', 'street' => 'Industrieweg', 'house_number' => '5', 'postcode' => '8071 AA', 'city' => 'Nunspeet',
                'country' => 'NL', 'phone' => '0341000000', 'email' => 'info@example.nl'],
            'services' => [['key' => 'overnight', 'code' => 'ON', 'max_girth_mm' => 3000, 'max_length_mm' => 1750, 'max_weight_grams' => 31500, 'max_pallet_weight_grams' => null]],
            ...$overrides,
        ];
    }

    /**
     * A sales transport order with GO! as carrier and the link set up; returns the transport order id.
     */
    private function goOrder(): string
    {
        $this->shopArticle('KOP-25', 400);
        $customer = $this->customer('particulier', ['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"])->id;
        $order = $this->idOf($this->postJson('/api/webshop/manual-orders', [
            'customer_id' => $customer, 'shipping_method' => 'ophalen', 'source' => 'telefoon', 'send_confirmation' => false, 'lines' => [['code' => 'KOP-25', 'qty' => 2]],
        ])->assertCreated());
        $shipment = $this->idOf($this->postJson('/api/webshop/sales-shipments', ['web_order_id' => $order, 'transport_mode' => 'transporteur'])->assertCreated());
        $carrier = Supplier::query()->create(['name' => 'GO! Express']);
        $this->putJson('/api/admin/go-express', $this->settings($carrier->id))->assertOk();
        $id = $this->idOf($this->postJson("/api/webshop/sales-shipments/{$shipment}/transport-orders", ['supplier_id' => $carrier->id])->assertCreated(), 'transport_orders.0.id');
        $this->putJson("/api/purchasing/transport-orders/{$id}/units", ['units' => [
            ['kind' => 'colli', 'quantity' => 1, 'length_mm' => 400, 'width_mm' => 300, 'height_mm' => 200, 'weight_grams' => 2500, 'contents' => 'Koppelingen'],
        ]])->assertOk();

        return $id;
    }

    /**
     * What the register form sends.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function registration(array $overrides = []): array
    {
        $party = ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071 AA', 'city' => 'Nunspeet', 'country' => 'NL', 'phone' => '0612345678', 'email' => null];

        return ['service' => 'overnight', 'pickup_on' => '2026-12-21', 'pickup_from' => '13:00', 'pickup_to' => '17:00', 'instructions' => '',
            'consignor' => ['name' => 'AquaTech Service', 'street' => 'Industrieweg', 'house_number' => '5', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL', 'phone' => '0341000000', 'email' => null],
            'consignee' => $party, ...$overrides];
    }

    public function test_every_route_needs_login_and_the_right(): void
    {
        $id = (string) Str::uuid7();
        $orderRoutes = [
            ['GET', "/api/purchasing/transport-orders/{$id}/go"], ['GET', "/api/purchasing/transport-orders/{$id}/go/label"],
            ['POST', "/api/purchasing/transport-orders/{$id}/go/register"], ['POST', "/api/purchasing/transport-orders/{$id}/go/cancel"],
        ];
        $adminRoutes = [['GET', '/api/admin/go-express'], ['PUT', '/api/admin/go-express'], ['POST', '/api/admin/go-express/test']];
        foreach ([...$orderRoutes, ...$adminRoutes] as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        foreach ($orderRoutes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
        $this->actingAs(User::factory()->withRole('installateur')->create());
        foreach ($adminRoutes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_the_link_keeps_the_password_on_the_server(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $carrier = Supplier::query()->create(['name' => 'GO! Express']);

        $this->getJson('/api/admin/go-express')->assertOk()->assertJsonPath('go.enabled', false)->assertJsonPath('go.password_set', false)
            ->assertJsonPath('go.services.0.max_girth_mm', null);
        $this->putJson('/api/admin/go-express', $this->settings((string) Str::uuid7()))->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $this->putJson('/api/admin/go-express', $this->settings($carrier->id, ['pickup_to' => '12:00']))->assertUnprocessable()->assertJsonValidationErrors('pickup_to');

        $saved = $this->putJson('/api/admin/go-express', $this->settings($carrier->id))->assertOk()
            ->assertJsonPath('go.password_set', true)->assertJsonPath('go.ready', true)->assertJsonPath('go.address.postcode', '8071AA')
            ->assertJsonPath('go.services.0.max_girth_mm', 3000);
        $this->assertStringNotContainsString('Geheim-GO-2026', (string) $saved->getContent());
        $stored = DB::table('settings')->where('key', 'goExpress')->value('value');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('Geheim-GO-2026', $stored);

        // Without a username the test says what is missing instead of reporting success.
        $this->putJson('/api/admin/go-express', $this->settings($carrier->id, ['username' => '', 'password' => null]))->assertOk();
        $this->postJson('/api/admin/go-express/test')->assertUnprocessable()->assertJsonPath('message', 'Vul eerst de GO!-gegevens in bij Beheer > Koppelingen > GO! Express.');

        // Saving without a password keeps the stored one.
        $this->putJson('/api/admin/go-express', $this->settings($carrier->id, ['password' => null]))->assertOk()->assertJsonPath('go.password_set', true);
        $this->assertSame(3, DB::table('audit_log')->where('event', 'go_express.updated')->count());

        Http::fake([GoClient::TEST.'/*' => Http::sequence()
            ->push(['message' => 'Not found'], 404)
            ->push(['message' => 'Internal error'], 500)
            ->push(['message' => 'Unauthorized'], 401)]);
        $this->postJson('/api/admin/go-express/test')->assertOk()->assertJsonPath('ok', true);
        $this->postJson('/api/admin/go-express/test')->assertUnprocessable()->assertJsonPath('message', 'GO!: Internal error');
        $this->postJson('/api/admin/go-express/test')->assertUnprocessable()->assertJsonPath('message', 'GO! weigert de inlog: controleer gebruikersnaam en wachtwoord.');
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('aquatech:Geheim-GO-2026')));
    }

    public function test_registering_stores_the_waybill_and_label_and_shows_go_errors_literally(): void
    {
        $this->at('2026-12-18 09:00:00');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        $url = "/api/purchasing/transport-orders/{$id}/go";

        $this->getJson($url)->assertOk()->assertJsonPath('go', true)->assertJsonPath('ready', true)->assertJsonPath('reference', '')
            ->assertJsonPath('defaults.consignee.street', 'Dorpsstraat')->assertJsonPath('defaults.consignee.postcode', '8071AA')
            ->assertJsonPath('defaults.consignor.city', 'Nunspeet')->assertJsonPath('defaults.pickup_on', '2026-12-21');

        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::sequence()
            ->push(['message' => 'Zipcode of consignee is invalid'], 400)
            ->push(['hwbNumber' => '123456789012', 'hwbOrPackageLabel' => base64_encode(self::PDF)])]);
        $this->postJson("{$url}/register", $this->registration())->assertUnprocessable()->assertJsonPath('message', 'GO!: Zipcode of consignee is invalid');
        $this->assertSame('', DB::table('shipment_transport_orders')->where('id', $id)->value('carrier_reference'));

        $this->postJson("{$url}/register", $this->registration())->assertOk()
            ->assertJsonPath('reference', '123456789012')->assertJsonPath('status', 'aangemeld')->assertJsonPath('has_label', true)
            ->assertJsonPath('cancellable', true);
        Http::assertSent(fn (Request $request): bool => $request['customerId'] === '12345' && data_get($request->data(), 'shipment.service') === 'ON'
            && data_get($request->data(), 'shipment.pickup.date') === '21.12.2026' && data_get($request->data(), 'packages.0.length') === 40
            && data_get($request->data(), 'consigneeAddress.zipCode') === '8071AA');
        $this->assertSame(1, DB::table('audit_log')->where('event', 'go_express.registered')->count());
        $label = DB::table('shipment_transport_orders')->where('id', $id)->value('carrier_label');
        $this->assertIsString($label);
        $this->assertStringNotContainsString('%PDF', $label);

        $download = $this->get("{$url}/label")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(self::PDF, $download->getContent());

        // Never twice.
        $this->postJson("{$url}/register", $this->registration())->assertConflict();
        Http::assertSentCount(2);
    }

    public function test_a_booking_that_could_not_be_stored_is_finished_without_booking_twice(): void
    {
        Storage::fake('local');
        $this->at('2026-12-18 09:00:00');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        $url = "/api/purchasing/transport-orders/{$id}/go";
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::response(['hwbNumber' => '777000111', 'hwbOrPackageLabel' => base64_encode(self::PDF)])]);

        // The database refuses every save of the waybill: GO! has booked, nothing is stored here.
        $database = new class
        {
            public bool $down = true;
        };
        TransportOrder::saving(function (TransportOrder $order) use ($database): void {
            if ($database->down && $order->carrier_reference !== '') {
                throw new \RuntimeException('database down');
            }
        });
        $this->postJson("{$url}/register", $this->registration())->assertStatus(500)->assertJsonPath('code', 'go_not_stored');
        $this->assertSame('', DB::table('shipment_transport_orders')->where('id', $id)->value('carrier_reference'));
        $this->assertSame('aanmelden', DB::table('shipment_transport_orders')->where('id', $id)->value('carrier_status'));

        // The next attempt finishes from the parked copy, label included, and never calls GO! again.
        $database->down = false;
        $this->postJson("{$url}/register", $this->registration())->assertOk()
            ->assertJsonPath('reference', '777000111')->assertJsonPath('has_label', true);
        $this->assertSame(self::PDF, $this->get("{$url}/label")->assertOk()->getContent());
        Http::assertSentCount(1);
        $this->assertSame([], Storage::disk('local')->allFiles('go-registrations'));
    }

    public function test_without_a_parked_copy_the_user_is_told_not_to_register_again(): void
    {
        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('put')->andThrow(new \RuntimeException('disk full'));
        $disk->shouldReceive('exists')->andReturn(false);
        Storage::set('local', $disk);
        $this->at('2026-12-18 09:00:00');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        $url = "/api/purchasing/transport-orders/{$id}/go";
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::response(['hwbNumber' => '444'])]);
        TransportOrder::saving(function (TransportOrder $order): void {
            if ($order->carrier_reference !== '') {
                throw new \RuntimeException('database down');
            }
        });

        $this->postJson("{$url}/register", $this->registration())->assertStatus(500)->assertJsonPath('code', 'go_not_stored')
            ->assertJsonPath('message', 'GO! heeft de zending aangemeld (vrachtbrief 444), maar opslaan is mislukt. Meld niet opnieuw aan: noteer de vrachtbrief en neem contact op met de beheerder.');
        $this->postJson("{$url}/register", $this->registration())->assertConflict()->assertJsonPath('code', 'go_pending');
        Http::assertSentCount(1);
    }

    public function test_an_unconfirmed_attempt_needs_a_confirmation_before_go_is_called_again(): void
    {
        Storage::fake('local');
        $this->at('2026-12-18 09:00:00');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        $url = "/api/purchasing/transport-orders/{$id}/go";
        DB::table('shipment_transport_orders')->where('id', $id)->update(['carrier_status' => 'aanmelden']);
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::response(['hwbNumber' => '888'])]);

        $this->postJson("{$url}/register", $this->registration())->assertConflict()->assertJsonPath('code', 'go_pending');
        Http::assertNothingSent();
        $this->postJson("{$url}/register", $this->registration(['confirm_pending' => true]))->assertOk()->assertJsonPath('reference', '888');
    }

    public function test_an_unclear_answer_of_go_keeps_the_mark(): void
    {
        $this->at('2026-12-18 09:00:00');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        $url = "/api/purchasing/transport-orders/{$id}/go";
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::sequence()
            ->push(['message' => 'Service unavailable'], 503)
            ->push(['hwbNumber' => ''])]);

        // GO! may have booked on a 5xx: the next attempt asks first and sends nothing.
        $this->postJson("{$url}/register", $this->registration())->assertUnprocessable();
        $this->postJson("{$url}/register", $this->registration())->assertConflict()->assertJsonPath('code', 'go_pending');
        Http::assertSentCount(1);

        // Also an answer without waybill keeps the mark.
        $this->postJson("{$url}/register", $this->registration(['confirm_pending' => true]))->assertUnprocessable();
        $this->postJson("{$url}/register", $this->registration())->assertConflict()->assertJsonPath('code', 'go_pending');
        Http::assertSentCount(2);
    }

    public function test_a_collo_above_the_limits_needs_a_confirmation(): void
    {
        $this->at('2026-12-18 09:00:00');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        $this->putJson("/api/purchasing/transport-orders/{$id}/units", ['units' => [
            ['kind' => 'colli', 'quantity' => 1, 'length_mm' => 1500, 'width_mm' => 600, 'height_mm' => 500, 'weight_grams' => 20000],
        ]])->assertOk()->assertJsonPath('warnings.0.message', 'Collo 1: gordelmaat 370 cm, max 300 cm.');
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::response(['hwbNumber' => '999', 'hwbOrPackageLabel' => ''])]);

        $this->postJson("/api/purchasing/transport-orders/{$id}/go/register", $this->registration())->assertConflict()->assertJsonPath('code', 'go_oversize');
        Http::assertNothingSent();
        $this->postJson("/api/purchasing/transport-orders/{$id}/go/register", $this->registration(['confirm_oversize' => true]))->assertOk()
            ->assertJsonPath('reference', '999')->assertJsonPath('has_label', false);
        $this->getJson("/api/purchasing/transport-orders/{$id}/go/label")->assertNotFound();
    }

    public function test_cancelling_works_until_two_hours_before_pickup(): void
    {
        $this->at('2026-12-18 09:00:00');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        $url = "/api/purchasing/transport-orders/{$id}/go";
        $this->postJson("{$url}/cancel")->assertUnprocessable();
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::response(['hwbNumber' => '555']), GoClient::TEST.GoClient::STATUS_PATH => Http::response([])]);
        $this->postJson("{$url}/register", $this->registration(['pickup_on' => '2026-12-18', 'pickup_from' => '12:00', 'pickup_to' => '16:00']))->assertOk();

        $this->at('2026-12-18 10:30:00');
        $this->postJson("{$url}/cancel")->assertConflict();

        $this->at('2026-12-18 09:30:00');
        $this->postJson("{$url}/cancel")->assertOk()->assertJsonPath('status', 'geannuleerd')->assertJsonPath('cancellable', false);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), GoClient::STATUS_PATH) && $request['hwbNumber'] === '555' && $request['orderStatus'] === 'Cancelled');
    }

    public function test_another_organisation_finds_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('shipment_transport_orders')->where('id', $id)->update(['tenant_id' => $other->id]);

        $this->getJson("/api/purchasing/transport-orders/{$id}/go")->assertNotFound();
        $this->postJson("/api/purchasing/transport-orders/{$id}/go/register", $this->registration())->assertNotFound();
        $this->postJson("/api/purchasing/transport-orders/{$id}/go/cancel")->assertNotFound();
        $this->getJson("/api/purchasing/transport-orders/{$id}/go/label")->assertNotFound();
    }

    public function test_the_hourly_round_follows_go_and_moves_the_sales_shipment(): void
    {
        $this->at('2026-12-18 09:00:00');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        $tracking = GoClient::TEST.sprintf(GoClient::TRACKING_PATH, '777');
        Http::fake([
            GoClient::TEST.GoClient::CREATE_PATH => Http::response(['hwbNumber' => '777']),
            $tracking => Http::sequence()
                ->push(['statuses' => [['statusCode' => 'REL', 'statusDescription' => 'Order released']]])
                ->push(['statuses' => [['statusCode' => 'PU', 'statusDescription' => 'Picked up', 'timestamp' => '2026-12-21T14:05:00+01:00']]])
                ->push(['statuses' => [['statusCode' => 'DL', 'statusDescription' => 'Delivered']]]),
        ]);
        $this->postJson("/api/purchasing/transport-orders/{$id}/go/register", $this->registration())->assertOk();
        $shipmentId = DB::table('shipment_transport_orders')->where('id', $id)->value('sales_shipment_id');

        // An unknown status keeps "aangemeld" but shows GO!'s text.
        $this->assertSame(0, app(GoTracking::class)->poll());
        $this->getJson("/api/purchasing/transport-orders/{$id}/go")->assertJsonPath('status', 'aangemeld')->assertJsonPath('status_text', 'Order released');

        $this->assertSame(1, app(GoTracking::class)->poll());
        $this->getJson("/api/purchasing/transport-orders/{$id}/go")->assertJsonPath('status', 'opgehaald');
        $shipment = DB::table('sales_shipments')->where('id', $shipmentId)->first(['status', 'tracking_url']);
        $this->assertNotNull($shipment);
        $this->assertSame('onderweg', $shipment->status);
        $this->assertSame(GoShipments::trackingUrl('777'), $shipment->tracking_url);

        $this->assertSame(1, app(GoTracking::class)->poll());
        $this->assertSame('afgeleverd', DB::table('sales_shipments')->where('id', $shipmentId)->value('status'));

        // Delivered is final: GO! is no longer asked.
        $this->assertSame(0, app(GoTracking::class)->poll());
        Http::assertSentCount(4);
    }

    public function test_a_status_is_not_stored_when_the_sales_shipment_cannot_follow(): void
    {
        $this->at('2026-12-18 09:00:00');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        Http::fake([
            GoClient::TEST.GoClient::CREATE_PATH => Http::response(['hwbNumber' => '779']),
            GoClient::TEST.sprintf(GoClient::TRACKING_PATH, '779') => Http::response(['statuses' => [['statusCode' => 'DL', 'statusDescription' => 'Delivered']]]),
        ]);
        $this->postJson("/api/purchasing/transport-orders/{$id}/go/register", $this->registration())->assertOk();
        $shipmentId = DB::table('shipment_transport_orders')->where('id', $id)->value('sales_shipment_id');
        $failing = new class
        {
            public bool $on = true;
        };
        SalesShipment::saving(static function () use ($failing): void {
            if ($failing->on) {
                throw new \RuntimeException('shipment could not be saved');
            }
        });

        // The failure is reported, the round goes on and "afgeleverd" is not stored, so the next round tries again.
        $this->assertSame(0, app(GoTracking::class)->poll());
        $this->getJson("/api/purchasing/transport-orders/{$id}/go")->assertJsonPath('status', 'aangemeld');

        $failing->on = false;
        $this->assertSame(1, app(GoTracking::class)->poll());
        $this->getJson("/api/purchasing/transport-orders/{$id}/go")->assertJsonPath('status', 'afgeleverd');
        $this->assertSame('afgeleverd', DB::table('sales_shipments')->where('id', $shipmentId)->value('status'));
    }

    public function test_a_refused_login_stops_the_round_and_an_unready_link_does_nothing(): void
    {
        $this->assertNull(app(GoTracking::class)->poll());
        $this->at('2026-12-18 09:00:00');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->goOrder();
        Http::fake([GoClient::TEST.GoClient::CREATE_PATH => Http::response(['hwbNumber' => '888']), GoClient::TEST.'/external/api/*' => Http::response([], 401)]);
        $this->postJson("/api/purchasing/transport-orders/{$id}/go/register", $this->registration())->assertOk();

        $this->assertSame(0, app(GoTracking::class)->poll());
        $this->getJson("/api/purchasing/transport-orders/{$id}/go")->assertJsonPath('status', 'aangemeld');
    }

    public function test_go_words_map_to_a_status(): void
    {
        $this->assertSame('opgehaald', GoTracking::map('PU Shipment picked up'));
        $this->assertSame('onderweg', GoTracking::map('In transit to hub'));
        $this->assertSame('afgeleverd', GoTracking::map('Zugestellt'));
        $this->assertSame('probleem', GoTracking::map('Not delivered: address unknown'));
        $this->assertNull(GoTracking::map('Order released'));
        // Never "afgeleverd" for a failed or pending delivery, and no short word inside another word.
        $this->assertSame('probleem', GoTracking::map('Undelivered - consignee absent'));
        $this->assertSame('probleem', GoTracking::map('Not yet delivered'));
        $this->assertSame('probleem', GoTracking::map('Niet bezorgd'));
        $this->assertSame('afgeleverd', GoTracking::map('POD received'));
        $this->assertNull(GoTracking::map('Podium order'));
        $this->assertSame('probleem', GoTracking::map('Fehlzustellung'));
        $this->assertSame('probleem', GoTracking::map('Not picked up: closed'));
        $this->assertNull(GoTracking::map('Not yet picked up'));
        $this->assertNull(GoTracking::map('Nog niet opgehaald'));
        $this->assertSame('onderweg', GoTracking::map('Nog onderweg'));
        $this->assertSame('opgehaald', GoTracking::map('Picked up'));
    }

    public function test_a_written_address_is_split_for_go(): void
    {
        $this->assertSame(
            ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1a', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL', 'phone' => '06', 'email' => ''],
            AddressText::parse("Dorpsstraat 1a\n8071 AA Nunspeet", 'Jan Tuin', '06'),
        );
    }
}
