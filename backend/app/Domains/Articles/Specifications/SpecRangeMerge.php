<?php

namespace App\Domains\Articles\Specifications;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use Illuminate\Support\Facades\DB;

/**
 * Joins two number attributes (a minimum and a maximum) into one range attribute (Melding: TAK-0640), only when an admin asks
 * for it after seeing the plan. Every filled-in number goes along: of articles, article groups, variants and category
 * defaults. An article with only one of the two takes the other one from its group or category default, as the shop
 * shows it; without one it keeps the single number and is listed. A minimum above its maximum stops the whole join.
 *
 * @phpstan-type Row array{kind: string, id: string, code: string, name: string, low: string, high: string, result: string, problem: string, values: list<string>}
 * @phpstan-type Plan array{rows: list<Row>, complete: int, incomplete: int, wrong: int, fingerprint: string}
 */
final class SpecRangeMerge
{
    /** The minimum or the maximum is not filled in: the one number stays. */
    public const string INCOMPLETE = 'incomplete';

    /** The minimum is above the maximum: has to be corrected first. */
    public const string WRONG = 'wrong';

    public function __construct(private readonly SpecSchema $schema, private readonly SpecValues $values) {}

    /**
     * What the join would give. Changes nothing.
     *
     * @return Plan
     */
    public function plan(SpecAttribute $low, SpecAttribute $high, string $name): array
    {
        $this->schema->forget();
        $range = ['type' => SpecAttribute::RANGE, 'unit' => $low->unit, 'choices' => [], 'multiple' => false];
        $rows = [];
        foreach ($this->categories($low, $high) as $category) {
            $own = [];
            $counts = [];
            foreach ($this->schema->forCategory($category->id) as $row) {
                $own[$row['id']] = $row['own_default'];
                $counts[$row['id']] = $row['default_values'];
            }
            if (($own[$low->id] ?? []) !== [] || ($own[$high->id] ?? []) !== []) {
                $rows[] = self::row('category', $category->id, '', $category->name, $counts[$low->id][0] ?? null, $counts[$high->id][0] ?? null, $range);
            }
        }

        $stored = [];
        foreach (ArticleSpecValue::query()->select(['article_id', 'spec_attribute_id', 'values'])->whereIn('spec_attribute_id', [$low->id, $high->id])->get() as $value) {
            $stored[$value->article_id][$value->spec_attribute_id] = (string) ($value->values[0] ?? '');
        }
        $articles = [];
        $groups = [];
        foreach (array_chunk(array_keys($stored), 1000) as $chunk) {
            foreach (Article::query()->select(['id', 'code', 'name', 'group_id', 'category_id'])->whereIn('id', $chunk)->get() as $article) {
                $articles[] = $article;
                $groups[] = $article->group_id;
            }
        }
        $categoryOf = [];
        foreach (array_chunk(array_values(array_unique(array_filter($groups))), 1000) as $chunk) {
            foreach (Article::query()->select(['id', 'category_id'])->whereIn('id', $chunk)->get() as $group) {
                $categoryOf[$group->id] = $group->category_id;
            }
        }
        usort($articles, static fn (Article $left, Article $right): int => strnatcasecmp($left->code, $right->code) ?: strcmp($left->id, $right->id));
        $defaults = [];
        foreach ($articles as $article) {
            $categoryId = $article->category_id ?? $categoryOf[$article->group_id ?? ''] ?? null;
            $defaults[$categoryId ?? ''] ??= SpecSchema::defaultsOf($this->schema->forCategory($categoryId));
            $number = static fn (string $id): ?string => $stored[$article->id][$id] ?? $stored[$article->group_id ?? ''][$id] ?? $defaults[$categoryId ?? ''][$id][0] ?? null;
            $rows[] = self::row('article', $article->id, $article->code, $article->name, $number($low->id), $number($high->id), $range);
        }

        $problems = array_count_values(array_column($rows, 'problem'));

        return [
            'rows' => $rows, 'complete' => $problems[''] ?? 0, 'incomplete' => $problems[self::INCOMPLETE] ?? 0, 'wrong' => $problems[self::WRONG] ?? 0,
            'fingerprint' => hash('sha256', json_encode([$low->id, $high->id, $name, $rows], JSON_THROW_ON_ERROR)),
        ];
    }

