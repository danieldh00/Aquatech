<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\StockGateway;

/**
 * Stock for the purchasing tests: remembers every receipt and answers the levels it was given.
 */
final class FakeStockGateway implements StockGateway
{
    /** @var list<array{lines: list<array{article_id: string, quantity: string, unit_cost_cents: int|null}>, source: string}> */
    public array $receipts = [];

    /**
     * @param  array<string, array{on_hand: string, reserved: string, min_qty: string, reorder_qty: string|null}>  $levels
     */
    public function __construct(public array $levels = []) {}

    public function receive(array $lines, string $source, ?string $actorId): void
    {
        $this->receipts[] = ['lines' => $lines, 'source' => $source];
    }

    public function levels(?array $articleIds): array
    {
        return $articleIds === null ? $this->levels : array_intersect_key($this->levels, array_flip($articleIds));
    }

    public function partDemand(): array
    {
        return [];
    }

    public function composed(array $articleIds): array
    {
        return [];
    }

    /** @var array<string, string> */
    public array $locations = [];

    public function locations(array $articleIds): array
    {
        return array_intersect_key($this->locations, array_flip($articleIds));
    }
}
