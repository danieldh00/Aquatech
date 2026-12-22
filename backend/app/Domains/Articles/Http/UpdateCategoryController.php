<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Category;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Renames, moves (within its level), reorders or switches off a category. Switching off leaves the articles where
 * they are; a category that is off cannot be chosen for an article.
 */
final class UpdateCategoryController
{
    public function __invoke(CategoryRequest $request, Category $category, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $category->forceFill([
            'name' => $request->name(),
            'parent_id' => $request->parent()->id ?? $category->parent_id,
            'sort' => $request->has('sort') ? $request->integer('sort') : $category->sort,
            'install_minutes_hundredths' => $request->exists('install_minutes_hundredths') ? $request->installMinutes() : $category->install_minutes_hundredths,
            'archived_at' => $request->has('archived') ? ($request->boolean('archived') ? ($category->archived_at ?? now()) : null) : $category->archived_at,
        ])->save();
        $audit->record('articles.category_updated', $actor->id, ['category' => $category->id, 'name' => $category->name]);

        return new JsonResponse(['id' => $category->id]);
    }
}
