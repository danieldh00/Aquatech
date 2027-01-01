<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Specifications\SpecAttribute;

/**
 * The fields of an attribute that Beheer > Specificaties gets. `search_hints` is only here: SpecSchema, which also feeds the webshop, does not know it.
 */
final class SpecAttributeResponse
{
    /**
     * @return array{id: string, name: string, type: string, unit: string, choices: list<string>, multiple: bool, customer_help: string, search_hints: string}
     */
    public static function of(SpecAttribute $attribute): array
    {
        return [
            'id' => $attribute->id, 'name' => $attribute->name, 'type' => $attribute->type, 'unit' => $attribute->unit,
            'choices' => array_map('strval', $attribute->choices), 'multiple' => $attribute->multiple, 'customer_help' => $attribute->customer_help,
            'search_hints' => $attribute->search_hints,
        ];
    }
}
