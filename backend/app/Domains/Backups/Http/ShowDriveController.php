<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\DriveSettings;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/admin/backups/drive: the Google Drive connection, its settings and the log. Never the secret or a token.
 */
final class ShowDriveController
{
    public function __invoke(DriveSettings $drive): JsonResponse
    {
        return new JsonResponse(['drive' => BackupsView::drive($drive)]);
    }
}
