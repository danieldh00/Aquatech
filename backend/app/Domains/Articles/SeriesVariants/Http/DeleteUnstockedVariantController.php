<?php

namespace App\Domains\Articles\SeriesVariants\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SeriesVariants\SeriesVariant;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * DELETE /api/articles/{article}/unstocked-variants/{variant} ("Toch voeren"): takes "Niet voeren" back.
 */
final class DeleteUnstockedVariantController
{
    public function __invoke(Request $request, Article $article, string $variant, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = SeriesVariant::query()->whereKey($variant)->where('group_id', $article->id)->whereNull('article_id')->firstOrFail();
        $found->delete();
        $audit->record('articles.variant_stocked', $actor->id, ['group' => $article->code, 'variant' => $found->name]);

        return response()->noContent();
    }
}
