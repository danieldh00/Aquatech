<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Specs\SpecLookupRun;
use Illuminate\Http\JsonResponse;

/**
 * The state of the bulk lookup round and how many articles still wait for a lookup.
 */
final class ShowSpecLookupRunController
{
    public function __invoke(SpecLookupRun $run): JsonResponse
    {
        return new JsonResponse($run->status(), 200, ['Cache-Control' => 'no-store']);
    }
}
