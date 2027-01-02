<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Purchasing\Http\OrderData;
use App\Domains\Purchasing\PurchaseOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The parcels of a purchase order and the personal link of its supplier, for staff (Melding: TAK-0649, TAK-0650). Every
 * answer is the whole order.
 */
final class ParcelsController
{
    public function __construct(private readonly Parcels $parcels, private readonly SupplierLinks $links, private readonly OrderData $data) {}

    public function store(ParcelRequest $request, PurchaseOrder $order): JsonResponse
    {
        return new JsonResponse($this->data->detail($this->parcels->save($order, null, $request->parcel(), $this->actor($request))), 201);
    }

    public function update(ParcelRequest $request, PurchaseOrder $order, Parcel $parcel): JsonResponse
    {
        return new JsonResponse($this->data->detail($this->parcels->save($order, $parcel, $request->parcel(), $this->actor($request))));
    }

    public function destroy(Request $request, PurchaseOrder $order, Parcel $parcel): JsonResponse
    {
        return new JsonResponse($this->data->detail($this->parcels->delete($order, $parcel, $this->actor($request))));
    }

    /** A new link for the supplier; the one before stops working. */
    public function renewLink(Request $request, PurchaseOrder $order): JsonResponse
    {
        return new JsonResponse($this->data->detail($this->links->renew($order, $this->actor($request))));
    }

    public function withdrawLink(Request $request, PurchaseOrder $order): JsonResponse
    {
        return new JsonResponse($this->data->detail($this->links->withdraw($order, $this->actor($request))));
    }

    private function actor(Request $request): string
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor->id;
    }
}
