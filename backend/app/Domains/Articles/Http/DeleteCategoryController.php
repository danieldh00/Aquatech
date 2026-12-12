<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Category;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Deletes an empty category. One with articles or categories below it stays: switch it off instead.
 */
final class DeleteCategoryController
{
    public function __invoke(Request $request, Category $category, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (Article::query()->where('category_id', $category->id)->exists() || Category::query()->where('parent_id', $category->id)->exists()) {
            throw ValidationException::withMessages(['category' => [ArticleText::get('category_in_use')]]);
        }
        $category->delete();
        $audit->record('articles.category_deleted', $actor->id, ['category' => $category->id, 'name' => $category->name]);

        return new Response(status: 204);
    }
}
