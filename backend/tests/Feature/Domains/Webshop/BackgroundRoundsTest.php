<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Settings\Settings;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\Orders\OrderPaymentReminderMail;
use App\Domains\Webshop\Orders\OrderPaymentReminders;
use App\Domains\Webshop\Orders\OrderReservations;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\ProviderPayment;
use App\Domains\Webshop\Orders\ShipmentMail;
use App\Domains\Webshop\Orders\ShipmentMails;
use App\Domains\Webshop\Orders\UnpaidOrders;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPayment;
use App\Domains\Webshop\PaymentOptions;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * The scheduler rounds of the webshop: unpaid online orders lapse after a day and free their stock (ADR 0046), and
 * each shipment gets one shipping mail, with track & trace when DPD gave a code (ADR 0059).
 */
final class BackgroundRoundsTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    /** Provider status of every payment in these tests. */
    private string $providerStatus = 'open';

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(PaymentGateway::class, new class($test) implements PaymentGateway
        {
            public function __construct(private readonly BackgroundRoundsTest $test) {}

            public function available(): bool
            {
                return true;
            }

            public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment
            {
                throw new \LogicException('Not used.');
            }

            public function fetch(string $providerId): ProviderPayment
            {
                $payment = WebOrderPayment::query()->where('provider_id', $providerId)->sole();

                return new ProviderPayment($providerId, $this->test->providerStatus(), $payment->amount_cents, null, $payment->web_order_id);
            }
        });
    }

    public function providerStatus(): string
    {
        return $this->providerStatus;
    }

    private int $guests = 0;

    private function stocked(string $code, string $quantity): void
    {
        $article = $this->shopArticle($code, 1000);
        $this->actingAs(User::factory()->staff()->create());
        $this->receive($article, $quantity);
    }

    private function onlineOrder(): string
    {
        // A different guest each time: guests may only keep two unpaid orders open per address.
        $this->guests++;

        return $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['payment_method' => 'online', 'customer_id' => null, 'email' => 'gast'.$this->guests.'@example.nl']);
    }

    public function test_the_hold_hours_of_the_payment_options_decide_when_an_unpaid_order_lapses(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->onlineOrder();
        app(PaymentOptions::class)->save(['online' => true, 'hold_hours' => 2, 'payment_reminder' => true, 'account_hold_days' => 14]);

        $this->travel(1)->hours();
        $this->assertSame(0, app(UnpaidOrders::class)->expire());
        $this->travel(2)->hours();
        $this->assertSame(1, app(UnpaidOrders::class)->expire());
        $this->assertSame(WebOrder::CANCELLED, WebOrder::query()->whereKey($order)->value('status'));
    }

    public function test_unpaid_online_orders_lapse_after_a_day_and_free_their_stock(): void
    {
        $this->stocked('SPR-1', '10');
        $old = $this->onlineOrder();
        $running = $this->onlineOrder();
        $paid = $this->onlineOrder();
        $payment = new WebOrderPayment;
        $payment->forceFill(['web_order_id' => $running, 'provider_id' => 'tr_open1234', 'status' => 'open', 'amount_cents' => 100])->save();
        WebOrder::query()->whereKey($paid)->update(['pay_status' => WebOrder::PAY_PAID]);
        $this->travel(2)->hours();
        $young = $this->onlineOrder();

        $this->travel(21)->hours();
        $this->assertSame(0, app(UnpaidOrders::class)->expire());
        $this->travel(2)->hours();
        // Mollie still has the payment open: it stays; the others older than a day lapse.
        $this->assertSame(1, app(UnpaidOrders::class)->expire());
        $this->assertSame(WebOrder::CANCELLED, WebOrder::query()->whereKey($old)->value('status'));
        $this->assertFalse(StockReservation::query()->where('web_order_id', $old)->exists());
        $this->assertSame(WebOrder::NEW, WebOrder::query()->whereKey($running)->value('status'));
        $this->assertSame(WebOrder::NEW, WebOrder::query()->whereKey($paid)->value('status'));
        $this->assertSame(WebOrder::NEW, WebOrder::query()->whereKey($young)->value('status'));
        $this->assertTrue(DB::table('audit_log')->where('event', 'webshop.order_lapsed')->exists());

        $this->providerStatus = 'expired';
        $this->assertSame(1, app(UnpaidOrders::class)->expire());
        $this->assertSame(WebOrder::CANCELLED, WebOrder::query()->whereKey($running)->value('status'));
        $this->assertFalse(StockReservation::query()->where('web_order_id', $running)->exists());
    }

    public function test_a_payment_paid_at_the_provider_keeps_the_order_when_the_webhook_was_missed(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->onlineOrder();
        $total = WebOrder::query()->whereKey($order)->value('total_incl_cents');
        $this->assertIsInt($total);
        $payment = new WebOrderPayment;
        $payment->forceFill(['web_order_id' => $order, 'provider_id' => 'tr_paid1234', 'status' => 'open', 'amount_cents' => $total])->save();
        $this->providerStatus = 'paid';

        $this->travel(25)->hours();
        $this->assertSame(0, app(UnpaidOrders::class)->expire());
        $row = WebOrder::query()->findOrFail($order);
        $this->assertSame(WebOrder::NEW, $row->status);
        $this->assertSame(WebOrder::PAY_PAID, $row->pay_status);
        $this->assertTrue(StockReservation::query()->where('web_order_id', $order)->exists());
    }

    public function test_an_unpaid_online_order_frees_its_stock_after_30_minutes_and_holds_it_again_at_the_payment_page(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->onlineOrder();
        $running = $this->onlineOrder();
        $payment = new WebOrderPayment;
        $payment->forceFill(['web_order_id' => $running, 'provider_id' => 'tr_open5678', 'status' => 'open', 'amount_cents' => 100])->save();

        $this->travel(29)->minutes();
        $this->assertSame(0, app(OrderReservations::class)->release());
        $this->travel(2)->minutes();
        $this->assertSame(1, app(OrderReservations::class)->release());
        $this->assertSame(0, app(OrderReservations::class)->release());
        $row = WebOrder::query()->findOrFail($order);
        $this->assertSame(WebOrder::NEW, $row->status);
        $this->assertNotNull($row->reservation_released_at);
        $this->assertFalse(StockReservation::query()->where('web_order_id', $order)->exists());
        $this->assertTrue(StockReservation::query()->where('web_order_id', $running)->exists());

        app(OrderReservations::class)->holdForPayment($row);
        $this->assertTrue(StockReservation::query()->where('web_order_id', $order)->exists());
        $fresh = WebOrder::query()->findOrFail($order);
        $this->assertNull($fresh->reservation_released_at);
        $this->assertTrue($fresh->stock_hold_until?->isFuture());
    }

    public function test_an_order_on_account_frees_its_stock_after_the_days_of_the_payment_options(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['payment_method' => 'rekening']);
        $this->assertNotNull(WebOrder::query()->findOrFail($order)->reserved_until);

        $this->travel(13)->days();
        $this->assertSame(0, app(OrderReservations::class)->release());
        $this->travel(2)->days();
        $this->assertSame(1, app(OrderReservations::class)->release());
        $this->assertFalse(StockReservation::query()->where('web_order_id', $order)->exists());
        $this->assertSame(WebOrder::NEW, WebOrder::query()->findOrFail($order)->status);

        app(PaymentOptions::class)->save(['online' => true, 'hold_hours' => 24, 'payment_reminder' => true, 'account_hold_days' => 0]);
        $forever = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]], ['payment_method' => 'rekening']);
        $this->assertNull(WebOrder::query()->findOrFail($forever)->reserved_until);
        $this->travel(60)->days();
        $this->assertSame(0, app(OrderReservations::class)->release());
    }

    public function test_the_reminder_is_not_claimed_for_an_order_that_was_paid_in_the_meantime(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        $this->stocked('SPR-1', '10');
        $order = $this->onlineOrder();
        $this->travel(61)->minutes();
        DB::table('web_orders')->where('id', $order)->update(['pay_status' => WebOrder::PAY_PAID]);

        $this->assertSame(0, app(OrderPaymentReminders::class)->send());
        Mail::assertNothingQueued();
    }

    public function test_an_unpaid_online_order_gets_one_reminder_after_an_hour(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        $this->stocked('SPR-1', '10');
        $order = $this->onlineOrder();

        $this->assertSame(0, app(OrderPaymentReminders::class)->send());
        $this->travel(61)->minutes();
        $this->assertSame(1, app(OrderPaymentReminders::class)->send());
        $this->assertSame(0, app(OrderPaymentReminders::class)->send());
        Mail::assertQueued(OrderPaymentReminderMail::class, 1);
        $this->assertNotNull(WebOrder::query()->findOrFail($order)->payment_reminder_sent_at);
    }

    public function test_a_prepaid_sales_order_gets_one_reminder_after_a_week_with_the_bank_details(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        app(InvoiceSettings::class)->saveProfile(['company_name' => 'AquaTech Service', 'iban' => 'NL00BANK0123456789']);
        $this->stocked('SPR-1', '10');
        $order = $this->onlineOrder();
        $old = $this->onlineOrder();
        DB::table('web_orders')->whereIn('id', [$order, $old])->update(['source' => 'telefoon']);
        DB::table('web_orders')->where('id', $old)->update(['created_at' => now()->subDays(40)]);

        $this->travel(6)->days();
        $this->assertSame(0, app(OrderPaymentReminders::class)->send());
        $this->travel(25)->hours();
        $this->assertSame(1, app(OrderPaymentReminders::class)->send());
        $this->assertSame(0, app(OrderPaymentReminders::class)->send());
        $number = WebOrder::query()->findOrFail($order)->number;
        Mail::assertQueued(OrderPaymentReminderMail::class, static function (OrderPaymentReminderMail $mail) use ($number): bool {
            $text = implode("\n", $mail->paragraphs);

            return $mail->number === $number && str_contains($text, 'NL00BANK0123456789') && str_contains($text, 'onder vermelding van '.$number) && ! str_contains($text, 'vervalt');
        });
        $this->assertNull(WebOrder::query()->findOrFail($old)->payment_reminder_sent_at, 'an order of weeks ago is for the office');
    }

    public function test_no_reminder_when_switched_off_or_when_the_order_is_paid(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        $this->stocked('SPR-1', '10');
        $paid = $this->onlineOrder();
        DB::table('web_orders')->where('id', $paid)->update(['pay_status' => WebOrder::PAY_PAID]);
        $this->onlineOrder();
        $this->travel(2)->hours();
        app(PaymentOptions::class)->save(['online' => true, 'hold_hours' => 24, 'payment_reminder' => false, 'account_hold_days' => 14]);
        $this->assertSame(0, app(OrderPaymentReminders::class)->send());

        app(PaymentOptions::class)->save(['online' => true, 'hold_hours' => 24, 'payment_reminder' => true, 'account_hold_days' => 14]);
        $this->assertSame(1, app(OrderPaymentReminders::class)->send());
        Mail::assertQueued(OrderPaymentReminderMail::class, 1);
    }

    public function test_each_shipment_gets_one_mail_with_track_and_trace(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0])->assertCreated();

        // DPD without its code yet: wait for the label.
        $this->assertSame(0, app(ShipmentMails::class)->send());
        DB::table('web_order_shipments')->where('web_order_id', $order)->update(['tracking_code' => '05222000000001']);
        $this->assertSame(1, app(ShipmentMails::class)->send());
        $this->assertSame(0, app(ShipmentMails::class)->send());
        Mail::assertQueued(ShipmentMail::class, fn (ShipmentMail $mail): bool => $mail->hasTo('jan@example.nl')
            && $mail->mailSubject === 'Een deel van je bestelling '.WebOrder::query()->findOrFail($order)->number.' is onderweg'
            && str_contains($mail->paragraphs[1], 'https://tracking.dpd.de/status/nl_NL/parcel/05222000000001')
            && ! $mail->complete && str_starts_with($mail->paragraphs[3], '2 × ')
            && str_starts_with($mail->paragraphs[4], "Nog niet geleverd (backorder):\n1 × "));

        // The rest without a code: after two hours it goes anyway, now as complete.
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1]], 'shipment_count' => 1])->assertCreated();
        $this->assertSame(0, app(ShipmentMails::class)->send());
        $this->travel(3)->hours();
        $this->assertSame(1, app(ShipmentMails::class)->send());
        Mail::assertQueued(ShipmentMail::class, fn (ShipmentMail $mail): bool => $mail->complete && $mail->trackingCode === null);
        $this->assertContains(ShouldBeEncrypted::class, class_implements(ShipmentMail::class), 'The guest link carries the order access token.');
        Mail::assertQueued(ShipmentMail::class, 2);
    }

    public function test_pickup_is_mailed_at_once_and_nothing_goes_without_mail_settings(): void
    {
        Mail::fake();
        $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]], ['shipping_method' => 'ophalen']);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1]], 'shipment_count' => 0])->assertCreated();

        $this->assertSame(0, app(ShipmentMails::class)->send());
        Mail::assertNothingQueued();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        $this->assertSame(1, app(ShipmentMails::class)->send());
        Mail::assertQueued(ShipmentMail::class, fn (ShipmentMail $mail): bool => $mail->pickup && $mail->complete && $mail->envelope()->subject === 'Je bestelling '.WebOrder::query()->findOrFail($order)->number.' staat klaar');
    }
}
