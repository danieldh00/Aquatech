<?php

namespace App\Domains\Articles\Specifications;

use App\Domains\Articles\Article;
use App\Domains\Articles\SeriesVariants\SeriesVariant;
use Illuminate\Support\Facades\DB;

/**
 * Reads and writes the specification values of articles (Melding: TAK-0160). An article group and its sub-articles
 * share one grid: the value of the group is "Gelijk voor alle varianten", used by every sub-article without an own value.
 *
 * @phpstan-import-type SchemaRow from SpecSchema
 *
 * @phpstan-type GridRow array{id: string, code: string, name: string, label: string, new: bool, values: array<string, list<string>>}
 * @phpstan-type Grid array{category_id: string|null, attributes: list<SchemaRow>, group: GridRow|null, rows: list<GridRow>}
 */
final class SpecValues
{
    public function __construct(private readonly SpecSchema $schema) {}

    /**
     * The grid of an article: for an article group (or one of its sub-articles) the group row and one row per active
     * sub-article, otherwise one row with the article itself.
     *
     * @return Grid
     */
    public function grid(Article $article): array
    {
        $owner = $this->ownerOf($article);
        $attributes = $this->schema->forCategory($owner->category_id);
        $members = $owner->is_group
            ? Article::query()->select(['id', 'code', 'name', 'sub_values'])->where('group_id', $owner->id)->whereNull('archived_at')
                ->orderByRaw('CASE WHEN sub_sort = 0 THEN 1 ELSE 0 END')->orderBy('sub_sort')->orderBy('name')->orderBy('code')->get()->all()
            : [$owner];
        $ids = array_map(static fn (Article $member): string => $member->id, $members);
        $values = $this->stored($owner->is_group ? [$owner->id, ...$ids] : $ids);

        $new = SeriesVariant::withTemporaryCode(array_column(array_map(static fn (Article $member): array => ['id' => $member->id, 'code' => $member->code], $members), 'code', 'id'));

        return [
            'category_id' => $owner->category_id,
            'attributes' => $attributes,
            'group' => $owner->is_group ? self::row($owner, $values[$owner->id] ?? []) : null,
            'rows' => array_values(array_map(static fn (Article $member): array => self::row($member, $values[$member->id] ?? [], isset($new[$member->id])), $members)),
        ];
    }

    /**
     * Checks and saves changed cells of a grid. Only articles of the grid and attributes of its category; an empty value
     * removes the stored one. Nothing is written when one cell is wrong.
     *
     * @param  array<string, array<string, mixed>>  $cells  article id => attribute id => typed value
     * @return array{errors: array<string, string>, changed: int} errors per "articleId.attributeId" (a lang key)
     */
    public function save(Article $article, array $cells): array
    {
        $grid = $this->grid($article);
        $allowedArticles = array_map(static fn (array $row): string => $row['id'], [...($grid['group'] === null ? [] : [$grid['group']]), ...$grid['rows']]);
        $attributes = [];
        foreach ($grid['attributes'] as $attribute) {
            $attributes[$attribute['id']] = $attribute;
        }
        $errors = [];
        $parsed = [];
        foreach ($cells as $articleId => $byAttribute) {
            foreach ($byAttribute as $attributeId => $raw) {
                $key = $articleId.'.'.$attributeId;
                if (! in_array($articleId, $allowedArticles, true) || ! isset($attributes[$attributeId])) {
                    $errors[$key] = 'spec_unknown_cell';

                    continue;
                }
                $result = SpecValueFormat::parse($attributes[$attributeId], self::rawOf($raw));
                if (isset($result['error'])) {
                    $errors[$key] = $result['error'];

                    continue;
                }
                $parsed[$articleId][$attributeId] = $result['values'] ?? [];
            }
        }
        if ($errors !== []) {
            return ['errors' => $errors, 'changed' => 0];
        }

        return ['errors' => [], 'changed' => $this->write($parsed)];
    }

    /**
     * Writes stored values; an empty list removes the value. Returns how many cells really changed.
     *
     * @param  array<string, array<string, list<string>>>  $values  article id => attribute id => stored values
     */
    public function write(array $values): int
    {
        if ($values === []) {
            return 0;
        }
        $current = $this->stored(array_keys($values));
        $changed = 0;
        DB::transaction(function () use ($values, $current, &$changed): void {
            foreach ($values as $articleId => $byAttribute) {
                foreach ($byAttribute as $attributeId => $list) {
                    $before = $current[$articleId][$attributeId] ?? [];
                    if ($before === $list) {
                        continue;
                    }
                    $changed++;
                    if ($list === []) {
                        ArticleSpecValue::query()->where('article_id', $articleId)->where('spec_attribute_id', $attributeId)->delete();

                        continue;
                    }
                    ArticleSpecValue::query()->updateOrCreate(['article_id' => $articleId, 'spec_attribute_id' => $attributeId], ['values' => $list]);
                }
            }
        });

        return $changed;
    }

    /**
     * The stored values of these articles (only their own, without the group default).
     *
     * @param  list<string>  $articleIds
     * @return array<string, array<string, list<string>>>
     */
    public function stored(array $articleIds): array
    {
        $result = [];
        foreach (array_chunk(array_values(array_unique($articleIds)), 1000) as $chunk) {
            foreach (ArticleSpecValue::query()->select(['article_id', 'spec_attribute_id', 'values'])->whereIn('article_id', $chunk)->get() as $value) {
                $result[$value->article_id][$value->spec_attribute_id] = array_map('strval', $value->values);
            }
        }

        return $result;
    }

    /**
     * The values that apply to each article: its own, and for a sub-article the group value where it has none.
     *
     * @param  array<string, string|null>  $groupOf  article id => its group id (or null)
     * @return array<string, array<string, list<string>>>
     */
    public function effective(array $groupOf): array
    {
        $groupIds = array_values(array_filter(array_unique(array_values($groupOf)), 'is_string'));
        $stored = $this->stored([...array_keys($groupOf), ...$groupIds]);
        $result = [];
        foreach ($groupOf as $articleId => $groupId) {
            $values = [...($groupId === null ? [] : $stored[$groupId] ?? []), ...($stored[$articleId] ?? [])];
            if ($values !== []) {
                $result[$articleId] = $values;
            }
        }

        return $result;
    }

    /** The article group that owns the grid: the group of a sub-article, otherwise the article itself. */
    public function ownerOf(Article $article): Article
    {
        if ($article->group_id === null) {
            return $article;
        }

        return Article::query()->whereKey($article->group_id)->first() ?? $article;
    }

    /**
     * @param  array<string, list<string>>  $values
     * @return GridRow
     */
    private static function row(Article $article, array $values, bool $new = false): array
    {
        return [
            'id' => $article->id, 'code' => $article->code, 'name' => $article->name,
            'label' => implode(' ', array_map('strval', array_values($article->sub_values ?? []))),
            // Added from a PDF and still with its temporary code (Melding: TAK-0639).
            'new' => $new, 'values' => $values,
        ];
    }

    /**
     * @return string|list<string>|null
     */
    private static function rawOf(mixed $raw): string|array|null
    {
        if (is_array($raw)) {
            return array_values(array_map(static fn (mixed $part): string => is_scalar($part) ? (string) $part : '', $raw));
        }

        return is_scalar($raw) ? (is_bool($raw) ? ($raw ? 'ja' : 'nee') : (string) $raw) : null;
    }
}
