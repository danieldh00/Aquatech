<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Stock\Freight\FreightSetup;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Saves the freight setting (right `instellingen`, as in the old application). Existing rules keep their unit key; a rule
 * whose unit is gone falls back to the default percentage with a warning.
 */
final class UpdateFreightSettingsController
{
    public function __invoke(FreightSettingsRequest $request, FreightSetup $setup, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $units = $request->units();
        $setup->save($request->defaultPct(), $units);
        $audit->record('freight.settings_updated', $actor->id, ['default_pct' => $request->defaultPct(), 'units' => count($units)]);

        return new JsonResponse($setup->view());
    }
}
