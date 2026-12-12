<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Klanten\Debtor;
use Illuminate\Http\JsonResponse;

/**
 * One debtor.
 */
final class ShowDebtorController
{
    public function __invoke(Debtor $debtor): JsonResponse
    {
        return new JsonResponse(DebtorData::from($debtor));
    }
}
