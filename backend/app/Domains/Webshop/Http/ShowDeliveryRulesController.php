<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\DeliveryTerms;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/delivery-rules: the delivery rules per article category (ADR 0083). Category names come from the
 * articles API.
 */
final class ShowDeliveryRulesController
{
    public function __invoke(DeliveryTerms $terms): JsonResponse
    {
        $categories = [];
        foreach ($terms->categoryRules() as $categoryId => $rules) {
            $categories[] = ['category_id' => $categoryId, 'rules' => $rules];
        }

        return new JsonResponse(['categories' => $categories]);
    }
}
