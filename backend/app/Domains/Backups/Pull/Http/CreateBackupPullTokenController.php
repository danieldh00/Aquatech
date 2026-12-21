<?php

namespace App\Domains\Backups\Pull\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Backups\Pull\BackupPullToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/admin/backups/pull-token: makes a new token for the restore test on the Proxmox and replaces the old one
 * at once (ADR 0165). The answer is the only time the token is shown; the audit line never holds it.
 */
final class CreateBackupPullTokenController
{
    public function __invoke(Request $request, BackupPullToken $token, AuditLog $audit): JsonResponse
    {
        $replaced = $token->status()['set'];
        $value = $token->generate();
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('backup_pull_token', $actor->id, ['vervangen' => $replaced]);

        return new JsonResponse(['token' => $value, ...$token->status()], 201, ['Cache-Control' => 'no-store']);
    }
}
