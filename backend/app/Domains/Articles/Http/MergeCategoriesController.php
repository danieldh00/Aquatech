<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Categories\CategoryMerge;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Merges categories into one target category (Melding: TAK-0195): the articles move along, subcategories move under the
 * target, the merged categories are deleted and their shop addresses redirect to the target. Cannot be undone.
 */
final class MergeCategoriesController
{
    public function __invoke(MergeCategoriesRequest $request, CategoryMerge $merge, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $plan = $merge->plan($request->ids(), $request->targetId());
        $merge->apply($plan);
        $audit->record('articles.categories_merged', $actor->id, [
            'target' => $plan['target']->name,
            'removed' => implode(', ', array_map(static fn ($category): string => $category->name, $plan['removed'])),
            'groups' => $plan['groups'],
            'articles' => $plan['articles'],
        ]);

        return new JsonResponse(['removed' => count($plan['removed']), 'groups' => $plan['groups'], 'articles' => $plan['articles'], 'target' => $plan['target']->name]);
    }
}
