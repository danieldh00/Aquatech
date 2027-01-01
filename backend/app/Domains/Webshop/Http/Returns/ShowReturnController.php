<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Refunds\Refunds;
use App\Domains\Webshop\Returns\ReturnData;
use App\Domains\Webshop\Returns\Returns;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnLine;
use Illuminate\Http\JsonResponse;

/**
 * One return for staff, with what its order paid online, what can still be refunded, the suggested refund and the
 * refunds of the order.
 */
final class ShowReturnController
{
    public function __invoke(string $return, Returns $returns, Refunds $refunds): JsonResponse
    {
        $found = WebReturn::query()->select(WebReturn::COLUMNS)->with(['lines' => fn ($query) => $query->select(WebReturnLine::COLUMNS)])->find($return);
        if ($found === null) {
            return new JsonResponse(['message' => __('retouren.return_not_found'), 'code' => 'return_not_found'], 404);
        }
        $order = WebOrder::query()->select(['id', 'number', 'name', 'email', 'customer_group', 'payment_method', 'pay_status', 'bank_transfer', 'prices_excl', 'vat_shifted', 'shipping_excl_cents', 'shipping_vat_cents', 'total_incl_cents'])
            ->findOrFail($found->web_order_id);

        return new JsonResponse([
            'return' => ReturnData::forStaff($found),
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'name' => $order->name,
                'email' => $order->email,
                'payment_method' => $order->payment_method,
                'pay_status' => $order->pay_status,
                'bank_transfer' => $order->bank_transfer,
                'total_incl_cents' => $order->total_incl_cents,
            ],
            'refundable_cents' => $refunds->refundable($order),
            'suggested_refund_cents' => $returns->suggestedRefund($found, $order),
            'refunds' => Refunds::ofOrder($order->id),
        ]);
    }
}
