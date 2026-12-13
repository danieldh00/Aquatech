<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\PaymentOptions;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/payment: how customers may pay in the shop (online, on account, hold hours).
 */
final class ShowPaymentOptionsController
{
    public function __invoke(PaymentOptions $options): JsonResponse
    {
        return new JsonResponse(['payment' => $options->all()], 200, ['Cache-Control' => 'no-store']);
    }
}
