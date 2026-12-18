<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\VatChecker;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\MollieGateway;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderConfirmationMail;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\WebshopOn;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Business customers in the webshop API (ADR 0092): VAT shifted to the buyer when ordering (decided here, never by the
 * shop), the invoice of such an order, wholesale details on the account and asking for a business account.
 */
final class BusinessOrdersTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    /** What the fake VIES answers: geldig, ongeldig or down. */
    private string $vies = 'geldig';

    /** @var list<array<array-key, mixed>> bodies sent to VIES */
    private array $viesCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
        $this->app->instance(PaymentGateway::class, new MollieGateway('test_key'));
        Mail::fake();
        Http::fake(function (ClientRequest $request) {
            if (str_starts_with($request->url(), VatChecker::URL)) {
                $this->viesCalls[] = $request->data();
                if ($this->vies === 'down') {
                    return Http::response('', 503);
                }

                return Http::response(['valid' => $this->vies === 'geldig', 'name' => 'Jardin SA', 'requestIdentifier' => 'WAPIAAAAZ1x2y3']);
            }

            return Http::response('', 200);
        });
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech Service', 'vatNumber' => 'NL123456789B01']);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function order(array $fields = []): array
    {
        return [
            'customer_id' => null,
            'name' => 'Jean Jardin',
            'email' => 'jean@example.be',
            'address' => $this->addressIn('BE'),
            'form_ms' => 5000, 'shipping_method' => 'dpd',
            'shipping_excl_cents' => 1000,
            'payment_method' => 'rekening',
            'lines' => [['code' => 'SPR-1', 'qty' => 2]],
            ...$fields,
        ];
    }

    /**
     * The delivery address of the test order in another country.
     *
     * @return array<string, string>
     */
    private function addressIn(string $country): array
    {
        return ['name' => 'Jean Jardin', 'company' => 'Jardin SA', 'street' => 'Rue Haute', 'house_number' => '1', 'postcode' => '1000', 'city' => 'Brussel', 'country' => $country];
    }

    private function businessCustomer(string $vatNumber = 'BE0123456789', ?string $status = null): Customer
    {
        return $this->customer('zakelijk', ['company_name' => 'Jardin SA', 'vat_number' => $vatNumber, 'vat_status' => $status, 'email' => strtolower($vatNumber).'@example.be']);
    }

    public function test_vat_is_shifted_for_an_approved_business_customer_abroad_with_evidence(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $customer = $this->businessCustomer();
        // A complete Graph mail account, so the confirmation is queued.
        $settings = app(Settings::class);
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');

        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'vat_shift' => true]), ShopCustomerSession::headers($this->shopHeaders(), $customer->id))
            ->assertCreated()
            ->assertJsonPath('order.vat_shifted', true)
            ->assertJsonPath('order.vat_number', 'BE0123456789')
            ->assertJsonPath('order.vat_check.status', 'geldig')
            ->assertJsonPath('order.vat_check.request_id', 'WAPIAAAAZ1x2y3')
            // 2 x 10,00 + 10,00 shipping, all without VAT.
            ->assertJsonPath('order.excl_cents', 3000)
            ->assertJsonPath('order.vat_cents', 0)
            ->assertJsonPath('order.shipping_vat_cents', 0)
            ->assertJsonPath('order.total_incl_cents', 3000)
            ->assertJsonPath('order.lines.0.vat_rate', 0)
            ->assertJsonPath('order.lines.0.line_incl_cents', 2000);

        // The own VAT number goes along as requester (request identifier), and the check is kept on the customer.
        $this->assertSame('NL', $this->viesCalls[0]['requesterMemberStateCode'] ?? null);
        $this->assertSame('geldig', $customer->fresh()?->vat_status);
        Mail::assertQueued(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->vatShiftedNumber === 'BE0123456789');
    }

    public function test_the_invoice_of_a_shifted_order_is_reverse_charged_with_the_order_total(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $customer = $this->businessCustomer();
        $id = $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'vat_shift' => true]), ShopCustomerSession::headers($this->shopHeaders(), $customer->id))
            ->assertCreated()->json('order.id');
        $this->assertIsString($id);
        WebOrder::query()->whereKey($id)->update(['paid_at' => now(), 'pay_status' => 'betaald']);

        $invoice = app(WebOrderInvoicer::class)->invoice($id);
        $this->assertNotNull($invoice);
        $this->assertTrue($invoice->vat_reverse_charge);
        $this->assertSame(0, $invoice->vat_cents);
        $this->assertSame(3000, $invoice->total_cents);
        $this->assertSame('BE0123456789', $invoice->customer['vat_number'] ?? null);
    }

    public function test_guest_netherlands_pickup_and_a_private_customer_are_never_shifted(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $this->postJson('/api/shop/orders', $this->order(['payment_method' => 'online', 'vat_shift' => true]), $headers)
            ->assertUnprocessable()->assertJsonPath('code', 'vat_shift_guest');

        $dutch = $this->businessCustomer('NL123456789B02');
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $dutch->id, 'vat_shift' => true, 'address' => $this->addressIn('NL')]), ShopCustomerSession::headers($headers, $dutch->id))
            ->assertUnprocessable()->assertJsonPath('code', 'vat_shift_not_allowed');

        $customer = $this->businessCustomer();
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'vat_shift' => true, 'shipping_method' => 'ophalen', 'shipping_excl_cents' => 0]), ShopCustomerSession::headers($headers, $customer->id))
            ->assertUnprocessable()->assertJsonPath('code', 'vat_shift_not_allowed');
        // A number of another country than the delivery address shifts nothing.
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'vat_shift' => true, 'address' => $this->addressIn('DE')]), ShopCustomerSession::headers($headers, $customer->id))
            ->assertUnprocessable()->assertJsonPath('code', 'vat_shift_not_allowed');

        // Asked for, not yet approved: the group is still particulier.
        $private = $this->customer('particulier', ['vat_number' => 'BE0123456789', 'business_requested_at' => now()]);
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $private->id, 'vat_shift' => true]), ShopCustomerSession::headers($headers, $private->id))
            ->assertUnprocessable()->assertJsonPath('code', 'vat_shift_not_allowed');
        $this->assertSame(0, DB::table('web_orders')->count());
        $this->assertSame([], $this->viesCalls);

        // Without asking, a business order abroad keeps its VAT.
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id]), ShopCustomerSession::headers($headers, $customer->id))
            ->assertCreated()->assertJsonPath('order.vat_shifted', false)->assertJsonPath('order.vat_cents', 630);
    }

    public function test_vies_invalid_refuses_and_vies_down_needs_an_earlier_valid_check(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $customer = $this->businessCustomer();

        $this->vies = 'ongeldig';
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'vat_shift' => true]), ShopCustomerSession::headers($headers, $customer->id))
            ->assertConflict()->assertJsonPath('code', 'vat_invalid');
        $this->assertSame('ongeldig', $customer->fresh()?->vat_status);

        $this->vies = 'down';
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'vat_shift' => true]), ShopCustomerSession::headers($headers, $customer->id))
            ->assertConflict()->assertJsonPath('code', 'vat_unverified');
        $this->assertSame(0, DB::table('web_orders')->count());

        $checked = $this->businessCustomer('BE0987654321', 'geldig');
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $checked->id, 'vat_shift' => true]), ShopCustomerSession::headers($headers, $checked->id))
            ->assertCreated()->assertJsonPath('order.vat_shifted', true)->assertJsonPath('order.vat_check.status', 'onbereikbaar');
    }

    public function test_an_order_keeps_the_vat_evidence_without_shifting_and_it_can_be_checked_again(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $this->vies = 'down';
        $customer = $this->businessCustomer();
        $id = $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id]), ShopCustomerSession::headers($headers, $customer->id))
            ->assertCreated()
            ->assertJsonPath('order.vat_shifted', false)
            ->assertJsonPath('order.vat_number', 'BE0123456789')
            ->assertJsonPath('order.vat_check.status', 'onbereikbaar')
            ->json('order.id');
        $this->assertIsString($id);

        $this->postJson('/api/webshop/orders/'.$id.'/vat-check')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson('/api/webshop/orders/'.$id.'/vat-check')->assertForbidden();

        $this->vies = 'geldig';
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/orders/'.$id.'/vat-check')
            ->assertOk()
            ->assertJsonPath('order.vat_check.status', 'geldig')
            ->assertJsonPath('order.vat_cents', 630);
        $this->postJson('/api/webshop/orders/00000000-0000-4000-8000-000000000000/vat-check')->assertNotFound();
    }

    public function test_a_vat_number_typed_at_checkout_is_checked_and_kept_on_the_order_without_changing_the_vat(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $private = $this->customer('particulier', ['email' => 'prive@example.nl']);

        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $private->id, 'vat_number' => 'be 0123.456.789', 'address' => $this->addressIn('NL')]), ShopCustomerSession::headers($headers, $private->id))
            ->assertCreated()
            ->assertJsonPath('order.vat_shifted', false)
            ->assertJsonPath('order.vat_number', 'BE0123456789')
            ->assertJsonPath('order.vat_check.status', 'geldig')
            ->assertJsonPath('order.vat_check.name', 'Jardin SA');

        // VIES down: the order still goes through and is marked to check again.
        $this->vies = 'down';
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $private->id, 'vat_number' => 'BE0123456789', 'lines' => [['code' => 'SPR-1', 'qty' => 3]]]), ShopCustomerSession::headers($headers, $private->id))
            ->assertCreated()
            ->assertJsonPath('order.vat_check.status', 'onbereikbaar');

        // A malformed number is invalid without asking VIES.
        $calls = count($this->viesCalls);
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $private->id, 'vat_number' => 'XX123', 'lines' => [['code' => 'SPR-1', 'qty' => 4]]]), ShopCustomerSession::headers($headers, $private->id))
            ->assertCreated()
            ->assertJsonPath('order.vat_check.status', 'ongeldig');
        $this->assertCount($calls, $this->viesCalls);
    }

    public function test_a_guest_vat_number_is_ignored(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $this->postJson('/api/shop/orders', $this->order(['vat_number' => 'BE0123456789', 'address' => $this->addressIn('NL'), 'payment_method' => 'online']), $this->shopHeaders())
            ->assertCreated()
            ->assertJsonPath('order.vat_number', null)
            ->assertJsonPath('order.vat_check', null);
        $this->assertSame([], $this->viesCalls);
    }

    public function test_an_order_without_a_vat_number_or_with_the_vat_shifted_cannot_be_checked_again(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $headers = $this->shopHeaders();
        $this->actingAs(User::factory()->admin()->create());

        $plain = $this->postJson('/api/shop/orders', $this->order(['customer_id' => $this->customer()->id]), ShopCustomerSession::headers($headers, $this->customer()->id))->assertCreated()->json('order.id');
        $this->assertIsString($plain);
        $this->postJson('/api/webshop/orders/'.$plain.'/vat-check')->assertConflict()->assertJsonPath('code', 'invalid_state');

        $customer = $this->businessCustomer();
        $shifted = $this->postJson('/api/shop/orders', $this->order(['customer_id' => $customer->id, 'vat_shift' => true]), ShopCustomerSession::headers($headers, $customer->id))->assertCreated()->json('order.id');
        $this->assertIsString($shifted);
        $this->postJson('/api/webshop/orders/'.$shifted.'/vat-check')->assertConflict()->assertJsonPath('code', 'invalid_state');
    }

    public function test_orders_keep_the_price_rules_private_never_category_discount_wholesale_highest(): void
    {
        $category = $this->category('Sproeiers', $this->category('Beregening'));
        $this->shopArticle('SPR-1', 1000, ['category_id' => $category->id], ['price_tiers' => [['min_qty' => 2, 'discount_bp' => 500]]]);
        $this->categoryDiscount($category, 1000);
        $headers = $this->shopHeaders();

        $private = $this->customer('particulier', ['email' => 'p@example.nl']);
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $private->id]), ShopCustomerSession::headers($headers, $private->id))
            ->assertCreated()->assertJsonPath('order.lines.0.unit_incl_cents', 1210);

        // Wholesale: tier 5%, price group 10% (Prijsafspraken, ADR 0150): the lowest price wins, never added up.
        $group = $this->priceGroup('Groothandel 8%', [$category->id => -1000]);
        $wholesale = $this->customer('zakelijk', ['wholesale' => true, 'wholesale_discount_bp' => 800, 'email' => 'w@example.nl', 'price_group_id' => $group]);
        $this->postJson('/api/shop/orders', $this->order(['customer_id' => $wholesale->id]), ShopCustomerSession::headers($headers, $wholesale->id))
            ->assertCreated()->assertJsonPath('order.wholesale', true)->assertJsonPath('order.lines.0.unit_excl_cents', 900);
    }

    public function test_the_account_shows_wholesale_and_vat_and_a_private_customer_can_ask_for_business(): void
    {
        $register = fn (string $email) => $this->postJson('/api/shop/account/register', [
            'form_ms' => 5000, 'name' => 'Jan Tuin', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $this->shopHeaders())->assertCreated()->json('session');
        $session = $register('jan@example.nl');
        $this->assertIsString($session);
        $headers = $this->shopHeaders() + ['X-Shop-Session' => $session];

        $this->postJson('/api/shop/account/business-request', ['company_name' => 'Tuin BV'], $this->shopHeaders())->assertUnauthorized();
        $this->postJson('/api/shop/account/business-request', ['company_name' => '', 'kvk_number' => '12', 'vat_number' => 'XX1'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors(['company_name', 'kvk_number', 'vat_number']);
        // VIES calls the number invalid: the request waits for staff (a valid one lands in group Basis, SignUpsTest).
        $this->vies = 'ongeldig';
        $this->postJson('/api/shop/account/business-request', ['company_name' => 'Tuin BV', 'kvk_number' => '12345678', 'vat_number' => 'be 0123.456.789', 'form_ms' => 5000], $headers)
            ->assertOk()
            ->assertJsonPath('account.customer.business_requested', true)
            ->assertJsonPath('account.customer.group', 'particulier')
            // A requested number is not approved: it is not shown as the VAT number of the account.
            ->assertJsonPath('account.customer.vat_number', null);
        $customer = Customer::query()->where('email', 'jan@example.nl')->firstOrFail();
        $this->assertSame('BE0123456789', $customer->vat_number);

        // Approved by staff as wholesale customer: the account shows the mark, the discount and the VAT number.
        $customer->forceFill(['customer_group' => 'zakelijk', 'wholesale' => true, 'wholesale_discount_bp' => 1200])->save();
        $this->getJson('/api/shop/account', $headers)->assertOk()
            ->assertJsonPath('account.customer.wholesale', true)
            ->assertJsonPath('account.customer.wholesale_discount_bp', 1200)
            ->assertJsonPath('account.customer.vat_number', 'BE0123456789');
        $this->postJson('/api/shop/account/business-request', ['company_name' => 'Tuin BV', 'kvk_number' => '12345678', 'form_ms' => 5000], $headers)
            ->assertConflict()->assertJsonPath('code', 'business_not_possible');
        $this->assertNotNull(User::query()->where('email', 'jan@example.nl')->value('id'));
    }
}
