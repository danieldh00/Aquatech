<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderPhotos;
use App\Domains\Purchasing\PurchasingConflict;
use App\Domains\Purchasing\PurchasingText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Photos of a purchase order (Melding: TAK-0036): list, add and the picture itself (`?thumb=1` for the thumbnail).
 * Registered twice: under /api/orderpick/receipts for the receipt (right orderpick) and under /api/purchasing/orders
 * for the order in the mobile app (right voorraad, adding needs Mobiele app: inkoop). The order comes from route
 * binding, so an order of another organisation is a 404. Under the receipt only orders that come to our warehouse
 * and are ordered or (partly) received have photos (409 `not_receivable` otherwise), as the other receipt routes.
 */
final class OrderPhotosController
{
    public function __construct(private readonly PurchaseOrderPhotos $photos, private readonly AuditLog $audit) {}

    /** GET …/{order}/photos */
    public function index(Request $request, PurchaseOrder $order): JsonResponse
    {
        $this->assertReachable($request, $order);

        return new JsonResponse([
            'data' => $this->photos->list($order),
            'max' => PurchaseOrderPhotos::MAX_PER_ORDER,
            'kinds' => PurchaseOrderPhotos::KINDS,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /** POST …/{order}/photos */
    public function store(OrderPhotoRequest $request, PurchaseOrder $order): JsonResponse
    {
        $this->assertReachable($request, $order);
        /** @var User $actor */
        $actor = $request->user();
        $photo = $this->photos->add($order, $request->bytes('photo') ?? '', $request->bytes('thumb'), $request->string('kind')->toString(), $request->string('caption')->toString(), $actor);
        $this->audit->record('inkooporder_foto_toegevoegd', $actor->id, ['purchase_order' => $order->id, 'photo' => $photo->id, 'kind' => $photo->kind]);

        return new JsonResponse(PurchaseOrderPhotos::describe($photo, $actor->name), 201);
    }

    /** GET …/{order}/photos/{photo}: the picture; a photo never changes, so the browser may keep it a day. */
    public function show(Request $request, PurchaseOrder $order, string $photo): Response
    {
        $this->assertReachable($request, $order);
        $file = $this->photos->file($order, $photo, $request->boolean('thumb'));
        abort_if($file === null, 404);

        return new Response($file['bytes'], 200, [
            'Content-Type' => $file['mime'], 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Under /api/orderpick/receipts: refuses an order the warehouse never receives (concept, cancelled, delivered by
     * the supplier to the customer). The purchasing routes show every order, as the pc screen does.
     *
     * @throws PurchasingConflict
     */
    private function assertReachable(Request $request, PurchaseOrder $order): void
    {
        if (! str_starts_with((string) $request->route()?->getName(), 'orderpick.')) {
            return;
        }
        $atWarehouse = $order->web_order_id === null || $order->delivery_kind === PurchaseOrder::TO_WAREHOUSE;
        if (! $atWarehouse || ! in_array($order->status, [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED, PurchaseOrder::RECEIVED], true)) {
            throw new PurchasingConflict('not_receivable', PurchasingText::get('only_ordered_receive'));
        }
    }
}
