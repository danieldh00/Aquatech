<?php

namespace App\Domains\Stock;

use App\Domains\Webshop\Returns\ReturnStock;
use App\Models\User;

/**
 * Returned webshop goods back on stock (ADR 0057): one movement of kind `retour` per article, source
 * `retour:<number>`, at the current cost price of the article. Runs inside the transaction of the return.
 */
final class StockReturnStock implements ReturnStock
{
    public function __construct(private readonly StockLedger $ledger) {}

    public function restock(string $returnNumber, array $pieces, ?User $actor): array
    {
        $pieces = array_filter($pieces, static fn (int $qty): bool => $qty > 0);
        $this->ledger->lockArticles(array_keys($pieces));
        $skipped = [];
        foreach ($pieces as $articleId => $qty) {
            try {
                $this->ledger->book($articleId, $qty * Quantity::SCALE, StockMovement::RETURN, 'retour:'.$returnNumber, 'Retour '.$returnNumber, $actor);
            } catch (StockException) {
                $skipped[] = $articleId;
            }
        }

        return $skipped;
    }
}
