<?php

namespace Tests\Feature\Domains\Orderpick;

use App\Domains\Articles\Article;
use App\Domains\Invoices\Invoice;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\Support\RecordsApiContract;
use Tests\TestCase;

/**
 * The picking status of an order (TAK-0042): start locks the order for edits, cancel unlocks it, finish sets "Gepickt",
 * and a prepaid order with an unpaid additional invoice cannot be started.
 */
final class PickingStatusTest extends TestCase
{
    use OrderpickTestHelpers, RecordsApiContract, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
        $article = $this->shopArticle('SPR-1', 1000);
        $this->shopArticle('PIJP-32', 1000);
        $this->actingAs(User::factory()->staff()->create());
        $this->receive($article, '10');
        $this->receive(Article::query()->where('code', 'PIJP-32')->firstOrFail(), '10');
    }

    public function test_routes_need_the_right_orderpick_and_an_unknown_order_is_404(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->actingAs(User::factory()->withRights('voorraad.volledig')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertForbidden();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/00000000-0000-4000-8000-000000000000/picking/start')->assertNotFound();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/other')->assertNotFound();
    }

    public function test_start_marks_the_order_in_picking_and_locks_customer_and_staff_edits(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $picker = User::factory()->withRole('picker')->create();
        $this->actingAs($picker);

        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk()
            ->assertJsonPath('picking.status', 'in_picking')->assertJsonPath('picking.started_by', $picker->id);
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk()->assertJsonPath('picking.status', 'in_picking');
        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.picking.status', 'in_picking');
        $this->getJson('/api/orderpick/orders')->assertJsonPath('data.0.picking', 'in_picking');
        $this->assertSame(1, DB::table('audit_log')->where('event', 'orderpick.picking_started')->count());

        $lineId = $this->lineId($id, 'SPR-1');
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/orders/'.$id)->assertJsonPath('edit.full', false)
            ->assertJsonPath('picking.status', 'in_picking')->assertJsonPath('picking.started_by', $picker->name);
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'qty', 'line_id' => $lineId, 'qty' => 1]]])->assertStatus(409)->assertJsonPath('code', 'lines_locked');
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'remove', 'line_id' => $lineId]]])->assertStatus(409)->assertJsonPath('code', 'lines_locked');

        // Another picker cannot take it over.
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertStatus(409)->assertJsonPath('code', 'picking_taken');
    }

    public function test_cancel_unlocks_and_finish_sets_picked(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->actingAs(User::factory()->withRole('picker')->create());

        $this->postJson('/api/orderpick/orders/'.$id.'/picking/finish')->assertStatus(409)->assertJsonPath('code', 'picking_not_started');
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/cancel')->assertOk()->assertJsonPath('picking.status', 'none');
        $this->assertNull(DB::table('web_orders')->where('id', $id)->value('picking_started_at'));

        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/finish')->assertOk()->assertJsonPath('picking.status', 'picked');
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/finish')->assertOk()->assertJsonPath('picking.status', 'picked');
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertStatus(409)->assertJsonPath('code', 'already_picked');
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/cancel')->assertOk()->assertJsonPath('picking.status', 'none');
    }

    public function test_another_picker_cannot_cancel_or_finish_but_someone_with_stock_right_can(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/cancel')->assertStatus(409)->assertJsonPath('code', 'picking_not_yours');
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/finish')->assertStatus(409)->assertJsonPath('code', 'picking_not_yours');
        $this->assertNotNull(DB::table('web_orders')->where('id', $id)->value('picking_started_at'));

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/cancel')->assertOk()->assertJsonPath('picking.status', 'none');
    }

    public function test_cancel_is_refused_once_the_order_is_shipped(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['allow_partial' => true]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', ['lines' => [['line_id' => $this->lineId($id, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0])->assertCreated();
        // Shipping finished the picking, also without "Picken afronden".
        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.picking.status', 'picked');
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/cancel')->assertStatus(409)->assertJsonPath('code', 'picking_cancel_refused');
    }

    public function test_the_rest_of_an_order_is_a_new_round_that_can_be_started_and_cancelled(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 4]], ['allow_partial' => true]);
        $line = $this->lineId($id, 'SPR-1');
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/finish')->assertOk();
        $this->travel(1)->minutes();
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', ['lines' => [['line_id' => $line, 'qty' => 2]], 'shipment_count' => 0])->assertCreated();
        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.picking.status', 'none');
        $this->getJson('/api/orderpick/orders')->assertJsonPath('data.0.picking', 'none')->assertJsonPath('data.0.picking_by', null);
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/finish')->assertStatus(409)->assertJsonPath('code', 'picking_not_started');

        $this->travel(1)->weeks();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk()->assertJsonPath('picking.status', 'in_picking');
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/cancel')->assertOk()->assertJsonPath('picking.status', 'none');
    }

    /** An order that was partly shipped before this rule still has the marks of its first round. */
    public function test_an_order_with_the_marks_of_a_shipped_round_can_be_started_again(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 4]], ['allow_partial' => true]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', ['lines' => [['line_id' => $this->lineId($id, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0])->assertCreated();
        DB::table('web_orders')->where('id', $id)->update(['picking_started_at' => now()->subHour(), 'picked_at' => now()->subMinutes(30), 'picking_started_by' => User::factory()->create()->id]);
        $this->travel(1)->minutes();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk()->assertJsonPath('picking.status', 'in_picking');
    }

    public function test_an_order_a_colleague_is_picking_is_shown_and_only_shipped_after_a_confirmation(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $body = ['lines' => [['line_id' => $this->lineId($id, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0];
        $colleague = User::factory()->withRole('picker')->create();
        $this->actingAs($colleague);
        $this->getJson('/api/orderpick/orders')->assertJsonPath('data.0.picking_by', null);
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk()->assertJsonPath('picking.started_by_name', $colleague->name);

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/orderpick/orders')->assertJsonPath('data.0.picking_by', $colleague->name);
        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.picking.started_by_name', $colleague->name);
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', $body)->assertStatus(409)->assertJsonPath('code', 'picking_taken')->assertJsonPath('picker', $colleague->name);
        $this->assertSame(0, DB::table('web_order_shipments')->count());
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', [...$body, 'take_over' => 'misschien'])->assertUnprocessable()->assertJsonValidationErrors('take_over');
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', [...$body, 'take_over' => true])->assertCreated();
    }

    public function test_contract_of_the_list_and_the_order(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 4]], ['allow_partial' => true]);
        $this->actingAs(User::factory()->withRole('picker')->create(['name' => 'Picker']));
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', ['lines' => [['line_id' => $this->lineId($id, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0])->assertCreated();
        $this->travel(1)->minutes();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();
        $this->assertContract('orderpick-list', $this->getJson('/api/orderpick/orders'));
        $this->assertContract('orderpick-order', $this->getJson('/api/orderpick/orders/'.$id));
    }

    public function test_the_office_and_an_order_that_is_picked_need_no_confirmation(): void
    {
        $body = fn (string $id): array => ['lines' => [['line_id' => $this->lineId($id, 'SPR-1'), 'qty' => 2]], 'shipment_count' => 0];
        $first = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $second = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$first.'/picking/start')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$second.'/picking/start')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$second.'/picking/finish')->assertOk();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$second.'/pick', $body($second))->assertCreated();
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/orderpick/orders/'.$first.'/pick', $body($first))->assertCreated();
    }

    public function test_a_prepaid_order_with_an_unpaid_additional_invoice_cannot_be_started(): void
    {
        $id = $this->orderWithSupplement();

        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertStatus(409)->assertJsonPath('code', 'supplement_unpaid');
        Invoice::query()->where('web_order_id', $id)->whereNotNull('web_order_change_id')->update(['status' => Invoice::PAID, 'paid_at' => now()]);
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk()->assertJsonPath('picking.status', 'in_picking');
    }

    /** The button "Picken starten" is optional, so shipping checks it too. */
    public function test_a_prepaid_order_with_an_unpaid_additional_invoice_cannot_be_shipped_either(): void
    {
        $id = $this->orderWithSupplement();
        $body = ['lines' => [['line_id' => $this->lineId($id, 'SPR-1'), 'qty' => 2], ['line_id' => $this->lineId($id, 'PIJP-32'), 'qty' => 1]], 'shipment_count' => 0];

        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.supplement_unpaid', true);
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', $body)->assertStatus(409)->assertJsonPath('code', 'supplement_unpaid');
        $this->assertSame(0, DB::table('web_order_shipments')->count());
        Invoice::query()->where('web_order_id', $id)->whereNotNull('web_order_change_id')->update(['status' => Invoice::PAID, 'paid_at' => now()]);
        $this->getJson('/api/orderpick/orders/'.$id)->assertJsonPath('order.supplement_unpaid', false);
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', $body)->assertCreated()->assertJsonPath('complete', true);
    }

    public function test_an_additional_invoice_blocks_until_it_is_credited_in_full(): void
    {
        $id = $this->orderWithSupplement();
        $invoice = Invoice::query()->where('web_order_id', $id)->whereNotNull('web_order_change_id')->sole();
        $credit = $this->postJson('/api/invoices/'.$invoice->id.'/credit')->assertCreated()->json('id');
        $this->assertIsString($credit);
        // The credit note is still a draft.
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertStatus(409)->assertJsonPath('code', 'supplement_unpaid');
        $this->postJson('/api/invoices/'.$credit.'/finalize')->assertOk();
        $this->assertSame(Invoice::FINAL, $invoice->refresh()->status);
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk()->assertJsonPath('picking.status', 'in_picking');
    }

    /** An online order that is paid, with an article added by the office on an additional invoice that is not paid. */
    private function orderWithSupplement(): string
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['payment_method' => 'online', 'customer_id' => null]);
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald', 'paid_at' => now()]);
        WebOrderPaid::dispatch($id);
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]])->assertOk();

        return $id;
    }
}
