<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Dashboard\OpenTasks;
use App\Domains\Purchasing\DeliveryLocations\DeliveryLocation;
use App\Domains\Purchasing\Listeners\PrepareSupplierOrders;
use App\Domains\Purchasing\Mail\PurchaseOrderMail;
use App\Domains\Purchasing\Parcels\CarrierError;
use App\Domains\Purchasing\Parcels\CarrierNews;
use App\Domains\Purchasing\Parcels\DhlEcommerceClient;
use App\Domains\Purchasing\Parcels\DhlSettings;
use App\Domains\Purchasing\Parcels\DhlUnifiedClient;
use App\Domains\Purchasing\Parcels\FollowParcelsJob;
use App\Domains\Purchasing\Parcels\Parcel;
use App\Domains\Purchasing\Parcels\ParcelTracking;
use App\Domains\Purchasing\Parcels\SupplierTrackingNoticeMail;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Settings\Settings;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\Orders\OrderConfirmationMail;
use App\Domains\Webshop\Orders\OrderConfirmations;
use App\Domains\Webshop\Orders\OrderDeliveries;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPlaced;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use App\Domains\Webshop\Storefront\Models\OrderDeliveryBlock;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Supplier deliveries of a customer order: our delivery locations (Melding: TAK-0651), the parcels and what the customer
 * sees of them (TAK-0649), and the page where the supplier enters its links (TAK-0650).
 */
final class SupplierDeliveryTrackingTest extends TestCase
{
    use CustomerOrderHelpers, PurchasingTestHelpers, RefreshDatabase, WebshopOn;

    private const string DHL = 'https://www.dhl.com/it-en/home/tracking.html?tracking-id=JD014600006281230704';

    private const string PAGE = '/api/public/tracking';

    private Supplier $supplier;

