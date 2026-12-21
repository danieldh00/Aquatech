<?php

namespace App\Domains\Backups\Pull\Http;

use App\Domains\Backups\Pull\BackupPullToken;
use Illuminate\Http\JsonResponse;

/** GET /api/admin/backups/pull-token: whether a pull API token is set and since when; never the token or its hash. */
final class ShowBackupPullTokenController
{
    public function __invoke(BackupPullToken $token): JsonResponse
    {
        return new JsonResponse($token->status(), 200, ['Cache-Control' => 'no-store']);
    }
}
