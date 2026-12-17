<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\PriceProposals;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Price proposals (Melding: TAK-0165): GET the list "Prijzen na te kijken", POST accept (Overnemen) and dismiss
 * (Negeren) for a selection. Ids of another organisation or without an open proposal are skipped silently: the answer
 * counts what changed.
 */
final class PriceProposalsController
{
    public function index(PriceProposals $proposals): JsonResponse
    {
        $list = $proposals->rows();

        return new JsonResponse(['data' => $list['rows'], 'truncated' => $list['truncated']], 200, ['Cache-Control' => 'no-store']);
    }

    public function accept(PriceProposalsRequest $request, PriceProposals $proposals): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return new JsonResponse(['changed' => $proposals->accept($request->ids(), $actor->id)]);
    }

    public function dismiss(PriceProposalsRequest $request, PriceProposals $proposals): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return new JsonResponse(['changed' => $proposals->dismiss($request->ids(), $actor->id)]);
    }
}
