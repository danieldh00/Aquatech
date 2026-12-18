<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchasingAttention;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/purchasing/attention: "Aandacht nodig" (free time, late, not confirmed) and "Recent vastgelegd" for the start
 * screen of the mobile app (Melding: TAK-0036). Rights voorraad and Mobiele app: inkoop.
 */
final class ShowAttentionController
{
    public function __invoke(PurchasingAttention $attention): JsonResponse
    {
        return new JsonResponse(['attention' => $attention->attention(), 'recent' => $attention->recent()], 200, ['Cache-Control' => 'no-store']);
    }
}
