<?php

namespace App\Domains\Articles;

/**
 * A category and every category below it, as ids: the filter of the count sheet, the count and the bulk booking.
 */
final class CategoryScope
{
    /**
     * @param  list<string>  $categoryIds  chosen categories; empty = no limit (null comes back)
     * @return list<string>|null
     */
    public static function withChildren(array $categoryIds): ?array
    {
        if ($categoryIds === []) {
            return null;
        }
        $children = [];
        foreach (Category::query()->get(['id', 'parent_id']) as $category) {
            $children[(string) $category->parent_id][] = $category->id;
        }
        $ids = [];
        $queue = $categoryIds;
        while ($queue !== []) {
            $id = array_pop($queue);
            if (isset($ids[$id])) {
                continue;
            }
            $ids[$id] = true;
            array_push($queue, ...($children[$id] ?? []));
        }

        return array_keys($ids);
    }
}
