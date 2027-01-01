<?php

namespace App\Domains\Articles\SubItems;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCode;
use App\Domains\Articles\ArticleText;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Moves articles in and out of an article group and keeps the order of its sub-articles (Melding: TAK-0081). The
 * articles keep id, code, stock, prices, suppliers and history; only the group, the option value and the category
 * (a sub-article follows its group) change. The option list of the group is kept in step with its sub-articles.
 */
final class SubItemLinks
{
    /** The option name when a group has none: the shop always shows the heading "Variant" (TAK-0157), the name is internal. */
    public const string DEFAULT_ATTRIBUTE = 'Variant';

    /** What has to be the same under the lock as when the request was checked. */
    private const array CHECKED = ['group_id', 'is_group', 'archived_at', 'unit', 'vat_rate', 'revenue_group', 'sub_values'];

    /** The option name the values of this group are kept under: its first option, otherwise "Variant". */
    public static function attributeOf(Article $group): string
    {
        $first = $group->options[0]['name'] ?? '';

        return $first !== '' ? $first : self::DEFAULT_ATTRIBUTE;
    }

    /**
     * Changes the option value of one sub-article (TAK-0157). A sub-article keeps one value: under its first option, else
     * under the option of the group. The group's value list follows: the new value comes in, an old one goes when no other
     * sub-article uses it.
     */
    public function setValue(Article $group, Article $sub, string $value): void
    {
        $old = (array) $sub->sub_values;
        $attribute = array_key_first($old) ?? self::attributeOf($group);
        $sub->forceFill(['sub_values' => [$attribute => $value]])->save();
        $this->addValue($group, $attribute, $value);
        foreach ($old as $name => $oldValue) {
            // A case-only edit ("x" to "X") also drops the old spelling: the saved sub-article itself matches case-insensitively.
            $caseOnly = (string) $oldValue !== $value && Str::lower((string) $oldValue) === Str::lower($value);
            if ($caseOnly || ! $this->inUse($group, (string) $name, (string) $oldValue)) {
                $this->removeValue($group, (string) $name, (string) $oldValue);
            }
        }
        $group->save();
    }

