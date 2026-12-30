<?php

namespace App\Domains\Stock;

use App\Domains\Articles\Composition\Compositions;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What other domains may ask of stock as a subquery of article ids (ADR 0030), for example the "Toon" choices of the
 * article list. The subqueries filter on the organisation themselves (they run outside the models).
 */
final class StockDirectory
{
    public function __construct(private readonly Compositions $compositions) {}

    /** Ids of articles with stock on hand above zero. */
    public function withStock(): Builder
    {
        return $this->levels()->where('on_hand', '>', 0);
    }

    /** Ids of articles whose available stock (on hand − reserved) is below their minimum; what is phased out has no minimum any more. */
    public function belowMinimum(): Builder
    {
        return $this->levels()->where('min_qty', '>', 0)->whereRaw('on_hand - '.$this->reservedSql().' < min_qty')
            ->whereNotExists(function (Builder $article): void {
                $article->selectRaw('1')->from('articles as ending')->whereColumn('ending.id', 'levels.article_id')->where('ending.tenant_id', app(Tenancy::class)->id())->where('ending.phase_out', true);
            });
    }

    /**
     * Ids of active articles below their minimum that have no preferred supplier, so no automatic purchase proposal
     * is ever made for them (TAK-0100). A composed product is made in house, so it needs no supplier (TAK-0373).
     */
    public function belowMinimumWithoutSupplier(): Builder
    {
        return $this->belowMinimum()
            ->whereExists(function (Builder $article): void {
                $article->selectRaw('1')->from('articles as a')->whereColumn('a.id', 'levels.article_id')->where('a.tenant_id', app(Tenancy::class)->id())
                    ->whereNull('a.archived_at')->where('a.is_group', false);
            })
            ->whereNotExists(function (Builder $part): void {
                $part->selectRaw('1')->from('article_components as c')->whereColumn('c.article_id', 'levels.article_id')->where('c.tenant_id', app(Tenancy::class)->id());
            })
            ->whereNotExists(function (Builder $link): void {
                $link->selectRaw('1')->from('article_suppliers as s')->whereColumn('s.article_id', 'levels.article_id')->where('s.tenant_id', app(Tenancy::class)->id())->where('s.preferred', true);
            });
    }

    /** Ids of articles whose available stock (on hand − reserved) is below zero. */
    public function shortage(): Builder
    {
        return $this->levels()->whereRaw('on_hand - '.$this->reservedSql().' < 0');
    }

    /** Ids of articles whose stock is not zero (also archived ones; for a count). */
    public function notZero(): Builder
    {
        return $this->levels()->where('on_hand', '<>', 0);
    }

    /**
     * Free stock (on hand − reserved) per article in whole base units, rounded down; an article without a stock
     * level counts as 0. For the webshop availability (ADR 0030). A composed product counts the assembled pieces plus
     * what can still be made from the free stock of its parts (ADR 0174); only that one number leaves this domain.
     *
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    public function available(array $articleIds): array
    {
        $parts = $this->compositions->stockPartsOf($articleIds);
        $free = $this->freeUnits($articleIds, $parts);
        $available = [];
        foreach ($articleIds as $articleId) {
            $available[$articleId] = isset($parts[$articleId])
                ? (new StockBudget($free, $parts))->take($articleId, StockBudget::AS_MANY_AS_POSSIBLE)['pieces']
                : (int) floor(($free[$articleId] ?? 0) / Quantity::SCALE);
        }

        return $available;
    }

    /**
     * For a composed product: how many pieces can be made from the free stock of its parts, the part that runs out first
     * and the total with the assembled pieces that are free. Null for a normal article.
     *
     * @return array{makeable: int, total: int, limited_by: string|null}|null
     */
    public function assembly(string $articleId): ?array
    {
        $parts = $this->compositions->stockPartsOf([$articleId]);
        if ($parts === []) {
            return null;
        }
        $taken = (new StockBudget($this->freeUnits([$articleId], $parts), $parts))->take($articleId, StockBudget::AS_MANY_AS_POSSIBLE);

        return ['makeable' => $taken['make'], 'total' => $taken['pieces'], 'limited_by' => $taken['limit']];
    }

    /**
     * The free stock to hand out to the lines of an order, composed products and their parts included.
     *
     * @param  list<string>  $articleIds
     */
    public function budget(array $articleIds): StockBudget
    {
        $parts = $this->compositions->stockPartsOf($articleIds);

        return new StockBudget($this->freeUnits($articleIds, $parts), $parts);
    }

    /**
     * Free stock (on hand − reserved) per article, in ten-thousandths; an article without a stock row is left out.
     *
     * @param  list<string>  $articleIds
     * @return array<string, int>
     */
    public function free(array $articleIds): array
    {
        return $this->freeUnits($articleIds, []);
    }

    /**
     * Free stock (on hand − reserved) of these articles and the given parts, in ten-thousandths.
     *
     * @param  list<string>  $articleIds
     * @param  array<string, list<array{article_id: string, quantity: int}>>  $parts
     * @return array<string, int>
     */
    private function freeUnits(array $articleIds, array $parts): array
    {
        $ids = array_values(array_unique([...$articleIds, ...array_column(array_merge(...array_values($parts)), 'article_id')]));
        if ($ids === []) {
            return [];
        }
        $free = [];
        foreach ($this->levels()->addSelect(DB::raw('levels.on_hand - '.$this->reservedSql().' as free'))->whereIn('levels.article_id', $ids)->get() as $row) {
            /** @var object{article_id: string, free: string} $row */
            $free[$row->article_id] = Quantity::parse($row->free);
        }

        return $free;
    }

    private function levels(): Builder
    {
        return DB::table('stock_levels as levels')->select('levels.article_id')->where('levels.tenant_id', app(Tenancy::class)->id());
    }

    /**
     * SQL for the reserved quantity of the article of `levels` (correlated subqueries over the index): its own
     * reservations and what composed products that still have to be made hold of it.
     *
     * @return literal-string
     */
    private function reservedSql(): string
    {
        return '((select coalesce(sum(r.quantity), 0) from stock_reservations r where r.tenant_id = levels.tenant_id and r.article_id = levels.article_id) + '.ComponentDemand::heldSql().')';
    }
}
