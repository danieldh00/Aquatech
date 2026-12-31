<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Specifications\SpecAttribute;

/**
 * The fields of an attribute that the screens get.
 */
final class SpecAttributeResponse
{
    /**
     * @return array{id: string, name: string, type: string, unit: string, choices: list<string>, multiple: bool, customer_help: string}
     */
    public static function of(SpecAttribute $attribute): array
    {
        return [
            'id' => $attribute->id, 'name' => $attribute->name, 'type' => $attribute->type, 'unit' => $attribute->unit,
            'choices' => array_map('strval', $attribute->choices), 'multiple' => $attribute->multiple, 'customer_help' => $attribute->customer_help,
        ];
    }
}
