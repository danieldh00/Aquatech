<?php

namespace App\Domains\Articles\SubItems;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCode;
use Illuminate\Support\Str;

/**
 * Moves articles in and out of an article group and keeps the order of its sub-articles (Melding: TAK-0081). The
 * articles keep id, code, stock, prices, suppliers and history; only the group, the option value and the category
 * (a sub-article follows its group) change. The option list of the group is kept in step with its sub-articles.
 */
final class SubItemLinks
{
    /**
     * Puts the articles under the group, after the sub-articles it already has, in the order given. `$values` has one
     * option value per article id. Does not check eligibility (the request did).
     *
     * @param  list<Article>  $articles
     * @param  array<string, string>  $values
     */
    public function attach(Article $group, array $articles, string $attribute, array $values): void
    {
        $sort = $this->lastSort($group);
        foreach ($articles as $article) {
            $article->forceFill([
                'group_id' => $group->id,
                'sub_values' => [$attribute => $values[$article->id]],
                'category_id' => $group->category_id,
                'sub_sort' => ++$sort,
            ])->save();
            $this->addValue($group, $attribute, $values[$article->id]);
        }
        $group->save();
    }

    /**
     * Makes a sub-article a loose article again, or moves it to another group with a new option value. The article
     * keeps everything else.
     */
    public function regroup(Article $sub, ?Article $target, string $attribute = '', string $value = ''): void
    {
        $old = $sub->articleGroup;
        $oldValues = $sub->sub_values;
        if ($target === null) {
            $sub->forceFill(['group_id' => null, 'sub_values' => [], 'sub_sort' => 0])->save();
        } else {
            $sub->forceFill([
                'group_id' => $target->id,
                'sub_values' => [$attribute => $value],
                'category_id' => $target->category_id,
                'sub_sort' => $this->lastSort($target) + 1,
            ])->save();
            $this->addValue($target, $attribute, $value);
            $target->save();
        }
        if ($old !== null) {
            foreach ($oldValues as $name => $oldValue) {
                $this->removeValue($old, (string) $name, (string) $oldValue);
            }
            $old->save();
        }
    }

    /**
     * Saves the order of the sub-articles: the listed ids get 1, 2, 3 …; a sub-article that is not listed follows them.
     *
     * @param  list<string>  $ids
     */
    public function reorder(Article $group, array $ids): void
    {
        $position = 0;
        foreach ($ids as $id) {
            Article::query()->where('group_id', $group->id)->whereKey($id)->update(['sub_sort' => ++$position]);
        }
        Article::query()->where('group_id', $group->id)->whereNotIn('id', $ids)->update(['sub_sort' => $position + 1]);
    }

    /**
     * Puts a new sub-article directly below another one in the display order of the group (TAK-0137); the others keep
     * their order and everything is numbered 1, 2, 3 … again.
     */
    public function placeAfter(Article $group, Article $new, Article $original): void
    {
        $siblings = Article::query()->where('group_id', $group->id)->whereKeyNot($new->id)->get(['id', 'code', 'sub_sort'])->values()->all();
        $position = 0;
        foreach (self::ordered(array_values($siblings)) as $sibling) {
            Article::query()->whereKey($sibling->id)->update(['sub_sort' => ++$position]);
            if ($sibling->id === $original->id) {
                Article::query()->whereKey($new->id)->update(['sub_sort' => ++$position]);
            }
        }
    }

    /**
     * Sub-articles in display order: the saved order first, then small to large by code.
     *
     * @param  list<Article>  $subs
     * @return list<Article>
     */
    public static function ordered(array $subs): array
    {
        usort($subs, static function (Article $left, Article $right): int {
            $leftSort = $left->sub_sort === 0 ? PHP_INT_MAX : $left->sub_sort;
            $rightSort = $right->sub_sort === 0 ? PHP_INT_MAX : $right->sub_sort;

            return $leftSort <=> $rightSort ?: ArticleCode::compare($left->code, $right->code);
        });

        return $subs;
    }

    /** A value that is free among the sub-articles of the group for this option, compared without case. */
    public function valueTaken(Article $group, string $attribute, string $value, ?string $exceptId = null): bool
    {
        foreach (Article::query()->select(['id', 'sub_values'])->where('group_id', $group->id)->get() as $sub) {
            if ($sub->id !== $exceptId && Str::lower((string) ($sub->sub_values[$attribute] ?? '')) === Str::lower($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The last sort number of the group. A group from before the order existed has sub-articles that are all unset (0);
     * those are numbered first, small to large by code, so what is added later really comes after them.
     */
    private function lastSort(Article $group): int
    {
        $subs = Article::query()->where('group_id', $group->id)->get(['id', 'code', 'sub_sort'])->values()->all();
        $position = 0;
        foreach ($subs as $sub) {
            $position = max($position, $sub->sub_sort);
        }
        foreach (self::ordered(array_values($subs)) as $sub) {
            if ($sub->sub_sort === 0) {
                Article::query()->whereKey($sub->id)->update(['sub_sort' => ++$position]);
            }
        }

        return $position;
    }

    /** Adds a value to the option of that name (the option itself too when the group has none of that name). */
    private function addValue(Article $group, string $attribute, string $value): void
    {
        $options = [];
        $found = false;
        foreach ((array) $group->options as $option) {
            if ($option['name'] === $attribute) {
                $found = true;
                $option['values'] = array_values(array_unique([...$option['values'], $value]));
            }
            $options[] = $option;
        }
        if (! $found) {
            $options[] = ['name' => $attribute, 'values' => [$value]];
        }
        $group->options = $options;
    }

    /** Removes a value from the option of that name; the option stays, also when it has no value left. */
    private function removeValue(Article $group, string $attribute, string $value): void
    {
        $options = [];
        foreach ((array) $group->options as $option) {
            if ($option['name'] === $attribute) {
                $option['values'] = array_values(array_filter($option['values'], static fn ($existing): bool => $existing !== $value));
            }
            $options[] = $option;
        }
        $group->options = $options;
    }
}
