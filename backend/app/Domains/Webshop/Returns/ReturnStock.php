<?php

namespace App\Domains\Webshop\Returns;

use App\Domains\Stock\StockReturnStock;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

/**
 * Stock of returned goods (ADR 0057). The domain Voorraad implements this interface (StockReturnStock): returned
 * pieces come back on stock as a movement of kind `retour`.
 */
#[Bind(StockReturnStock::class)]
interface ReturnStock
{
    /**
     * Books returned goods back on stock, inside the caller's transaction. Unknown or archived articles are skipped
     * (they cannot hold stock any more); gives the article ids that were skipped. Articles without stock keeping are left
     * alone: that is no failure, so they are not in the answer.
     *
     * @param  array<string, int>  $pieces  article id => whole base units coming back
     * @return list<string>
     */
    public function restock(string $returnNumber, array $pieces, ?User $actor): array;
}
