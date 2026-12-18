<?php

namespace App\Domains\Webshop\ShippingClasses\Http;

use App\Domains\Webshop\ShippingClasses\IslandPostcodes;
use App\Domains\Webshop\ShippingClasses\ShippingClass;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The whole list of shipping classes in order (light to heavy), the island postcodes and the default class per
 * category (Melding: TAK-0080, ADR 0152). Amounts in cents excl. VAT; an empty threshold means never free.
 *
 * @phpstan-import-type ClassInput from ShippingClasses
 */
final class UpdateShippingClassesRequest extends FormRequest
{
    /** Highest rate, surcharge and threshold: 100,000 euro. */
    private const int MAX_CENTS = 10000000;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $amount = ['integer', 'min:0', 'max:'.self::MAX_CENTS];

        return [
            'classes' => ['present', 'array', 'max:'.ShippingClasses::MAX_CLASSES],
            // `sort` is what the list gives back; the order of the list sets it, so a sent value is ignored.
            'classes.*' => ['array:id,name,sort,rate_cents,free_private_cents,free_business_cents,free_wholesale_cents,pickup_only,island_rule,island_surcharge_cents,max_weight_grams,max_girth_mm,max_length_mm'],
            'classes.*.sort' => ['sometimes', 'nullable', 'integer'],
            'classes.*.id' => ['nullable', 'uuid', 'distinct'],
            'classes.*.name' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'classes.*.rate_cents' => ['required', ...$amount],
            'classes.*.free_private_cents' => ['present', 'nullable', ...$amount],
            'classes.*.free_business_cents' => ['present', 'nullable', ...$amount],
            'classes.*.free_wholesale_cents' => ['present', 'nullable', ...$amount],
            'classes.*.pickup_only' => ['required', 'boolean'],
            'classes.*.island_rule' => ['required', Rule::in(ShippingClass::ISLAND_RULES)],
            'classes.*.island_surcharge_cents' => ['required', ...$amount],
            // Limits for the automatic class (TAK-0153); empty = no limit on that point. Grams and millimetres.
            'classes.*.max_weight_grams' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000000'],
            'classes.*.max_girth_mm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'classes.*.max_length_mm' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'islands' => ['present', 'array', 'max:'.IslandPostcodes::MAX_RANGES],
            'islands.*' => ['array:name,from,to'],
            'islands.*.name' => ['required', 'string', 'max:60'],
            'islands.*.from' => ['required', 'integer', 'min:1000', 'max:9999'],
            'islands.*.to' => ['required', 'integer', 'gte:islands.*.from', 'max:9999'],
            'categories' => ['sometimes', 'array', 'max:2000'],
            'categories.*' => ['array:id,shipping_class_id'],
            'categories.*.id' => ['required', 'uuid', 'distinct'],
            'categories.*.shipping_class_id' => ['present', 'nullable', 'uuid'],
        ];
    }

    /**
     * A given id must be a class of this tenant, and a category may only point at a class that stays in the list (a new
     * class gets its id when it is saved).
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $kept = array_values(array_filter(array_map(static fn (array $class): mixed => $class['id'] ?? null, $this->classes()), is_string(...)));
                if (! app(ShippingClasses::class)->known($kept)) {
                    $validator->errors()->add('classes', 'Een verzendklasse bestaat niet (meer). Vernieuw de pagina.');

                    return;
                }
                foreach ($this->categoryClasses() as $classId) {
                    if ($classId !== null && ! in_array($classId, $kept, true)) {
                        $validator->errors()->add('categories', 'Een categorie verwijst naar een verzendklasse die niet (meer) bestaat.');

                        return;
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'classes.*.name' => 'naam',
            'classes.*.rate_cents' => 'tarief',
            'classes.*.free_private_cents' => 'gratis vanaf (particulier)',
            'classes.*.free_business_cents' => 'gratis vanaf (zakelijk)',
            'classes.*.free_wholesale_cents' => 'gratis vanaf (groothandel)',
            'classes.*.island_rule' => 'Waddeneilanden',
            'classes.*.island_surcharge_cents' => 'toeslag Waddeneilanden',
            'classes.*.max_weight_grams' => 'max gewicht',
            'classes.*.max_girth_mm' => 'max gordelmaat',
            'classes.*.max_length_mm' => 'max lengte',
            'islands.*.name' => 'eiland',
            'islands.*.from' => 'postcode vanaf',
            'islands.*.to' => 'postcode tot en met',
        ];
    }

    /**
     * @return list<ClassInput>
     */
    public function classes(): array
    {
        /** @var list<ClassInput> $classes */
        $classes = array_values($this->safe()->array('classes'));

        return $classes;
    }

    /**
     * @return array<mixed>
     */
    public function islands(): array
    {
        return array_values($this->safe()->array('islands'));
    }

    /**
     * Category id => class id or null; empty when the categories were not sent.
     *
     * @return array<string, string|null>
     */
    public function categoryClasses(): array
    {
        $map = [];
        foreach ($this->safe()->has('categories') ? $this->safe()->array('categories') : [] as $row) {
            if (is_array($row) && is_string($row['id'] ?? null)) {
                $map[$row['id']] = is_string($row['shipping_class_id'] ?? null) ? $row['shipping_class_id'] : null;
            }
        }

        return $map;
    }
}
