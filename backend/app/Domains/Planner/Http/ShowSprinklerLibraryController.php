<?php

namespace App\Domains\Planner\Http;

use App\Domains\Planner\SprinklerLibrary;
use Illuminate\Http\JsonResponse;

/**
 * The own sprinkler rows of the organisation (the standard is in the planner core): for the planner and Beheer.
 */
final class ShowSprinklerLibraryController
{
    public function __invoke(SprinklerLibrary $library): JsonResponse
    {
        return new JsonResponse($library->get(), 200, ['Cache-Control' => 'no-store']);
    }
}
