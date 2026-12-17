<?php

namespace App\Domains\Articles\Specifications;

use App\Domains\Articles\Article;
use App\Domains\Articles\ShippingSpecs;
use Illuminate\Support\Str;

/**
 * The specifications as the webshop gets them in its catalogue (Melding: TAK-0160, TAK-0162):
 * - per article the rows of the table "Specificaties" (structured attributes first, in the order of the category, then
 *   the free specifications that are not already there), kW and pk joined on one line, empty ones left out;
 * - per article the stored values by attribute key, for the filters;
 * - the attributes (key, name, type, unit) and per category the attributes shown as filter, in filter order.
 * A fixed number of queries.
 *
 * @phpstan-import-type SchemaRow from SpecSchema
 *
 * @phpstan-type ShopAttribute array{key: string, name: string, type: string, unit: string, choices: list<string>}
 * @phpstan-type ShopFilter array{key: string, position: int, mode: string, step: float|null}
 * @phpstan-type Feed array{rows: array<string, list<array{name: string, value: string}>>, values: array<string, array<string, list<string>>>, attributes: list<ShopAttribute>, filters: array<string, list<ShopFilter>>}
 */
final class SpecShopFeed
{
    public function __construct(private readonly SpecSchema $schema, private readonly SpecValues $values) {}

    /**
     * @param  list<array{id: string, group_id: string|null, category_id: string|null, specifications: list<array{name: string, value: string}>}>  $articles
     * @param  array<string, string|null>  $groupCategories  group id => category id of the group
     * @return Feed
     */
    public function build(array $articles, array $groupCategories): array
    {
        $groupOf = [];
        foreach ($articles as $article) {
            $groupOf[$article['id']] = $article['group_id'];
        }
        $effective = $this->values->effective($groupOf);
        $schemas = $this->schema->allCategories();
        $keys = $this->keys();
        $groupIds = array_values(array_filter(array_unique(array_values($groupOf)), 'is_string'));
        ['dimensions' => $dimensions, 'free' => $groupFree] = $this->facts(array_keys($groupOf), $groupIds);

        $rows = [];
        $values = [];
        foreach ($articles as $article) {
            $id = $article['id'];
            $categoryId = $article['category_id'] ?? ($article['group_id'] === null ? null : $groupCategories[$article['group_id']] ?? null);
            $own = $effective[$id] ?? [];
            $schema = $schemas[$categoryId ?? ''] ?? [];
            $structured = self::tableRows($schema, $own);
            // Only in categories with specifications: elsewhere the product page stays as it was.
            if ($schema !== [] && isset($dimensions[$id])) {
                $structured[] = ['name' => 'Afmetingen (l x b x h)', 'value' => $dimensions[$id]];
            }
            // Like the shop: without own free specifications those of the group.
            $free = $article['specifications'] !== [] ? $article['specifications'] : ($article['group_id'] === null ? [] : $groupFree[$article['group_id']] ?? []);
            $rows[$id] = $structured === [] ? $article['specifications'] : self::merge($structured, $free);
            foreach ($own as $attributeId => $list) {
                if (isset($keys[$attributeId]) && $list !== []) {
                    $values[$id][$keys[$attributeId]] = $list;
                }
            }
        }

        $attributes = [];
        foreach ($this->schema->attributes() as $id => $attribute) {
            if (isset($keys[$id])) {
                $attributes[] = ['key' => $keys[$id], 'name' => $attribute['name'], 'type' => $attribute['type'], 'unit' => $attribute['unit'], 'choices' => $attribute['choices']];
            }
        }
        $filters = [];
        foreach ($schemas as $categoryId => $schema) {
            $shown = array_values(array_filter($schema, static fn (array $row): bool => $row['filter'] && isset($keys[$row['id']])));
            usort($shown, static fn (array $left, array $right): int => [$left['filter_position'], $left['position']] <=> [$right['filter_position'], $right['position']]);
            if ($shown !== []) {
                $filters[$categoryId] = array_map(static fn (array $row): array => [
                    'key' => $keys[$row['id']], 'position' => $row['filter_position'],
                    'mode' => $row['type'] === SpecAttribute::NUMBER ? $row['filter_mode'] : 'list',
                    'step' => $row['type'] === SpecAttribute::NUMBER && $row['filter_mode'] === 'steps' ? $row['filter_step'] : null,
                ], $shown);
            }
        }

        return ['rows' => $rows, 'values' => $values, 'attributes' => $attributes, 'filters' => $filters];
    }

