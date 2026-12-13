<?php

namespace App\Domains\Auth\Http;

use App\Domains\Auth\OwnerSetup;
use Illuminate\Http\JsonResponse;

/**
 * Tells the sign-in page whether the first-start screen is available: only while no account exists and the
 * server has a setup code. Reveals nothing else.
 */
final class ShowSetupController
{
    public function __invoke(OwnerSetup $setup): JsonResponse
    {
        return response()->json(['data' => ['open' => $setup->isOpen() && $setup->codeConfigured()]]);
    }
}
