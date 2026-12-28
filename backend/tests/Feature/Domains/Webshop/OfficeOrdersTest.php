<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Orderpick\Shipment;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\OrderCancelledMail;
use App\Domains\Webshop\Orders\OrderConfirmationMail;
use App\Domains\Webshop\Orders\OrderNoticeMail;
use App\Domains\Webshop\Orders\UnpaidOrders;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\ShopArticleTerms;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * Sales orders at the office (Melding: TAK-0544): correct the address, see a change before saving it, tell the customer about a
 * cancelled order, send the confirmation again, order again and filter the list on period and payment.
 */
final class OfficeOrdersTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private const array ADDRESS = ['name' => 'Jan Tuin', 'company' => null, 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'];

    /** Every customer card needs an address of its own. */
    private int $customers = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->shopArticle('KOP-25', 400);
        $this->shopArticle('PIJP-32', 1000);
    }

    /** A tenant that can send mail and knows the address of its shop. */
    private function mailOn(): void
    {
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
    }

    private function admin(): User
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        return $user;
    }

    /**
     * An order entered by staff.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $fields  columns set afterwards
     */
    private function order(array $input = [], array $fields = []): string
    {
        $this->admin();
        $customer = $this->customer('particulier', ['name' => 'Jan Tuin', 'email' => ++$this->customers.'jan@example.nl', 'phone' => '0612345678', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"])->id;
        $id = $this->postJson('/api/webshop/manual-orders', [
            'customer_id' => $customer, 'shipping_method' => 'dpd', 'source' => 'telefoon', 'send_confirmation' => false,
            'lines' => [['code' => 'KOP-25', 'qty' => 2]], ...$input,
        ])->assertCreated()->json('id');
        $this->assertIsString($id);
        DB::table('web_orders')->where('id', $id)->update(['email' => 'jan@example.nl', ...$fields]);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private function details(array $address = [], string $email = 'jan@example.nl', ?string $phone = '0612345678'): array
    {
        return ['address' => [...self::ADDRESS, ...$address], 'email' => $email, 'phone' => $phone];
    }

    /** The DPD tariffs of the shop: Belgium costs more than the Netherlands. */
    private function dpdTariffs(int $belgium): void
    {
        $zone = static fn (string $country, int $cents): array => ['country' => $country, 'name' => $country, 'free_from_cents' => 0, 'tiers' => [['up_to_grams' => 31500, 'price_cents' => $cents]], 'qty_tiers' => []];
        $shipping = app(ShippingSettings::class);
        $config = $shipping->config();
        $config['carriers']['dpd'] = [...$config['carriers']['dpd'], 'enabled' => true, 'zones' => [$zone('NL', 795), $zone('BE', $belgium)]];
        $shipping->save($config);
    }

    public function test_the_address_and_contact_of_an_order_are_corrected_and_logged(): void
    {
        $id = $this->order(fields: ['pay_status' => 'betaald', 'packing_slip_printed_at' => now()]);
        $this->putJson('/api/webshop/orders/'.$id.'/details', $this->details())->assertOk()->assertJsonPath('stale.slip', false);
        $this->assertSame(0, DB::table('web_order_changes')->count(), 'Nothing changed, so nothing is logged.');

        $shipment = new Shipment;
        $shipment->forceFill(['web_order_id' => $id, 'number' => 1, 'shipped_by_name' => 'Piet', 'carrier' => 'dpd', 'label_at' => now()])->save();
        $this->putJson('/api/webshop/orders/'.$id.'/details', $this->details(['house_number' => '01'], 'Jan@Example.nl ', null))->assertOk()
            ->assertJsonPath('order.address.house_number', '01')->assertJsonPath('order.email', 'jan@example.nl')->assertJsonPath('order.phone', null)
            ->assertJsonPath('stale', ['labels' => [1], 'slip' => true, 'shipments' => [], 'purchase_orders' => []]);
        $change = $this->getJson('/api/webshop/orders/'.$id)->assertOk()->json('edit.changes.0');
        $this->assertIsArray($change);
        $this->assertEquals([['op' => 'details', 'code' => '', 'name' => 'Afleveradres, Telefoonnummer', 'qty' => 0]], $change['summary']);
        $this->assertSame($change['total_before_cents'], $change['total_after_cents']);
        $this->assertSame(0, DB::table('web_order_changes')->where('summary', 'like', '%0612345678%')->count(), 'The log keeps no personal data.');
        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.order_details_changed')->count());
    }

    public function test_an_order_that_left_or_ended_keeps_its_details(): void
    {
        $id = $this->order();
        foreach ([WebOrder::SHIPPED, WebOrder::CANCELLED, WebOrder::WORK_ORDER] as $status) {
            DB::table('web_orders')->where('id', $id)->update(['status' => $status]);
            $this->putJson('/api/webshop/orders/'.$id.'/details', $this->details(['house_number' => '3']))->assertConflict()->assertJsonPath('code', 'details_locked');
        }
        DB::table('web_orders')->where('id', $id)->update(['status' => WebOrder::NEW, 'source' => WebOrder::SOURCE_SHOP]);
        $this->putJson('/api/webshop/orders/'.$id.'/details', $this->details(email: ''))->assertUnprocessable()->assertJsonPath('code', 'details_need_email');
        $this->putJson('/api/webshop/orders/'.$id.'/details', $this->details(['street' => ''], 'geen-adres'))->assertUnprocessable()->assertJsonValidationErrors(['address.street', 'email']);
        $this->putJson('/api/webshop/orders/'.Str::uuid().'/details', $this->details())->assertNotFound();
    }

    public function test_another_country_is_refused_when_it_changes_the_shipping_cost(): void
    {
        $id = $this->order();
        $this->dpdTariffs(1495);
        $this->putJson('/api/webshop/orders/'.$id.'/details', $this->details(['country' => 'BE', 'postcode' => '2000']))->assertConflict()->assertJsonPath('code', 'country_changes_amount');
        $this->putJson('/api/webshop/orders/'.$id.'/details', $this->details(['country' => 'DE', 'postcode' => '20095']))->assertConflict();
        $this->assertSame(0, DB::table('web_order_changes')->count());

        // Own transport has no rate at all here, so nobody knows what the other country costs.
        DB::table('web_orders')->where('id', $id)->update(['shipping_method' => 'eigen']);
        $this->putJson('/api/webshop/orders/'.$id.'/details', $this->details(['country' => 'BE', 'postcode' => '2000']))->assertConflict();
        DB::table('web_orders')->where('id', $id)->update(['shipping_method' => 'dpd']);

        $this->dpdTariffs(795);
        $this->putJson('/api/webshop/orders/'.$id.'/details', $this->details(['country' => 'BE', 'postcode' => '2000']))->assertOk()->assertJsonPath('order.address.country', 'BE');
    }

    public function test_another_country_is_refused_when_it_changes_the_vat(): void
    {
        $id = $this->order();
        $this->dpdTariffs(795);
        $belgium = $this->details(['country' => 'BE', 'postcode' => '2000']);
        // Shifted already, or a business customer whose VAT would be shifted in the new country.
        DB::table('web_orders')->where('id', $id)->update(['vat_shifted' => true, 'vat_number' => 'DE136695976']);
        $this->putJson('/api/webshop/orders/'.$id.'/details', $belgium)->assertConflict()->assertJsonPath('code', 'country_changes_amount');
        DB::table('web_orders')->where('id', $id)->update(['vat_shifted' => false, 'vat_number' => 'BE0403019261', 'customer_id' => $this->customer('zakelijk')->id]);
        $this->putJson('/api/webshop/orders/'.$id.'/details', $belgium)->assertConflict()->assertJsonPath('code', 'country_changes_amount');
        DB::table('web_orders')->where('id', $id)->update(['vat_number' => null]);
        $this->putJson('/api/webshop/orders/'.$id.'/details', $belgium)->assertOk();
    }

    public function test_only_who_may_change_orders_reaches_the_new_routes(): void
    {
        $id = $this->order();
        $orders = '/api/webshop/orders/'.$id;
        $routes = [
            ['PUT', $orders.'/details', $this->details()], ['POST', $orders.'/changes/preview', ['changes' => [['op' => 'add', 'code' => 'KOP-25', 'qty' => 1]]]],
            ['POST', $orders.'/confirmation', []], ['GET', '/api/webshop/order-entry/from-order/'.$id, []],
        ];
        $this->app['auth']->forgetGuards();
        foreach ($routes as [$method, $path, $body]) {
            $this->json($method, $path, $body)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRights('verkooporders.inzien')->create());
        foreach ($routes as [$method, $path, $body]) {
            $this->json($method, $path, $body)->assertForbidden();
        }
        // An order of another company does not exist here.
        $this->admin();
        DB::table('web_orders')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        foreach ($routes as [$method, $path, $body]) {
            $this->json($method, $path, $body)->assertNotFound();
        }
    }

    public function test_a_change_shows_its_prices_and_total_without_saving(): void
    {
        $id = $this->order();
        $line = DB::table('web_order_lines')->where('web_order_id', $id)->value('id');
        $total = DB::table('web_orders')->where('id', $id)->value('total_incl_cents');
        $changes = ['changes' => [['op' => 'qty', 'line_id' => $line, 'qty' => 3], ['op' => 'add', 'code' => 'PIJP-32', 'qty' => 2]]];
        Mail::fake();
        $preview = $this->postJson('/api/webshop/orders/'.$id.'/changes/preview', $changes)->assertOk()
            ->assertJsonPath('total_before_cents', $total)->assertJsonPath('lines.0.qty', 3)->assertJsonPath('lines.0.new', false)
            ->assertJsonPath('lines.1.new', true)->assertJsonPath('lines.1.unit_excl_cents', 1000);
        $this->assertSame($total, DB::table('web_orders')->where('id', $id)->value('total_incl_cents'));
        $this->assertSame(1, DB::table('web_order_lines')->where('web_order_id', $id)->count());
        $this->assertSame(0, DB::table('web_order_changes')->count());
        $this->assertSame(0, DB::table('audit_log')->where('event', 'bestelling_gewijzigd')->count());
        Mail::assertNothingOutgoing();

        $this->postJson('/api/webshop/orders/'.$id.'/changes', [...$changes, 'send_confirmation' => false])->assertOk()->assertJsonPath('order.total_incl_cents', $preview->json('total_after_cents'));

        $this->postJson('/api/webshop/orders/'.$id.'/changes/preview', ['changes' => [['op' => 'add', 'code' => 'WEG-1', 'qty' => 1]]])->assertUnprocessable()->assertJsonPath('code', 'unknown_article');
        $this->postJson('/api/webshop/orders/'.Str::uuid().'/changes/preview', $changes)->assertNotFound();
    }

    public function test_cancelling_mails_the_customer_only_when_asked(): void
    {
        $this->mailOn();
        $told = $this->order();
        $quiet = $this->order();
        $without = $this->order(fields: ['email' => '']);
        Mail::fake();
        $this->postJson('/api/webshop/orders/'.$told.'/cancel', ['send_mail' => true, 'reason' => 'Het artikel wordt niet meer gemaakt.'])->assertOk()->assertJsonPath('mailed', true);
        $this->postJson('/api/webshop/orders/'.$quiet.'/cancel')->assertOk()->assertJsonPath('mailed', false);
        $this->postJson('/api/webshop/orders/'.$without.'/cancel', ['send_mail' => true])->assertOk()->assertJsonPath('mailed', false);
        Mail::assertQueued(OrderCancelledMail::class, 1);
        Mail::assertQueued(OrderCancelledMail::class, static fn (OrderCancelledMail $mail): bool => $mail->hasTo('jan@example.nl') && in_array('Reden: Het artikel wordt niet meer gemaakt.', $mail->paragraphs, true));
        // Refused: nothing was cancelled, so nothing is said.
        $this->postJson('/api/webshop/orders/'.$told.'/cancel', ['send_mail' => true])->assertConflict();
        Mail::assertQueued(OrderCancelledMail::class, 1);
    }

    public function test_a_lapsed_online_order_tells_the_customer_how_to_order_again(): void
    {
        $this->mailOn();
        $id = $this->order(fields: ['source' => WebOrder::SOURCE_SHOP, 'payment_method' => WebOrder::ONLINE, 'pay_status' => WebOrder::PAY_OPEN, 'created_at' => now()->subDays(3)]);
        Mail::fake();
        $this->assertSame(1, app(UnpaidOrders::class)->expire());
        $this->assertSame(0, app(UnpaidOrders::class)->expire());
        Mail::assertQueued(OrderCancelledMail::class, 1);
        Mail::assertQueued(OrderCancelledMail::class, static fn (OrderCancelledMail $mail): bool => str_contains($mail->mailSubject, 'vervallen') && str_contains(implode("\n", $mail->paragraphs), 'bestelling/'.$id.'/'));
    }

    public function test_the_confirmation_is_sent_again_without_a_notice_to_the_company(): void
    {
        $this->mailOn();
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech', 'email' => 'info@example.nl']);
        $id = $this->order();
        Mail::fake();
        $this->postJson('/api/webshop/orders/'.$id.'/confirmation')->assertOk()->assertJsonPath('email', 'jan@example.nl');
        Mail::assertQueued(OrderConfirmationMail::class, 1);
        Mail::assertNotQueued(OrderNoticeMail::class);
        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.order_confirmation_resent')->count());

        foreach ([
            'confirmation_no_email' => ['email' => ''],
            'confirmation_unpaid' => ['email' => 'jan@example.nl', 'source' => WebOrder::SOURCE_SHOP, 'payment_method' => WebOrder::ONLINE, 'pay_status' => WebOrder::PAY_OPEN],
            'confirmation_cancelled' => ['status' => WebOrder::CANCELLED],
        ] as $code => $fields) {
            DB::table('web_orders')->where('id', $id)->update($fields);
            $this->postJson('/api/webshop/orders/'.$id.'/confirmation')->assertConflict()->assertJsonPath('code', $code);
        }
        $this->postJson('/api/webshop/orders/'.$id.'/confirmation');
        $this->postJson('/api/webshop/orders/'.$id.'/confirmation');
        $this->postJson('/api/webshop/orders/'.$id.'/confirmation')->assertTooManyRequests();
        Mail::assertQueued(OrderConfirmationMail::class, 1);
    }

    public function test_a_confirmation_that_could_not_be_sent_is_not_reported_as_sent(): void
    {
        $this->mailOn();
        $id = $this->order();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('no queue'));
        $this->postJson('/api/webshop/orders/'.$id.'/confirmation')->assertServiceUnavailable()->assertJsonPath('code', 'confirmation_failed');
        $this->assertSame(0, DB::table('audit_log')->where('event', 'webshop.order_confirmation_resent')->count());
    }

    public function test_an_earlier_order_fills_in_a_new_one_at_todays_prices(): void
    {
        $id = $this->order(['lines' => [
            ['code' => 'KOP-25', 'qty' => 2, 'unit_excl_cents' => 100], ['code' => 'PIJP-32', 'qty' => 5], ['name' => 'Zaagwerk', 'qty' => 1, 'unit_excl_cents' => 1500, 'vat_rate' => 21],
        ]]);
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'KOP-25', 'qty' => 3]], 'send_confirmation' => false])->assertOk();
        ShopArticleTerms::query()->whereIn('article_id', DB::table('articles')->where('code', 'PIJP-32')->select('id'))->update(['published' => false]);

        $this->getJson('/api/webshop/order-entry/from-order/'.$id)->assertOk()
            ->assertJsonPath('customer.name', 'Jan Tuin')->assertJsonPath('shipping_method', 'dpd')->assertJsonPath('address.street', 'Dorpsstraat')
            ->assertJsonPath('lines', [['code' => 'KOP-25', 'name' => 'Artikel KOP-25', 'qty' => 5], ['name' => 'Zaagwerk', 'qty' => 1, 'unit_excl_cents' => 1500, 'vat_rate' => 21]])
            ->assertJsonPath('gone', [['code' => 'PIJP-32', 'name' => 'Artikel PIJP-32', 'qty' => 5]]);
        // An order with the VAT shifted stores 0% on every line; the new order starts at the normal rate.
        DB::table('web_orders')->where('id', $id)->update(['vat_shifted' => true]);
        DB::table('web_order_lines')->where('web_order_id', $id)->update(['vat_rate' => 0]);
        $this->getJson('/api/webshop/order-entry/from-order/'.$id)->assertOk()->assertJsonPath('lines.1.vat_rate', 21);
        DB::table('customers')->update(['archived_at' => now()]);
        $this->getJson('/api/webshop/order-entry/from-order/'.$id)->assertOk()->assertJsonPath('customer', null);
        $this->getJson('/api/webshop/order-entry/from-order/'.Str::uuid())->assertNotFound();
    }

    public function test_the_list_and_the_export_filter_on_period_and_payment(): void
    {
        // Half past midnight on 1 December in Amsterdam is still 30 November in UTC.
        $first = $this->order(fields: ['created_at' => '2026-11-30 23:30:00+00', 'payment_method' => WebOrder::ONLINE, 'pay_status' => null, 'name' => 'Eerste']);
        $this->order(fields: ['created_at' => '2026-12-31 22:59:00+00', 'payment_method' => WebOrder::ONLINE, 'pay_status' => WebOrder::PAY_PAID]);
        $this->order(fields: ['created_at' => '2026-12-31 23:01:00+00', 'payment_method' => WebOrder::ON_ACCOUNT, 'pay_status' => null]);
        $this->getJson('/api/webshop/orders?from=2026-12-01&to=2026-12-31')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/webshop/orders?to=2026-11-30')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/webshop/orders?from=2027-01-01')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/webshop/orders?from=2026-12-02&to=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('to');

        // Its work order makes the invoice: this one never gets paid itself.
        $this->order(fields: ['payment_method' => WebOrder::ONLINE, 'pay_status' => WebOrder::PAY_OPEN, 'status' => WebOrder::WORK_ORDER]);

        $this->travelTo('2026-12-04 12:00:00');
        $this->getJson('/api/webshop/orders?payment=waiting')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $first)->assertJsonPath('data.0.waiting_days', 3);
        $table = (new XlsxReader)->read((string) $this->get('/api/webshop/orders.xlsx?payment=waiting&from=2026-12-01')->assertOk()->getContent());
        $this->assertCount(1, $table['rows']);
        $this->assertSame('Eerste', $table['rows'][0]['cells'][3]);
        $task = collect((array) $this->getJson('/api/tasks')->assertOk()->json('tasks'))->firstWhere('key', 'wacht-op-betaling');
        $this->assertIsArray($task);
        $this->assertSame([1, '/bestellingen?betaling=wacht'], [$task['count'], $task['route']]);
    }
}