    /** Whether a sub-article of the group still has this value for the option. */
    private function inUse(Article $group, string $attribute, string $value): bool
    {
        foreach (Article::query()->select(['id', 'sub_values'])->where('group_id', $group->id)->get() as $sub) {
            if (Str::lower((string) ($sub->sub_values[$attribute] ?? '')) === Str::lower($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Puts the articles under the group, after the sub-articles it already has, in the order given. `$values` has one
     * option value per article id. An article that comes from another group leaves that one. Does not check eligibility
     * (the request did).
     *
     * @param  list<Article>  $articles
     * @param  array<string, string>  $values
     */
    public function attach(Article $group, array $articles, string $attribute, array $values): void
    {
        $inheritance = new SubItemInheritance;
        $sort = $this->lastSort($group);
        $moved = [];
        foreach ($articles as $article) {
            $moved[] = [$article, $article->group_id, $article->sub_values];
            $article->forceFill([
                'group_id' => $group->id,
                'sub_values' => [$attribute => $values[$article->id]],
                'category_id' => $group->category_id,
                'sub_sort' => ++$sort,
            ])->save();
            $this->addValue($group, $attribute, $values[$article->id]);
            // An article without webshop text gets the group's; its own stay (TAK-0159).
            $inheritance->apply($group, $article, true);
        }
        $group->save();
        $this->leave($moved, $group->id);
    }

    /**
     * Locks the groups and then the articles until the end of the transaction. Refuses when someone changed one of them, or took one of
     * the values, after the request was checked.
     *
     * @param  list<Article>  $articles
     * @param  array<string, string>  $values
     */
    public function lock(array $articles, ?Article $group = null, string $attribute = '', array $values = []): void
    {
        $sources = array_map(static fn (Article $article): ?string => $article->group_id, $articles);
        $now = [];
        // Groups first and in one fixed order, like the other screens, so two requests never wait for each other.
        foreach ([array_filter([$group?->id, ...$sources]), array_map(static fn (Article $article): string => $article->id, $articles)] as $ids) {
            foreach (Article::query()->whereIn('id', array_values(array_unique($ids)))->orderBy('id')->lockForUpdate()->get() as $locked) {
                $now[$locked->id] = $locked;
            }
        }
        $changed = array_any([...$articles, ...array_filter([$group])], static function (Article $checked) use ($now): bool {
            $locked = $now[$checked->id] ?? null;

            return $locked === null || $locked->only(self::CHECKED) != $checked->only(self::CHECKED);
        });
        $taken = $group === null ? [] : $this->takenValues($group, $attribute);
        if ($changed || array_any($values, static fn (string $value): bool => isset($taken[Str::lower($value)]))) {
            throw ValidationException::withMessages(['ids' => ArticleText::get('move_changed')]);
        }
        $group?->refresh();
    }

    /**
     * What stays behind when articles went from other groups to this one: an old group loses the values that none of its
     * sub-articles uses any more, and an article keeps the pictures it showed.
     *
     * @param  list<array{Article, string|null, array<string, string>}>  $moved  article, old group and old values
     */
    public function leave(array $moved, string $toGroupId): void
    {
        $inheritance = new SubItemInheritance;
        $byGroup = [];
        foreach ($moved as [$sub, $from, $values]) {
            if ($from !== null) {
                $byGroup[$from][] = [$sub, $values];
            }
        }
        foreach ($byGroup as $from => $subs) {
            $old = Article::query()->findOrFail($from);
            $used = [];
            foreach ($subs as [$sub, $values]) {
                foreach ($values as $name => $value) {
                    $used[$name] ??= $this->takenValues($old, (string) $name);
                    if (! isset($used[$name][Str::lower((string) $value)])) {
                        $this->removeValue($old, (string) $name, (string) $value);
                    }
                }
                $inheritance->keepImages($old->id, $toGroupId, $sub);
            }
            $old->save();
        }
    }

    /**
     * For the audit log: which articles leave which groups; empty when they are all loose. Read before they move.
     *
     * @param  list<Article>  $articles
     * @return array{}|array{moved: string, from: string}
     */
    public function movedCodes(array $articles): array
    {
        $moving = array_filter($articles, static fn (Article $article): bool => $article->group_id !== null);
        if ($moving === []) {
            return [];
        }
        $from = Article::query()->whereIn('id', array_values(array_unique(array_map(static fn (Article $article): string => (string) $article->group_id, $moving))))->orderBy('code')->get(['code'])->map(static fn (Article $group): string => $group->code)->all();

        return ['moved' => implode(', ', array_map(static fn (Article $article): string => $article->code, $moving)), 'from' => implode(', ', $from)];
    }

    /**
     * The values that the sub-articles of the group have for this option, in lower case.
     *
     * @return array<string, true>
     */
    public function takenValues(Article $group, string $attribute): array
    {
        $taken = [];
        foreach (Article::query()->select(['id', 'sub_values'])->where('group_id', $group->id)->get() as $sub) {
            $taken[Str::lower((string) ($sub->sub_values[$attribute] ?? ''))] = true;
        }

        return $taken;
    }

    /**
     * Merges article groups into one (Melding: TAK-0194): every sub-article hangs under `$keep`, in the order given and
     * with the option value given (the groups' own value lists follow). A sub-article from another group takes the
     * category of `$keep` and, where it has none of its own, the webshop text of `$keep`; id, code, stock,
     * prices and history stay. The other groups end up without sub-articles and are archived. Does not check
     * eligibility (the request did).
     *
     * @param  list<Article>  $others  the groups that disappear
     * @param  list<Article>  $ordered  all sub-articles of all groups, in the new order
     * @param  array<string, string>  $values  one option value per sub-article id
     */
    public function mergeGroups(Article $keep, array $others, array $ordered, array $values): void
    {
        $attribute = self::attributeOf($keep);
        $inheritance = new SubItemInheritance;
        foreach ($ordered as $position => $sub) {
            $from = $sub->group_id;
            $moved = $from !== $keep->id;
            $sub->forceFill(['sub_sort' => $position + 1]);
            if ($moved) {
                $sub->forceFill(['group_id' => $keep->id, 'category_id' => $keep->category_id]);
            }
            if ($moved || ($sub->sub_values[$attribute] ?? null) !== $values[$sub->id]) {
                $sub->forceFill(['sub_values' => [$attribute => $values[$sub->id]]]);
            }
            $sub->save();
            if ($moved) {
                $inheritance->apply($keep, $sub, true);
                if ($from !== null) {
                    $inheritance->keepImages($from, $keep->id, $sub);
                }
            }
        }
        $keep->options = $this->withValues((array) $keep->options, $attribute, array_values(array_unique(array_map(static fn (Article $sub): string => $values[$sub->id], $ordered))));
        $keep->save();
        $now = now();
        foreach ($others as $other) {
            $other->forceFill(['options' => $this->withValues((array) $other->options, self::attributeOf($other), []), 'archived_at' => $now])->save();
        }
    }

    /**
     * The options with the value list of the option of that name replaced (the option is added when the group has none
     * of that name).
     *
     * @param  array<int, array{name: string, values: list<string>}>  $options
     * @param  list<string>  $values
     * @return list<array{name: string, values: list<string>}>
     */
    private function withValues(array $options, string $attribute, array $values): array
    {
        $result = [];
        $found = false;
        foreach ($options as $option) {
            if ($option['name'] === $attribute) {
                $found = true;
                $option['values'] = $values;
            }
            $result[] = $option;
        }
        if (! $found) {
            $result[] = ['name' => $attribute, 'values' => $values];
        }

        return $result;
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
                if (! $this->inUse($old, (string) $name, (string) $oldValue)) {
                    $this->removeValue($old, (string) $name, (string) $oldValue);
                }
            }
            (new SubItemInheritance)->keepImages($old->id, $target?->id, $sub);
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

    /**
     * The options of the group with the value of a new sub-article added.
     *
     * @return list<array{name: string, values: list<string>}>
     */
    public function optionsWith(Article $group, string $attribute, string $value): array
    {
        $copy = clone $group;
        $this->addValue($copy, $attribute, $value);

        return $copy->options;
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
