<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\PurchaseOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OrderRows;
use Tests\TestCase;

/**
 * Goods receipt in the orderpick app (ADR 0141): rights, lookup on order/article, no prices, receiving with `seen`.
 */
final class GoodsReceiptTest extends TestCase
{
    use OrderRows;
    use PurchasingTestHelpers, RefreshDatabase;

    public function test_every_route_needs_login_and_the_right_voorraad(): void
    {
        $id = (string) Str::uuid7();
        $routes = [['GET', '/api/orderpick/receipts'], ['GET', '/api/orderpick/receipts/lookup?code=A'], ['GET', "/api/orderpick/receipts/{$id}"], ['POST', "/api/orderpick/receipts/{$id}/receive"]];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        // A picker without the personal right Voorraad: bewerken books no receipts (Melding: TAK-0350).
        foreach (['planner', 'picker'] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create());
            foreach ($routes as [$method, $uri]) {
                $this->json($method, $uri)->assertForbidden();
            }
        }
    }

    public function test_a_picker_finds_receives_and_never_sees_prices(): void
    {
        $stock = $this->fakeStock();
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['ean' => '4006381333931', 'cost_price_cents' => 1000]);
        $this->link($article, [[$bosta, 1100]]);
        $stock->locations[$article] = 'B-02';
        $order = $this->order($bosta, [['article_id' => $article, 'quantity' => '10', 'supplier_sku' => 'SKU-9']]);
        $id = $this->text($order, 'id');
        $line = $this->text($order, 'lines.0.id');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        $number = $this->text($order, 'number');

        $this->receiver();
        $list = $this->getJson('/api/orderpick/receipts')->assertOk()->assertJsonPath('data.0.number', $number)->assertJsonPath('data.0.open_quantity', '10');
        $this->assertStringNotContainsString('cost', (string) $list->getContent());

        // A scan of the order number, the EAN or the supplier number finds the order; an unknown code finds nothing.
        $this->getJson('/api/orderpick/receipts/lookup?code='.strtolower($number))->assertOk()->assertJsonPath('kind', 'order')->assertJsonPath('orders.0.id', $id);
        $this->getJson('/api/orderpick/receipts/lookup?code=4006381333931')->assertOk()->assertJsonPath('kind', 'article')->assertJsonPath('orders.0.id', $id);
        $this->getJson('/api/orderpick/receipts/lookup?code=sku-9')->assertOk()->assertJsonPath('kind', 'article');
        $this->getJson('/api/orderpick/receipts/lookup?code=NOPE')->assertOk()->assertJsonPath('kind', 'none')->assertJsonPath('orders', []);

        $detail = $this->getJson("/api/orderpick/receipts/{$id}")->assertOk()
            ->assertJsonPath('order.lines.0.location', 'B-02')->assertJsonPath('order.lines.0.open', '10');
        $this->assertSame(['4006381333931', 'A-1', 'SKU-9'], $detail->json('order.lines.0.scan_codes'));
        $this->assertStringNotContainsString('cost', (string) $detail->getContent());

        $this->postJson("/api/orderpick/receipts/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '4', 'seen' => '0']]])
            ->assertOk()->assertJsonPath('complete', false)->assertJsonPath('pieces', '4');
        $this->postJson("/api/orderpick/receipts/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '4', 'seen' => '0']]])
            ->assertConflict()->assertJsonPath('code', 'changed');
        $this->postJson("/api/orderpick/receipts/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '9', 'seen' => '4']]])
            ->assertConflict()->assertJsonPath('code', 'over_received');
        $this->postJson("/api/orderpick/receipts/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '9', 'seen' => '4']], 'allow_over' => true])
            ->assertOk()->assertJsonPath('complete', true);

        // A fully received order is no longer open for receipt.
        $this->getJson("/api/orderpick/receipts/{$id}")->assertConflict()->assertJsonPath('code', 'not_receivable');
        $this->getJson('/api/orderpick/receipts')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_concept_or_unknown_order_cannot_be_received_here(): void
    {
        $this->fakeStock();
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $this->link($article, [[$bosta, 1100]]);
        $id = $this->text($this->order($bosta, [['article_id' => $article, 'quantity' => '1']]), 'id');

        $this->receiver();
        $this->getJson("/api/orderpick/receipts/{$id}")->assertConflict();
        $this->getJson('/api/orderpick/receipts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/orderpick/receipts/'.Str::uuid7())->assertNotFound();
    }

    public function test_receiving_needs_the_module_ontvangst(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = (string) Str::uuid7();
        $this->postJson("/api/orderpick/receipts/{$id}/receive", ['lines' => []])->assertNotFound();
        $this->putJson('/api/admin/modules', ['flags' => ['ontvangst' => false]])->assertOk();
        $this->postJson("/api/orderpick/receipts/{$id}/receive", ['lines' => []])->assertStatus(409)->assertJsonPath('code', 'module_off');
        $this->getJson('/api/orderpick/receipts')->assertOk();
    }

    public function test_a_supplier_delivery_to_the_customer_is_not_receivable_here(): void
    {
        $this->fakeStock();
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['ean' => '4006381333931']);
        $this->link($article, [[$bosta, 1100]]);
        $order = $this->order($bosta, [['article_id' => $article, 'quantity' => '2']]);
        $id = $this->text($order, 'id');
        $line = $this->text($order, 'lines.0.id');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        DB::table('purchase_orders')->where('id', $id)->update(['web_order_id' => $this->webOrderRow(), 'delivery_kind' => PurchaseOrder::TO_CUSTOMER]);

        $this->receiver();
        $this->getJson('/api/orderpick/receipts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/orderpick/receipts/lookup?code=4006381333931')->assertOk()->assertJsonPath('kind', 'none');
        $this->getJson("/api/orderpick/receipts/{$id}")->assertConflict()->assertJsonPath('code', 'not_receivable');
        $this->postJson("/api/orderpick/receipts/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '1', 'seen' => '0']]])
            ->assertConflict()->assertJsonPath('code', 'not_receivable');
    }

    public function test_the_purchasing_receive_route_refuses_a_supplier_delivery_to_the_customer(): void
    {
        $this->fakeStock();
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $this->link($article, [[$bosta, 1100]]);
        $order = $this->order($bosta, [['article_id' => $article, 'quantity' => '2']]);
        $id = $this->text($order, 'id');
        $line = $this->text($order, 'lines.0.id');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        DB::table('purchase_orders')->where('id', $id)->update(['web_order_id' => $this->webOrderRow(), 'delivery_kind' => PurchaseOrder::TO_CUSTOMER]);

        $this->postJson("/api/purchasing/orders/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '1', 'seen' => '0']]])
            ->assertConflict()->assertJsonPath('code', 'not_receivable');

        DB::table('purchase_orders')->where('id', $id)->update(['delivery_kind' => PurchaseOrder::TO_WAREHOUSE]);
        $this->postJson("/api/purchasing/orders/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '1', 'seen' => '0']]])->assertOk();
    }
}
