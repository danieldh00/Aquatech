<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Categories\CategoryMerge;
use App\Domains\Articles\Category;
use Illuminate\Http\JsonResponse;

/**
 * What merging categories into a target would do, without doing it (Melding: TAK-0195): the categories that disappear,
 * the subcategories that move under the target, how many main products and articles move and how many rules go.
 */
final class PreviewCategoryMergeController
{
    public function __invoke(MergeCategoriesRequest $request, CategoryMerge $merge): JsonResponse
    {
        $plan = $merge->plan($request->ids(), $request->targetId());
        $name = static fn (Category $category): array => ['id' => $category->id, 'name' => $category->name];

        return new JsonResponse([
            'target' => $name($plan['target']),
            'removed' => array_map($name, $plan['removed']),
            'moved' => array_map(static fn (array $row): array => $name($row['category']), $plan['moved']),
            'groups' => $plan['groups'],
            'articles' => $plan['articles'],
            'rules' => $plan['rules'],
        ]);
    }
}
