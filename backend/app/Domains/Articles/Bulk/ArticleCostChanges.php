<?php

namespace App\Domains\Articles\Bulk;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Articles\PriceFactors;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Purchase prices that wait for an effective date (TAK-0092): planning them from a bulk change and applying the ones
 * that are due. A price for an archived article or an article group is dropped; the sale price of an article on a
 * factor follows the new purchase price.
 */
final class ArticleCostChanges
{
    public function __construct(private readonly PriceFactors $factors) {}

    /** Today in Europe/Amsterdam as Y-m-d: a date of today or earlier takes effect at once. */
    public static function today(): string
    {
        return CarbonImmutable::now('Europe/Amsterdam')->toDateString();
    }

    /**
     * Plans a purchase price for an article on a date, replacing an earlier plan of that article.
     */
    public function schedule(string $articleId, int $costPriceCents, string $effectiveOn, ?string $actorId): void
    {
        ArticleCostChange::query()->updateOrCreate(
            ['article_id' => $articleId],
            ['effective_on' => $effectiveOn, 'cost_price_cents' => $costPriceCents, 'created_by' => $actorId],
        );
    }

    /** Drops the planned prices of these articles: an immediate cost change replaces them. */
    /** @param  list<string>  $articleIds */
    public function cancel(array $articleIds): void
    {
        if ($articleIds !== []) {
            ArticleCostChange::query()->whereIn('article_id', $articleIds)->delete();
        }
    }

    /**
     * Applies the prices that are due (hourly round). Returns the number applied.
     */
    public function applyDue(?string $today = null): int
    {
        $today ??= self::today();
        $due = ArticleCostChange::query()->where('effective_on', '<=', $today)->orderBy('effective_on')->orderBy('id')->get();
        if ($due->isEmpty()) {
            return 0;
        }
        $articles = Article::query()->select(['id', 'is_group', 'archived_at'])->whereIn('id', $due->pluck('article_id'))->get()->keyBy('id');
        $applied = [];
        $actor = $due->first()->created_by;
        DB::transaction(function () use ($due, $articles, $actor, &$applied): void {
            foreach ($due as $change) {
                $article = $articles->get($change->article_id);
                if ($article !== null && ! $article->is_group && $article->archived_at === null) {
                    $old = Article::query()->whereKey($article->id)->value('cost_price_cents');
                    Article::query()->whereKey($article->id)->update(['cost_price_cents' => $change->cost_price_cents]);
                    ArticleCostHistory::note($article->id, is_int($old) ? $old : null, $change->cost_price_cents, 'bulk', $actor);
                    $applied[] = $article->id;
                }
                $change->delete();
            }
            // Inside the transaction: a failing reprice rolls the prices back and the plans stay for the next round.
            $this->factors->reprice($actor, 'bulk', $applied);
        });

        return count($applied);
    }
}
