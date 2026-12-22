<?php

namespace App\Domains\Articles;

use App\Domains\Audit\AuditLog;

/**
 * The installation time of an article (Melding: TAK-0362): the minutes a lead installer needs per unit, in hundredths
 * of a minute. The own time of the article wins; without one the deepest category with a time decides (a sub-article
 * without a category uses that of its article group). No time anywhere is null, never 0. This is the only stored default
 * time: quotes and templates read and write it here.
 *
 * @phpstan-type InstallTime array{minutes_hundredths: int|null, source: 'artikel'|'groep'|null}
 */
final class InstallationTimes
{
    /** Highest time per unit: 1000 hours. */
    public const int MAX = 6_000_000;

    /** Categories have at most five levels; the counter guards against a loop in broken data. */
    private const int MAX_STEPS = 6;

    public function __construct(private readonly AuditLog $audit) {}

    /**
     * The time per article id; an unknown article is left out.
     *
     * @param  list<string>  $articleIds
     * @return array<string, InstallTime>
     */
    public function forArticles(array $articleIds): array
    {
        $ids = array_values(array_unique($articleIds));
        if ($ids === []) {
            return [];
        }
        $articles = Article::query()->select(['id', 'category_id', 'group_id', 'install_minutes_hundredths'])->whereIn('id', $ids)->get();
        $groupIds = $articles->pluck('group_id')->filter(static fn (mixed $id): bool => is_string($id))->unique()->values()->all();
        $groups = $groupIds === [] ? collect() : Article::query()->select(['id', 'category_id', 'install_minutes_hundredths'])->whereIn('id', $groupIds)->get()->keyBy('id');
        $categories = null;
        $times = [];
        foreach ($articles as $article) {
            $group = $article->group_id === null ? null : $groups->get($article->group_id);
            if ($article->install_minutes_hundredths !== null) {
                $times[$article->id] = ['minutes_hundredths' => $article->install_minutes_hundredths, 'source' => 'artikel'];

                continue;
            }
            $inherited = $group instanceof Article ? $group->install_minutes_hundredths : null;
            if ($inherited === null) {
                $categories ??= $this->categories();
                $inherited = self::ofCategory($article->category_id ?? ($group instanceof Article ? $group->category_id : null), $categories);
            }
            $times[$article->id] = ['minutes_hundredths' => $inherited, 'source' => $inherited === null ? null : 'groep'];
        }

        return $times;
    }

    /** The time an article takes over from its article group or category when it has none of its own. */
    public function inherited(Article $article): ?int
    {
        $group = $article->group_id === null ? null : Article::query()->select(['id', 'category_id', 'install_minutes_hundredths'])->find($article->group_id);

        return $group->install_minutes_hundredths ?? self::ofCategory($article->category_id ?? $group?->category_id, $this->categories());
    }

    /**
     * Saves the default time of an article. Without $replace only when the article (and its category) has none yet.
     * Returns whether it was saved, or null when the article does not exist.
     */
    public function save(string $articleId, int $minutesHundredths, bool $replace, ?string $actorId): ?bool
    {
        $current = $this->forArticles([$articleId])[$articleId] ?? null;
        if ($current === null) {
            return null;
        }
        if ($current['minutes_hundredths'] !== null && ! $replace) {
            return false;
        }
        Article::query()->whereKey($articleId)->update(['install_minutes_hundredths' => max(0, min(self::MAX, $minutesHundredths))]);
        $this->audit->record('artikel_installatietijd', $actorId, ['article' => $articleId, 'van' => $current['minutes_hundredths'], 'naar' => $minutesHundredths]);

        return true;
    }

    /**
     * @param  array<string, array{parent_id: string|null, minutes: int|null}>  $categories
     */
    private static function ofCategory(?string $categoryId, array $categories): ?int
    {
        for ($current = $categoryId, $steps = 0; $current !== null && isset($categories[$current]) && $steps < self::MAX_STEPS; $steps++) {
            if ($categories[$current]['minutes'] !== null) {
                return $categories[$current]['minutes'];
            }
            $current = $categories[$current]['parent_id'];
        }

        return null;
    }

    /**
     * @return array<string, array{parent_id: string|null, minutes: int|null}>
     */
    private function categories(): array
    {
        $rows = [];
        foreach (Category::query()->select(['id', 'parent_id', 'install_minutes_hundredths'])->get() as $category) {
            $rows[$category->id] = ['parent_id' => $category->parent_id, 'minutes' => $category->install_minutes_hundredths];
        }

        return $rows;
    }
}
