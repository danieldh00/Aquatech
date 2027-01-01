<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Specifications\ArticleSpecValue;
use App\Domains\Articles\Specifications\CategorySpecAttribute;
use App\Domains\Articles\Specifications\SpecAttribute;
use Illuminate\Http\JsonResponse;

/**
 * Every attribute of the organisation (Beheer > Specificaties), with in how many categories it is, how many of
 * those have a default value (TAK-0629) and how many articles have a value, so the admin sees what a change touches.
 */
final class ListSpecAttributesController
{
    public function __invoke(): JsonResponse
    {
        $categories = CategorySpecAttribute::query()->selectRaw('spec_attribute_id, count(*) as total')->groupBy('spec_attribute_id')->pluck('total', 'spec_attribute_id')->all();
        $defaults = CategorySpecAttribute::query()->selectRaw('spec_attribute_id, count(*) as total')->whereNotNull('default_values')->groupBy('spec_attribute_id')->pluck('total', 'spec_attribute_id')->all();
        $values = ArticleSpecValue::query()->selectRaw('spec_attribute_id, count(*) as total')->groupBy('spec_attribute_id')->pluck('total', 'spec_attribute_id')->all();
        $attributes = [];
        foreach (SpecAttribute::query()->select(['id', 'name', 'type', 'unit', 'choices', 'multiple', 'customer_help', 'search_hints'])->orderBy('name')->orderBy('unit')->get() as $attribute) {
            $attributes[] = [...SpecAttributeResponse::of($attribute), 'categories' => self::count($categories[$attribute->id] ?? 0), 'defaults' => self::count($defaults[$attribute->id] ?? 0), 'articles' => self::count($values[$attribute->id] ?? 0)];
        }

        return new JsonResponse(['attributes' => $attributes]);
    }

    private static function count(mixed $total): int
    {
        return is_numeric($total) ? (int) $total : 0;
    }
}
