<?php

namespace App\Domains\Stock;

/**
 * Hands out stock to a list of wishes, one after the other (ADR 0174, Melding: TAK-0373). A composed product takes the
 * assembled pieces first and makes the rest from its parts; parts shared with another line are only given once. Used for
 * the free stock of the webshop, the reservation of an order, the pick list and the shipment, so they never disagree.
 * Calculates only; whoever books does that through the StockLedger.
 *
 * @phpstan-import-type Part from \App\Domains\Articles\Composition\Compositions
 */
final class StockBudget
{
    /** More pieces than any stock holds: "as many as possible". */
    public const int AS_MANY_AS_POSSIBLE = Quantity::MAX;

    /**
     * @param  array<string, int>  $units  stock to hand out per article in ten-thousandths, the parts included
     * @param  array<string, list<Part>>  $parts  the parts per composed product
     */
    public function __construct(private array $units, private readonly array $parts) {}

    /**
     * Takes up to `$wanted` pieces of `$per` base units each.
     *
     * @return array{pieces: int, make: int, limit: string|null} pieces that can be delivered, the base units of them that
     *                                                           still have to be made, and the part that runs out first
     */
    public function take(string $articleId, int $wanted, int $per = 1): array
    {
        $assembled = intdiv(max(0, $this->units[$articleId] ?? 0), Quantity::SCALE);
        $makeable = 0;
        $limit = null;
        foreach ($this->parts[$articleId] ?? [] as $index => $part) {
            $possible = intdiv(max(0, $this->units[$part['article_id']] ?? 0), $part['quantity']);
            if ($index === 0 || $possible < $makeable) {
                $makeable = $possible;
                $limit = $part['article_id'];
            }
        }
        $pieces = max(0, min($wanted, intdiv($assembled + $makeable, $per)));
        $make = max(0, $pieces * $per - $assembled);
        $this->units[$articleId] = ($this->units[$articleId] ?? 0) - ($pieces * $per - $make) * Quantity::SCALE;
        foreach ($make > 0 ? $this->parts[$articleId] : [] as $part) {
            $this->units[$part['article_id']] = ($this->units[$part['article_id']] ?? 0) - $make * $part['quantity'];
        }

        return ['pieces' => $pieces, 'make' => $make, 'limit' => $limit];
    }

    /**
     * How much of each wish (whole base units per article) can be delivered. Loose articles go first: they have no
     * other source, a composed product may still have assembled pieces.
     *
     * @param  array<string, int>  $wanted
     * @return array<string, int>
     */
    public function takeAll(array $wanted): array
    {
        $given = [];
        foreach ([false, true] as $composed) {
            foreach ($wanted as $articleId => $qty) {
                if (isset($this->parts[$articleId]) === $composed) {
                    $given[$articleId] = $this->take($articleId, $qty)['pieces'];
                }
            }
        }

        return $given;
    }
}
