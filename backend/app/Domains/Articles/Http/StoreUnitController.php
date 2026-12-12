<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Unit;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Adds a unit to choose from.
 */
final class StoreUnitController
{
    public function __invoke(StoreUnitRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $unit = Unit::query()->create(['name' => $request->name()]);
        $audit->record('articles.unit_created', $actor->id, ['unit' => $unit->name]);

        return new JsonResponse(['id' => $unit->id, 'name' => $unit->name], 201);
    }
}
