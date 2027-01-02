<?php

namespace App\Domains\Articles;

use App\Domains\Audit\AuditLog;
use App\Domains\Suppliers\SupplierDirectory;

/**
 * The price factor of an article and the sale price that follows from it (ADR 0023). Order:
 * own factor of the article > preferred supplier > deepest category with a factor > default; then the rounding.
 * The base is the Kostprijs (purchase price + inbound transport, Article::landedCost, Melding: TAK-0165).
 * Only articles with price mode `factor` follow. Since TAK-0165 (Daniël 2026-12-17) a changed Kostprijs, factor or
 * setting never changes a sale price by itself: the difference shows as a proposal (`proposal`, list "Prijzen na te
 * kijken") until Overnemen or Negeren. Only a direct choice on the article (new article, changed price mode or own
 * factor) and Overnemen write the price; every change is written to the audit log with old, new and the source.
 */
final class PriceFactors
{
    public function __construct(private readonly SupplierDirectory $suppliers, private readonly AuditLog $audit) {}

    /**
     * The factor that applies, with where it came from, or null when no level has one.
     *
     * @param  array<string, array{parent_id: string|null, price_factor: string|null}>  $categories
     * @param  array<string, string>  $supplierFactors
     * @return array{factor: string, source: string}|null
     */
    public static function resolve(?string $ownFactor, ?string $preferredSupplierId, ?string $categoryId, array $categories, array $supplierFactors, ?string $defaultFactor): ?array
    {
        if ($ownFactor !== null) {
            return ['factor' => $ownFactor, 'source' => 'artikel'];
        }
        if ($preferredSupplierId !== null && isset($supplierFactors[$preferredSupplierId])) {
            return ['factor' => $supplierFactors[$preferredSupplierId], 'source' => 'leverancier'];
        }
        // Walks up from the article's category; the counter guards against a loop in broken data (3 levels).
        for ($current = $categoryId, $steps = 0; $current !== null && isset($categories[$current]) && $steps < 6; $steps++) {
            if ($categories[$current]['price_factor'] !== null) {
                return ['factor' => $categories[$current]['price_factor'], 'source' => 'categorie'];
            }
            $current = $categories[$current]['parent_id'];
        }
        if ($defaultFactor !== null) {
            return ['factor' => $defaultFactor, 'source' => 'standaard'];
        }

        return null;
    }

    /**
     * The factor, its source and the price it gives for one article (also for an article in fixed price mode, to show
     * what the factor would give).
     *
     * @return array{factor: string|null, source: string|null, price_cents: int|null}
     */
    public function forArticle(Article $article): array
    {
        $context = $this->context();
        $preferred = ArticleSupplier::query()->where('article_id', $article->id)->where('preferred', true)->value('supplier_id');
        $found = self::resolve(
            $article->price_factor,
            is_string($preferred) ? $preferred : null,
            $article->category_id,
            $context['categories'],
            $context['suppliers'],
            $context['settings']->default_factor,
        );
        if ($found === null) {
            return ['factor' => null, 'source' => null, 'price_cents' => null];
        }

        return [
            'factor' => $found['factor'],
            'source' => $found['source'],
            'price_cents' => PriceRounding::priceFrom(Article::landedCost($article->cost_price_cents, $article->transport_cost_cents), $found['factor'], $context['settings']->rounding_mode, $context['settings']->rounding_direction),
        ];
    }

    /**
     * The factor, its source and the price it gives for many articles at once (one read of the context and of the
     * preferred suppliers), keyed by article id. Same answer as `forArticle` per article.
     *
     * @param  iterable<Article>  $articles
     * @param  array<string, string|null>|null  $preferredSuppliers  the preferred supplier per article id, to see what another one would give; null = the stored ones
     * @return array<string, array{factor: string|null, source: string|null, price_cents: int|null}>
     */
    public function forArticles(iterable $articles, ?array $preferredSuppliers = null): array
    {
        $list = [];
        foreach ($articles as $article) {
            $list[] = $article;
        }
        $preferred = $preferredSuppliers ?? [];
        if ($list !== [] && $preferredSuppliers === null) {
            foreach (ArticleSupplier::query()->select(['article_id', 'supplier_id'])->where('preferred', true)->whereIn('article_id', array_map(static fn (Article $article): string => $article->id, $list))->get() as $link) {
                $preferred[$link->article_id] = $link->supplier_id;
            }
        }
        $context = $this->context();
        $answers = [];
        foreach ($list as $article) {
            $found = self::resolve($article->price_factor, $preferred[$article->id] ?? null, $article->category_id, $context['categories'], $context['suppliers'], $context['settings']->default_factor);
            $answers[$article->id] = $found === null
                ? ['factor' => null, 'source' => null, 'price_cents' => null]
                : ['factor' => $found['factor'], 'source' => $found['source'], 'price_cents' => PriceRounding::priceFrom(Article::landedCost($article->cost_price_cents, $article->transport_cost_cents), $found['factor'], $context['settings']->rounding_mode, $context['settings']->rounding_direction)];
        }

        return $answers;
    }

