<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderTimeline;
use App\Domains\Purchasing\PurchasingText;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/purchasing/conversations {supplier_id, purchase_order_id?, topic, channel, body, occurred_at, dates?}: records a
 * conversation with a supplier in the logbook (Melding: TAK-0036). With an order the ticked dates change on that order;
 * without one the line is only on the supplier.
 */
final class StoreConversationController
{
    public function __invoke(StoreConversationRequest $request, PurchaseOrderTimeline $timeline): JsonResponse
    {

        $supplier = Supplier::query()->whereNull('archived_at')->find($request->string('supplier_id')->toString(), ['id']);
        if (! $supplier instanceof Supplier) {
            throw ValidationException::withMessages(['supplier_id' => PurchasingText::get('timeline.unknown_supplier')]);
        }
        $order = null;
        $orderId = $request->string('purchase_order_id')->toString();
        if ($orderId !== '') {
            $order = PurchaseOrder::query()->find($orderId);
            if (! $order instanceof PurchaseOrder) {
                throw ValidationException::withMessages(['purchase_order_id' => PurchasingText::get('timeline.unknown_order')]);
            }
        }
        $dates = [];
        foreach (array_keys(PurchaseOrderTimeline::DATE_FIELDS) as $field) {
            $value = $request->input('dates.'.$field);
            if (is_string($value) && $value !== '') {
                $dates[$field] = $value;
            }
        }
        /** @var User $actor */
        $actor = $request->user();
        $event = $timeline->recordConversation(
            $supplier->id,
            $order,
            $request->string('topic')->toString(),
            $request->string('channel')->toString(),
            $request->string('body')->toString(),
            CarbonImmutable::parse($request->string('occurred_at')->toString()),
            $dates,
            $actor->id,
        );

        return new JsonResponse(['id' => $event->id, 'supplier_id' => $event->supplier_id, 'purchase_order_id' => $event->purchase_order_id], 201);
    }
}
