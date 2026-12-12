<?php

namespace App\Domains\Backups\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Backups\DriveError;
use App\Domains\Backups\DriveSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * PUT /api/admin/backups/drive: stores the settings of the Drive copy. The Google app (client id, secret) changes only
 * after disconnecting, as in the old app. The audit never holds the secret.
 */
final class UpdateDriveController
{
    public function __invoke(UpdateDriveRequest $request, DriveSettings $drive, AuditLog $audit): JsonResponse
    {
        $config = $request->config();
        $secret = $request->clientSecret();
        if ($config['redirect_uri'] !== '' && DriveSettings::cleanRedirect($config['redirect_uri']) === '') {
            throw ValidationException::withMessages(['redirect_uri' => 'De redirect URI moet een https-adres zijn dat eindigt op '.DriveSettings::CALLBACK_PATH.'.']);
        }
        $current = $drive->config();
        if ($drive->connected() && ($config['client_id'] !== $current['client_id'] || $secret !== null)) {
            throw new DriveError('connected', 'Verbreek eerst de verbinding om de Google-app te wijzigen.', 409);
        }
        $drive->saveConfig($config);
        if ($secret !== null) {
            $drive->setClientSecret($secret);
        }
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('backup_drive.ingesteld', $actor->id, ['enabled' => $config['enabled'], 'keep_days' => $config['keep_days'], 'secret_changed' => $secret !== null]);

        return new JsonResponse(['drive' => BackupsView::drive($drive)]);
    }
}
