<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Installation\ArticleFacts;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/quotes/article-facts: price for this customer and kind of quote, installation time and main category of the
 * articles on a quote. The editor uses it for "Prijzen opnieuw berekenen" (another kind or customer) and "Voorstel indelen".
 */
final class ArticleFactsController
{
    public function __invoke(ArticleFactsRequest $request, ArticleFacts $facts): JsonResponse
    {
        return new JsonResponse(['data' => array_values($facts->of($request->articleIds(), $request->customerId(), $request->withSurcharge()))]);
    }
}
