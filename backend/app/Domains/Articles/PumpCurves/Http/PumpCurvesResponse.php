<?php

namespace App\Domains\Articles\PumpCurves\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\PumpCurves\PumpCurves;
use Illuminate\Http\JsonResponse;

/**
 * The block "Pompcurve" of an article; without rows when its category does not have the switch on.
 */
final class PumpCurvesResponse
{
    public static function make(Article $article, PumpCurves $curves): JsonResponse
    {
        $on = $curves->isOn($article);

        return new JsonResponse(['on' => $on, 'rows' => $on ? $curves->rows($article) : []]);
    }
}
