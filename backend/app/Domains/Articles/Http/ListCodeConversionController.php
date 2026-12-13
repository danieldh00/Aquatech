<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Conversion\CodeConversion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The proposals to give existing articles a speaking code (1000 articles without a kind per series, `after` continues behind the last code).
 */
final class ListCodeConversionController
{
    public function __invoke(Request $request, CodeConversion $conversion): JsonResponse
    {
        $request->validate(['after' => ['nullable', 'string', 'max:60']]);

        return new JsonResponse($conversion->proposals($request->string('after')->toString()), headers: ['Cache-Control' => 'no-store']);
    }
}
