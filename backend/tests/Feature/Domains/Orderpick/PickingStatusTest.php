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
use Tests\TestCase;

/**
 * The picking status of an order (TAK-0042): start locks the order for edits, cancel unlocks it, finish sets "Gepickt",
 * and a prepaid order with an unpaid additional invoice cannot be started.
 */
final class PickingStatusTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withOnlinePayment();
        $article = $this->shopArticle('SPR-1', 1000);
        $this->shopArticle('PIJP-32', 1000);
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->receive($article, '10');
        $this->receive(Article::query()->where('code', 'PIJP-32')->firstOrFail(), '10');
    }

    public function test_routes_need_the_right_orderpick_and_an_unknown_order_is_404(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]]);
        $this->actingAs(User::factory()->withRole('installateur')->create());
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

    public function test_cancel_is_refused_after_a_shipment(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['allow_partial' => true]);
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk();
        $this->postJson('/api/orderpick/orders/'.$id.'/pick', ['lines' => [['line_id' => $this->lineId($id, 'SPR-1'), 'qty' => 1]], 'shipment_count' => 0])->assertCreated();
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/cancel')->assertStatus(409)->assertJsonPath('code', 'picking_cancel_refused');
    }

    public function test_a_prepaid_order_with_an_unpaid_additional_invoice_cannot_be_started(): void
    {
        $id = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['payment_method' => 'online', 'customer_id' => null]);
        DB::table('web_orders')->where('id', $id)->update(['pay_status' => 'betaald', 'paid_at' => now()]);
        WebOrderPaid::dispatch($id);
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/orders/'.$id.'/changes', ['changes' => [['op' => 'add', 'code' => 'PIJP-32', 'qty' => 1]]])->assertOk();

        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertStatus(409)->assertJsonPath('code', 'supplement_unpaid');
        Invoice::query()->where('web_order_id', $id)->whereNotNull('web_order_change_id')->update(['status' => Invoice::PAID, 'paid_at' => now()]);
        $this->postJson('/api/orderpick/orders/'.$id.'/picking/start')->assertOk()->assertJsonPath('picking.status', 'in_picking');
    }
}