    private string $articleId;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        Sleep::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-04 10:00', 'Europe/Amsterdam'));
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech Service', 'address' => "Industrieweg 5\n8071 AB Nunspeet", 'email' => 'info@aquatech.test']);
        $this->stockUser();
        $this->supplier = $this->supplier('Pompe Italia');
        $this->supplier->forceFill(['order_email' => 'ordini@pompe.test', 'language' => 'en'])->save();
        $this->articleId = $this->article('A-1');
        $this->link($this->articleId, [[$this->supplier, 250]]);
        $this->supplierDelivers($this->articleId);
    }

    /** A customer order with its purchase order, already ordered. */
    private function ordered(string $shipping = 'dpd'): PurchaseOrder
    {
        $order = $this->concept($shipping);
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();

        return $order->refresh();
    }

    private function concept(string $shipping = 'dpd'): PurchaseOrder
    {
        $webOrderId = $this->webOrder([[$this->articleId, 2]], $shipping);
        app(PrepareSupplierOrders::class)->handle(new WebOrderPlaced($webOrderId));

        return PurchaseOrder::query()->where('web_order_id', $webOrderId)->sole();
    }

    /** @param  array<string, mixed>  $fields */
    private function location(string $name, int $extraDays = 0, array $fields = []): string
    {
        $this->postJson('/api/admin/delivery-locations', ['name' => $name, 'street' => $name.'straat 1', 'postcode' => '8071 zz', 'city' => 'Nunspeet', 'country' => 'nl', 'contact_name' => '', 'contact_phone' => '',
            'extra_work_days' => $extraDays, 'is_default' => false, ...$fields])->assertCreated();

        return DeliveryLocation::query()->where('name', $name)->sole()->id;
    }

    /** @param  array<string, mixed>  $fields */
    private function parcel(PurchaseOrder $order, array $fields = []): Parcel
    {
        $this->postJson("/api/purchasing/orders/{$order->id}/parcels", $this->input($fields))->assertCreated();

        return Parcel::query()->where('order_id', $order->id)->orderByDesc('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function input(array $fields): array
    {
        return ['link' => '', 'number' => '', 'carrier' => '', 'status' => null, 'expected_on' => null, ...$fields];
    }

    /** What the carrier says. */
    private function news(Parcel $parcel, string $status, ?string $from = null, ?string $to = null): void
    {
        app(ParcelTracking::class)->apply($parcel, new CarrierNews($status, 'NIEUWSCODE', ! in_array($status, ['aangemeld', 'probleem'], true), ...CarrierNews::window($from, $to)));
    }

    /** @return array{heading: string, steps: list<array{label: string, done: bool}>, reached: int, pickup: bool, credit: string, lines: list<array{name: string, qty: string}>} the one block the customer sees */
    private function customerSees(PurchaseOrder $order): array
    {
        $blocks = OrderDeliveryBlock::of(app(OrderDeliveries::class)->of(WebOrder::query()->findOrFail($order->web_order_id)));
        $this->assertCount(1, $blocks);

        return $blocks[0];
    }

    private function assertSees(PurchaseOrder $order, string $heading, int $reached): void
    {
        $block = $this->customerSees($order);
        $this->assertSame([$heading, $reached], [$block['heading'], $block['reached']]);
    }

    // Our own delivery locations (TAK-0651).

    public function test_locations_have_one_default_and_the_rules_of_the_list(): void
    {
        $first = $this->location('Werkplaats');
        $second = $this->location('Opslag', 1, ['contact_name' => 'Kees', 'contact_phone' => '0341 000000']);
        $this->getJson('/api/purchasing/delivery-locations')->assertOk()->assertJsonPath('locations.0.name', 'Werkplaats')->assertJsonPath('locations.0.is_default', true)->assertJsonPath('locations.1.postcode', '8071 ZZ');
        $this->postJson('/api/admin/delivery-locations', ['name' => 'opslag', 'street' => 'X 1', 'postcode' => '', 'city' => 'Y', 'country' => 'NL', 'contact_name' => '', 'contact_phone' => '', 'extra_work_days' => 0, 'is_default' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/admin/delivery-locations', ['name' => 'Z', 'extra_work_days' => -1])->assertUnprocessable()->assertJsonValidationErrors(['street', 'extra_work_days']);
        $this->deleteJson("/api/admin/delivery-locations/{$first}")->assertConflict()->assertJsonPath('code', 'is_default');
        $this->putJson("/api/admin/delivery-locations/{$second}", ['name' => 'Opslag', 'street' => 'Loods 2', 'postcode' => '', 'city' => 'Ede', 'country' => 'NL', 'contact_name' => 'Kees', 'contact_phone' => '', 'extra_work_days' => 1, 'is_default' => true])
            ->assertOk()->assertJsonPath('locations.0.name', 'Opslag')->assertJsonPath('locations.1.is_default', false);
        $this->deleteJson("/api/admin/delivery-locations/{$first}")->assertOk()->assertJsonCount(1, 'locations');
    }

    public function test_a_stock_order_goes_to_the_location_of_its_supplier_and_can_be_changed(): void
    {
        $this->location('Werkplaats');
        $storage = $this->location('Opslag', 1, ['contact_name' => 'Kees', 'contact_phone' => '0341 000000']);
        $this->putJson("/api/suppliers/{$this->supplier->id}", ['name' => 'Pompe Italia', 'language' => 'en', 'delivery_location_id' => $storage])->assertOk()->assertJsonPath('delivery_location_id', $storage);
        $id = $this->text($this->order($this->supplier, [['article_id' => $this->articleId, 'quantity' => '3']]), 'id');
        $this->getJson("/api/purchasing/orders/{$id}")->assertOk()->assertJsonPath('delivery.location_id', $storage)->assertJsonPath('delivery.kind', 'magazijn');
        $mail = $this->text($this->getJson("/api/purchasing/orders/{$id}/mail")->assertOk(), 'text');
        $this->assertStringContainsString('Opslagstraat 1', $mail);
        $this->assertStringContainsString('Kees, 0341 000000', $mail);
        $this->assertStringContainsString('{invullink}', $mail, 'every order has the link of the supplier (TAK-0659)');

        $url = "/api/purchasing/orders/{$id}/delivery";
        $this->putJson($url, ['kind' => 'klant'])->assertConflict();
        $this->putJson($url, ['kind' => 'magazijn', 'location_id' => (string) Str::uuid()])->assertUnprocessable();
        $this->putJson($url, ['kind' => 'anders', 'address' => ['name' => 'Bouwplaats', 'street' => 'Veld 3', 'postcode' => '', 'city' => 'Ede', 'country' => 'NL']])->assertOk()->assertJsonPath('delivery.location_id', null);
    }

    public function test_a_location_of_another_organisation_is_not_found(): void
    {
        $location = $this->location('Werkplaats');
        $this->location('Opslag');
        $order = $this->concept();
        DB::table('delivery_locations')->where('id', $location)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => 'magazijn', 'location_id' => $location])->assertUnprocessable();
        $this->deleteJson("/api/admin/delivery-locations/{$location}")->assertNotFound();
    }

    // What the customer sees (TAK-0649).

    public function test_direct_delivery_follows_the_carrier_until_delivered(): void
    {
        $order = $this->ordered();
        $this->assertSees($order, 'Levertijd volgt', 1);
        $parcel = $this->parcel($order, ['link' => self::DHL]);
        $this->assertSame(['JD014600006281230704', 'dhl'], [$parcel->number, $parcel->carrier]);
        $this->news($parcel, 'aangemeld', '2027-01-07');
        $this->assertSees($order, 'Verwachte levering: do 7 januari', 1);
        $this->news($parcel, 'onderweg', '2027-01-07T10:00:00+01:00', '2027-01-07T12:00:00+01:00');
        $this->assertSees($order, 'Verwachte levering: do 7 januari, tussen 10:00 en 12:00', 2);
        $this->news($parcel, 'bezorging', '2027-01-04');
        $this->assertSees($order, 'Wordt vandaag bezorgd', 2);
        $this->news($parcel, 'bezorgd');
        $this->assertSees($order, 'Bezorgd', 3);
        $this->assertSame(['Besteld', 'Onderweg', 'Bezorgd'], array_column($this->customerSees($order)['steps'], 'label'));
        $this->assertSame([['name' => 'Regel 0', 'qty' => '2 st']], $this->customerSees($order)['lines']);
        Mail::assertNothingQueued();
    }

    public function test_all_parcels_count_and_a_problem_or_past_date_gives_no_date(): void
    {
        $order = $this->ordered();
        $first = $this->parcel($order, ['link' => self::DHL]);
        $second = $this->parcel($order, ['number' => '05212345678901', 'carrier' => 'dpd-de']);
        $this->news($first, 'onderweg', '2027-01-06');
        $this->assertSees($order, 'Levertijd volgt', 2);
        $this->news($second, 'onderweg', '2027-01-08');
        $this->assertSees($order, 'Verwachte levering: vr 8 januari', 2);
        $this->news($first, 'bezorgd');
        $this->assertSees($order, 'Verwachte levering: vr 8 januari', 2);
        $this->news($second, 'probleem', '2027-01-08');
        $this->assertSees($order, 'Levertijd volgt', 2);
        $this->putJson("/api/purchasing/orders/{$order->id}/parcels/{$second->id}", $this->input(['number' => '05212345678901', 'carrier' => 'dpd-de', 'status' => 'onderweg', 'expected_on' => '2027-01-11']))->assertOk();
        $this->assertSees($order, 'Verwachte levering: ma 11 januari', 2);
        $this->travelTo(CarbonImmutable::parse('2027-01-12 10:00', 'Europe/Amsterdam'));
        $this->assertSees($order, 'Levertijd volgt', 2);
    }

    public function test_via_our_own_location_delivered_means_arrived_with_us_plus_the_extra_days(): void
    {
        $this->location('Werkplaats', 2);
        $order = $this->concept();
        $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => 'magazijn'])->assertOk();
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $parcel = $this->parcel($order, ['link' => self::DHL]);
        // Thursday plus two working days skips the weekend.
        $this->news($parcel, 'onderweg', '2027-01-07');
        $this->assertSees($order, 'Verwachte levering: ma 11 januari', 2);
        $this->news($parcel, 'bezorgd');
        $this->assertSees($order, 'Verwachte levering: wo 6 januari', 3);
        $this->assertSame(['Besteld', 'Onderweg', 'Binnen bij Aquatech', 'Bezorgd'], array_column($this->customerSees($order)['steps'], 'label'));

        WebOrder::query()->whereKey($order->web_order_id)->update(['status' => WebOrder::SHIPPED]);
        $this->assertSees($order, 'Onderweg naar jou', 3);
        $shipment = new SalesShipment;
        $shipment->forceFill(['web_order_id' => $order->web_order_id, 'number' => 'LEV-1', 'status' => SalesShipment::DELIVERED, 'transport_mode' => 'eigen', 'delivered_at' => now()->addHour()])->save();
        $this->assertSees($order, 'Bezorgd', 4);

        // An article for our own stock on the same purchase order changes nothing for the customer.
        $order->lines()->firstOrFail()->replicate()->forceFill(['article_id' => $this->article('B-1'), 'code' => 'B-1', 'position' => 2])->save();
        $this->assertSees($order, 'Bezorgd', 4);
    }

    public function test_an_arrival_set_by_hand_is_not_mistaken_for_an_earlier_delivery_of_other_articles(): void
    {
        $this->location('Werkplaats', 2);
        $order = $this->concept();
        $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => 'magazijn'])->assertOk();
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        (new SalesShipment)->forceFill(['web_order_id' => $order->web_order_id, 'number' => 'LEV-1', 'status' => SalesShipment::DELIVERED, 'transport_mode' => 'eigen', 'delivered_at' => now()->subWeek()])->save();
        $this->parcel($order, ['status' => 'bezorgd']);
        // Monday by hand, plus two working days.
        $this->assertSees($order, 'Verwachte levering: wo 6 januari', 3);
    }

    public function test_after_a_partial_receipt_the_parcels_so_far_do_not_finish_the_delivery(): void
    {
        $order = $this->ordered();
        $this->news($this->parcel($order, ['link' => self::DHL]), 'bezorgd');
        $this->assertSees($order, 'Bezorgd', 3);
        $order->forceFill(['status' => PurchaseOrder::PARTLY_RECEIVED])->save();
        $this->assertSees($order, 'Levertijd volgt', 2);
    }

    public function test_an_order_that_is_picked_up_ends_with_ready(): void
    {
        $this->location('Werkplaats', 1);
        $order = $this->ordered('ophalen');
        $this->news($this->parcel($order, ['link' => self::DHL]), 'onderweg', '2027-01-07');
        $this->assertSees($order, 'Verwacht klaar: vr 8 januari', 2);
    }

    public function test_another_address_is_never_delivered_by_itself(): void
    {
        $order = $this->concept();
        $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => 'anders', 'address' => ['name' => 'Expediteur', 'street' => 'Haven 2', 'postcode' => '6711AB', 'city' => 'Ede', 'country' => 'NL']])->assertOk();
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $parcel = $this->parcel($order, ['link' => self::DHL]);
        $this->news($parcel, 'onderweg', '2027-01-07');
        $this->assertSees($order, 'Levertijd volgt', 2);
        $this->news($parcel, 'bezorgd');
        $this->assertSees($order, 'Levertijd volgt', 2);
        $this->putJson("/api/purchasing/orders/{$order->id}/parcels/{$parcel->id}", $this->input(['link' => self::DHL, 'status' => 'bezorgd']))->assertOk();
        $this->assertSees($order, 'Bezorgd', 3);
    }

    public function test_another_address_that_is_the_address_of_the_customer_counts_as_direct(): void
    {
        $order = $this->concept();
        $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => 'anders', 'address' => ['name' => 'J. Tuin', 'street' => 'dorpsstraat 1', 'postcode' => '8071 aa', 'city' => 'NUNSPEET', 'country' => 'NL']])->assertOk();
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $this->news($this->parcel($order, ['link' => self::DHL]), 'bezorgd');
        $this->assertSees($order, 'Bezorgd', 3);
    }

    public function test_nothing_of_the_carrier_or_the_supplier_reaches_the_customer(): void
    {
        $this->location('Geheimeloods', 1);
        $order = $this->concept();
        $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => 'magazijn'])->assertOk();
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $this->news($this->parcel($order, ['link' => self::DHL]), 'onderweg', '2027-01-07');
        WebOrder::query()->whereKey($order->web_order_id)->update(['guest_token_hash' => hash('sha256', 'gast-token')]);
        $web = WebOrder::query()->findOrFail($order->web_order_id);
        // The line that DHL asks for next to its data is the only place where its name may stand.
        $shown = app(OrderDeliveries::class)->of($web);
        $this->assertSame(DhlUnifiedClient::CREDIT, $shown[0]['credit']);
        $text = json_encode([[...$shown[0], 'credit' => '']], JSON_THROW_ON_ERROR);
        foreach (['dhl', 'JD0146', 'http', 'Geheimeloods', 'Pompe', $order->number, $order->id, 'NIEUWSCODE', 'Italia'] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, $text);
        }
        $this->assertSame(['steps', 'reached', 'expected_on', 'window', 'today', 'sent', 'pickup', 'credit', 'lines'], array_keys($shown[0]));
    }

    public function test_a_concept_a_cancelled_order_and_a_cancelled_customer_order_show_nothing(): void
    {
        $order = $this->concept();
        $deliveries = fn (): array => app(OrderDeliveries::class)->of(WebOrder::query()->findOrFail($order->web_order_id));
        $this->assertSame([], $deliveries());
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $this->assertCount(1, $deliveries());
        WebOrder::query()->whereKey($order->web_order_id)->update(['status' => WebOrder::CANCELLED]);
        $this->assertSame([], $deliveries());
    }

    // Parcels by staff.

    public function test_staff_enters_changes_and_removes_parcels(): void
    {
        $concept = $this->concept();
        $this->postJson("/api/purchasing/orders/{$concept->id}/parcels", $this->input(['link' => self::DHL]))->assertConflict()->assertJsonPath('code', 'status');
        $order = $this->ordered();
        $url = "/api/purchasing/orders/{$order->id}/parcels";
        $this->postJson($url, $this->input([]))->assertUnprocessable()->assertJsonValidationErrors('link');
        $this->postJson($url, $this->input(['link' => 'https://www.dhl.com/volgen']))->assertUnprocessable()->assertJsonValidationErrors('number');
        $this->postJson($url, $this->input(['link' => 'javascript:alert(1)//123456']))->assertUnprocessable()->assertJsonValidationErrors('link');
        $this->postJson($url, $this->input(['number' => '12 34', 'carrier' => 'dhl']))->assertUnprocessable()->assertJsonValidationErrors('number');
        $this->postJson($url, $this->input(['number' => '123456', 'carrier' => 'onbekend']))->assertUnprocessable()->assertJsonValidationErrors('carrier');
        $this->postJson($url, $this->input(['link' => self::DHL]))->assertCreated()->assertJsonPath('parcels.0.carrier_name', 'DHL')->assertJsonPath('parcels.0.source', 'intern');
        $this->postJson($url, $this->input(['number' => 'jd01 4600 0062 8123 0704']))->assertUnprocessable()->assertJsonValidationErrors('link');
        $parcel = Parcel::query()->sole();
        $this->news($parcel, 'onderweg', '2027-01-07');
        // Another number starts again; the same number keeps what is known.
        $this->putJson("{$url}/{$parcel->id}", $this->input(['link' => self::DHL, 'expected_on' => '2027-01-09']))->assertOk()->assertJsonPath('parcels.0.status', 'onderweg');
        $this->putJson("{$url}/{$parcel->id}", $this->input(['number' => '1234567890', 'carrier' => 'dhl-express']))->assertOk()->assertJsonPath('parcels.0.status', '')->assertJsonPath('parcels.0.expected_on', null);
        $other = $this->ordered();
        $this->putJson("/api/purchasing/orders/{$other->id}/parcels/{$parcel->id}", $this->input(['number' => '1234567890']))->assertNotFound();
        $this->deleteJson("{$url}/{$parcel->id}")->assertOk()->assertJsonCount(0, 'parcels');
    }

    // At the carrier itself.

    private const string JVGL = 'https://my.dhlecommerce.nl/home/tracktrace/JVGL0612345600000001';

    public function test_dhl_in_the_netherlands_is_asked_without_a_key_and_only_about_the_number(): void
    {
        Queue::fake();
        $parcel = $this->parcel($this->ordered(), ['link' => self::JVGL]);
        $this->assertSame(['JVGL0612345600000001', 'dhl-nl', ''], [$parcel->number, $parcel->carrier, $parcel->error]);
        Http::fake([DhlEcommerceClient::URL.'*' => Http::sequence()
            ->push('No parcel found', 404)
            ->push([['events' => [['category' => 'UNDERWAY', 'status' => 'DELIVERY_PLANNED_IN_ROUTE', 'timestamp' => '2027-01-04T10:00:00.000Z', 'plannedDeliveryTimeframe' => '2027-01-05T14:00:00.000+01:00/2027-01-05T18:00:00.000+01:00']]]])
            ->push([['events' => [], 'deliveredAt' => '2027-01-05T15:00:00.000+01:00']])]);
        $round = fn () => app(ParcelTracking::class)->round();
        $round();
        $this->assertSame(['', ''], [$parcel->refresh()->status, $parcel->error], 'Right after sending, unknown is normal.');
        $round();
        Http::assertSentCount(1);
        $this->travel(1)->hours();
        $round();
        $this->assertSame(['onderweg', '2027-01-05', '14:00', '18:00'], [$parcel->refresh()->status, $parcel->expected_on?->toDateString(), $parcel->expected_from, $parcel->expected_to]);
        $this->travel(1)->hours();
        $round();
        $this->travel(1)->hours();
        $round();
        $this->assertSame('bezorgd', $parcel->refresh()->status);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => $request->url() === DhlEcommerceClient::URL.'?key=JVGL0612345600000001' && $request->body() === '');
    }

    public function test_other_dhl_parcels_need_the_key_of_dhl(): void
    {
        Queue::fake();
        $order = $this->ordered();
        $parcel = $this->parcel($order, ['link' => 'https://mydhl.express.dhl/nl/nl/tracking.html#/results?id=1234567890']);
        app(ParcelTracking::class)->round();
        $this->assertSame('sleutel', $parcel->refresh()->error);
        $this->putJson('/api/admin/dhl-tracking', ['key' => 'SLEUTEL-DHL'])->assertOk()->assertExactJson(['key_set' => true]);
        $this->assertStringNotContainsString('SLEUTEL-DHL', json_encode(DB::table('settings')->get(), JSON_THROW_ON_ERROR));
        Http::fake([DhlUnifiedClient::URL.'*' => Http::sequence()->push([], 404)->push(['title' => 'Unauthorized'], 401)
            ->push(['shipments' => [['status' => ['statusCode' => 'transit', 'description' => 'Signed by J. Jansen'], 'estimatedTimeOfDelivery' => '2027-01-07T00:00:00+01:00']]])->push(['x' => 1], 429)]);
        $this->postJson('/api/admin/dhl-tracking/test')->assertOk();
        $this->postJson('/api/admin/dhl-tracking/test')->assertUnprocessable()->assertJsonPath('code', 'sleutel');
        $this->assertSame('', $this->customerSees($order)['credit']);
        app(ParcelTracking::class)->round();
        $this->assertSame(['onderweg', '2027-01-07', '', 'transit'], [$parcel->refresh()->status, $parcel->expected_on?->toDateString(), $parcel->error, $parcel->detail]);
        $this->assertSame('Delivered by Deutsche Post DHL Group', $this->customerSees($order)['credit'], 'DHL asks for this line next to its data.');
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('DHL-API-Key', 'SLEUTEL-DHL') && $request->url() === DhlUnifiedClient::URL.'?trackingNumber=1234567890');
        $this->travel(2)->hours();
        app(ParcelTracking::class)->round();
        $this->assertSame(['onderweg', ''], [$parcel->refresh()->status, $parcel->error], 'A full day limit says nothing about a parcel we know.');

        // DHL wants its data gone 30 days after the delivery; that it arrived stays.
        $this->news($parcel, 'bezorgd');
        $this->travel(31)->days();
        app(ParcelTracking::class)->round();
        $this->assertSame(['', '', 'bezorgd'], [$parcel->refresh()->number, $parcel->url, $parcel->status]);
    }

    public function test_the_daily_limit_of_dhl_is_never_passed(): void
    {
        app(DhlSettings::class)->save('SLEUTEL-DHL');
        Http::fake([DhlUnifiedClient::URL.'*' => Http::response([], 404)]);
        $client = app(DhlUnifiedClient::class);
        for ($question = 0; $question < DhlUnifiedClient::PER_DAY; $question++) {
            $client->news('1234567890');
        }
        $this->expectExceptionObject(new CarrierError(CarrierError::LIMIT, 'Het aantal vragen aan DHL voor vandaag is op.'));
        $client->news('1234567890');
    }

    public function test_a_parcel_that_cannot_be_followed_is_a_task_for_staff(): void
    {
        Queue::fake();
        $tasks = fn (): int => array_column(app(OpenTasks::class)->for($this->stockUser()), 'count', 'key')['levering-controleren'] ?? 0;
        $order = $this->ordered();
        $dpd = $this->parcel($order, ['link' => 'https://tracking.dpd.de/parcel/05212345678901']);
        $unknown = $this->parcel($order, ['number' => 'AB12345678']);
        Queue::assertPushed(FollowParcelsJob::class);
        $this->assertSame(['handmatig', 'vervoerder'], [$dpd->error, $unknown->error]);
        $this->assertSame(1, $tasks());
        $url = "/api/purchasing/orders/{$order->id}/parcels/";
        $this->putJson($url.$dpd->id, $this->input(['link' => $dpd->url, 'status' => 'onderweg']))->assertOk();
        $this->deleteJson($url.$unknown->id)->assertOk();
        $this->assertSame(0, $tasks());
        $this->postJson("/api/purchasing/orders/{$order->id}/parcels", $this->input(['number' => 'CID1234567']))->assertUnprocessable()->assertJsonPath('errors.number.0', 'Dit is een code uit een e-mail, geen volgnummer. Open de link: het volgnummer staat op die pagina.');

        $late = $this->parcel($order, ['link' => self::JVGL]);
        Http::fake([DhlEcommerceClient::URL.'*' => Http::response('', 404)]);
        $this->travel(25)->hours();
        app(ParcelTracking::class)->round();
        $this->assertSame('onbekend', $late->refresh()->error);
    }

    public function test_news_about_a_number_that_staff_just_changed_is_dropped(): void
    {
        Queue::fake();
        $parcel = $this->parcel($this->ordered(), ['link' => self::JVGL]);
        Http::fake([DhlEcommerceClient::URL.'*' => function () use ($parcel) {
            // Staff saves another number while the question is out.
            Parcel::query()->whereKey($parcel->id)->update(['number' => 'JVGL0612345600000002']);

            return Http::response([['events' => [], 'deliveredAt' => '2027-01-04T09:00:00+01:00']]);
        }]);
        app(ParcelTracking::class)->round();
        $this->assertSame(['JVGL0612345600000002', '', null], [$parcel->refresh()->number, $parcel->status, $parcel->registered_at]);
    }

    public function test_dhl_that_is_down_stops_the_round_and_is_shown(): void
    {
        Queue::fake();
        $order = $this->ordered();
        $this->parcel($order, ['link' => self::JVGL]);
        $this->parcel($order, ['number' => 'JVGL0612345600000002']);
        Http::fake([DhlEcommerceClient::URL.'*' => Http::response('', 503)]);
        app(ParcelTracking::class)->round();
        Http::assertSentCount(1);
        $this->assertSame(['storing', 'storing'], Parcel::query()->pluck('error')->all());
    }

    public function test_a_number_that_always_gives_an_error_does_not_hold_up_the_others(): void
    {
        Queue::fake();
        $order = $this->ordered();
        $this->parcel($order, ['link' => self::JVGL]);
        $healthy = $this->parcel($order, ['number' => 'JVGL0612345600000002']);
        Http::fake([DhlEcommerceClient::URL.'?key=JVGL0612345600000001' => Http::response('', 500), DhlEcommerceClient::URL.'*' => Http::response([['events' => [], 'deliveredAt' => '2027-01-04T09:00:00+01:00']])]);
        app(ParcelTracking::class)->round();
        app(ParcelTracking::class)->round();
        $this->assertSame('bezorgd', $healthy->refresh()->status);
    }

    public function test_dhl_data_also_goes_when_staff_closed_the_delivery_before_dhl_did(): void
    {
        Queue::fake();
        $order = $this->ordered();
        $byHand = $this->parcel($order, ['link' => self::DHL, 'status' => 'bezorgd']);
        $closed = $this->parcel($received = $this->ordered(), ['number' => 'JD014600006281230705', 'carrier' => 'dhl']);
        $netherlands = $this->parcel($received, ['link' => self::JVGL]);
        $received->forceFill(['status' => PurchaseOrder::RECEIVED, 'closed_at' => now()])->save();
        $this->travel(29)->days();
        app(ParcelTracking::class)->round();
        $this->assertNotSame('', $byHand->refresh()->number);
        $this->travel(2)->days();
        $later = $this->parcel($received, ['number' => 'JD014600006281230706', 'carrier' => 'dhl']);
        app(ParcelTracking::class)->round();
        $this->assertSame('JD014600006281230706', $later->refresh()->number);
        $this->assertSame(['', '', 'JVGL0612345600000001'], [$byHand->refresh()->number, $closed->refresh()->number, $netherlands->refresh()->number]);
    }

    // Every purchase order (TAK-0659).

    public function test_an_order_for_our_own_stock_has_parcels_and_the_link_of_the_supplier(): void
    {
        $this->location('Werkplaats');
        $id = $this->text($this->order($this->supplier, [['article_id' => $this->articleId, 'quantity' => '3']]), 'id');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        $order = PurchaseOrder::query()->findOrFail($id);
        $token = $this->mailed($order);
        app('auth')->forgetGuards();
        $this->getJson(self::PAGE, ['X-Tracking-Token' => $token])->assertOk()->assertJsonPath('number', $order->number);
        $this->postJson(self::PAGE, ['parcels' => [['link' => self::JVGL]]], ['X-Tracking-Token' => $token])->assertOk();
        $this->stockUser();
        $this->getJson("/api/purchasing/orders/{$id}")->assertOk()->assertJsonPath('parcels.0.source', 'leverancier')->assertJsonPath('tracking', ['parcels' => 1, 'status' => '', 'expected_on' => null]);
        $this->news(Parcel::query()->sole(), 'onderweg', '2027-01-07');
        $this->getJson('/api/purchasing/orders')->assertOk()->assertJsonPath('data.0.tracking', ['parcels' => 1, 'status' => 'onderweg', 'expected_on' => '2027-01-07']);
        $this->news(Parcel::query()->sole(), 'bezorgd');
        // What the carrier delivered is not received yet: only booking the receipt changes the stock.
        $this->getJson("/api/purchasing/orders/{$id}")->assertJsonPath('status', 'besteld')->assertJsonPath('lines.0.received_quantity', '0');
        $this->assertSame(0, DB::table('stock_movements')->where('article_id', $this->articleId)->count());
        $this->deleteJson("/api/purchasing/orders/{$id}/supplier-link")->assertOk()->assertJsonPath('supplier_link', null);
    }

    // The page of the supplier (TAK-0650).

    /** Mails the order and gives the token from the mail. */
    private function mailed(PurchaseOrder $order): string
    {
        $this->postJson("/api/purchasing/orders/{$order->id}/send")->assertOk();
        $text = '';
        Mail::assertQueued(PurchaseOrderMail::class, function (PurchaseOrderMail $mail) use ($order, &$text): bool {
            $text = $mail->orderId === $order->id ? $mail->text : $text;

            return true;
        });
        $this->assertSame(1, preg_match('~/app/track#t=([A-Za-z0-9_-]{32})~', $text, $match), $text);

        return $match[1] ?? '';
    }

    public function test_the_supplier_enters_links_with_the_link_from_the_mail(): void
    {
        $order = $this->concept();
        $token = $this->mailed($order);
        $this->assertNotSame($token, $order->refresh()->supplier_link_hash);
        $this->assertStringNotContainsString($token, (string) $order->supplier_link_sealed);
        app('auth')->forgetGuards();
        $shown = $this->getJson(self::PAGE, ['X-Tracking-Token' => $token])->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertExactJson(['number' => $order->number, 'company' => 'AquaTech Service']);
        $this->assertStringContainsString('no-store', (string) $shown->headers->get('Cache-Control'));
        $this->postJson(self::PAGE, ['parcels' => [['link' => self::DHL], ['link' => 'https://tracking.dpd.de/parcel/05212345678901', 'number' => null]]], ['X-Tracking-Token' => $token])->assertOk()->assertExactJson(['ok' => true]);
        // The same again and one more later: only the new one is added, and the answer does not tell.
        $this->postJson(self::PAGE, ['parcels' => [['link' => self::DHL]]], ['X-Tracking-Token' => $token])->assertOk()->assertExactJson(['ok' => true]);
        $this->postJson(self::PAGE, ['parcels' => [['link' => 'https://www.ups.com/track?tracknum=1Z999AA10123456784']]], ['X-Tracking-Token' => $token])->assertOk();
        $this->assertSame(['leverancier', 'leverancier', 'leverancier'], Parcel::query()->pluck('source')->all());
        Mail::assertQueued(SupplierTrackingNoticeMail::class, 2);
        Mail::assertQueued(SupplierTrackingNoticeMail::class, fn (SupplierTrackingNoticeMail $mail): bool => ! str_contains($mail->render(), 'dhl.com') && str_contains($mail->render(), $order->number));
    }

    public function test_every_link_that_does_not_work_gets_the_same_answer(): void
    {
        $order = $this->concept();
        $token = $this->mailed($order);
        $answers = [];
        $ask = function (string $given) use (&$answers): void {
            $answers[] = [$this->getJson(self::PAGE, ['X-Tracking-Token' => $given])->assertNotFound()->json(), $this->postJson(self::PAGE, ['parcels' => ['x']], ['X-Tracking-Token' => $given])->assertNotFound()->json()];
            $this->travel(2)->minutes();
        };
        $ask('');
        $ask(str_repeat('a', 32));
        $ask(str_repeat('a', 5000));
        $ask($token."' or 1=1");
        $ask((string) $order->refresh()->supplier_link_hash);
        $this->getJson(self::PAGE.'?t='.$token)->assertNotFound();
        $this->travel(91)->days();
        $ask($token);
        $this->travelBack();
        $this->deleteJson("/api/purchasing/orders/{$order->id}/supplier-link")->assertOk()->assertJsonPath('supplier_link', null);
        $ask($token);
        $url = $this->text($this->postJson("/api/purchasing/orders/{$order->id}/supplier-link")->assertOk(), 'supplier_link.url');
        $new = substr($url, -32);
        $this->getJson(self::PAGE, ['X-Tracking-Token' => $new])->assertOk();
        $ask($token);
        PurchaseOrder::query()->whereKey($order->id)->update(['status' => PurchaseOrder::CANCELLED]);
        $ask($new);
        $this->assertCount(1, array_unique(array_map(static fn (array $pair): string => json_encode($pair, JSON_THROW_ON_ERROR), $answers)), 'no answer tells why');
        $this->assertSame(0, Parcel::query()->count());
    }

    /** @return array<int, array{list<mixed>}> */
    public static function badLinks(): array
    {
        return [[['http://www.dhl.com/?id=123456']], [['javascript:alert(1)']], [['https://10.0.0.1/?id=123456']], [[self::DHL, '<script>']], [[]], [[['a' => 'b']]], [array_fill(0, 11, self::DHL)], [['https://dhl.com/'.str_repeat('a', 600)]]];
    }

    /** @param  list<mixed>  $links */
    #[DataProvider('badLinks')]
    public function test_an_unsafe_link_is_refused_and_nothing_is_stored(array $links): void
    {
        $token = $this->mailed($this->concept());
        $this->postJson(self::PAGE, ['parcels' => array_map(static fn (mixed $link): array => ['link' => $link], $links)], ['X-Tracking-Token' => $token])->assertUnprocessable();
        $this->assertSame(0, Parcel::query()->count());
    }

    public function test_a_link_without_a_number_asks_for_the_number(): void
    {
        $token = $this->mailed($this->concept());
        $link = 'https://secure.dhlecommerce.nl/lnk/CID1234567890';
        $send = fn (?string $number): TestResponse => $this->postJson(self::PAGE, ['parcels' => [['link' => self::DHL], ['link' => $link, 'number' => $number]]], ['X-Tracking-Token' => $token]);
        $send(null)->assertUnprocessable()->assertJsonPath('errors', ['parcels.1.number' => ['We cannot find the tracking number in this link. Please enter it here.']]);
        $send('CID1234567890')->assertUnprocessable()->assertJsonPath('errors', ['parcels.1.number' => ['This is a code from an email, not a tracking number. Open the link: the tracking number is on that page.']]);
        $send('abc')->assertUnprocessable()->assertJsonValidationErrors('parcels.1.number');
        $this->assertSame(0, Parcel::query()->count());
        $send('jvgl 0612 3456 0000 0001')->assertOk();
        $this->assertSame([self::DHL => 'JD014600006281230704', $link => 'JVGL0612345600000001'], Parcel::query()->pluck('number', 'url')->all());
        $this->assertSame('dhl-nl', Parcel::query()->where('url', $link)->sole()->carrier);
        // The same link with another number is another parcel, the same number again is not.
        $send('JVGL0612345600000002')->assertOk();
        $send('JVGL0612345600000002')->assertOk();
        $this->assertSame(3, Parcel::query()->count());
    }

    public function test_sending_has_a_limit_per_visitor_and_per_order(): void
    {
        $order = $this->concept();
        $token = $this->mailed($order);
        for ($round = 0; $round < 2; $round++) {
            $links = array_map(static fn (int $number): string => 'https://www.ups.com/track?tracknum=1Z999AA1'.$round.'0123456'.$number, range(10, 19));
            $this->postJson(self::PAGE, ['parcels' => array_map(static fn (mixed $link): array => ['link' => $link], $links)], ['X-Tracking-Token' => $token])->assertOk();
        }
        $this->postJson(self::PAGE, ['parcels' => [['link' => self::DHL]]], ['X-Tracking-Token' => $token])->assertConflict()->assertJsonPath('code', 'too_many');
        $this->assertSame(Parcel::MAX_PER_ORDER, Parcel::query()->count());
        for ($try = 0; $try < 3; $try++) {
            $this->postJson(self::PAGE, ['parcels' => [['link' => self::DHL]]], ['X-Tracking-Token' => 'x'])->assertNotFound();
        }
        $this->postJson(self::PAGE, ['parcels' => [['link' => self::DHL]]], ['X-Tracking-Token' => $token])->assertTooManyRequests();
    }

    public function test_the_order_confirmation_does_not_promise_a_message_for_these_deliveries(): void
    {
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'info@example.nl']);
        $plain = $this->article('B-1');
        foreach ([[$this->articleId, false], [$plain, true]] as [$article, $promised]) {
            $id = $this->webOrder([[$article, 1]]);
            $number = WebOrder::query()->findOrFail($id)->number;
            $this->assertTrue(app(OrderConfirmations::class)->send($id, true, false));
            Mail::assertQueued(OrderConfirmationMail::class, static function (OrderConfirmationMail $mail) use ($number, $promised): bool {
                if ($mail->number !== $number) {
                    return false;
                }
                $text = $mail->render();

                return str_contains($text, 'laten we het je weten') === $promised && str_contains($text, 'Hoe ver je levering is') !== $promised;
            });
        }
    }
}
