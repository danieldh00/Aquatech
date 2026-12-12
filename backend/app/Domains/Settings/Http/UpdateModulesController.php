<?php

namespace App\Domains\Settings\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\Modules;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Switches modules on and off in one write and answers with the new state. The audit log lists what went on and off.
 */
final class UpdateModulesController
{
    public function __invoke(UpdateModulesRequest $request, Modules $modules, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $changes = $modules->update($request->flags());
        if ($changes['on'] !== [] || $changes['off'] !== []) {
            $audit->record('modules.updated', $actor->id, ['on' => implode(',', $changes['on']), 'off' => implode(',', $changes['off'])]);
        }

        return new JsonResponse(ModulesData::from($modules));
    }
}
