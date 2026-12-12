<?php

namespace App\Domains\Stock\Freight;

use App\Domains\Stock\Quantity;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Which freight rule applies to an article (ADR 0120, as in the old application): the article itself, then its article
 * group, then the second category, then the main category, then the default percentage of the setting. A rule "per
 * freight unit" without a quantity or a known unit falls back to the default percentage with a warning.
 *
 * @phpstan-import-type FreightConfig from FreightSetup
 *
 * @phpstan-type OwnRule array{mode: string, pct_bp: int|null, per_quantity: int|null, unit: string}
 * @phpstan-type ResolvedRule array{mode: string, pct_bp: int, per_quantity: int|null, unit: string, ldm: string|null, source: string, warning: string|null}
 */
final class FreightRules
{
    public const string PERCENTAGE = 'percentage';

    public const string PER_UNIT = 'per_eenheid';

    public const string ARTICLE = 'article';

    public const string CATEGORY = 'category';

    public function __construct(private readonly Tenancy $tenancy, private readonly FreightSetup $setup) {}

    /**
     * The rules that apply to the given articles (three queries, whatever the number of articles).
     *
     * @param  list<string>  $articleIds
     * @return array<string, ResolvedRule>
     */
    public function resolveFor(array $articleIds): array
    {
        $config = $this->setup->config();
        $resolved = [];
        foreach ($this->levels($articleIds) as $articleId => $levels) {
            $resolved[$articleId] = self::resolve($levels, $config);
        }

        return $resolved;
    }

    /**
     * Picks the first level with a rule.
     *
     * @param  list<array{source: string, rule: OwnRule|null}>  $levels  nearest first
     * @param  FreightConfig  $config
     * @return ResolvedRule
     */
    public static function resolve(array $levels, array $config): array
    {
        foreach ($levels as $level) {
            $rule = $level['rule'];
            if ($rule === null || $rule['mode'] === '') {
                continue;
            }
            if ($rule['mode'] === self::PER_UNIT) {
                $unit = null;
                foreach ($config['units'] as $candidate) {
                    if ($candidate['key'] === $rule['unit']) {
                        $unit = $candidate;
                    }
                }
                if ($rule['per_quantity'] !== null && $rule['per_quantity'] > 0 && $unit !== null) {
                    return ['mode' => self::PER_UNIT, 'pct_bp' => $config['default_pct_bp'], 'per_quantity' => $rule['per_quantity'], 'unit' => $unit['key'], 'ldm' => $unit['ldm'], 'source' => $level['source'], 'warning' => null];
                }

                return ['mode' => self::PERCENTAGE, 'pct_bp' => $config['default_pct_bp'], 'per_quantity' => null, 'unit' => '', 'ldm' => null, 'source' => $level['source'],
                    'warning' => 'Per eenheid is ingesteld zonder aantal of vrachteenheid: het standaardpercentage is gebruikt.'];
            }

            return ['mode' => self::PERCENTAGE, 'pct_bp' => $rule['pct_bp'] ?? $config['default_pct_bp'], 'per_quantity' => null, 'unit' => '', 'ldm' => null, 'source' => $level['source'], 'warning' => null];
        }

        return ['mode' => self::PERCENTAGE, 'pct_bp' => $config['default_pct_bp'], 'per_quantity' => null, 'unit' => '', 'ldm' => null, 'source' => 'standaard', 'warning' => null];
    }

    /**
     * The own rule, the rule that applies and the setting of one article or category; null when it does not exist here.
     *
     * @return array{rule: array{mode: string, pct: string|null, per_quantity: string|null, unit: string}, resolved: array<string, mixed>, settings: array<string, mixed>}|null
     */
    public function view(string $kind, string $id): ?array
    {
        if ($kind === self::ARTICLE) {
            $levels = $this->levels([$id])[$id] ?? null;
        } else {
            $levels = $this->categoryLevels($id);
        }
        if ($levels === null) {
            return null;
        }
        $own = $levels[0]['rule'];
        $resolved = self::resolve($levels, $this->setup->config());

        return [
            'rule' => [
                'mode' => $own['mode'] ?? '',
                'pct' => isset($own['pct_bp']) ? Percent::format($own['pct_bp']) : null,
                'per_quantity' => isset($own['per_quantity']) ? Quantity::format($own['per_quantity']) : null,
                'unit' => $own['unit'] ?? '',
            ],
            'resolved' => self::resolvedView($resolved),
            'settings' => $this->setup->view(),
        ];
    }

    /**
     * A resolved rule as the API shows it.
     *
     * @param  ResolvedRule  $resolved
     * @return array{mode: string, pct: string|null, per_quantity: string|null, unit: string, source: string, warning: string|null}
     */
    public static function resolvedView(array $resolved): array
    {
        return [
            'mode' => $resolved['mode'],
            'pct' => $resolved['mode'] === self::PERCENTAGE ? Percent::format($resolved['pct_bp']) : null,
            'per_quantity' => $resolved['per_quantity'] === null ? null : Quantity::format($resolved['per_quantity']),
            'unit' => $resolved['unit'],
            'source' => $resolved['source'],
            'warning' => $resolved['warning'],
        ];
    }

