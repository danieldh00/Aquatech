<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Category;
use App\Domains\Articles\Kind;
use App\Domains\Articles\PriceSettings;
use App\Domains\Articles\Unit;
use App\Domains\Suppliers\SupplierDirectory;
use App\Domains\Webshop\ShippingClasses\ShippingClass;
use Illuminate\Http\JsonResponse;

/**
 * Everything the article screens choose from, in one answer: categories (with the number of articles in and below
 * them), brands, kinds, units, suppliers, VAT rates, the price settings and the KPI's of the article list. A fixed
 * number of queries.
 */
final class CatalogueController
{
    public function __invoke(SupplierDirectory $suppliers): JsonResponse
    {
        $direct = [];
        foreach (Article::query()->selectRaw('category_id, count(*) as total')->whereNotNull('category_id')->whereNull('group_id')->groupBy('category_id')->toBase()->get() as $row) {
            $id = $row->category_id ?? null;
            $total = $row->total ?? 0;
            if (is_string($id) && is_numeric($total)) {
                $direct[$id] = (int) $total;
            }
        }
        $kindsInUse = Article::query()->whereNotNull('sub_group_id')->distinct()->pluck('sub_group_id')->filter(fn (mixed $id): bool => is_string($id))->flip();
        $brandsInUse = Kind::query()->whereNotNull('main_group_id')->distinct()->pluck('main_group_id')->filter(fn (mixed $id): bool => is_string($id))->flip();

        $categories = Category::query()->select(['id', 'parent_id', 'level', 'name', 'sort', 'price_factor', 'install_minutes_hundredths', 'archived_at'])->orderBy('level')->orderBy('sort')->orderBy('name')->get();
        $totals = $direct;
        // Totals include the levels below: walk from the deepest level up.
        foreach ($categories->sortByDesc('level') as $category) {
            if ($category->parent_id !== null) {
                $totals[$category->parent_id] = ($totals[$category->parent_id] ?? 0) + ($totals[$category->id] ?? 0);
            }
        }
        $settings = PriceSettings::current();
        $kpis = Article::query()->toBase()->selectRaw(
            'count(*) filter (where archived_at is null and not is_group) as articles, '
            .'count(*) filter (where archived_at is null and is_group) as article_groups, '
            .'count(*) filter (where archived_at is null and group_id is null and category_id is null) as without_category, '
            .'count(*) filter (where archived_at is null and price_mode = \'factor\' and not is_group) as following_factor, '
            .'count(*) filter (where archived_at is not null) as archived, '
            .'count(*) filter (where archived_at is null and jsonb_array_length(specifications_draft) > 0) as spec_draft_articles, '
            .'coalesce(sum(jsonb_array_length(specifications_draft)) filter (where archived_at is null), 0) as spec_draft_specs'
        )->first();
        $kpi = static fn (string $name): int => is_object($kpis) && is_numeric($kpis->{$name} ?? null) ? (int) $kpis->{$name} : 0;

        return new JsonResponse([
            'categories' => $categories->map(fn (Category $category): array => [
                'id' => $category->id,
                'parent_id' => $category->parent_id,
                'level' => $category->level,
                'name' => $category->name,
                'sort' => $category->sort,
                'price_factor' => $category->price_factor,
                'install_minutes_hundredths' => $category->install_minutes_hundredths,
                'archived' => $category->archived_at !== null,
                'article_count' => $totals[$category->id] ?? 0,
            ])->values()->all(),
            'brands' => Brand::query()->select(['id', 'code', 'name', 'sort', 'archived_at'])->orderBy('sort')->orderBy('code')->get()
                ->map(fn (Brand $brand): array => [
                    'id' => $brand->id, 'code' => $brand->code, 'name' => $brand->name, 'sort' => $brand->sort,
                    'archived' => $brand->archived_at !== null, 'in_use' => $brandsInUse->has($brand->id),
                ])->values()->all(),
            'kinds' => Kind::query()->select(['id', 'main_group_id', 'code', 'name', 'sort', 'archived_at'])->orderBy('sort')->orderBy('code')->get()
                ->map(fn (Kind $kind): array => [
                    'id' => $kind->id, 'brand_id' => $kind->main_group_id, 'code' => $kind->code, 'name' => $kind->name, 'sort' => $kind->sort,
                    'archived' => $kind->archived_at !== null, 'in_use' => $kindsInUse->has($kind->id),
                ])->values()->all(),
            'units' => Unit::query()->select(['id', 'name'])->orderBy('name')->get()->map(fn (Unit $unit): array => ['id' => $unit->id, 'name' => $unit->name])->values()->all(),
            'suppliers' => array_map(static fn (array $supplier): array => ['id' => $supplier['id'], 'name' => $supplier['name'], 'archived' => $supplier['archived']], $suppliers->choices()),
            'vat_rates' => Article::VAT_RATES,
            // For the bulk edit of the shipping class (Melding: TAK-0080).
            'shipping_classes' => ShippingClass::query()->select(['id', 'name'])->orderBy('sort')->orderBy('name')->get()
                ->map(static fn (ShippingClass $class): array => ['id' => $class->id, 'name' => $class->name])->values()->all(),
            'kpis' => [
                'articles' => $kpi('articles'),
                'article_groups' => $kpi('article_groups'),
                'without_category' => $kpi('without_category'),
                'following_factor' => $kpi('following_factor'),
                'archived' => $kpi('archived'),
                'spec_draft_articles' => $kpi('spec_draft_articles'),
                'spec_draft_specs' => $kpi('spec_draft_specs'),
            ],
            'price_settings' => [
                'default_factor' => $settings->default_factor,
                'rounding_mode' => $settings->rounding_mode,
                'rounding_direction' => $settings->rounding_direction,
            ],
        ]);
    }
}
