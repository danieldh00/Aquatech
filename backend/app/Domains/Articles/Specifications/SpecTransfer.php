<?php

namespace App\Domains\Articles\Specifications;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\ArticleText;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use DateTimeImmutable;

/**
 * Specifications in and out of Excel (Melding: TAK-0160), like the article import (TAK-0019) and the stock count import
 * (TAK-0029): download every existing article of a category (with subcategories), optionally of one brand or supplier;
 * upload the file filled in, see old and new per cell, and only then save. Columns are matched on the heading; an
 * empty cell changes nothing and an unknown code is an error: the import never makes an article.
 *
 * @phpstan-import-type SchemaRow from SpecSchema
 *
 * @phpstan-type Change array{article_id: string, code: string, attribute_id: string, attribute: string, old: string, new: string, values: list<string>}
 * @phpstan-type Problem array{line: int, code: string, attribute: string, message: string}
 * @phpstan-type Plan array{rows: int, changes: list<Change>, unchanged: int, errors: list<Problem>}
 */
final class SpecTransfer
{
    public const string CODE = 'Artikelcode';

    public const string NAME = 'Naam';

    public const string SUPPLIER_CODE = 'Fabrikantcode';

    /** Rows of the group that hold "Gelijk voor alle varianten". */
    public const string GROUP_SUFFIX = ' (gelijk voor alle varianten)';

    /** After a value that comes from the category (TAK-0629): shown for information, uploading it changes nothing. */
    public const string DEFAULT_SUFFIX = ' (standaard categorie)';

    public function __construct(
        private readonly SpecSchema $schema,
        private readonly SpecValues $values,
        private readonly XlsxWriter $writer,
        private readonly XlsxReader $reader,
    ) {}

