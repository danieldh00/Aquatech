<?php

namespace App\Domains\Articles\Specifications;

use App\Domains\Articles\Category;

/**
 * Which attributes apply to a category (Melding: TAK-0160): its own rows plus those of every parent. Going down the tree a
 * deeper row for the same attribute replaces the settings of a higher one, so a subcategory can change order, required
 * and the filter settings (TAK-0162). A default value (TAK-0629) is the one of the deepest category that has one, also when a
 * deeper row changes other settings. kW and pk belong together: a deeper default for one of them drops the default of the
 * other from a higher category, because the two would not match. Two queries for the whole tree.
 *
 * @phpstan-type AttributeRow array{id: string, name: string, type: string, unit: string, choices: list<string>, multiple: bool, customer_help: string}
 * @phpstan-type SchemaRow array{id: string, name: string, type: string, unit: string, choices: list<string>, multiple: bool, customer_help: string, position: int, required: bool, filter: bool, filter_position: int, filter_mode: string, filter_step: float|null, own: bool, source_category_id: string, own_default: list<string>, default_values: list<string>}
 */
final class SpecSchema
{
    /** @var array<string, AttributeRow>|null */
    private ?array $attributes = null;

    /** @var array<string, string|null>|null */
    private ?array $parents = null;

    /** @var array<string, list<CategorySpecAttribute>>|null */
    private ?array $links = null;

    /**
     * Every attribute of the organisation by id, sorted by name.
     *
     * @return array<string, AttributeRow>
     */
    public function attributes(): array
    {
        if ($this->attributes === null) {
            $this->attributes = [];
            foreach (SpecAttribute::query()->select(['id', 'name', 'type', 'unit', 'choices', 'multiple', 'customer_help'])->orderBy('name')->orderBy('unit')->get() as $attribute) {
                $this->attributes[$attribute->id] = self::attributeRow($attribute);
            }
        }

        return $this->attributes;
    }

    /**
     * @return AttributeRow
     */
    public static function attributeRow(SpecAttribute $attribute): array
    {
        return [
            'id' => $attribute->id, 'name' => $attribute->name, 'type' => $attribute->type, 'unit' => $attribute->unit,
            'choices' => array_map('strval', $attribute->choices), 'multiple' => $attribute->multiple, 'customer_help' => $attribute->customer_help,
        ];
    }

    /**
     * The attributes of a category with their settings, in the order of the spec table. Empty without category.
     *
     * @return list<SchemaRow>
     */
    public function forCategory(?string $categoryId): array
    {
        if ($categoryId === null) {
            return [];
        }
        $this->load();
        $chain = [];
        $current = $categoryId;
        while ($current !== null && array_key_exists($current, $this->parents ?? []) && ! in_array($current, $chain, true)) {
            array_unshift($chain, $current);
            $current = $this->parents[$current] ?? null;
        }
        $attributes = $this->attributes();
        /** @var array<string, array{row: SchemaRow, depth: int}> $byAttribute */
        $byAttribute = [];
        $defaults = [];
        foreach ($chain as $depth => $id) {
            $power = [];
            foreach ($this->links[$id] ?? [] as $link) {
                $attribute = $attributes[$link->spec_attribute_id] ?? null;
                if ($attribute === null) {
                    continue;
                }
                $default = array_map('strval', $link->default_values ?? []);
                if ($default !== []) {
                    $defaults[$link->spec_attribute_id] = $default;
                    $power[$link->spec_attribute_id] = self::otherPowerUnit($attribute['unit']);
                }
                $byAttribute[$link->spec_attribute_id] = ['depth' => $depth, 'row' => [
                    ...$attribute,
                    'position' => $link->position, 'required' => $link->required, 'filter' => $link->filter,
                    'filter_position' => $link->filter_position, 'filter_mode' => $link->filter_mode,
                    'filter_step' => $link->filter_step === null ? null : (float) $link->filter_step,
                    'own' => $id === $categoryId, 'source_category_id' => $id,
                    'own_default' => $id === $categoryId ? $default : [], 'default_values' => [],
                ]];
            }
            $stale = array_filter($defaults, static fn (string $attributeId): bool => ! isset($power[$attributeId])
                && in_array(mb_strtolower($attributes[$attributeId]['unit'] ?? ''), array_filter($power), true), ARRAY_FILTER_USE_KEY);
            $defaults = array_diff_key($defaults, $stale);
        }
        uasort($byAttribute, static fn (array $left, array $right): int => [$left['row']['position'], $left['depth'], mb_strtolower($left['row']['name'])]
            <=> [$right['row']['position'], $right['depth'], mb_strtolower($right['row']['name'])]);

        return array_values(array_map(static fn (array $entry): array => [...$entry['row'], 'default_values' => $defaults[$entry['row']['id']] ?? []], $byAttribute));
    }

    /** The unit that says the same as this one: pk for kW and kW for pk; null for any other unit. */
    public static function otherPowerUnit(string $unit): ?string
    {
        return ['kw' => 'pk', 'pk' => 'kw'][mb_strtolower($unit)] ?? null;
    }

    /**
     * The default values in a schema: attribute id => stored values, only attributes that have one.
     *
     * @param  list<SchemaRow>  $schema
     * @return array<string, list<string>>
     */
    public static function defaultsOf(array $schema): array
    {
        $defaults = [];
        foreach ($schema as $row) {
            if ($row['default_values'] !== []) {
                $defaults[$row['id']] = $row['default_values'];
            }
        }

        return $defaults;
    }

    /**
     * The categories that have at least one attribute (own or inherited), with their schema; for the webshop feed.
     *
     * @return array<string, list<SchemaRow>>
     */
    public function allCategories(): array
    {
        $this->load();
        $result = [];
        foreach (array_keys($this->parents ?? []) as $categoryId) {
            $rows = $this->forCategory($categoryId);
            if ($rows !== []) {
                $result[$categoryId] = $rows;
            }
        }

        return $result;
    }

    /**
     * The category and all categories below it.
     *
     * @return list<string>
     */
    public function withDescendants(string $categoryId): array
    {
        $this->load();
        $ids = [$categoryId];
        for ($index = 0; $index < count($ids); $index++) {
            foreach ($this->parents ?? [] as $id => $parent) {
                if ($parent === $ids[$index] && ! in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }

        return $ids;
    }

    /** Forget what was read (after a change in the same request). */
    public function forget(): void
    {
        $this->attributes = null;
        $this->parents = null;
        $this->links = null;
    }

    private function load(): void
    {
        if ($this->parents !== null) {
            return;
        }
        $this->parents = [];
        foreach (Category::query()->select(['id', 'parent_id'])->get() as $category) {
            $this->parents[$category->id] = $category->parent_id;
        }
        $this->links = [];
        foreach (CategorySpecAttribute::query()->select(['category_id', 'spec_attribute_id', 'position', 'required', 'filter', 'filter_position', 'filter_mode', 'filter_step', 'default_values'])->get() as $link) {
            $this->links[$link->category_id][] = $link;
        }
    }
}
