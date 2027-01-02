<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\OnAccount\OnAccount;
use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderBackorders;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderDeliveries;
use App\Domains\Webshop\Orders\OrderEditor;
use App\Domains\Webshop\Orders\PrepaymentInstructions;
use App\Domains\Webshop\Orders\WebOrder;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One order for the shop, only for its own customer or with its guest token; anything else is 404.
 */
final class ShowShopOrderController
{
    public function __invoke(Request $request, string $order, OrderBackorders $backorders): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }

        // What the customer may still change in Mijn account (TAK-0041, part 3).
        $editing = WebOrder::query()->select(['status', 'packing_slip_printed_at', 'picking_started_at', 'customer_edit_allowed', 'pay_status'])->whereKey($found->id)->first();
        $hasShipments = DB::table('web_order_shipments')->where('tenant_id', app(Tenancy::class)->id())->where('web_order_id', $found->id)->exists();
        $edit = [
            'allowed' => $found->customer_id !== null && $editing !== null && $editing->status === WebOrder::NEW && $editing->picking_started_at === null && ($editing->customer_edit_allowed ?? true),
            'paid' => $editing !== null && $editing->pay_status === WebOrder::PAY_PAID,
            'full' => $editing !== null && OrderEditor::fullyEditable($editing, $hasShipments),
        ];

        // Adding to a paid order gives an extra invoice, so only for who may order on account (Melding: TAK-0371).
        if ($edit['allowed'] && $edit['paid'] && ! app(OnAccount::class)->decide($found->customer_id, 0)['allowed']) {
            $edit['allowed'] = false;
        }
        $prepayment = $found->isPrepaidSale() ? app(PrepaymentInstructions::class)->of($found) : null;

        return new JsonResponse(['order' => [...OrderData::full($found, $found->lines), 'fulfilment' => $backorders->forOrder($found), 'deliveries' => app(OrderDeliveries::class)->of($found), 'edit' => $edit, ...($prepayment === null ? [] : ['prepayment' => [...$prepayment, 'qr' => app(PrepaymentInstructions::class)->qr($found)]])]]);
    }
}
