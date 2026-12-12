<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a new order and frees its stock. A paid order is not cancelled here: that needs a refund (follows with
 * returns and refunds). One conditional update, so a double click or a payment in between never cancels twice.
 */
final class CancelOrderController
{
    public function __invoke(Request $request, string $order, OrderStock $stock, AuditLog $audit): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'not_found'], 404);
        }
        if ($found->pay_status === WebOrder::PAY_PAID) {
            return new JsonResponse(['message' => __('webshop.paid_needs_refund'), 'code' => 'paid_needs_refund'], 409);
        }

        $cancelled = DB::transaction(function () use ($found, $stock): bool {
            $changed = DB::table('web_orders')
                ->where('id', $found->id)
                ->where('tenant_id', $found->tenant_id)
                ->where('status', WebOrder::NEW)
                ->where(fn (Builder $query) => $query->whereNull('pay_status')->orWhere('pay_status', '!=', WebOrder::PAY_PAID))
                ->update(['status' => WebOrder::CANCELLED, 'cancelled_at' => now(), 'updated_at' => now()]);
            if ($changed === 1) {
                $stock->release($found);
            }

            return $changed === 1;
        });
        if (! $cancelled) {
            return new JsonResponse(['message' => __('webshop.not_cancellable'), 'code' => 'not_cancellable'], 409);
        }

        /** @var User $actor */
        $actor = $request->user();
        $audit->record('webshop.order_cancelled', $actor->id, ['order' => $found->number]);
        $fresh = OrderData::find($found->id);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => OrderData::full($fresh, $fresh->lines)]);
    }
}
