<?php

namespace App\Domains\Articles\Bulk;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Articles\PriceFactors;
use App\Domains\Articles\PriceRounding;
use App\Domains\Articles\PriceSettings;
use Illuminate\Support\Facades\DB;

/**
 * Changes purchase price, sale price or price factor of many articles at once, first as a preview (old and new per
 * article, with a warning for deviating factors) and then for real. Per field one choice: set to, raise by or lower by
 * (an amount in cents or a percentage). The sale price of an article in price mode `factor` follows by itself.
 * Sale price and factor are never changed together: the sale price then comes from the factor.
 */
final class BulkPrices
{
    public const array MODES = ['set', 'raise', 'lower'];

    /** At most this many articles in one go. */
    public const int MAX = 500;

    /** At most this many rows in the preview; the counts cover all articles. */
    public const int PREVIEW_ROWS = 200;

    public function __construct(private readonly PriceFactors $factors, private readonly ArticleCostChanges $costChanges, private readonly Compositions $compositions) {}

    /**
     * What happens to each article. `patch` holds the columns that change; `skip` is the reason an article stays as it is.
     *
     * @param  list<string>  $ids
     * @param  array{cost?: array{mode: string, unit: string, value: string}, sale?: array{mode: string, unit: string, value: string}, factor?: array{mode: string, unit: string, value: string}}  $changes
     * @param  string|null  $costEffectiveOn  Y-m-d; with a later date the sale price is still based on the current purchase price
     * @return list<array{article: Article, before: array{cost: int|null, sale: int|null, factor: string|null}, after: array{cost: int|null, sale: int|null, factor: string|null}, patch: array<string, mixed>, skip: string|null}>
     */
    public function plan(array $ids, array $changes, ?string $costEffectiveOn = null): array
    {
        $costLater = self::isLater($costEffectiveOn);
        $articles = Article::query()
            ->select(['id', 'code', 'name', 'is_group', 'category_id', 'cost_price_cents', 'transport_cost_cents', 'sale_price_cents', 'price_mode', 'price_factor', 'archived_at'])
            ->whereIn('id', $ids)->get()->keyBy('id');
        $current = $this->factors->forArticles($articles->all());

        $composed = isset($changes['cost']) ? $this->compositions->partsOf($ids) : [];

        $plans = [];
        foreach ($ids as $id) {
            $article = $articles->get($id);
            if ($article === null) {
                continue;
            }
            $factorNow = $article->price_mode === Article::PRICE_FACTOR ? ($article->price_factor ?? $current[$id]['factor']) : null;
            $before = ['cost' => $article->cost_price_cents, 'sale' => $article->sale_price_cents, 'factor' => $factorNow];
            $plan = ['article' => $article, 'before' => $before, 'after' => $before, 'patch' => [], 'skip' => null];
            $plan['skip'] = $this->skipReason($article) ?? (isset($composed[$id]) ? ArticleText::get('bulkprice_composed') : null);
            if ($plan['skip'] === null) {
                $plan = $this->change($plan, $changes, $current[$id]['factor'], $costLater);
            }
            $plans[] = $plan;
        }

        return $plans;
    }

    /**
     * Writes the planned changes in one transaction and puts the factor prices right. With an effective date in the
     * future the new purchase price is not written but planned (the other fields change at once); the sale price of an
     * article on a factor follows when the purchase price takes effect. Returns the number of articles changed or planned.
     *
     * @param  list<array{article: Article, before: array{cost: int|null, sale: int|null, factor: string|null}, after: array{cost: int|null, sale: int|null, factor: string|null}, patch: array<string, mixed>, skip: string|null}>  $plans
     * @param  string|null  $costEffectiveOn  Y-m-d; a date of today or earlier (or null) means at once
     */
    public function commit(array $plans, ?string $actorId, ?string $costEffectiveOn = null): int
    {
        $changed = [];
        foreach ($plans as $plan) {
            if ($plan['skip'] === null && $plan['patch'] !== []) {
                $changed[] = $plan;
            }
        }
        $later = self::isLater($costEffectiveOn);
        DB::transaction(function () use ($changed, $actorId, $later, $costEffectiveOn): void {
            foreach ($changed as $plan) {
                $patch = $plan['patch'];
                if ($later && $costEffectiveOn !== null && isset($patch['cost_price_cents']) && is_int($patch['cost_price_cents'])) {
                    $this->costChanges->schedule($plan['article']->id, $patch['cost_price_cents'], $costEffectiveOn, $actorId);
                    unset($patch['cost_price_cents']);
                }
                if (isset($patch['cost_price_cents'])) {
                    // An immediate price replaces an earlier plan of this article.
                    $this->costChanges->cancel([$plan['article']->id]);
                }
                if ($patch !== []) {
                    if (isset($patch['cost_price_cents']) && is_int($patch['cost_price_cents'])) {
                        ArticleCostHistory::note($plan['article']->id, $plan['article']->cost_price_cents, $patch['cost_price_cents'], 'bulk', $actorId);
                    }
                    Article::query()->whereKey($plan['article']->id)->update($patch);
                }
            }
            // A factor chosen in bulk is a direct choice: its price follows now. A changed purchase price only gives a
            // proposal ("Prijzen na te kijken", TAK-0165).
            $factorChosen = array_values(array_filter($changed, static fn (array $plan): bool => array_key_exists('price_factor', $plan['patch'])));
            $this->factors->reprice($actorId, 'bulk', array_map(static fn (array $plan): string => $plan['article']->id, $factorChosen), direct: true);
        });

        return count($changed);
    }

