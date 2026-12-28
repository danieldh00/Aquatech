<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderChangePreview;
use App\Domains\Webshop\Orders\OrderEditor;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * The prices and the total an order would get with these changes; saves nothing (Melding: TAK-0544).
 */
final class PreviewOrderChangeController
{
    public function __invoke(ChangeOrderRequest $request, string $order, OrderChangePreview $preview): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse($preview->of($order, $request->ops(), ['kind' => OrderEditor::STAFF, 'id' => $user->id, 'name' => $user->name]));
    }
}
