<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\ShopArticleTerms;
use App\Domains\Webshop\WholesaleTerms;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Saves the webshop terms of an article (one row per article, made on the first save).
 */
final class UpdateArticleTermsController
{
    public function __invoke(UpdateArticleTermsRequest $request, string $article, ArticleDirectory $articles, AuditLog $audit): JsonResponse
    {
        $code = $articles->codeOf($article);
        if ($code === null) {
            return new JsonResponse(['message' => __('webshop.article_not_found'), 'code' => 'not_found'], 404);
        }
        /** @var User $actor */
        $actor = $request->user();
        $promo = $request->promo();
        $packSize = $request->integer('pack_size');
        $terms = ArticleTermsData::find($article) ?? new ShopArticleTerms;
        $terms->forceFill([
            'article_id' => $article,
            'published' => $request->boolean('published'),
            'promo_kind' => $promo['kind'] ?? null,
            'promo_value' => $promo['value'] ?? null,
            'promo_from' => $promo['from'] ?? null,
            'promo_until' => $promo['until'] ?? null,
            'pack_size' => $packSize,
            'min_qty' => (new WholesaleTerms($packSize, $request->integer('min_qty'), []))->minimum(),
            'price_tiers' => $request->tiers(),
        ])->save();
        $audit->record('webshop.article_terms_updated', $actor->id, [
            'article' => $code, 'published' => $terms->published, 'promo_kind' => $terms->promo_kind, 'promo_value' => $terms->promo_value,
        ]);

        return new JsonResponse(ArticleTermsData::make($article, $terms));
    }
}
