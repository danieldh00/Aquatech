<?php

namespace App\Domains\Quotes\Installation;

use App\Domains\Articles\ArticleDirectory;

/**
 * The articles to choose from in the choice fields of an installation template (Melding: TAK-0367), with the price of the
 * customer and the installation time. `fits` names the articles of the deciding field (the sprinkler) that an article goes
 * with, from the "Past bij" list of that article or its article group.
 *
 * @phpstan-import-type Choice from InstallationInput
 * @phpstan-import-type Fact from ArticleFacts
 */
final class InstallationChoices
{
    /** Per field; a larger category needs a narrower choice in the template. */
    public const int MAX_OPTIONS = 300;

    public function __construct(private readonly ArticleDirectory $articles, private readonly ArticleFacts $facts) {}

    /**
     * @param  list<Choice>  $choices
     * @return list<array{key: string, options: list<array{id: string, code: string, name: string, unit: string, unit_price_cents: int, vat_rate: int, minutes_hundredths: int|null, category: string|null, fits: list<string>}>}>
     */
    public function options(array $choices, ?string $timeChoice, ?string $customerId): array
    {
        $ids = [];
        foreach ($choices as $choice) {
            $ids[$choice['key']] = $choice['category_id'] === null ? $choice['article_ids'] : $this->articles->sellableIn($choice['category_id'], self::MAX_OPTIONS);
        }
        $facts = $this->facts->of(array_values(array_unique(array_merge(...array_values($ids)))), $customerId, true);
        $deciding = $ids[$timeChoice ?? ''] ?? [];
        $others = array_values(array_unique(array_merge(...array_values(array_diff_key($ids, [$timeChoice ?? '' => true])))));
        $fits = $this->articles->fitting($others, $deciding);
        $out = [];
        foreach ($ids as $key => $list) {
            $options = [];
            foreach ($list as $id) {
                if (isset($facts[$id])) {
                    $options[] = [...$facts[$id], 'fits' => $fits[$id] ?? []];
                }
            }
            $out[] = ['key' => (string) $key, 'options' => $options];
        }

        return $out;
    }

    /**
     * Every category with its path, to choose from in a template, in the order of the tree on the screen Indeling: the
     * children of a category follow it, by their own order (Melding: TAK-0409).
     *
     * @return list<array{id: string, name: string}>
     */
    public function categories(): array
    {
        $categories = $this->articles->categories();
        $children = [];
        foreach ($categories as $category) {
            $parent = $category['parent_id'] ?? '';
            // A category whose parent is missing stands at the top.
            $children[isset($categories[$parent]) ? $parent : ''][] = $category;
        }
        $out = [];
        $visit = static function (string $parentId, string $path) use (&$visit, &$out, $children): void {
            foreach ($children[$parentId] ?? [] as $category) {
                $out[] = ['id' => $category['id'], 'name' => $path.$category['name']];
                $visit($category['id'], $path.$category['name'].' > ');
            }
        };
        $visit('', '');

        return $out;
    }
}