    /**
     * Puts the sale price of the given articles in price mode `factor` right, but only for a direct choice on the
     * article itself (a new article, a changed price mode or own factor) or for Overnemen. Every other change of the
     * Kostprijs, factor or settings (purchase, delivery, price list, bulk, import, Prijsfactor) leaves the price alone
     * and shows a proposal instead (TAK-0165); those callers can keep calling this, it then writes nothing.
     * A fixed amount of queries; only changed prices are written. Returns the number of changed articles.
     *
     * @param  list<string>|null  $articleIds  null = all articles that are not archived
     * @param  bool  $direct  true = the user chose this price on the article itself (or took over the proposal)
     */
    public function reprice(?string $actorId, string $source, ?array $articleIds = null, bool $direct = false): int
    {
        if (! $direct) {
            return 0;
        }
        $query = Article::query()
            ->select(['id', 'code', 'category_id', 'cost_price_cents', 'transport_cost_cents', 'sale_price_cents', 'price_factor'])
            ->where('price_mode', Article::PRICE_FACTOR)
            ->where('is_group', false);
        if ($articleIds === null) {
            $query->whereNull('archived_at');
        } else {
            if ($articleIds === []) {
                return 0;
            }
            // Also an archived one: a new article is an archived draft until its first Opslaan (Melding: TAK-0525).
            $query->whereIn('id', $articleIds);
        }
        $articles = $query->get();
        if ($articles->isEmpty()) {
            return 0;
        }

        $context = $this->context();
        $preferred = [];
        foreach (ArticleSupplier::query()->select(['article_id', 'supplier_id'])->where('preferred', true)->whereIn('article_id', $articles->modelKeys())->get() as $link) {
            $preferred[$link->article_id] = $link->supplier_id;
        }

        $changed = 0;
        foreach ($articles as $article) {
            $found = self::resolve($article->price_factor, $preferred[$article->id] ?? null, $article->category_id, $context['categories'], $context['suppliers'], $context['settings']->default_factor);
            if ($found === null) {
                continue;
            }
            $price = PriceRounding::priceFrom(Article::landedCost($article->cost_price_cents, $article->transport_cost_cents), $found['factor'], $context['settings']->rounding_mode, $context['settings']->rounding_direction);
            if ($price === null || $price === $article->sale_price_cents) {
                continue;
            }
            $old = $article->sale_price_cents;
            Article::query()->whereKey($article->id)->update(['sale_price_cents' => $price, 'price_proposal_dismissed_cents' => null]);
            $this->audit->record('articles.price_automatic', $actorId, [
                'article' => $article->code, 'old_cents' => $old, 'new_cents' => $price, 'source' => $source, 'factor_from' => $found['source'],
            ]);
            $changed++;
        }

        return $changed;
    }

    /**
     * Everything needed to resolve factors, read once.
     *
     * @return array{settings: PriceSettings, categories: array<string, array{parent_id: string|null, price_factor: string|null}>, suppliers: array<string, string>}
     */
    private function context(): array
    {
        $categories = [];
        foreach (Category::query()->select(['id', 'parent_id', 'price_factor'])->get() as $category) {
            $categories[$category->id] = ['parent_id' => $category->parent_id, 'price_factor' => $category->price_factor];
        }

        return ['settings' => PriceSettings::current(), 'categories' => $categories, 'suppliers' => $this->suppliers->factors()];
    }
}
