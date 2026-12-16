<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Related\RelatedLookupRun;
use Illuminate\Http\JsonResponse;

/**
 * The state of the "Past bij" AI round and how many articles still wait for a lookup.
 */
final class ShowRelatedLookupRunController
{
    public function __invoke(RelatedLookupRun $run): JsonResponse
    {
        return new JsonResponse($run->status(), 200, ['Cache-Control' => 'no-store']);
    }
}
