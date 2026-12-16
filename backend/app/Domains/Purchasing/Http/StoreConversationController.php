<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderEvent;
use App\Domains\Purchasing\PurchaseOrderTimeline;
use App\Domains\Purchasing\PurchasingText;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/purchasing/conversations {supplier_id, purchase_order_id?, topic, channel, body, occurred_at, dates?}: records a
 * conversation with a supplier in the logbook (Melding: TAK-0036). With an order the ticked dates change on that order;
 * without one the line is only on the supplier.
 */
final class StoreConversationController
{
    public function __invoke(Request $request, PurchaseOrderTimeline $timeline): JsonResponse
    {
        $rules = [
            'supplier_id' => ['required', 'uuid'],
            'purchase_order_id' => ['nullable', 'uuid'],
            'topic' => ['required', 'string', Rule::in(array_keys(PurchaseOrderEvent::TOPICS))],
            'channel' => ['required', 'string', Rule::in(PurchaseOrderEvent::CHANNELS)],
            'body' => ['required', 'string', 'max:5000'],
            'occurred_at' => ['required', 'date', 'after:2000-01-01', 'before:+1 day'],
            'dates' => ['nullable', 'array:'.implode(',', array_keys(PurchaseOrderTimeline::DATE_FIELDS))],
        ];
        foreach (array_keys(PurchaseOrderTimeline::DATE_FIELDS) as $field) {
            $rules['dates.'.$field] = ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'];
        }
        $request->validate($rules);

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
