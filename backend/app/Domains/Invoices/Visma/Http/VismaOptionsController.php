<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Invoices\Visma\VismaSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Articles and payment terms of Visma, to choose from.
 */
final class VismaOptionsController
{
    public function __invoke(Request $request, VismaSync $sync): JsonResponse
    {
        return new JsonResponse($sync->options(Origin::of($request)));
    }
}
