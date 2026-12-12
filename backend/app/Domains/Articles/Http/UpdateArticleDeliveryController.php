<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/articles/{article}/delivery: sets the delivery rules and own lead time of an article (ADR 0083). A
 * sub-article without own rules follows its article group in the shop.
 */
final class UpdateArticleDeliveryController
{
    public function __invoke(UpdateArticleDeliveryRequest $request, Article $article, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $article->forceFill([
            'delivery_rules' => $request->deliveryRules(),
            'lead_days_min' => $request->leadDaysMin(),
            'lead_days_max' => $request->leadDaysMax(),
        ])->save();
        $audit->record('articles.delivery_updated', $actor->id, ['article' => $article->code, 'rules' => count($article->delivery_rules)]);

        return new JsonResponse(['data' => ArticleDeliveryData::of($article)]);
    }
}
