<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\Mail\PurchaseOrderPdf;
use App\Domains\Purchasing\PurchaseOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The product name at the manufacturer and the note for the manufacturer from the supplier block go on the purchase
 * order line as a snapshot and on the PDF (Melding: TAK-0086, part of TAK-0030).
 */
final class ManufacturerTextOrderLinesTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    public function test_the_line_keeps_a_snapshot_of_the_manufacturer_name_and_note(): void
    {
        $this->stockUser();
        $this->fakeStock();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['cost_price_cents' => 200]);
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [[
            'supplier_id' => $bosta->id, 'cost_price_cents' => 150, 'order_qty' => 1, 'preferred' => true,
            'supplier_product_name' => 'Rotor head 4"', 'supplier_note' => 'Please pack per 10',
        ]]])->assertOk();

        $created = $this->postJson('/api/purchasing/orders', ['supplier_id' => $bosta->id, 'lines' => [['article_id' => $article, 'quantity' => '5']]])
            ->assertCreated()
            ->assertJsonPath('lines.0.supplier_product_name', 'Rotor head 4"')
            ->assertJsonPath('lines.0.supplier_note', 'Please pack per 10')
            ->json('id');
        $this->assertIsString($created);
        $id = $created;

        // A later change of the supplier block does not rewrite the order that was made.
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [[
            'supplier_id' => $bosta->id, 'cost_price_cents' => 150, 'order_qty' => 1, 'preferred' => true,
            'supplier_product_name' => 'Other', 'supplier_note' => '',
        ]]])->assertOk();
        $this->getJson("/api/purchasing/orders/{$id}")->assertOk()->assertJsonPath('lines.0.supplier_product_name', 'Rotor head 4"');

        $order = PurchaseOrder::query()->whereKey($id)->sole();
        $this->assertStringContainsString('%PDF-', app(PurchaseOrderPdf::class)->render($order));
    }
}
