<?php

namespace App\Domains\Articles;

/**
 * The overview behind Artikelen > Prijsfactor: every article in price mode `factor` with the factor it gets, where that
 * factor comes from, the price it gives and the margin now and after, remarks first (as in the old screen).
 */
final class PriceOverview
{
    /** Most rows one overview holds. */
    public const int MAX_ROWS = 5000;

    public function __construct(private readonly PriceFactors $factors) {}

    /**
     * @return list<array{id: string, code: string, name: string, unit: string, cost_price_cents: int|null, factor: string|null, source: string|null, sale_price_cents: int|null, new_price_cents: int|null, margin_pct: float|null, new_margin_pct: float|null, problem: string}>
     */
    public function rows(): array
    {
        $articles = Article::query()
            ->select(['id', 'code', 'name', 'unit', 'category_id', 'cost_price_cents', 'transport_cost_cents', 'sale_price_cents', 'price_factor'])
            ->where('price_mode', Article::PRICE_FACTOR)->where('is_group', false)->whereNull('archived_at')
            ->orderBy('code')->limit(self::MAX_ROWS)->get();
        $answers = $this->factors->forArticles($articles);

        $rows = [];
        foreach ($articles as $article) {
            $answer = $answers[$article->id];
            // Margin on the Kostprijs (purchase + inbound transport, TAK-0165).
            $landed = Article::landedCost($article->cost_price_cents, $article->transport_cost_cents);
            $rows[] = [
                'id' => $article->id, 'code' => $article->code, 'name' => $article->name, 'unit' => $article->unit,
                'cost_price_cents' => $article->cost_price_cents, 'factor' => $answer['factor'], 'source' => $answer['source'],
                'sale_price_cents' => $article->sale_price_cents, 'new_price_cents' => $answer['price_cents'],
                'margin_pct' => PriceRounding::marginPct($article->sale_price_cents, $landed),
                'new_margin_pct' => PriceRounding::marginPct($answer['price_cents'], $landed),
                'problem' => $answer['factor'] === null ? 'Geen factor ingesteld' : ($answer['price_cents'] === null ? 'Geen inkoopprijs' : ''),
            ];
        }
        usort($rows, static fn (array $left, array $right): int => [$right['problem'] !== '', $left['code']] <=> [$left['problem'] !== '', $right['code']]);

        return $rows;
    }
}