    /**
     * Stores the rule of an article or category; mode '' removes it (the level above decides again).
     */
    public function set(string $kind, string $id, string $mode, ?int $pctBp, ?int $perQuantity, string $unit): void
    {
        $column = $kind === self::ARTICLE ? 'article_id' : 'category_id';
        if ($mode === '') {
            FreightRule::query()->where($column, $id)->delete();

            return;
        }
        FreightRule::query()->updateOrCreate([$column => $id], [
            'mode' => $mode,
            'pct_bp' => $mode === self::PERCENTAGE ? $pctBp : null,
            'per_quantity' => $mode === self::PER_UNIT && $perQuantity !== null ? Quantity::forDatabase($perQuantity) : null,
            'unit' => $mode === self::PER_UNIT ? $unit : '',
        ]);
    }

    /**
     * Per article the levels nearest first: article, article group, the category of the article (or of its group) and
     * the categories above it.
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<array{source: string, rule: OwnRule|null}>>
     */
    public function levels(array $articleIds): array
    {
        $articleIds = array_values(array_unique($articleIds));
        if ($articleIds === []) {
            return [];
        }
        $tenantId = $this->tenancy->id();
        $articles = DB::table('articles as a')
            ->leftJoin('articles as g', fn (JoinClause $join) => $join->on('g.id', '=', 'a.group_id')->on('g.tenant_id', '=', 'a.tenant_id'))
            ->where('a.tenant_id', $tenantId)->whereIn('a.id', $articleIds)
            ->get(['a.id', 'a.group_id', 'a.category_id', 'g.category_id as group_category_id']);
        $parents = $this->categoryParents();
        $rules = $this->rules(
            array_values(array_filter([...$articleIds, ...$articles->pluck('group_id')->all()], 'is_string')),
            array_keys($parents),
        );

        $levels = [];
        foreach ($articles as $article) {
            /** @var object{id: string, group_id: string|null, category_id: string|null, group_category_id: string|null} $article */
            $list = [['source' => 'artikel', 'rule' => $rules['article'][$article->id] ?? null]];
            if ($article->group_id !== null) {
                $list[] = ['source' => 'artikelgroep', 'rule' => $rules['article'][$article->group_id] ?? null];
            }
            $categoryId = $article->category_id ?? $article->group_category_id;
            foreach (self::categoryChain($categoryId, $parents) as $level) {
                $list[] = ['source' => $level['source'], 'rule' => $rules['category'][$level['id']] ?? null];
            }
            $levels[$article->id] = $list;
        }

        return $levels;
    }

    /**
     * The levels of a category itself and the categories above it; null when it does not exist here.
     *
     * @return list<array{source: string, rule: OwnRule|null}>|null
     */
    private function categoryLevels(string $categoryId): ?array
    {
        $parents = $this->categoryParents();
        if (! array_key_exists($categoryId, $parents)) {
            return null;
        }
        $rules = $this->rules([], array_keys($parents));
        $levels = [];
        foreach (self::categoryChain($categoryId, $parents) as $level) {
            $levels[] = ['source' => $level['source'], 'rule' => $rules['category'][$level['id']] ?? null];
        }

        return $levels;
    }

    /**
     * A category with the categories above it. As in the old application: with three levels the middle one counts as
     * "categorie" and the top one as "hoofdcategorie"; with two levels the top one is "hoofdcategorie".
     *
     * @param  array<string, string|null>  $parents
     * @return list<array{id: string, source: string}>
     */
    private static function categoryChain(?string $categoryId, array $parents): array
    {
        $chain = [];
        $current = $categoryId;
        while ($current !== null && array_key_exists($current, $parents) && count($chain) < 3) {
            $chain[] = $current;
            $current = $parents[$current];
        }
        $levels = [];
        foreach ($chain as $index => $id) {
            $levels[] = ['id' => $id, 'source' => $index > 0 && $index === count($chain) - 1 ? 'hoofdcategorie' : 'categorie'];
        }

        return $levels;
    }

    /**
     * Every category of the organisation with its parent (a short list: at most a few hundred).
     *
     * @return array<string, string|null>
     */
    private function categoryParents(): array
    {
        $parents = [];
        foreach (DB::table('item_categories')->where('tenant_id', $this->tenancy->id())->get(['id', 'parent_id']) as $row) {
            /** @var object{id: string, parent_id: string|null} $row */
            $parents[$row->id] = $row->parent_id;
        }

        return $parents;
    }

    /**
     * The stored rules of the given articles and categories.
     *
     * @param  list<string>  $articleIds
     * @param  list<string>  $categoryIds
     * @return array{article: array<string, OwnRule>, category: array<string, OwnRule>}
     */
    private function rules(array $articleIds, array $categoryIds): array
    {
        $found = ['article' => [], 'category' => []];
        if ($articleIds === [] && $categoryIds === []) {
            return $found;
        }
        $query = FreightRule::query()->select(['article_id', 'category_id', 'mode', 'pct_bp', 'per_quantity', 'unit'])
            ->where(function (EloquentBuilder $match) use ($articleIds, $categoryIds): void {
                $match->whereIn('article_id', $articleIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $articleIds)
                    ->orWhereIn('category_id', $categoryIds === [] ? ['00000000-0000-0000-0000-000000000000'] : $categoryIds);
            });
        foreach ($query->get() as $rule) {
            $own = [
                'mode' => $rule->mode,
                'pct_bp' => $rule->pct_bp,
                'per_quantity' => $rule->per_quantity === null ? null : Quantity::parse($rule->per_quantity),
                'unit' => $rule->unit,
            ];
            if ($rule->article_id !== null) {
                $found['article'][$rule->article_id] = $own;
            } elseif ($rule->category_id !== null) {
                $found['category'][$rule->category_id] = $own;
            }
        }

        return $found;
    }
}
