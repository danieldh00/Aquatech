<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\SeoSettings;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/seo: whether search engines may index the shop (ADR 0123).
 */
final class ShowSeoController
{
    public function __invoke(SeoSettings $seo): JsonResponse
    {
        return new JsonResponse(['seo' => ['indexing' => $seo->indexing()]]);
    }
}
