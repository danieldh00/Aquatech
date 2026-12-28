<?php

namespace Tests\Feature\Domains\Orderpick;

use App\Domains\Articles\Article;
use App\Domains\Orderpick\Dpd\DpdClient;
use App\Domains\Orderpick\Dpd\DpdSettings;
use App\Domains\Orderpick\Shipment;
use App\Domains\Orderpick\ShippingLabels;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * DPD (ADR 0056): the connection in Beheer > Koppelingen (never the password back) and the label of a shipment,
 * made once at DPD and printed again from storage.
 */
final class DpdLabelTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private const string LABEL = '%PDF-1.4 label';

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function connection(array $extra = []): array
    {
        return [
            'enabled' => true, 'test' => true, 'delis_id' => 'abc123', 'password' => 'geheim-wachtwoord', 'depot' => '0522',
            'sender' => ['name' => 'AquaTech Service', 'street' => 'Industrieweg 12 A', 'postcode' => '8071 AB', 'city' => 'Nunspeet', 'phone' => '', 'email' => 'info@example.nl'],
            ...$extra,
        ];
    }

    private function fakeDpd(bool $accept = true): void
    {
        Http::fake([
            DpdClient::TEST.DpdClient::LOGIN_PATH => Http::response(['getAuthResponse' => ['return' => ['authToken' => 'tok-1', 'depot' => '0522']]]),
            DpdClient::TEST.DpdClient::STORE_PATH => $accept
                ? Http::response(['orderResult' => ['parcellabelsPDF' => base64_encode(self::LABEL), 'shipmentResponses' => [['parcelInformation' => [['parcelLabelNumber' => '05222000000001']]]]]])
                : Http::response(['orderResult' => ['shipmentResponses' => [['faults' => [['message' => 'Postcode onbekend']]]]]]),
        ]);
    }

    public function test_connection_needs_beheer(): void
    {
        $this->getJson('/api/admin/dpd')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/admin/dpd')->assertForbidden();
        $this->putJson('/api/admin/dpd', $this->connection())->assertForbidden();
    }

    public function test_connection_is_stored_without_giving_the_password_back(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/dpd')->assertOk()->assertJsonPath('dpd.ready', false)->assertJsonPath('dpd.test', true);
        $this->putJson('/api/admin/dpd', $this->connection(['depot' => '12']))->assertUnprocessable()->assertJsonValidationErrors(['depot']);

        $response = $this->putJson('/api/admin/dpd', $this->connection())->assertOk()
            ->assertJsonPath('dpd.ready', true)->assertJsonPath('dpd.password_set', true)->assertJsonPath('dpd.sender.postcode', '8071AB');
        $this->assertStringNotContainsString('geheim-wachtwoord', (string) $response->getContent());
        $this->assertStringNotContainsString('geheim-wachtwoord', (string) json_encode(DB::table('settings')->get()->all()));
        $this->assertStringNotContainsString('geheim', (string) json_encode(DB::table('audit_log')->get()->all()));

        // An empty password keeps the stored one.
        $this->putJson('/api/admin/dpd', $this->connection(['password' => '', 'enabled' => false]))->assertOk()
            ->assertJsonPath('dpd.password_set', true)->assertJsonPath('dpd.ready', false);
        $this->assertSame('geheim-wachtwoord', app(DpdSettings::class)->password());
    }

    public function test_connection_test_logs_in_at_dpd(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/dpd/test')->assertUnprocessable()->assertJsonPath('code', 'dpd_failed');
        $this->putJson('/api/admin/dpd', $this->connection())->assertOk();
        $this->fakeDpd();
        $this->postJson('/api/admin/dpd/test')->assertOk()->assertJsonPath('depot', '0522')->assertJsonPath('test', true);
        Http::assertSent(fn (Request $request): bool => $request->url() === DpdClient::TEST.DpdClient::LOGIN_PATH && $request['delisId'] === 'abc123');
    }

    public function test_label_is_made_once_and_printed_again_from_storage(): void
    {
        Storage::fake('local');
        [$order, $shipment] = $this->shippedOrder();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $path = '/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/label';
        $this->postJson($path)->assertConflict()->assertJsonPath('code', 'label_not_configured');

        app(Settings::class)->set('dpd', ['enabled' => true, 'test' => true, 'delis_id' => 'abc123', 'depot' => '0522', 'sender' => $this->connection()['sender']]);
        $this->withDpdPassword();
        $this->fakeDpd();
        $first = $this->post($path)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(self::LABEL, $first->getContent());
        $second = $this->post($path)->assertOk();
        $this->assertSame(self::LABEL, $second->getContent());
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request): bool {
            if ($request->url() !== DpdClient::TEST.DpdClient::STORE_PATH) {
                return false;
            }
            $data = $request->data();

            return data_get($data, 'storeOrders.order.0.generalShipmentData.recipient.zipCode') === '8071AA'
                && data_get($data, 'storeOrders.order.0.generalShipmentData.product') === 'B2B'
                && data_get($data, 'storeOrders.order.0.generalShipmentData.sender.houseNo') === '12 A'
                && data_get($data, 'storeOrders.order.0.parcels.0.weight') === 50;
        });
        $this->assertSame('05222000000001', DB::table('web_order_shipments')->where('id', $shipment)->value('tracking_code'));
        $stored = DB::table('web_order_shipments')->where('id', $shipment)->value('label_pdf');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('label', $stored);
        $this->getJson('/api/orderpick/orders/'.$order)->assertOk()->assertJsonPath('order.shipments.0.has_label', true)
            ->assertJsonPath('order.shipments.0.tracking_code', '05222000000001');
    }

    public function test_a_label_the_database_did_not_take_is_never_ordered_twice(): void
    {
        [$order, $shipment] = $this->shippedOrder();
        $this->actingAs(User::factory()->withRole('picker')->create());
        app(Settings::class)->set('dpd', ['enabled' => true, 'test' => true, 'delis_id' => 'abc123', 'depot' => '0522', 'sender' => $this->connection()['sender']]);
        $this->withDpdPassword();
        $this->fakeDpd();
        $path = '/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/label';
        Storage::fake('local');
        Shipment::saving(static function (): never {
            throw new \RuntimeException('database down');
        });

        $this->assertSame(self::LABEL, $this->post($path)->assertOk()->getContent());
        $this->assertSame(self::LABEL, $this->post($path)->assertOk()->getContent());
        Http::assertSentCount(2);
        $this->assertNull(DB::table('web_order_shipments')->where('id', $shipment)->value('label_pdf'));

        Shipment::flushEventListeners();
        $this->assertSame(self::LABEL, $this->post($path)->assertOk()->getContent());
        Http::assertSentCount(2);
        $this->assertSame('05222000000001', DB::table('web_order_shipments')->where('id', $shipment)->value('tracking_code'));
    }

    public function test_a_failing_parking_disk_still_hands_out_and_stores_the_label(): void
    {
        [$order, $shipment] = $this->shippedOrder();
        $this->actingAs(User::factory()->withRole('picker')->create());
        app(Settings::class)->set('dpd', ['enabled' => true, 'test' => true, 'delis_id' => 'abc123', 'depot' => '0522', 'sender' => $this->connection()['sender']]);
        $this->withDpdPassword();
        $this->fakeDpd();
        Storage::shouldReceive('disk')->andThrow(new \RuntimeException('disk full'));
        $path = '/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/label';

        $this->assertSame(self::LABEL, $this->post($path)->assertOk()->getContent());
        $this->assertSame(self::LABEL, $this->post($path)->assertOk()->getContent());
        Http::assertSentCount(2);
        $this->assertSame('05222000000001', DB::table('web_order_shipments')->where('id', $shipment)->value('tracking_code'));
    }

    public function test_refusal_of_dpd_is_readable_and_stores_nothing(): void
    {
        [$order, $shipment] = $this->shippedOrder();
        app(Settings::class)->set('dpd', ['enabled' => true, 'test' => true, 'delis_id' => 'abc123', 'depot' => '0522', 'sender' => $this->connection()['sender']]);
        $this->withDpdPassword();
        $this->fakeDpd(false);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->postJson('/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/label')->assertStatus(502)
            ->assertJsonPath('code', 'label_failed')->assertJsonPath('message', 'DPD heeft de zending niet geaccepteerd: Postcode onbekend');
        $this->assertNull(DB::table('web_order_shipments')->where('id', $shipment)->value('label_pdf'));
    }

    #[TestWith(['timeout'])]
    #[TestWith(['server error'])]
    #[TestWith(['number without a label'])]
    public function test_after_a_lost_answer_a_second_parcel_needs_a_confirmation(string $answer): void
    {
        Storage::fake('local');
        [$order, $shipment] = $this->shippedOrder();
        $this->connectDpd();
        $calls = 0;
        Http::fake([
            DpdClient::TEST.DpdClient::LOGIN_PATH => Http::response(['getAuthResponse' => ['return' => ['authToken' => 'tok-1', 'depot' => '0522']]]),
            DpdClient::TEST.DpdClient::STORE_PATH => function () use (&$calls, $answer) {
                $calls++;

                return $calls > 1 ? Http::response(['orderResult' => ['parcellabelsPDF' => base64_encode(self::LABEL), 'shipmentResponses' => [['parcelInformation' => [['parcelLabelNumber' => '05222000000002']]]]]])
                    : match ($answer) {
                        'timeout' => throw new ConnectionException('cURL error 28: Operation timed out'),
                        'server error' => Http::response('', 502),
                        default => Http::response(['orderResult' => ['shipmentResponses' => [['parcelInformation' => [['parcelLabelNumber' => '05222000000001']]]]]]),
                    };
            },
        ]);
        $path = '/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/label';
        $number = DB::table('web_orders')->where('id', $order)->value('number');

        $this->postJson($path)->assertConflict()->assertJsonPath('code', 'label_pending')->assertJsonPath('reference', $number);
        $this->postJson($path)->assertConflict()->assertJsonPath('code', 'label_pending');
        $this->assertSame(1, $calls);
        $this->assertSame(self::LABEL, $this->postJson($path, ['confirm_pending' => true])->assertOk()->getContent());
        $this->assertSame(2, $calls);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_refusal_or_no_connection_can_be_tried_again_without_a_confirmation(): void
    {
        Storage::fake('local');
        [$order, $shipment] = $this->shippedOrder();
        $this->connectDpd();
        $path = '/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/label';
        $this->fakeDpd(false);
        $this->postJson($path)->assertStatus(502)->assertJsonPath('code', 'label_failed');
        $this->postJson($path)->assertStatus(502)->assertJsonPath('code', 'label_failed');
        $this->swap(Factory::class, new Factory);
        Http::clearResolvedInstances();
        Http::fake(static fn () => throw new ConnectionException('cURL error 7: Failed to connect'));
        $this->postJson($path)->assertStatus(502)->assertJsonPath('code', 'label_failed');
        $this->postJson($path)->assertStatus(502)->assertJsonPath('code', 'label_failed');
    }

    private function connectDpd(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->create());
        app(Settings::class)->set('dpd', ['enabled' => true, 'test' => true, 'delis_id' => 'abc123', 'depot' => '0522', 'sender' => $this->connection()['sender']]);
        $this->withDpdPassword();
    }

    public function test_pickup_needs_no_label(): void
    {
        [$order, $shipment] = $this->shippedOrder(['shipping_method' => 'ophalen']);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/label')->assertConflict()->assertJsonPath('code', 'label_not_needed');
        $this->postJson('/api/orderpick/orders/'.$order.'/shipments/00000000-0000-4000-8000-000000000000/label')->assertNotFound();
    }

    private function withDpdPassword(): void
    {
        $settings = app(DpdSettings::class);
        $settings->save($settings->config(), 'geheim-wachtwoord');
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array{0: string, 1: string}
     */
    private function shippedOrder(array $fields = []): array
    {
        $article = $this->shopArticle('SPR-1', 1000, ['weight_grams' => 250]);
        $this->actingAs(User::factory()->staff()->create());
        $this->receive($article, '5');
        $this->assertInstanceOf(Article::class, $article);
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], $fields);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $shipment = $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0])
            ->assertCreated()->json('shipment.id');
        $this->assertIsString($shipment);

        return [$order, $shipment];
    }

    public function test_hourly_sweep_stores_a_parked_label_and_removes_leftovers(): void
    {
        [$order, $shipment] = $this->shippedOrder();
        $this->actingAs(User::factory()->withRole('picker')->create());
        app(Settings::class)->set('dpd', ['enabled' => true, 'test' => true, 'delis_id' => 'abc123', 'depot' => '0522', 'sender' => $this->connection()['sender']]);
        $this->withDpdPassword();
        $this->fakeDpd();
        Storage::fake('local');
        Storage::disk('local')->put('orderpick-labels/00000000-0000-4000-8000-000000000000', 'leftover');
        Shipment::saving(static function (): never {
            throw new \RuntimeException('database down');
        });
        $this->post('/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/label')->assertOk();
        Shipment::flushEventListeners();

        $this->assertSame(2, app(ShippingLabels::class)->sweepParked());
        $this->assertSame([], Storage::disk('local')->files('orderpick-labels'));
        $this->assertSame('05222000000001', DB::table('web_order_shipments')->where('id', $shipment)->value('tracking_code'));
        $this->assertSame(self::LABEL, $this->post('/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/label')->assertOk()->getContent());
        Http::assertSentCount(2);
    }

    public function test_the_weight_counts_an_archived_article_and_the_lock_outlives_a_slow_carrier(): void
    {
        Storage::fake('local');
        [$order, $shipment] = $this->shippedOrder();
        Article::query()->where('code', 'SPR-1')->update(['archived_at' => now(), 'sale_price_cents' => null, 'weight_grams' => 700]);
        app(Settings::class)->set('dpd', ['enabled' => true, 'test' => true, 'delis_id' => 'abc123', 'depot' => '0522', 'sender' => $this->connection()['sender']]);
        $this->withDpdPassword();
        $this->fakeDpd();

        $this->post('/api/orderpick/orders/'.$order.'/shipments/'.$shipment.'/label')->assertOk();

        Http::assertSent(static fn (Request $request): bool => data_get($request->data(), 'storeOrders.order.0.parcels.0.weight') === 140);
        $this->assertGreaterThan(DpdClient::MAX_SECONDS, ShippingLabels::LOCK_SECONDS);
    }
}