    /**
     * Applies the change to the prices as they are now, unless they differ from the ones in the preview. A repeat of a
     * request whose answer got lost would otherwise raise the prices a second time (Melding: TAK-0391).
     *
     * @param  list<string>  $ids
     * @param  array{cost?: array{mode: string, unit: string, value: string}, sale?: array{mode: string, unit: string, value: string}, factor?: array{mode: string, unit: string, value: string}}  $changes
     * @param  string|null  $basis  the `basis` of the preview; null skips the comparison
     * @return array{done: int, skipped: int}|null null when the prices changed since the preview
     */
    public function apply(array $ids, array $changes, ?string $actorId, ?string $costEffectiveOn, ?string $basis): ?array
    {
        return DB::transaction(function () use ($ids, $changes, $actorId, $costEffectiveOn, $basis): ?array {
            Article::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
            $plans = $this->plan($ids, $changes, $costEffectiveOn);
            if ($basis !== null && $basis !== self::basis($plans)) {
                return null;
            }

            return ['done' => $this->commit($plans, $actorId, $costEffectiveOn), 'skipped' => count(array_filter($plans, static fn (array $plan): bool => $plan['skip'] !== null))];
        });
    }

    /**
     * A short mark of the prices a plan starts from.
     *
     * @param  list<array{article: Article, before: array{cost: int|null, sale: int|null, factor: string|null}, after: array{cost: int|null, sale: int|null, factor: string|null}, patch: array<string, mixed>, skip: string|null}>  $plans
     */
    public static function basis(array $plans): string
    {
        return hash('sha256', json_encode(array_map(static fn (array $plan): array => [$plan['article']->id, $plan['before']], $plans), JSON_THROW_ON_ERROR));
    }

    /** Whether the effective date lies after today (Europe/Amsterdam). */
    public static function isLater(?string $effectiveOn): bool
    {
        return $effectiveOn !== null && $effectiveOn > ArticleCostChanges::today();
    }

    /**
     * Articles on a factor whose factor differs from the most common factor of the selection.
     *
     * @param  list<array{article: Article, before: array{cost: int|null, sale: int|null, factor: string|null}, after: array{cost: int|null, sale: int|null, factor: string|null}, patch: array<string, mixed>, skip: string|null}>  $plans
     * @return array{common: string|null, items: list<array{code: string, name: string, factor: string}>}
     */
    public static function deviating(array $plans): array
    {
        $counts = [];
        foreach ($plans as $plan) {
            if ($plan['skip'] === null && $plan['before']['factor'] !== null) {
                $counts[$plan['before']['factor']] = ($counts[$plan['before']['factor']] ?? 0) + 1;
            }
        }
        if ($counts === []) {
            return ['common' => null, 'items' => []];
        }
        arsort($counts);
        $common = (string) array_key_first($counts);
        $items = [];
        foreach ($plans as $plan) {
            $factor = $plan['before']['factor'];
            if ($plan['skip'] === null && $factor !== null && $factor !== $common) {
                $items[] = ['code' => $plan['article']->code, 'name' => $plan['article']->name, 'factor' => $factor];
            }
        }

        return ['common' => $common, 'items' => $items];
    }

    private function skipReason(Article $article): ?string
    {
        return match (true) {
            $article->is_group => ArticleText::get('bulkprice_group'),
            $article->archived_at !== null => ArticleText::get('bulkprice_archived'),
            default => null,
        };
    }