    /**
     * The table rows of the structured values: name and shown value, empty ones left out; a kW value takes the pk
     * value along ("0,55 kW / 0,75 pk") and the pk row then goes.
     *
     * @param  list<SchemaRow>  $schema
     * @param  array<string, list<string>>  $values
     * @return list<array{name: string, value: string}>
     */
    public static function tableRows(array $schema, array $values): array
    {
        $horsepower = null;
        foreach ($schema as $attribute) {
            if (mb_strtolower($attribute['unit']) === 'pk' && ($values[$attribute['id']] ?? []) !== []) {
                $horsepower = $attribute;
                break;
            }
        }
        $kilowatt = null;
        foreach ($schema as $attribute) {
            if (mb_strtolower($attribute['unit']) === 'kw' && ($values[$attribute['id']] ?? []) !== []) {
                $kilowatt = $attribute;
                break;
            }
        }
        $rows = [];
        foreach ($schema as $attribute) {
            $list = $values[$attribute['id']] ?? [];
            if ($list === [] || ($kilowatt !== null && $horsepower !== null && $attribute['id'] === $horsepower['id'])) {
                continue;
            }
            $shown = SpecValueFormat::display($attribute, $list);
            if ($kilowatt !== null && $horsepower !== null && $attribute['id'] === $kilowatt['id']) {
                $shown .= ' / '.SpecValueFormat::display($horsepower, $values[$horsepower['id']]);
            }
            $rows[] = ['name' => $attribute['name'], 'value' => $shown];
        }

        return $rows;
    }

    /**
     * The structured rows followed by the free specifications whose name is not already there.
     *
     * @param  list<array{name: string, value: string}>  $structured
     * @param  list<array{name: string, value: string}>  $free
     * @return list<array{name: string, value: string}>
     */
    private static function merge(array $structured, array $free): array
    {
        if ($structured === []) {
            return $free;
        }
        $names = array_map(static fn (array $row): string => mb_strtolower(trim($row['name'])), $structured);
        foreach ($free as $row) {
            if (! in_array(mb_strtolower(trim($row['name'])), $names, true)) {
                $structured[] = $row;
            }
        }

        return $structured;
    }

    /**
     * A stable, readable key per attribute for the webshop address: the name as slug, with the unit when two
     * attributes share a name ("vermogen-kw", "vermogen-pk").
     *
     * @return array<string, string>
     */
    public function keys(): array
    {
        $attributes = $this->schema->attributes();
        $byName = [];
        foreach ($attributes as $attribute) {
            $byName[Str::slug($attribute['name'])][] = $attribute['id'];
        }
        $keys = [];
        foreach ($attributes as $id => $attribute) {
            $base = Str::slug($attribute['name']) ?: 'kenmerk';
            $key = count($byName[Str::slug($attribute['name'])]) > 1 ? Str::slug($attribute['name'].' '.$attribute['unit']) : $base;
            $keys[$id] = in_array($key, $keys, true) ? $key.'-'.substr($id, 0, 4) : $key;
        }

        return $keys;
    }

    /**
     * The measures of the base unit (TAK-0035) as "39,1 x 18,0 x 20,1 cm" for articles that have all three, and the free
     * specifications of the groups.
     *
     * @param  list<string>  $articleIds
     * @param  list<string>  $groupIds
     * @return array{dimensions: array<string, string>, free: array<string, list<array{name: string, value: string}>>}
     */
    private function facts(array $articleIds, array $groupIds): array
    {
        $free = [];
        foreach (array_chunk($groupIds, 1000) as $chunk) {
            foreach (Article::query()->select(['id', 'specifications'])->whereIn('id', $chunk)->get() as $group) {
                $free[$group->id] = $group->specifications;
            }
        }
        $result = [];
        foreach (array_chunk($articleIds, 1000) as $chunk) {
            foreach (Article::query()->select(['id', 'shipping_specs'])->whereIn('id', $chunk)->get() as $article) {
                foreach ($article->shipping_specs ?? [] as $spec) {
                    if (($spec['packaging_code'] ?? null) !== null || ($spec['shape'] ?? '') === ShippingSpecs::ROLL) {
                        continue;
                    }
                    $measures = [$spec['length_mm'] ?? null, $spec['width_mm'] ?? null, $spec['height_mm'] ?? null];
                    if (in_array(null, $measures, true)) {
                        continue;
                    }
                    $result[$article->id] = implode(' x ', array_map(static fn (mixed $millimetres): string => number_format((is_numeric($millimetres) ? (float) $millimetres : 0.0) / 10, 1, ',', '.'), $measures)).' cm';
                }
            }
        }

        return ['dimensions' => $result, 'free' => $free];
    }
}
