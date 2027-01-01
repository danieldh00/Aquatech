<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Category;
use App\Domains\Articles\PumpCurves\PumpCurves;
use App\Domains\Articles\Specifications\SpecSchema;
use Illuminate\Http\JsonResponse;

/**
 * The attributes of a category with their settings: own ones and those inherited from a parent (`own` false,
 * `source_category_id` the parent), and the switch "Pompcurve" (TAK-0637): `pump_curve` of the category itself and
 * `pump_curve_from` the parent that switches it on for this one too.
 */
final class ShowCategorySpecsController
{
    public function __invoke(Category $category, SpecSchema $schema, PumpCurves $curves): JsonResponse
    {
        return self::response($category, $schema, $curves);
    }

    public static function response(Category $category, SpecSchema $schema, PumpCurves $curves): JsonResponse
    {
        return new JsonResponse([
            'category_id' => $category->id, 'attributes' => $schema->forCategory($category->id),
            'pump_curve' => $category->pump_curve, 'pump_curve_from' => $curves->sourceOf($category->parent_id),
        ]);
    }
}
