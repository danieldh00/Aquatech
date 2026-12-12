<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\CatalogueFeed;
use Illuminate\Http\JsonResponse;

/**
 * The whole webshop catalogue for the shop (ADR 0045).
 */
final class CatalogueController
{
    public function __invoke(CatalogueFeed $feed): JsonResponse
    {
        return new JsonResponse($feed->build(), 200, ['Cache-Control' => 'no-store']);
    }
}
