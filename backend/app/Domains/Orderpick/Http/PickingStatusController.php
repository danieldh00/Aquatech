<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\Picking;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/orderpick/orders/{order}/picking/{start|cancel|finish} (TAK-0042): the picking status of an order. Start
 * locks the order for edits, cancel unlocks it, finish sets "Gepickt". The answer is the picking status only.
 */
final class PickingStatusController
{
    public function __invoke(Request $request, string $order, string $action, Picking $picking): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $status = match ($action) {
            'start' => $picking->start($order, $actor),
            'cancel' => $picking->cancel($order, $actor),
            default => $picking->finish($order, $actor),
        };

        return new JsonResponse(['picking' => $status], 200, ['Cache-Control' => 'no-store']);
    }
}
