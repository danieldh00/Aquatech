<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\DiscountRules;
use App\Domains\Suppliers\SupplierDirectory;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Replaces the purchase discount rules of a supplier as a whole (ADR 0127).
 */
final class UpdateDiscountRulesController
{
    public function __invoke(DiscountRulesRequest $request, string $supplier, SupplierDirectory $suppliers, DiscountRules $rules, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = $suppliers->find($supplier);
        abort_if($found === null, 404);
        $wanted = $request->discountRules();
        $rules->replace($found['id'], $wanted);
        $audit->record('purchasing.discount_rules_saved', $actor->id, ['supplier' => $found['name'], 'rules' => count($wanted)]);

        return new JsonResponse(['default_discount_pct' => $found['default_discount_pct'], 'rules' => $rules->list($found['id'])]);
    }
}
