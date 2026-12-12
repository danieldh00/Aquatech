<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\AutoProposals;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Brings the automatic proposals in line with the purchase proposal now (the scheduled run does the same every hour).
 */
final class RefreshProposalsController
{
    public function __invoke(Request $request, AutoProposals $proposals): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return new JsonResponse($proposals->refresh($actor->id));
    }
}
