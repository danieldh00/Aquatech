<?php

namespace App\Domains\Backups\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Backups\DriveSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/admin/backups/check: stores the schedule of the check of the Drive copy.
 */
final class UpdateCheckController
{
    public function __invoke(UpdateCheckRequest $request, DriveSettings $drive, AuditLog $audit): JsonResponse
    {
        $schedule = $request->schedule();
        $drive->saveCheck($schedule);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('backup_controle.ingesteld', $actor->id, $schedule);

        return new JsonResponse(['check' => BackupsView::check($drive)]);
    }
}
