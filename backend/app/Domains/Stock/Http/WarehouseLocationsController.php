<?php

namespace App\Domains\Stock\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Stock\WarehouseLocation;
use App\Domains\Stock\WarehouseLocations;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beheer > Locaties (Melding: TAK-0049): list, add, rename, delete and reorder the warehouse locations. Reading needs
 * `voorraad` (the article screen offers the codes); changing needs `beheer`.
 */
final class WarehouseLocationsController
{
    public function __construct(private readonly WarehouseLocations $locations, private readonly AuditLog $audit) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(['data' => $this->locations->list()]);
    }

    public function store(WarehouseLocationRequest $request): JsonResponse
    {
        $location = $this->locations->create($request->code());
        $this->audit->record('stock.location_created', $this->actor($request)->id, ['code' => $location->code]);

        return new JsonResponse(['data' => $this->locations->list()], 201);
    }

    public function update(WarehouseLocationRequest $request, string $location): JsonResponse
    {
        $found = WarehouseLocation::query()->findOrFail($location);
        $old = $found->code;
        $this->locations->rename($found, $request->code());
        $this->audit->record('stock.location_renamed', $this->actor($request)->id, ['from' => $old, 'to' => $request->code()]);

        return new JsonResponse(['data' => $this->locations->list()]);
    }

    public function destroy(Request $request, string $location): JsonResponse
    {
        $found = WarehouseLocation::query()->findOrFail($location);
        $this->locations->delete($found);
        $this->audit->record('stock.location_deleted', $this->actor($request)->id, ['code' => $found->code]);

        return new JsonResponse(['data' => $this->locations->list()]);
    }

    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['required', 'uuid']]);
        $raw = $validated['ids'];
        $ids = is_array($raw) ? array_values(array_filter($raw, is_string(...))) : [];
        $this->locations->reorder($ids);
        $this->audit->record('stock.locations_reordered', $this->actor($request)->id, ['count' => count($ids)]);

        return new JsonResponse(['data' => $this->locations->list()]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
