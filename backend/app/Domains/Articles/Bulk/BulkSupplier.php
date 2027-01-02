<?php

namespace App\Domains\Articles\Bulk;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\PriceFactors;
use App\Domains\Articles\PriceProposals;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Support\Facades\DB;

/**
 * Links one supplier to many articles at once (Melding: TAK-0673), first as a preview and then for real. An article group
 * has no suppliers of its own: a chosen group stands for its active sub-articles.
 * Add: the supplier comes next to the ones that are there; only an article without a supplier gets it as preferred.
 * Replace: it becomes the preferred supplier and the link of the previous preferred one goes; backup suppliers stay.
 * The sale price never changes here: another factor gives a proposal (TAK-0165), which the preview shows.
 *
 * @phpstan-type SupplierPlan array{article: Article, before: list<ArticleSupplier>, after: list<array{supplier_id: string, preferred: bool}>, change: bool}
 */
final class BulkSupplier
{
    public const string ADD = 'add';

    public const string REPLACE = 'replace';

    /** At most this many chosen rows in one go. */
    public const int MAX = 500;

    /** At most this many rows in the preview; the counts cover all articles. */
    public const int PREVIEW_ROWS = 200;

    public function __construct(private readonly PriceFactors $factors, private readonly SupplierDirectory $suppliers) {}

    /**
     * @param  list<string>  $ids
     * @return array{changing: int, unchanged: int, rows: list<array{id: string, code: string, name: string, before: list<array{name: string, preferred: bool}>, after: list<array{name: string, preferred: bool}>, sale: array{before: int|null, after: int|null}|null}>}
     */
    public function preview(array $ids, string $supplierId, string $mode): array
    {
        $plans = $this->plan($ids, $supplierId, $mode);
        $changing = array_values(array_filter($plans, static fn (array $plan): bool => $plan['change']));
        $shown = array_slice($changing, 0, self::PREVIEW_ROWS);
        $names = array_column($this->suppliers->choices(), 'name', 'id');
        $now = $this->factors->forArticles(array_column($shown, 'article'));
        $preferred = [];
        foreach ($shown as $plan) {
            $preferred[$plan['article']->id] = array_column(array_filter($plan['after'], static fn (array $link): bool => $link['preferred']), 'supplier_id')[0] ?? null;
        }
        $then = $this->factors->forArticles(array_column($shown, 'article'), $preferred);

        $rows = [];
        foreach ($shown as $plan) {
            $article = $plan['article'];
            $price = $then[$article->id]['price_cents'] ?? null;
            $rows[] = [
                'id' => $article->id, 'code' => $article->code, 'name' => $article->name,
                'before' => array_map(static fn (ArticleSupplier $link): array => ['name' => $names[$link->supplier_id] ?? '', 'preferred' => $link->preferred], $plan['before']),
                'after' => array_map(static fn (array $link): array => ['name' => $names[$link['supplier_id']] ?? '', 'preferred' => $link['preferred']], $plan['after']),
                'sale' => $article->archived_at === null && $price !== ($now[$article->id]['price_cents'] ?? null) && ($proposal = PriceProposals::of($article, $price)) !== null
                    ? ['before' => $proposal['current_cents'], 'after' => $proposal['proposed_cents']] : null,
            ];
        }

        return ['changing' => count($changing), 'unchanged' => count($plans) - count($changing), 'rows' => $rows];
    }

    /**
     * Doing it again changes nothing.
     *
     * @param  list<string>  $ids
     * @return int the number of changed articles
     */
    public function apply(array $ids, string $supplierId, string $mode): int
    {
        return DB::transaction(function () use ($ids, $supplierId, $mode): int {
            // Two people at the same articles wait for each other.
            $targets = $this->targets($ids);
            Article::query()->whereIn('id', $targets)->orderBy('id')->lockForUpdate()->pluck('id');
            $changed = array_filter($this->plan($ids, $supplierId, $mode), static fn (array $plan): bool => $plan['change']);

            $gone = [];
            foreach ($changed as $plan) {
                $stays = array_column($plan['after'], 'supplier_id');
                foreach ($plan['before'] as $link) {
                    if (! in_array($link->supplier_id, $stays, true)) {
                        $gone[] = $link->id;
                    }
                }
            }
            ArticleSupplier::query()->whereIn('id', $gone)->delete();
            foreach ($changed as $plan) {
                $link = array_values(array_filter($plan['before'], static fn (ArticleSupplier $link): bool => $link->supplier_id === $supplierId))[0] ?? new ArticleSupplier;
                $wanted = array_values(array_filter($plan['after'], static fn (array $after): bool => $after['supplier_id'] === $supplierId))[0];
                $link->forceFill(['article_id' => $plan['article']->id, ...$wanted])->save();
            }

            return count($changed);
        });
    }

    /**
     * @param  list<string>  $ids
     * @return list<SupplierPlan>
     */
    private function plan(array $ids, string $supplierId, string $mode): array
    {
        $targets = $this->targets($ids);
        $links = [];
        foreach (ArticleSupplier::query()->whereIn('article_id', $targets)->orderByDesc('preferred')->orderBy('created_at')->orderBy('id')->get() as $link) {
            $links[$link->article_id][] = $link;
        }
        $plans = [];
        foreach (Article::query()->select(['id', 'code', 'name', 'category_id', 'cost_price_cents', 'transport_cost_cents', 'sale_price_cents', 'price_mode', 'price_factor', 'price_proposal_dismissed_cents', 'is_group', 'archived_at'])->whereIn('id', $targets)->orderBy('code')->orderBy('id')->get() as $article) {
            $before = $links[$article->id] ?? [];
            $now = array_map(static fn (ArticleSupplier $link): array => ['supplier_id' => $link->supplier_id, 'preferred' => $link->preferred], $before);
            $linked = in_array($supplierId, array_column($now, 'supplier_id'), true);
            if ($mode === self::REPLACE) {
                $backups = array_values(array_filter($now, static fn (array $link): bool => ! $link['preferred'] && $link['supplier_id'] !== $supplierId));
                $after = [['supplier_id' => $supplierId, 'preferred' => true], ...$backups];
            } else {
                $after = $linked ? $now : [...$now, ['supplier_id' => $supplierId, 'preferred' => $now === []]];
            }
            $plans[] = ['article' => $article, 'before' => $before, 'after' => $after, 'change' => $after !== $now];
        }

        return $plans;
    }

    /**
     * The chosen articles themselves and the active sub-articles of the chosen groups.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function targets(array $ids): array
    {
        $own = Article::query()->whereIn('id', $ids)->where('is_group', false)->pluck('id')->all();
        $subs = Article::query()->whereIn('group_id', $ids)->whereNull('archived_at')->pluck('id')->all();

        return array_values(array_unique(array_filter([...$own, ...$subs], is_string(...))));
    }
}
