<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\Orders\LatePayments;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPayment;
use App\Domains\Webshop\Refunds\RefundGateway;
use App\Domains\Webshop\Refunds\Refunds;
use App\Domains\Webshop\Refunds\WebOrderRefund;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * Melding: TAK-0529. An order whose payment went back is not picked and can be cancelled, a refund without a return asks
 * for a credit note, a refund that fails is an open task, and the rest of a partly shipped order can be dropped.
 */
final class PaidBackOrdersTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private FakeRefundGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
        $this->gateway = new FakeRefundGateway;
        $this->app->instance(RefundGateway::class, $this->gateway);
        $this->actingAs(User::factory()->admin()->create());
    }

    private function stocked(string $code, string $quantity): Article
    {
        $article = $this->shopArticle($code, 1000);
        $this->receive($article, $quantity);

        return $article;
    }

    /** An order of 5 pieces of SPR-1 at 10,00 excl. VAT, paid online and invoiced. */
    private function paidOrder(): string
    {
        $this->stocked('SPR-1', '10');
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5]], ['payment_method' => 'online', 'shipping_method' => 'ophalen']);
        $order = WebOrder::query()->findOrFail($id);
        (new WebOrderPayment)->forceFill(['web_order_id' => $id, 'provider_id' => 'tr_paid1234', 'status' => 'paid', 'amount_cents' => $order->total_incl_cents])->save();
        $order->forceFill(['pay_status' => WebOrder::PAY_PAID, 'paid_at' => now()])->save();
        $this->assertSame(Invoice::PAID, app(WebOrderInvoicer::class)->invoice($id)?->status);

        return $id;
    }

    private function pick(string $order, int $qty): void
    {
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => $qty]], 'shipment_count' => 0])->assertCreated();
    }

    /** @return array<string, int> key of the open task => count */
    private function tasks(): array
    {
        /** @var list<array{key: string, count: int}> $tasks */
        $tasks = $this->getJson('/api/tasks')->assertOk()->json('tasks');

        return array_column($tasks, 'count', 'key');
    }

    /** @return list<int> */
    private function creditTotals(string $order): array
    {
        return array_values(array_map(static fn (Invoice $credit): int => $credit->total_cents, Invoice::query()->where('web_order_id', $order)->where('kind', Invoice::CREDIT)->where('status', '!=', Invoice::DRAFT)->get()->all()));
    }

    public function test_an_order_that_was_paid_back_leaves_the_pick_list_and_can_be_cancelled(): void
    {
        $order = $this->paidOrder();
        $this->postJson('/api/webshop/orders/'.$order.'/cancel')->assertConflict()->assertJsonPath('code', 'paid_needs_refund');
        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 6050])->assertCreated()->assertJsonPath('refund.status', WebOrderRefund::PROCESSING);
        // On its way: nobody picks it any more, and cancelling waits for the money.
        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 5]], 'shipment_count' => 0])->assertConflict();
        $this->postJson('/api/webshop/orders/'.$order.'/cancel')->assertConflict()->assertJsonPath('code', 'refund_running');
        $this->getJson('/api/webshop/orders/'.$order.'/refunds')->assertOk()->assertJsonPath('paid_back', 'onderweg');

        $this->gateway->status = 'refunded';
        $this->travel(10)->minutes();
        app(Refunds::class)->reconcile();
        $this->getJson('/api/webshop/orders/'.$order.'/refunds')->assertOk()->assertJsonPath('paid_back', 'terugbetaald')->assertJsonPath('uncredited_cents', 6050);
        $this->postJson('/api/webshop/orders/'.$order.'/cancel')->assertOk()->assertJsonPath('order.status', 'geannuleerd')->assertJsonPath('order.pay_status', 'betaald');

        $this->assertSame(0, StockReservation::query()->where('web_order_id', $order)->count());
        $this->assertSame([-6050], $this->creditTotals($order));
        $this->getJson('/api/webshop/orders/'.$order.'/refunds')->assertOk()->assertJsonPath('uncredited_cents', 0);
        $this->assertNotNull(app(WebOrderInvoicer::class)->invoice($order)?->credited_at);
    }

    public function test_an_order_that_was_credited_before_is_not_credited_again(): void
    {
        $order = $this->paidOrder();
        $this->gateway->status = 'refunded';
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 6050])->assertCreated();
        $lifecycle = app(InvoiceLifecycle::class);
        $lifecycle->finalize($lifecycle->credit(Invoice::query()->where('web_order_id', $order)->sole(), null), null);

        $this->postJson('/api/webshop/orders/'.$order.'/cancel')->assertOk();
        $this->assertSame([-6050], $this->creditTotals($order));
    }

    public function test_a_part_that_went_back_does_not_stop_the_order(): void
    {
        $order = $this->paidOrder();
        $this->gateway->status = 'refunded';
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 6049])->assertCreated();

        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/webshop/orders/'.$order.'/cancel')->assertConflict()->assertJsonPath('code', 'paid_needs_refund');
    }

    public function test_a_refund_without_a_return_is_an_open_task_until_it_is_credited(): void
    {
        $order = $this->paidOrder();
        $this->gateway->status = 'refunded';
        // A second payment that never counted goes back: nothing to credit.
        (new WebOrderPayment)->forceFill(['web_order_id' => $order, 'provider_id' => 'tr_double123', 'status' => 'paid', 'amount_cents' => 6050])->save();
        app(LatePayments::class)->handle(WebOrder::query()->findOrFail($order), 'tr_double123', 6050, LatePayments::DOUBLE);
        $this->assertSame('dubbel', WebOrderRefund::query()->sole()->uncounted_reason);
        $this->assertArrayNotHasKey('terugbetaald-crediteren', $this->tasks());
        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 1210, 'note' => 'Coulance'])->assertCreated();
        $this->assertSame(1, $this->tasks()['terugbetaald-crediteren'] ?? 0);
        $this->getJson('/api/webshop/orders/'.$order.'/refunds')->assertOk()->assertJsonPath('uncredited_cents', 1210)->assertJsonPath('paid_back', null);

        $lifecycle = app(InvoiceLifecycle::class);
        $credit = $lifecycle->creditPart(Invoice::query()->where('web_order_id', $order)->sole(), static fn (array $open): array => array_map(static fn (): int => 100, $open), [], 'Coulance', null);
        $this->assertNotNull($credit);
        $lifecycle->finalize($credit, null);
        $this->assertArrayNotHasKey('terugbetaald-crediteren', $this->tasks());
    }

    public function test_a_refund_that_failed_or_hangs_is_an_open_task(): void
    {
        $order = $this->paidOrder();
        $this->gateway->failNext = true;
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 100])->assertCreated()->assertJsonPath('refund.status', WebOrderRefund::FAILED);
        $this->assertSame(1, $this->tasks()['terugbetaling-mislukt'] ?? 0);
        $this->travel(1)->minutes();

        // Another, smaller amount goes back: the failed one is still not paid.
        $this->gateway->failNext = null;
        $this->gateway->status = 'refunded';
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 50])->assertCreated()->assertJsonPath('refund.status', WebOrderRefund::REFUNDED);
        $this->assertArrayHasKey('terugbetaling-mislukt', $this->tasks());
        $this->travel(1)->minutes();

        // Asked again, but the provider does not answer: only after a day somebody has to look.
        $this->gateway->failNext = false;
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 100])->assertCreated()->assertJsonPath('refund.status', WebOrderRefund::REQUESTED);
        $this->assertArrayNotHasKey('terugbetaling-mislukt', $this->tasks());
        $this->travel(25)->hours();
        $this->assertSame(1, $this->tasks()['terugbetaling-mislukt'] ?? 0);
    }

    public function test_dropping_the_rest_needs_the_right_and_a_shipped_part(): void
    {
        $unknown = '/api/webshop/orders/00000000-0000-4000-8000-000000000000/drop-rest';
        $this->postJson($unknown)->assertNotFound();
        $order = $this->paidOrder();
        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertConflict()->assertJsonPath('code', 'no_remainder');
        $this->pick($order, 2);

        $this->actingAs(User::factory()->withRights('verkooporders.bewerken')->create());
        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertForbidden();
        $this->app->make('auth')->forgetGuards();
        $this->postJson($unknown)->assertUnauthorized();
    }

    public function test_the_rest_of_an_order_on_account_can_be_dropped(): void
    {
        $this->stocked('SPR-1', '10');
        $this->stocked('SPR-2', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 5], ['code' => 'SPR-2', 'qty' => 1]], ['shipping_method' => 'ophalen']);
        $this->pick($order, 2);
        $this->assertSame(2, StockReservation::query()->where('web_order_id', $order)->count());

        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertOk()
            ->assertJsonPath('order.status', 'verzonden')->assertJsonCount(1, 'order.lines')->assertJsonPath('order.lines.0.qty', 2)
            ->assertJsonPath('order.total_incl_cents', 2420)->assertJsonPath('refund_cents', 0)->assertJsonPath('by_hand_cents', 0);
        $this->assertSame(0, StockReservation::query()->where('web_order_id', $order)->count());
        $this->getJson('/api/orderpick/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/orderpick/backorders')->assertOk()->assertJsonCount(0, 'data');
        // Only what was shipped was invoiced, so nothing is credited.
        $this->assertSame(2420, (int) Invoice::query()->where('web_order_id', $order)->where('kind', Invoice::INVOICE)->sum('total_cents'));
        $this->assertSame([], $this->creditTotals($order));
        $this->getJson('/api/webshop/orders/'.$order)->assertOk()->assertJsonPath('edit.changes.0.summary.0.op', 'drop')->assertJsonPath('edit.changes.0.summary.0.qty', 3);
        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertConflict()->assertJsonPath('code', 'no_remainder');
    }

    public function test_the_rest_of_a_paid_order_is_credited_and_paid_back(): void
    {
        $order = $this->paidOrder();
        $this->pick($order, 2);
        $this->gateway->status = 'refunded';

        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertOk()->assertJsonPath('order.total_incl_cents', 2420)
            ->assertJsonPath('refund_cents', 3630)->assertJsonPath('by_hand_cents', 0);
        $this->assertSame([-3630], $this->creditTotals($order));
        $this->assertSame(3630, WebOrderRefund::query()->where('web_order_id', $order)->sole()->amount_cents);
        $this->assertArrayNotHasKey('terugbetaald-crediteren', $this->tasks());
    }

    public function test_money_that_went_back_before_does_not_go_back_again_when_the_rest_is_dropped(): void
    {
        $order = $this->paidOrder();
        $this->pick($order, 2);
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 3000])->assertCreated();

        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertOk()
            ->assertJsonPath('refund_cents', 630)->assertJsonPath('by_hand_cents', 0)->assertJsonPath('already_cents', 3000);
        $this->assertSame([-3630], $this->creditTotals($order));
        $this->assertSame(3630, (int) WebOrderRefund::query()->where('web_order_id', $order)->sum('amount_cents'));
    }

    public function test_dropping_the_rest_pays_back_no_more_than_the_office_left_on_the_invoice(): void
    {
        $order = $this->paidOrder();
        $this->pick($order, 2);
        // The office credited 40,00 excl. VAT as goodwill, on a line of its own; 12,10 of the invoice is left.
        $lifecycle = app(InvoiceLifecycle::class);
        $original = Invoice::query()->where('web_order_id', $order)->sole();
        $credit = $lifecycle->finalize($lifecycle->credit($original, null), null);
        DB::table('invoice_lines')->where('invoice_id', $credit->id)->update(['code' => null, 'description' => 'Coulance']);
        DB::table('invoices')->where('id', $credit->id)->update(['total_cents' => -4840]);
        DB::table('invoices')->where('id', $original->id)->update(['credited_at' => null]);

        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertOk()->assertJsonPath('refund_cents', 1210);
    }

    public function test_an_unpaid_addition_is_not_paid_back_when_the_rest_is_dropped(): void
    {
        $order = $this->paidOrder();
        // Without invoices the amount comes from the order itself.
        Invoice::query()->where('web_order_id', $order)->delete();
        $settings = app(InvoiceSettings::class);
        $settings->save([...$settings->get(), 'web_orders' => false]);
        $this->stocked('SPR-2', '10');
        $this->travel(1)->minutes();
        $this->postJson('/api/webshop/orders/'.$order.'/changes', ['changes' => [['op' => 'add', 'code' => 'SPR-2', 'qty' => 3]]])->assertOk();
        $this->pick($order, 2);

        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertOk()->assertJsonPath('order.total_incl_cents', 2420)->assertJsonPath('refund_cents', 3630);
    }

    public function test_the_rest_of_an_order_paid_by_bank_is_paid_back_by_hand(): void
    {
        $order = $this->paidOrder();
        WebOrderPayment::query()->where('web_order_id', $order)->delete();
        $this->pick($order, 2);

        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertOk()->assertJsonPath('refund_cents', 0)->assertJsonPath('by_hand_cents', 3630);
    }

    public function test_the_rest_of_an_order_of_another_organisation_cannot_be_dropped(): void
    {
        $order = $this->paidOrder();
        $this->pick($order, 2);
        DB::table('web_orders')->where('id', $order)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertNotFound();
    }

    public function test_dropping_the_rest_of_a_paid_order_needs_the_right_to_refund(): void
    {
        $order = $this->paidOrder();
        $this->pick($order, 2);
        $this->actingAs(User::factory()->withRights('verkooporders.volledig')->create());
        $status = $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->status();

        $this->assertSame(403, $status);
        $this->assertSame(5, DB::table('web_order_lines')->where('web_order_id', $order)->value('qty'));
    }

    public function test_a_repeated_refund_after_a_lost_answer_pays_back_once(): void
    {
        $order = $this->paidOrder();
        $key = ['Idempotency-Key' => '7b0c5f8e-refund-window'];
        $first = $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 500, 'note' => ''], $key)->assertCreated()->json('refund.id');
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 500, 'note' => ''], $key)->assertCreated()->assertJsonPath('refund.id', $first);
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 700, 'note' => ''], $key)->assertConflict();
        $this->assertSame(500, WebOrderRefund::query()->where('web_order_id', $order)->sum('amount_cents') + 0);
    }

    public function test_a_line_without_an_article_stays_when_the_rest_is_dropped(): void
    {
        $this->stocked('SPR-1', '10');
        $customer = $this->customer('zakelijk', ['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"])->id;
        $order = $this->postJson('/api/webshop/manual-orders', [
            'customer_id' => $customer, 'shipping_method' => 'ophalen', 'source' => 'balie', 'send_confirmation' => false,
            'lines' => [['code' => 'SPR-1', 'qty' => 5], ['name' => 'Montage', 'qty' => 1, 'unit_excl_cents' => 5000, 'vat_rate' => 21]],
        ])->assertCreated()->json('id');
        $this->assertIsString($order);
        $this->pick($order, 2);

        $this->postJson('/api/webshop/orders/'.$order.'/drop-rest')->assertOk()->assertJsonPath('order.status', 'nieuw')->assertJsonCount(2, 'order.lines')
            ->assertJsonPath('order.total_incl_cents', 2420 + 6050);
        // What is left can be delivered as usual.
        $line = DB::table('web_order_lines')->where('web_order_id', $order)->whereNull('article_id')->value('id');
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $line, 'qty' => 1]], 'shipment_count' => 1])->assertCreated();
        $this->getJson('/api/webshop/orders/'.$order)->assertOk()->assertJsonPath('order.status', 'verzonden');
    }
}
