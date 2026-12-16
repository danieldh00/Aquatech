<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/articles/{article}/shipping: sets the shipping data per unit of an article (Melding: TAK-0035). The weight
 * of the base unit goes to the article's own weight, so there is one truth.
 */
final class UpdateArticleShippingController
{
    public function __invoke(UpdateArticleShippingRequest $request, Article $article, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $input = $request->specs();
        $fields = ['shipping_specs' => $input['specs']];
        if ($input['has_base']) {
            $fields['weight_grams'] = $input['base_weight'];
        }
        $article->forceFill($fields)->save();
        $audit->record('articles.shipping_updated', $actor->id, ['article' => $article->code, 'units' => count($input['specs'])]);

        return new JsonResponse(['data' => ArticleShippingData::of($article)]);
    }
}
