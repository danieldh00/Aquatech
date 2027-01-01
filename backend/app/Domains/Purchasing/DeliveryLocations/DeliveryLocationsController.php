<?php

namespace App\Domains\Purchasing\DeliveryLocations;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beheer > Bezorglocaties (Melding: TAK-0651). Every answer is the whole list, so the screen never shows two defaults.
 */
final class DeliveryLocationsController
{
    public function __construct(private readonly DeliveryLocations $locations, private readonly AuditLog $audit) {}

    public function index(): JsonResponse
    {
        return $this->list();
    }

    public function store(DeliveryLocationRequest $request): JsonResponse
    {
        $location = $this->locations->save(null, $request->values(), $request->boolean('is_default'));
        $this->record($request, 'purchasing.delivery_location_created', $location);

        return $this->list(201);
    }

    public function update(DeliveryLocationRequest $request, DeliveryLocation $location): JsonResponse
    {
        $this->record($request, 'purchasing.delivery_location_updated', $this->locations->save($location, $request->values(), $request->boolean('is_default')));

        return $this->list();
    }

    public function destroy(Request $request, DeliveryLocation $location): JsonResponse
    {
        $this->locations->archive($location);
        $this->record($request, 'purchasing.delivery_location_archived', $location);

        return $this->list();
    }

    private function list(int $status = 200): JsonResponse
    {
        return new JsonResponse(['locations' => array_map(static fn (DeliveryLocation $location): array => $location->view(), $this->locations->all())], $status);
    }

    private function record(Request $request, string $event, DeliveryLocation $location): void
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->audit->record($event, $actor->id, ['location' => $location->name, 'extra_work_days' => $location->extra_work_days]);
    }
}
