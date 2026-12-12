<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Article;

/**
 * Builders for the stock tests: an article without going through the Articles API.
 */
trait StockTestHelpers
{
    /**
     * @param  array<string, mixed>  $extra
     */
    private function article(string $code = 'KBI.20.12', ?int $costCents = 100, array $extra = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Artikel '.$code, 'unit' => 'st', 'cost_price_cents' => $costCents, 'sale_price_cents' => 250, ...$extra])->save();

        return $article;
    }

    /**
     * Books a receipt through the API as the signed-in user.
     */
    private function receive(Article $article, string $quantity, ?int $unitCost = null): void
    {
        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'ontvangst', 'quantity' => $quantity, 'unit_cost_cents' => $unitCost])->assertCreated();
    }
}
