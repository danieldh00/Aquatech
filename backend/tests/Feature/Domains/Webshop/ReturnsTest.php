<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Invoices\Invoice;
use App\Domains\Settings\Settings;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPayment;
use App\Domains\Webshop\Refunds\RefundGateway;
use App\Domains\Webshop\Refunds\Refunds;
use App\Domains\Webshop\Refunds\WebOrderRefund;
use App\Domains\Webshop\Refunds\WebOrderRefunded;
use App\Domains\Webshop\Returns\ReturnOptions;
use App\Domains\Webshop\Returns\ReturnStatusMail;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnApproved;
use App\Domains\Webshop\Returns\WebReturnCompleted;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Returns and refunds of webshop orders (ADR 0057, 0058): asking through the shop within the period and only for
 * shipped pieces, approving all or part, completing with restock and refund, and refunds that go to the provider once.
 */
final class ReturnsTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private FakeRefundGateway $gateway;

    private string $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
        $this->gateway = new FakeRefundGateway;
        $this->app->instance(RefundGateway::class, $this->gateway);
    }

    /**
     * An order of 3 pieces, picked and shipped completely.
     */
    private function shippedOrder(string $payment = 'rekening'): string
    {
        $this->stocked('SPR-1', '10');
        $customer = $this->customer();
        $this->customerId = $customer->id;
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 3]], ['customer_id' => $customer->id, 'payment_method' => $payment]);
        if ($payment === 'online') {
            $this->markPaid($order);
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$order.'/pick', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 3]], 'shipment_count' => 0])->assertCreated();

        return $order;
    }

    private function markPaid(string $orderId): void
    {
        $order = WebOrder::query()->findOrFail($orderId);
        $payment = new WebOrderPayment;
        $payment->forceFill(['web_order_id' => $orderId, 'provider_id' => 'tr_paid1234', 'status' => 'paid', 'amount_cents' => $order->total_incl_cents])->save();
        $order->forceFill(['pay_status' => WebOrder::PAY_PAID, 'paid_at' => now()])->save();
    }

    private function askReturn(string $order, int $qty): string
    {
        $id = $this->postJson('/api/shop/orders/'.$order.'/returns', [
            'customer_id' => $this->customerId,
            'lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => $qty]],
            'reason' => 'verkeerd',
        ], ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))->assertCreated()->json('return.id');
        $this->assertIsString($id);

        return $id;
    }

    private function asAdmin(): void
    {
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_staff_routes_need_login_and_the_right_beheer(): void
    {
        $unknown = '00000000-0000-4000-8000-000000000000';
        $this->getJson('/api/webshop/returns')->assertUnauthorized();
        $this->postJson('/api/webshop/orders/'.$unknown.'/refunds', ['amount_cents' => 100])->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/webshop/returns')->assertForbidden();
        $this->postJson('/api/webshop/returns/'.$unknown.'/complete', ['restock' => true])->assertForbidden();
        $this->asAdmin();
        $this->getJson('/api/webshop/returns')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/webshop/returns/'.$unknown)->assertNotFound();
        $this->postJson('/api/webshop/returns/'.$unknown.'/decision', ['approve' => true])->assertNotFound();
        $this->getJson('/api/webshop/orders/'.$unknown.'/refunds')->assertNotFound();
        $this->postJson('/api/webshop/returns/'.$unknown.'/complete', [])->assertUnprocessable();
    }

    public function test_the_returns_export_has_one_row_per_line_and_follows_the_status_filter(): void
    {
        $this->getJson('/api/webshop/returns/export')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/webshop/returns/export')->assertForbidden();

        $order = $this->shippedOrder();
        $this->askReturn($order, 2);
        $this->asAdmin();
        $this->getJson('/api/webshop/returns/export?status=onzin')->assertUnprocessable();

        $response = $this->get('/api/webshop/returns/export')->assertOk();
        $this->assertStringContainsString('attachment; filename="webshop-retouren-', (string) $response->headers->get('Content-Disposition'));
        $table = (new XlsxReader)->read((string) $response->getContent());
        $this->assertSame('Retour', $table['headers'][0]);
        $this->assertCount(1, $table['rows']);
        $this->assertSame('SPR-1', $table['rows'][0]['cells'][7]);
        $this->assertEquals(2, $table['rows'][0]['cells'][9]);
        $this->assertSame('Aangevraagd', $table['rows'][0]['cells'][2]);

        // A return over two deliveries has a credit note on each invoice: both numbers are in the file.
        $returnId = DB::table('web_returns')->value('id');
        foreach (['C2026-0001', 'C2026-0002'] as $number) {
            (new Invoice)->forceFill([
                'number' => $number, 'status' => Invoice::FINAL, 'kind' => Invoice::CREDIT, 'source' => 'webshop', 'customer' => ['name' => 'Jan Tuin'], 'customer_name' => 'Jan Tuin', 'vat_breakdown' => [],
                'invoice_date' => '2026-12-01', 'due_date' => '2026-12-01', 'total_cents' => -100, 'web_return_id' => $returnId,
            ])->save();
            $this->travel(1)->minutes();
        }
        $table = (new XlsxReader)->read((string) $this->get('/api/webshop/returns/export')->assertOk()->getContent());
        $this->assertSame('C2026-0001, C2026-0002', $table['rows'][0]['cells'][12]);

        $none = (new XlsxReader)->read((string) $this->get('/api/webshop/returns/export?status=afgerond')->assertOk()->getContent());
        $this->assertCount(0, $none['rows']);
    }

    public function test_shop_sees_returns_only_for_its_own_customer_and_needs_a_shipment(): void
    {
        $this->stocked('SPR-1', '10');
        $customer = $this->customer();
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['customer_id' => $customer->id]);
        $this->getJson('/api/shop/orders/'.$order.'/returns', $this->shopHeaders())->assertNotFound();
        $this->getJson('/api/shop/orders/'.$order.'/returns', ShopCustomerSession::headers($this->shopHeaders(), $this->customer()->id))->assertNotFound();
        $this->getJson('/api/shop/orders/'.$order.'/returns', ShopCustomerSession::headers($this->shopHeaders(), $customer->id))
            ->assertOk()->assertJsonPath('eligibility.shipped', false)->assertJsonPath('eligibility.lines', []);
        $this->postJson('/api/shop/orders/'.$order.'/returns', ['customer_id' => $customer->id, 'lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1]], 'reason' => 'defect'], ShopCustomerSession::headers($this->shopHeaders(), $customer->id))
            ->assertConflict()->assertJsonPath('code', 'not_shipped');
        $this->postJson('/api/shop/orders/'.$order.'/returns', ['customer_id' => $customer->id, 'lines' => [], 'reason' => 'zomaar'], ShopCustomerSession::headers($this->shopHeaders(), $customer->id))
            ->assertUnprocessable()->assertJsonValidationErrors(['lines', 'reason']);
    }

    public function test_partial_approval_and_completion_with_restock(): void
    {
        Event::fake([WebReturnCompleted::class, WebReturnApproved::class]);
        $order = $this->shippedOrder();
        $article = Article::query()->where('code', 'SPR-1')->sole();
        $this->getJson('/api/shop/orders/'.$order.'/returns', ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))
            ->assertOk()->assertJsonPath('eligibility.open', true)->assertJsonPath('eligibility.lines.0.returnable', 3);
        $return = $this->askReturn($order, 2);
        $this->postJson('/api/shop/orders/'.$order.'/returns', ['customer_id' => $this->customerId, 'lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 2]], 'reason' => 'defect'], ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))
            ->assertConflict()->assertJsonPath('code', 'too_many')->assertJsonPath('returnable', 1);

        $this->asAdmin();
        $line = $this->lineId($order, 'SPR-1');
        $this->postJson('/api/webshop/returns/'.$return.'/decision', ['approve' => true, 'lines' => [['line_id' => $line, 'qty' => 1]]])
            ->assertUnprocessable()->assertJsonPath('code', 'note_required');
        $this->postJson('/api/webshop/returns/'.$return.'/complete', ['restock' => true])->assertConflict()->assertJsonPath('code', 'wrong_status');
        $this->postJson('/api/webshop/returns/'.$return.'/decision', ['approve' => true, 'note' => 'Eén stuk is gebruikt.', 'lines' => [['line_id' => $line, 'qty' => 1]]])
            ->assertOk()->assertJsonPath('return.status', 'goedgekeurd')->assertJsonPath('return.lines.0.requested_qty', 2)->assertJsonPath('return.lines.0.qty', 1);
        $this->getJson('/api/webshop/returns/'.$return)->assertOk()->assertJsonPath('return.number', WebOrder::query()->findOrFail($order)->number.'-R1')
            ->assertJsonPath('refundable_cents', 0)->assertJsonPath('suggested_refund_cents', 0);
        $this->postJson('/api/webshop/returns/'.$return.'/complete', ['restock' => true])->assertOk()->assertJsonPath('return.status', 'afgerond')->assertJsonPath('return.restocked', true);
        $this->postJson('/api/webshop/returns/'.$return.'/complete', ['restock' => true])->assertConflict();

        $this->assertEquals(8, $this->onHandOf($article->id));
        $this->assertSame(1, StockMovement::query()->where('kind', StockMovement::RETURN)->where('source', 'like', 'retour:%')->count());
        Event::assertDispatchedTimes(WebReturnCompleted::class, 1);
        Event::assertDispatchedTimes(WebReturnApproved::class, 1);
        // The refused piece cannot be asked again.
        $this->getJson('/api/shop/orders/'.$order.'/returns', ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))
            ->assertOk()->assertJsonPath('eligibility.lines.0.returnable', 1)->assertJsonCount(1, 'returns');
        $this->getJson('/api/webshop/returns?status=afgerond')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.customer_name', 'Jan Tuin');
    }

    public function test_refusal_needs_a_note_and_withdraw_only_by_its_customer(): void
    {
        Event::fake([WebReturnApproved::class]);
        $order = $this->shippedOrder();
        $return = $this->askReturn($order, 1);
        $this->postJson('/api/shop/orders/'.$order.'/returns/'.$return.'/withdraw', ['customer_id' => $this->customer()->id], ShopCustomerSession::headers($this->shopHeaders(), $this->customer()->id))->assertNotFound();
        $this->postJson('/api/shop/orders/'.$order.'/returns/'.$return.'/withdraw', ['customer_id' => $this->customerId], ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))
            ->assertOk()->assertJsonPath('return.status', 'ingetrokken');
        $this->getJson('/api/shop/orders/'.$order.'/returns', ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))->assertJsonPath('eligibility.lines.0.returnable', 3);

        $second = $this->askReturn($order, 3);
        $this->asAdmin();
        $this->postJson('/api/webshop/returns/'.$second.'/decision', ['approve' => false])->assertUnprocessable()->assertJsonPath('code', 'note_required');
        $this->postJson('/api/webshop/returns/'.$second.'/decision', ['approve' => false, 'note' => 'Buiten de voorwaarden.'])->assertOk()->assertJsonPath('return.status', 'afgewezen');
        Event::assertNotDispatched(WebReturnApproved::class);
        $this->postJson('/api/shop/orders/'.$order.'/returns/'.$second.'/withdraw', ['customer_id' => $this->customerId], ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))->assertConflict();
    }

    public function test_the_customer_gets_a_mail_at_each_step_and_the_shop_a_note_of_a_request(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech', 'email' => 'info@aquatech.example', 'address' => "Industrieweg 1\n8071 AA Nunspeet"]);
        $order = $this->shippedOrder();

        $return = $this->askReturn($order, 2);
        Mail::assertQueued(ReturnStatusMail::class, fn (ReturnStatusMail $mail) => $mail->kind === 'aangevraagd' && $mail->hasTo('jan@example.nl'));
        Mail::assertQueued(ReturnStatusMail::class, fn (ReturnStatusMail $mail) => $mail->kind === 'melding' && $mail->hasTo('info@aquatech.example'));

        $this->asAdmin();
        $this->postJson('/api/webshop/returns/'.$return.'/decision', ['approve' => true])->assertOk();
        Mail::assertQueued(ReturnStatusMail::class, fn (ReturnStatusMail $mail) => $mail->kind === 'goedgekeurd'
            && str_contains($mail->render(), 'Industrieweg 1') && str_contains($mail->render(), $mail->number));
        $this->postJson('/api/webshop/returns/'.$return.'/complete', ['restock' => false])->assertOk();
        Mail::assertQueued(ReturnStatusMail::class, fn (ReturnStatusMail $mail) => $mail->kind === 'afgerond');

        $second = $this->askReturn($order, 1);
        $this->postJson('/api/webshop/returns/'.$second.'/decision', ['approve' => false, 'note' => 'Buiten de voorwaarden.'])->assertOk();
        Mail::assertQueued(ReturnStatusMail::class, fn (ReturnStatusMail $mail) => $mail->kind === 'afgewezen' && str_contains($mail->render(), 'Buiten de voorwaarden.'));
        Mail::assertQueued(ReturnStatusMail::class, 7);
        $this->assertContains(ShouldBeEncrypted::class, class_implements(ReturnStatusMail::class), 'The mail carries personal data.');
    }

    public function test_without_mail_settings_a_return_still_goes_through(): void
    {
        Mail::fake();
        $order = $this->shippedOrder();
        $this->askReturn($order, 1);
        Mail::assertNotQueued(ReturnStatusMail::class);
    }

    public function test_the_period_counts_from_the_delivery_or_the_shipping_date_with_the_margin(): void
    {
        $this->travelTo('2026-03-02 12:00:00');
        $order = $this->shippedOrder();
        $overview = fn () => $this->getJson('/api/shop/orders/'.$order.'/returns', ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))->assertOk();
        // Receipt unknown: 2 March + 5 days margin + 14 days, up to the end of that day in Amsterdam.
        $overview()->assertJsonPath('eligibility.until', '2026-03-21T23:59:59+01:00')->assertJsonPath('eligibility.open', true);
        app(ReturnOptions::class)->save(['cooling_off_days' => 30, 'receipt_days' => 2]);
        $overview()->assertJsonPath('eligibility.until', '2026-04-03T23:59:59+02:00');

        // Own transport registered the delivery: that day counts, without margin.
        $delivery = $this->delivery($order, 'afgeleverd', '2026-03-03 23:30:00');
        $overview()->assertJsonPath('eligibility.until', '2026-04-03T23:59:59+02:00');
        $delivery->forceFill(['delivered_at' => '2026-03-03 10:00:00'])->save();
        $overview()->assertJsonPath('eligibility.until', '2026-04-02T23:59:59+02:00');
        // A cancelled trip does not count; one still under way does: then the last receipt is not known.
        $this->delivery($order, 'geannuleerd', null);
        $overview()->assertJsonPath('eligibility.until', '2026-04-02T23:59:59+02:00');
        $this->delivery($order, 'onderweg', null);
        $overview()->assertJsonPath('eligibility.until', '2026-04-03T23:59:59+02:00');
    }

    private function delivery(string $order, string $status, ?string $deliveredAt): SalesShipment
    {
        $delivery = new SalesShipment;
        $delivery->forceFill(['web_order_id' => $order, 'number' => 'Z-'.Str::random(6), 'status' => $status, 'delivered_at' => $deliveredAt])->save();

        return $delivery;
    }

    public function test_a_business_order_is_refused_in_the_shop_and_shows_nothing(): void
    {
        $order = $this->shippedOrder();
        foreach ([['customer_group' => 'zakelijk'], ['customer_group' => 'particulier', 'ordered_as_business' => true]] as $fields) {
            DB::table('web_orders')->where('id', $order)->update($fields);
            $headers = ShopCustomerSession::headers($this->shopHeaders(), $this->customerId);
            $this->getJson('/api/shop/orders/'.$order.'/returns', $headers)->assertOk()
                ->assertJsonPath('eligibility.shipped', false)->assertJsonPath('eligibility.lines', [])->assertJsonPath('returns', []);
            $this->postJson('/api/shop/orders/'.$order.'/returns', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1]], 'reason' => 'defect'], $headers)
                ->assertForbidden()->assertJsonPath('code', 'business_order');
        }
        $this->assertSame(0, WebReturn::query()->count());
    }

    public function test_staff_enter_a_return_for_every_customer_type_also_after_the_period(): void
    {
        Mail::fake();
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech', 'email' => 'info@example.test']);
        $order = $this->shippedOrder();
        DB::table('web_orders')->where('id', $order)->update(['customer_group' => 'zakelijk']);
        $line = $this->lineId($order, 'SPR-1');
        $this->travel(400)->days();
        $url = '/api/webshop/orders/'.$order.'/returns';
        $body = ['lines' => [['line_id' => $line, 'qty' => 2]], 'reason' => 'verkeerd', 'note' => 'Telefonisch gemeld'];

        $this->app->make('auth')->forgetGuards();
        $this->postJson($url, $body)->assertUnauthorized();
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson($url)->assertForbidden();
        $this->actingAs(User::factory()->withRights('verkooporders.inzien')->create());
        $this->getJson($url)->assertOk();
        $this->postJson($url, $body)->assertForbidden();
        $employee = User::factory()->withRights('verkooporders.inzien', 'verkooporders.bewerken', 'verkooporders.retour')->create(['name' => 'Medewerker Magazijn']);
        $this->actingAs($employee);
        $this->postJson('/api/webshop/orders/'.Str::uuid()->toString().'/returns', $body)->assertNotFound();
        $tenant = DB::table('web_orders')->where('id', $order)->value('tenant_id');
        DB::table('web_orders')->where('id', $order)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $body)->assertNotFound();
        DB::table('web_orders')->where('id', $order)->update(['tenant_id' => $tenant]);
        $this->postJson($url, ['lines' => [], 'reason' => 'zomaar'])->assertUnprocessable()->assertJsonValidationErrors(['lines', 'reason']);
        $this->getJson($url)->assertOk()->assertJsonPath('lines.0.shipped', 3)->assertJsonPath('lines.0.returnable', 3);

        $id = $this->postJson($url, $body)->assertCreated()->assertJsonPath('return.entered_by', 'Medewerker Magazijn')
            ->assertJsonPath('return.status', 'aangevraagd')->assertJsonPath('return.note', 'Telefonisch gemeld')->json('return.id');
        $this->assertIsString($id);
        $this->assertSame($employee->id, WebReturn::query()->findOrFail($id)->entered_by);
        // The customer sees it but cannot take it back.
        DB::table('web_orders')->where('id', $order)->update(['customer_group' => 'particulier']);
        $headers = ShopCustomerSession::headers($this->shopHeaders(), $this->customerId);
        $this->getJson('/api/shop/orders/'.$order.'/returns', $headers)->assertOk()->assertJsonPath('returns.0.can_withdraw', false);
        $this->postJson('/api/shop/orders/'.$order.'/returns/'.$id.'/withdraw', ['customer_id' => $this->customerId], $headers)->assertConflict()->assertJsonPath('code', 'entered_by_staff');
        DB::table('web_orders')->where('id', $order)->update(['customer_group' => 'zakelijk']);
        $this->actingAs($employee);
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop.return_entered', 'user_id' => $employee->id]);
        Mail::assertNotQueued(ReturnStatusMail::class);
        $this->getJson($url)->assertJsonPath('lines.0.returnable', 1)->assertJsonPath('returns.0.entered_by', 'Medewerker Magazijn');
        $this->postJson($url, $body)->assertConflict()->assertJsonPath('code', 'too_many');

        // The normal flow follows; refused pieces can be entered again.
        $this->postJson('/api/webshop/returns/'.$id.'/decision', ['approve' => true, 'note' => 'Eén stuk', 'lines' => [['line_id' => $line, 'qty' => 1]]])->assertOk();
        $this->getJson('/api/webshop/returns/'.$id)->assertOk()->assertJsonPath('return.entered_by', 'Medewerker Magazijn');
        $this->getJson($url)->assertJsonPath('lines.0.returnable', 2);
        $this->postJson('/api/webshop/returns/'.$id.'/complete', ['restock' => true])->assertOk();
        $this->assertSame(1, StockMovement::query()->where('kind', StockMovement::RETURN)->count());
    }

    public function test_staff_cannot_enter_a_return_before_anything_was_shipped(): void
    {
        $this->stocked('SPR-1', '10');
        $order = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['customer_id' => $this->customer('zakelijk')->id]);
        $this->asAdmin();
        $this->getJson('/api/webshop/orders/'.$order.'/returns')->assertOk()->assertJsonPath('lines', []);
        $this->postJson('/api/webshop/orders/'.$order.'/returns', ['lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1]], 'reason' => 'defect'])
            ->assertConflict()->assertJsonPath('code', 'not_shipped');
    }

    public function test_the_cooling_off_period_is_a_setting_with_the_legal_minimum(): void
    {
        $url = '/api/webshop/return-settings';
        $this->getJson($url)->assertUnauthorized();
        $this->putJson($url, [])->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('verkooporders.inzien')->create());
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, ['cooling_off_days' => 30, 'receipt_days' => 3])->assertForbidden();
        $this->asAdmin();
        $this->getJson($url)->assertOk()->assertExactJson(['returns' => ['cooling_off_days' => 14, 'receipt_days' => 5]]);
        $this->putJson($url, ['cooling_off_days' => 13, 'receipt_days' => -1])->assertUnprocessable()->assertJsonValidationErrors(['cooling_off_days', 'receipt_days']);
        $this->putJson($url, ['cooling_off_days' => 30, 'receipt_days' => 3])->assertOk()->assertJsonPath('returns.cooling_off_days', 30);
        $this->getJson($url)->assertOk()->assertJsonPath('returns.receipt_days', 3);
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop.return_options_updated']);
    }

    public function test_period_over_is_refused_in_the_shop(): void
    {
        $order = $this->shippedOrder();
        $this->travel(20)->days();
        $this->getJson('/api/shop/orders/'.$order.'/returns', ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))
            ->assertOk()->assertJsonPath('eligibility.open', false);
        $this->postJson('/api/shop/orders/'.$order.'/returns', ['customer_id' => $this->customerId, 'lines' => [['line_id' => $this->lineId($order, 'SPR-1'), 'qty' => 1]], 'reason' => 'defect'], ShopCustomerSession::headers($this->shopHeaders(), $this->customerId))
            ->assertConflict()->assertJsonPath('code', 'period_over');
    }

    public function test_completing_refunds_the_online_payment_once(): void
    {
        Event::fake([WebOrderRefunded::class, WebReturnCompleted::class]);
        $this->gateway->status = 'refunded';
        $order = $this->shippedOrder('online');
        $return = $this->askReturn($order, 3);
        $this->asAdmin();
        $this->postJson('/api/webshop/returns/'.$return.'/decision', ['approve' => true])->assertOk();
        $total = WebOrder::query()->findOrFail($order)->total_incl_cents;
        // A private customer sends everything back: the lines and the shipping costs.
        $this->getJson('/api/webshop/returns/'.$return)->assertOk()->assertJsonPath('refundable_cents', $total)->assertJsonPath('suggested_refund_cents', $total);
        $this->postJson('/api/webshop/returns/'.$return.'/complete', ['restock' => false, 'refund_cents' => $total + 1])->assertConflict()->assertJsonPath('code', 'refund_too_high');
        $this->assertSame('goedgekeurd', $this->getJson('/api/webshop/returns/'.$return)->json('return.status'));

        $this->postJson('/api/webshop/returns/'.$return.'/complete', ['restock' => false, 'refund_cents' => $total])->assertOk()->assertJsonPath('return.restocked', false);
        $this->assertSame(1, $this->gateway->creates);
        $this->assertSame(WebOrderRefund::REFUNDED, WebOrderRefund::query()->sole()->status);
        Event::assertDispatchedTimes(WebOrderRefunded::class, 1);
        $this->getJson('/api/webshop/orders/'.$order.'/refunds')->assertOk()->assertJsonPath('refundable_cents', 0)->assertJsonPath('refunds.0.status', 'terugbetaald');
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 1])->assertConflict()->assertJsonPath('code', 'refund_too_high');
        $this->assertSame(0, StockMovement::query()->where('kind', StockMovement::RETURN)->count());
    }

    public function test_completing_with_a_refund_needs_the_right_to_refund(): void
    {
        $order = $this->shippedOrder('online');
        $return = $this->askReturn($order, 3);
        $this->actingAs(User::factory()->withRights('verkooporders.retour')->create());
        $this->postJson('/api/webshop/returns/'.$return.'/decision', ['approve' => true])->assertOk();

        $this->postJson('/api/webshop/returns/'.$return.'/complete', ['restock' => false, 'refund_cents' => 1])->assertForbidden();
        $this->assertSame(0, WebOrderRefund::query()->count());
        $this->assertSame(0, $this->gateway->creates);
        $this->postJson('/api/webshop/returns/'.$return.'/complete', ['restock' => false, 'refund_cents' => 0])->assertOk()->assertJsonPath('return.status', 'afgerond');
        $this->assertSame(0, WebOrderRefund::query()->count());
    }

    public function test_refund_without_return_and_only_for_online_payments(): void
    {
        $onAccount = $this->shippedOrder();
        $this->asAdmin();
        $this->postJson('/api/webshop/orders/'.$onAccount.'/refunds', ['amount_cents' => 100])->assertConflict()->assertJsonPath('code', 'not_paid_online');
        $this->postJson('/api/webshop/orders/'.$onAccount.'/refunds', ['amount_cents' => 0])->assertUnprocessable();

        $online = $this->placeOrder([['code' => 'SPR-1', 'qty' => 1]], ['customer_id' => $this->customerId, 'payment_method' => 'online']);
        $this->markPaid($online);
        $this->asAdmin();
        $this->postJson('/api/webshop/orders/'.$online.'/refunds', ['amount_cents' => 250, 'note' => 'Coulance'])->assertCreated()
            ->assertJsonPath('refund.status', WebOrderRefund::PROCESSING)->assertJsonPath('refund.amount_cents', 250);
    }

    public function test_a_refund_that_fails_is_retried_and_never_made_twice(): void
    {
        $order = $this->shippedOrder('online');
        $this->asAdmin();
        $this->gateway->failNext = false;
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 300])->assertCreated()->assertJsonPath('refund.status', WebOrderRefund::REQUESTED);
        $refund = WebOrderRefund::query()->sole();
        $this->assertSame(1, $refund->attempts);
        $this->assertSame(0, $this->gateway->creates);

        // The scheduler sends it again later; then the provider reports it refunded.
        $this->travel(10)->minutes();
        app(Refunds::class)->reconcile();
        $this->assertSame(WebOrderRefund::PROCESSING, $refund->refresh()->status);
        $this->assertSame(1, $this->gateway->creates);
        $this->gateway->status = 'refunded';
        $this->travel(10)->minutes();
        app(Refunds::class)->reconcile();
        $this->assertSame(WebOrderRefund::REFUNDED, $refund->refresh()->status);

        // A refund the provider already has (an earlier attempt) is found again, never made twice.
        $second = $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 100])->assertCreated()->json('refund.id');
        $this->assertIsString($second);
        WebOrderRefund::query()->whereKey($second)->update(['status' => WebOrderRefund::REQUESTED]);
        $this->travel(10)->minutes();
        app(Refunds::class)->reconcile();
        $this->assertSame(2, $this->gateway->creates);
        $this->assertSame(WebOrderRefund::REFUNDED, WebOrderRefund::query()->whereKey($second)->value('status'));

        $this->gateway->failNext = true;
        $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 100])->assertCreated()->assertJsonPath('refund.status', WebOrderRefund::FAILED);
        // A failed refund holds no money.
        $total = WebOrder::query()->findOrFail($order)->total_incl_cents;
        $this->getJson('/api/webshop/orders/'.$order.'/refunds')->assertJsonPath('refundable_cents', $total - 400);
    }

    private function stocked(string $code, string $quantity): Article
    {
        $article = $this->shopArticle($code, 1000);
        $this->actingAs(User::factory()->staff()->create());
        $this->receive($article, $quantity);

        return $article;
    }

    private function onHandOf(string $articleId): float
    {
        return (float) StockLevel::query()->where('article_id', $articleId)->sole()->on_hand;
    }

    public function test_the_last_attempt_that_timed_out_at_the_provider_is_not_a_failed_refund(): void
    {
        $order = $this->shippedOrder('online');
        $this->asAdmin();
        $ask = function () use ($order): WebOrderRefund {
            $this->gateway->failNext = false;
            $id = $this->postJson('/api/webshop/orders/'.$order.'/refunds', ['amount_cents' => 100])->assertCreated()->json('refund.id');
            $refund = WebOrderRefund::query()->whereKey($id)->sole();
            $refund->forceFill(['attempts' => WebOrderRefund::MAX_ATTEMPTS - 1])->save();
            $this->gateway->failNext = false;

            return $refund;
        };

        // The provider took it, only its answer never came.
        $taken = $ask();
        $this->gateway->takenAnyway = true;
        app(Refunds::class)->send($taken->id);
        $this->assertSame(WebOrderRefund::PROCESSING, $taken->refresh()->status);
        $this->gateway->takenAnyway = false;

        // The provider does not answer at all: its amount stays held, and the next round asks again.
        $silent = $ask();
        $this->gateway->silent = true;
        app(Refunds::class)->send($silent->id);
        $this->assertSame(WebOrderRefund::REQUESTED, $silent->refresh()->status);
        $this->gateway->silent = false;

        // The provider does not have it: failed.
        app(Refunds::class)->send($silent->id);
        $this->assertSame(WebOrderRefund::FAILED, $silent->refresh()->status);
    }
}
