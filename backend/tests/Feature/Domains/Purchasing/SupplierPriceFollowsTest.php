<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\ArticleSupplierPack;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Purchasing\SupplierPriceHistory;
use App\Domains\Suppliers\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A confirmed purchase price (receipt or later invoice) also becomes the price at the supplier, and only the supplier
 * the article follows changes a price (Melding: TAK-0532).
 */
final class SupplierPriceFollowsTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    /** Books a receipt without an order and gives its id. */
    private function receiveNow(Supplier $supplier, string $article, ?int $cents, string $pack = '', ?int $packQty = null): string
    {
        $line = ['article_id' => $article, 'quantity' => $packQty === null ? '5' : (string) $packQty, 'unit_cost_cents' => $cents];

        return $this->text($this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier->id, 'lines' => [
            $pack === '' ? $line : [...$line, 'pack_name' => $pack, 'pack_qty' => $packQty],
        ]])->assertCreated(), 'id');
    }

    private function cost(string $article): ?int
    {
        return Article::query()->findOrFail($article)->cost_price_cents;
    }

    private function linkPrice(string $article, Supplier $supplier): ?int
    {
        return ArticleSupplier::query()->where('article_id', $article)->where('supplier_id', $supplier->id)->sole()->cost_price_cents;
    }

    public function test_a_receipt_at_another_price_becomes_the_price_of_the_supplier(): void
    {
        $this->stockUser();
        $this->fakeStock();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$bosta, 1000]]);

        $this->receiveNow($bosta, $article, 1200);

        $this->assertSame(1200, $this->cost($article));
        $this->assertSame(1200, $this->linkPrice($article, $bosta));
        $this->order($bosta, [['article_id' => $article, 'quantity' => '1']])->assertJsonPath('lines.0.unit_cost_cents', 1200);
        $history = SupplierPriceHistory::query()->where('article_id', $article)->sole();
        $this->assertSame(['inkoop', 1200], [$history->source, $history->cost_price_cents]);

        // The same price again is no change, and a free article changes nothing.
        $this->receiveNow($bosta, $article, 1200);
        $this->receiveNow($bosta, $article, 0);
        $this->assertSame(1200, $this->cost($article));
        $this->assertSame(1200, $this->linkPrice($article, $bosta));
        $this->assertSame(1, SupplierPriceHistory::query()->count());
    }

    public function test_a_price_from_an_invoice_reaches_the_supplier_too(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$bosta, 1000]]);
        $order = $this->receiveNow($bosta, $article, 1000);
        $line = PurchaseOrderLine::query()->where('order_id', $order)->sole();

        $this->postJson("/api/purchasing/orders/{$order}/invoice/apply", ['lines' => [['line_id' => $line->id, 'unit_cost_cents' => 1200]]])->assertOk();

        $this->assertSame(1200, $this->cost($article));
        $this->assertSame(1200, $this->linkPrice($article, $bosta));
    }

    public function test_a_pack_gets_the_new_price_and_loose_pieces_keep_theirs(): void
    {
        $this->stockUser();
        $this->fakeStock();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [[
            'supplier_id' => $bosta->id, 'cost_price_cents' => 150, 'order_qty' => 1, 'preferred' => true,
            'packs' => [['name' => 'Zak', 'qty' => 3, 'supplier_sku' => 'X-3', 'cost_price_cents' => 1000]],
        ]]])->assertOk();

        // 1000 / 3 rounds to 333 per piece: that is the known price, not a new one of 999.
        $this->receiveNow($bosta, $article, 333, 'zak', 3);
        $this->assertSame(1000, ArticleSupplierPack::query()->sole()->cost_price_cents);

        $this->receiveNow($bosta, $article, 400, 'zak', 3);
        $this->assertSame(1200, ArticleSupplierPack::query()->sole()->cost_price_cents);
        $this->assertSame(150, $this->linkPrice($article, $bosta));
        $this->order($bosta, [['article_id' => $article, 'quantity' => '3', 'pack_name' => 'Zak', 'pack_qty' => 3]])->assertJsonPath('lines.0.unit_cost_cents', 400);
    }

    public function test_a_price_list_that_is_newer_than_the_order_stays(): void
    {
        $this->stockUser();
        $this->fakeStock();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$bosta, 1000]]);
        $order = $this->text($this->order($bosta, [['article_id' => $article, 'quantity' => '5']]), 'id');
        $this->postJson("/api/purchasing/orders/{$order}/place")->assertOk();
        $this->travel(1)->days();
        $this->postJson("/api/purchasing/articles/{$article}/prices", ['supplier_id' => $bosta->id, 'cost_price_cents' => 1100, 'effective_on' => now('Europe/Amsterdam')->toDateString()])->assertSuccessful();

        $line = PurchaseOrderLine::query()->where('order_id', $order)->sole();
        $this->postJson("/api/purchasing/orders/{$order}/receive", ['lines' => [['line_id' => $line->id, 'quantity' => '5', 'seen' => '0']]])->assertOk();

        $this->assertSame(1100, $this->linkPrice($article, $bosta));
    }

    public function test_a_supplier_that_is_not_linked_is_a_backup_when_the_article_has_suppliers(): void
    {
        $this->stockUser();
        $this->fakeStock();
        $bosta = $this->supplier('Bosta');
        $hurry = $this->supplier('Spoed');
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$bosta, 1000]]);

        $order = $this->receiveNow($hurry, $article, 2500);

        $this->assertSame(1000, $this->cost($article));
        $this->assertSame(1000, $this->linkPrice($article, $bosta));
        $this->getJson("/api/purchasing/orders/{$order}")->assertJsonPath('lines.0.backup.preferred_supplier_name', 'Bosta')->assertJsonPath('lines.0.backup.extra_per_unit_cents', 1500);

        // Only an article without suppliers follows any receipt.
        $loose = $this->article('B-1', ['cost_price_cents' => 1000]);
        $this->receiveNow($hurry, $loose, 2500);
        $this->assertSame(2500, $this->cost($loose));
    }
}
