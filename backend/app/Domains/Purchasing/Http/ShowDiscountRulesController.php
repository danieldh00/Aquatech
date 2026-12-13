<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\DiscountRules;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Http\JsonResponse;

/**
 * The purchase discount rules of a supplier per article or category (ADR 0127).
 */
final class ShowDiscountRulesController
{
    public function __invoke(string $supplier, SupplierDirectory $suppliers, DiscountRules $rules): JsonResponse
    {
        $found = $suppliers->find($supplier);
        abort_if($found === null, 404);

        return new JsonResponse(['default_discount_pct' => $found['default_discount_pct'], 'rules' => $rules->list($found['id'])]);
    }
}
