<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\Modules;
use Illuminate\Http\JsonResponse;

/**
 * Beheer > Modules: every switch with its category, the module it is part of or needs, and its state.
 */
final class ShowModulesController
{
    public function __invoke(Modules $modules): JsonResponse
    {
        return new JsonResponse(ModulesData::from($modules));
    }
}
