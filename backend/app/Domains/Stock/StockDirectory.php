<?php

namespace App\Domains\Stock;

use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What other domains may ask of stock as a subquery of article ids (ADR 0030), for example the "Toon" choices of the
 * article list. The subqueries filter on the organisation themselves (they run outside the models).
 */
final class StockDirectory
{
    /** Ids of articles with stock on hand above zero. */
    public function withStock(): Builder
    {
        return $this->levels()->where('on_hand', '>', 0);
    }

    /** Ids of articles whose available stock (on hand − reserved) is below their minimum. */
    public function belowMinimum(): Builder
    {
        return $this->levels()->where('min_qty', '>', 0)->whereRaw('on_hand - '.$this->reservedSql().' < min_qty');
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

    private function levels(): Builder
    {
        return DB::table('stock_levels as levels')->select('levels.article_id')->where('levels.tenant_id', app(Tenancy::class)->id());
    }

    /** SQL for the reserved quantity of the article of `levels` (correlated subquery over the index). */
    private function reservedSql(): string
    {
        return '(select coalesce(sum(r.quantity), 0) from stock_reservations r where r.tenant_id = levels.tenant_id and r.article_id = levels.article_id)';
    }
}
