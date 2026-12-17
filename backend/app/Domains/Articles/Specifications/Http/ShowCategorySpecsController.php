<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Category;
use App\Domains\Articles\Specifications\SpecSchema;
use Illuminate\Http\JsonResponse;

/**
 * The attributes of a category with their settings: own ones and those inherited from a parent (`own` false,
 * `source_category_id` the parent).
 */
final class ShowCategorySpecsController
{
    public function __invoke(Category $category, SpecSchema $schema): JsonResponse
    {
        return new JsonResponse(['category_id' => $category->id, 'attributes' => $schema->forCategory($category->id)]);
    }
}