    /**
     * Carries out the plan that the admin saw. Null when something changed in between: then nothing is written.
     *
     * @return array{attribute: SpecAttribute, plan: Plan}|null
     */
    public function apply(SpecAttribute $low, SpecAttribute $high, string $name, string $fingerprint): ?array
    {
        $result = DB::transaction(function () use ($low, $high, $name, $fingerprint): ?array {
            $ids = [$low->id, $high->id];
            // A new value or category row needs its attribute, so it waits for this lock; existing ones are locked themselves.
            $attributes = SpecAttribute::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $links = CategorySpecAttribute::query()->whereIn('spec_attribute_id', $ids)->orderBy('id')->lockForUpdate()->get();
            ArticleSpecValue::query()->whereIn('spec_attribute_id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
            $plan = $this->plan($low, $high, $name);
            if ($attributes->count() !== 2 || $plan['wrong'] > 0 || ! hash_equals($plan['fingerprint'], $fingerprint)) {
                return null;
            }
            // The settings that count in a category now, its parents included: an own row replaces all settings of a parent.
            $settings = [];
            foreach ($links as $link) {
                $settings[$link->category_id] ??= array_values(array_filter($this->schema->forCategory($link->category_id), static fn (array $row): bool => in_array($row['id'], $ids, true)));
            }
            // The name of one of the two may be used again.
            $both = static fn (string ...$texts): string => implode("\n", array_unique(array_filter($texts, static fn (string $text): bool => $text !== '')));
            SpecAttribute::query()->whereKey($high->id)->update(['name' => 'samenvoegen '.$high->id]);
            SpecAttribute::query()->whereKey($low->id)->update(['name' => 'samenvoegen '.$low->id]);
            $range = SpecAttribute::query()->create(['name' => $name, 'type' => SpecAttribute::RANGE, 'unit' => $low->unit, 'choices' => [], 'multiple' => false,
                'customer_help' => $both($low->customer_help, $high->customer_help), 'search_hints' => $both($low->search_hints, $high->search_hints)]);
            $cells = [];
            $defaults = [];
            foreach ($plan['rows'] as $row) {
                if ($row['kind'] === 'article') {
                    $cells[$row['id']] = [$range->id => $row['values']];
                } else {
                    $defaults[$row['id']] = $row['values'];
                }
            }
            foreach ($settings as $categoryId => $set) {
                if ($set === []) {
                    continue;
                }
                CategorySpecAttribute::query()->create([
                    'category_id' => $categoryId, 'spec_attribute_id' => $range->id, 'position' => min(array_column($set, 'position')), 'required' => in_array(true, array_column($set, 'required'), true),
                    'filter' => in_array(true, array_column($set, 'filter'), true), 'filter_position' => min(array_column($set, 'filter_position')), 'filter_mode' => 'range', 'filter_step' => null,
                    'default_values' => $defaults[$categoryId] ?? null,
                ]);
            }
            $this->values->write($cells);
            // Their values and category rows go with them; every number is in the range by now.
            SpecAttribute::query()->whereIn('id', $ids)->delete();

            return ['attribute' => $range, 'plan' => $plan];
        });
        $this->schema->forget();

        return $result;
    }

    /**
     * The categories that set one of the two themselves, by name.
     *
     * @return list<Category>
     */
    private function categories(SpecAttribute $low, SpecAttribute $high): array
    {
        $ids = CategorySpecAttribute::query()->select('category_id')->whereIn('spec_attribute_id', [$low->id, $high->id]);

        return array_values(Category::query()->select(['id', 'name'])->whereIn('id', $ids)->orderBy('name')->orderBy('id')->get()->all());
    }

    /**
     * @param  array{type: string, unit: string, choices: list<string>, multiple: bool}  $range
     * @return Row
     */
    private static function row(string $kind, string $id, string $code, string $name, ?string $low, ?string $high, array $range): array
    {
        $numbers = array_values(array_filter([$low, $high], static fn (?string $number): bool => $number !== null && $number !== ''));
        $parsed = SpecValueFormat::parse($range, $numbers);

        return [
            'kind' => $kind, 'id' => $id, 'code' => $code, 'name' => $name,
            'low' => $low === null ? '' : SpecValueFormat::dutch($low), 'high' => $high === null ? '' : SpecValueFormat::dutch($high),
            'result' => SpecValueFormat::display($range, $parsed['values'] ?? []),
            'problem' => isset($parsed['error']) ? self::WRONG : (count($numbers) < 2 ? self::INCOMPLETE : ''), 'values' => $parsed['values'] ?? [],
        ];
    }
}
