<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Category;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Adds a category: a main category, or one level below the chosen parent.
 */
final class StoreCategoryController
{
    public function __invoke(CategoryRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $parent = $request->parent();

        $category = new Category;
        $category->forceFill([
            'name' => $request->name(),
            'parent_id' => $parent?->id,
            'level' => $parent === null ? 1 : $parent->level + 1,
            'sort' => $request->integer('sort'),
            'install_minutes_hundredths' => $request->installMinutes(),
        ])->save();
        $audit->record('articles.category_created', $actor->id, ['category' => $category->id, 'name' => $category->name]);

        return new JsonResponse(['id' => $category->id], 201);
    }
}
