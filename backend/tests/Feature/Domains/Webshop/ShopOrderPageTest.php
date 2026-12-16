<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\MollieGateway;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The order page of the shop on the webshop API (ADR 0091): the final invoice as data and PDF, and an account after a
 * paid guest order, both with the same access as the order itself.
 */
final class ShopOrderPageTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    /** @var array<string, string> */
    private array $headers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        $this->app->instance(PaymentGateway::class, new MollieGateway('test_key'));
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);
        Mail::fake();
        $this->shopArticle('SPR-1', 1000);
        $this->headers = $this->shopHeaders();
    }

    /**
     * A guest order paid online; returns its id and guest token.
     *
     * @return array{string, string}
     */
    private function guestOrder(bool $paid = true, string $email = 'Jan@Example.NL'): array
    {
        $response = $this->postJson('/api/shop/orders', [
            'customer_id' => null,
            'name' => 'Jan Tuin',
            'email' => $email,
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd',
            'shipping_excl_cents' => 595,
            'payment_method' => 'online',
            'lines' => [['code' => 'SPR-1', 'qty' => 1]],
        ], $this->headers)->assertCreated();
        $id = $response->json('order.id');
        $token = $response->json('guest_token');
        $this->assertIsString($id);
        $this->assertIsString($token);
        if ($paid) {
            WebOrder::query()->whereKey($id)->update(['pay_status' => WebOrder::PAY_PAID, 'paid_at' => now()]);
        }

        return [$id, $token];
    }

    private function finalizeWebOrders(bool $on): void
    {
        $settings = app(InvoiceSettings::class);
        $settings->save([...$settings->get(), 'web_orders_finalize' => $on]);
    }

    public function test_invoice_needs_a_shop_client_and_the_access_of_the_order(): void
    {
        [$order, $token] = $this->guestOrder();
        $this->getJson('/api/shop/orders/'.$order.'/invoice')->assertUnauthorized();
        $this->getJson('/api/shop/orders/'.$order.'/invoice', $this->headers)->assertNotFound()->assertJsonPath('code', 'order_not_found');
        $this->getJson('/api/shop/orders/'.$order.'/invoice', $this->headers + ['X-Guest-Token' => 'gst_wrong'])->assertNotFound()->assertJsonPath('code', 'order_not_found');
        $this->getJson('/api/shop/orders/'.$order.'/invoice.pdf', $this->headers + ['X-Guest-Token' => 'gst_wrong'])->assertNotFound();
        // Paid, but no invoice made yet.
        $this->getJson('/api/shop/orders/'.$order.'/invoice', $this->headers + ['X-Guest-Token' => $token])->assertNotFound()->assertJsonPath('code', 'invoice_not_found');

        $this->assertNotNull(app(WebOrderInvoicer::class)->invoice($order));
        $number = $this->getJson('/api/shop/orders/'.$order.'/invoice', $this->headers + ['X-Guest-Token' => $token])->assertOk()
            ->assertJsonPath('invoice.status', 'betaald')->assertJsonPath('invoice.date', now('Europe/Amsterdam')->toDateString())->json('invoice.number');
        $this->assertIsString($number);
        $pdf = $this->get('/api/shop/orders/'.$order.'/invoice.pdf', $this->headers + ['X-Guest-Token' => $token])->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'attachment; filename="factuur-'.$number.'.pdf"');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
    }

    public function test_customer_sees_only_the_invoice_of_an_own_order_and_never_a_draft(): void
    {
        $customer = $this->customer();
        $order = $this->postJson('/api/shop/orders', [
            'customer_id' => $customer->id, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd', 'shipping_excl_cents' => 595, 'payment_method' => 'rekening', 'lines' => [['code' => 'SPR-1', 'qty' => 1]],
        ], $this->headers)->assertCreated()->json('order.id');
        $this->assertIsString($order);
        WebOrder::query()->whereKey($order)->update(['paid_at' => now()]);
        $this->finalizeWebOrders(false);
        $this->assertNotNull(app(WebOrderInvoicer::class)->invoice($order));

        $this->getJson('/api/shop/orders/'.$order.'/invoice?customer_id='.$this->customer()->id, $this->headers)->assertNotFound()->assertJsonPath('code', 'order_not_found');
        $this->getJson('/api/shop/orders/'.$order.'/invoice?customer_id='.$customer->id, $this->headers)->assertNotFound()->assertJsonPath('code', 'invoice_not_found');
        $this->getJson('/api/shop/orders/'.$order.'/invoice.pdf?customer_id='.$customer->id, $this->headers)->assertNotFound()->assertJsonPath('code', 'invoice_not_found');
    }

    public function test_guest_makes_an_account_after_a_paid_order_and_only_that_order_is_linked(): void
    {
        [$unpaid, $unpaidToken] = $this->guestOrder(paid: false, email: 'ander@example.nl');
        [$order, $token] = $this->guestOrder();
        $body = ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        $this->postJson('/api/shop/orders/'.$order.'/account', $body)->assertUnauthorized();
        $this->postJson('/api/shop/orders/'.$order.'/account', $body, $this->headers)->assertNotFound();
        $this->postJson('/api/shop/orders/'.$order.'/account', $body, $this->headers + ['X-Guest-Token' => $unpaidToken])->assertNotFound();
        $this->postJson('/api/shop/orders/'.$order.'/account', ['password' => 'kort', 'password_confirmation' => 'anders'], $this->headers + ['X-Guest-Token' => $token])
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->postJson('/api/shop/orders/'.$unpaid.'/account', $body, $this->headers + ['X-Guest-Token' => $unpaidToken])
            ->assertConflict()->assertJsonPath('code', 'order_not_paid');

        // Without mail the account is signed in at once, as registering.
        $session = $this->postJson('/api/shop/orders/'.$order.'/account', $body, $this->headers + ['X-Guest-Token' => $token])->assertCreated()
            ->assertJsonPath('pending_verification', false)->assertJsonPath('account.email', 'jan@example.nl')->json('session');
        $this->assertIsString($session);
        $customer = Customer::query()->where('email', 'jan@example.nl')->sole();
        $this->assertSame($customer->id, WebOrder::query()->findOrFail($order)->customer_id);
        $this->assertNull(WebOrder::query()->findOrFail($unpaid)->customer_id);
        $this->assertSame('Jan Tuin', $customer->name);

        // Linked once; the guest token is wiped, the new account sees the order.
        $this->postJson('/api/shop/orders/'.$order.'/account', $body, $this->headers + ['X-Guest-Token' => $token])->assertNotFound();
        $this->getJson('/api/shop/orders/'.$order, $this->headers + ['X-Guest-Token' => $token])->assertNotFound();
        $this->getJson('/api/shop/orders/'.$order, $this->headers + ['X-Shop-Session' => $session])->assertOk()
            ->assertJsonPath('order.customer_id', $customer->id)->assertJsonPath('order.guest', false);
        $this->assertNull(WebOrder::query()->whereKey($order)->value('guest_token_sealed'));
    }

    public function test_an_address_with_an_account_is_refused_and_the_order_stays_a_guest_order(): void
    {
        User::factory()->create(['email' => 'jan@example.nl']);
        [$order, $token] = $this->guestOrder();
        $this->postJson('/api/shop/orders/'.$order.'/account', ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD], $this->headers + ['X-Guest-Token' => $token])
            ->assertConflict()->assertJsonPath('code', 'email_taken');
        $this->assertNull(WebOrder::query()->findOrFail($order)->customer_id);
        $this->assertSame(0, Customer::query()->count());
    }

    public function test_with_mail_the_address_is_confirmed_first_and_the_register_limit_applies(): void
    {
        $settings = app(Settings::class);
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
        [$order, $token] = $this->guestOrder();
        $body = ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->postJson('/api/shop/orders/'.$order.'/account', $body, $this->headers + ['X-Guest-Token' => $token, 'X-Shop-Visitor' => 'bezoeker-1'])->assertCreated()
            ->assertJsonPath('pending_verification', true)->assertJsonPath('session', null);
        $this->assertNull(User::query()->where('email', 'jan@example.nl')->value('email_verified_at'));

        // The same limit as registering: five per visitor per hour.
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/shop/account/register', ['form_ms' => 5000, 'name' => 'X', 'email' => 'x'.$i.'@example.nl', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD], $this->headers + ['X-Shop-Visitor' => 'bezoeker-1'])->assertCreated();
        }
        [$second, $secondToken] = $this->guestOrder(email: 'piet@example.nl');
        $this->postJson('/api/shop/orders/'.$second.'/account', $body, $this->headers + ['X-Guest-Token' => $secondToken, 'X-Shop-Visitor' => 'bezoeker-1'])->assertTooManyRequests();
    }
}
