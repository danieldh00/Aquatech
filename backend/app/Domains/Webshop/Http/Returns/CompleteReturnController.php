<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Returns\ReturnData;
use App\Domains\Webshop\Returns\Returns;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Completes an approved return: the goods are in. `restock` books them back on stock; `refund_cents` (optional) gives
 * that amount of the online payment back in the same step.
 */
final class CompleteReturnController
{
    public function __invoke(Request $request, string $return, Returns $returns): JsonResponse
    {
        $request->validate([
            'restock' => ['required', 'boolean'],
            'refund_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $completed = $returns->complete($return, $request->boolean('restock'), $request->integer('refund_cents'), $actor);

        return new JsonResponse(['return' => ReturnData::of($completed)]);
    }
}
