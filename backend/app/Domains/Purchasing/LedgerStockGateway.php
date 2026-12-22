<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\Composition\Compositions;
use App\Domains\Stock\ComponentDemand;
use App\Domains\Stock\StockException;
use App\Domains\Stock\StockLedger;

/**
 * Purchasing's view of the domain Stock (ADR 0035): receiving and stock levels go through the StockLedger, the only
 * place where stock changes (ADR 0030). A booking the ledger refuses becomes a 409 with its Dutch message.
 */
final class LedgerStockGateway implements StockGateway
{
    public function __construct(private readonly StockLedger $ledger, private readonly ComponentDemand $demand, private readonly Compositions $compositions) {}

    public function receive(array $lines, string $source, ?string $actorId): void
    {
        try {
            $this->ledger->receive($lines, $source, $actorId);
        } catch (StockException $refused) {
            throw new PurchasingConflict('stock_refused', $refused->getMessage());
        }
    }

    public function levels(?array $articleIds): array
    {
        return $this->ledger->levels($articleIds);
    }

    public function partDemand(): array
    {
        return $this->demand->perPart();
    }

    public function composed(array $articleIds): array
    {
        return array_keys($this->compositions->partsOf($articleIds));
    }

    public function locations(array $articleIds): array
    {
        $locations = [];
        foreach ($this->ledger->snapshot($articleIds) as $articleId => $row) {
            $locations[$articleId] = $row['location'];
        }

        return $locations;
    }
}
