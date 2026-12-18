<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Conversion\CodeConversion;
use Illuminate\Http\JsonResponse;

/**
 * The proposals to give existing articles a speaking code (1000 articles without a kind per series, `after` continues behind the last code).
 */
final class ListCodeConversionController
{
    public function __invoke(ListCodeConversionRequest $request, CodeConversion $conversion): JsonResponse
    {

        return new JsonResponse($conversion->proposals($request->string('after')->toString()), headers: ['Cache-Control' => 'no-store']);
    }
}
