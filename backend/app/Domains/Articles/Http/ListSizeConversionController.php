<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Conversion\SizeConversion;
use Illuminate\Http\JsonResponse;

/**
 * Preview of the one-time conversion of sizes to "<diameter> x <thread>" (Melding: TAK-0141): old and new text per article.
 */
final class ListSizeConversionController
{
    public function __invoke(SizeConversion $conversion): JsonResponse
    {
        return new JsonResponse($conversion->preview(), headers: ['Cache-Control' => 'no-store']);
    }
}
