<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\Mail\PurchaseOrderPdf;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Purchase packs on purchase order lines (Melding: TAK-0030): a proposal becomes one concept line per pack of the
 * cheapest combination, with its own supplier number and the price per piece; quantity and stock stay in pieces.
 */
final class PackOrderLinesTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    /** Article A-1 at Bosta: loose € 1,50, bag of 10 (X-10, € 10,00) and box of 40 (X-40, € 36,00). */
    private function packedArticle(Supplier $bosta): string
    {
        $article = $this->article('A-1', ['cost_price_cents' => 200]);
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [[
            'supplier_id' => $bosta->id, 'cost_price_cents' => 150, 'order_qty' => 1, 'preferred' => true,
            'packs' => [
                ['name' => 'zak', 'qty' => 10, 'supplier_sku' => 'X-10', 'cost_price_cents' => 1000],
                ['name' => 'doos', 'qty' => 40, 'supplier_sku' => 'X-40', 'cost_price_cents' => 3600],
            ],
        ]]])->assertOk();

        return $article;
    }

    public function test_a_proposal_becomes_one_concept_line_per_pack(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->packedArticle($bosta);
        $this->fakeStock([$article => ['on_hand' => '0', 'reserved' => '0', 'min_qty' => '30', 'reorder_qty' => '60']]);

        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 1);
        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('updated', 0);

        $order = PurchaseOrder::query()->where('origin', PurchaseOrder::PROPOSAL)->sole();
        $this->getJson("/api/purchasing/orders/{$order->id}")->assertOk()
            ->assertJsonPath('total_cents', 5600)
            ->assertJsonPath('lines.0.supplier_sku', 'X-40')->assertJsonPath('lines.0.quantity', '40')->assertJsonPath('lines.0.unit_cost_cents', 90)
            ->assertJsonPath('lines.0.pack', ['name' => 'doos', 'qty' => 40, 'count' => '1'])
            ->assertJsonPath('lines.1.supplier_sku', 'X-10')->assertJsonPath('lines.1.quantity', '20')->assertJsonPath('lines.1.unit_cost_cents', 100)
            ->assertJsonPath('lines.1.pack', ['name' => 'zak', 'qty' => 10, 'count' => '2']);
        $this->assertStringContainsString('%PDF-', app(PurchaseOrderPdf::class)->render($order->refresh()));
    }

    public function test_an_order_can_have_the_same_article_in_two_packs_and_receives_in_pieces(): void
    {
        $this->stockUser();
        $stock = $this->fakeStock();
        $bosta = $this->supplier('Bosta');
        $article = $this->packedArticle($bosta);

        $this->postJson('/api/purchasing/orders', ['supplier_id' => $bosta->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '40', 'pack_name' => 'doos', 'pack_qty' => 40],
            ['article_id' => $article, 'quantity' => '5', 'pack_name' => 'bestaat niet', 'pack_qty' => 5],
            ['article_id' => $article, 'quantity' => '3'],
        ]])->assertCreated()
            ->assertJsonPath('lines.0.supplier_sku', 'X-40')->assertJsonPath('lines.0.unit_cost_cents', 90)
            ->assertJsonPath('lines.1.supplier_sku', '')->assertJsonPath('lines.1.unit_cost_cents', 150)
            ->assertJsonPath('lines.2.pack', null)->assertJsonPath('lines.2.unit_cost_cents', 150);

        $this->postJson('/api/purchasing/orders', ['supplier_id' => $bosta->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '40', 'pack_name' => 'Doos', 'pack_qty' => 40],
            ['article_id' => $article, 'quantity' => '80', 'pack_name' => 'doos', 'pack_qty' => 40],
        ]])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->postJson('/api/purchasing/orders', ['supplier_id' => $bosta->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '40', 'pack_name' => 'doos', 'pack_qty' => 1],
        ]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.pack_qty');
        $this->postJson('/api/purchasing/orders', ['supplier_id' => $bosta->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '40', 'pack_name' => 'doos'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.pack_qty');

        $order = PurchaseOrder::query()->sole();
        $this->postJson("/api/purchasing/orders/{$order->id}/place")->assertOk();
        $line = PurchaseOrderLine::query()->where('pack_name', 'doos')->sole();
        $this->postJson("/api/purchasing/orders/{$order->id}/receive", ['lines' => [['line_id' => $line->id, 'quantity' => '40', 'seen' => '0']]])->assertOk();
        $this->assertSame('40', $stock->receipts[0]['lines'][0]['quantity']);
        $this->assertSame(90, $stock->receipts[0]['lines'][0]['unit_cost_cents']);
    }

    public function test_a_line_of_packs_that_does_not_fill_whole_packs_has_no_count(): void
    {
        $line = new PurchaseOrderLine(['pack_name' => 'doos', 'pack_qty' => 40, 'quantity' => '50']);
        $this->assertNull($line->packCountUnits());
        $line->quantity = '80';
        $this->assertSame(20000, $line->packCountUnits());
    }

    public function test_the_packs_of_an_article_at_a_supplier_can_be_listed(): void
    {
        $id = '00000000-0000-4000-8000-000000000001';
        $this->getJson("/api/purchasing/suppliers/{$id}/packs?article_id={$id}")->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->getJson("/api/purchasing/suppliers/{$id}/packs?article_id={$id}")->assertForbidden();

        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->packedArticle($bosta);
        $this->getJson("/api/purchasing/suppliers/{$bosta->id}/packs")->assertUnprocessable()->assertJsonValidationErrors(['article_id']);
        $this->getJson("/api/purchasing/suppliers/{$bosta->id}/packs?article_id={$id}")->assertNotFound();
        $this->getJson("/api/purchasing/suppliers/{$bosta->id}/packs?article_id={$article}")->assertOk()->assertJsonPath('packs', [
            ['name' => 'zak', 'qty' => 10, 'supplier_sku' => 'X-10', 'cost_price_cents' => 1000],
            ['name' => 'doos', 'qty' => 40, 'supplier_sku' => 'X-40', 'cost_price_cents' => 3600],
        ]);
        $other = $this->supplier('Ander');
        $this->getJson("/api/purchasing/suppliers/{$other->id}/packs?article_id={$article}")->assertOk()->assertJsonPath('packs', []);

        DB::table('suppliers')->where('id', $bosta->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson("/api/purchasing/suppliers/{$bosta->id}/packs?article_id={$article}")->assertNotFound();
    }

    public function test_the_order_quantities_of_articles_at_a_supplier(): void
    {
        $id = '00000000-0000-4000-8000-000000000001';
        $this->getJson("/api/purchasing/suppliers/{$id}/order-quantities?article_ids[]={$id}")->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->getJson("/api/purchasing/suppliers/{$id}/order-quantities?article_ids[]={$id}")->assertForbidden();

        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $other = $this->supplier('Ander');
        $boxed = $this->article('B-1');
        $loose = $this->article('B-2');
        $this->putJson("/api/articles/{$boxed}/suppliers", ['suppliers' => [
            ['supplier_id' => $bosta->id, 'order_qty' => 20, 'preferred' => true],
            ['supplier_id' => $other->id, 'order_qty' => 50, 'preferred' => false],
        ]])->assertOk();
        $this->putJson("/api/articles/{$loose}/suppliers", ['suppliers' => [['supplier_id' => $bosta->id, 'order_qty' => 1, 'preferred' => true]]])->assertOk();
        $query = "order-quantities?article_ids[]={$boxed}&article_ids[]={$loose}&article_ids[]={$id}";
        $this->getJson("/api/purchasing/suppliers/{$bosta->id}/{$query}")->assertOk()->assertExactJson(['order_quantities' => [['article_id' => $boxed, 'order_qty' => 20]]]);
        $this->getJson("/api/purchasing/suppliers/{$other->id}/{$query}")->assertOk()->assertJsonPath('order_quantities.0.order_qty', 50);
        $this->getJson("/api/purchasing/suppliers/{$bosta->id}/order-quantities")->assertUnprocessable()->assertJsonValidationErrors(['article_ids']);
        $this->getJson("/api/purchasing/suppliers/{$bosta->id}/order-quantities?article_ids[]=x")->assertUnprocessable();
        $this->getJson("/api/purchasing/suppliers/{$bosta->id}/order-quantities?".http_build_query(['article_ids' => array_fill(0, 101, $id)]))->assertUnprocessable();

        // Ordering a loose number stays possible.
        $this->postJson('/api/purchasing/orders', ['supplier_id' => $bosta->id, 'lines' => [['article_id' => $boxed, 'quantity' => '25']]])->assertCreated()->assertJsonPath('lines.0.quantity', '25');

        DB::table('suppliers')->where('id', $bosta->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson("/api/purchasing/suppliers/{$bosta->id}/{$query}")->assertNotFound();
    }

    public function test_two_packs_with_the_same_name_can_both_be_on_an_order(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['cost_price_cents' => 200]);
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [[
            'supplier_id' => $bosta->id, 'cost_price_cents' => 150, 'order_qty' => 1, 'preferred' => true,
            'packs' => [
                ['name' => 'Doos', 'qty' => 10, 'supplier_sku' => 'D-10', 'cost_price_cents' => 1200],
                ['name' => 'Doos', 'qty' => 40, 'supplier_sku' => 'D-40', 'cost_price_cents' => 4000],
            ],
        ]]])->assertOk();

        $this->postJson('/api/purchasing/orders', ['supplier_id' => $bosta->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '10', 'pack_name' => 'Doos', 'pack_qty' => 10],
            ['article_id' => $article, 'quantity' => '40', 'pack_name' => 'Doos', 'pack_qty' => 40],
        ]])->assertCreated()
            ->assertJsonPath('lines.0.supplier_sku', 'D-10')->assertJsonPath('lines.0.unit_cost_cents', 120)
            ->assertJsonPath('lines.1.supplier_sku', 'D-40')->assertJsonPath('lines.1.unit_cost_cents', 100);
        $this->postJson('/api/purchasing/orders', ['supplier_id' => $bosta->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '10', 'pack_name' => 'Doos', 'pack_qty' => 10],
            ['article_id' => $article, 'quantity' => '20', 'pack_name' => 'doos', 'pack_qty' => 10],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['lines']);
    }

    public function test_a_pack_name_of_the_full_length_fits_on_an_order_and_in_a_proposal(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $name = str_pad('Omdoos met 4 binnendozen', 60, 'x');
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [[
            'supplier_id' => $bosta->id, 'cost_price_cents' => 150, 'order_qty' => 1, 'preferred' => true,
            'packs' => [['name' => $name, 'qty' => 10, 'supplier_sku' => 'X-10', 'cost_price_cents' => 1000]],
        ]]])->assertOk();
        $this->fakeStock([$article => ['on_hand' => '0', 'reserved' => '0', 'min_qty' => '10', 'reorder_qty' => null]]);

        $this->postJson('/api/purchasing/proposals/refresh')->assertOk()->assertJsonPath('created', 1);
        $this->postJson('/api/purchasing/orders', ['supplier_id' => $bosta->id, 'lines' => [['article_id' => $article, 'quantity' => '10', 'pack_name' => $name, 'pack_qty' => 10]]])
            ->assertCreated()->assertJsonPath('lines.0.pack.name', $name);
    }
}
