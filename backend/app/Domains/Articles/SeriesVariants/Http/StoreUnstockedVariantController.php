<?php

namespace App\Domains\Articles\SeriesVariants\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SeriesVariants\SeriesVariant;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/articles/{article}/unstocked-variants ("Niet voeren"): this variant is not reported again for this main product.
 */
final class StoreUnstockedVariantController
{
    public function __invoke(SeriesVariantRequest $request, Article $article, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $name = $request->name();
        // Twice the same: the unique index keeps one.
        SeriesVariant::query()->insertOrIgnore(['id' => (new SeriesVariant)->newUniqueId(), 'tenant_id' => $article->tenant_id, 'group_id' => $article->id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        $variant = SeriesVariant::query()->select(['id', 'name'])->where('group_id', $article->id)->whereNull('article_id')->whereRaw('lower(name) = ?', [mb_strtolower($name)])->firstOrFail();
        $audit->record('articles.variant_unstocked', $actor->id, ['group' => $article->code, 'variant' => $name]);

        return new JsonResponse(['id' => $variant->id, 'name' => $variant->name], 201);
    }
}