    /**
     * The Excel file for a selection: sheet "Specificaties" (code, name, supplier code, one column per attribute) and
     * sheet "Keuzes" with the allowed values; a single-choice column gets a dropdown.
     */
    public function export(string $categoryId, ?string $brandId, ?string $supplierId, bool $onlyEmpty): string
    {
        $categoryIds = $this->schema->withDescendants($categoryId);
        $attributes = $this->attributesOf($categoryIds);
        $schemas = [];
        $defaults = [];
        foreach ($categoryIds as $id) {
            $schema = $this->schema->forCategory($id);
            $schemas[$id] = array_map(static fn (array $row): string => $row['id'], $schema);
            $defaults[$id] = SpecSchema::defaultsOf($schema);
        }

        $query = Article::query()->select(['id', 'code', 'name', 'is_group', 'group_id', 'category_id'])->whereIn('category_id', $categoryIds)->whereNull('archived_at');
        if ($brandId !== null) {
            $query->where('main_group_id', $brandId);
        }
        if ($supplierId !== null) {
            $query->whereIn('id', ArticleSupplier::query()->select('article_id')->where('supplier_id', $supplierId));
        }
        $articles = $query->orderBy('code')->get()->all();
        // A group comes right before its sub-articles, so "gelijk voor alle varianten" sits above the variants.
        $groupIds = [];
        $members = [];
        foreach ($articles as $article) {
            if ($article->is_group) {
                $groupIds[$article->id] = true;
            } elseif ($article->group_id !== null) {
                $members[$article->group_id][] = $article;
            }
        }
        $ordered = [];
        foreach ($articles as $article) {
            if ($article->group_id !== null && isset($groupIds[$article->group_id])) {
                continue;
            }
            $ordered[] = $article;
            foreach ($article->is_group ? $members[$article->id] ?? [] : [] as $member) {
                $ordered[] = $member;
            }
        }
        $ids = array_map(static fn (Article $article): string => $article->id, $ordered);
        $stored = $this->values->stored($ids);
        $skus = $this->supplierCodes($ids);

        $rows = [];
        foreach ($ordered as $article) {
            $own = $stored[$article->id] ?? [];
            $mine = $schemas[$article->category_id ?? ''] ?? [];
            $group = $article->group_id === null ? [] : $stored[$article->group_id] ?? [];
            // What the article takes from the category: nothing filled in on itself or its group.
            $inherited = array_diff_key($defaults[$article->category_id ?? ''] ?? [], $own, $group);
            if ($onlyEmpty && ! $article->is_group && ! $this->hasEmpty($mine, $own, [...$group, ...$inherited])) {
                continue;
            }
            $row = [$article->code, $article->name.($article->is_group ? self::GROUP_SUFFIX : ''), $skus[$article->id] ?? ''];
            foreach ($attributes as $attribute) {
                $default = $inherited[$attribute['id']] ?? [];
                $row[] = $default === [] ? SpecValueFormat::cell($attribute, $own[$attribute['id']] ?? []) : self::defaultCell($attribute, $default);
            }
            $rows[] = $row;
        }

        $choiceColumns = array_values(array_filter($attributes, static fn (array $attribute): bool => $attribute['type'] === SpecAttribute::CHOICE || $attribute['type'] === SpecAttribute::YES_NO));
        $choiceRows = [];
        $longest = max([0, ...array_map(static fn (array $attribute): int => count(self::choicesOf($attribute)), $choiceColumns)]);
        for ($index = 0; $index < $longest; $index++) {
            $choiceRows[] = array_map(static fn (array $attribute): ?string => self::choicesOf($attribute)[$index] ?? null, $choiceColumns);
        }
        $lists = [];
        foreach ($attributes as $position => $attribute) {
            $column = array_search($attribute['id'], array_map(static fn (array $item): string => $item['id'], $choiceColumns), true);
            if ($column !== false && ! $attribute['multiple'] && count(self::choicesOf($attribute)) > 0) {
                $letter = self::letters($column);
                $lists[$position + 3] = 'Keuzes!$'.$letter.'$2:$'.$letter.'$'.(count(self::choicesOf($attribute)) + 1);
            }
        }

        // As text, so that Excel does not make a date of a typed 5-10.
        $texts = array_map(static fn (int $position): int => $position + 3, array_keys(array_filter($attributes, static fn (array $attribute): bool => $attribute['type'] === SpecAttribute::RANGE)));

        return $this->writer->build([
            ['name' => 'Specificaties', 'header' => [self::CODE, self::NAME, self::SUPPLIER_CODE, ...array_map(self::heading(...), $attributes)], 'rows' => $rows, 'lists' => $lists, 'texts' => $texts],
            ['name' => 'Keuzes', 'header' => array_map(self::heading(...), $choiceColumns), 'rows' => $choiceRows],
        ]);
    }

