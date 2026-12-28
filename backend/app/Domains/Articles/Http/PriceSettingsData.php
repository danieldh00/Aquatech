<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Articles\PriceRounding;
use App\Domains\Articles\PriceSettings;
use App\Domains\Suppliers\SupplierDirectory;

/**
 * The price settings as the screen shows them: default, rounding, the factors per category and per supplier, and
 * how many articles follow the factor.
 */
final class PriceSettingsData
{
    /**
     * @return array<string, mixed>
     */
    public static function make(SupplierDirectory $suppliers, ?int $repriced = null): array
    {
        $settings = PriceSettings::current();
        $modes = [];
        foreach (PriceRounding::MODES as $value => $rule) {
            $modes[] = ['value' => $value, 'label' => $rule['label']];
        }
        $directions = [];
        foreach (PriceRounding::DIRECTIONS as $value => $label) {
            $directions[] = ['value' => $value, 'label' => $label];
        }

        $data = [
            'default_factor' => $settings->default_factor,
            'rounding_mode' => $settings->rounding_mode,
            'rounding_direction' => $settings->rounding_direction,
            'rounding_modes' => $modes,
            'rounding_directions' => $directions,
            'categories' => Category::query()->select(['id', 'parent_id', 'level', 'name', 'price_factor'])->whereNotNull('price_factor')->orderBy('name')->get()
                ->map(fn (Category $category): array => ['id' => $category->id, 'factor' => $category->price_factor])->values()->all(),
            'suppliers' => array_values(array_map(
                static fn (array $supplier): array => ['id' => $supplier['id'], 'factor' => $supplier['price_factor']],
                array_filter($suppliers->choices(), static fn (array $supplier): bool => $supplier['price_factor'] !== null),
            )),
        ];

        return [
            ...$data,
            // A mark of everything the screen saves: another value means that somebody changed it (Melding: TAK-0525).
            'version' => hash('sha256', (string) json_encode([$data['default_factor'], $data['rounding_mode'], $data['rounding_direction'], $data['categories'], $data['suppliers']])),
            'factor_articles' => Article::query()->where('price_mode', Article::PRICE_FACTOR)->where('is_group', false)->whereNull('archived_at')->count(),
            'repriced' => $repriced,
        ];
    }
}
