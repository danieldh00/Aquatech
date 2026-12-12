<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Orderpick\Dpd\DpdSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/admin/dpd: stores the DPD connection. The audit never holds the password.
 */
final class UpdateDpdController
{
    public function __invoke(UpdateDpdRequest $request, DpdSettings $settings, AuditLog $audit): JsonResponse
    {
        $password = $request->password();
        $settings->save($request->config(), $password);
        /** @var User $actor */
        $actor = $request->user();
        $config = $settings->config();
        $audit->record('dpd.updated', $actor->id, ['enabled' => $config['enabled'], 'test' => $config['test'], 'password_changed' => $password !== null && $password !== '']);

        return new JsonResponse(['dpd' => $settings->view()]);
    }
}
