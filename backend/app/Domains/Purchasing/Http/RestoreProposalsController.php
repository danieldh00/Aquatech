<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\AutoProposals;
use Illuminate\Http\JsonResponse;

/**
 * Removes dismissals: the articles come back with the next refresh.
 */
final class RestoreProposalsController
{
    public function __invoke(IdListRequest $request, AutoProposals $proposals): JsonResponse
    {
        return new JsonResponse(['restored' => $proposals->restore($request->ids('article_ids') ?? [])]);
    }
}
