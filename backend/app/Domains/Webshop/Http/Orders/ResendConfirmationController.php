<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Orders\OrderConfirmations;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sends the confirmation of an order to the customer once more, as the order is now (Melding: TAK-0544).
 */
final class ResendConfirmationController
{
    public function __invoke(Request $request, string $order, OrderConfirmations $confirmations, AuditLog $audit): JsonResponse
    {
        $found = OrderData::find($order) ?? throw new OrderRefused(404, 'order_not_found');
        $confirmations->resend($found);

        /** @var User $actor */
        $actor = $request->user();
        $audit->record('webshop.order_confirmation_resent', $actor->id, ['order' => $found->number]);

        return new JsonResponse(['email' => $found->email]);
    }
}