    /**
     * Reads a filled-in file and says per cell what would change. Writes nothing.
     *
     * @return Plan
     */
    public function plan(string $bytes): array
    {
        $table = $this->reader->read($bytes);
        $headings = array_map(static fn (string $heading): string => mb_strtolower(trim($heading)), $table['headers']);
        $codeColumn = array_search(mb_strtolower(self::CODE), $headings, true);
        if ($codeColumn === false) {
            return ['rows' => 0, 'changes' => [], 'unchanged' => 0, 'errors' => [['line' => 1, 'code' => '', 'attribute' => '', 'message' => ArticleText::get('spec_import_no_code')]]];
        }
        $byHeading = [];
        foreach ($this->schema->attributes() as $attribute) {
            $byHeading[mb_strtolower(self::heading($attribute))] = $attribute;
            $byHeading[mb_strtolower($attribute['name'])] ??= $attribute;
        }
        $columns = [];
        foreach ($headings as $index => $heading) {
            if ($index !== $codeColumn && isset($byHeading[$heading])) {
                $columns[$index] = $byHeading[$heading];
            }
        }
        if ($columns === []) {
            return ['rows' => 0, 'changes' => [], 'unchanged' => 0, 'errors' => [['line' => 1, 'code' => '', 'attribute' => '', 'message' => ArticleText::get('spec_import_no_columns')]]];
        }

        $codes = [];
        foreach ($table['rows'] as $row) {
            $codes[] = trim($row['cells'][$codeColumn] ?? '');
        }
        $articles = [];
        foreach (array_chunk(array_values(array_unique(array_filter($codes))), 1000) as $chunk) {
            foreach (Article::query()->select(['id', 'code', 'category_id', 'group_id'])->whereIn('code', $chunk)->get() as $article) {
                $articles[$article->code] = $article;
            }
        }
        $stored = $this->values->stored(array_map(static fn (Article $article): string => $article->id, array_values($articles)));
        $schemaIds = [];
        $defaults = [];

        $plan = ['rows' => 0, 'changes' => [], 'unchanged' => 0, 'errors' => []];
        foreach ($table['rows'] as $row) {
            $code = trim($row['cells'][$codeColumn] ?? '');
            if ($code === '') {
                continue;
            }
            $plan['rows']++;
            $article = $articles[$code] ?? null;
            if ($article === null) {
                $plan['errors'][] = ['line' => $row['line'], 'code' => $code, 'attribute' => '', 'message' => ArticleText::get('spec_import_unknown_code')];

                continue;
            }
            $category = $article->category_id ?? '';
            if (! isset($schemaIds[$category])) {
                $schema = $this->schema->forCategory($article->category_id);
                $schemaIds[$category] = array_map(static fn (array $item): string => $item['id'], $schema);
                $defaults[$category] = SpecSchema::defaultsOf($schema);
            }
            foreach ($columns as $index => $attribute) {
                $cell = trim($row['cells'][$index] ?? '');
                if ($cell === '') {
                    continue;
                }
                if (! in_array($attribute['id'], $schemaIds[$category], true)) {
                    $plan['errors'][] = ['line' => $row['line'], 'code' => $code, 'attribute' => $attribute['name'], 'message' => ArticleText::get('spec_import_not_in_category')];

                    continue;
                }
                if (str_ends_with($cell, trim(self::DEFAULT_SUFFIX))) {
                    if ($cell === self::defaultCell($attribute, $defaults[$category][$attribute['id']] ?? [])) {
                        $plan['unchanged']++;
                    } else {
                        $plan['errors'][] = ['line' => $row['line'], 'code' => $code, 'attribute' => $attribute['name'], 'message' => ArticleText::get('spec_import_default_changed')];
                    }

                    continue;
                }
                $isNumber = in_array($index, $table['numbers'][$row['line']] ?? [], true);
                if ($attribute['type'] === SpecAttribute::RANGE && $isNumber && self::mayBeDate($cell)) {
                    $plan['errors'][] = ['line' => $row['line'], 'code' => $code, 'attribute' => $attribute['name'], 'message' => ArticleText::get('spec_range_date')];

                    continue;
                }
                if ($isNumber && in_array($attribute['type'], [SpecAttribute::NUMBER, SpecAttribute::RANGE], true)) {
                    // Excel writes its own numbers with a decimal point: 1,125 arrives as "1.125" and is not a thousand.
                    $cell = str_replace('.', ',', $cell);
                }
                $parsed = SpecValueFormat::parse($attribute, $cell);
                if (isset($parsed['error'])) {
                    $plan['errors'][] = ['line' => $row['line'], 'code' => $code, 'attribute' => $attribute['name'], 'message' => ArticleText::get($parsed['error'])];

                    continue;
                }
                $new = $parsed['values'] ?? [];
                $old = $stored[$article->id][$attribute['id']] ?? [];
                if ($new === $old) {
                    $plan['unchanged']++;

                    continue;
                }
                $plan['changes'][] = [
                    'article_id' => $article->id, 'code' => $code, 'attribute_id' => $attribute['id'], 'attribute' => self::heading($attribute),
                    'old' => SpecValueFormat::display($attribute, $old), 'new' => SpecValueFormat::display($attribute, $new), 'values' => $new,
                ];
            }
        }

        return $plan;
    }

