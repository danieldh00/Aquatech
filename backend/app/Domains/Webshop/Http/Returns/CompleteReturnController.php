<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Returns\ReturnData;
use App\Domains\Webshop\Returns\Returns;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Completes an approved return: the goods are in. `restock` books them back on stock; `refund_cents` (optional) gives
 * that amount of the online payment back in the same step.
 */
final class CompleteReturnController
{
    public function __invoke(CompleteReturnRequest $request, string $return, Returns $returns): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $completed = $returns->complete($return, $request->boolean('restock'), $request->integer('refund_cents'), $actor);

        return new JsonResponse(['return' => ReturnData::forStaff($completed)]);
    }
}
