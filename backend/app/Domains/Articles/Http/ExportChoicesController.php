<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Transfer\ArticleExtras;
use Illuminate\Http\JsonResponse;

/**
 * The brands to choose from for the article export: those of Beheer and the ones in use on articles.
 */
final class ExportChoicesController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['brands' => array_values(ArticleExtras::brands())]);
    }
}