    /**
     * @param  array{article: Article, before: array{cost: int|null, sale: int|null, factor: string|null}, after: array{cost: int|null, sale: int|null, factor: string|null}, patch: array<string, mixed>, skip: string|null}  $plan
     * @param  array<string, array{mode: string, unit: string, value: string}>  $changes
     * @return array{article: Article, before: array{cost: int|null, sale: int|null, factor: string|null}, after: array{cost: int|null, sale: int|null, factor: string|null}, patch: array<string, mixed>, skip: string|null}
     */
    private function change(array $plan, array $changes, ?string $resolvedFactor, bool $costLater): array
    {
        $article = $plan['article'];
        $cost = $plan['before']['cost'];
        if (isset($changes['cost'])) {
            $next = $this->cents($cost, $changes['cost']);
            if ($next === null) {
                return [...$plan, 'patch' => [], 'after' => $plan['before'], 'skip' => $cost === null ? ArticleText::get('bulkprice_no_cost') : ArticleText::get('bulkprice_zero')];
            }
            $cost = $next;
            $plan['patch']['cost_price_cents'] = $next;
            $plan['after']['cost'] = $next;
        }
        if (isset($changes['sale'])) {
            $next = $this->cents($plan['before']['sale'], $changes['sale']);
            if ($next === null) {
                return [...$plan, 'patch' => [], 'after' => $plan['before'], 'skip' => $plan['before']['sale'] === null ? ArticleText::get('bulkprice_no_sale') : ArticleText::get('bulkprice_zero')];
            }
            $plan['patch']['sale_price_cents'] = $next;
            $plan['patch']['price_mode'] = Article::PRICE_FIXED;
            $plan['after']['sale'] = $next;
            $plan['after']['factor'] = null;

            return $plan;
        }
        if (isset($changes['factor'])) {
            $base = $plan['before']['factor'] ?? $resolvedFactor;
            $next = $this->factor($base, $changes['factor']);
            if ($next === null) {
                return [...$plan, 'patch' => [], 'after' => $plan['before'], 'skip' => $base === null ? ArticleText::get('bulkprice_no_factor') : ArticleText::get('bulkprice_factor_range')];
            }
            $plan['patch']['price_factor'] = $next;
            $plan['patch']['price_mode'] = Article::PRICE_FACTOR;
            $plan['after']['factor'] = $next;
            $resolvedFactor = $next;
        }
        // A factor chosen in bulk sets the sale price at once (Kostprijs × factor). A changed purchase price alone
        // leaves the sale price as it is: that becomes a price proposal (Melding: TAK-0165).
        if (array_key_exists('price_factor', $plan['patch']) && $resolvedFactor !== null) {
            $settings = PriceSettings::current();
            $price = PriceRounding::priceFrom(Article::landedCost($costLater ? $plan['before']['cost'] : $cost, $article->transport_cost_cents), $plan['after']['factor'] ?? $resolvedFactor, $settings->rounding_mode, $settings->rounding_direction);
            if ($price !== null) {
                $plan['after']['sale'] = $price;
            }
        }

        return $plan;
    }

    /**
     * The new amount in cents, or null when there is nothing to calculate on or the result is not above zero.
     *
     * @param  array{mode: string, unit: string, value: string}  $spec
     */
    private function cents(?int $current, array $spec): ?int
    {
        $value = (float) $spec['value'];
        if ($spec['mode'] === 'set') {
            $next = (int) round($value, 0, PHP_ROUND_HALF_UP);
        } elseif ($current === null) {
            return null;
        } else {
            $delta = $spec['unit'] === 'pct' ? $current * $value / 100 : $value;
            $next = (int) round($spec['mode'] === 'raise' ? $current + $delta : $current - $delta, 0, PHP_ROUND_HALF_UP);
        }

        return $next > 0 ? $next : null;
    }

    /**
     * The new factor with four decimals, or null without a factor to calculate on or outside the allowed range.
     *
     * @param  array{mode: string, unit: string, value: string}  $spec
     */
    private function factor(?string $current, array $spec): ?string
    {
        $value = (float) $spec['value'];
        if ($spec['mode'] === 'set') {
            $next = $value;
        } elseif ($current === null) {
            return null;
        } else {
            $delta = $spec['unit'] === 'pct' ? (float) $current * $value / 100 : $value;
            $next = $spec['mode'] === 'raise' ? (float) $current + $delta : (float) $current - $delta;
        }
        $next = round($next, 4);

        return $next >= PriceRounding::MIN_FACTOR && $next <= PriceRounding::MAX_FACTOR ? number_format($next, 4, '.', '') : null;
    }
}
