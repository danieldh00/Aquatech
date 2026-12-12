<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\DeliveryTerms;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/webshop/delivery-rules: replaces the delivery rules per category (ADR 0083).
 */
final class UpdateDeliveryRulesController
{
    public function __invoke(UpdateDeliveryRulesRequest $request, DeliveryTerms $terms, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $byCategory = array_filter($request->byCategory(), static fn (array $rules): bool => $rules !== []);
        $terms->saveCategoryRules($byCategory);
        $audit->record('webshop.delivery_rules_updated', $actor->id, ['count' => count($byCategory)]);

        return (new ShowDeliveryRulesController)($terms);
    }
}
