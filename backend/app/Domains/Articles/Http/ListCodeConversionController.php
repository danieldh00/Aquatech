<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Conversion\CodeConversion;
use Illuminate\Http\JsonResponse;

/**
 * The proposals to give existing articles a speaking code (the first 1000 articles without a kind).
 */
final class ListCodeConversionController
{
    public function __invoke(CodeConversion $conversion): JsonResponse
    {
        return new JsonResponse($conversion->proposals(), headers: ['Cache-Control' => 'no-store']);
    }
}