    /**
     * Saves the changes of a plan (the error rows are left out). Returns how many cells changed.
     *
     * @param  Plan  $plan
     */
    public function apply(array $plan): int
    {
        $values = [];
        foreach ($plan['changes'] as $change) {
            $values[$change['article_id']][$change['attribute_id']] = $change['values'];
        }

        return $this->values->write($values);
    }

    /**
     * The heading of an attribute column: the name with the unit, "Vermogen (kW)".
     *
     * @param  array{name: string, unit: string}  $attribute
     */
    public static function heading(array $attribute): string
    {
        return $attribute['unit'] === '' ? $attribute['name'] : $attribute['name'].' ('.$attribute['unit'].')';
    }

    /**
     * A default of the category as a cell: "RVS (standaard categorie)".
     *
     * @param  SchemaRow|array{type: string, unit: string, choices: list<string>, multiple: bool}  $attribute
     * @param  list<string>  $values
     */
    private static function defaultCell(array $attribute, array $values): string
    {
        return SpecValueFormat::display($attribute, $values, SpecValueFormat::SEPARATOR.' ').self::DEFAULT_SUFFIX;
    }

    /**
     * The attributes of the selected categories: first those of the chosen category, then new ones of subcategories.
     *
     * @param  list<string>  $categoryIds
     * @return list<SchemaRow>
     */
    private function attributesOf(array $categoryIds): array
    {
        $attributes = [];
        foreach ($categoryIds as $id) {
            foreach ($this->schema->forCategory($id) as $row) {
                $attributes[$row['id']] ??= $row;
            }
        }

        return array_values($attributes);
    }

    /**
     * Whether an article misses a value for one of its attributes (a sub-article counts the group value as its own).
     *
     * @param  list<string>  $attributeIds
     * @param  array<string, list<string>>  $own
     * @param  array<string, list<string>>  $group
     */
    private function hasEmpty(array $attributeIds, array $own, array $group): bool
    {
        foreach ($attributeIds as $id) {
            if (($own[$id] ?? []) === [] && ($group[$id] ?? []) === []) {
                return true;
            }
        }

        return false;
    }

    /**
     * The code of the preferred supplier (or any supplier) per article, to recognise the article.
     *
     * @param  list<string>  $articleIds
     * @return array<string, string>
     */
    private function supplierCodes(array $articleIds): array
    {
        $codes = [];
        foreach (array_chunk($articleIds, 1000) as $chunk) {
            foreach (ArticleSupplier::query()->select(['article_id', 'supplier_sku', 'preferred'])->whereIn('article_id', $chunk)->where('supplier_sku', '<>', '')->orderByDesc('preferred')->get() as $link) {
                $codes[$link->article_id] ??= $link->supplier_sku;
            }
        }

        return $codes;
    }

    /**
     * @param  array{type: string, choices: list<string>}  $attribute
     * @return list<string>
     */
    private static function choicesOf(array $attribute): array
    {
        return $attribute['type'] === SpecAttribute::YES_NO ? ['ja', 'nee'] : $attribute['choices'];
    }

    /**
     * A whole number that Excel also uses for a day: a typed 5-10 may have become one between 2000 and 2100, and 5-2500 the
     * first day of May 2500 (a month and a year from 1900 to 9999).
     */
    private static function mayBeDate(string $cell): bool
    {
        if (preg_match('/^\d{1,7}$/', $cell) !== 1 || (int) $cell > 2_958_465) {
            return false;
        }
        $day = (int) $cell;

        return ($day >= 36526 && $day < 73416) || ($day > 60 && (new DateTimeImmutable('1899-12-30'))->modify("+{$day} days")->format('j') === '1');
    }

    /** Column letters of a zero-based index. */
    private static function letters(int $index): string
    {
        $letters = '';
        for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
            $letters = chr(65 + ($number - 1) % 26).$letters;
        }

        return $letters;
    }
}
