<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Audit\AuditEntry;
use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\LatePaymentMail;
use App\Domains\Webshop\Orders\ManualOrders;
use App\Domains\Webshop\Orders\MollieGateway;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderConfirmationMail;
use App\Domains\Webshop\Orders\OrderPayments;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Domains\Webshop\Orders\WebOrderPayment;
use App\Domains\Webshop\Orders\WebOrderPlaced;
use App\Domains\Webshop\PaymentOptions;
use App\Domains\Webshop\Refunds\RefundGateway;
use App\Domains\Webshop\Refunds\WebOrderRefund;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\WebshopOn;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Orders through the webshop API (ADR 0046): placing, access per customer or guest token, and online payment
 * with the outcome asked from Mollie.
 */
final class ShopOrdersTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    /** What the fake Mollie answers on GET: status and amount of the payment. */
    private string $mollieStatus = 'open';

    private string $mollieAmount = '';

    private string $mollieOrderId = '';

    /** @var array<array-key, mixed> body of the last POST to Mollie */
    private array $mollieBody = [];

    /** Runs while Mollie creates a payment: to put a concurrent change between the provider call and saving. */
    private ?\Closure $duringCreate = null;

    /** When true, Mollie answers a POST with a server error. */
    private bool $mollieDown = false;

    /** When true, Mollie answers a question about a payment (GET) with a server error. */
    private bool $mollieSilent = false;

    /** Payments created so far: each POST gets its own id (tr_test1234, tr_test1235, ...). */
    private int $molliePayments = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // Orders are about pricing and payment here; stock levels have their own tests (domain Stock).
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        $this->app->instance(PaymentGateway::class, new MollieGateway('test_key'));
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        Http::fake(function (ClientRequest $request) {
            if ($request->method() === 'POST' ? $this->mollieDown : $this->mollieSilent) {
                return Http::response(['status' => 503, 'title' => 'Service Unavailable'], 503);
            }
            if ($request->method() === 'POST') {
                $amount = data_get($request->data(), 'amount.value');
                $orderId = data_get($request->data(), 'metadata.order_id');
                $this->mollieAmount = is_string($amount) ? $amount : '';
                $this->mollieOrderId = is_string($orderId) ? $orderId : '';
                $this->molliePayments++;
                $this->mollieBody = $request->data();
                if ($this->duringCreate !== null) {
                    ($this->duringCreate)();
                }
            }

            return Http::response([
                'id' => $request->method() === 'POST' ? 'tr_test'.(1233 + $this->molliePayments) : basename($request->url()),
                'status' => $request->method() === 'POST' ? 'open' : $this->mollieStatus,
                'amount' => ['currency' => 'EUR', 'value' => $this->mollieAmount],
                'metadata' => ['order_id' => $this->mollieOrderId],
                '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/test']],
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function order(array $fields = []): array
    {
        return [
            'customer_id' => null,
            'name' => 'Jan Tuin',
            'email' => 'Jan@Example.NL',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071aa', 'city' => 'Nunspeet', 'country' => 'nl'],
            'form_ms' => 5000, 'shipping_method' => 'dpd',
            'shipping_excl_cents' => 595,
            'payment_method' => 'online',
            'lines' => [['code' => 'SPR-1', 'qty' => 2]],
            ...$fields,
        ];
    }

    public function test_guest_ordering_switched_off_refuses_an_order_without_a_shop_session(): void
    {
        $this->shopArticle('SPR-1', 1000);
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => false]);

        $this->postJson('/api/shop/orders', $this->order(), $this->shopHeaders())->assertStatus(409)->assertJsonPath('code', 'module_off');
        $this->assertSame(0, DB::table('web_orders')->count());
    }

    public function test_order_input_is_checked(): void
    {
        $this->postJson('/api/shop/orders', $this->order(['lines' => [], 'shipping_method' => 'drone']), $this->shopHeaders())
            ->assertUnprocessable()->assertJsonValidationErrors(['lines', 'shipping_method']);
        $this->postJson('/api/shop/orders', $this->order(['address' => ['street' => 'x']]), $this->shopHeaders())
            ->assertUnprocessable()->assertJsonValidationErrors(['address.name', 'address.city']);
    }

    public function test_limit_counts_per_shop_visitor_so_one_visitor_does_not_stop_the_others(): void
    {
        $headers = $this->shopHeaders();
        $missing = '/api/shop/orders/00000000-0000-4000-8000-000000000000';
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson($missing, $headers + ['X-Shop-Visitor' => 'visitor-a'])->assertNotFound();
        }
        $this->getJson($missing, $headers + ['X-Shop-Visitor' => 'visitor-a'])->assertTooManyRequests()->assertJsonPath('code', 'rate_limited');
        $this->getJson($missing, $headers + ['X-Shop-Visitor' => 'visitor-b'])->assertNotFound();
        // Prices have their own bucket.
        $this->postJson('/api/shop/prices', ['lines' => [['code' => 'SPR-1', 'qty' => 1]]], $headers + ['X-Shop-Visitor' => 'visitor-a'])->assertOk();
    }

    public function test_guest_order_is_priced_here_and_only_seen_with_its_token(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();

        $response = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated()
            ->assertJsonPath('order.number', 'WEB-'.now('Europe/Amsterdam')->year.'-0001')
            ->assertJsonPath('order.guest', true)
            ->assertJsonPath('order.email', 'jan@example.nl')
            ->assertJsonPath('order.address.postcode', '8071AA')
            ->assertJsonPath('order.pay_status', 'open')
            // 2 x 12,10 incl. + shipping 5,95 + 1,25 VAT.
            ->assertJsonPath('order.lines.0.line_incl_cents', 2420)
            ->assertJsonPath('order.shipping_vat_cents', 125)
            ->assertJsonPath('order.total_incl_cents', 3140)
            ->assertJsonMissingPath('order.guest_token_hash');
        $token = $response->json('guest_token');
        $this->assertIsString($token);
        $id = $response->json('order.id');
        $this->assertIsString($id);
        $this->assertSame(hash('sha256', $token), DB::table('web_orders')->where('id', $id)->value('guest_token_hash'));

        $this->getJson('/api/shop/orders/'.$id, $headers + ['X-Guest-Token' => $token])->assertOk()->assertJsonPath('order.lines.0.qty', 2);
        $this->getJson('/api/shop/orders/'.$id, $headers)->assertNotFound();
        $this->getJson('/api/shop/orders/'.$id, $headers + ['X-Guest-Token' => 'gst_wrong'])->assertNotFound();

        $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated()
            ->assertJsonPath('order.number', 'WEB-'.now('Europe/Amsterdam')->year.'-0002');
    }

    public function test_only_a_customer_with_permission_orders_on_account(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $business = $this->customer('zakelijk', ['company_name' => 'Jardin BV', 'email' => 'jardin@example.nl', 'on_account_allowed' => false]);
        $allowed = $this->customer('zakelijk', ['company_name' => 'Groen BV', 'email' => 'groen@example.nl']);
        $place = fn (Customer $customer, string $method) => $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'payment_method' => $method]), ShopCustomerSession::headers($headers, $customer->id));

        $place($business, 'rekening')->assertUnprocessable()->assertJsonPath('code', 'on_account_not_allowed')->assertJsonPath('reason', 'not_enabled');
        $place($business, 'online')->assertCreated();
        $place($allowed, 'rekening')->assertCreated();

        // Online payment switched off never opens on account for somebody else.
        app(PaymentOptions::class)->save(['online' => false, 'hold_hours' => 24, 'payment_reminder' => true, 'account_hold_days' => 14]);
        $place($business, 'online')->assertConflict()->assertJsonPath('code', 'payment_unavailable');
        $place($business, 'rekening')->assertUnprocessable()->assertJsonPath('code', 'on_account_not_allowed');
        $place($allowed, 'rekening')->assertCreated();
    }

    public function test_guest_pays_online_and_online_needs_a_provider(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $this->postJson('/api/shop/orders', $this->order(['payment_method' => 'rekening']), $headers)
            ->assertUnprocessable()->assertJsonPath('code', 'guest_online_only');
        $this->postJson('/api/shop/orders', $this->order(['shipping_method' => 'ophalen']), $headers)
            ->assertUnprocessable()->assertJsonPath('code', 'pickup_is_free');

        // The real binding: Mollie with the key from the settings; without key (or without web address) no online payment.
        $this->app->forgetInstance(PaymentGateway::class);
        $this->app->offsetUnset(PaymentGateway::class);
        $this->postJson('/api/shop/orders', $this->order(), $headers)->assertConflict()->assertJsonPath('code', 'payment_unavailable');
        $this->assertSame(0, WebOrder::query()->count());

        app(Settings::class)->set('mollieApiKey', 'test_'.str_repeat('a', 30));
        // A key without the web address of the shop is not enough: there would be no return page or webhook.
        app(Settings::class)->forget('shopPublicUrl');
        $this->postJson('/api/shop/orders', $this->order(), $headers)->assertConflict()->assertJsonPath('code', 'payment_unavailable');
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        $placed = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated();
        $id = $placed->json('order.id');
        $token = $placed->json('guest_token');
        $this->assertIsString($id);
        $this->assertIsString($token);
        $this->postJson('/api/shop/orders/'.$id.'/payment', ['redirect_url' => 'https://evil.test/'], $headers + ['X-Guest-Token' => $token])->assertOk();
        // Return page and webhook come from the web address of the shop, never from the request.
        $this->assertSame('https://shop.test/bestelling/'.$id.'/?betaald=1', $this->mollieBody['redirectUrl'] ?? null);
        $this->assertSame('https://shop.test/api/public/webshop/payments/'.$id, $this->mollieBody['webhookUrl'] ?? null);
        Http::assertSent(fn (ClientRequest $request) => $request->hasHeader('Authorization', 'Bearer test_'.str_repeat('a', 30)));
    }

    public function test_a_cancel_while_mollie_creates_the_payment_keeps_the_order_unpayable(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $placed = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated();
        $id = $placed->json('order.id');
        $token = $placed->json('guest_token');
        $this->assertIsString($id);
        $this->assertIsString($token);
        $this->duringCreate = fn () => DB::table('web_orders')->where('id', $id)->update(['status' => 'geannuleerd', 'cancelled_at' => now()]);

        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $headers + ['X-Guest-Token' => $token])
            ->assertConflict()->assertJsonPath('code', 'not_payable');
        $this->assertSame(0, DB::table('web_order_payments')->where('web_order_id', $id)->count());

        // A parallel start gave the stock back meanwhile (expired again): the payment is not stored either.
        DB::table('web_orders')->where('id', $id)->update(['status' => 'nieuw', 'cancelled_at' => null]);
        $this->duringCreate = fn () => DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'verlopen']);
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $headers + ['X-Guest-Token' => $token])
            ->assertConflict()->assertJsonPath('code', 'not_payable');
        $this->assertSame(0, DB::table('web_order_payments')->where('web_order_id', $id)->count());
    }

    public function test_business_customer_orders_on_account_and_sees_only_own_orders(): void
    {
        $this->shopArticle('SPR-1', 1000, ['business_price_cents' => 800]);
        $customer = $this->customer('zakelijk');
        $other = $this->customer();
        $headers = $this->shopHeaders();
        $spy = new class implements OrderStock
        {
            /** @var list<list<array{article_id: string, qty: int}>> */
            public array $calls = [];

            public function reserve(WebOrder $order, array $lines): void
            {
                $this->calls[] = $lines;
            }

            public function lock(): void {}

            public function reserveAvailable(WebOrder $order, array $lines): array
            {
                $this->calls[] = $lines;

                return [];
            }

            public function topUp(WebOrder $order, array $open, ?array $articleIds): bool
            {
                return false;
            }

            public function completedBy(array $open, array $served, array $received): array
            {
                return [];
            }

            public function issueFractions(WebOrder $order, array $lines): void {}

            public function returnFractions(WebOrder $order): void {}

            public function issuedFractions(array $orderNumbers): array
            {
                return [];
            }

            public function release(WebOrder $order): void {}
        };
        $this->app->instance(OrderStock::class, $spy);

        $id = $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'payment_method' => 'rekening']), ShopCustomerSession::headers($headers, $customer->id))
            ->assertCreated()
            ->assertJsonPath('guest_token', null)
            ->assertJsonPath('order.customer_group', 'zakelijk')
            ->assertJsonPath('order.prices_excl', true)
            ->assertJsonPath('order.pay_status', null)
            // 2 x 8,00 + 5,95 excl.; VAT 21%.
            ->assertJsonPath('order.excl_cents', 2195)
            ->json('order.id');
        $this->assertIsString($id);
        $this->assertSame([[['article_id' => DB::table('articles')->value('id'), 'qty' => 2]]], $spy->calls);

        $this->getJson('/api/shop/orders/'.$id, ShopCustomerSession::headers($headers, $customer->id))->assertOk();
        $this->getJson('/api/shop/orders/'.$id, ShopCustomerSession::headers($headers, $other->id))->assertNotFound();
        $this->getJson('/api/shop/account/orders', ShopCustomerSession::headers($headers, $customer->id))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/shop/account/orders', ShopCustomerSession::headers($headers, $other->id))->assertOk()->assertJsonCount(0, 'data');

        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'lines' => [['code' => 'NOPE', 'qty' => 1]]]), ShopCustomerSession::headers($headers, $customer->id))
            ->assertConflict()->assertJsonPath('code', 'cart_not_orderable')->assertJsonPath('cart.missing.0', 'NOPE');
        // A customer order needs the customer's session; naming a customer with the shop client token alone is refused (Melding: TAK-0203).
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id]), $headers)
            ->assertUnauthorized()->assertJsonPath('code', 'shop_session_required');
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => '00000000-0000-4000-8000-000000000000']), $headers)
            ->assertUnauthorized()->assertJsonPath('code', 'shop_session_required');
        // Nor does it open a customer order or the customer's list.
        $this->getJson('/api/shop/orders/'.$id.'?customer_id='.$customer->id, $headers)->assertNotFound();
        $this->getJson('/api/shop/customers/'.$customer->id.'/orders', $headers)->assertNotFound();
    }

    public function test_a_retry_with_the_same_idempotency_key_gives_the_same_order(): void
    {
        Event::fake([WebOrderPlaced::class]);
        $this->shopArticle('SPR-1', 1000);
        $customer = $this->customer();
        $headers = $this->shopHeaders() + ['Idempotency-Key' => 'c0ffee00-1111-4222-8333-444455556666'];

        $first = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated()->assertJsonPath('replayed', false);
        $again = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertOk()->assertJsonPath('replayed', true);
        $this->assertSame($first->json('order.id'), $again->json('order.id'));
        // The guest gets the same access token again, so the retry can still open the order.
        $this->assertSame($first->json('guest_token'), $again->json('guest_token'));
        $this->assertSame(1, DB::table('web_orders')->count());
        $this->assertSame(hash('sha256', 'c0ffee00-1111-4222-8333-444455556666'), DB::table('web_orders')->value('idempotency_key_hash'));

        // The key never opens the order for someone else.
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'payment_method' => 'rekening']), ShopCustomerSession::headers($headers, $customer->id))
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict')->assertJsonMissingPath('order');
        $this->postJson('/api/shop/orders', $this->order(['email' => 'iemand@anders.nl']), $headers)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        // Same buyer, same key, but another order (other lines or address): refused, never the earlier order.
        $this->postJson('/api/shop/orders', $this->order(['lines' => [['code' => 'SPR-1', 'qty' => 3]]]), $headers)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict')->assertJsonMissingPath('order');
        $this->postJson('/api/shop/orders', $this->order(['address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '2', 'postcode' => '8071aa', 'city' => 'Nunspeet', 'country' => 'nl']]), $headers)
            ->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson('/api/shop/orders', $this->order(), $this->shopHeaders() + ['Idempotency-Key' => 'kort'])
            ->assertUnprocessable()->assertJsonValidationErrors(['idempotency_key']);
        // Without a key every request is a new order (as before).
        $this->postJson('/api/shop/orders', $this->order(), $this->shopHeaders())->assertCreated();
        $this->assertSame(2, DB::table('web_orders')->count());
        // The purchasing side hears of each new order once, never of a retry (Melding: TAK-0022).
        Event::assertDispatchedTimes(WebOrderPlaced::class, 2);
    }

    public function test_customer_orders_come_a_page_at_a_time(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $customer = $this->customer();
        $headers = $this->shopHeaders();
        for ($index = 0; $index < 3; $index++) {
            $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'payment_method' => 'rekening']), ShopCustomerSession::headers($headers, $customer->id))->assertCreated();
        }

        $this->getJson('/api/shop/account/orders?page=1&per_page=2', ShopCustomerSession::headers($headers, $customer->id))->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.number', 'WEB-'.now('Europe/Amsterdam')->year.'-0003')
            ->assertJsonPath('meta.total', 3)->assertJsonPath('meta.has_more', true);
        $this->getJson('/api/shop/account/orders?page=2&per_page=2', ShopCustomerSession::headers($headers, $customer->id))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.has_more', false);
        $this->getJson('/api/shop/account/orders?per_page=999', ShopCustomerSession::headers($headers, $customer->id))->assertOk()->assertJsonPath('meta.per_page', 50);
    }

    public function test_payment_outcome_comes_from_mollie_and_paid_is_set_once(): void
    {
        Event::fake([WebOrderPaid::class]);
        Mail::fake();
        foreach (['mailGraphTenantId' => 'tuin.example', 'mailGraphClientId' => '0193a1c2-7d4e-7f00-8a00-00000000c009', 'mailSender' => 'winkel@example.nl', 'mailGraphSecret' => 'geheim'] as $key => $value) {
            app(Settings::class)->set($key, $value);
        }
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $placed = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated();
        $id = $placed->json('order.id');
        $token = $placed->json('guest_token');
        $this->assertIsString($id);
        $this->assertIsString($token);
        $guest = $headers + ['X-Guest-Token' => $token];

        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $headers)->assertNotFound();
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)
            ->assertOk()->assertJsonPath('checkout_url', 'https://www.mollie.com/checkout/test');
        $this->assertSame('31.40', $this->mollieAmount);

        // The webhook body proves nothing: Mollie still says open.
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->assertSame('open', WebOrder::query()->whereKey($id)->value('pay_status'));

        // A paid payment of another order does not count.
        $this->mollieStatus = 'paid';
        $realOrder = $this->mollieOrderId;
        $this->mollieOrderId = '00000000-0000-4000-8000-000000000000';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->assertSame('open', WebOrder::query()->whereKey($id)->value('pay_status'));

        $this->mollieOrderId = $realOrder;
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->postJson('/api/shop/orders/'.$id.'/payment/sync', [], $guest)->assertOk()->assertJsonPath('pay_status', 'betaald');
        Event::assertDispatchedTimes(WebOrderPaid::class, 1);
        // The confirmation goes once, after the payment, with a link that works for the guest in another browser.
        Mail::assertQueuedCount(1);
        Mail::assertQueued(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->paid && $mail->hasTo('jan@example.nl')
            && str_starts_with((string) $mail->url, 'https://shop.test/bestelling/'.$id.'/'));
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)
            ->assertConflict()->assertJsonPath('code', 'already_paid');

        $this->post('/api/public/webshop/payments/00000000-0000-4000-8000-000000000000', ['id' => 'tr_test1234'])->assertOk();
    }

    public function test_a_running_payment_blocks_cancel_and_a_late_payment_never_marks_a_cancelled_order_paid(): void
    {
        Event::fake([WebOrderPaid::class]);
        $stock = $this->stockSpy();
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $placed = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated();
        $id = $placed->json('order.id');
        $token = $placed->json('guest_token');
        $this->assertIsString($id);
        $this->assertIsString($token);
        $guest = $headers + ['X-Guest-Token' => $token];
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)->assertOk();

        // Mollie still says open: cancelling waits.
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/orders/'.$id.'/cancel')->assertConflict()->assertJsonPath('code', 'payment_running');

        // The payment expires: stock is freed once, cancelling does not free it again.
        $this->mollieStatus = 'expired';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->assertSame('verlopen', WebOrder::query()->whereKey($id)->value('pay_status'));
        $this->assertSame(1, $stock->released);
        $this->postJson('/api/webshop/orders/'.$id.'/cancel')->assertOk()->assertJsonPath('order.status', 'geannuleerd');
        $this->assertSame(1, $stock->released);

        // Mollie later says paid anyway: the order stays cancelled and unpaid, the payment is logged for a refund.
        $this->mollieStatus = 'paid';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->assertSame('verlopen', WebOrder::query()->whereKey($id)->value('pay_status'));
        $this->assertSame('geannuleerd', WebOrder::query()->whereKey($id)->value('status'));
        Event::assertNotDispatched(WebOrderPaid::class);
        $this->assertTrue(AuditEntry::query()->where('event', 'webshop_payment_after_cancel')->exists());
    }

    /**
     * Places an online guest order and starts its payment; gives the order id and the headers of the guest.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function orderWithPayment(): array
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $placed = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated();
        $id = $placed->json('order.id');
        $token = $placed->json('guest_token');
        $this->assertIsString($id);
        $this->assertIsString($token);
        $guest = $headers + ['X-Guest-Token' => $token];
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)->assertOk();

        return [$id, $guest];
    }

    private function mailOn(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
    }

    public function test_a_payment_after_cancel_is_refunded_once_and_the_customer_gets_one_mail(): void
    {
        $this->mailOn();
        $gateway = new FakeRefundGateway;
        $this->app->instance(RefundGateway::class, $gateway);
        [$id] = $this->orderWithPayment();
        $this->mollieStatus = 'expired';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/orders/'.$id.'/cancel')->assertOk();

        $this->mollieStatus = 'paid';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        // The same webhook again changes nothing: one refund, one mail.
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();

        $refund = WebOrderRefund::query()->where('web_order_id', $id)->get();
        $this->assertCount(1, $refund);
        $this->assertSame(1, $gateway->creates);
        Mail::assertQueued(LatePaymentMail::class, 1);
        Mail::assertQueued(LatePaymentMail::class, fn (LatePaymentMail $mail): bool => $mail->hasTo('jan@example.nl')
            && str_contains(implode(' ', $mail->paragraphs), 'was al vervallen of geannuleerd')
            && str_contains(implode(' ', $mail->paragraphs), 'wordt automatisch teruggestort'));
    }

    public function test_a_second_payment_of_a_paid_order_is_refunded_and_the_customer_hears_so(): void
    {
        $this->mailOn();
        $gateway = new FakeRefundGateway;
        $this->app->instance(RefundGateway::class, $gateway);
        [$id, $guest] = $this->orderWithPayment();
        // The first attempt fails, the customer tries again: two payments at Mollie.
        $this->mollieStatus = 'failed';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)->assertOk();
        $this->assertSame(2, WebOrderPayment::query()->where('web_order_id', $id)->count());

        // Both turn out paid: the order is paid once, the second payment goes back.
        $this->mollieStatus = 'paid';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->assertSame('betaald', WebOrder::query()->whereKey($id)->value('pay_status'));
        Mail::assertNotQueued(LatePaymentMail::class);
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1235'])->assertOk();
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1235'])->assertOk();

        $this->assertSame(1, WebOrderRefund::query()->where('web_order_id', $id)->count());
        $this->assertSame(1, $gateway->creates);
        $this->assertTrue(AuditEntry::query()->where('event', 'webshop_payment_duplicate')->exists());
        Mail::assertQueued(LatePaymentMail::class, 1);
        Mail::assertQueued(LatePaymentMail::class, fn (LatePaymentMail $mail): bool => str_contains(implode(' ', $mail->paragraphs), 'twee keer een betaling ontvangen'));
    }

    public function test_the_refund_still_happens_when_the_late_payment_mail_fails(): void
    {
        $this->mailOn();
        $gateway = new FakeRefundGateway;
        $this->app->instance(RefundGateway::class, $gateway);
        [$id] = $this->orderWithPayment();
        $this->mollieStatus = 'expired';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/orders/'.$id.'/cancel')->assertOk();

        $broken = \Mockery::mock(MailManager::class);
        $broken->shouldReceive('to')->andThrow(new \RuntimeException('mail down'));
        Mail::swap($broken);
        $this->mollieStatus = 'paid';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();

        $this->assertSame(1, WebOrderRefund::query()->where('web_order_id', $id)->count());
        $this->assertSame(1, $gateway->creates);
    }

    public function test_paying_again_after_an_expired_payment_holds_the_stock_again(): void
    {
        $stock = $this->stockSpy();
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $placed = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated();
        $id = $placed->json('order.id');
        $token = $placed->json('guest_token');
        $this->assertIsString($id);
        $this->assertIsString($token);
        $guest = $headers + ['X-Guest-Token' => $token];
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)->assertOk();
        $this->mollieStatus = 'expired';
        $this->postJson('/api/shop/orders/'.$id.'/payment/sync', [], $guest)->assertOk()->assertJsonPath('pay_status', 'verlopen');
        $this->assertSame(1, $stock->released);
        $this->assertCount(1, $stock->reserved);

        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)->assertOk();
        $this->assertSame('open', WebOrder::query()->whereKey($id)->value('pay_status'));
        $this->assertCount(2, $stock->reserved);
        $this->assertSame($stock->reserved[0], $stock->reserved[1]);
        $this->assertSame(2, $stock->reserved[1][0]['qty'] ?? null);
    }

    public function test_after_an_expired_payment_a_failed_restart_never_keeps_stock_or_a_lost_payment(): void
    {
        $stock = $this->stockSpy();
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $placed = $this->postJson('/api/shop/orders', $this->order(), $headers)->assertCreated();
        $id = $placed->json('order.id');
        $token = $placed->json('guest_token');
        $this->assertIsString($id);
        $this->assertIsString($token);
        $guest = $headers + ['X-Guest-Token' => $token];
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)->assertOk();
        $this->mollieStatus = 'expired';
        $this->postJson('/api/shop/orders/'.$id.'/payment/sync', [], $guest)->assertOk()->assertJsonPath('pay_status', 'verlopen');

        // Mollie fails after the stock was held again: the stock is freed again and the order stays expired.
        $this->mollieDown = true;
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)->assertStatus(502)->assertJsonPath('code', 'payment_provider_error');
        $this->assertCount(2, $stock->reserved);
        $this->assertSame(2, $stock->released);
        $this->assertSame('verlopen', WebOrder::query()->whereKey($id)->value('pay_status'));
        $this->mollieDown = false;

        $stock->failReserve = true;
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)->assertServerError();
        $this->assertSame(1, $this->molliePayments);
        $this->assertSame('verlopen', WebOrder::query()->whereKey($id)->value('pay_status'));
    }

    /**
     * Binds an OrderStock that remembers what was reserved and how often stock was freed.
     */
    private function stockSpy(): OrderStockSpy
    {
        $spy = new OrderStockSpy;
        $this->app->instance(OrderStock::class, $spy);

        return $spy;
    }

    public function test_order_of_another_tenant_is_not_found(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $customer = $this->customer();
        $headers = $this->shopHeaders();
        $id = $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'payment_method' => 'rekening']), ShopCustomerSession::headers($headers, $customer->id))
            ->assertCreated()->json('order.id');
        $this->assertIsString($id);
        DB::table('web_orders')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->getJson('/api/shop/orders/'.$id, ShopCustomerSession::headers($headers, $customer->id))->assertNotFound();
        $this->getJson('/api/shop/account/orders', ShopCustomerSession::headers($headers, $customer->id))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_webhook_asks_mollie_to_call_again_when_the_payment_could_not_be_checked(): void
    {
        [$id, $guest] = $this->orderWithPayment();
        $this->mollieStatus = 'paid';
        $this->mollieSilent = true;
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertStatus(503);
        // The customer who comes back sees the order as it is.
        $this->postJson('/api/shop/orders/'.$id.'/payment/sync', [], $guest)->assertOk()->assertJsonPath('pay_status', 'open');

        $this->mollieSilent = false;
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->assertSame('betaald', WebOrder::query()->whereKey($id)->value('pay_status'));
    }

    /**
     * Melding: TAK-0387. The webhook and the returning customer check the same payment at once. The second check runs as
     * soon as the first one has changed the payment row and nothing holds it back: with the row and the order in one
     * transaction that is after the first check is completely done.
     */
    public function test_two_checks_at_the_same_moment_never_refund_the_only_payment(): void
    {
        $gateway = new FakeRefundGateway;
        $this->app->instance(RefundGateway::class, $gateway);
        [$id] = $this->orderWithPayment();
        $this->mollieStatus = 'paid';
        $order = WebOrder::query()->findOrFail($id);
        $outside = DB::transactionLevel();
        $second = 0;
        $locked = false;
        DB::listen(function (QueryExecuted $query) use ($order, $outside, &$second, &$locked): void {
            $locked = $locked || (str_contains($query->sql, 'from "web_orders"') && str_contains($query->sql, 'for update'));
            if ($second > 0 || ! str_starts_with($query->sql, 'update "web_order_payments"')) {
                return;
            }
            $second++;
            $this->assertTrue($locked, 'The order is locked before the payment row changes.');
            if (DB::transactionLevel() === $outside) {
                app(OrderPayments::class)->sync($order);
            } else {
                DB::afterCommit(fn () => app(OrderPayments::class)->sync($order));
            }
        });
        app(OrderPayments::class)->sync($order);

        $this->assertSame(1, $second);
        $this->assertSame('betaald', WebOrder::query()->whereKey($id)->value('pay_status'));
        $this->assertSame(0, WebOrderRefund::query()->count());
        $this->assertSame(0, $gateway->creates);
    }

    public function test_a_crash_while_a_late_payment_is_handled_never_loses_its_refund(): void
    {
        $this->mailOn();
        $gateway = new FakeRefundGateway;
        $this->app->instance(RefundGateway::class, $gateway);
        [$id] = $this->orderWithPayment();
        DB::table('web_orders')->where('id', $id)->update(['status' => WebOrder::CANCELLED]);
        $this->mollieStatus = 'paid';
        $crash = true;
        DB::listen(function (QueryExecuted $query) use (&$crash): void {
            if ($crash && str_starts_with($query->sql, 'insert into "web_order_refunds"')) {
                $crash = false;

                throw new \RuntimeException('the process stops here');
            }
        });
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertServerError();
        $this->assertSame('open', WebOrderPayment::query()->value('status'));
        Mail::assertNotQueued(LatePaymentMail::class);

        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->assertSame(1, WebOrderRefund::query()->where('web_order_id', $id)->count());
        $this->assertSame(1, $gateway->creates);
        Mail::assertQueued(LatePaymentMail::class, 1);
    }

    public function test_a_double_payment_sends_back_that_payment_and_not_the_one_that_paid_the_order(): void
    {
        $this->app->instance(RefundGateway::class, new FakeRefundGateway);
        [$id, $guest] = $this->orderWithPayment();
        $this->mollieStatus = 'failed';
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->postJson('/api/shop/orders/'.$id.'/payment', [], $guest)->assertOk();
        $this->mollieStatus = 'paid';
        // The second attempt pays the order, the first one turns out paid later.
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1235'])->assertOk();
        $this->post('/api/public/webshop/payments/'.$id, ['id' => 'tr_test1234'])->assertOk();
        $this->assertSame('tr_test1234', WebOrderRefund::query()->sole()->provider_payment_id);
    }

    public function test_the_vat_of_a_business_order_is_the_same_in_the_mail_the_pdf_and_the_total(): void
    {
        $this->mailOn();
        foreach (['A-1', 'A-2', 'A-3'] as $code) {
            $this->shopArticle($code, 102);
        }
        $body = $this->order(['customer_id' => $this->customer('zakelijk')->id, 'payment_method' => 'rekening', 'shipping_excl_cents' => 0,
            'lines' => [['code' => 'A-1', 'qty' => 1], ['code' => 'A-2', 'qty' => 1], ['code' => 'A-3', 'qty' => 1]]]);
        $this->postJson('/api/shop/orders', $body, ShopCustomerSession::forBody($this->shopHeaders(), $body))->assertCreated();
        $order = WebOrder::query()->sole();
        $this->assertSame([306, 64, 370], [$order->excl_cents, $order->vat_cents, $order->total_incl_cents]);

        Mail::assertQueued(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => str_contains(implode("\n", $mail->paragraphs), '0,64') && ! str_contains(implode("\n", $mail->paragraphs), '0,63'));
        $rows = ManualOrders::vatRows($order, array_values($order->lines->all()));
        $this->assertSame([['rate' => 21, 'excl_cents' => 306, 'vat_cents' => 64]], $rows);
        // An order whose total was the sum of its lines keeps rows that add up to it.
        $order->forceFill(['vat_cents' => 63, 'total_incl_cents' => 369]);
        $this->assertSame([['rate' => 21, 'excl_cents' => 306, 'vat_cents' => 63]], ManualOrders::vatRows($order, array_values($order->lines->all())));
    }
}
