<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\Orders\PrepaymentInstructions;
use App\Domains\Webshop\PaymentOptions;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/payment: how customers may pay in the shop (online, hold hours), and whether the bank
 * details for a transfer are filled in (without them the shop does not offer it, Melding: TAK-0660).
 */
final class ShowPaymentOptionsController
{
    public function __invoke(PaymentOptions $options, PrepaymentInstructions $prepayment): JsonResponse
    {
        return new JsonResponse(['payment' => $options->all(), 'transfer_ready' => $prepayment->transferReady()], 200, ['Cache-Control' => 'no-store']);
    }
}
