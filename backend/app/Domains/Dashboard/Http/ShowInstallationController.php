<?php

namespace App\Domains\Dashboard\Http;

use App\Domains\Dashboard\InstallationOverview;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The start page "Installatie": GET /api/installation (each block checks its own right and module). */
final class ShowInstallationController
{
    public function __invoke(Request $request, InstallationOverview $overview): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse($overview->for($user), 200, ['Cache-Control' => 'no-store']);
    }
}
