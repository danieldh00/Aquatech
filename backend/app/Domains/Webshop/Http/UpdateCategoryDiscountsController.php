<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\CategoryDiscount;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the category discounts in one transaction.
 */
final class UpdateCategoryDiscountsController
{
    public function __invoke(UpdateCategoryDiscountsRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $rules = $request->rulesInput();
        DB::transaction(function () use ($rules): void {
            CategoryDiscount::query()->delete();
            foreach ($rules as $rule) {
                $discount = new CategoryDiscount;
                $discount->forceFill($rule)->save();
            }
        });
        $audit->record('webshop.category_discounts_updated', $actor->id, ['count' => count($rules)]);

        return (new ShowCategoryDiscountsController)();
    }
}
