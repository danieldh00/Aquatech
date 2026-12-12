<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\CategoryDiscount;
use Illuminate\Http\JsonResponse;

/**
 * The discounts per category for business customers. Category names come from the articles API.
 */
final class ShowCategoryDiscountsController
{
    public function __invoke(): JsonResponse
    {
        $rules = [];
        foreach (CategoryDiscount::byCategory() as $categoryId => $discountBp) {
            $rules[] = ['category_id' => $categoryId, 'discount_bp' => $discountBp];
        }

        return new JsonResponse(['rules' => $rules]);
    }
}
