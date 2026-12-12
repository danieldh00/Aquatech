<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Kind;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a brand that no kind or article uses; otherwise it is archived instead.
 */
final class DeleteBrandController
{
    public function __invoke(Request $request, Brand $brand, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (Kind::query()->where('main_group_id', $brand->id)->exists() || Article::query()->where('main_group_id', $brand->id)->exists()) {
            throw ValidationException::withMessages(['brand' => [ArticleText::get('brand_in_use')]]);
        }
        $brand->delete();
        $audit->record('articles.brand_deleted', $actor->id, ['code' => $brand->code]);

        return new Response(status: 204);
    }
}
