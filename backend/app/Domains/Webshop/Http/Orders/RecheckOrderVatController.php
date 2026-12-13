<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\VatChecker;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/webshop/orders/{order}/vat-check: checks the VAT number the customer gave at ordering with VIES again (for
 * example after VIES was down). Only the evidence is renewed; the VAT of the order never changes. An order with the VAT
 * shifted keeps the evidence it was shifted on, so that one is refused.
 */
final class RecheckOrderVatController
{
    public function __invoke(Request $request, string $order, VatChecker $checker, AuditLog $audit): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'not_found'], 404);
        }
        $number = $found->vat_number;
        if ($number === null || $number === '' || $found->vat_shifted) {
            return new JsonResponse(['message' => __('webshop.vat_recheck_not_possible'), 'code' => 'invalid_state'], 409);
        }
        $result = $checker->check($number);
        $check = [
            'status' => $result->status,
            'checked_at' => $result->checkedAt->toIso8601String(),
            'request_id' => null,
            'name' => $result->name === '' ? null : $result->name,
        ];
        WebOrder::query()->whereKey($found->id)->where('vat_shifted', false)->update(['vat_check' => $check]);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('webshop.order_vat_checked', $actor->id, ['order' => $found->number, 'status' => $result->status]);
        $fresh = OrderData::find($found->id);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => OrderData::full($fresh, $fresh->lines)]);
    }
}
