<?php

namespace App\Domains\Articles\Conversion;

use App\Domains\Articles\Article;
use App\Domains\Articles\SizeFormat;
use Illuminate\Support\Facades\DB;

/**
 * One-time conversion of stored sizes to "<diameter> x <thread>" (Melding: TAK-0141): article names, the option values
 * of article groups and the option values of sub-articles. The preview lists old and new text per article; applying
 * changes only the articles the admin confirmed, and only where the new text still holds (no double value in a group).
 */
final class SizeConversion
{
    /** Most articles in one apply; the preview shows at most this many and reports the total. */
    public const int MAX_ROWS = 500;

    /**
     * The articles whose name or option values change, with old and new text.
     *
     * @return array{items: list<array{id: string, code: string, group_id: string|null, changes: list<array{field: string, old: string, new: string}>}>, total: int}
     */
    public function preview(): array
    {
        $items = [];
        $total = 0;
        Article::query()->select(['id', 'code', 'name', 'options', 'sub_values', 'group_id'])->whereNull('archived_at')->orderBy('code')->chunk(500, function ($articles) use (&$items, &$total): void {
            foreach ($articles as $article) {
                $changes = $this->changesOf($article);
                if ($changes === []) {
                    continue;
                }
                $total++;
                if (count($items) < self::MAX_ROWS) {
                    $items[] = ['id' => $article->id, 'code' => $article->code, 'group_id' => $article->group_id, 'changes' => $changes];
                }
            }
        });

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Converts the given articles.
     *
     * @param  list<string>  $ids
     * @return array{converted: int, skipped: list<array{id: string, code: string, reason: string}>}
     */
    public function apply(array $ids): array
    {
        $converted = 0;
        $skipped = [];
        DB::transaction(function () use ($ids, &$converted, &$skipped): void {
            // A converted group takes its sub-articles along, so the option values of group and sub-articles never differ.
            $subIds = Article::query()->whereIn('group_id', $ids)->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all();
            $all = array_values(array_unique([...$ids, ...$subIds]));
            foreach (Article::query()->whereIn('id', $all)->whereNull('archived_at')->orderBy('code')->get() as $article) {
                if ($this->changesOf($article) === []) {
                    continue;
                }
                if ($article->group_id !== null && $this->valueTaken($article)) {
                    $skipped[] = ['id' => $article->id, 'code' => $article->code, 'reason' => 'Een ander subartikel van dit hoofdproduct heeft al dezelfde waarde; pas het met de hand aan. Tot dan wijkt de waarde van dit subartikel af van die van het hoofdproduct.'];

                    continue;
                }
                $article->forceFill([
                    'name' => $this->nameOf($article),
                    'options' => $this->optionsOf($article),
                    'sub_values' => array_map(static fn ($value): string => SizeFormat::normalize((string) $value), $article->sub_values),
                ])->save();
                $converted++;
            }
        });

        return ['converted' => $converted, 'skipped' => $skipped];
    }

    /**
     * @return list<array{field: string, old: string, new: string}>
     */
    private function changesOf(Article $article): array
    {
        $changes = [];
        $name = $this->nameOf($article);
        if ($name !== $article->name) {
            $changes[] = ['field' => 'Naam', 'old' => $article->name, 'new' => $name];
        }
        foreach ($article->sub_values as $option => $value) {
            $new = SizeFormat::normalize((string) $value);
            if ($new !== (string) $value) {
                $changes[] = ['field' => (string) $option, 'old' => (string) $value, 'new' => $new];
            }
        }
        // Read the stored values: optionsOf() already converts them, so it would never show a difference.
        if ($article->getRawOriginal('options') !== null) {
            /** @var list<array{name: string, values: list<string>}> $stored */
            $stored = $article->options;
            foreach ($stored as $option) {
                foreach ($option['values'] as $value) {
                    $new = SizeFormat::normalize($value);
                    if ($new !== $value) {
                        $changes[] = ['field' => 'Keuzelijst '.$option['name'], 'old' => $value, 'new' => $new];
                    }
                }
            }
        }

        return $changes;
    }

    /**
     * The options of a group with every value converted (and without doubles); a sub-article has none.
     *
     * @return list<array{name: string, values: list<string>}>|null
     */
    private function optionsOf(Article $article): ?array
    {
        // A sub-article has no options (NULL in the column); the model types them as a list.
        if ($article->getRawOriginal('options') === null) {
            return null;
        }
        /** @var list<array{name: string, values: list<string>}> $options */
        $options = $article->options;

        return array_map(static fn (array $option): array => [
            'name' => $option['name'],
            'values' => array_values(array_unique(array_map(static fn (string $value): string => SizeFormat::normalize($value), $option['values']))),
        ], $options);
    }

    /** True when another sub-article of the same group already has the converted values. */
    private function valueTaken(Article $article): bool
    {
        $new = array_map(static fn ($value): string => SizeFormat::normalize((string) $value), $article->sub_values);
        if ($new == $article->sub_values) {
            return false;
        }
        foreach (Article::query()->select(['id', 'sub_values'])->where('group_id', $article->group_id)->where('id', '!=', $article->id)->get() as $sibling) {
            if ($sibling->sub_values == $new) {
                return true;
            }
        }

        return false;
    }

    /** The converted name; a name that would get longer than the column allows keeps its text. */
    private function nameOf(Article $article): string
    {
        $name = SizeFormat::normalize($article->name);

        return mb_strlen($name) > 200 ? $article->name : $name;
    }
}
