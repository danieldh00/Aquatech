<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Dashboard\OpenTasks;
use App\Domains\Purchasing\DeliveryLocations\DeliveryLocation;
use App\Domains\Purchasing\Listeners\PrepareSupplierOrders;
use App\Domains\Purchasing\Mail\PurchaseOrderMail;
use App\Domains\Purchasing\Parcels\FollowParcelsJob;
use App\Domains\Purchasing\Parcels\Parcel;
use App\Domains\Purchasing\Parcels\ParcelTracking;
use App\Domains\Purchasing\Parcels\SeventeenTrackClient;
use App\Domains\Purchasing\Parcels\SeventeenTrackSettings;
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
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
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

    /** What the carrier says, as 17TRACK gives it. */
    private function news(Parcel $parcel, string $status, ?string $from = null, ?string $to = null): void
    {
        app(ParcelTracking::class)->apply($parcel, ['latest_status' => ['status' => $status, 'sub_status' => $status.'_Other'], 'milestone' => [],
            'time_metrics' => ['estimated_delivery_date' => ['source' => $from === null ? null : 'Official', 'from' => $from, 'to' => $to ?? $from]]]);
    }

    /** @return array{heading: string, steps: list<array{label: string, done: bool}>, reached: int, pickup: bool, lines: list<array{name: string, qty: string}>} the one block the customer sees */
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
        $this->assertStringNotContainsString('{invullink}', $mail, 'only for a customer order');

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
        $this->news($parcel, 'InfoReceived', '2027-01-07');
        $this->assertSees($order, 'Verwachte levering: do 7 januari', 1);
        $this->news($parcel, 'InTransit', '2027-01-07T10:00:00+01:00', '2027-01-07T12:00:00+01:00');
        $this->assertSees($order, 'Verwachte levering: do 7 januari, tussen 10:00 en 12:00', 2);
        $this->news($parcel, 'OutForDelivery', '2027-01-04');
        $this->assertSees($order, 'Wordt vandaag bezorgd', 2);
        $this->news($parcel, 'Delivered');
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
        $this->news($first, 'InTransit', '2027-01-06');
        $this->assertSees($order, 'Levertijd volgt', 2);
        $this->news($second, 'InTransit', '2027-01-08');
        $this->assertSees($order, 'Verwachte levering: vr 8 januari', 2);
        $this->news($first, 'Delivered');
        $this->assertSees($order, 'Verwachte levering: vr 8 januari', 2);
        $this->news($second, 'Exception', '2027-01-08');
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
        $this->news($parcel, 'InTransit', '2027-01-07');
        $this->assertSees($order, 'Verwachte levering: ma 11 januari', 2);
        $this->news($parcel, 'Delivered');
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
        $this->news($this->parcel($order, ['link' => self::DHL]), 'Delivered');
        $this->assertSees($order, 'Bezorgd', 3);
        $order->forceFill(['status' => PurchaseOrder::PARTLY_RECEIVED])->save();
        $this->assertSees($order, 'Levertijd volgt', 2);
    }

    public function test_an_order_that_is_picked_up_ends_with_ready(): void
    {
        $this->location('Werkplaats', 1);
        $order = $this->ordered('ophalen');
        $this->news($this->parcel($order, ['link' => self::DHL]), 'InTransit', '2027-01-07');
        $this->assertSees($order, 'Verwacht klaar: vr 8 januari', 2);
    }

    public function test_another_address_is_never_delivered_by_itself(): void
    {
        $order = $this->concept();
        $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => 'anders', 'address' => ['name' => 'Expediteur', 'street' => 'Haven 2', 'postcode' => '6711AB', 'city' => 'Ede', 'country' => 'NL']])->assertOk();
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $parcel = $this->parcel($order, ['link' => self::DHL]);
        $this->news($parcel, 'InTransit', '2027-01-07');
        $this->assertSees($order, 'Levertijd volgt', 2);
        $this->news($parcel, 'Delivered');
        $this->assertSees($order, 'Levertijd volgt', 2);
        $this->putJson("/api/purchasing/orders/{$order->id}/parcels/{$parcel->id}", $this->input(['link' => self::DHL, 'status' => 'bezorgd']))->assertOk();
        $this->assertSees($order, 'Bezorgd', 3);
    }

    public function test_another_address_that_is_the_address_of_the_customer_counts_as_direct(): void
    {
        $order = $this->concept();
        $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => 'anders', 'address' => ['name' => 'J. Tuin', 'street' => 'dorpsstraat 1', 'postcode' => '8071 aa', 'city' => 'NUNSPEET', 'country' => 'NL']])->assertOk();
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $this->news($this->parcel($order, ['link' => self::DHL]), 'Delivered');
        $this->assertSees($order, 'Bezorgd', 3);
    }

    public function test_nothing_of_the_carrier_or_the_supplier_reaches_the_customer(): void
    {
        $this->location('Geheimeloods', 1);
        $order = $this->concept();
        $this->putJson("/api/purchasing/orders/{$order->id}/delivery", ['kind' => 'magazijn'])->assertOk();
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $this->news($this->parcel($order, ['link' => self::DHL]), 'InTransit', '2027-01-07');
        WebOrder::query()->whereKey($order->web_order_id)->update(['guest_token_hash' => hash('sha256', 'gast-token')]);
        $web = WebOrder::query()->findOrFail($order->web_order_id);
        $text = json_encode(app(OrderDeliveries::class)->of($web), JSON_THROW_ON_ERROR);
        foreach (['dhl', 'JD0146', 'http', 'Geheimeloods', 'Pompe', $order->number, $order->id, 'InTransit', 'Italia'] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, $text);
        }
        $this->assertSame(['steps', 'reached', 'expected_on', 'window', 'today', 'sent', 'pickup', 'lines'], array_keys(app(OrderDeliveries::class)->of($web)[0]));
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
        $this->news($parcel, 'InTransit', '2027-01-07');
        // Another number starts again; the same number keeps what is known.
        $this->putJson("{$url}/{$parcel->id}", $this->input(['link' => self::DHL, 'expected_on' => '2027-01-09']))->assertOk()->assertJsonPath('parcels.0.status', 'onderweg');
        $this->putJson("{$url}/{$parcel->id}", $this->input(['number' => '1234567890', 'carrier' => 'dhl-express']))->assertOk()->assertJsonPath('parcels.0.status', '')->assertJsonPath('parcels.0.expected_on', null);
        $other = $this->ordered();
        $this->putJson("/api/purchasing/orders/{$other->id}/parcels/{$parcel->id}", $this->input(['number' => '1234567890']))->assertNotFound();
        $this->deleteJson("{$url}/{$parcel->id}")->assertOk()->assertJsonCount(0, 'parcels');
    }

    // 17TRACK.

    public function test_a_round_registers_once_and_sends_only_number_and_carrier(): void
    {
        Queue::fake();
        $order = $this->ordered();
        $parcel = $this->parcel($order, ['link' => 'https://mydhl.express.dhl/nl/nl/tracking.html#/results?id=1234567890']);
        app(ParcelTracking::class)->round();
        Http::assertNothingSent();
        $this->putJson('/api/admin/seventeen-track', ['key' => 'SLEUTEL-17'])->assertOk()->assertExactJson(['key_set' => true]);
        $this->assertStringNotContainsString('SLEUTEL-17', json_encode(DB::table('settings')->get(), JSON_THROW_ON_ERROR));
        $accepted = ['number' => '1234567890', 'track_info' => ['latest_status' => ['status' => 'InTransit', 'sub_status' => 'InTransit_PickedUp'], 'time_metrics' => ['estimated_delivery_date' => ['source' => 'Official', 'from' => '2027-01-07', 'to' => '2027-01-07']]]];
        Http::fake([SeventeenTrackClient::BASE.'/*' => Http::response(['code' => 0, 'data' => ['accepted' => [$accepted], 'rejected' => []]])]);
        app(ParcelTracking::class)->round();
        app(ParcelTracking::class)->round();
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('17token', 'SLEUTEL-17') && $request->data() === [['number' => '1234567890', 'carrier' => 100001]]);
        $this->assertSame(['onderweg', '2027-01-07'], [$parcel->refresh()->status, $parcel->expected_on?->toDateString()]);
        $this->news($parcel, 'Delivered');
        app(ParcelTracking::class)->round();
        Http::assertSentCount(3);
    }

    public function test_an_unknown_carrier_or_a_refused_key_is_shown_to_staff(): void
    {
        app(SeventeenTrackSettings::class)->save('SLEUTEL-17');
        $order = $this->ordered();
        Queue::fake();
        $parcel = $this->parcel($order, ['number' => 'AB12345678']);
        Queue::assertPushed(FollowParcelsJob::class);
        Http::fakeSequence(SeventeenTrackClient::BASE.'/*')
            ->push(['code' => 0, 'data' => ['accepted' => [], 'rejected' => [['number' => 'AB12345678', 'error' => ['code' => SeventeenTrackClient::CARRIER_UNKNOWN, 'message' => 'x']]]]])
            ->push(['code' => 0, 'data' => ['errors' => [['code' => -18010002, 'message' => 'Invalid key']]]], 401);
        app(ParcelTracking::class)->round();
        $this->assertSame('vervoerder', $parcel->refresh()->error);
        $this->postJson('/api/admin/seventeen-track/test')->assertUnprocessable()->assertJsonPath('code', 'sleutel');
        $keys = array_column(app(OpenTasks::class)->for($this->stockUser()), 'count', 'key');
        $this->assertSame(1, $keys['levering-controleren'] ?? null);
    }

    public function test_news_about_a_number_that_staff_just_changed_is_dropped_and_a_failed_round_keeps_refusals(): void
    {
        app(SeventeenTrackSettings::class)->save('SLEUTEL-17');
        Queue::fake();
        $order = $this->ordered();
        $parcel = $this->parcel($order, ['number' => 'AB12345678']);
        $refused = $this->parcel($order, ['number' => 'CD12345678']);
        $refused->forceFill(['error' => 'geweigerd'])->save();
        $parcel->forceFill(['registered_at' => now()])->save();
        Http::fake([SeventeenTrackClient::BASE.'/*' => function () use ($parcel) {
            // Staff saves another number while the question is out.
            Parcel::query()->whereKey($parcel->id)->update(['number' => 'EF12345678', 'registered_at' => null]);

            return Http::response(['code' => 0, 'data' => ['accepted' => [['number' => 'AB12345678', 'track_info' => ['latest_status' => ['status' => 'Delivered']]]], 'rejected' => []]]);
        }]);
        app(ParcelTracking::class)->round();
        $this->assertSame(['EF12345678', '', null], [$parcel->refresh()->number, $parcel->status, $parcel->registered_at]);

        Http::swap(new HttpFactory);
        Http::fake([SeventeenTrackClient::BASE.'/*' => Http::response(['code' => 0, 'data' => ['errors' => [['code' => -18010002, 'message' => 'Invalid key']]]], 401)]);
        app(ParcelTracking::class)->round();
        $this->assertSame(['sleutel', 'geweigerd'], [$parcel->refresh()->error, $refused->refresh()->error]);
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
        $this->postJson(self::PAGE, ['links' => [self::DHL, 'https://tracking.dpd.de/parcel/05212345678901']], ['X-Tracking-Token' => $token])->assertOk()->assertExactJson(['ok' => true]);
        // The same again and one more later: only the new one is added, and the answer does not tell.
        $this->postJson(self::PAGE, ['links' => [self::DHL]], ['X-Tracking-Token' => $token])->assertOk()->assertExactJson(['ok' => true]);
        $this->postJson(self::PAGE, ['links' => ['https://www.ups.com/track?tracknum=1Z999AA10123456784']], ['X-Tracking-Token' => $token])->assertOk();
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
            $answers[] = [$this->getJson(self::PAGE, ['X-Tracking-Token' => $given])->assertNotFound()->json(), $this->postJson(self::PAGE, ['links' => ['x']], ['X-Tracking-Token' => $given])->assertNotFound()->json()];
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
        $this->postJson(self::PAGE, ['links' => $links], ['X-Tracking-Token' => $token])->assertUnprocessable();
        $this->assertSame(0, Parcel::query()->count());
    }

    public function test_sending_has_a_limit_per_visitor_and_per_order(): void
    {
        $order = $this->concept();
        $token = $this->mailed($order);
        for ($round = 0; $round < 2; $round++) {
            $links = array_map(static fn (int $number): string => 'https://www.ups.com/track?tracknum=1Z999AA1'.$round.'0123456'.$number, range(10, 19));
            $this->postJson(self::PAGE, ['links' => $links], ['X-Tracking-Token' => $token])->assertOk();
        }
        $this->postJson(self::PAGE, ['links' => [self::DHL]], ['X-Tracking-Token' => $token])->assertConflict()->assertJsonPath('code', 'too_many');
        $this->assertSame(Parcel::MAX_PER_ORDER, Parcel::query()->count());
        for ($try = 0; $try < 3; $try++) {
            $this->postJson(self::PAGE, ['links' => [self::DHL]], ['X-Tracking-Token' => 'x'])->assertNotFound();
        }
        $this->postJson(self::PAGE, ['links' => [self::DHL]], ['X-Tracking-Token' => $token])->assertTooManyRequests();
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
