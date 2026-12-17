<?php

namespace App\Domains\Articles;

use App\Domains\Audit\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Price proposals (Melding: TAK-0165): an article in price mode `factor` whose price by the factor (Kostprijs x factor,
 * rounded) differs from its sale price. A proposal is derived, never stored: it appears as soon as the Kostprijs,
 * factor or settings give another price, and goes away when the sale price matches again. Overnemen writes the proposed
 * price; Negeren keeps the ignored price on the article (`price_proposal_dismissed_cents`), so that same proposal stays
 * away until another price follows.
 */
final class PriceProposals
{
    /** Most rows the list "Prijzen na te kijken" holds. */
    public const int MAX_ROWS = 5000;

    /** Most articles one Overnemen or Negeren takes. */
    public const int MAX_IDS = 1000;

    /** Articles checked per query when the whole list is built. */
    private const int CHUNK = 1000;

    public function __construct(private readonly PriceFactors $factors, private readonly AuditLog $audit) {}

    /**
     * The open proposal of one article, or null.
     *
     * @param  int|null  $factorPriceCents  the price the factor gives now (PriceFactors::forArticle)
     * @return array{proposed_cents: int, current_cents: int|null}|null
     */
    public static function of(Article $article, ?int $factorPriceCents): ?array
    {
        if ($article->is_group || $article->price_mode !== Article::PRICE_FACTOR || $factorPriceCents === null) {
            return null;
        }
        if ($factorPriceCents === $article->sale_price_cents || $factorPriceCents === $article->price_proposal_dismissed_cents) {
            return null;
        }

        return ['proposed_cents' => $factorPriceCents, 'current_cents' => $article->sale_price_cents];
    }

    /**
     * Every open proposal, biggest difference first: the list "Prijzen na te kijken". All factor articles are checked
     * (in chunks); only the answer is capped at MAX_ROWS, and `truncated` says when rows were left out.
     *
     * @return array{rows: list<array{id: string, code: string, name: string, cost_cents: int|null, current_cents: int|null, proposed_cents: int, difference_pct: float|null}>, truncated: bool}
     */
    public function rows(): array
    {
        $rows = [];
        $this->candidateQuery()->chunkById(self::CHUNK, function ($chunk) use (&$rows): void {
            $rows = [...$rows, ...$this->rowsOf(array_values($chunk->all()))];
        });
        usort($rows, static fn (array $left, array $right): int => [abs($right['difference_pct'] ?? 1000.0), $left['code']] <=> [abs($left['difference_pct'] ?? 1000.0), $right['code']]);

        return ['rows' => array_slice($rows, 0, self::MAX_ROWS), 'truncated' => count($rows) > self::MAX_ROWS];
    }

    /**
     * The proposal rows of these articles; articles without an open proposal are left out.
     *
     * @param  list<Article>  $articles
     * @return list<array{id: string, code: string, name: string, cost_cents: int|null, current_cents: int|null, proposed_cents: int, difference_pct: float|null}>
     */
    private function rowsOf(array $articles): array
    {
        $answers = $this->factors->forArticles($articles);
        $rows = [];
        foreach ($articles as $article) {
            $proposal = self::of($article, $answers[$article->id]['price_cents']);
            if ($proposal === null) {
                continue;
            }
            $current = $proposal['current_cents'];
            $rows[] = [
                'id' => $article->id, 'code' => $article->code, 'name' => $article->name,
                'cost_cents' => Article::landedCost($article->cost_price_cents, $article->transport_cost_cents),
                'current_cents' => $current, 'proposed_cents' => $proposal['proposed_cents'],
                'difference_pct' => $current === null || $current === 0 ? null : round(($proposal['proposed_cents'] - $current) / $current * 100, 1),
            ];
        }

        return $rows;
    }

    /**
     * Overnemen: the given articles get the price of their open proposal. Returns how many prices changed.
     *
     * @param  list<string>  $ids
     */
    public function accept(array $ids, string $actorId): int
    {
        return DB::transaction(fn (): int => $this->factors->reprice($actorId, 'voorstel overgenomen', $this->openIds($ids), direct: true));
    }

    /**
     * Negeren: the given articles keep their sale price; the price of their open proposal is remembered as ignored.
     * Returns how many proposals were ignored.
     *
     * @param  list<string>  $ids
     */
    public function dismiss(array $ids, string $actorId): int
    {
        $articles = $this->candidates($ids);
        $answers = $this->factors->forArticles($articles);
        $dismissed = 0;
        DB::transaction(function () use ($articles, $answers, $actorId, &$dismissed): void {
            foreach ($articles as $article) {
                $proposal = self::of($article, $answers[$article->id]['price_cents']);
                if ($proposal === null) {
                    continue;
                }
                Article::query()->whereKey($article->id)->update(['price_proposal_dismissed_cents' => $proposal['proposed_cents']]);
                $this->audit->record('articles.price_proposal_dismissed', $actorId, [
                    'article' => $article->code, 'current_cents' => $proposal['current_cents'], 'proposed_cents' => $proposal['proposed_cents'],
                ]);
                $dismissed++;
            }
        });

        return $dismissed;
    }

    /**
     * The ids among the given ones that have an open proposal now.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function openIds(array $ids): array
    {
        $articles = $this->candidates($ids);
        $answers = $this->factors->forArticles($articles);
        $open = [];
        foreach ($articles as $article) {
            if (self::of($article, $answers[$article->id]['price_cents']) !== null) {
                $open[] = $article->id;
            }
        }

        return $open;
    }

    /**
     * The given active articles in price mode `factor` (at most MAX_IDS, the request limit) with the columns a proposal needs.
     *
     * @param  list<string>  $ids
     * @return list<Article>
     */
    private function candidates(array $ids): array
    {
        return array_values($this->candidateQuery()->whereIn('id', $ids)->get()->all());
    }

    /**
     * Query of all active, non-group articles in price mode `factor`, with only the columns a proposal needs.
     *
     * @return Builder<Article>
     */
    private function candidateQuery(): Builder
    {
        return Article::query()
            ->select(['id', 'code', 'name', 'is_group', 'category_id', 'cost_price_cents', 'transport_cost_cents', 'sale_price_cents', 'price_mode', 'price_factor', 'price_proposal_dismissed_cents'])
            ->where('price_mode', Article::PRICE_FACTOR)->where('is_group', false)->whereNull('archived_at');
    }
}
