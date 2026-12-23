<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSender;
use App\Domains\Invoices\Pdf\EpcQr;
use App\Domains\Invoices\Pdf\InvoicePdf;
use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\OrderReservations;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Domains\Webshop\PaymentOptions;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnCompleted;
use App\Domains\Webshop\Returns\WebReturnLine;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\OrderRows;
use Tests\TestCase;

/**
 * Changing an order afterwards (TAK-0041, part 1: staff): add, change quantity and remove while picking has not started,
 * only add after that, the totals and the change log, and the cases where nothing may change.
 */
final class OrderEditTest extends TestCase
{
    use OrderRows;
    use RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->shopArticle('KOP-25', 400);
        $this->shopArticle('PIJP-32', 1000);
    }

    /** Stock of an article in the base unit, so the reservation of an order can be read back. */
    private function stockUp(string $code, string $quantity): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = Article::query()->where('code', $code)->firstOrFail();
        $this->receive($article, $quantity);
    }

    private function reservedFor(string $orderId, string $code): int
    {
        $articleId = DB::table('articles')->where('code', $code)->value('id');

        return (int) round((float) DB::table('stock_reservations')->where('web_order_id', $orderId)->where('article_id', $articleId)->sum('quantity'));
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     */
    private function idOf(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }

    /** An open order on account: two couplings (private customer: 2 x 4,84 incl.). */
    private function order(): string
    {
        $customer = $this->customer('particulier', ['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"])->id;

        return $this->idOf($this->postJson('/api/webshop/manual-orders', [
            'customer_id' => $customer, 'shipping_method' => 'ophalen', 'source' => 'telefoon', 'send_confirmation' => false,
            'lines' => [['code' => 'KOP-25', 'qty' => 2]],
        ])->assertCreated());
    }

    public function test_the_routes_need_beheer_and_know_the_order(): void
    {
        $id = Str::uuid()->toString();
        $this->postJson('/api/webshop/orders/'.$id.'/changes', [])->assertUnauthorized();
        $this->putJson('/api/webshop/orders/'.$id.'/customer-edit', [])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson('/api/webshop/orders/'.$id.'/changes', [])->assertForbidden();
        $this->putJson('/api/webshop/orders/'.$id.'/customer-edit', ['allow' => false])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]])->assertNotFound();
        $this->putJson('/api/webshop/orders/'.$id.'/customer-edit', ['allow' => false])->assertNotFound();
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => []])->assertUnprocessable();
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'qty', 'qty' => 2]]])->assertUnprocessable();
    }

    public function test_add_change_and_remove_update_lines_totals_and_the_log(): void
    {
        $this->stockUp('KOP-25', '5');
        $this->stockUp('PIJP-32', '1');
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        $this->assertSame(2, $this->reservedFor($id, 'KOP-25'));
        $show = $this->getJson('/api/webshop/orders/'.$id)->assertOk()->assertJsonPath('edit.full', true)->assertJsonPath('edit.open', true);
        $this->assertSame(968, $show->json('order.total_incl_cents'));
        $lineId = $show->json('order.lines.0.id');

        $changed = $this->postJson('/api/webshop/orders/'.$id.'/changes', ['send_confirmation' => false, 'changes' => [
            ['op' => 'qty', 'line_id' => $lineId, 'qty' => 5],
            ['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1],
        ]])->assertOk();
        // 5 x 4,84 + 1 x 12,10 incl. VAT.
        $this->assertSame(2420 + 1210, $changed->json('order.total_incl_cents'));
        $changed->assertJsonPath('order.lines.0.qty', 5)->assertJsonPath('order.lines.1.code', 'PIJP-32')->assertJsonPath('order.lines.1.position', 2);

        // The reservation follows: 5 couplings and 1 pipe held.
        $this->assertSame(5, $this->reservedFor($id, 'KOP-25'));
        $this->assertSame(1, $this->reservedFor($id, 'PIJP-32'));
        $pijp = $changed->json('order.lines.1.id');
        $removed = $this->postJson('/api/webshop/orders/'.$id.'/changes', ['send_confirmation' => false, 'changes' => [['op' => 'remove', 'line_id' => $lineId]]])->assertOk();
        $this->assertSame(1210, $removed->json('order.total_incl_cents'));
        $this->assertSame(0, $this->reservedFor($id, 'KOP-25'));
        $remaining = $removed->json('order.lines');
        $this->assertIsArray($remaining);
        $this->assertCount(1, $remaining);

        $this->getJson('/api/webshop/orders/'.$id)->assertOk()->assertJsonCount(2, 'edit.changes')
            ->assertJsonPath('edit.changes.0.summary.0.op', 'remove')->assertJsonPath('edit.changes.0.total_before_cents', 3630)
            ->assertJsonPath('edit.changes.1.by', 'staff')->assertJsonPath('edit.changes.1.summary.1.unit_excl_cents', 1000);
        $this->assertSame(1, DB::table('web_order_lines')->where('id', $pijp)->whereNotNull('added_by_change_id')->count());
        $this->assertSame(2, DB::table('audit_log')->where('event', 'bestelling_gewijzigd')->count());
    }

    public function test_after_picking_started_lines_can_only_be_added(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        $lineId = $this->getJson('/api/webshop/orders/'.$id)->json('order.lines.0.id');
        DB::table('web_orders')->where('id', $id)->update(['packing_slip_printed_at' => now()]);

        $this->getJson('/api/webshop/orders/'.$id)->assertJsonPath('edit.full', false)->assertJsonPath('edit.open', true);
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'qty', 'line_id' => $lineId, 'qty' => 1]]])->assertStatus(409)->assertJsonPath('code', 'lines_locked');
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'remove', 'line_id' => $lineId]]])->assertStatus(409)->assertJsonPath('code', 'lines_locked');
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['send_confirmation' => false, 'changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 2]]])->assertOk()->assertJsonCount(2, 'order.lines');
        $this->assertSame(1, DB::table('web_order_changes')->count());
    }

    public function test_a_paid_closed_or_unknown_line_changes_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        $add = ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]];

        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'remove', 'line_id' => Str::uuid()->toString()]]])->assertNotFound()->assertJsonPath('code', 'line_not_found');
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'BESTAAT-NIET', 'qty' => 1]]])->assertStatus(422)->assertJsonPath('code', 'unknown_article');
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald']);
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'qty', 'line_id' => DB::table('web_order_lines')->where('web_order_id', $id)->value('id'), 'qty' => 5]]])
            ->assertStatus(409)->assertJsonPath('code', 'order_paid');
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => null, 'status' => 'geannuleerd']);
        $this->postJson('/api/webshop/orders/'.$id.'/changes', $add)->assertStatus(409)->assertJsonPath('code', 'order_not_open');
        $this->assertSame(0, DB::table('web_order_changes')->count());
        $this->assertSame(1, DB::table('web_order_lines')->where('web_order_id', $id)->count());
    }

    public function test_adding_to_a_paid_order_makes_one_additional_invoice_for_the_added_lines(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald', 'paid_at' => now()]);
        WebOrderPaid::dispatch($id);
        $original = Invoice::query()->where('web_order_id', $id)->firstOrFail();
        $this->assertNull($original->web_order_change_id);

        // The addition comes weeks later: its invoice has the date and the payment term of today.
        $this->travel(40)->days();
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]])->assertOk();
        $this->assertSame(Invoice::PAID, Invoice::query()->whereKey($original->id)->value('status'));

        $extra = Invoice::query()->with('lines')->where('web_order_id', $id)->whereNotNull('web_order_change_id')->get();
        $this->assertCount(1, $extra);
        $invoice = $extra->firstOrFail();
        $this->assertSame(Invoice::FINAL, $invoice->status);
        $this->assertNull($invoice->paid_at);
        $this->assertCount(1, $invoice->lines);
        $this->assertSame('PIJP-32', $invoice->lines->firstOrFail()->code);
        $this->assertSame(1210, $invoice->total_cents);
        $this->assertSame(CarbonImmutable::now('Europe/Amsterdam')->toDateString(), $invoice->invoice_date->toDateString());
        $this->assertSame($original->total_cents + $invoice->total_cents, DB::table('web_orders')->where('id', $id)->value('total_incl_cents'));
        $this->assertSame('Webshopbestelling '.WebOrder::query()->findOrFail($id)->number.' (aanvulling)', $invoice->reference);

        // The same change never makes a second invoice.
        app(WebOrderInvoicer::class)->supplement($id, (string) $invoice->web_order_change_id);
        $this->assertSame(1, Invoice::query()->where('web_order_id', $id)->whereNotNull('web_order_change_id')->count());
    }

    public function test_a_return_is_credited_on_the_invoice_of_the_returned_line_also_with_the_same_code_on_both(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald', 'paid_at' => now(), 'status' => 'verzonden']);
        WebOrderPaid::dispatch($id);
        $this->travel(1)->minutes();
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'KOP-25', 'qty' => 2]]])->assertOk();
        $original = Invoice::query()->where('web_order_id', $id)->whereNull('web_order_change_id')->sole();
        $extra = Invoice::query()->where('web_order_id', $id)->whereNotNull('web_order_change_id')->sole();

        $credit = fn (string $number, bool $added): Invoice => $this->creditOfReturn($id, $number, $added);
        $this->assertSame([$original->id, -968], [$credit('R2026-0001', false)->credit_of_id, Invoice::query()->where('kind', Invoice::CREDIT)->sole()->total_cents]);
        $this->assertNull($extra->refresh()->credited_at);
        $this->assertSame($extra->id, $credit('R2026-0002', true)->credit_of_id);
        $this->assertSame(2, Invoice::query()->where('kind', Invoice::CREDIT)->count());
    }

    /** Completes a return of the two couplings ordered first, or of the two added later, and returns its credit note. */
    private function creditOfReturn(string $orderId, string $number, bool $added): Invoice
    {
        $line = DB::table('web_order_lines')->where('web_order_id', $orderId)->whereNull('added_by_change_id', 'and', $added)->value('id');
        $return = new WebReturn;
        $return->forceFill(['web_order_id' => $orderId, 'number' => $number, 'status' => WebReturn::COMPLETED, 'reason' => 'niet_nodig'])->save();
        (new WebReturnLine)->forceFill(['web_return_id' => $return->id, 'web_order_line_id' => $line, 'requested_qty' => 2, 'qty' => 2])->save();
        WebReturnCompleted::dispatch($return->id, $orderId);

        return Invoice::query()->where('web_return_id', $return->id)->sole();
    }

    public function test_an_article_added_to_a_private_order_in_prices_excl_vat_keeps_order_and_invoice_equal(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->shopArticle('BUIS-16', 1074);
        $id = $this->order();
        // As an order made from a quote.
        DB::table('web_orders')->where('id', $id)->update(['prices_excl' => true]);
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'BUIS-16', 'qty' => 10]]])->assertOk();
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald', 'paid_at' => now()]);
        WebOrderPaid::dispatch($id);

        // 8,00 + 107,40 excl. and 21% VAT over the sum.
        $this->assertSame(13963, DB::table('web_orders')->where('id', $id)->value('total_incl_cents'));
        $this->assertSame(13963, Invoice::query()->where('web_order_id', $id)->sole()->total_cents);
    }

    public function test_the_additional_invoice_pdf_carries_an_epc_qr_and_the_mail_has_no_link_by_default(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald', 'paid_at' => now()]);
        WebOrderPaid::dispatch($id);
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]])->assertOk();
        $invoice = Invoice::query()->with('lines')->where('web_order_id', $id)->whereNotNull('web_order_change_id')->firstOrFail();

        $payload = EpcQr::payload('AquaTech Service', 'NL91 ABNA 0417 1643 00', 'ABNANL2A', $invoice->total_cents, (string) $invoice->number);
        $this->assertSame("BCD\n002\n1\nSCT\nABNANL2A\nAquaTech Service\nNL91ABNA0417164300\nEUR12.10\n\n\n".$invoice->number, $payload);
        $this->assertNull(EpcQr::payload('X', 'geen iban', '', 1210, 'F1'));
        $this->assertNull(EpcQr::payload('X', 'NL91ABNA0417164300', '', 0, 'F1'));
        $this->assertNull(EpcQr::payload('  ', 'NL91ABNA0417164300', '', 1210, 'F1'));
        $this->assertNotEmpty(EpcQr::matrix((string) $payload));

        $values = app(InvoiceSender::class)->values($invoice);
        $this->assertSame('', $values['betaallink']);
        $this->assertStringStartsWith('%PDF', app(InvoicePdf::class)->render($invoice));
    }

    public function test_a_paid_order_without_invoice_yet_gets_no_additional_invoice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald', 'paid_at' => now()]);

        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]])->assertOk();
        $this->assertSame(0, Invoice::query()->where('web_order_id', $id)->count());

        // The whole-order invoice made afterwards already contains the added line.
        WebOrderPaid::dispatch($id);
        $invoice = Invoice::query()->with('lines')->where('web_order_id', $id)->firstOrFail();
        $this->assertSame(DB::table('web_orders')->where('id', $id)->value('total_incl_cents'), $invoice->total_cents);
        $this->assertCount(2, $invoice->lines);
    }

    public function test_an_open_payment_blocks_the_change_and_another_tenant_has_no_access(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        $add = ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]];
        $tenant = DB::table('web_orders')->where('id', $id)->value('tenant_id');
        $this->assertIsString($tenant);
        DB::table('web_order_payments')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'web_order_id' => $id, 'provider_id' => 'tr_open1', 'status' => 'open', 'amount_cents' => 968, 'created_at' => now(), 'updated_at' => now()]);

        $this->postJson('/api/webshop/orders/'.$id.'/changes', $add)->assertStatus(409)->assertJsonPath('code', 'payment_open');
        $this->assertSame(0, DB::table('web_order_changes')->count());
        DB::table('web_order_payments')->where('provider_id', 'tr_open1')->update(['status' => 'expired']);
        DB::table('web_orders')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->postJson('/api/webshop/orders/'.$id.'/changes', $add)->assertNotFound();
        $this->putJson('/api/webshop/orders/'.$id.'/customer-edit', ['allow' => false])->assertNotFound();
    }

    public function test_staff_can_add_to_a_shipped_order_which_opens_it_again_with_an_additional_invoice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        DB::table('web_orders')->where('id', $id)->update(['status' => 'verzonden', 'picking_started_at' => now(), 'picked_at' => now(), 'packing_slip_printed_at' => now()]);
        $original = app(WebOrderInvoicer::class)->invoice($id);
        $this->assertNotNull($original);

        // Changing or removing what was shipped stays impossible; adding opens the order again for a later delivery.
        $this->getJson('/api/webshop/orders/'.$id)->assertJsonPath('edit.open', true)->assertJsonPath('edit.full', false);
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'remove', 'line_id' => DB::table('web_order_lines')->where('web_order_id', $id)->value('id')]]])
            ->assertStatus(409)->assertJsonPath('code', 'lines_locked');
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]])->assertOk();

        $order = DB::table('web_orders')->where('id', $id)->first(['status', 'picking_started_at', 'picked_at', 'packing_slip_printed_at']);
        $this->assertNotNull($order);
        $this->assertSame('nieuw', $order->status);
        $this->assertNull($order->picking_started_at);
        $this->assertNull($order->picked_at);
        $this->assertNull($order->packing_slip_printed_at);
        $this->assertSame(1, Invoice::query()->where('web_order_id', $id)->whereNotNull('web_order_change_id')->count());
        $this->assertSame(1, DB::table('web_order_changes')->where('web_order_id', $id)->count());
    }

    public function test_an_order_invoiced_per_shipment_gets_no_additional_invoice_for_added_lines(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        DB::table('web_orders')->where('id', $id)->update(['status' => 'verzonden']);
        $invoice = app(WebOrderInvoicer::class)->invoice($id);
        $this->assertNotNull($invoice);
        // The invoice belongs to a shipment: the added line is invoiced with its own shipment later.
        DB::table('invoices')->where('id', $invoice->id)->update(['web_order_shipment_id' => $this->shipmentRow($id)]);

        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]])->assertOk();
        $this->assertSame(0, Invoice::query()->where('web_order_id', $id)->whereNotNull('web_order_change_id')->count());
    }

    public function test_a_closed_order_cannot_be_locked(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        DB::table('web_orders')->where('id', $id)->update(['status' => 'geannuleerd']);
        $this->putJson('/api/webshop/orders/'.$id.'/customer-edit', ['allow' => false])->assertStatus(409)->assertJsonPath('code', 'order_not_open');
    }

    public function test_staff_can_lock_the_order_for_the_customer(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        $this->getJson('/api/webshop/orders/'.$id)->assertJsonPath('edit.customer_allowed', true);
        $this->putJson('/api/webshop/orders/'.$id.'/customer-edit', ['allow' => false])->assertOk()->assertJsonPath('allow', false);
        $this->getJson('/api/webshop/orders/'.$id)->assertJsonPath('edit.customer_allowed', false);
        // Staff themselves can still change the order.
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['send_confirmation' => false, 'changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]])->assertOk();
    }

    public function test_an_order_that_was_shipped_in_part_is_not_cancelled(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->order();
        $this->shipmentRow($id);
        $this->postJson('/api/webshop/orders/'.$id.'/cancel')->assertConflict()->assertJsonPath('code', 'not_cancellable');
        $this->assertSame('nieuw', DB::table('web_orders')->where('id', $id)->value('status'));
        DB::table('web_order_shipments')->where('web_order_id', $id)->delete();
        $this->postJson('/api/webshop/orders/'.$id.'/cancel')->assertOk()->assertJsonPath('order.status', 'geannuleerd');
    }

    public function test_an_order_on_account_that_is_opened_again_keeps_its_stock_for_the_normal_time(): void
    {
        $this->stockUp('PIJP-32', '10');
        $id = $this->order();
        // Shipped weeks ago, its hold passed (and was released) before that.
        DB::table('web_orders')->where('id', $id)->update(['status' => 'verzonden', 'reserved_until' => now()->subDays(20), 'reservation_released_at' => now()->subDays(20)]);
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 3]]])->assertOk();
        $this->assertSame(3, $this->reservedFor($id, 'PIJP-32'));

        $this->assertSame(0, app(OrderReservations::class)->release());
        $this->travel(app(PaymentOptions::class)->accountHoldDays() + 1)->days();
        $this->assertSame(1, app(OrderReservations::class)->release());
    }
}
