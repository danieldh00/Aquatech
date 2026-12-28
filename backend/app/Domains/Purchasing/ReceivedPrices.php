<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\PurchasePrices;

/**
 * What a confirmed price of a receipt or a later invoice changes (Melding: TAK-0532): the purchase price of the article
 * and the price at the supplier (or its pack), with a line in the price history. Without the second the next order would
 * start from the old supplier price again and its receipt would put that back on the article. The caller leaves out
 * backup suppliers. A line without a price or with price 0 (a free article) changes no price. After a newer price list the
 * purchase price of the article still follows what was paid, but the price at the supplier stays that of the list.
 */
final class ReceivedPrices
{
    public function __construct(private readonly PurchasePrices $articles) {}

    /** Call inside the caller's transaction. */
    public function follow(PurchaseOrder $order, PurchaseOrderLine $line, ?string $actorId, string $source): void
    {
        $cents = $line->unit_cost_cents;
        if ($cents === null || $cents <= 0) {
            return;
        }
        $this->articles->recordCostPrice($line->article_id, $cents, $actorId, $source);
        if ($this->renewedSince($order, $line->article_id)) {
            return;
        }
        $changed = $this->articles->followSupplierPrice($line->article_id, $order->supplier_id, $line->pack_name, $line->pack_qty, $cents);
        if ($changed !== null) {
            SupplierPriceHistory::query()->create([
                'article_id' => $line->article_id, 'supplier_id' => $order->supplier_id, 'price_list_id' => null, 'source' => SupplierPriceHistory::PURCHASE,
                'effective_on' => PriceListImport::today(), 'gross_price_cents' => null, 'discount_pct' => null, 'cost_price_cents' => $changed, 'created_by' => $actorId,
            ]);
        }
    }

    /** True when a price list, or a price typed in the price history, of this supplier took effect after the order was placed: that price is newer. */
    private function renewedSince(PurchaseOrder $order, string $articleId): bool
    {
        return $order->ordered_at !== null && SupplierPrice::query()->where('article_id', $articleId)->where('supplier_id', $order->supplier_id)
            ->where('applied_at', '>', $order->ordered_at)->exists();
    }
}
