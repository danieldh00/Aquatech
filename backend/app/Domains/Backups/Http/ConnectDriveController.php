<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\DriveConnector;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/admin/backups/drive/connect: the address of the sign-in page of Google; the browser goes there and comes
 * back on the return page of the SPA.
 */
final class ConnectDriveController
{
    public function __invoke(Request $request, DriveConnector $connector): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse(['url' => $connector->authorizeUrl($user)]);
    }
}
