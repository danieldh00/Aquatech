<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OrderRows;
use Tests\TestCase;

/**
 * Who the stock is held for and which document a movement comes from (Melding: TAK-0543).
 */
final class StockDocumentsTest extends TestCase
{
    use OrderRows, RefreshDatabase, StockTestHelpers;

    public function test_a_reservation_names_the_order_or_work_order_and_its_customer(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $workOrder = $this->workOrderRow();
        DB::table('work_orders')->where('id', $workOrder)->update(['number' => 'WO-2026-0001', 'customer_name' => 'Hoveniersbedrijf Test']);
        $order = $this->webOrderRow();
        DB::table('web_orders')->where('id', $order)->update(['number' => 'VO-2026-0002', 'name' => 'Testklant']);
        StockReservation::query()->create(['article_id' => $article->id, 'work_order_id' => $workOrder, 'quantity' => '2']);
        $this->travel(1)->minutes();
        StockReservation::query()->create(['article_id' => $article->id, 'web_order_id' => $order, 'quantity' => '3']);

        $this->getJson('/api/stock/reservations')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.owner', 'webshopbestelling')->assertJsonPath('data.0.owner_id', $order)
            ->assertJsonPath('data.0.owner_number', 'VO-2026-0002')->assertJsonPath('data.0.customer', 'Testklant')
            ->assertJsonPath('data.1.owner_id', $workOrder)->assertJsonPath('data.1.owner_number', 'WO-2026-0001')->assertJsonPath('data.1.customer', 'Hoveniersbedrijf Test');

        $this->getJson('/api/stock/articles/'.$article->id)->assertOk()->assertJsonPath('reservations.0.owner_number', 'WO-2026-0001')->assertJsonPath('reservations.1.customer', 'Testklant');

        $this->actingAs(User::factory()->withRights('voorraad.inzien')->create());
        $this->getJson('/api/stock/reservations')->assertOk()
            ->assertJsonPath('data.0.owner_number', 'VO-2026-0002')->assertJsonPath('data.0.customer', null)->assertJsonPath('data.1.customer', null);
    }

    public function test_reservations_are_searched_on_the_article_also_for_a_part_of_a_product_to_make(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $pump = $this->article('POMP.1');
        $part = $this->article('SLANG.9');
        $product = $this->article('SET.5');
        DB::table('article_components')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $product->tenant_id, 'article_id' => $product->id, 'component_id' => $part->id, 'quantity' => 2, 'sort' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $order = $this->webOrderRow();
        foreach ([$pump, $product] as $article) {
            StockReservation::query()->create(['article_id' => $article->id, 'web_order_id' => $order, 'quantity' => '1']);
        }

        $this->getJson('/api/stock/reservations')->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/api/stock/reservations?q=pomp.1')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', 'POMP.1');
        $this->getJson('/api/stock/reservations?q=slang')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.part_of', 'SET.5')->assertJsonPath('data.0.quantity', '2')->assertJsonPath('data.0.owner_id', $order);
        $this->getJson('/api/stock/reservations?q=nergens')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/stock/reservations?q='.str_repeat('a', 101))->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_a_movement_links_to_the_document_behind_its_source(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->article();
        $other = $this->article('ANDER.1');
        $workOrder = $this->workOrderRow();
        $order = $this->webOrderRow();
        $invoice = (string) Str::uuid7();
        $supplier = (string) Str::uuid7();
        DB::table('suppliers')->insert(['id' => $supplier, 'tenant_id' => $article->tenant_id, 'name' => 'Leverancier', 'order_email' => '', 'country' => 'NL', 'currency' => 'EUR', 'created_at' => now(), 'updated_at' => now()]);
        $purchase = PurchaseOrder::query()->create(['number' => 'IO-2026-0007', 'supplier_id' => $supplier, 'status' => 'besteld', 'origin' => PurchaseOrder::MANUAL]);
        $orderNumber = (string) WebOrder::query()->select(['id', 'number'])->findOrFail($order)->number;
        $workNumber = (string) WorkOrder::query()->select(['id', 'number'])->findOrFail($workOrder)->number;

        $ledger = app(StockLedger::class);
        $sources = [
            ['inkoop:IO-2026-0007', null, ['type' => 'purchase_order', 'id' => $purchase->id, 'number' => 'IO-2026-0007']],
            ['webshop:'.$orderNumber, null, ['type' => 'order', 'id' => $order, 'number' => $orderNumber]],
            ['bestelling:'.$orderNumber, null, ['type' => 'order', 'id' => $order, 'number' => $orderNumber]],
            ['nacalculatie:'.$workNumber, $workOrder, ['type' => 'work_order', 'id' => $workOrder, 'number' => $workNumber]],
            ['factuur:'.$invoice, null, ['type' => 'invoice', 'id' => $invoice, 'number' => null]],
            ['inkoop:IO-BESTAAT-NIET', null, null],
            ['handmatig', null, null],
        ];
        foreach ($sources as [$source, $owner]) {
            $ledger->book($article->id, Quantity::SCALE, StockMovement::CORRECTION, $source, '', null, false, $owner);
            $this->travel(1)->minutes();
        }
        $ledger->book($other->id, Quantity::SCALE, StockMovement::CORRECTION, 'handmatig', '', null);

        $answer = $this->getJson('/api/stock/movements?article='.$article->id)->assertOk()->assertJsonPath('total', count($sources))
            ->assertJsonPath('article', ['id' => $article->id, 'code' => $article->code, 'name' => $article->name]);
        foreach (array_reverse($sources) as $index => [, , $document]) {
            $answer->assertJsonPath("data.{$index}.document", $document);
        }
        $this->getJson('/api/stock/movements')->assertOk()->assertJsonPath('article', null)->assertJsonPath('total', count($sources) + 1);
    }
}
