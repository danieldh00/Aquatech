<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Invoices\Invoice;
use App\Domains\Webshop\OnAccount\OnAccount;
use App\Domains\Webshop\Orders\OrderPaymentReminders;
use App\Domains\Webshop\Orders\UnpaidOrders;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Ordering on account only with permission on the customer card, and paying up front for everybody else
 * (ADR 0173, Melding: TAK-0371).
 */
final class OnAccountTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withOnlinePayment();
    }

    private function stocked(string $code, string $quantity): void
    {
        $article = $this->shopArticle($code, 1000, ['weight_grams' => 100]);
        $this->actingAs(User::factory()->staff()->create());
        $this->receive($article, $quantity);
    }

    private function path(string $customerId): string
    {
        return '/api/customers/'.$customerId.'/on-account';
    }

    /**
     * A sales order entered by staff.
     *
     * @return array<string, mixed>
     */
    private function sale(string $customerId, int $qty = 2): array
    {
        $order = $this->postJson('/api/webshop/manual-orders', ['customer_id' => $customerId, 'source' => 'telefoon', 'shipping_method' => 'ophalen', 'lines' => [['code' => 'SPR-1', 'qty' => $qty]]])->assertCreated()->json('id');
        $this->assertIsString($order);
        $order = $this->getJson('/api/webshop/orders/'.$order)->assertOk()->json('order');
        $this->assertIsArray($order);

        /** @var array<string, mixed> */
        return $order;
    }

    private function invoice(string $customerId, int $cents, string $due, string $status = Invoice::FINAL, ?string $creditOf = null): string
    {
        $invoice = new Invoice;
        $invoice->forceFill([
            'kind' => $creditOf === null ? Invoice::INVOICE : Invoice::CREDIT, 'status' => $status, 'customer_id' => $customerId, 'customer' => ['name' => 'Tuin BV'], 'customer_name' => 'Tuin BV', 'number' => 'F-'.Str::random(6),
            'invoice_date' => '2026-01-01', 'due_date' => $due, 'total_cents' => $cents, 'excl_cents' => $cents, 'vat_cents' => 0, 'vat_breakdown' => [], 'credit_of_id' => $creditOf,
        ])->save();

        return $invoice->id;
    }

    public function test_only_an_administrator_changes_the_permission(): void
    {
        $customer = $this->customer('zakelijk', ['on_account_allowed' => false]);
        $this->getJson($this->path($customer->id))->assertUnauthorized();
        $this->putJson($this->path($customer->id), [])->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('kantoor')->create());
        $this->getJson($this->path($customer->id))->assertForbidden();
        $this->putJson($this->path($customer->id), ['allowed' => true, 'limit_cents' => null])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson($this->path(Str::uuid()->toString()))->assertNotFound();
        $this->putJson($this->path(Str::uuid()->toString()), ['allowed' => true, 'limit_cents' => null])->assertNotFound();
        $other = $this->customer('zakelijk');
        DB::table('customers')->where('id', $other->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson($this->path($other->id))->assertNotFound();
        $this->putJson($this->path($other->id), ['allowed' => true, 'limit_cents' => null])->assertNotFound();
        $this->putJson($this->path($customer->id), ['allowed' => 'soms', 'limit_cents' => -1])->assertUnprocessable()->assertJsonValidationErrors(['allowed', 'limit_cents']);
        $this->getJson($this->path($customer->id))->assertOk()->assertJsonPath('on_account.allowed', false)->assertJsonPath('on_account.limit_cents', null)->assertJsonPath('on_account.open_cents', 0);
        $this->putJson($this->path($customer->id), ['allowed' => true, 'limit_cents' => 250000])->assertOk()->assertJsonPath('on_account.allowed', true)->assertJsonPath('on_account.limit_cents', 250000);
        $this->assertDatabaseHas('audit_log', ['event' => 'klant_op_rekening']);
    }

    public function test_the_maximum_counts_open_invoices_orders_and_this_order(): void
    {
        $customer = $this->customer('zakelijk', ['on_account_limit_cents' => 10000]);
        $rule = app(OnAccount::class);
        $future = now()->addDays(10)->toDateString();
        $this->assertTrue($rule->decide($customer->id, 10000)['allowed']);
        $this->assertSame(OnAccount::LIMIT, $rule->decide($customer->id, 10001)['reason']);

        $open = $this->invoice($customer->id, 6000, $future);
        $this->invoice($customer->id, 9999, $future, Invoice::PAID);
        $this->assertTrue($rule->decide($customer->id, 4000)['allowed']);
        $this->assertFalse($rule->decide($customer->id, 4001)['allowed']);
        // A credit note on it makes room again.
        $this->invoice($customer->id, -2000, $future, Invoice::FINAL, $open);
        $this->assertTrue($rule->decide($customer->id, 6000)['allowed']);

        // An order on account that is not invoiced yet counts too: 12.10.
        $this->stocked('SPR-1', '10');
        $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]], ['customer_id' => $customer->id]);
        $ordered = (int) WebOrder::query()->sole()->total_incl_cents;
        $this->assertSame(4000 + $ordered, $rule->position($customer->id)['open_cents']);
        $this->assertTrue($rule->decide($customer->id, 6000 - $ordered)['allowed']);
        $this->assertFalse($rule->decide($customer->id, 6001 - $ordered)['allowed']);
    }

    public function test_the_deposit_of_a_quote_comes_off_its_orders_once(): void
    {
        $customer = $this->customer('zakelijk', ['on_account_limit_cents' => 100000]);
        $rule = app(OnAccount::class);
        $quote = Str::uuid()->toString();
        DB::table('quotes')->insert(['id' => $quote, 'tenant_id' => $customer->tenant_id, 'number' => 'OF-TEST-1', 'title' => 'Beregening', 'customer_id' => $customer->id, 'customer' => '{}', 'quote_date' => '2026-01-01', 'valid_until' => '2026-02-01', 'vat_breakdown' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        // A deposit of 500,00 that is paid but not deducted yet.
        $deposit = $this->invoice($customer->id, 50000, now()->addDays(10)->toDateString(), Invoice::PAID);
        Invoice::query()->whereKey($deposit)->update(['quote_id' => $quote, 'deposit' => json_encode(['quote_number' => 'OF-TEST-1']), 'prices_incl' => true]);
        DB::table('invoice_lines')->insert(['id' => Str::uuid()->toString(), 'tenant_id' => $customer->tenant_id, 'invoice_id' => $deposit, 'position' => 1, 'description' => 'Aanbetaling', 'quantity_hundredths' => 100, 'unit_price_cents' => 50000, 'amount_cents' => 50000, 'vat_rate' => 21]);
        $this->assertTrue($rule->decide($customer->id, 150000, $quote)['allowed']);
        $this->assertFalse($rule->decide($customer->id, 150001, $quote)['allowed']);

        // The first order of the quote (12,10) uses its part of the deposit; the next one only gets what is left.
        $this->stocked('SPR-1', '10');
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]], ['customer_id' => $customer->id]);
        DB::table('web_orders')->where('id', $id)->update(['quote_id' => $quote, 'total_incl_cents' => 100000]);
        $this->assertSame(50000, $rule->position($customer->id)['open_cents']);
        $this->assertTrue($rule->decide($customer->id, 50000, $quote)['allowed']);
        $this->assertFalse($rule->decide($customer->id, 50001, $quote)['allowed']);
    }

    public function test_additions_to_a_paid_order_count_until_they_are_invoiced(): void
    {
        $this->stocked('SPR-1', '10');
        $customer = $this->customer('zakelijk', ['on_account_limit_cents' => 3000]);
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]], ['customer_id' => $customer->id]);
        // Paid, but its invoice is not made yet: neither is the one for what is added.
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald', 'paid_at' => now()]);
        $add = ['customer_id' => $customer->id, 'changes' => [['op' => 'add', 'code' => 'SPR-1', 'qty' => 2]]];
        $headers = ShopCustomerSession::headers($this->shopHeaders(), $customer->id);
        $this->postJson('/api/shop/account/orders/'.$id.'/changes', $add, $headers)->assertOk();
        $this->assertSame(2420, app(OnAccount::class)->position($customer->id)['open_cents']);
        $this->postJson('/api/shop/account/orders/'.$id.'/changes', $add, $headers)->assertConflict()->assertJsonPath('code', 'on_account_not_allowed');

        // Without the permission nothing is added at all.
        DB::table('customers')->where('id', $customer->id)->update(['on_account_allowed' => false, 'on_account_limit_cents' => null]);
        $this->postJson('/api/shop/account/orders/'.$id.'/changes', $add, $headers)->assertConflict()->assertJsonPath('code', 'on_account_not_allowed');
        $this->assertSame(1, DB::table('web_order_changes')->count());
    }

    public function test_an_overdue_invoice_means_paying_up_front(): void
    {
        $customer = $this->customer('zakelijk');
        $rule = app(OnAccount::class);
        $id = $this->invoice($customer->id, 100, now('Europe/Amsterdam')->toDateString());
        $this->assertTrue($rule->decide($customer->id, 1)['allowed']);
        Invoice::query()->whereKey($id)->update(['due_date' => now('Europe/Amsterdam')->subDay()->toDateString()]);
        $this->assertSame(OnAccount::OVERDUE, $rule->decide($customer->id, 1)['reason']);
        $this->assertSame(OnAccount::NOT_ENABLED, $rule->decide(null, 1)['reason']);
    }

    public function test_a_sales_order_without_permission_is_picked_only_after_the_payment_is_registered(): void
    {
        $this->stocked('SPR-1', '10');
        $customer = $this->customer('zakelijk', ['on_account_allowed' => false, 'email' => 'inkoop@example.nl', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"]);
        $admin = User::factory()->admin()->create(['name' => 'Bea Beheer']);
        $this->actingAs($admin);
        $order = $this->sale($customer->id);
        $id = $order['id'];
        $this->assertIsString($id);
        $this->assertSame('online', $order['payment_method']);
        $this->assertSame('open', $order['pay_status']);
        $this->getJson('/api/webshop/orders/'.$id)->assertOk()->assertJsonPath('prepayment.due_cents', $order['total_incl_cents'])->assertJsonPath('prepayment.registered_by', null);

        $pick = ['lines' => [['line_id' => $this->lineId($id, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0];
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', $pick)->assertClientError();
        $this->assertSame(0, DB::table('web_order_shipments')->where('web_order_id', $id)->count());

        // It does not lapse and no reminder of the shop goes out, also after days.
        $this->travel(5)->days();
        app(UnpaidOrders::class)->expire();
        app(OrderPaymentReminders::class)->send();
        $this->assertSame('nieuw', WebOrder::query()->findOrFail($id)->status);

        $this->postJson('/api/webshop/orders/'.$id.'/payment-received')->assertUnprocessable()->assertJsonValidationErrors('due_cents');
        $this->postJson('/api/webshop/orders/'.$id.'/payment-received', ['due_cents' => 1])->assertConflict()->assertJsonPath('code', 'amount_changed');
        $due = ['due_cents' => $order['total_incl_cents']];
        $this->postJson('/api/webshop/orders/'.$id.'/payment-received', $due)->assertOk()->assertJsonPath('order.pay_status', 'betaald');
        $this->getJson('/api/webshop/orders/'.$id)->assertOk()->assertJsonPath('prepayment.registered_by', 'Bea Beheer');
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop_order_payment_registered', 'user_id' => $admin->id]);
        $this->assertSame(Invoice::PAID, Invoice::query()->where('web_order_id', $id)->sole()->status);
        $this->postJson('/api/webshop/orders/'.$id.'/payment-received', $due)->assertConflict()->assertJsonPath('code', 'already_paid');
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', $pick)->assertCreated();
    }

    public function test_the_same_customer_orders_on_account_after_the_permission(): void
    {
        $this->stocked('SPR-1', '10');
        $customer = $this->customer('zakelijk', ['on_account_allowed' => false, 'email' => 'inkoop@example.nl', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"]);
        $this->actingAs(User::factory()->admin()->create());
        $entry = ['customer_id' => $customer->id, 'shipping_method' => 'ophalen', 'lines' => [['code' => 'SPR-1', 'qty' => 1]]];
        $this->postJson('/api/webshop/order-entry/price', $entry)->assertOk()->assertJsonPath('payment.method', 'online')->assertJsonPath('payment.reason', 'not_enabled');
        $this->putJson($this->path($customer->id), ['allowed' => true, 'limit_cents' => null])->assertOk();
        $this->postJson('/api/webshop/order-entry/price', $entry)->assertOk()->assertJsonPath('payment.method', 'rekening');
        $order = $this->sale($customer->id, 1);
        $this->assertSame('rekening', $order['payment_method']);
        $this->assertIsString($order['id']);
        // Nothing to register on an order on account.
        $this->postJson('/api/webshop/orders/'.$order['id'].'/payment-received', ['due_cents' => 0])->assertConflict()->assertJsonPath('code', 'not_registrable');
    }

    public function test_registering_a_payment_needs_the_right_and_an_order(): void
    {
        $id = Str::uuid()->toString();
        $this->postJson('/api/webshop/orders/'.$id.'/payment-received')->assertUnauthorized();
        $this->getJson('/api/webshop/orders/'.$id.'/terms')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson('/api/webshop/orders/'.$id.'/payment-received')->assertForbidden();
        $this->getJson('/api/webshop/orders/'.$id.'/terms')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/orders/'.$id.'/payment-received', ['due_cents' => 0])->assertNotFound();
        $this->getJson('/api/webshop/orders/'.$id.'/terms')->assertNotFound();
    }

    public function test_an_order_at_a_work_order_counts_until_the_work_order_is_invoiced(): void
    {
        $customer = $this->customer('zakelijk', ['on_account_limit_cents' => 10000]);
        $this->stocked('SPR-1', '10');
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['customer_id' => $customer->id]);
        $ordered = (int) WebOrder::query()->sole()->total_incl_cents;
        $this->actingAs(User::factory()->admin()->create());
        $workOrder = $this->postJson('/api/workorders', ['order_id' => $id])->assertCreated()->json('id');
        $this->assertIsString($workOrder);
        $this->assertSame(WebOrder::WORK_ORDER, WebOrder::query()->whereKey($id)->value('status'));

        $rule = app(OnAccount::class);
        $this->assertSame($ordered, $rule->position($customer->id)['open_cents']);
        $this->assertFalse($rule->decide($customer->id, 10001 - $ordered)['allowed']);

        // Its invoice takes over; a concept is not an invoice yet.
        $invoice = $this->invoice($customer->id, 5000, now()->addDays(10)->toDateString());
        DB::table('invoices')->where('id', $invoice)->update(['work_order_id' => $workOrder, 'status' => Invoice::DRAFT, 'number' => null]);
        $this->assertSame($ordered, $rule->position($customer->id)['open_cents']);
        DB::table('invoices')->where('id', $invoice)->update(['status' => Invoice::FINAL, 'number' => 'F-1']);
        $this->assertSame(5000, $rule->position($customer->id)['open_cents']);
    }
}
